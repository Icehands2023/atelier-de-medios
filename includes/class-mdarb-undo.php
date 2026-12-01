<?php
/**
 * Deshacer: guarda una instantánea de la última acción destructiva (borrar carpetas, mover carpetas o archivos)
 * durante unos minutos, por usuario, y permite restaurarla.
 */
defined( 'ABSPATH' ) || exit;

class MDARB_Undo {

	const TTL      = 900;
	const MAX_FILE = 20000;

	private static function key() {
		return 'mdarb_undo_' . get_current_user_id();
	}

	private static function save( $data ) {
		$data['t'] = time();
		set_transient( self::key(), $data, self::TTL );
		return $data['type'];
	}

	public static function clear() {
		delete_transient( self::key() );
	}

	/* ---- instantáneas ---- */

	/** Antes de borrar carpetas (sin borrar sus archivos). Devuelve el tipo guardado o false. */
	public static function snapshot_delete( $ids ) {
		$all = array();
		foreach ( MDARB_Folders::folders() as $f ) {
			$all[ $f['id'] ] = $f;
		}
		$set     = array_flip( array_map( 'intval', $ids ) );
		$folders = array();
		$files   = array();
		$kids    = array();
		$total   = 0;
		foreach ( $set as $id => $_ ) {
			if ( ! isset( $all[ $id ] ) ) {
				continue;
			}
			$f     = $all[ $id ];
			$depth = 0;
			$cur   = $f;
			while ( $cur['parent'] && isset( $all[ $cur['parent'] ] ) && $depth < 100 ) {
				$cur = $all[ $cur['parent'] ];
				$depth++;
			}
			$folders[] = array(
				'id'     => $id,
				'name'   => $f['name'],
				'parent' => $f['parent'],
				'cat'    => $f['cat'],
				'ord'    => get_term_meta( $id, MDARB_Folders::META_ORD, true ),
				'depth'  => $depth,
			);
			$objs = get_objects_in_term( $id, MDARB_Folders::TAX );
			if ( ! is_wp_error( $objs ) && $objs ) {
				$files[ $id ] = array_map( 'intval', $objs );
				$total       += count( $objs );
			}
		}
		if ( ! $folders || $total > self::MAX_FILE ) {
			self::clear();
			return false;
		}
		foreach ( $all as $c ) {
			if ( isset( $set[ $c['parent'] ] ) && ! isset( $set[ $c['id'] ] ) ) {
				$kids[] = array( 'id' => $c['id'], 'parent' => $c['parent'] );
			}
		}
		return self::save( array( 'type' => 'delete', 'folders' => $folders, 'files' => $files, 'kids' => $kids ) );
	}

	/** Antes de reasignar archivos de carpeta. */
	public static function snapshot_assign( $file_ids ) {
		$prev = array();
		foreach ( array_unique( array_map( 'intval', (array) $file_ids ) ) as $fid ) {
			if ( $fid <= 0 || count( $prev ) > 5000 ) {
				continue;
			}
			$t           = MDARB_Folders::folder_of( $fid );
			$prev[ $fid ] = $t ? (int) $t->term_id : 0;
		}
		if ( ! $prev ) {
			return false;
		}
		return self::save( array( 'type' => 'assign', 'prev' => $prev ) );
	}

	/** Antes de mover una carpeta a otro padre. */
	public static function snapshot_move( $id ) {
		$t = get_term( (int) $id, MDARB_Folders::TAX );
		if ( ! $t || is_wp_error( $t ) ) {
			return false;
		}
		return self::save( array( 'type' => 'move', 'id' => (int) $id, 'parent' => (int) $t->parent ) );
	}

	/** Antes de mover varias carpetas a la vez. */
	public static function snapshot_move_many( $ids ) {
		$items = array();
		foreach ( $ids as $id ) {
			$t = get_term( (int) $id, MDARB_Folders::TAX );
			if ( $t && ! is_wp_error( $t ) ) {
				$items[] = array( 'id' => (int) $id, 'parent' => (int) $t->parent );
			}
		}
		return $items ? self::save( array( 'type' => 'move', 'items' => $items ) ) : false;
	}

