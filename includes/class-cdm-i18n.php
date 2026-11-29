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
		add_filter( 'load_textdomain_mofile', array( __CLASS__, 'mofile' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'load' ) );
	}

	/**
	 * Fuerza el archivo de traducción elegido, también cuando WordPress recarga el dominio (cambio de idioma de usuario).
	 *
	 * @param string $mofile Ruta del .mo.
	 * @param string $domain Dominio de texto.
	 * @return string
	 */
	public static function mofile( $mofile, $domain ) {
		if ( 'atelier-de-medios' !== $domain ) {
			return $mofile;
		}
		$forced = get_option( 'cdm_lang', 'auto' );
		if ( 'auto' === $forced || ! isset( self::languages()[ $forced ] ) ) {
			return $mofile;
		}
		return CDM_DIR . 'languages/atelier-de-medios-' . $forced . '.mo';
	}

	/**
	 * Idiomas disponibles (nombre propio de cada idioma).
	 *
	 * @return array
	 */
	public static function languages() {
		return array(
			'en_US' => 'English',
			'es_ES' => 'Español',
			'fr_FR' => 'Français',
			'de_DE' => 'Deutsch',
			'it_IT' => 'Italiano',
			'pt_PT' => 'Português',
			'ca'    => 'Català',
			'eu'    => 'Euskara',
		);
	}

	/**
	 * Carga el dominio de texto desde languages/.
	 */
	public static function load() {
		$forced = get_option( 'cdm_lang', 'auto' );
		if ( 'auto' !== $forced && isset( self::languages()[ $forced ] ) ) {
			// Sustituye lo que WordPress haya cargado por su cuenta con el idioma de WordPress.
			unload_textdomain( 'atelier-de-medios' );
			$mo = CDM_DIR . 'languages/atelier-de-medios-' . $forced . '.mo';
			if ( file_exists( $mo ) ) {
				load_textdomain( 'atelier-de-medios', $mo, determine_locale() );
			}
			return;
		}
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
		if ( 'atelier-de-medios' !== $domain ) {
			return $locale;
		}
		$forced = get_option( 'cdm_lang', 'auto' );
		if ( 'auto' !== $forced && isset( self::languages()[ $forced ] ) ) {
			return $forced;
		}
		if ( file_exists( CDM_DIR . 'languages/atelier-de-medios-' . $locale . '.mo' ) ) {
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
