<?php
/**
 * Migración de datos desde las versiones con el prefijo antiguo («cdm_»).
 *
 * @package Mediarbor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renombra opciones, taxonomía y metadatos de términos del prefijo «cdm_» a «mdarb_».
 */
class MDARB_Migrate {

	const DB_VERSION = '2';

	/**
	 * Engancha la migración (se ejecuta una sola vez por sitio).
	 */
	public static function init() {
		if ( get_option( 'mdarb_db_version' ) === self::DB_VERSION ) {
			return;
		}
		self::run();
	}

	/**
	 * Mueve los datos antiguos al prefijo nuevo sin perder carpetas, categorías ni asignaciones.
	 */
	public static function run() {
		global $wpdb;

		foreach ( array( 'categories', 'sort', 'rule_mode', 'rule_product', 'cache_v', 'manage_cap', 'manage_roles', 'include_children', 'builders', 'delete_data', 'lang' ) as $key ) {
			$old = get_option( 'cdm_' . $key, null );
			if ( null !== $old ) {
				if ( false === get_option( 'mdarb_' . $key, false ) ) {
					add_option( 'mdarb_' . $key, $old, '', in_array( $key, array( 'manage_cap', 'include_children', 'builders', 'delete_data' ), true ) );
				}
				delete_option( 'cdm_' . $key );
			}
		}

		// La taxonomía y los metadatos conservan los identificadores de carpeta y de archivo.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- migración puntual de datos propios.
		$wpdb->update( $wpdb->term_taxonomy, array( 'taxonomy' => 'mdarb_folder' ), array( 'taxonomy' => 'cdm_folder' ) );
		foreach ( array( 'cat', 'ord', 'color', 'fav' ) as $meta ) {
			$wpdb->update( $wpdb->termmeta, array( 'meta_key' => 'mdarb_' . $meta ), array( 'meta_key' => 'cdm_' . $meta ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		}
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name = %s",
				$wpdb->esc_like( '_transient_cdm_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_cdm_' ) . '%',
				'cdm_update_info'
			)
		);
		// phpcs:enable

		delete_option( 'cdm_folder_children' );

		update_option( 'mdarb_db_version', self::DB_VERSION, true );
	}
}
