<?php
/**
 * Plugin Name:       Atelier de Medios
 * Description:       Organize your media library into folders and subfolders, with folder categories, drag and drop and a tree integrated into the media window of Divi, Elementor, Gutenberg and any builder that uses the native WordPress picker.
 * Version:           1.8.0
 * Requires at least: 5.6
 * Requires PHP:      7.2
 * Author:            Ismael GPH
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       atelier-de-medios
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'CDM_VERSION', '1.8.0' );
define( 'CDM_FILE', __FILE__ );
define( 'CDM_DIR', plugin_dir_path( __FILE__ ) );
define( 'CDM_URL', plugin_dir_url( __FILE__ ) );

require_once CDM_DIR . 'includes/class-cdm-folders.php';
require_once CDM_DIR . 'includes/class-cdm-undo.php';
require_once CDM_DIR . 'includes/class-cdm-media.php';
require_once CDM_DIR . 'includes/class-cdm-ajax.php';
require_once CDM_DIR . 'includes/class-cdm-import.php';
require_once CDM_DIR . 'includes/class-cdm-tools.php';
// El actualizador por GitHub sólo existe en la edición de GitHub; la edición del directorio de WordPress.org no lo incluye.
if ( file_exists( CDM_DIR . 'includes/class-cdm-updater.php' ) ) {
	require_once CDM_DIR . 'includes/class-cdm-updater.php';
}
// La carga de traducciones empaquetadas sólo existe en la edición de GitHub; en el directorio las sirve translate.wordpress.org.
if ( file_exists( CDM_DIR . 'includes/class-cdm-i18n.php' ) ) {
	require_once CDM_DIR . 'includes/class-cdm-i18n.php';
	CDM_I18n::init();
}
require_once CDM_DIR . 'includes/class-cdm-admin.php';

add_action( 'plugins_loaded', function () {
	CDM_Folders::init();
	CDM_Media::init();
	CDM_Ajax::init();
	CDM_Import::init();
	CDM_Tools::init();
	if ( class_exists( 'CDM_Updater' ) ) {
		CDM_Updater::init();
	}
	CDM_Admin::init();
} );

register_activation_hook( __FILE__, function () {
	CDM_Folders::register();
	add_option( 'cdm_manage_cap', 'edit_others_posts' );
	add_option( 'cdm_include_children', 0 );
	add_option( 'cdm_builders', 1 );
	add_option( 'cdm_delete_data', 0 );
	add_option( 'cdm_sort', 'name', '', false );
	add_option( 'cdm_rule_mode', 'none', '', false );
} );