	/* ---- restauración ---- */

	/** Devuelve array( 'type' => ..., 'n' => ... ) o WP_Error. */
	public static function run() {
		$d = get_transient( self::key() );
		if ( ! is_array( $d ) || empty( $d['type'] ) ) {
			return new WP_Error( 'mdarb_nothing', __( 'There is nothing to undo.', 'mediarbor' ) );
		}
		if ( 'assign' !== $d['type'] && ! MDARB_Folders::can_manage() ) {
			return new WP_Error( 'mdarb_cap', __( 'You do not have permission for this action.', 'mediarbor' ) );
		}
		$n = 0;
		if ( 'delete' === $d['type'] ) {
			$map     = array();
			$folders = $d['folders'];
			usort( $folders, function ( $a, $b ) {
				return $a['depth'] - $b['depth'];
			} );
			foreach ( $folders as $f ) {
				$parent = (int) $f['parent'];
				if ( isset( $map[ $parent ] ) ) {
					$parent = $map[ $parent ];
				} elseif ( $parent && ! MDARB_Folders::exists( $parent ) ) {
					$parent = 0;
				}
				$id = MDARB_Folders::create( $f['name'], $parent, (int) $f['cat'] );
				if ( is_wp_error( $id ) ) {
					/* translators: %s: folder name. */
					$id = MDARB_Folders::create( sprintf( __( '%s (restored)', 'mediarbor' ), $f['name'] ), $parent, (int) $f['cat'] );
				}
				if ( is_wp_error( $id ) ) {
					continue;
				}
				if ( '' !== $f['ord'] && false !== $f['ord'] ) {
					update_term_meta( $id, MDARB_Folders::META_ORD, (int) $f['ord'] );
				}
				$map[ (int) $f['id'] ] = $id;
				$n++;
			}
			foreach ( $d['kids'] as $k ) {
				if ( isset( $map[ (int) $k['parent'] ] ) && MDARB_Folders::exists( $k['id'] ) ) {
					wp_update_term( (int) $k['id'], MDARB_Folders::TAX, array( 'parent' => $map[ (int) $k['parent'] ] ) );
				}
			}
			foreach ( $d['files'] as $old => $ids ) {
				if ( ! isset( $map[ (int) $old ] ) ) {
					continue;
				}
				foreach ( $ids as $fid ) {
					if ( 'attachment' === get_post_type( $fid ) && ! MDARB_Folders::folder_of( $fid ) ) {
						wp_set_object_terms( $fid, array( $map[ (int) $old ] ), MDARB_Folders::TAX );
					}
				}
			}
		} elseif ( 'assign' === $d['type'] ) {
			$groups = array();
			foreach ( $d['prev'] as $fid => $folder ) {
				$groups[ (int) $folder ][] = (int) $fid;
			}
			foreach ( $groups as $folder => $ids ) {
				if ( $folder && ! MDARB_Folders::exists( $folder ) ) {
					$folder = 0;
				}
				$r = MDARB_Folders::assign( $ids, $folder );
				$n += is_wp_error( $r ) ? 0 : (int) $r;
			}
		} elseif ( 'move' === $d['type'] ) {
			$items = isset( $d['items'] ) ? array_reverse( (array) $d['items'] ) : array( array( 'id' => (int) $d['id'], 'parent' => (int) $d['parent'] ) );
			foreach ( $items as $it ) {
				$r = MDARB_Folders::move( (int) $it['id'], (int) $it['parent'] );
				if ( is_wp_error( $r ) ) {
					if ( 1 === count( $items ) ) {
						return $r;
					}
					continue;
				}
				++$n;
			}
		}
		self::clear();
		MDARB_Folders::bump();
		return array( 'type' => $d['type'], 'n' => $n );
	}
}
