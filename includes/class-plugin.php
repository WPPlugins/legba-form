<?php
/**
 * Wires every part of the plugin.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin.
 */
class Plugin {

	/**
	 * Starts the plugin.
	 */
	public static function init() {
		Installer::maybe_upgrade();
		add_action( 'init', array( __CLASS__, 'load_translations' ), 0 );
		add_action( 'init', array( __CLASS__, 'shortcodes' ) );
		Forms::hooks();
		Assets::hooks();
		Submit::hooks();
		Uploads::hooks();
		Privacy::hooks();
		Tracking::hooks();
		Builder::hooks();
		Block::hooks();
		if ( is_admin() ) {
			Settings::hooks();
			Admin::hooks();
			Entries_Admin::hooks();
			Excel::hooks();
		}
		/**
		 * Fires when Legba Form is ready (add-ons hook in here).
		 */
		do_action( 'legba_form_loaded' );
	}

	/**
	 * Whether the Pro features are available (Pro package with an active license).
	 *
	 * @return bool
	 */
	public static function is_pro() {
		/**
		 * Filters whether the Pro features are active.
		 *
		 * @param bool $active Active.
		 */
		return (bool) apply_filters( 'legba_form_pro_active', false );
	}

	/**
	 * Shortcode.
	 */
	public static function shortcodes() {
		add_shortcode( 'legba_form', array( Renderer::class, 'shortcode' ) );
	}

	/**
	 * Loads the translations shipped in /languages when WordPress.org has no language pack
	 * for the site language yet (packs in wp-content/languages always win).
	 */
	public static function load_translations() {
		$locale  = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		$pack    = WP_LANG_DIR . '/plugins/legba-form-' . $locale . '.mo';
		$bundled = LEGBA_FORM_DIR . 'languages/legba-form-' . $locale . '.mo';
		if ( ! is_readable( $pack ) && is_readable( $bundled ) ) {
			load_textdomain( 'legba-form', $bundled, $locale );
		}
	}
}
