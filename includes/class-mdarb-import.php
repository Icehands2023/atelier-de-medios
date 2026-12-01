<?php
/**
 * Importador desde FileBird (versiones actuales con tablas propias y la antigua basada en taxonomía).
 * Sólo LEE los datos de FileBird: no los modifica ni los borra. Funciona aunque FileBird esté desactivado.
 */
defined( 'ABSPATH' ) || exit;

// Este importador lee, una sola vez y bajo petición del administrador, las tablas propias de FileBird (no existe API de WordPress para ello).
// Los nombres de tabla proceden de $wpdb->prefix y de cadenas fijas, nunca de datos del usuario; no procede usar caché en una migración puntual.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

class MDARB_Import {

	const CHUNK = 100;

	public static function init() {
		add_action( 'wp_ajax_mdarb_import_scan', array( __CLASS__, 'ajax_scan' ) );
		add_action( 'wp_ajax_mdarb_import_run', array( __CLASS__, 'ajax_run' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/* ------------------------------------------------------------------ Origen */

	private static function table_exists( $table ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/** @return array|null ['type' => 'fbv'|'tax', 'folders' => tabla, 'files' => tabla] */
	public static function source() {
		global $wpdb;
		$f = $wpdb->prefix . 'fbv';
		$a = $wpdb->prefix . 'fbv_attachment_folder';
		if ( self::table_exists( $f ) && self::table_exists( $a ) ) {
			return array( 'type' => 'fbv', 'folders' => $f, 'files' => $a );
		}
		$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", 'nt_wmc_folder' ) );
		if ( $n > 0 ) {
			return array( 'type' => 'tax', 'folders' => '', 'files' => '' );
		}
		return null;
	}

	/** @return array[] cada una: id, name, parent */
	public static function get_folders( $src ) {
		global $wpdb;
		$out = array();
		if ( 'fbv' === $src['type'] ) {
			$rows = $wpdb->get_results( "SELECT id, name, parent FROM `{$src['folders']}` WHERE id > 0 ORDER BY id ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT t.term_id AS id, t.name, tt.parent FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s ORDER BY t.term_id ASC",
					'nt_wmc_folder'
				),
				ARRAY_A
			);
		}
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['id'] ] = array(
				'id'     => (int) $r['id'],
				'name'   => wp_specialchars_decode( (string) $r['name'], ENT_QUOTES ),
				'parent' => (int) $r['parent'],
			);
		}
		return $out;
	}

	private static function files_from_sql( $src ) {
		global $wpdb;
		if ( 'fbv' === $src['type'] ) {
			return array(
				"FROM `{$src['files']}` af INNER JOIN {$wpdb->posts} p ON p.ID = af.attachment_id WHERE p.post_type = 'attachment' AND af.folder_id > 0",
				'af.folder_id AS folder_id, af.attachment_id AS attachment_id',
				'af.attachment_id',
			);
		}
		return array(
			"FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE tt.taxonomy = 'nt_wmc_folder' AND p.post_type = 'attachment'",
			'tt.term_id AS folder_id, tr.object_id AS attachment_id',
			'tr.object_id',
		);
	}

	public static function count_files( $src ) {
		global $wpdb;
		$q = self::files_from_sql( $src );
		return (int) $wpdb->get_var( "SELECT COUNT(*) {$q[0]}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function get_files( $src, $offset, $limit ) {
		global $wpdb;
		$q = self::files_from_sql( $src );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT {$q[1]} {$q[0]} ORDER BY {$q[2]} ASC LIMIT %d OFFSET %d", (int) $limit, (int) $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/* ------------------------------------------------------------------ AJAX */

	private static function guard() {
		if ( ! check_ajax_referer( 'mdarb_import', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The session has expired. Reload the page.', 'mediarbor' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission for this action.', 'mediarbor' ) ), 403 );
		}
	}

	public static function ajax_scan() {
		self::guard();
		$src = self::source();
		if ( ! $src ) {
			wp_send_json_success( array( 'found' => false ) );
		}
		$folders = self::get_folders( $src );
		wp_send_json_success(
			array(
				'found'   => true,
				'type'    => $src['type'],
				'folders' => count( $folders ),
				'files'   => self::count_files( $src ),
			)
		);
	}

	public static function ajax_run() {
		self::guard();
		$src = self::source();
		if ( ! $src ) {
			wp_send_json_error( array( 'message' => __( 'No FileBird data was found.', 'mediarbor' ) ), 404 );
		}
		$step      = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$overwrite = ! empty( $_POST['overwrite'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$offset    = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$key       = 'mdarb_import_map_' . get_current_user_id();

		if ( 'folders' === $step ) {
			$res = self::import_folders( $src );
			set_transient( $key, $res['map'], HOUR_IN_SECONDS );
			wp_send_json_success( array( 'created' => $res['created'], 'reused' => $res['reused'], 'failed' => $res['failed'], 'total' => self::count_files( $src ) ) );
		}

		if ( 'files' === $step ) {
			$map = get_transient( $key );
			if ( ! is_array( $map ) ) {
				wp_send_json_error( array( 'message' => __( 'The folders step is missing. Start the import again.', 'mediarbor' ) ), 400 );
			}
			$rows  = self::get_files( $src, $offset, self::CHUNK );
			$stats = array( 'assigned' => 0, 'skipped' => 0, 'missing' => 0 );
			foreach ( $rows as $r ) {
				$fid = isset( $map[ (int) $r['folder_id'] ] ) ? (int) $map[ (int) $r['folder_id'] ] : 0;
				$aid = (int) $r['attachment_id'];
				if ( ! $fid ) {
					$stats['missing']++;
					continue;
				}
				if ( ! $overwrite && MDARB_Folders::folder_of( $aid ) ) {
					$stats['skipped']++;
					continue;
				}
				MDARB_Folders::assign( array( $aid ), $fid );
				$stats['assigned']++;
			}
			$done = count( $rows ) < self::CHUNK;
			if ( $done ) {
				MDARB_Folders::recount();
				delete_transient( $key );
			}
			wp_send_json_success( array_merge( $stats, array( 'done' => $done, 'next' => $offset + count( $rows ) ) ) );
		}

		wp_send_json_error( array( 'message' => __( 'Unknown step.', 'mediarbor' ) ), 400 );
	}

	/** Crea la estructura (padres primero). Reutiliza carpetas existentes con el mismo nombre y padre. */
	private static function import_folders( $src ) {
		$all   = self::get_folders( $src );
		$index = array(); // [padre][nombre en minúsculas] => id.
		foreach ( MDARB_Folders::folders() as $f ) {
			$index[ $f['parent'] ][ mb_strtolower( $f['name'] ) ] = $f['id'];
		}
		$map     = array();
		$created = 0;
		$reused  = 0;
		$failed  = 0;
		$pending = $all;
		$guard   = 0;
		while ( $pending && $guard++ < 100 ) {
			$progress = false;
			foreach ( $pending as $id => $r ) {
				$p = $r['parent'];
				if ( $p > 0 && isset( $all[ $p ] ) && ! isset( $map[ $p ] ) ) {
					continue; // esperar al padre.
				}
				$parent = ( $p > 0 && isset( $map[ $p ] ) ) ? $map[ $p ] : 0;
				$lname  = mb_strtolower( $r['name'] );
				if ( isset( $index[ $parent ][ $lname ] ) ) {
					$map[ $id ] = $index[ $parent ][ $lname ];
					$reused++;
				} else {
					$new = MDARB_Folders::create( $r['name'], $parent );
					if ( is_wp_error( $new ) ) {
						$failed++;
						unset( $pending[ $id ] );
						$progress = true;
						continue;
					}
					$map[ $id ]                  = $new;
					$index[ $parent ][ $lname ] = $new;
					$created++;
				}
				unset( $pending[ $id ] );
				$progress = true;
			}
			if ( ! $progress ) {
				// Huérfanas o ciclos: se cuelgan de la raíz.
				foreach ( $pending as $id => $r ) {
					$all[ $id ]['parent'] = 0;
					$pending[ $id ]['parent'] = 0;
				}
			}
		}
		return array( 'map' => $map, 'created' => $created, 'reused' => $reused, 'failed' => $failed );
	}

	/* ------------------------------------------------------------------ Interfaz (pestaña) */

	/**
	 * Carga el script de la pestaña de importación desde FileBird.
	 *
	 * @param string $hook Hook de la pantalla de administración.
	 */
	public static function enqueue( $hook ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'media_page_mediarbor' !== $hook || ! isset( $_GET['tab'] ) || 'importar' !== sanitize_key( wp_unslash( $_GET['tab'] ) ) ) {
			return;
		}
		wp_enqueue_script( 'mediarbor-import', MDARB_URL . 'assets/js/mediarbor-import.js', array( 'jquery' ), MDARB_VERSION, true );
		wp_localize_script( 'mediarbor-import', 'MDARBI', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'mdarb_import' ),
			'libUrl'  => admin_url( 'upload.php' ),
			'i18n'    => array(
				'error'    => __( 'Unexpected error.', 'mediarbor' ),
				'none'     => __( 'No FileBird data was found in this database.', 'mediarbor' ),
				'foldersAnd' => __( 'folders and', 'mediarbor' ),
				'found'    => __( 'organized files found in FileBird.', 'mediarbor' ),
				'creating' => __( 'Creating folders…', 'mediarbor' ),
				'complete' => __( 'Import complete.', 'mediarbor' ),
				'created'  => __( 'folders created', 'mediarbor' ),
				'reused'   => __( 'reused', 'mediarbor' ),
				'assigned' => __( 'files assigned', 'mediarbor' ),
				'respected' => __( 'respected', 'mediarbor' ),
				'errors'   => __( 'folders with errors', 'mediarbor' ),
				'view'     => __( 'View the library', 'mediarbor' ),
			),
		) );
	}

