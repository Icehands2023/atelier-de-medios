<?php
/**
 * Desinstalación: sólo borra datos si el usuario lo ha activado en los ajustes.
 * Los archivos de la biblioteca de medios NUNCA se tocan.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( get_option( 'mdarb_delete_data' ) ) {
	if ( ! taxonomy_exists( 'mdarb_folder' ) ) {
		register_taxonomy( 'mdarb_folder', 'attachment', array( 'hierarchical' => true, 'public' => false, 'rewrite' => false ) );
	}
	$terms = get_terms( array( 'taxonomy' => 'mdarb_folder', 'hide_empty' => false, 'fields' => 'ids' ) );
	if ( ! is_wp_error( $terms ) ) {
		foreach ( $terms as $term_id ) {
			wp_delete_term( (int) $term_id, 'mdarb_folder' );
		}
	}
	delete_metadata( 'term', 0, 'mdarb_cat', '', true );
	delete_metadata( 'term', 0, 'mdarb_ord', '', true );
	delete_metadata( 'term', 0, 'mdarb_color', '', true );
	delete_metadata( 'term', 0, 'mdarb_fav', '', true );
	delete_transient( 'mdarb_pl_all' );
	foreach ( array( 'mdarb_categories', 'mdarb_manage_cap', 'mdarb_manage_roles', 'mdarb_lang', 'mdarb_include_children', 'mdarb_builders', 'mdarb_delete_data', 'mdarb_sort', 'mdarb_rule_mode', 'mdarb_rule_product', 'mdarb_cache_v' ) as $opt ) {
		delete_option( $opt );
	}
}

delete_transient( 'mdarb_update_info' );
