<?php
/**
 * Plugin Name:       Mediarbor – Media Folders and Categories
 * Description:       Organize your media library into folders and subfolders, with folder categories, drag and drop and a tree integrated into the media window of Divi, Elementor, Gutenberg and any builder that uses the native WordPress picker.
 * Version:           1.8.0
 * Requires at least: 5.6
 * Requires PHP:      7.2
 * Author:            Ismael GPH
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mediarbor
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'MDARB_VERSION', '1.8.0' );
define( 'MDARB_FILE', __FILE__ );
define( 'MDARB_DIR', plugin_dir_path( __FILE__ ) );
define( 'MDARB_URL', plugin_dir_url( __FILE__ ) );

// La migración desde el prefijo antiguo («cdm_») sólo existe en la edición de GitHub; el directorio nunca tuvo versiones con ese prefijo.
if ( file_exists( MDARB_DIR . 'includes/class-mdarb-migrate.php' ) ) {
	require_once MDARB_DIR . 'includes/class-mdarb-migrate.php';
}
require_once MDARB_DIR . 'includes/class-mdarb-folders.php';
require_once MDARB_DIR . 'includes/class-mdarb-undo.php';
require_once MDARB_DIR . 'includes/class-mdarb-media.php';
require_once MDARB_DIR . 'includes/class-mdarb-ajax.php';
require_once MDARB_DIR . 'includes/class-mdarb-import.php';
require_once MDARB_DIR . 'includes/class-mdarb-tools.php';
// El actualizador por GitHub sólo existe en la edición de GitHub; la edición del directorio de WordPress.org no lo incluye.
if ( file_exists( MDARB_DIR . 'includes/class-mdarb-updater.php' ) ) {
	require_once MDARB_DIR . 'includes/class-mdarb-updater.php';
}
// La carga de traducciones empaquetadas sólo existe en la edición de GitHub; en el directorio las sirve translate.wordpress.org.
if ( file_exists( MDARB_DIR . 'includes/class-mdarb-i18n.php' ) ) {
	require_once MDARB_DIR . 'includes/class-mdarb-i18n.php';
	MDARB_I18n::init();
}
require_once MDARB_DIR . 'includes/class-mdarb-admin.php';

add_action( 'plugins_loaded', function () {
	if ( class_exists( 'MDARB_Migrate' ) ) {
		MDARB_Migrate::init();
	}
	MDARB_Folders::init();
	MDARB_Media::init();
	MDARB_Ajax::init();
	MDARB_Import::init();
	MDARB_Tools::init();
	if ( class_exists( 'MDARB_Updater' ) ) {
		MDARB_Updater::init();
	}
	MDARB_Admin::init();
} );

register_activation_hook( __FILE__, function () {
	MDARB_Folders::register();
	add_option( 'mdarb_manage_cap', 'edit_others_posts' );
	add_option( 'mdarb_include_children', 0 );
	add_option( 'mdarb_builders', 1 );
	add_option( 'mdarb_delete_data', 0 );
	add_option( 'mdarb_sort', 'name', '', false );
	add_option( 'mdarb_rule_mode', 'none', '', false );
} );
