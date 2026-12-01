<?php
/**
 * Capa de datos: carpetas (taxonomía jerárquica sobre adjuntos) y categorías de carpeta.
 */
defined( 'ABSPATH' ) || exit;

class MDARB_Folders {

	const TAX      = 'mdarb_folder';
	const OPT_CATS = 'mdarb_categories';
	const META_CAT = 'mdarb_cat';
	const META_ORD = 'mdarb_ord';
	const META_COLOR = 'mdarb_color';
	const META_FAV = 'mdarb_fav';
	const OPT_SORT = 'mdarb_sort';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 5 );

		// Caché del árbol: se invalida cuando cambia cualquier dato del que depende.
		add_action( 'created_' . self::TAX, array( __CLASS__, 'bump' ) );
		add_action( 'edited_' . self::TAX, array( __CLASS__, 'bump' ) );
		add_action( 'delete_' . self::TAX, array( __CLASS__, 'bump' ) );
		add_action( 'add_attachment', array( __CLASS__, 'bump' ) );
		add_action( 'delete_attachment', array( __CLASS__, 'bump' ) );
		add_action( 'set_object_terms', array( __CLASS__, 'bump_terms' ), 10, 6 );
		add_action( 'deleted_term_relationships', array( __CLASS__, 'bump_rel' ), 10, 3 );
		add_action( 'updated_term_meta', array( __CLASS__, 'bump_meta' ), 10, 3 );
		add_action( 'added_term_meta', array( __CLASS__, 'bump_meta' ), 10, 3 );
		add_action( 'deleted_term_meta', array( __CLASS__, 'bump_meta' ), 10, 3 );
	}

	/* ------------------------------------------------------------------ Caché */

	public static function bump() {
		update_option( 'mdarb_cache_v', wp_rand( 1, 2147483000 ), false );
	}

	public static function bump_terms( $object_id, $terms, $tt_ids, $taxonomy ) {
		if ( self::TAX === $taxonomy ) {
			self::bump();
		}
	}

	public static function bump_rel( $object_id, $tt_ids, $taxonomy ) {
		if ( self::TAX === $taxonomy ) {
			self::bump();
		}
	}

	public static function bump_meta( $meta_id, $object_id = 0, $meta_key = '' ) {
		if ( in_array( $meta_key, array( self::META_CAT, self::META_ORD, self::META_COLOR, self::META_FAV ), true ) ) {
			self::bump();
		}
	}

	private static function cache_key() {
		return 'mdarb_pl_' . ( self::own_only() ? 'u' . get_current_user_id() : 'all' );
	}

	public static function register() {
		register_taxonomy(
			self::TAX,
			'attachment',
			array(
				'label'                 => __( 'Media folders', 'mediarbor' ),
				'hierarchical'          => true,
				'public'                => false,
				'publicly_queryable'    => false,
				'show_ui'               => false,
				'show_in_menu'          => false,
				'show_in_nav_menus'     => false,
				'show_in_rest'          => false,
				'show_admin_column'     => false,
				'rewrite'               => false,
				'query_var'             => false,
				'update_count_callback' => '_update_generic_term_count',
				'capabilities'          => array(
					'manage_terms' => 'upload_files',
					'edit_terms'   => 'upload_files',
					'delete_terms' => 'upload_files',
					'assign_terms' => 'upload_files',
				),
			)
		);
	}

	/* ------------------------------------------------------------------ Permisos */

	public static function manage_cap() {
		$cap = get_option( 'mdarb_manage_cap', 'edit_others_posts' );
		return in_array( $cap, array( 'manage_options', 'edit_others_posts', 'upload_files' ), true ) ? $cap : 'edit_others_posts';
	}

	/**
	 * Roles adicionales (además del permiso general) autorizados a gestionar carpetas.
	 *
	 * @return string[]
	 */
	public static function manage_roles() {
		$roles = get_option( 'mdarb_manage_roles', array() );
		return is_array( $roles ) ? array_values( array_filter( array_map( 'sanitize_key', $roles ) ) ) : array();
	}

	public static function can_manage() {
		if ( current_user_can( self::manage_cap() ) ) {
			return true;
		}
		$user = wp_get_current_user();
		return $user && $user->exists() && array_intersect( self::manage_roles(), (array) $user->roles ) && user_can( $user, 'upload_files' );
	}

	/* ------------------------------------------------------------------ Lectura */

	public static function folders() {
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAX,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		$own    = self::own_only() ? self::own_counts() : null;
		$manual = self::is_manual();
		$out    = array();
		foreach ( $terms as $t ) {
			$ord = get_term_meta( $t->term_id, self::META_ORD, true );
			$out[] = array(
				'id'     => (int) $t->term_id,
				'parent' => (int) $t->parent,
				'name'   => wp_specialchars_decode( $t->name, ENT_QUOTES ),
				'count'  => null === $own ? (int) $t->count : ( isset( $own[ $t->term_id ] ) ? (int) $own[ $t->term_id ] : 0 ),
				'cat'    => (int) get_term_meta( $t->term_id, self::META_CAT, true ),
				'color'  => (string) sanitize_hex_color( (string) get_term_meta( $t->term_id, self::META_COLOR, true ) ),
				'fav'    => (int) (bool) get_term_meta( $t->term_id, self::META_FAV, true ),
				'ord'    => ( $manual && '' !== $ord ) ? (int) $ord : 2147483000,
			);
		}
		if ( $manual ) {
			usort( $out, function ( $a, $b ) {
				return $a['ord'] === $b['ord'] ? strnatcasecmp( $a['name'], $b['name'] ) : $a['ord'] - $b['ord'];
			} );
		}
		foreach ( $out as $i => $f ) {
			$out[ $i ]['i'] = $i;
			unset( $out[ $i ]['ord'] );
		}
		return $out;
	}

	public static function is_manual() {
		return 'manual' === get_option( self::OPT_SORT, 'name' );
	}

	/** Los usuarios que sólo ven sus propios archivos (autores…) no deben ver cifras de los ajenos. */
	private static function own_only() {
		return ! current_user_can( 'edit_others_posts' );
	}

	// Contadores por autor: no existe función de WordPress equivalente; los parámetros se preparan con $wpdb->prepare() y los fragmentos son fijos.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	private static function own_counts() {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, COUNT(DISTINCT tr.object_id) AS n FROM {$wpdb->term_relationships} tr
				 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				 INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				 WHERE tt.taxonomy = %s AND p.post_type = 'attachment' AND p.post_status IN ('inherit','private') AND p.post_author = %d
				 GROUP BY tt.term_id",
				self::TAX,
				get_current_user_id()
			)
		);
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->term_id ] = (int) $r->n;
		}
		return $out;
	}

	public static function counts() {
		global $wpdb;
		$author   = self::own_only() ? $wpdb->prepare( ' AND post_author = %d', get_current_user_id() ) : '';
		$author_p = self::own_only() ? $wpdb->prepare( ' AND p.post_author = %d', get_current_user_id() ) : '';
		$all      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status IN ('inherit','private')" . $author ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fragmento ya preparado.
		$assigned = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT tr.object_id) FROM {$wpdb->term_relationships} tr
				 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				 INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				 WHERE tt.taxonomy = %s AND p.post_type = 'attachment' AND p.post_status IN ('inherit','private')" . $author_p, // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fragmento ya preparado.
				self::TAX
			)
		);
		return array(
			'all'  => $all,
			'none' => max( 0, $all - $assigned ),
		);
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

	public static function payload() {
		$use = apply_filters( 'mdarb_use_cache', true );
		$ver = (int) get_option( 'mdarb_cache_v', 0 );
		if ( $use ) {
			$hit = get_transient( self::cache_key() );
			if ( is_array( $hit ) && isset( $hit['v'], $hit['d'] ) && (int) $hit['v'] === $ver ) {
				return $hit['d'];
			}
		}
		$data = array(
			'folders' => self::folders(),
			'cats'    => self::categories(),
			'counts'  => self::counts(),
			'sort'    => self::is_manual() ? 'manual' : 'name',
		);
		if ( $use ) {
			set_transient( self::cache_key(), array( 'v' => $ver, 'd' => $data ), 12 * HOUR_IN_SECONDS );
		}
		return $data;
	}

	public static function exists( $id ) {
		$id = (int) $id;
		if ( $id <= 0 ) {
			return false;
		}
		$t = get_term( $id, self::TAX );
		return $t && ! is_wp_error( $t );
	}

	/* ------------------------------------------------------------------ Carpetas */

	private static function friendly( WP_Error $e ) {
		if ( in_array( $e->get_error_code(), array( 'term_exists', 'duplicate_term_slug' ), true ) ) {
			return new WP_Error( 'mdarb_exists', __( 'A folder with that name already exists in this location.', 'mediarbor' ) );
		}
		return $e;
	}

	/**
	 * Sanea de forma recursiva datos recibidos del navegador: las cadenas pasan por sanitize_text_field()
	 * (también las claves de los arrays) y los números y booleanos se conservan.
	 *
	 * @param mixed $value Dato ya sin barras de escape (wp_unslash).
	 * @return mixed
	 */
	public static function deep_clean( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				$out[ is_string( $k ) ? sanitize_text_field( $k ) : $k ] = self::deep_clean( $v );
			}
			return $out;
		}
		if ( is_string( $value ) ) {
			return sanitize_text_field( $value );
		}
		return is_scalar( $value ) ? $value : '';
	}

	public static function clean_name( $name ) {
		$name = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $name ) ) );
		if ( function_exists( 'mb_substr' ) ) {
			$name = mb_substr( $name, 0, 120 );
		}
		return $name;
	}

	public static function create( $name, $parent = 0, $cat = 0 ) {
		$name = self::clean_name( $name );
		if ( '' === $name ) {
			return new WP_Error( 'mdarb_empty', __( 'The name cannot be empty.', 'mediarbor' ) );
		}
		$parent = (int) $parent;
		if ( $parent && ! self::exists( $parent ) ) {
			return new WP_Error( 'mdarb_parent', __( 'The parent folder does not exist.', 'mediarbor' ) );
		}
		$r = wp_insert_term( $name, self::TAX, array( 'parent' => $parent ) );
		if ( is_wp_error( $r ) ) {
			return self::friendly( $r );
		}
		if ( $cat && self::category_exists( $cat ) ) {
			update_term_meta( $r['term_id'], self::META_CAT, (int) $cat );
		}
		return (int) $r['term_id'];
	}

	public static function rename( $id, $name ) {
		$name = self::clean_name( $name );
		if ( ! self::exists( $id ) ) {
			return new WP_Error( 'mdarb_missing', __( 'The folder does not exist.', 'mediarbor' ) );
		}
		if ( '' === $name ) {
			return new WP_Error( 'mdarb_empty', __( 'The name cannot be empty.', 'mediarbor' ) );
		}
		$r = wp_update_term( (int) $id, self::TAX, array( 'name' => $name ) );
		return is_wp_error( $r ) ? self::friendly( $r ) : true;
	}

	public static function move( $id, $parent ) {
		$id     = (int) $id;
		$parent = (int) $parent;
		if ( ! self::exists( $id ) || ( $parent && ! self::exists( $parent ) ) ) {
			return new WP_Error( 'mdarb_missing', __( 'The folder does not exist.', 'mediarbor' ) );
		}
		if ( $id === $parent ) {
			return new WP_Error( 'mdarb_loop', __( 'A folder cannot be inside itself.', 'mediarbor' ) );
		}
		$children = get_term_children( $id, self::TAX );
		if ( $parent && is_array( $children ) && in_array( $parent, array_map( 'intval', $children ), true ) ) {
			return new WP_Error( 'mdarb_loop', __( 'A folder cannot be moved inside one of its own subfolders.', 'mediarbor' ) );
		}
		$r = wp_update_term( $id, self::TAX, array( 'parent' => $parent ) );
		return is_wp_error( $r ) ? self::friendly( $r ) : true;
	}

	/**
	 * Elimina la carpeta. Los archivos NO se borran (pasan a «Sin carpeta»)
	 * y las subcarpetas suben un nivel.
	 */
	public static function delete( $id ) {
		if ( ! self::exists( $id ) ) {
			return new WP_Error( 'mdarb_missing', __( 'The folder does not exist.', 'mediarbor' ) );
		}
		$r = wp_delete_term( (int) $id, self::TAX );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return (bool) $r;
	}

	public static function set_category( $id, $cat ) {
		if ( ! self::exists( $id ) ) {
			return new WP_Error( 'mdarb_missing', __( 'The folder does not exist.', 'mediarbor' ) );
		}
		$cat = (int) $cat;
		if ( $cat && ! self::category_exists( $cat ) ) {
			return new WP_Error( 'mdarb_cat_missing', __( 'The category does not exist.', 'mediarbor' ) );
		}
		if ( $cat ) {
			update_term_meta( (int) $id, self::META_CAT, $cat );
		} else {
			delete_term_meta( (int) $id, self::META_CAT );
		}
		return true;
	}

	/** Color propio de la carpeta (cadena vacía = hereda el de su categoría). */
	public static function set_color( $id, $color ) {
		if ( ! self::exists( $id ) ) {
			return new WP_Error( 'mdarb_missing', __( 'The folder does not exist.', 'mediarbor' ) );
		}
		$color = sanitize_hex_color( (string) $color );
		if ( $color ) {
			update_term_meta( (int) $id, self::META_COLOR, $color );
		} else {
			delete_term_meta( (int) $id, self::META_COLOR );
		}
		return true;
	}

	/** Fija o quita una carpeta de «Favoritas». */
	public static function set_fav( $id, $fav ) {
		if ( ! self::exists( $id ) ) {
			return new WP_Error( 'mdarb_missing', __( 'The folder does not exist.', 'mediarbor' ) );
		}
		if ( $fav ) {
			update_term_meta( (int) $id, self::META_FAV, 1 );
		} else {
			delete_term_meta( (int) $id, self::META_FAV );
		}
		return true;
	}

	/** Asigna archivos a una carpeta (0 = sin carpeta). Un archivo pertenece a una sola carpeta. */
	public static function assign( $ids, $folder ) {
		$folder = (int) $folder;
		if ( $folder && ! self::exists( $folder ) ) {
			return new WP_Error( 'mdarb_missing', __( 'The folder does not exist.', 'mediarbor' ) );
		}
		$n = 0;
		foreach ( array_unique( array_map( 'intval', (array) $ids ) ) as $id ) {
			if ( $id <= 0 || 'attachment' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			wp_set_object_terms( $id, $folder ? array( $folder ) : array(), self::TAX );
			$n++;
		}
		return $n;
	}

	public static function folder_of( $attachment_id ) {
		$terms = wp_get_object_terms( (int) $attachment_id, self::TAX );
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return null;
		}
		return $terms[0];
	}

	/** Recalcula los contadores de todas las carpetas. */
	public static function recount() {
		$ids = get_terms( array( 'taxonomy' => self::TAX, 'hide_empty' => false, 'fields' => 'tt_ids' ) );
		if ( ! is_wp_error( $ids ) && $ids ) {
			wp_update_term_count_now( $ids, self::TAX );
		}
	}

	/**
	 * Fija el orden manual de las carpetas hijas de `$parent` según `$ids`.
	 * Si `$moved` cambia de padre, se mueve antes. Activa el orden manual.
	 */
	public static function reorder( $parent, $ids, $moved = 0 ) {
		$parent = (int) $parent;
		$moved  = (int) $moved;
		if ( $parent && ! self::exists( $parent ) ) {
			return new WP_Error( 'mdarb_parent', __( 'The parent folder does not exist.', 'mediarbor' ) );
		}
		if ( $moved ) {
			$t = get_term( $moved, self::TAX );
			if ( ! $t || is_wp_error( $t ) ) {
				return new WP_Error( 'mdarb_missing', __( 'The folder does not exist.', 'mediarbor' ) );
			}
			if ( (int) $t->parent !== $parent ) {
				$r = self::move( $moved, $parent );
				if ( is_wp_error( $r ) ) {
					return $r;
				}
			}
		}
		$n = 0;
		foreach ( array_unique( array_map( 'intval', (array) $ids ) ) as $id ) {
			$t = get_term( $id, self::TAX );
			if ( ! $t || is_wp_error( $t ) || (int) $t->parent !== $parent ) {
				continue;
			}
			update_term_meta( $id, self::META_ORD, $n++ );
		}
		update_option( self::OPT_SORT, 'manual', false );
		self::bump();
		return true;
	}

	/** Busca (o crea) una ruta de carpetas por nombres bajo `$parent`. Devuelve el ID de la última. */
	public static function ensure_path( $segments, $parent = 0 ) {
		$pid = (int) $parent;
		foreach ( (array) $segments as $seg ) {
			$name = self::clean_name( $seg );
			if ( '' === $name ) {
				continue;
			}
			$found = get_terms( array(
				'taxonomy'   => self::TAX,
				'hide_empty' => false,
				'parent'     => $pid,
				'name'       => $name,
				'number'     => 1,
				'fields'     => 'ids',
			) );
			if ( ! is_wp_error( $found ) && $found ) {
				$pid = (int) $found[0];
				continue;
			}
			$id = self::create( $name, $pid );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$pid = $id;
		}
		return $pid;
	}

	/** Carpetas sin archivos propios ni en sus subcarpetas, de la más profunda a la más superficial. */
	public static function empty_folders() {
		$all   = self::folders();
		$by    = array();
		$total = array();
		foreach ( $all as $f ) {
			$by[ $f['id'] ]    = $f;
			$total[ $f['id'] ] = (int) $f['count'];
		}
		$depth = array();
		foreach ( $all as $f ) {
			$d   = 0;
			$cur = $f;
			while ( $cur['parent'] && isset( $by[ $cur['parent'] ] ) && $d < 100 ) {
				$cur = $by[ $cur['parent'] ];
				$d++;
			}
			$depth[ $f['id'] ] = $d;
		}
		arsort( $depth );
		foreach ( array_keys( $depth ) as $id ) {
			$p = $by[ $id ]['parent'];
			if ( $p && isset( $total[ $p ] ) ) {
				$total[ $p ] += $total[ $id ];
			}
		}
		$out = array();
		foreach ( array_keys( $depth ) as $id ) {
			if ( 0 === $total[ $id ] ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/** Cifras para la pestaña Herramientas. */
	public static function stats() {
		$all   = self::folders();
		$by    = array();
		foreach ( $all as $f ) {
			$by[ $f['id'] ] = $f;
		}
		$max = 0;
		foreach ( $all as $f ) {
			$d   = 1;
			$cur = $f;
			while ( $cur['parent'] && isset( $by[ $cur['parent'] ] ) && $d < 100 ) {
				$cur = $by[ $cur['parent'] ];
				$d++;
			}
			$max = max( $max, $d );
		}
		$c = self::counts();
		return array(
			'folders'  => count( $all ),
			'empty'    => count( self::empty_folders() ),
			'depth'    => $max,
			'files'    => $c['all'],
			'unfiled'  => $c['none'],
			'manual'   => self::is_manual(),
		);
	}

	/* ------------------------------------------------------------------ Categorías de carpeta */

	public static function categories() {
		$c = get_option( self::OPT_CATS, array() );
		return is_array( $c ) ? array_values( $c ) : array();
	}

	public static function category_exists( $id ) {
		foreach ( self::categories() as $c ) {
			if ( (int) $c['id'] === (int) $id ) {
				return true;
			}
		}
		return false;
	}

	public static function save_category( $id, $name, $color ) {
		$name = self::clean_name( $name );
		if ( '' === $name ) {
			return new WP_Error( 'mdarb_empty', __( 'The name cannot be empty.', 'mediarbor' ) );
		}
		$name = mb_substr( $name, 0, 60 );
		$color = sanitize_hex_color( $color );
		if ( ! $color ) {
			$color = '#2563eb';
		}
		$cats = self::categories();
		$max  = 0;
		foreach ( $cats as $c ) {
			$max = max( $max, (int) $c['id'] );
			if ( (int) $c['id'] !== (int) $id && 0 === strcasecmp( $c['name'], $name ) ) {
				return new WP_Error( 'mdarb_exists', __( 'A category with that name already exists.', 'mediarbor' ) );
			}
		}
		$id = (int) $id;
		if ( $id && self::category_exists( $id ) ) {
			foreach ( $cats as $k => $c ) {
				if ( (int) $c['id'] === $id ) {
					$cats[ $k ] = array( 'id' => $id, 'name' => $name, 'color' => $color );
				}
			}
		} else {
			$id     = $max + 1;
			$cats[] = array( 'id' => $id, 'name' => $name, 'color' => $color );
		}
		update_option( self::OPT_CATS, array_values( $cats ), false );
		self::bump();
		return $id;
	}

	public static function delete_category( $id ) {
		$id   = (int) $id;
		$cats = array();
		foreach ( self::categories() as $c ) {
			if ( (int) $c['id'] !== $id ) {
				$cats[] = $c;
			}
		}
		update_option( self::OPT_CATS, $cats, false );
		delete_metadata( 'term', 0, self::META_CAT, $id, true );
		self::bump();
		return true;
	}
}
