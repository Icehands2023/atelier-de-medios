<?php
/**
 * Endpoints AJAX. Todas las respuestas correctas devuelven el árbol actualizado en `tree`.
 */
defined( 'ABSPATH' ) || exit;

class MDARB_Ajax {

	public static function init() {
		foreach ( array( 'tree', 'create', 'rename', 'move_folder', 'delete', 'set_cat', 'assign', 'cat_save', 'cat_delete', 'import_tree', 'delete_many', 'purge_batch', 'undo', 'reorder', 'move_many', 'dup_check', 'set_color', 'set_fav' ) as $a ) {
			add_action( 'wp_ajax_mdarb_' . $a, array( __CLASS__, $a ) );
		}
	}

	private static function guard( $manage = false ) {
		if ( ! check_ajax_referer( 'mdarb_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The session has expired. Reload the page.', 'mediarbor' ) ), 403 );
		}
		if ( ! current_user_can( 'upload_files' ) || ( $manage && ! MDARB_Folders::can_manage() ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission for this action.', 'mediarbor' ) ), 403 );
		}
	}

	private static function done( $result, $extra = array() ) {
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( array_merge( array( 'tree' => MDARB_Folders::payload() ), $extra ) );
	}

	/** Lee un campo POST ya sin barras y saneado (cadenas con sanitize_text_field, también dentro de arrays). */
	private static function req( $key, $default = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- el nonce se comprueba en guard().
		return isset( $_POST[ $key ] ) ? MDARB_Folders::deep_clean( wp_unslash( $_POST[ $key ] ) ) : $default; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- MDARB_Folders::deep_clean() sanea recursivamente.
	}

	/** Lee un campo POST con JSON, lo decodifica y sanea el resultado. */
	private static function req_json( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- el nonce se comprueba en guard().
		$raw = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se sanea justo debajo.
		$dec = json_decode( $raw, true );
		return is_array( $dec ) ? MDARB_Folders::deep_clean( $dec ) : array();
	}

	public static function tree() {
		self::guard();
		self::done( true );
	}

	public static function create() {
		self::guard( true );
		$r = MDARB_Folders::create( self::req( 'name' ), absint( self::req( 'parent', 0 ) ), absint( self::req( 'cat', 0 ) ) );
		self::done( $r, is_wp_error( $r ) ? array() : array( 'id' => $r ) );
	}

	public static function rename() {
		self::guard( true );
		self::done( MDARB_Folders::rename( absint( self::req( 'id', 0 ) ), self::req( 'name' ) ) );
	}

	public static function move_folder() {
		self::guard( true );
		$id   = absint( self::req( 'id', 0 ) );
		$undo = MDARB_Undo::snapshot_move( $id );
		$r    = MDARB_Folders::move( $id, absint( self::req( 'parent', 0 ) ) );
		self::done( $r, ( ! is_wp_error( $r ) && $undo ) ? array( 'undo' => $undo ) : array() );
	}

	/**
	 * Indica qué archivos de una lista ya existen (mismo nombre) en su carpeta de destino.
	 * Recibe items = JSON [[carpeta, nombre], ...] y devuelve los índices duplicados.
	 */
	public static function dup_check() {
		self::guard();
		$items = self::req_json( 'items' );
		$dups  = array();
		if ( is_array( $items ) && count( $items ) <= 5000 ) {
			$names = array();
			foreach ( $items as $i => $it ) {
				$folder = isset( $it[0] ) ? absint( $it[0] ) : 0;
				if ( $folder && isset( $it[1] ) ) {
					$names[ $folder ][ strtolower( sanitize_file_name( (string) $it[1] ) ) ][] = (int) $i;
				}
			}
			foreach ( $names as $folder => $by_name ) {
				$ids = get_posts(
					array(
						'post_type'      => 'attachment',
						'post_status'    => 'inherit',
						'posts_per_page' => 5000,
						'fields'         => 'ids',
						'no_found_rows'  => true,
						'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- comprobación puntual de duplicados en una carpeta.
							array(
								'taxonomy'         => MDARB_Folders::TAX,
								'terms'            => array( $folder ),
								'include_children' => false,
							),
						),
					)
				);
				foreach ( $ids as $pid ) {
					$file = strtolower( str_replace( '-scaled.', '.', basename( (string) get_post_meta( $pid, '_wp_attached_file', true ) ) ) );
					if ( isset( $by_name[ $file ] ) ) {
						$dups = array_merge( $dups, $by_name[ $file ] );
					}
				}
			}
		}
		wp_send_json_success( array( 'dups' => array_values( array_unique( $dups ) ) ) );
	}

	public static function move_many() {
		self::guard( true );
		$ids    = array_values( array_filter( array_map( 'absint', (array) self::req( 'ids', array() ) ) ) );
		$parent = absint( self::req( 'parent', 0 ) );
		if ( ! $ids ) {
			self::done( new WP_Error( 'mdarb_missing', __( 'The folder does not exist.', 'mediarbor' ) ) );
		}
		$undo  = MDARB_Undo::snapshot_move_many( $ids );
		$moved = 0;
		$err   = null;
		foreach ( $ids as $id ) {
			$r = MDARB_Folders::move( $id, $parent );
			if ( is_wp_error( $r ) ) {
				$err = $r;
			} else {
				++$moved;
			}
		}
		if ( ! $moved && $err ) {
			self::done( $err );
		}
		self::done( true, array_merge( array( 'moved' => $moved ), $undo ? array( 'undo' => $undo ) : array() ) );
	}

	public static function delete() {
		self::guard( true );
		$id   = absint( self::req( 'id', 0 ) );
		$undo = self::req( 'purge', 0 ) ? MDARB_Undo::clear() : MDARB_Undo::snapshot_delete( array( $id ) );
		$r    = MDARB_Folders::delete( $id );
		self::done( $r, ( ! is_wp_error( $r ) && $undo ) ? array( 'undo' => $undo ) : array() );
	}

	public static function set_cat() {
		self::guard( true );
		self::done( MDARB_Folders::set_category( absint( self::req( 'id', 0 ) ), absint( self::req( 'cat', 0 ) ) ) );
	}

	public static function set_color() {
		self::guard( true );
		self::done( MDARB_Folders::set_color( absint( self::req( 'id', 0 ) ), sanitize_text_field( (string) self::req( 'color', '' ) ) ) );
	}

	public static function set_fav() {
		self::guard( true );
		self::done( MDARB_Folders::set_fav( absint( self::req( 'id', 0 ) ), absint( self::req( 'fav', 0 ) ) ) );
	}

	public static function assign() {
		self::guard();
		$ids  = array_map( 'absint', (array) self::req( 'ids', array() ) );
		$undo = MDARB_Undo::snapshot_assign( $ids );
		$r    = MDARB_Folders::assign( $ids, absint( self::req( 'folder', 0 ) ) );
		$extra = is_wp_error( $r ) ? array() : array( 'moved' => $r );
		if ( $undo && ! is_wp_error( $r ) ) {
			$extra['undo'] = $undo;
		}
		self::done( $r, $extra );
	}

	public static function cat_save() {
		self::guard( true );
		$r = MDARB_Folders::save_category( absint( self::req( 'id', 0 ) ), self::req( 'name' ), sanitize_text_field( self::req( 'color', '' ) ) );
		self::done( $r, is_wp_error( $r ) ? array() : array( 'id' => $r ) );
	}

	public static function cat_delete() {
		self::guard( true );
		self::done( MDARB_Folders::delete_category( absint( self::req( 'id', 0 ) ) ) );
	}

	/**
	 * Crea (o reutiliza) la estructura de carpetas de una carpeta arrastrada desde el equipo.
	 * `paths`: rutas relativas tipo «Cliente/Fotos/2026». Devuelve `map`: ruta => ID de carpeta.
	 */
	public static function import_tree() {
		self::guard( true );
		$parent = absint( self::req( 'parent', 0 ) );
		if ( $parent && ! MDARB_Folders::exists( $parent ) ) {
			wp_send_json_error( array( 'message' => __( 'The destination folder does not exist.', 'mediarbor' ) ), 400 );
		}
		$posted = array_values( array_map( 'strval', (array) self::req( 'paths', array() ) ) );
		if ( count( $posted ) > 3000 ) {
			wp_send_json_error( array( 'message' => __( 'Too many folders in a single import (maximum 3000).', 'mediarbor' ) ), 400 );
		}
		// Rutas saneadas y sin repetir; el resultado se devuelve por posición, no por texto de la ruta.
		$paths = array();
		foreach ( $posted as $path ) {
			$segs = array_filter( array_map( array( 'MDARB_Folders', 'clean_name' ), explode( '/', $path ) ), 'strlen' );
			$paths[ implode( '/', $segs ) ] = true;
		}
		$paths = array_keys( $paths );
		usort( $paths, function ( $a, $b ) {
			return substr_count( $a, '/' ) - substr_count( $b, '/' );
		} );

		$index = array(); // [padre][nombre en minúsculas] => id.
		foreach ( MDARB_Folders::folders() as $f ) {
			$index[ $f['parent'] ][ mb_strtolower( $f['name'] ) ] = $f['id'];
		}
		$map     = array( '' => $parent );
		$created = 0;
		foreach ( $paths as $path ) {
			if ( '' === $path ) {
				continue;
			}
			$cur = '';
			foreach ( explode( '/', $path ) as $seg ) {
				$key = '' === $cur ? $seg : $cur . '/' . $seg;
				if ( isset( $map[ $key ] ) ) {
					$cur = $key;
					continue;
				}
				$pid   = $map[ $cur ];
				$lname = mb_strtolower( $seg );
				if ( isset( $index[ $pid ][ $lname ] ) ) {
					$id = $index[ $pid ][ $lname ];
				} else {
					$id = MDARB_Folders::create( $seg, $pid );
					if ( is_wp_error( $id ) ) {
						wp_send_json_error( array( 'message' => $id->get_error_message() ), 400 );
					}
					$index[ $pid ][ $lname ] = $id;
					$created++;
				}
				$map[ $key ] = $id;
				$cur         = $key;
			}
		}
		$by_pos = array();
		foreach ( $posted as $i => $path ) {
			$segs = array_filter( array_map( array( 'MDARB_Folders', 'clean_name' ), explode( '/', $path ) ), 'strlen' );
			$key  = implode( '/', $segs );
			if ( '' !== $key && isset( $map[ $key ] ) ) {
				$by_pos[ $i ] = (int) $map[ $key ];
			}
		}
		self::done( true, array( 'map' => $by_pos, 'created' => $created ) );
	}

	/** Elimina varias carpetas a la vez (las más profundas primero). Los archivos no se borran aquí. */
	public static function delete_many() {
		self::guard( true );
		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) self::req( 'ids', array() ) ) ) ) );
		if ( count( $ids ) > 500 ) {
			wp_send_json_error( array( 'message' => __( 'Too many folders at once (maximum 500).', 'mediarbor' ) ), 400 );
		}
		$undo  = self::req( 'purge', 0 ) ? MDARB_Undo::clear() : MDARB_Undo::snapshot_delete( $ids );
		$depth = array();
		foreach ( $ids as $id ) {
			$depth[ $id ] = count( get_ancestors( $id, MDARB_Folders::TAX, 'taxonomy' ) );
		}
		usort( $ids, function ( $a, $b ) use ( $depth ) {
			return $depth[ $b ] - $depth[ $a ];
		} );
		$deleted = 0;
		foreach ( $ids as $id ) {
			if ( ! MDARB_Folders::exists( $id ) ) {
				continue;
			}
			$r = MDARB_Folders::delete( $id );
			if ( is_wp_error( $r ) ) {
				wp_send_json_error( array( 'message' => $r->get_error_message() ), 400 );
			}
			$deleted++;
		}
		$extra = array( 'deleted' => $deleted );
		if ( $undo ) {
			$extra['undo'] = $undo;
		}
		self::done( true, $extra );
	}

	/**
	 * Borra definitivamente, por lotes, los archivos de las carpetas indicadas y de sus subcarpetas.
	 * Devuelve cuántos quedan para que el cliente repita hasta terminar (sin devolver el árbol).
	 */
	public static function purge_batch() {
		self::guard( true );
		$ids   = array_values( array_unique( array_filter( array_map( 'absint', (array) self::req( 'ids', array() ) ) ) ) );
		$skip  = array_values( array_unique( array_map( 'absint', (array) self::req( 'skip', array() ) ) ) );
		$limit = min( 100, max( 5, absint( self::req( 'limit', 40 ) ) ) );
		$terms = array();
		foreach ( $ids as $fid ) {
			if ( ! MDARB_Folders::exists( $fid ) ) {
				continue;
			}
			$terms[] = $fid;
			$terms   = array_merge( $terms, array_map( 'intval', get_term_children( $fid, MDARB_Folders::TAX ) ) );
		}
		$terms = array_values( array_unique( $terms ) );
		if ( ! $terms ) {
			wp_send_json_success( array( 'deleted' => 0, 'blocked' => array(), 'remaining' => 0 ) );
		}
		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'any',
			'fields'         => 'ids',
			'posts_per_page' => $limit,
			'post__not_in'   => $skip,
			'orderby'        => 'ID',
			'tax_query'      => array( array( 'taxonomy' => MDARB_Folders::TAX, 'field' => 'term_id', 'terms' => $terms, 'include_children' => false ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- necesario para localizar los archivos de las carpetas.
		);
		$batch   = get_posts( $args );
		$deleted = 0;
		$blocked = array();
		foreach ( $batch as $aid ) {
			if ( current_user_can( 'delete_post', $aid ) && wp_delete_attachment( $aid, true ) ) {
				$deleted++;
			} else {
				$blocked[] = (int) $aid;
			}
		}
		$args['post__not_in']   = array_merge( $skip, $blocked );
		$args['posts_per_page'] = 1;
		$q = new WP_Query( $args );
		wp_send_json_success( array( 'deleted' => $deleted, 'blocked' => $blocked, 'remaining' => (int) $q->found_posts ) );
	}

	/** Reordena las carpetas hijas de un padre (y mueve la carpeta arrastrada si cambia de padre). */
	public static function reorder() {
		self::guard( true );
		self::done( MDARB_Folders::reorder( absint( self::req( 'parent', 0 ) ), array_map( 'absint', (array) self::req( 'ids', array() ) ), absint( self::req( 'id', 0 ) ) ) );
	}

	/** Restaura la última acción destructiva del usuario. */
	public static function undo() {
		self::guard();
		$r = MDARB_Undo::run();
		self::done( $r, is_wp_error( $r ) ? array() : array( 'undone' => $r['type'], 'n' => $r['n'] ) );
	}
}
