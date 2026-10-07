<?php
/**
 * Scripts and styles. Front assets load only on pages that show a form.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Assets.
 */
class Assets {

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ), 5 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'register' ), 5 );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'register' ), 5 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin' ) );
	}

	/**
	 * Registers every handle once.
	 */
	public static function register() {
		if ( wp_style_is( 'lgf-front', 'registered' ) ) {
			return;
		}
		$url = LEGBA_FORM_URL . 'assets/';
		wp_register_style( 'lgf-front', $url . 'css/front.css', array(), LEGBA_FORM_VERSION );
		wp_add_inline_style( 'lgf-front', Settings::css() );
		wp_register_script( 'lgf-front', $url . 'js/front.js', array(), LEGBA_FORM_VERSION, true );
		wp_localize_script(
			'lgf-front',
			'lgfFront',
			array(
				'rest'  => esc_url_raw( rest_url( Submit::NS . '/' ) ),
				'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'i18n'  => array(
					'required' => __( 'This field is required.', 'legba-form' ),
					'email'    => __( 'Enter a valid email address.', 'legba-form' ),
					'url'      => __( 'Enter a valid web address.', 'legba-form' ),
					'phone'    => __( 'Enter a valid phone number.', 'legba-form' ),
					'number'   => __( 'Enter a valid number.', 'legba-form' ),
					'min'      => __( 'The minimum is %s.', 'legba-form' ), // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment -- shared with PHP.
					'max'      => __( 'The maximum is %s.', 'legba-form' ), // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment -- shared with PHP.
					'pattern'  => __( 'The format is not valid.', 'legba-form' ),
					'fix'      => __( 'Please correct the highlighted fields.', 'legba-form' ),
					'network'  => __( 'Connection problem. Please try again.', 'legba-form' ),
					/* translators: 1: current step, 2: number of steps. */
					'step'     => __( 'Step %1$d of %2$d', 'legba-form' ),
					'tooBig'   => __( 'This file is too large.', 'legba-form' ),
					'tooMany'  => __( 'Too many files.', 'legba-form' ),
					'remove'   => __( 'Remove', 'legba-form' ),
					'weekday'  => __( 'Choose a weekday.', 'legba-form' ),
					'sending'  => __( 'Sending…', 'legba-form' ),
					'few'      => __( 'Choose more options.', 'legba-form' ),
					'many'     => __( 'Too many options are selected.', 'legba-form' ),
					'short'    => __( 'This answer is too short.', 'legba-form' ),
					'early'    => __( 'This date is too early.', 'legba-form' ),
					'late'     => __( 'This date is too late.', 'legba-form' ),
					'name'     => __( 'Enter your first and last name.', 'legba-form' ),
					'type'     => __( 'This type of file is not allowed.', 'legba-form' ),
				),
			)
		);
		wp_register_style( 'lgf-admin', $url . 'css/admin.css', array(), LEGBA_FORM_VERSION );
		wp_register_script( 'lgf-admin', $url . 'js/admin.js', array( 'jquery', 'wp-color-picker' ), LEGBA_FORM_VERSION, true );
	}

	/**
	 * Front assets for a form.
	 *
	 * @param array $form Form.
	 */
	public static function enqueue_front( array $form ) {
		self::register();
		wp_enqueue_style( 'lgf-front' );
		wp_enqueue_script( 'lgf-front' );
		/**
		 * Fires when a form's front assets are enqueued (add-ons enqueue theirs).
		 *
		 * @param array $form Form.
		 */
		do_action( 'legba_form_enqueue_front', $form );
	}

	/**
	 * Admin assets on Legba Form screens.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function admin( $hook ) {
		if ( false === strpos( (string) $hook, 'lgf' ) && false === strpos( (string) $hook, 'legba-form' ) ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_style( 'lgf-admin' );
		wp_enqueue_script( 'lgf-admin' );
		wp_localize_script(
			'lgf-admin',
			'lgfAdmin',
			array(
				'copied'  => __( 'Copied!', 'legba-form' ),
				'confirm' => __( 'Delete permanently? This cannot be undone.', 'legba-form' ),
			)
		);
	}
}