	public static function render_tab() {
		$nonce = wp_create_nonce( 'mdarb_import' );
		?>
		<div class="cdm-guide cdm-import" data-nonce="<?php echo esc_attr( $nonce ); ?>">
			<h2><?php esc_html_e( 'Import from FileBird', 'mediarbor' ); ?></h2>
			<p class="cdm-wide"><?php esc_html_e( 'Brings to Mediarbor the folders, subfolders and the location of each file you already have in FileBird. FileBird is not modified or deleted, and it works even if it is deactivated. If you repeat the import, folders are not duplicated.', 'mediarbor' ); ?></p>
			<div class="cdm-callout"><?php esc_html_e( 'Back up the database before importing.', 'mediarbor' ); ?></div>

			<p><button type="button" class="button button-primary" id="cdm-scan"><?php esc_html_e( '1. Analyze FileBird', 'mediarbor' ); ?></button></p>
			<div id="cdm-scan-result" class="cdm-wide" hidden></div>

			<div id="cdm-run-box" hidden>
				<p><label><input type="checkbox" id="cdm-overwrite"> <?php esc_html_e( 'Overwrite files that are already in an Mediarbor folder (by default they are respected).', 'mediarbor' ); ?></label></p>
				<p><button type="button" class="button button-primary" id="cdm-run"><?php esc_html_e( '2. Import now', 'mediarbor' ); ?></button></p>
				<div class="cdm-progress" id="cdm-progress" hidden><div class="cdm-bar"><span id="cdm-bar-fill"></span></div><p id="cdm-progress-txt"></p></div>
			</div>
			<p id="cdm-import-end" class="cdm-wide" hidden></p>
		</div>
		<?php
	}
}
