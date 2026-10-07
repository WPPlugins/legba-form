<?php
/**
 * Global settings (design defaults, emails, spam protection, files, privacy) described once
 * as a schema that gives defaults, sanitizing and the settings screen.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
class Settings {

	const OPTION = 'legba_form_settings';
	const PAGE   = 'lgf-settings';

	/**
	 * Cache.
	 *
	 * @var array|null
	 */
	private static $values = null;

	/**
	 * Font stacks (fonts already on devices).
	 *
	 * @return array
	 */
	public static function font_stacks() {
		return array(
			'inherit'  => '',
			'system'   => 'system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif',
			'humanist' => 'Seravek,"Gill Sans Nova",Ubuntu,Calibri,"DejaVu Sans",source-sans-pro,sans-serif',
			'rounded'  => 'ui-rounded,"SF Pro Rounded","Hiragino Maru Gothic ProN",Quicksand,Comfortaa,Manjari,"Arial Rounded MT",Calibri,source-sans-pro,sans-serif',
			'serif'    => 'Charter,"Bitstream Charter","Sitka Text",Cambria,Georgia,serif',
		);
	}

	/**
	 * Settings schema: key => [tab, section, type, default, label, extra].
	 *
	 * @return array
	 */
	public static function fields() {
		$d1 = __( 'Look of the forms', 'legba-form' );
		$d2 = __( 'Fields and buttons', 'legba-form' );
		$e1 = __( 'Sender', 'legba-form' );
		$s1 = __( 'Built-in protection', 'legba-form' );
		$p1 = __( 'Personal data', 'legba-form' );
		$a1 = __( 'Access', 'legba-form' );

		$fields = array(
			'theme'           => array(
				'design',
				$d1,
				'select',
				'modern',
				__( 'Style', 'legba-form' ),
				array(
					'choices' => array(
						'modern'  => __( 'Modern (soft cards)', 'legba-form' ),
						'minimal' => __( 'Minimal (lines)', 'legba-form' ),
						'rounded' => __( 'Rounded (friendly)', 'legba-form' ),
						'classic' => __( 'Classic (boxed fields)', 'legba-form' ),
					),
				),
			),
			'primary_color'   => array( 'design', $d1, 'color', '#4f46e5', __( 'Main color', 'legba-form' ), array() ),
			'accent_color'    => array( 'design', $d1, 'color', '#9333ea', __( 'Accent color (progress bar, highlights)', 'legba-form' ), array() ),
			'color_scheme'    => array(
				'design',
				$d1,
				'select',
				'auto',
				__( 'Color scheme', 'legba-form' ),
				array(
					'choices' => array(
						'auto'  => __( 'Follow the theme', 'legba-form' ),
						'light' => __( 'Always light', 'legba-form' ),
						'dark'  => __( 'Always dark', 'legba-form' ),
					),
				),
			),
			'font'            => array(
				'design',
				$d1,
				'select',
				'inherit',
				__( 'Font', 'legba-form' ),
				array(
					'choices' => array(
						'inherit'  => __( 'Same as the theme', 'legba-form' ),
						'system'   => __( 'System (clean, fast)', 'legba-form' ),
						'humanist' => __( 'Humanist (friendly)', 'legba-form' ),
						'rounded'  => __( 'Rounded', 'legba-form' ),
						'serif'    => __( 'Serif (classic)', 'legba-form' ),
					),
				),
			),
			'radius'          => array(
				'design',
				$d2,
				'int',
				12,
				__( 'Corner rounding', 'legba-form' ),
				array(
					'min'    => 0,
					'max'    => 30,
					'suffix' => 'px',
				),
			),
			'field_size'      => array(
				'design',
				$d2,
				'select',
				'medium',
				__( 'Field size', 'legba-form' ),
				array(
					'choices' => array(
						'small'  => __( 'Small', 'legba-form' ),
						'medium' => __( 'Medium', 'legba-form' ),
						'large'  => __( 'Large', 'legba-form' ),
					),
				),
			),
			'button_style'    => array(
				'design',
				$d2,
				'select',
				'gradient',
				__( 'Button style', 'legba-form' ),
				array(
					'choices' => array(
						'gradient' => __( 'Gradient', 'legba-form' ),
						'solid'    => __( 'Solid', 'legba-form' ),
						'outline'  => __( 'Outline', 'legba-form' ),
						'pill'     => __( 'Pill', 'legba-form' ),
					),
				),
			),
			'button_full'     => array( 'design', $d2, 'bool', 0, __( 'Full-width submit button', 'legba-form' ), array() ),
			'animations'      => array( 'design', $d2, 'bool', 1, __( 'Animations', 'legba-form' ), array( 'desc' => __( 'Smooth transitions between steps and when fields appear. Turned off for visitors who ask their device for less motion.', 'legba-form' ) ) ),
			'from_name'       => array( 'email', $e1, 'text', '', __( 'From name', 'legba-form' ), array( 'placeholder' => get_bloginfo( 'name' ) ) ),
			'from_email'      => array( 'email', $e1, 'email', '', __( 'From address', 'legba-form' ), array( 'desc' => __( 'Use an address of your own domain so emails are not marked as spam. Leave empty for the WordPress default.', 'legba-form' ) ) ),
			'email_html'      => array( 'email', $e1, 'bool', 1, __( 'Designed HTML emails', 'legba-form' ), array( 'desc' => __( 'Off: plain text emails.', 'legba-form' ) ) ),
			'email_logo'      => array( 'email', $e1, 'url', '', __( 'Logo in emails (image address)', 'legba-form' ), array( 'placeholder' => 'https://' ) ),
			'email_footer'    => array( 'email', $e1, 'text', '', __( 'Footer text', 'legba-form' ), array( 'placeholder' => get_bloginfo( 'name' ) ) ),
			'honeypot'        => array( 'spam', $s1, 'bool', 1, __( 'Invisible trap for robots (honeypot)', 'legba-form' ), array() ),
			'min_seconds'     => array(
				'spam',
				$s1,
				'int',
				3,
				__( 'Minimum time to fill a form', 'legba-form' ),
				array(
					'min'    => 0,
					'max'    => 60,
					'suffix' => __( 'seconds', 'legba-form' ),
					'desc'   => __( 'Robots submit instantly; people never do. 0 = off.', 'legba-form' ),
				),
			),
			'rate_limit'      => array(
				'spam',
				$s1,
				'int',
				10,
				__( 'Submissions per visitor per hour', 'legba-form' ),
				array(
					'min'  => 0,
					'max'  => 500,
					'desc' => __( '0 = no limit. Visitors are told kindly to try again later.', 'legba-form' ),
				),
			),
			'akismet'         => array( 'spam', $s1, 'bool', 1, __( 'Check with Akismet when it is active', 'legba-form' ), array() ),
			'blocklist'       => array( 'spam', $s1, 'textarea', '', __( 'Blocked words and email domains', 'legba-form' ), array( 'desc' => __( 'One per line. A submission that contains one of them is marked as spam.', 'legba-form' ) ) ),
			'store_ip'        => array( 'privacy', $p1, 'bool', 0, __( 'Keep the IP address of each entry', 'legba-form' ), array( 'desc' => __( 'Off by default. Spam checks work without storing it.', 'legba-form' ) ) ),
			'retention_days'  => array(
				'privacy',
				$p1,
				'int',
				0,
				__( 'Delete entries automatically after', 'legba-form' ),
				array(
					'min'    => 0,
					'max'    => 3650,
					'suffix' => __( 'days', 'legba-form' ),
					'desc'   => __( '0 = keep them. Each form can set its own delay.', 'legba-form' ),
				),
			),
			'uploads_enabled' => array( 'files', __( 'Attachments', 'legba-form' ), 'bool', 1, __( 'Let visitors attach files to forms', 'legba-form' ), array( 'desc' => __( 'Off: every "File upload" field is hidden on the site and no file is accepted, even by forms that have one. Files already received stay available in the entries.', 'legba-form' ) ) ),
			'uploads_logged'  => array( 'files', __( 'Attachments', 'legba-form' ), 'bool', 0, __( 'Only logged-in users can attach files', 'legba-form' ), array() ),
			'uploads_max_mb'  => array(
				'files',
				__( 'Limits for every form', 'legba-form' ),
				'int',
				10,
				__( 'Maximum size per file', 'legba-form' ),
				array(
					'min'    => 1,
					'max'    => 100,
					'suffix' => 'MB',
					'desc'   => __( 'A form field can ask for less, never for more. Your hosting may also have its own limit.', 'legba-form' ),
				),
			),
			'uploads_types'   => array( 'files', __( 'Limits for every form', 'legba-form' ), 'text', 'pdf,jpg,jpeg,png,gif,webp,heic,doc,docx,xls,xlsx,ppt,pptx,odt,txt,csv,zip', __( 'Allowed file types', 'legba-form' ), array( 'desc' => __( 'Extensions separated by commas. A field can only accept types from this list. Scripts and web pages are always refused.', 'legba-form' ) ) ),
			'uninstall_data'  => array( 'privacy', $p1, 'bool', 0, __( 'Delete forms and entries when the plugin is deleted', 'legba-form' ), array() ),
			'capability'      => array(
				'privacy',
				$a1,
				'select',
				'manage_options',
				__( 'Who manages forms and entries', 'legba-form' ),
				array(
					'choices' => array(
						'manage_options'    => __( 'Administrators', 'legba-form' ),
						'edit_others_posts' => __( 'Editors and administrators', 'legba-form' ),
					),
				),
			),
		);
		/**
		 * Filters the settings schema (add-ons add their own settings).
		 *
		 * @param array $fields Schema.
		 */
		return (array) apply_filters( 'legba_form_settings_fields', $fields );
	}

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		$out = array();
		foreach ( self::fields() as $k => $f ) {
			$out[ $k ] = $f[3];
		}
		return $out;
	}

	/**
	 * One setting, or all.
	 *
	 * @param string|null $key Key.
	 * @return mixed
	 */
	public static function get( $key = null ) {
		if ( null === self::$values ) {
			$stored       = get_option( self::OPTION, array() );
			self::$values = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		if ( null === $key ) {
			return self::$values;
		}
		return isset( self::$values[ $key ] ) ? self::$values[ $key ] : null;
	}

	/**
	 * Clears the cache.
	 */
	public static function flush() {
		self::$values = null;
	}

	/**
	 * Capability needed to manage forms.
	 *
	 * @return string
	 */
	public static function capability() {
		$cap = (string) self::get( 'capability' );
		return in_array( $cap, array( 'manage_options', 'edit_others_posts' ), true ) ? $cap : 'manage_options';
	}

	/**
	 * Sanitizes the submitted settings. Pure apart from WP sanitizers.
	 *
	 * @param mixed $input Raw.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$in     = is_array( $input ) ? $input : array();
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$out    = array();
		foreach ( self::fields() as $k => $f ) {
			$raw = isset( $in[ $k ] ) ? $in[ $k ] : null;
			$x   = $f[5];
			switch ( $f[2] ) {
				case 'bool':
					$out[ $k ] = empty( $raw ) ? 0 : 1;
					break;
				case 'int':
					$out[ $k ] = null === $raw || '' === $raw ? (int) $f[3] : min( isset( $x['max'] ) ? (int) $x['max'] : PHP_INT_MAX, max( isset( $x['min'] ) ? (int) $x['min'] : 0, (int) $raw ) );
					break;
				case 'select':
					$out[ $k ] = is_scalar( $raw ) && isset( $x['choices'][ (string) $raw ] ) ? (string) $raw : $f[3];
					break;
				case 'color':
					$c         = is_scalar( $raw ) ? strtolower( trim( (string) $raw ) ) : '';
					$out[ $k ] = preg_match( '/^#[0-9a-f]{6}$/', $c ) ? $c : $f[3];
					break;
				case 'email':
					$e         = is_scalar( $raw ) ? sanitize_email( (string) $raw ) : '';
					$out[ $k ] = is_email( $e ) ? $e : '';
					break;
				case 'url':
					$out[ $k ] = is_scalar( $raw ) ? esc_url_raw( trim( (string) $raw ), array( 'http', 'https' ) ) : '';
					break;
				case 'textarea':
					$out[ $k ] = is_scalar( $raw ) ? mb_substr( sanitize_textarea_field( (string) $raw ), 0, 5000 ) : '';
					break;
				case 'longsecret':
					$new = is_scalar( $raw ) ? trim( (string) $raw ) : '';
					if ( '-' === $new ) {
						$out[ $k ] = '';
					} elseif ( '' === $new ) {
						$out[ $k ] = isset( $stored[ $k ] ) ? (string) $stored[ $k ] : '';
					} else {
						$out[ $k ] = mb_substr( wp_strip_all_tags( $new ), 0, 10000 );
					}
					break;
				case 'secret':
					$new = is_scalar( $raw ) ? trim( preg_replace( '/[^A-Za-z0-9_\-.]/', '', (string) $raw ) ) : '';
					if ( is_scalar( $raw ) && '-' === trim( (string) $raw ) ) {
						$out[ $k ] = '';
					} elseif ( '' === $new ) {
						$out[ $k ] = isset( $stored[ $k ] ) ? (string) $stored[ $k ] : '';
					} else {
						$out[ $k ] = $new;
					}
					break;
				default:
					$out[ $k ] = is_scalar( $raw ) ? mb_substr( sanitize_text_field( (string) $raw ), 0, 250 ) : '';
			}
		}
		self::flush();
		return $out;
	}

	/**
	 * CSS custom properties and rules for every form, from the design settings.
	 *
	 * @return string
	 */
	public static function css() {
		$s     = self::get();
		$fonts = self::font_stacks();
		$sizes = array(
			'small'  => '.55rem .7rem',
			'medium' => '.75rem .9rem',
			'large'  => '.95rem 1.1rem',
		);
		$css   = sprintf(
			'.lgf{--lgf-primary:%1$s;--lgf-accent:%2$s;--lgf-radius:%3$dpx;--lgf-pad:%4$s}',
			esc_attr( $s['primary_color'] ),
			esc_attr( $s['accent_color'] ),
			(int) $s['radius'],
			esc_attr( isset( $sizes[ $s['field_size'] ] ) ? $sizes[ $s['field_size'] ] : $sizes['medium'] )
		);
		if ( ! empty( $fonts[ $s['font'] ] ) ) {
			$css .= '.lgf,.lgf input,.lgf select,.lgf textarea,.lgf button{font-family:' . $fonts[ $s['font'] ] . '}';
		}
		return $css;
	}

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the option.
	 */
	public static function register() {
		register_setting(
			'legba_form_settings_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Tabs of the settings screen.
	 *
	 * @return array
	 */
	public static function tabs() {
		/**
		 * Filters the settings tabs (key => [label, dashicon]).
		 *
		 * @param array $tabs Tabs.
		 */
		return (array) apply_filters(
			'legba_form_settings_tabs',
			array(
				'design'  => array( __( 'Design', 'legba-form' ), 'dashicons-art' ),
				'email'   => array( __( 'Emails', 'legba-form' ), 'dashicons-email-alt' ),
				'spam'    => array( __( 'Spam protection', 'legba-form' ), 'dashicons-shield' ),
				'files'   => array( __( 'Attachments', 'legba-form' ), 'dashicons-paperclip' ),
				'privacy' => array( __( 'Privacy and access', 'legba-form' ), 'dashicons-lock' ),
			)
		);
	}

	/**
	 * Settings screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s    = self::get();
		$tabs = self::tabs();
		Admin::header( __( 'Settings', 'legba-form' ), __( 'Defaults for every form. Each form can change its own design, emails and limits in the builder.', 'legba-form' ) );
		settings_errors();
		echo '<div class="lgf-layout"><nav class="lgf-sidenav" role="tablist">';
		$first = true;
		foreach ( $tabs as $key => $tab ) {
			echo '<a href="#lgf-tab-' . esc_attr( $key ) . '" class="lgf-nav__item' . ( $first ? ' is-active' : '' ) . '" data-lgf-tab="' . esc_attr( $key ) . '"><span class="dashicons ' . esc_attr( $tab[1] ) . '" aria-hidden="true"></span><span>' . esc_html( $tab[0] ) . '</span></a>';
			$first = false;
		}
		echo '</nav><form method="post" action="options.php" class="lgf-main">';
		settings_fields( 'legba_form_settings_group' );
		$first = true;
		foreach ( array_keys( $tabs ) as $tab ) {
			echo '<section id="lgf-tab-' . esc_attr( $tab ) . '" class="lgf-tab"' . ( $first ? '' : ' hidden' ) . '>';
			$sections = array();
			foreach ( self::fields() as $k => $f ) {
				if ( $tab === $f[0] ) {
					$sections[ $f[1] ][ $k ] = $f;
				}
			}
			foreach ( $sections as $title => $fields ) {
				echo '<div class="lgf-box"><h2 class="lgf-box__h">' . esc_html( $title ) . '</h2><table class="form-table" role="presentation">';
				foreach ( $fields as $k => $f ) {
					self::row( $k, $f, isset( $s[ $k ] ) ? $s[ $k ] : $f[3] );
				}
				echo '</table></div>';
			}
			/**
			 * Prints extra content at the end of a settings tab.
			 *
			 * @param string $tab Tab key.
			 */
			do_action( 'legba_form_settings_tab', $tab );
			echo '</section>';
			$first = false;
		}
		echo '<div class="lgf-savebar">';
		submit_button( __( 'Save changes', 'legba-form' ), 'primary large', 'submit', false );
		echo '</div></form></div></div>';
	}

	/**
	 * One settings row.
	 *
	 * @param string $k Key.
	 * @param array  $f Field.
	 * @param mixed  $v Value.
	 */
	private static function row( $k, array $f, $v ) {
		$x    = $f[5];
		$id   = 'lgf-s-' . $k;
		$name = self::OPTION . '[' . $k . ']';
		$ph   = isset( $x['placeholder'] ) ? ' placeholder="' . esc_attr( $x['placeholder'] ) . '"' : '';
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $f[4] ) . '</label></th><td>';
		switch ( $f[2] ) {
			case 'bool':
				echo '<label class="lgf-switch"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( ! empty( $v ), true, false ) . '></label>';
				break;
			case 'int':
				echo '<input type="number" class="small-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (int) $v ) . '" min="' . esc_attr( isset( $x['min'] ) ? $x['min'] : 0 ) . '" max="' . esc_attr( isset( $x['max'] ) ? $x['max'] : '' ) . '">' . ( isset( $x['suffix'] ) ? ' <span class="lgf-suffix">' . esc_html( $x['suffix'] ) . '</span>' : '' );
				break;
			case 'select':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
				foreach ( $x['choices'] as $cv => $cl ) {
					echo '<option value="' . esc_attr( $cv ) . '"' . selected( (string) $v, (string) $cv, false ) . '>' . esc_html( $cl ) . '</option>';
				}
				echo '</select>';
				break;
			case 'color':
				echo '<input type="text" class="lgf-color" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $v ) . '">';
				break;
			case 'textarea':
				echo '<textarea class="large-text" rows="4" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">' . esc_textarea( (string) $v ) . '</textarea>';
				break;
			case 'longsecret':
				$has = '' !== (string) $v;
				echo '<textarea class="large-text code" rows="4" autocomplete="off" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" placeholder="' . esc_attr( $has ? __( 'Saved. Leave empty to keep it, type - to remove it.', 'legba-form' ) : '' ) . '"></textarea>';
				break;
			case 'secret':
				$has = '' !== (string) $v;
				echo '<input type="password" autocomplete="new-password" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="" placeholder="' . esc_attr( $has ? '•••• ' . substr( (string) $v, -4 ) : '' ) . '">';
				echo '<p class="description">' . esc_html( $has ? __( 'Saved. Leave empty to keep it, type - to remove it.', 'legba-form' ) : __( 'Not set.', 'legba-form' ) ) . '</p>';
				break;
			default:
				echo '<input type="' . esc_attr( 'email' === $f[2] ? 'email' : ( 'url' === $f[2] ? 'url' : 'text' ) ) . '" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $v ) . '"' . $ph . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $ph escaped above.
		}
		if ( isset( $x['desc'] ) ) {
			echo '<p class="description">' . esc_html( $x['desc'] ) . '</p>';
		}
		echo '</td></tr>';
	}
}
