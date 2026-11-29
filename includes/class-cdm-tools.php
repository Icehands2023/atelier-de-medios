<?php
/**
 * Pestaña «Herramientas»: mantenimiento, exportar e importar la estructura de carpetas.
 */
defined( 'ABSPATH' ) || exit;

class CDM_Tools {

	const FORMAT = 'atelier-de-medios-structure';

	public static function init() {
		add_action( 'admin_post_cdm_recount', array( __CLASS__, 'post_recount' ) );
		add_action( 'admin_post_cdm_tools_empty', array( __CLASS__, 'post_empty' ) );
		add_action( 'admin_post_cdm_tools_export', array( __CLASS__, 'post_export' ) );
		add_action( 'wp_ajax_cdm_tools_import', array( __CLASS__, 'ajax_import' ) );
		add_action( 'wp_ajax_cdm_tools_orphans', array( __CLASS__, 'ajax_orphans' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'tab' => 'herramientas' ), $args ), admin_url( 'upload.php?page=atelier-de-medios' ) );
	}

	private static function guard_post( $action ) {
		check_admin_referer( $action );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No permission.', 'atelier-de-medios' ), 403 );
		}
	}

	/* ------------------------------------------------------------------ Acciones */

	public static function post_recount() {
		self::guard_post( 'cdm_recount' );
		CDM_Folders::recount();
		CDM_Folders::bump();
		wp_safe_redirect( self::url( array( 'cdm_msg' => 'recount' ) ) );
		exit;
	}

	public static function post_empty() {
		self::guard_post( 'cdm_tools_empty' );
		CDM_Folders::recount();
		$n = 0;
		foreach ( CDM_Folders::empty_folders() as $id ) {
			if ( true === CDM_Folders::delete( $id ) ) {
				$n++;
			}
		}
		wp_safe_redirect( self::url( array( 'cdm_msg' => 'empty', 'cdm_n' => $n ) ) );
		exit;
	}

	private static function path_of( $id, $by ) {
		$out = array();
		$cur = isset( $by[ $id ] ) ? $by[ $id ] : null;
		$i   = 0;
		while ( $cur && $i++ < 100 ) {
			array_unshift( $out, $cur['name'] );
			$cur = ( $cur['parent'] && isset( $by[ $cur['parent'] ] ) ) ? $by[ $cur['parent'] ] : null;
		}
		return $out;
	}

	public static function post_export() {
		self::guard_post( 'cdm_tools_export' );
		$with_files = ! empty( $_POST['files'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce comprobado en guard_post().
		$all        = CDM_Folders::folders();
		$by         = array();
		foreach ( $all as $f ) {
			$by[ $f['id'] ] = $f;
		}
		$cats    = CDM_Folders::categories();
		$catname = array();
		foreach ( $cats as $c ) {
			$catname[ (int) $c['id'] ] = $c['name'];
		}
		$folders = array();
		foreach ( $all as $f ) {
			$folders[] = array(
				'path' => self::path_of( $f['id'], $by ),
				'cat'  => isset( $catname[ $f['cat'] ] ) ? $catname[ $f['cat'] ] : '',
				'color' => $f['color'],
				'i'    => $f['i'],
			);
		}
		$files = array();
		if ( $with_files ) {
			foreach ( $all as $f ) {
				$objs = get_objects_in_term( $f['id'], CDM_Folders::TAX );
				if ( is_wp_error( $objs ) ) {
					continue;
				}
				$path = self::path_of( $f['id'], $by );
				foreach ( $objs as $oid ) {
					$file = get_post_meta( (int) $oid, '_wp_attached_file', true );
					if ( $file ) {
						$files[] = array( 'file' => $file, 'folder' => $path );
					}
				}
			}
		}
		$data = array(
			'format'     => self::FORMAT,
			'version'    => 1,
			'plugin'     => CDM_VERSION,
			'exported'   => gmdate( 'c' ),
			'sort'       => CDM_Folders::is_manual() ? 'manual' : 'name',
			'categories' => array_map( function ( $c ) {
				return array( 'name' => $c['name'], 'color' => $c['color'] );
			}, $cats ),
			'folders'    => $folders,
			'files'      => $files,
		);
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="atelier-de-medios-estructura-' . gmdate( 'Ymd' ) . '.json"' );
		echo wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON de descarga.
		exit;
	}

	/** Importación por tandas: `step` = folders (categorías y carpetas) o files (asignaciones). */
	public static function ajax_import() {
		if ( ! check_ajax_referer( 'cdm_tools', 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission for this action.', 'atelier-de-medios' ) ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- nonce comprobado arriba; los datos se sanean al usarlos.
		$step  = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$items = isset( $_POST['items'] ) ? json_decode( wp_unslash( $_POST['items'] ), true ) : null;
		// phpcs:enable
		if ( ! is_array( $items ) || count( $items ) > 1000 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid import data.', 'atelier-de-medios' ) ), 400 );
		}
		if ( 'folders' === $step ) {
			$cat_ids = array();
			foreach ( CDM_Folders::categories() as $c ) {
				$cat_ids[ mb_strtolower( $c['name'] ) ] = (int) $c['id'];
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
			$cats = isset( $_POST['cats'] ) ? json_decode( wp_unslash( $_POST['cats'] ), true ) : array();
			foreach ( (array) $cats as $c ) {
				$name = isset( $c['name'] ) ? CDM_Folders::clean_name( $c['name'] ) : '';
				if ( '' === $name || isset( $cat_ids[ mb_strtolower( $name ) ] ) ) {
					continue;
				}
				$id = CDM_Folders::save_category( 0, $name, isset( $c['color'] ) ? (string) $c['color'] : '' );
				if ( ! is_wp_error( $id ) ) {
					$cat_ids[ mb_strtolower( $name ) ] = (int) $id;
				}
			}
			$before  = count( CDM_Folders::folders() );
			$touched = 0;
			foreach ( $items as $it ) {
				if ( empty( $it['path'] ) || ! is_array( $it['path'] ) ) {
					continue;
				}
				$id = CDM_Folders::ensure_path( $it['path'] );
				if ( ! $id || is_wp_error( $id ) ) {
					continue;
				}
				$touched++;
				$cn = isset( $it['cat'] ) ? mb_strtolower( (string) $it['cat'] ) : '';
				if ( '' !== $cn && isset( $cat_ids[ $cn ] ) && ! get_term_meta( $id, CDM_Folders::META_CAT, true ) ) {
					update_term_meta( $id, CDM_Folders::META_CAT, $cat_ids[ $cn ] );
				}
				if ( ! empty( $it['color'] ) && sanitize_hex_color( (string) $it['color'] ) && ! get_term_meta( $id, CDM_Folders::META_COLOR, true ) ) {
					CDM_Folders::set_color( $id, (string) $it['color'] );
				}
				if ( isset( $it['i'] ) && ! empty( $_POST['keep_order'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
					update_term_meta( $id, CDM_Folders::META_ORD, (int) $it['i'] );
				}
			}
			if ( ! empty( $_POST['keep_order'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				update_option( CDM_Folders::OPT_SORT, 'manual', false );
			}
			CDM_Folders::bump();
			wp_send_json_success( array( 'created' => max( 0, count( CDM_Folders::folders() ) - $before ), 'total' => $touched ) );
		}
		if ( 'files' === $step ) {
			$matched = 0;
			$missing = 0;
			$cache   = array();
			foreach ( $items as $it ) {
				if ( empty( $it['file'] ) || empty( $it['folder'] ) || ! is_array( $it['folder'] ) ) {
					continue;
				}
				$q = get_posts( array(
					'post_type'      => 'attachment',
					'post_status'    => 'any',
					'fields'         => 'ids',
					'posts_per_page' => 1,
					'meta_key'       => '_wp_attached_file', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- búsqueda puntual por ruta de archivo.
					'meta_value'     => sanitize_text_field( (string) $it['file'] ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				) );
				if ( ! $q ) {
					$missing++;
					continue;
				}
				$key = implode( "\x1f", $it['folder'] );
				if ( ! isset( $cache[ $key ] ) ) {
					$cache[ $key ] = CDM_Folders::ensure_path( $it['folder'] );
				}
				if ( $cache[ $key ] && ! is_wp_error( $cache[ $key ] ) ) {
					wp_set_object_terms( (int) $q[0], array( (int) $cache[ $key ] ), CDM_Folders::TAX );
					$matched++;
				}
			}
			CDM_Folders::bump();
			wp_send_json_success( array( 'matched' => $matched, 'missing' => $missing ) );
		}
		wp_send_json_error( array( 'message' => __( 'Unknown import step.', 'atelier-de-medios' ) ), 400 );
	}

	/**
	 * Busca adjuntos cuyo archivo ya no existe en el servidor (por tandas).
	 * Recibe offset y devuelve los que faltan, el total y el siguiente offset (o 0 si terminó).
	 */
	public static function ajax_orphans() {
		check_ajax_referer( 'cdm_tools', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'No permission.', 'atelier-de-medios' ) ), 403 );
		}
		$offset = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0;
		$batch  = 300;
		$ids    = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => $batch,
				'offset'         => $offset,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$missing = array();
		foreach ( $ids as $id ) {
			$file = get_attached_file( $id );
			if ( $file && ! file_exists( $file ) ) {
				$missing[] = array(
					'id'    => (int) $id,
					'title' => get_the_title( $id ),
					'file'  => (string) get_post_meta( $id, '_wp_attached_file', true ),
					'url'   => get_edit_post_link( $id, 'raw' ),
				);
			}
		}
		$counts = wp_count_posts( 'attachment' );
		wp_send_json_success(
			array(
				'missing' => $missing,
				'total'   => isset( $counts->inherit ) ? (int) $counts->inherit : 0,
				'next'    => count( $ids ) < $batch ? 0 : $offset + $batch,
			)
		);
	}

	/* ------------------------------------------------------------------ Interfaz */

	public static function enqueue( $hook ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'media_page_atelier-de-medios' !== $hook || ! isset( $_GET['tab'] ) || 'herramientas' !== $_GET['tab'] ) {
			return;
		}
		wp_enqueue_script( 'cdm-tools', CDM_URL . 'assets/js/cdm-tools.js', array( 'jquery' ), CDM_VERSION, true );
		wp_localize_script( 'cdm-tools', 'CDMT', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'cdm_tools' ),
			'i18n'    => array(
				'badFile'  => __( 'The file is not a valid Atelier de Medios export.', 'atelier-de-medios' ),
				'reading'  => __( 'Importing folders…', 'atelier-de-medios' ),
				/* translators: 1: processed items, 2: total items. */
				'progress' => __( 'Importing… %1$d of %2$d', 'atelier-de-medios' ),
				/* translators: 1: folders created, 2: files assigned, 3: files not found. */
				'done'     => __( 'Import complete: %1$d new folders, %2$d files assigned, %3$d files not found in this library.', 'atelier-de-medios' ),
				'error'    => __( 'The import could not be completed.', 'atelier-de-medios' ),
				/* translators: 1: files checked so far, 2: total files. */
				'scanning' => __( 'Checking… %1$d of %2$d', 'atelier-de-medios' ),
				/* translators: %d: number of files whose file is missing. */
				'foundN'   => __( 'Files whose file is missing on the server: %d', 'atelier-de-medios' ),
				'none'     => __( 'No missing files were found.', 'atelier-de-medios' ),
				'edit'     => __( 'Edit', 'atelier-de-medios' ),
			),
		) );
	}

	public static function render_tab() {
		$st = CDM_Folders::stats();
		?>
		<div class="cdm-stats">
			<div><strong><?php echo (int) $st['folders']; ?></strong><span><?php esc_html_e( 'Folders', 'atelier-de-medios' ); ?></span></div>
			<div><strong><?php echo (int) $st['empty']; ?></strong><span><?php esc_html_e( 'Empty folders', 'atelier-de-medios' ); ?></span></div>
			<div><strong><?php echo (int) $st['depth']; ?></strong><span><?php esc_html_e( 'Depth levels', 'atelier-de-medios' ); ?></span></div>
			<div><strong><?php echo (int) $st['files']; ?></strong><span><?php esc_html_e( 'Files', 'atelier-de-medios' ); ?></span></div>
			<div><strong><?php echo (int) $st['unfiled']; ?></strong><span><?php esc_html_e( 'No folder', 'atelier-de-medios' ); ?></span></div>
		</div>

		<h2><?php esc_html_e( 'Maintenance', 'atelier-de-medios' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Counters', 'atelier-de-medios' ); ?></th>
				<td>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'cdm_recount' ); ?>
						<input type="hidden" name="action" value="cdm_recount">
						<button type="submit" class="button"><?php esc_html_e( 'Recalculate folder counters', 'atelier-de-medios' ); ?></button>
						<p class="description"><?php esc_html_e( 'Use it if the number of files shown by a folder does not match its contents.', 'atelier-de-medios' ); ?></p>
					</form>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Empty folders', 'atelier-de-medios' ); ?></th>
				<td>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'cdm_tools_empty' ); ?>
						<input type="hidden" name="action" value="cdm_tools_empty">
						<button type="submit" class="button" <?php disabled( 0, (int) $st['empty'] ); ?> onclick="return confirm('<?php echo esc_js( __( 'Delete all empty folders? Folders with files, or with subfolders that have them, are not touched.', 'atelier-de-medios' ) ); ?>');">
							<?php
							/* translators: %d: number of empty folders. */
							echo esc_html( sprintf( __( 'Delete %d empty folders', 'atelier-de-medios' ), (int) $st['empty'] ) );
							?>
						</button>
						<p class="description"><?php esc_html_e( 'A folder is empty when neither it nor its subfolders contain files. No file is deleted.', 'atelier-de-medios' ); ?></p>
					</form>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Missing files', 'atelier-de-medios' ); ?></th>
				<td>
					<button type="button" class="button" id="cdm-t-scan"><?php esc_html_e( 'Look for missing files', 'atelier-de-medios' ); ?></button>
					<p class="description"><?php esc_html_e( 'Finds library entries whose file no longer exists on the server. Files stored outside the server by an offload plugin may be listed too. Nothing is deleted.', 'atelier-de-medios' ); ?></p>
					<div id="cdm-t-scan-out" class="cdm-callout" style="display:none"></div>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Export the structure', 'atelier-de-medios' ); ?></h2>
		<p><?php esc_html_e( 'Download a file with your folders, their categories and their order. It works as a backup of your organization and to take it to another site. Files are identified by their path inside uploads, so they are reassigned automatically if the other site has the same files.', 'atelier-de-medios' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'cdm_tools_export' ); ?>
			<input type="hidden" name="action" value="cdm_tools_export">
			<p><label><input type="checkbox" name="files" value="1" checked> <?php esc_html_e( 'Include which folder each file is in', 'atelier-de-medios' ); ?></label></p>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Download structure (.json)', 'atelier-de-medios' ); ?></button>
		</form>

		<h2><?php esc_html_e( 'Import a structure', 'atelier-de-medios' ); ?></h2>
		<p><?php esc_html_e( 'Upload a previously exported file. Folders that already exist are reused (not duplicated) and files that cannot be found are skipped.', 'atelier-de-medios' ); ?></p>
		<p>
			<input type="file" id="cdm-t-file" accept=".json,application/json">
		</p>
		<p><label><input type="checkbox" id="cdm-t-order" checked> <?php esc_html_e( 'Keep the folder order', 'atelier-de-medios' ); ?></label></p>
		<p><button type="button" class="button button-primary" id="cdm-t-go" disabled><?php esc_html_e( 'Import', 'atelier-de-medios' ); ?></button></p>
		<div id="cdm-t-out" class="cdm-callout" style="display:none"></div>
		<?php
	}
}
