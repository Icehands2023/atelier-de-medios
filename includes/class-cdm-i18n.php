<?php
/**
 * Carga de las traducciones empaquetadas (edición de GitHub).
 *
 * @package AtelierDeMedios
 */

defined( 'ABSPATH' ) || exit;

/**
 * Traducciones incluidas en la carpeta languages/.
 */
class CDM_I18n {

	/**
	 * Engancha la carga del dominio de texto y el comodín de variantes (es_MX → es_ES).
	 */
	public static function init() {
		add_filter( 'plugin_locale', array( __CLASS__, 'locale' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'load' ) );
	}

	/**
	 * Carga el dominio de texto desde languages/.
	 */
	public static function load() {
		load_plugin_textdomain( 'atelier-de-medios', false, dirname( plugin_basename( CDM_FILE ) ) . '/languages' );
	}

	/**
	 * Usa la traducción empaquetada del idioma base para cualquier variante regional sin traducción propia
	 * (por ejemplo es_MX → es_ES, pt_BR → pt_PT, fr_CA → fr_FR).
	 *
	 * @param string $locale Idioma actual.
	 * @param string $domain Dominio de texto.
	 * @return string
	 */
	public static function locale( $locale, $domain ) {
		if ( 'atelier-de-medios' !== $domain || file_exists( CDM_DIR . 'languages/atelier-de-medios-' . $locale . '.mo' ) ) {
			return $locale;
		}
		$base = array(
			'es' => 'es_ES',
			'fr' => 'fr_FR',
			'de' => 'de_DE',
			'it' => 'it_IT',
			'pt' => 'pt_PT',
			'ca' => 'ca',
			'eu' => 'eu',
		);
		$lang = strtolower( substr( $locale, 0, 2 ) );
		return isset( $base[ $lang ] ) ? $base[ $lang ] : $locale;
	}
}
