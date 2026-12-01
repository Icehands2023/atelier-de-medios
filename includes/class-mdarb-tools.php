<?php
/**
 * Pestaña «Herramientas»: mantenimiento, exportar e importar la estructura de carpetas.
 */
defined( 'ABSPATH' ) || exit;

class MDARB_Tools {

	const FORMAT = 'mediarbor-structure';

	public static function init() {
		add_action( 'admin_post_mdarb_recount', array( __CLASS__, 'post_recount' ) );
		add_action( 'admin_post_mdarb_tools_empty', array( __CLASS__, 'post_empty' ) );
		add_action( 'admin_post_mdarb_tools_export', array( __CLASS__, 'post_export' ) );
		add_action( 'wp_ajax_mdarb_tools_import', array( __CLASS__, 'ajax_import' ) );
		add_action( 'wp_ajax_mdarb_tools_orphans', array( __CLASS__, 'ajax_orphans' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'tab' => 'herramientas' ), $args ), admin_url( 'upload.php?page=mediarbor' ) );
	}

	private static function guard_post( $action ) {
		check_admin_referer( $action );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No permission.', 'mediarbor' ), 403 );
		}
	}

	/* ------------------------------------------------------------------ Acciones */

	public static function post_recount() {
		self::guard_post( 'mdarb_recount' );
		MDARB_Folders::recount();
		MDARB_Folders::bump();
		wp_safe_redirect( self::url( array( 'mdarb_msg' => 'recount' ) ) );
		exit;
	}

	public static function post_empty() {
		self::guard_post( 'mdarb_tools_empty' );
		MDARB_Folders::recount();
		$n = 0;
		foreach ( MDARB_Folders::empty_folders() as $id ) {
			if ( true === MDARB_Folders::delete( $id ) ) {
				$n++;
			}
		}
		wp_safe_redirect( self::url( array( 'mdarb_msg' => 'empty', 'mdarb_n' => $n ) ) );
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
		self::guard_post( 'mdarb_tools_export' );
		$with_files = ! empty( $_POST['files'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce comprobado en guard_post().
		$all        = MDARB_Folders::folders();
		$by         = array();
		foreach ( $all as $f ) {
			$by[ $f['id'] ] = $f;
		}
		$cats    = MDARB_Folders::categories();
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
				$objs = get_objects_in_term( $f['id'], MDARB_Folders::TAX );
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
			'plugin'     => MDARB_VERSION,
			'exported'   => gmdate( 'c' ),
			'sort'       => MDARB_Folders::is_manual() ? 'manual' : 'name',
			'categories' => array_map( function ( $c ) {
				return array( 'name' => $c['name'], 'color' => $c['color'] );
			}, $cats ),
			'folders'    => $folders,
			'files'      => $files,
		);
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="mediarbor-estructura-' . gmdate( 'Ymd' ) . '.json"' );
		echo wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON de descarga.
		exit;
	}

	/**
	 * Lee un campo POST con JSON (nonce ya comprobado), lo decodifica y sanea de forma recursiva.
	 *
	 * @param string $key     Nombre del campo.
	 * @param mixed  $default Valor si falta o no es JSON válido.
	 * @return mixed
	 */
	private static function post_json( $key, $default ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce comprobado por el llamador.
		$raw = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se sanea justo debajo.
		$dec = json_decode( $raw, true );
		return is_array( $dec ) ? MDARB_Folders::deep_clean( $dec ) : $default;
	}

	/** Importación por tandas: `step` = folders (categorías y carpetas) o files (asignaciones). */
	public static function ajax_import() {
		if ( ! check_ajax_referer( 'mdarb_tools', 'nonce', false ) || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission for this action.', 'mediarbor' ) ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce comprobado arriba.
		$step  = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$items = self::post_json( 'items', null );
		// phpcs:enable
		if ( ! is_array( $items ) || count( $items ) > 1000 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid import data.', 'mediarbor' ) ), 400 );
		}
		if ( 'folders' === $step ) {
			$cat_ids = array();
			foreach ( MDARB_Folders::categories() as $c ) {
				$cat_ids[ mb_strtolower( $c['name'] ) ] = (int) $c['id'];
			}
			$cats = self::post_json( 'cats', array() );
			foreach ( (array) $cats as $c ) {
				$name = isset( $c['name'] ) ? MDARB_Folders::clean_name( $c['name'] ) : '';
				if ( '' === $name || isset( $cat_ids[ mb_strtolower( $name ) ] ) ) {
					continue;
				}
				$id = MDARB_Folders::save_category( 0, $name, isset( $c['color'] ) ? (string) $c['color'] : '' );
				if ( ! is_wp_error( $id ) ) {
					$cat_ids[ mb_strtolower( $name ) ] = (int) $id;
				}
			}
			$before  = count( MDARB_Folders::folders() );
			$touched = 0;
			foreach ( $items as $it ) {
				if ( empty( $it['path'] ) || ! is_array( $it['path'] ) ) {
					continue;
				}
				$id = MDARB_Folders::ensure_path( $it['path'] );
				if ( ! $id || is_wp_error( $id ) ) {
					continue;
				}
				$touched++;
				$cn = isset( $it['cat'] ) ? mb_strtolower( (string) $it['cat'] ) : '';
				if ( '' !== $cn && isset( $cat_ids[ $cn ] ) && ! get_term_meta( $id, MDARB_Folders::META_CAT, true ) ) {
					update_term_meta( $id, MDARB_Folders::META_CAT, $cat_ids[ $cn ] );
				}
				if ( ! empty( $it['color'] ) && sanitize_hex_color( (string) $it['color'] ) && ! get_term_meta( $id, MDARB_Folders::META_COLOR, true ) ) {
					MDARB_Folders::set_color( $id, (string) $it['color'] );
				}
				if ( isset( $it['i'] ) && ! empty( $_POST['keep_order'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
					update_term_meta( $id, MDARB_Folders::META_ORD, (int) $it['i'] );
				}
			}
			if ( ! empty( $_POST['keep_order'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				update_option( MDARB_Folders::OPT_SORT, 'manual', false );
			}
			MDARB_Folders::bump();
			wp_send_json_success( array( 'created' => max( 0, count( MDARB_Folders::folders() ) - $before ), 'total' => $touched ) );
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
					$cache[ $key ] = MDARB_Folders::ensure_path( $it['folder'] );
				}
				if ( $cache[ $key ] && ! is_wp_error( $cache[ $key ] ) ) {
					wp_set_object_terms( (int) $q[0], array( (int) $cache[ $key ] ), MDARB_Folders::TAX );
					$matched++;
				}
			}
			MDARB_Folders::bump();
			wp_send_json_success( array( 'matched' => $matched, 'missing' => $missing ) );
		}
		wp_send_json_error( array( 'message' => __( 'Unknown import step.', 'mediarbor' ) ), 400 );
	}

	/**
	 * Busca adjuntos cuyo archivo ya no existe en el servidor (por tandas).
	 * Recibe offset y devuelve los que faltan, el total y el siguiente offset (o 0 si terminó).
	 */
	public static function ajax_orphans() {
		check_ajax_referer( 'mdarb_tools', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'No permission.', 'mediarbor' ) ), 403 );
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
		if ( 'media_page_mediarbor' !== $hook || ! isset( $_GET['tab'] ) || 'herramientas' !== $_GET['tab'] ) {
			return;
		}
		wp_enqueue_script( 'mediarbor-tools', MDARB_URL . 'assets/js/mediarbor-tools.js', array( 'jquery' ), MDARB_VERSION, true );
		wp_localize_script( 'mediarbor-tools', 'MDARBT', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'mdarb_tools' ),
			'i18n'    => array(
				'badFile'  => __( 'The file is not a valid Mediarbor export.', 'mediarbor' ),
				'reading'  => __( 'Importing folders…', 'mediarbor' ),
				/* translators: 1: processed items, 2: total items. */
				'progress' => __( 'Importing… %1$d of %2$d', 'mediarbor' ),
				/* translators: 1: folders created, 2: files assigned, 3: files not found. */
				'done'     => __( 'Import complete: %1$d new folders, %2$d files assigned, %3$d files not found in this library.', 'mediarbor' ),
				'error'    => __( 'The import could not be completed.', 'mediarbor' ),
				/* translators: 1: files checked so far, 2: total files. */
				'scanning' => __( 'Checking… %1$d of %2$d', 'mediarbor' ),
				/* translators: %d: number of files whose file is missing. */
				'foundN'   => __( 'Files whose file is missing on the server: %d', 'mediarbor' ),
				'none'     => __( 'No missing files were found.', 'mediarbor' ),
				'edit'     => __( 'Edit', 'mediarbor' ),
			),
		) );
	}

	public static function render_tab() {
		$st = MDARB_Folders::stats();
		?>
		<div class="cdm-stats">
			<div><strong><?php echo (int) $st['folders']; ?></strong><span><?php esc_html_e( 'Folders', 'mediarbor' ); ?></span></div>
			<div><strong><?php echo (int) $st['empty']; ?></strong><span><?php esc_html_e( 'Empty folders', 'mediarbor' ); ?></span></div>
			<div><strong><?php echo (int) $st['depth']; ?></strong><span><?php esc_html_e( 'Depth levels', 'mediarbor' ); ?></span></div>
			<div><strong><?php echo (int) $st['files']; ?></strong><span><?php esc_html_e( 'Files', 'mediarbor' ); ?></span></div>
			<div><strong><?php echo (int) $st['unfiled']; ?></strong><span><?php esc_html_e( 'No folder', 'mediarbor' ); ?></span></div>
		</div>

		<h2><?php esc_html_e( 'Maintenance', 'mediarbor' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Counters', 'mediarbor' ); ?></th>
				<td>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'mdarb_recount' ); ?>
						<input type="hidden" name="action" value="mdarb_recount">
						<button type="submit" class="button"><?php esc_html_e( 'Recalculate folder counters', 'mediarbor' ); ?></button>
						<p class="description"><?php esc_html_e( 'Use it if the number of files shown by a folder does not match its contents.', 'mediarbor' ); ?></p>
					</form>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Empty folders', 'mediarbor' ); ?></th>
				<td>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'mdarb_tools_empty' ); ?>
						<input type="hidden" name="action" value="mdarb_tools_empty">
						<button type="submit" class="button" <?php disabled( 0, (int) $st['empty'] ); ?> onclick="return confirm('<?php echo esc_js( __( 'Delete all empty folders? Folders with files, or with subfolders that have them, are not touched.', 'mediarbor' ) ); ?>');">
							<?php
							/* translators: %d: number of empty folders. */
							echo esc_html( sprintf( __( 'Delete %d empty folders', 'mediarbor' ), (int) $st['empty'] ) );
							?>
						</button>
						<p class="description"><?php esc_html_e( 'A folder is empty when neither it nor its subfolders contain files. No file is deleted.', 'mediarbor' ); ?></p>
					</form>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Missing files', 'mediarbor' ); ?></th>
				<td>
					<button type="button" class="button" id="cdm-t-scan"><?php esc_html_e( 'Look for missing files', 'mediarbor' ); ?></button>
					<p class="description"><?php esc_html_e( 'Finds library entries whose file no longer exists on the server. Files stored outside the server by an offload plugin may be listed too. Nothing is deleted.', 'mediarbor' ); ?></p>
					<div id="cdm-t-scan-out" class="cdm-callout" style="display:none"></div>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Export the structure', 'mediarbor' ); ?></h2>
		<p><?php esc_html_e( 'Download a file with your folders, their categories and their order. It works as a backup of your organization and to take it to another site. Files are identified by their path inside uploads, so they are reassigned automatically if the other site has the same files.', 'mediarbor' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'mdarb_tools_export' ); ?>
			<input type="hidden" name="action" value="mdarb_tools_export">
			<p><label><input type="checkbox" name="files" value="1" checked> <?php esc_html_e( 'Include which folder each file is in', 'mediarbor' ); ?></label></p>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Download structure (.json)', 'mediarbor' ); ?></button>
		</form>

		<h2><?php esc_html_e( 'Import a structure', 'mediarbor' ); ?></h2>
		<p><?php esc_html_e( 'Upload a previously exported file. Folders that already exist are reused (not duplicated) and files that cannot be found are skipped.', 'mediarbor' ); ?></p>
		<p>
			<input type="file" id="cdm-t-file" accept=".json,application/json">
		</p>
		<p><label><input type="checkbox" id="cdm-t-order" checked> <?php esc_html_e( 'Keep the folder order', 'mediarbor' ); ?></label></p>
		<p><button type="button" class="button button-primary" id="cdm-t-go" disabled><?php esc_html_e( 'Import', 'mediarbor' ); ?></button></p>
		<div id="cdm-t-out" class="cdm-callout" style="display:none"></div>
		<?php
	}
}
