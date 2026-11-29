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
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'tab' => 'herramientas' ), $args ), admin_url( 'upload.php?page=atelier-de-medios' ) );
	}

	private static function guard_post( $action ) {
		check_admin_referer( $action );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sin permisos.', 'atelier-de-medios' ), 403 );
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
			wp_send_json_error( array( 'message' => __( 'No tienes permiso para esta acción.', 'atelier-de-medios' ) ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- nonce comprobado arriba; los datos se sanean al usarlos.
		$step  = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$items = isset( $_POST['items'] ) ? json_decode( wp_unslash( $_POST['items'] ), true ) : null;
		// phpcs:enable
		if ( ! is_array( $items ) || count( $items ) > 1000 ) {
			wp_send_json_error( array( 'message' => __( 'Datos de importación no válidos.', 'atelier-de-medios' ) ), 400 );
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
		wp_send_json_error( array( 'message' => __( 'Paso de importación desconocido.', 'atelier-de-medios' ) ), 400 );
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
				'badFile'  => __( 'El archivo no es una exportación válida de Atelier de Medios.', 'atelier-de-medios' ),
				'reading'  => __( 'Importando carpetas…', 'atelier-de-medios' ),
				/* translators: 1: processed items, 2: total items. */
				'progress' => __( 'Importando… %1$d de %2$d', 'atelier-de-medios' ),
				/* translators: 1: folders created, 2: files assigned, 3: files not found. */
				'done'     => __( 'Importación completada: %1$d carpetas nuevas, %2$d archivos asignados, %3$d archivos no encontrados en esta biblioteca.', 'atelier-de-medios' ),
				'error'    => __( 'No se pudo completar la importación.', 'atelier-de-medios' ),
			),
		) );
	}

	public static function render_tab() {
		$st = CDM_Folders::stats();
		?>
		<div class="cdm-stats">
			<div><strong><?php echo (int) $st['folders']; ?></strong><span><?php esc_html_e( 'Carpetas', 'atelier-de-medios' ); ?></span></div>
			<div><strong><?php echo (int) $st['empty']; ?></strong><span><?php esc_html_e( 'Carpetas vacías', 'atelier-de-medios' ); ?></span></div>
			<div><strong><?php echo (int) $st['depth']; ?></strong><span><?php esc_html_e( 'Niveles de profundidad', 'atelier-de-medios' ); ?></span></div>
			<div><strong><?php echo (int) $st['files']; ?></strong><span><?php esc_html_e( 'Archivos', 'atelier-de-medios' ); ?></span></div>
			<div><strong><?php echo (int) $st['unfiled']; ?></strong><span><?php esc_html_e( 'Sin carpeta', 'atelier-de-medios' ); ?></span></div>
		</div>

		<h2><?php esc_html_e( 'Mantenimiento', 'atelier-de-medios' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Contadores', 'atelier-de-medios' ); ?></th>
				<td>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'cdm_recount' ); ?>
						<input type="hidden" name="action" value="cdm_recount">
						<button type="submit" class="button"><?php esc_html_e( 'Recalcular contadores de carpetas', 'atelier-de-medios' ); ?></button>
						<p class="description"><?php esc_html_e( 'Úsalo si el número de archivos que muestra una carpeta no coincide con su contenido.', 'atelier-de-medios' ); ?></p>
					</form>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Carpetas vacías', 'atelier-de-medios' ); ?></th>
				<td>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'cdm_tools_empty' ); ?>
						<input type="hidden" name="action" value="cdm_tools_empty">
						<button type="submit" class="button" <?php disabled( 0, (int) $st['empty'] ); ?> onclick="return confirm('<?php echo esc_js( __( '¿Eliminar todas las carpetas vacías? Las carpetas con archivos, o con subcarpetas que los tengan, no se tocan.', 'atelier-de-medios' ) ); ?>');">
							<?php
							/* translators: %d: number of empty folders. */
							echo esc_html( sprintf( __( 'Eliminar %d carpetas vacías', 'atelier-de-medios' ), (int) $st['empty'] ) );
							?>
						</button>
						<p class="description"><?php esc_html_e( 'Una carpeta está vacía cuando ni ella ni sus subcarpetas contienen archivos. No se borra ningún archivo.', 'atelier-de-medios' ); ?></p>
					</form>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Exportar la estructura', 'atelier-de-medios' ); ?></h2>
		<p><?php esc_html_e( 'Descarga un archivo con tus carpetas, sus categorías y el orden. Sirve de copia de la organización y para llevarla a otra web. Los archivos se identifican por su ruta dentro de uploads, de modo que se reasignan solos si la otra web tiene los mismos archivos.', 'atelier-de-medios' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'cdm_tools_export' ); ?>
			<input type="hidden" name="action" value="cdm_tools_export">
			<p><label><input type="checkbox" name="files" value="1" checked> <?php esc_html_e( 'Incluir en qué carpeta está cada archivo', 'atelier-de-medios' ); ?></label></p>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Descargar estructura (.json)', 'atelier-de-medios' ); ?></button>
		</form>

		<h2><?php esc_html_e( 'Importar una estructura', 'atelier-de-medios' ); ?></h2>
		<p><?php esc_html_e( 'Carga un archivo exportado antes. Las carpetas que ya existen se reutilizan (no se duplican) y los archivos que no se encuentren se omiten.', 'atelier-de-medios' ); ?></p>
		<p>
			<input type="file" id="cdm-t-file" accept=".json,application/json">
		</p>
		<p><label><input type="checkbox" id="cdm-t-order" checked> <?php esc_html_e( 'Conservar el orden de las carpetas', 'atelier-de-medios' ); ?></label></p>
		<p><button type="button" class="button button-primary" id="cdm-t-go" disabled><?php esc_html_e( 'Importar', 'atelier-de-medios' ); ?></button></p>
		<div id="cdm-t-out" class="cdm-callout" style="display:none"></div>
		<?php
	}
}
