<?php
/**
 * Carga de recursos (ventana de medios en admin y constructores) y página de ajustes.
 */
defined( 'ABSPATH' ) || exit;

class CDM_Admin {

	private static $localized = false;

	public static function init() {
		// Se dispara siempre que alguien llama a wp_enqueue_media(): admin, Elementor, Divi Visual Builder, Gutenberg…
		add_action( 'wp_enqueue_media', array( __CLASS__, 'enqueue_media_ui' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_list_ui' ) );

		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_cdm_cat_save', array( __CLASS__, 'post_cat_save' ) );
		add_action( 'admin_post_cdm_cat_delete', array( __CLASS__, 'post_cat_delete' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CDM_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/* ------------------------------------------------------------------ Recursos */

	public static function enqueue_media_ui() {
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		if ( ! is_admin() && ! get_option( 'cdm_builders', 1 ) ) {
			return;
		}
		self::enqueue( 'media' );
	}

	public static function enqueue_list_ui( $hook ) {
		if ( 'media_page_atelier-de-medios' === $hook ) {
			wp_enqueue_style( 'cdm', CDM_URL . 'assets/css/cdm.css', array(), CDM_VERSION );
			return;
		}
		if ( 'upload.php' !== $hook || ! current_user_can( 'upload_files' ) ) {
			return;
		}
		if ( wp_script_is( 'cdm', 'enqueued' ) ) { // modo rejilla: ya cargado por wp_enqueue_media.
			return;
		}
		self::enqueue( 'list' );
	}

	private static function enqueue( $mode ) {
		$deps = 'media' === $mode ? array( 'jquery', 'media-views' ) : array( 'jquery' );
		wp_enqueue_style( 'cdm', CDM_URL . 'assets/css/cdm.css', array(), CDM_VERSION );
		wp_enqueue_script( 'cdm', CDM_URL . 'assets/js/cdm.js', $deps, CDM_VERSION, true );
		if ( self::$localized ) {
			return;
		}
		self::$localized = true;

		$current = 'all';
		if ( isset( $_GET['cdm_folder'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$current = sanitize_text_field( wp_unslash( $_GET['cdm_folder'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( '0' === $current ) {
				$current = 'none';
			}
		}

		$data = array_merge(
			CDM_Folders::payload(),
			array(
				'mode'      => $mode,
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'cdm_nonce' ),
				'canManage' => CDM_Folders::can_manage(),
				'upload'    => array(
					'url'   => admin_url( 'async-upload.php' ),
					'nonce' => wp_create_nonce( 'media-form' ),
					'max'   => (int) wp_max_upload_size(),
				),
				'current'   => $current,
				'settings'  => current_user_can( 'manage_options' ) ? admin_url( 'upload.php?page=atelier-de-medios&tab=ajustes' ) : '',
				'i18n'      => self::i18n(),
			)
		);
		wp_localize_script( 'cdm', 'CDM', $data );
	}

	private static function i18n() {
		return array(
			'folders'        => __( 'Folders', 'atelier-de-medios' ),
			'all'            => __( 'All files', 'atelier-de-medios' ),
			'none'           => __( 'No folder', 'atelier-de-medios' ),
			'newFolder'      => __( 'New folder', 'atelier-de-medios' ),
			'newSub'         => __( 'New subfolder', 'atelier-de-medios' ),
			'rename'         => __( 'Rename', 'atelier-de-medios' ),
			'setCat'         => __( 'Change category', 'atelier-de-medios' ),
			'moveTo'         => __( 'Move to…', 'atelier-de-medios' ),
			'folderColor'    => __( 'Folder color…', 'atelier-de-medios' ),
			'colorInherit'   => __( 'Use the category color', 'atelier-de-medios' ),
			'pin'            => __( 'Pin to top', 'atelier-de-medios' ),
			'unpin'          => __( 'Unpin', 'atelier-de-medios' ),
			'favorites'      => __( 'Favorites', 'atelier-de-medios' ),
			'del'            => __( 'Delete folder', 'atelier-de-medios' ),
			'name'           => __( 'Name', 'atelier-de-medios' ),
			'parent'         => __( 'Parent folder', 'atelier-de-medios' ),
			'root'           => __( '(Root)', 'atelier-de-medios' ),
			'category'       => __( 'Category', 'atelier-de-medios' ),
			'noCategory'     => __( 'No category', 'atelier-de-medios' ),
			'newCategory'    => __( 'New category…', 'atelier-de-medios' ),
			'manageCats'     => __( 'Manage categories', 'atelier-de-medios' ),
			'catName'        => __( 'Category name', 'atelier-de-medios' ),
			'color'          => __( 'Color', 'atelier-de-medios' ),
			'create'         => __( 'Create', 'atelier-de-medios' ),
			'save'           => __( 'Save', 'atelier-de-medios' ),
			'cancel'         => __( 'Cancel', 'atelier-de-medios' ),
			'delete'         => __( 'Delete', 'atelier-de-medios' ),
			'search'         => __( 'Search folder…', 'atelier-de-medios' ),
			'allCats'        => __( 'All', 'atelier-de-medios' ),
			'filterCat'      => __( 'Filter by category', 'atelier-de-medios' ),
			'collapse'       => __( 'Hide folders', 'atelier-de-medios' ),
			'expand'         => __( 'Show folders', 'atelier-de-medios' ),
			'expandAll'      => __( 'Expand all', 'atelier-de-medios' ),
			'collapseAll'    => __( 'Collapse all', 'atelier-de-medios' ),
			'noResults'      => __( 'No folder matches.', 'atelier-de-medios' ),
			'empty'          => __( 'There are no folders yet. Create the first one with “+”.', 'atelier-de-medios' ),
			/* translators: %s: folder name. */
			'confirmDelete'  => __( 'Delete the folder “%s”? Files are NOT deleted: they will become “No folder”. Subfolders will move up one level.', 'atelier-de-medios' ),
			/* translators: %s: category name. */
			'confirmDelCat'  => __( 'Delete the category “%s”? Folders using it will be left without a category.', 'atelier-de-medios' ),
			'moved'          => __( 'Moved', 'atelier-de-medios' ),
			'error'          => __( 'The action could not be completed.', 'atelier-de-medios' ),
			/* translators: %d: number of files. */
			'dragFiles'      => __( '%d files', 'atelier-de-medios' ),
			'dragFile'       => __( '1 file', 'atelier-de-medios' ),
			'moveHere'       => __( 'Move to this folder', 'atelier-de-medios' ),
			'uploadTo'       => __( 'Uploads will go to:', 'atelier-de-medios' ),
			'undo'           => __( 'Undo', 'atelier-de-medios' ),
			'undone'         => __( 'Action undone', 'atelier-de-medios' ),
			'deletedFolder'  => __( 'Folder deleted', 'atelier-de-medios' ),
			'movedFolder'    => __( 'Folder moved', 'atelier-de-medios' ),
			/* translators: %d: number of folders moved. */
			'movedFolders'   => __( '%d folders moved', 'atelier-de-medios' ),
			/* translators: %d: number of files left to delete. */
			'purging'        => __( 'Deleting files… %d left', 'atelier-de-medios' ),
			/* translators: %d: number of files that could not be deleted. */
			'purgeBlocked'   => __( '%d files could not be deleted due to missing permissions and were left without a folder', 'atelier-de-medios' ),
			'moveUp'         => __( 'Move up', 'atelier-de-medios' ),
			'moveDown'       => __( 'Move down', 'atelier-de-medios' ),
			'reordered'      => __( 'Order updated', 'atelier-de-medios' ),
			'purgeFiles'     => __( 'Also delete the files in these folders and their subfolders (permanent, cannot be undone)', 'atelier-de-medios' ),
			'selectMode'     => __( 'Select several folders', 'atelier-de-medios' ),
			/* translators: %d: number of selected folders. */
			'selCount'       => __( '%d selected', 'atelier-de-medios' ),
			'selAll'         => __( 'All', 'atelier-de-medios' ),
			'selClear'       => __( 'Cancel', 'atelier-de-medios' ),
			/* translators: %d: number of folders to delete. */
			'confirmDelMany' => __( 'Delete %d folders? Files are NOT deleted: they will become “No folder”. Subfolders that are not selected will move up one level.', 'atelier-de-medios' ),
			/* translators: %d: number of folders deleted. */
			'deletedMany'    => __( '%d folders deleted', 'atelier-de-medios' ),
			/* translators: %d: number of selected folders. */
			'menuDelMany'    => __( 'Delete %d selected folders', 'atelier-de-medios' ),
			'impReading'     => __( 'Reading folders…', 'atelier-de-medios' ),
			/* translators: 1: files uploaded so far, 2: total files. */
			'impUploading'   => __( 'Uploading %1$d of %2$d', 'atelier-de-medios' ),
			'impDone'        => __( 'Import complete', 'atelier-de-medios' ),
			/* translators: 1: number of files uploaded, 2: number of new folders. */
			'impSummary'     => __( '%1$d files uploaded · %2$d new folders', 'atelier-de-medios' ),
			/* translators: %d: number of files that failed. */
			'impFailed'      => __( '%d files could not be uploaded:', 'atelier-de-medios' ),
			/* translators: %d: number of skipped files. */
			'impSkipped'     => __( 'Skipped (file type not allowed or too large): %d', 'atelier-de-medios' ),
			'impNoManage'    => __( 'You do not have permission to create folders, so a structure cannot be imported.', 'atelier-de-medios' ),
			'impNothing'     => __( 'There are no files to import.', 'atelier-de-medios' ),
			'impNoUploader'  => __( 'The WordPress uploader is not available on this screen.', 'atelier-de-medios' ),
			'impClose'       => __( 'Close', 'atelier-de-medios' ),
			'impPause'       => __( 'Pause', 'atelier-de-medios' ),
			'impResume'      => __( 'Resume', 'atelier-de-medios' ),
			'impCancel'      => __( 'Cancel import', 'atelier-de-medios' ),
			'impRetry'       => __( 'Retry failed', 'atelier-de-medios' ),
			'impCancelled'   => __( 'Import cancelled', 'atelier-de-medios' ),
			'impPaused'      => __( 'Paused', 'atelier-de-medios' ),
			/* translators: %d: number of files skipped because they already exist in the folder. */
			'impDup'         => __( 'Already in the folder (skipped): %d', 'atelier-de-medios' ),
		);
	}

	/* ------------------------------------------------------------------ Ajustes */

	public static function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'upload.php?page=atelier-de-medios&tab=ajustes' ) ) . '">' . esc_html__( 'Settings', 'atelier-de-medios' ) . '</a>',
			'<a href="' . esc_url( admin_url( 'upload.php?page=atelier-de-medios' ) ) . '"><strong>' . esc_html__( 'User guide', 'atelier-de-medios' ) . '</strong></a>'
		);
		return $links;
	}

	public static function menu() {
		add_submenu_page( 'upload.php', __( 'Atelier de Medios', 'atelier-de-medios' ), __( 'Atelier de Medios', 'atelier-de-medios' ), 'manage_options', 'atelier-de-medios', array( __CLASS__, 'render_page' ) );
	}

	public static function register_settings() {
		if ( class_exists( 'CDM_I18n' ) ) {
			register_setting( 'cdm_settings', 'cdm_lang', array(
				'type'              => 'string',
				'default'           => 'auto',
				'sanitize_callback' => function ( $v ) {
					return ( 'auto' === $v || isset( CDM_I18n::languages()[ $v ] ) ) ? $v : 'auto';
				},
			) );
		}
		register_setting( 'cdm_settings', 'cdm_manage_roles', array(
			'type'              => 'array',
			'default'           => array(),
			'sanitize_callback' => function ( $v ) {
				$known = array_keys( wp_roles()->roles );
				return is_array( $v ) ? array_values( array_intersect( array_map( 'sanitize_key', $v ), $known ) ) : array();
			},
		) );
		register_setting( 'cdm_settings', 'cdm_manage_cap', array(
			'type'              => 'string',
			'default'           => 'edit_others_posts',
			'sanitize_callback' => function ( $v ) {
				return in_array( $v, array( 'manage_options', 'edit_others_posts', 'upload_files' ), true ) ? $v : 'edit_others_posts';
			},
		) );
		register_setting( 'cdm_settings', 'cdm_sort', array(
			'type'              => 'string',
			'default'           => 'name',
			'sanitize_callback' => function ( $v ) {
				return 'manual' === $v ? 'manual' : 'name';
			},
		) );
		register_setting( 'cdm_settings', 'cdm_rule_mode', array(
			'type'              => 'string',
			'default'           => 'none',
			'sanitize_callback' => function ( $v ) {
				return in_array( $v, array( 'none', 'type', 'date', 'user' ), true ) ? $v : 'none';
			},
		) );
		add_action( 'update_option_cdm_sort', array( 'CDM_Folders', 'bump' ) );
		foreach ( array( 'cdm_include_children' => 0, 'cdm_rule_product' => 0, 'cdm_builders' => 1, 'cdm_delete_data' => 0 ) as $k => $def ) {
			register_setting( 'cdm_settings', $k, array(
				'type'              => 'integer',
				'default'           => $def,
				'sanitize_callback' => function ( $v ) {
					return empty( $v ) ? 0 : 1;
				},
			) );
		}
	}

	private static function page_url( $args = array() ) {
		return add_query_arg( array_merge( array( 'tab' => 'ajustes' ), $args ), admin_url( 'upload.php?page=atelier-de-medios' ) );
	}

	public static function post_cat_save() {
		check_admin_referer( 'cdm_cat' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No permission.', 'atelier-de-medios' ), 403 );
		}
		$r = CDM_Folders::save_category(
			isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0,
			isset( $_POST['name'] ) ? wp_unslash( $_POST['name'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se sanea en save_category().
			isset( $_POST['color'] ) ? sanitize_text_field( wp_unslash( $_POST['color'] ) ) : ''
		);
		wp_safe_redirect( self::page_url( is_wp_error( $r ) ? array( 'cdm_msg' => 'err', 'cdm_err' => rawurlencode( $r->get_error_message() ) ) : array( 'cdm_msg' => 'cat' ) ) );
		exit;
	}

	public static function post_cat_delete() {
		check_admin_referer( 'cdm_cat' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No permission.', 'atelier-de-medios' ), 403 );
		}
		CDM_Folders::delete_category( isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0 );
		wp_safe_redirect( self::page_url( array( 'cdm_msg' => 'catdel' ) ) );
		exit;
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap   = get_option( 'cdm_manage_cap', 'edit_others_posts' );
		$msg   = isset( $_GET['cdm_msg'] ) ? sanitize_key( wp_unslash( $_GET['cdm_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$err   = isset( $_GET['cdm_err'] ) ? sanitize_text_field( rawurldecode( sanitize_text_field( wp_unslash( $_GET['cdm_err'] ) ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$notes = array(
			'cat'     => __( 'Category saved.', 'atelier-de-medios' ),
			'catdel'  => __( 'Category deleted.', 'atelier-de-medios' ),
			'recount' => __( 'Counters recalculated.', 'atelier-de-medios' ),
			'empty'   => sprintf(
				/* translators: %d: number of folders deleted. */
				__( 'Empty folders deleted: %d.', 'atelier-de-medios' ),
				isset( $_GET['cdm_n'] ) ? absint( $_GET['cdm_n'] ) : 0 // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			),
		);
		$cats  = CDM_Folders::categories();
		$tot   = CDM_Folders::counts();
		$n_f   = count( CDM_Folders::folders() );
		$tab   = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'guia'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab   = in_array( $tab, array( 'ajustes', 'herramientas', 'importar', 'novedades' ), true ) ? $tab : 'guia';
		?>
		<div class="wrap cdm-settings">
			<div class="cdm-hero">
				<img src="<?php echo esc_url( CDM_URL . 'assets/img/icon.svg' ); ?>" width="84" height="84" alt="">
				<div>
					<h1><?php esc_html_e( 'Atelier de Medios', 'atelier-de-medios' ); ?> <small>v<?php echo esc_html( CDM_VERSION ); ?></small></h1>
					<p><?php esc_html_e( 'Your media library, organized your way: folders, categories and drag and drop, also inside Divi, Elementor and Gutenberg.', 'atelier-de-medios' ); ?></p>
				</div>
			</div>
			<nav class="nav-tab-wrapper cdm-tabs">
				<a class="nav-tab <?php echo 'guia' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'upload.php?page=atelier-de-medios&tab=guia' ) ); ?>"><?php esc_html_e( 'User guide', 'atelier-de-medios' ); ?></a>
				<a class="nav-tab <?php echo 'ajustes' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'upload.php?page=atelier-de-medios&tab=ajustes' ) ); ?>"><?php esc_html_e( 'Settings and categories', 'atelier-de-medios' ); ?></a>
				<a class="nav-tab <?php echo 'herramientas' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'upload.php?page=atelier-de-medios&tab=herramientas' ) ); ?>"><?php esc_html_e( 'Tools', 'atelier-de-medios' ); ?></a>
				<a class="nav-tab <?php echo 'importar' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'upload.php?page=atelier-de-medios&tab=importar' ) ); ?>"><?php esc_html_e( 'Import from FileBird', 'atelier-de-medios' ); ?></a>
				<a class="nav-tab <?php echo 'novedades' === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'upload.php?page=atelier-de-medios&tab=novedades' ) ); ?>"><?php esc_html_e( 'What’s new', 'atelier-de-medios' ); ?></a>
			</nav>

			<?php if ( 'err' === $msg && $err ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $err ); ?></p></div>
			<?php elseif ( isset( $notes[ $msg ] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $notes[ $msg ] ); ?></p></div>
			<?php endif; ?>

			<?php if ( 'guia' === $tab ) : ?>
				<?php self::render_guide( $n_f, $tot ); ?>
			<?php elseif ( 'herramientas' === $tab ) : ?>
				<?php CDM_Tools::render_tab(); ?>
			<?php elseif ( 'importar' === $tab ) : ?>
				<?php CDM_Import::render_tab(); ?>
			<?php elseif ( 'novedades' === $tab ) : ?>
				<?php self::render_changelog(); ?>
			<?php else : ?>
			<div class="cdm-callout">
				<?php
				printf(
					/* translators: 1: carpetas, 2: archivos totales, 3: archivos sin carpeta */
					esc_html__( '%1$d folders · %2$d files in the library · %3$d without a folder. Folders are virtual: they never move or rename files on the server, so your image URLs never change.', 'atelier-de-medios' ),
					(int) $n_f,
					(int) $tot['all'],
					(int) $tot['none']
				);
				?>
			</div>

			<h2><?php esc_html_e( 'General settings', 'atelier-de-medios' ); ?></h2>
			<form method="post" action="options.php">
				<?php settings_fields( 'cdm_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="cdm_manage_cap"><?php esc_html_e( 'Who can create, rename and delete folders', 'atelier-de-medios' ); ?></label></th>
						<td>
							<select name="cdm_manage_cap" id="cdm_manage_cap">
								<option value="manage_options" <?php selected( $cap, 'manage_options' ); ?>><?php esc_html_e( 'Administrators only', 'atelier-de-medios' ); ?></option>
								<option value="edit_others_posts" <?php selected( $cap, 'edit_others_posts' ); ?>><?php esc_html_e( 'Editors and administrators', 'atelier-de-medios' ); ?></option>
								<option value="upload_files" <?php selected( $cap, 'upload_files' ); ?>><?php esc_html_e( 'Anyone who can upload files', 'atelier-de-medios' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Everyone who can upload files can move their files between folders.', 'atelier-de-medios' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Also allow these roles', 'atelier-de-medios' ); ?></th>
						<td>
							<?php
							$extra = CDM_Folders::manage_roles();
							foreach ( wp_roles()->roles as $slug => $role ) {
								if ( 'administrator' === $slug ) {
									continue;
								}
								?>
								<label style="display:block"><input type="checkbox" name="cdm_manage_roles[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $extra, true ) ); ?>> <?php echo esc_html( translate_user_role( $role['name'] ) ); ?></label>
							<?php } ?>
							<input type="hidden" name="cdm_manage_roles[]" value="">
							<p class="description"><?php esc_html_e( 'These roles can also create, rename and delete folders, whatever you chose above. They must be able to upload files.', 'atelier-de-medios' ); ?></p>
						</td>
					</tr>
					<?php if ( class_exists( 'CDM_I18n' ) ) : ?>
					<tr>
						<th scope="row"><label for="cdm_lang"><?php esc_html_e( 'Plugin language', 'atelier-de-medios' ); ?></label></th>
						<td>
							<select name="cdm_lang" id="cdm_lang">
								<option value="auto" <?php selected( get_option( 'cdm_lang', 'auto' ), 'auto' ); ?>><?php esc_html_e( 'Automatic (WordPress language)', 'atelier-de-medios' ); ?></option>
								<?php foreach ( CDM_I18n::languages() as $code => $name ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( get_option( 'cdm_lang', 'auto' ), $code ); ?>><?php echo esc_html( $name ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Language of the plugin screens. It does not change the language of the rest of the site.', 'atelier-de-medios' ); ?></p>
						</td>
					</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Subfolders', 'atelier-de-medios' ); ?></th>
						<td><label><input type="checkbox" name="cdm_include_children" value="1" <?php checked( get_option( 'cdm_include_children', 0 ) ); ?>> <?php esc_html_e( 'When opening a folder, also show the files from its subfolders', 'atelier-de-medios' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Visual builders', 'atelier-de-medios' ); ?></th>
						<td>
							<label><input type="checkbox" name="cdm_builders" value="1" <?php checked( get_option( 'cdm_builders', 1 ) ); ?>> <?php esc_html_e( 'Show the folder tree in the front-end media picker (Divi Visual Builder and similar)', 'atelier-de-medios' ); ?></label>
							<p class="description"><?php esc_html_e( 'In the admin area (Elementor, Divi in backend mode, Gutenberg, ACF…) the tree always appears.', 'atelier-de-medios' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cdm_sort"><?php esc_html_e( 'Folder order', 'atelier-de-medios' ); ?></label></th>
						<td>
							<select name="cdm_sort" id="cdm_sort">
								<option value="name" <?php selected( get_option( 'cdm_sort', 'name' ), 'name' ); ?>><?php esc_html_e( 'Alphabetical', 'atelier-de-medios' ); ?></option>
								<option value="manual" <?php selected( get_option( 'cdm_sort', 'name' ), 'manual' ); ?>><?php esc_html_e( 'Manual (drag folders to order them)', 'atelier-de-medios' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'With manual order, drag a folder onto the top or bottom edge of another one, or use “Move up” and “Move down” in its menu.', 'atelier-de-medios' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cdm_rule_mode"><?php esc_html_e( 'Automatic upload to folders', 'atelier-de-medios' ); ?></label></th>
						<td>
							<select name="cdm_rule_mode" id="cdm_rule_mode">
								<option value="none" <?php selected( get_option( 'cdm_rule_mode', 'none' ), 'none' ); ?>><?php esc_html_e( 'Disabled: new files are left without a folder', 'atelier-de-medios' ); ?></option>
								<option value="type" <?php selected( get_option( 'cdm_rule_mode', 'none' ), 'type' ); ?>><?php esc_html_e( 'By file type (Images, Videos, Audio, Documents)', 'atelier-de-medios' ); ?></option>
								<option value="date" <?php selected( get_option( 'cdm_rule_mode', 'none' ), 'date' ); ?>><?php esc_html_e( 'By date (year and month)', 'atelier-de-medios' ); ?></option>
								<option value="user" <?php selected( get_option( 'cdm_rule_mode', 'none' ), 'user' ); ?>><?php esc_html_e( 'By the user who uploads the file', 'atelier-de-medios' ); ?></option>
							</select>
							<p><label><input type="checkbox" name="cdm_rule_product" value="1" <?php checked( get_option( 'cdm_rule_product', 0 ) ); ?>> <?php esc_html_e( 'Files uploaded from a WooCommerce product go to “Products / product name”', 'atelier-de-medios' ); ?></label></p>
							<p class="description"><?php esc_html_e( 'Folders are created automatically when needed. If you upload files with a folder open, they always go to that folder.', 'atelier-de-medios' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall', 'atelier-de-medios' ); ?></th>
						<td><label><input type="checkbox" name="cdm_delete_data" value="1" <?php checked( get_option( 'cdm_delete_data', 0 ) ); ?>> <?php esc_html_e( 'Delete folders, categories and settings when the plugin is deleted (files are never deleted)', 'atelier-de-medios' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Folder categories', 'atelier-de-medios' ); ?></h2>
			<p><?php esc_html_e( 'Categories group folders by color (for example: Client, Project, Brand). In the tree you can filter folders by category.', 'atelier-de-medios' ); ?></p>
			<table class="widefat striped cdm-cat-table">
				<tbody>
				<?php if ( ! $cats ) : ?>
					<tr><td colspan="3"><?php esc_html_e( 'There are no categories yet.', 'atelier-de-medios' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $cats as $c ) : ?>
					<tr>
						<td colspan="3">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdm-cat-row">
								<?php wp_nonce_field( 'cdm_cat' ); ?>
								<input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
								<input type="color" name="color" value="<?php echo esc_attr( $c['color'] ); ?>" aria-label="<?php esc_attr_e( 'Color', 'atelier-de-medios' ); ?>">
								<input type="text" name="name" value="<?php echo esc_attr( $c['name'] ); ?>" class="regular-text" maxlength="60" required>
								<button type="submit" name="action" value="cdm_cat_save" class="button button-primary"><?php esc_html_e( 'Save', 'atelier-de-medios' ); ?></button>
								<button type="submit" name="action" value="cdm_cat_delete" class="button button-link-delete" onclick="return confirm('<?php echo esc_js( __( 'Delete this category? Folders using it will be left without a category.', 'atelier-de-medios' ) ); ?>');"><?php esc_html_e( 'Delete', 'atelier-de-medios' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr>
					<td colspan="3">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdm-cat-row">
							<?php wp_nonce_field( 'cdm_cat' ); ?>
							<input type="hidden" name="action" value="cdm_cat_save">
							<input type="hidden" name="id" value="0">
							<input type="color" name="color" value="#2563eb" aria-label="<?php esc_attr_e( 'Color', 'atelier-de-medios' ); ?>">
							<input type="text" name="name" class="regular-text" maxlength="60" placeholder="<?php esc_attr_e( 'New category', 'atelier-de-medios' ); ?>" required>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Add category', 'atelier-de-medios' ); ?></button>
						</form>
					</td>
				</tr>
				</tbody>
			</table>

			<?php endif; ?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ Novedades */

	/** Historial de versiones, de la más reciente a la más antigua. Tipos: new (Nuevo), imp (Mejora), fix (Corrección). */
	private static function changelog() {
		return array(
			array( '1.8.0', '2026-11-29', array(
				array( 'new', __( 'The interface is now in English by default with the Spanish translation included; the plugin follows the WordPress language.', 'atelier-de-medios' ) ),
				array( 'new', __( 'Accessibility: the tree uses WAI-ARIA roles, can be navigated with the arrow keys and its menus work from the keyboard.', 'atelier-de-medios' ) ),
				array( 'new', __( 'Move several selected folders at once with “Move to…”.', 'atelier-de-medios' ) ),
				array( 'new', __( 'Own color for each folder, and a “Favorites” block at the top of the tree.', 'atelier-de-medios' ) ),
				array( 'new', __( 'Permissions by role: choose which roles can create, rename and delete folders.', 'atelier-de-medios' ) ),
				array( 'new', __( 'Tools: look for library entries whose file is missing on the server.', 'atelier-de-medios' ) ),
				array( 'imp', __( 'Importing from your computer can be paused, cancelled and retried, skips files that already exist in the folder, and the list view refreshes without reloading the page.', 'atelier-de-medios' ) ),
			) ),
			array( '1.7.0', '2026-11-29', array(
				array( 'new', __( 'Undo: after deleting folders, moving folders or moving files, an “Undo” notice appears for a few seconds (also with Ctrl+Z).', 'atelier-de-medios' ) ),
				array( 'new', __( 'Manual folder order: drag a folder onto the edge of another one, or use “Move up” and “Move down” in its menu.', 'atelier-de-medios' ) ),
				array( 'new', __( 'Automatic upload to folders: by file type, date, user or, in WooCommerce, to each product’s folder.', 'atelier-de-medios' ) ),
				array( 'new', __( 'New “Tools” tab: export and import the folder structure, delete empty folders and recalculate counters.', 'atelier-de-medios' ) ),
				array( 'imp', __( 'Deleting files together with their folders is done in batches with progress, with no risk of exhausting the server time even with thousands of files.', 'atelier-de-medios' ) ),
				array( 'imp', __( 'The tree and the counters are cached and only recalculated when something changes: the library loads faster with many folders and files.', 'atelier-de-medios' ) ),
			) ),
			array( '1.6.1', '2026-10-31', array(
				array( 'fix', __( 'Dragging files from your computer also works in the Media list view: they are uploaded to the folder you drop onto, or to the current folder if you drop outside the tree, instead of opening in the browser.', 'atelier-de-medios' ) ),
			) ),
			array( '1.6.0', '2026-10-22', array(
				array( 'new', __( 'When deleting folders you can also tick the option to delete the files they contain (by default files are not deleted).', 'atelier-de-medios' ) ),
				array( 'new', __( 'Multiple folder selection: Shift+click for a range, Ctrl/Cmd+click for individual folders, or the header checkbox mode. Delete all the selected ones at once (files are not deleted).', 'atelier-de-medios' ) ),
			) ),
			array( '1.5.0', '2026-10-22', array(
				array( 'imp', __( 'Code reviewed with Plugin Check, the official WordPress tool: translatable strings, input sanitization and documented database queries.', 'atelier-de-medios' ) ),
				array( 'imp', __( 'Ready for the official WordPress.org plugin directory (edition without its own updater).', 'atelier-de-medios' ) ),
				array( 'imp', __( 'The internal identifier becomes “atelier-de-medios”: the plugin folder and its main file are renamed.', 'atelier-de-medios' ) ),
			) ),
			array( '1.4.0', '2026-10-22', array(
				array( 'new', __( 'New “What’s new” tab with the change history of recent versions.', 'atelier-de-medios' ) ),
			) ),
			array( '1.3.0', '2026-10-22', array(
				array( 'new', __( 'Import folders from your computer: drag a folder from your computer or an external drive onto the tree and folders and subfolders are created with the same names, uploading each image to its folder.', 'atelier-de-medios' ) ),
				array( 'imp', __( 'Progress panel during the import, with a summary of uploaded files, new folders, skipped and failed.', 'atelier-de-medios' ) ),
				array( 'imp', __( 'The plugin author is listed as Ismael GPH.', 'atelier-de-medios' ) ),
			) ),
			array( '1.2.1', '2026-10-21', array(
				array( 'fix', __( 'In Media (grid), the folder tree was cut off at the bottom when opening a folder with few files.', 'atelier-de-medios' ) ),
			) ),
			array( '1.2.0', '2026-10-21', array(
				array( 'new', __( 'Updates from the WordPress Plugins screen, through GitHub Releases.', 'atelier-de-medios' ) ),
				array( 'new', __( '“Check for updates” link in the plugin row to check immediately whether there is a new version.', 'atelier-de-medios' ) ),
			) ),
			array( '1.1.1', '2026-10-21', array(
				array( 'fix', __( 'Thumbnails overlapped the folder bar in the media window when the list was short.', 'atelier-de-medios' ) ),
			) ),
			array( '1.1.0', '2026-10-21', array(
				array( 'new', __( 'FileBird importer: brings folders, subfolders and the location of each file without modifying FileBird.', 'atelier-de-medios' ) ),
			) ),
			array( '1.0.0', '2026-10-20', array(
				array( 'new', __( 'First release: folders and subfolders, color categories, drag and drop and a tree integrated into the media window of Divi, Elementor and Gutenberg.', 'atelier-de-medios' ) ),
			) ),
		);
	}

	private static function render_changelog() {
		$labels = array(
			'new' => __( 'New', 'atelier-de-medios' ),
			'imp' => __( 'Improvement', 'atelier-de-medios' ),
			'fix' => __( 'Fix', 'atelier-de-medios' ),
		);
		?>
		<div class="cdm-guide cdm-log">
			<h2><?php esc_html_e( 'What’s new in recent versions', 'atelier-de-medios' ); ?></h2>
			<p class="cdm-wide"><?php esc_html_e( 'These are the changes of the last four releases: what is new, improvements and fixes.', 'atelier-de-medios' ); ?></p>
			<?php foreach ( array_slice( self::changelog(), 0, 4 ) as $rel ) : ?>
				<section class="cdm-rel<?php echo CDM_VERSION === $rel[0] ? ' is-current' : ''; ?>">
					<header>
						<h3><?php echo esc_html( 'v' . $rel[0] ); ?></h3>
						<time datetime="<?php echo esc_attr( $rel[1] ); ?>"><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $rel[1] ) ) ); ?></time>
						<?php if ( CDM_VERSION === $rel[0] ) : ?>
							<span class="cdm-cur"><?php esc_html_e( 'Installed version', 'atelier-de-medios' ); ?></span>
						<?php endif; ?>
					</header>
					<ul>
						<?php foreach ( $rel[2] as $it ) : ?>
							<li><span class="cdm-tag is-<?php echo esc_attr( $it[0] ); ?>"><?php echo esc_html( $labels[ $it[0] ] ); ?></span><span><?php echo esc_html( $it[1] ); ?></span></li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ Guía de uso */

	private static function render_guide( $n_folders, $tot ) {
		$steps = array(
			array( __( 'Open the library', 'atelier-de-medios' ), __( 'Go to Media → Library (grid or list). The “Folders” panel appears on the left.', 'atelier-de-medios' ) ),
			array( __( 'Create your first folder', 'atelier-de-medios' ), __( 'Click the “+” button in the panel, name it and, if you want, choose a parent folder and a category.', 'atelier-de-medios' ) ),
			array( __( 'Take your files with you', 'atelier-de-medios' ), __( 'Drag one or more files onto the folder. With “Multiple selection” you can move many at once.', 'atelier-de-medios' ) ),
			array( __( 'Use them in your builders', 'atelier-de-medios' ), __( 'In Divi, Elementor or Gutenberg, when you pick an image you will see the same tree in the media window: choose a folder and that’s it.', 'atelier-de-medios' ) ),
		);
		$features = array(
			array( __( 'Folders and subfolders', 'atelier-de-medios' ), __( 'As many as you want, at any level. They are virtual: your files and their URLs never change.', 'atelier-de-medios' ) ),
			array( __( 'Multiple selection', 'atelier-de-medios' ), __( 'Shift+click selects a range, Ctrl/Cmd+click individual folders, or turn on checkbox mode with the header icon. Then click “Delete” (or Del). Esc cancels.', 'atelier-de-medios' ) ),
			array( __( 'Undo', 'atelier-de-medios' ), __( 'After deleting folders or moving folders or files, click “Undo” in the notice or press Ctrl+Z (available for a few minutes).', 'atelier-de-medios' ) ),
			array( __( 'Manual order', 'atelier-de-medios' ), __( 'Enable it in Settings, or just drag a folder onto the top or bottom edge of another one. You can also use “Move up” and “Move down” in the folder menu.', 'atelier-de-medios' ) ),
			array( __( 'Automatic upload', 'atelier-de-medios' ), __( 'In Settings you can make new files sort themselves by type, date, user or WooCommerce product.', 'atelier-de-medios' ) ),
			array( __( 'Context menu', 'atelier-de-medios' ), __( 'Right-click (or the “⋯” button) on a folder: new subfolder, rename, change category, move and delete. F2 renames.', 'atelier-de-medios' ) ),
			array( __( 'Color categories', 'atelier-de-medios' ), __( 'Group folders by Client, Project, Brand… Each category tints its folders, and the pills above the tree filter by it.', 'atelier-de-medios' ) ),
			array( __( 'Drag and drop', 'atelier-de-medios' ), __( 'Files onto folders and folders onto folders. Dropping on “All files” moves a folder to the root; dropping on “No folder” takes files out of their folder.', 'atelier-de-medios' ) ),
			array( __( 'Uploads to the active folder', 'atelier-de-medios' ), __( 'Whatever you upload with a folder open is saved there. The panel footer reminds you of the destination.', 'atelier-de-medios' ) ),
			array( __( 'Folder search', 'atelier-de-medios' ), __( 'Type in “Search folder…” and the tree narrows down to the matches, with their path.', 'atelier-de-medios' ) ),
			array( __( 'Import folders from your computer', 'atelier-de-medios' ), __( 'Drag a folder from your computer or an external drive onto the tree: folders and subfolders are created with the same names and the images are uploaded to each one. If you drop it onto a folder, it is created inside it.', 'atelier-de-medios' ) ),
			array( __( 'List view', 'atelier-de-medios' ), __( '“Folder” column and the “Move to folder…” bulk action to reorganize many files at once.', 'atelier-de-medios' ) ),
			array( __( 'File details', 'atelier-de-medios' ), __( 'In the details panel of any file, the “Folder” field lets you change it without leaving the window.', 'atelier-de-medios' ) ),
			array( __( 'Counters', 'atelier-de-medios' ), __( 'Each folder, “All files” and “No folder” show how many files they contain.', 'atelier-de-medios' ) ),
		);
		$faq = array(
			array( __( 'What happens if I drag a folder that already exists?', 'atelier-de-medios' ), __( 'Folders with the same name and location are reused, without duplicating them. Files are uploaded again: WordPress does not detect duplicates, so avoid repeating the same folder.', 'atelier-de-medios' ) ),
			array( __( 'Can I bring my folders from FileBird?', 'atelier-de-medios' ), __( 'Yes. Go to the “Import from FileBird” tab, analyze and import. The hierarchy and the location of each file are kept; FileBird is not modified.', 'atelier-de-medios' ) ),
			array( __( 'If I delete a folder, do I lose images?', 'atelier-de-medios' ), __( 'No. The files become “No folder” and the subfolders move up one level.', 'atelier-de-medios' ) ),
			array( __( 'Do the URLs of my images change?', 'atelier-de-medios' ), __( 'No. Folders are an organization layer; files stay where they were on the server.', 'atelier-de-medios' ) ),
			array( __( 'Can a file be in two folders?', 'atelier-de-medios' ), __( 'No, it belongs to one only. To group them another way, use folder categories.', 'atelier-de-medios' ) ),
			array( __( 'I can’t see the tree in the front-end builder', 'atelier-de-medios' ), __( 'In “Settings and categories”, check that “Visual builders” is enabled and that you open the “Media Library” tab of the window.', 'atelier-de-medios' ) ),
			array( __( 'Who can create or delete folders?', 'atelier-de-medios' ), __( 'You decide in “Settings and categories”: administrators, editors or anyone who can upload files. Everyone can move their own files.', 'atelier-de-medios' ) ),
		);
		?>
		<div class="cdm-guide">
			<div class="cdm-callout">
				<?php
				printf(
					/* translators: 1: carpetas, 2: archivos totales, 3: archivos sin carpeta */
					esc_html__( 'Right now: %1$d folders · %2$d files in the library · %3$d without a folder.', 'atelier-de-medios' ),
					(int) $n_folders,
					(int) $tot['all'],
					(int) $tot['none']
				);
				?>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'upload.php' ) ); ?>"><?php esc_html_e( 'Go to the library', 'atelier-de-medios' ); ?></a>
			</div>

			<h2><?php esc_html_e( 'Get started in 4 steps', 'atelier-de-medios' ); ?></h2>
			<ol class="cdm-steps">
				<?php foreach ( $steps as $i => $st ) : ?>
					<li><span class="cdm-step-n"><?php echo (int) ( $i + 1 ); ?></span><div><strong><?php echo esc_html( $st[0] ); ?></strong><p><?php echo esc_html( $st[1] ); ?></p></div></li>
				<?php endforeach; ?>
			</ol>

			<h2><?php esc_html_e( 'What you can do', 'atelier-de-medios' ); ?></h2>
			<div class="cdm-cards">
				<?php foreach ( $features as $f ) : ?>
					<div class="cdm-card"><h3><?php echo esc_html( $f[0] ); ?></h3><p><?php echo esc_html( $f[1] ); ?></p></div>
				<?php endforeach; ?>
			</div>

			<h2><?php esc_html_e( 'Page builder compatibility', 'atelier-de-medios' ); ?></h2>
			<p class="cdm-wide"><?php esc_html_e( 'The tree is integrated into the native WordPress media window, the same one used by Divi (including its Visual Builder), Elementor, Gutenberg and most plugins. Wherever the “Media Library” opens to pick an image, you will see your folders.', 'atelier-de-medios' ); ?></p>

			<h2><?php esc_html_e( 'Frequently asked questions', 'atelier-de-medios' ); ?></h2>
			<div class="cdm-faq">
				<?php foreach ( $faq as $q ) : ?>
					<details><summary><?php echo esc_html( $q[0] ); ?></summary><p><?php echo esc_html( $q[1] ); ?></p></details>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}
}
