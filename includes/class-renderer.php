<?php
/**
 * Front-end form markup. Works without JavaScript (posts to admin-post.php); front.js adds
 * live validation, conditional logic, steps, masks and AJAX submission.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Renderer.
 */
class Renderer {

	/**
	 * Instance counter.
	 *
	 * @var int
	 */
	private static $n = 0;

	/**
	 * Shortcode [legba_form id="12"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'    => 0,
				'title' => '',
			),
			$atts,
			'legba_form'
		);
		return self::render( absint( $atts['id'] ), array( 'title' => $atts['title'] ) );
	}

	/**
	 * Signed timestamp (forms posted faster than a person could are spam).
	 *
	 * @param int $time Timestamp.
	 * @return string
	 */
	public static function time_token( $time ) {
		return (int) $time . '.' . substr( wp_hash( 'lgf-time|' . (int) $time ), 0, 12 );
	}

	/**
	 * Seconds since a time token, -1 when forged.
	 *
	 * @param string $token Token.
	 * @param int    $now   Now.
	 * @return int
	 */
	public static function token_age( $token, $now ) {
		$parts = explode( '.', (string) $token );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) || ! hash_equals( self::time_token( (int) $parts[0] ), (string) $token ) ) {
			return -1;
		}
		return (int) $now - (int) $parts[0];
	}

	/**
	 * Splits fields into steps at page breaks.
	 *
	 * @param array $fields Fields.
	 * @return array[] Steps: [title, fields[], page field|null].
	 */
	public static function steps( array $fields ) {
		$steps = array(
			array(
				'title'  => '',
				'fields' => array(),
				'page'   => null,
			),
		);
		foreach ( $fields as $f ) {
			if ( 'page' === $f['type'] ) {
				if ( ! $steps[ count( $steps ) - 1 ]['fields'] && 1 === count( $steps ) ) {
					$steps[0]['title'] = $f['label'];
					$steps[0]['page']  = $f;
					continue;
				}
				$steps[] = array(
					'title'  => $f['label'],
					'fields' => array(),
					'page'   => $f,
				);
				continue;
			}
			$steps[ count( $steps ) - 1 ]['fields'][] = $f;
		}
		return $steps;
	}

	/**
	 * Full form markup.
	 *
	 * @param int   $id   Form ID.
	 * @param array $args title (yes|no|'').
	 * @return string
	 */
	public static function render( $id, array $args = array() ) {
		$form = Forms::runtime( Forms::get( $id ) );
		if ( ! $form || ( 'publish' !== $form['status'] && ! current_user_can( Settings::capability() ) ) ) {
			return current_user_can( Settings::capability() ) ? '<p class="lgf-notice lgf-notice--error">' . esc_html__( 'Legba Form: this form does not exist or is not published.', 'legba-form' ) . '</p>' : '';
		}
		Assets::enqueue_front( $form );
		$s   = $form['settings'];
		$uid = 'lgf-' . $form['id'] . '-' . ( ++self::$n );

		$theme   = '' !== $s['theme'] ? $s['theme'] : Settings::get( 'theme' );
		$classes = array( 'lgf', 'lgf-form-' . $form['id'], 'lgf-theme-' . $theme, 'lgf-labels-' . $s['label_position'], 'lgf-btn-' . Settings::get( 'button_style' ) );
		if ( 'auto' !== Settings::get( 'color_scheme' ) ) {
			$classes[] = 'lgf-scheme-' . Settings::get( 'color_scheme' );
		}
		if ( Settings::get( 'animations' ) ) {
			$classes[] = 'lgf-anim';
		}
		if ( Settings::get( 'button_full' ) ) {
			$classes[] = 'lgf-btn-full';
		}
		/**
		 * Filters the CSS classes of a form wrapper.
		 *
		 * @param string[] $classes Classes.
		 * @param array    $form    Form.
		 */
		$classes = (array) apply_filters( 'legba_form_form_classes', $classes, $form );
		$vars    = $s['max_width'] > 0 ? array( '--lgf-max' => (int) $s['max_width'] . 'px' ) : array();
		/**
		 * Filters the CSS custom properties of a form wrapper (per-form colors…).
		 *
		 * @param array $vars Property => value.
		 * @param array $form Form.
		 */
		$vars  = (array) apply_filters( 'legba_form_form_vars', $vars, $form );
		$style = '';
		foreach ( $vars as $prop => $value ) {
			if ( preg_match( '/^--lgf-[a-z0-9-]+$/', (string) $prop ) && preg_match( '/^[#a-zA-Z0-9.,% ()-]+$/', (string) $value ) ) {
				$style .= $prop . ':' . $value . ';';
			}
		}
		$html = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" id="' . esc_attr( $uid ) . '"' . ( '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '' ) . '>';

		$show_title = 'yes' === ( isset( $args['title'] ) ? $args['title'] : '' ) || ( '' === ( isset( $args['title'] ) ? $args['title'] : '' ) && $s['show_title'] );
		if ( $show_title ) {
			$html .= '<h2 class="lgf-title">' . esc_html( $form['title'] ) . '</h2>';
		}
		if ( '' !== trim( wp_strip_all_tags( $s['description'] ) ) ) {
			$html .= '<div class="lgf-desc">' . wp_kses( wpautop( $s['description'] ), Fields::allowed_html() ) . '</div>';
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display of a redirect result.
		if ( isset( $_GET['legba_form_done'] ) && absint( $_GET['legba_form_done'] ) === $form['id'] ) {
			$entry = isset( $_GET['legba_form_e'], $_GET['legba_form_k'] ) ? Submit::entry_from_link( absint( $_GET['legba_form_e'] ), sanitize_text_field( wp_unslash( $_GET['legba_form_k'] ) ) ) : null;
			// phpcs:enable
			return $html . '<div class="lgf-confirmation" role="status">' . Submit::confirmation_html( $form, $entry ) . '</div></div>';
		}

		/**
		 * Filters a notice printed above the form (payment cancelled, draft restored…).
		 *
		 * @param string $notice Escaped HTML.
		 * @param array  $form   Form.
		 */
		$html .= (string) apply_filters( 'legba_form_form_notice', '', $form );
		/**
		 * Filters a gate shown instead of the form (access code…). '' = show the form.
		 *
		 * @param string $gate Escaped HTML.
		 * @param array  $form Form.
		 */
		$gate = (string) apply_filters( 'legba_form_gate', '', $form );
		if ( '' !== $gate ) {
			return $html . $gate . '</div>';
		}
		$closed = Forms::closed_reason( $form );
		if ( '' !== $closed ) {
			return $html . '<div class="lgf-notice lgf-notice--info">' . esc_html( $closed ) . '</div></div>';
		}
		if ( $s['login_required'] && ! is_user_logged_in() ) {
			return $html . '<div class="lgf-notice lgf-notice--info">' . esc_html( $s['login_message'] ) . ' <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'Log in', 'legba-form' ) . '</a></div></div>';
		}
		if ( 'user' === $s['one_per'] && is_user_logged_in() && Entries::exists_for( $form['id'], '', get_current_user_id() ) ) {
			return $html . '<div class="lgf-notice lgf-notice--info">' . esc_html__( 'You have already filled this form. Thank you!', 'legba-form' ) . '</div></div>';
		}

		$steps  = self::steps( $form['fields'] );
		$multi  = count( $steps ) > 1;
		$config = array(
			'id'       => $form['id'],
			'steps'    => count( $steps ),
			'scroll'   => (bool) $s['scroll_to_top'],
			'progress' => $s['progress'],
		);
		/**
		 * Filters the configuration passed to front.js for a form.
		 *
		 * @param array $config Config.
		 * @param array $form   Form.
		 */
		$config = (array) apply_filters( 'legba_form_form_config', $config, $form );

		$html .= '<form class="lgf-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data" novalidate data-lgf="' . esc_attr( (string) wp_json_encode( $config ) ) . '">';
		$html .= '<input type="hidden" name="action" value="legba_form_submit"><input type="hidden" name="legba_form_form" value="' . esc_attr( $form['id'] ) . '">';
		$html .= '<input type="hidden" name="legba_form_nonce" value="' . esc_attr( wp_create_nonce( Submit::NONCE ) ) . '">';
		$html .= '<input type="hidden" name="legba_form_t" value="' . esc_attr( self::time_token( time() ) ) . '">';
		$html .= '<input type="hidden" name="legba_form_page" value="' . esc_attr( (string) get_permalink() ) . '">';
		if ( Settings::get( 'honeypot' ) ) {
			$html .= '<div class="lgf-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this field empty', 'legba-form' ) . ' <input type="text" name="legba_form_hp" tabindex="-1" autocomplete="off"></label></div>';
		}

		if ( $multi && 'none' !== $s['progress'] ) {
			$html .= self::progress( $steps, $s['progress'] );
		}
		$html .= '<div class="lgf-steps">';
		foreach ( $steps as $i => $step ) {
			$html .= '<fieldset class="lgf-step' . ( 0 === $i ? ' is-active' : '' ) . '" data-step="' . esc_attr( $i ) . '"' . ( 0 === $i ? '' : ' hidden' ) . ( $step['page'] && ! empty( $step['page']['logic']['enabled'] ) ? ' data-logic="' . esc_attr( (string) wp_json_encode( $step['page']['logic'] ) ) . '"' : '' ) . '>';
			if ( $multi && '' !== $step['title'] ) {
				$html .= '<legend class="lgf-step__title">' . esc_html( $step['title'] ) . '</legend>';
			}
			$html .= '<div class="lgf-grid">';
			foreach ( $step['fields'] as $f ) {
				$html .= self::field( $f, $uid, $s );
			}
			$html .= '</div>';
			$html .= '<div class="lgf-nav">';
			if ( $i > 0 ) {
				$prev  = $step['page'] && '' !== $step['page']['prev_label'] ? $step['page']['prev_label'] : __( 'Back', 'legba-form' );
				$html .= '<button type="button" class="lgf-btn lgf-btn--ghost" data-lgf-prev>' . esc_html( $prev ) . '</button>';
			}
			if ( $i < count( $steps ) - 1 ) {
				$next_page = $steps[ $i + 1 ]['page'];
				$next      = $next_page && '' !== $next_page['next_label'] ? $next_page['next_label'] : __( 'Next', 'legba-form' );
				$html     .= '<button type="button" class="lgf-btn lgf-btn--primary" data-lgf-next>' . esc_html( $next ) . ' <span aria-hidden="true">→</span></button>';
			} else {
				/**
				 * Filters extra markup printed just before the submit button (payment summary…).
				 *
				 * @param string $html Html.
				 * @param array  $form Form.
				 */
				$html .= (string) apply_filters( 'legba_form_before_submit', '', $form );
				$html .= '<button type="submit" class="lgf-btn lgf-btn--primary lgf-submit"><span class="lgf-submit__label">' . esc_html( $s['submit_label'] ) . '</span><span class="lgf-spinner" aria-hidden="true"></span></button>';
			}
			$html .= '</div></fieldset>';
		}
		$html .= '</div><div class="lgf-message" role="alert" hidden></div></form></div>';
		return $html;
	}

	/**
	 * Progress bar or step list.
	 *
	 * @param array  $steps Steps.
	 * @param string $kind  bar|steps.
	 * @return string
	 */
	private static function progress( array $steps, $kind ) {
		$n    = count( $steps );
		$html = '<div class="lgf-progress lgf-progress--' . esc_attr( $kind ) . '" data-lgf-progress>';
		if ( 'steps' === $kind ) {
			$html .= '<ol class="lgf-progress__steps">';
			foreach ( $steps as $i => $step ) {
				/* translators: %d: step number. */
				$label = '' !== $step['title'] ? $step['title'] : sprintf( __( 'Step %d', 'legba-form' ), $i + 1 );
				$html .= '<li class="' . ( 0 === $i ? 'is-active' : '' ) . '" data-step="' . esc_attr( $i ) . '"><span class="lgf-progress__dot">' . esc_html( (string) ( $i + 1 ) ) . '</span><span class="lgf-progress__label">' . esc_html( $label ) . '</span></li>';
			}
			return $html . '</ol></div>';
		}
		/* translators: 1: current step, 2: number of steps. */
		$text = sprintf( __( 'Step %1$d of %2$d', 'legba-form' ), 1, $n );
		return $html . '<div class="lgf-progress__text"><span data-lgf-progress-text>' . esc_html( $text ) . '</span><span data-lgf-progress-pct>' . esc_html( (string) round( 100 / $n ) ) . ' %</span></div><div class="lgf-progress__track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . esc_attr( (string) round( 100 / $n ) ) . '"><span style="width:' . esc_attr( (string) round( 100 / $n ) ) . '%"></span></div></div>';
	}

	/**
	 * One field.
	 *
	 * @param array  $f   Field.
	 * @param string $uid Form instance id.
	 * @param array  $s   Form settings.
	 * @return string
	 */
	public static function field( array $f, $uid, array $s ) {
		if ( 'file' === $f['type'] ) {
			if ( ! Uploads::enabled( $s ) ) {
				return '';
			}
			$f = Uploads::effective( $f );
		}
		$type    = $f['type'];
		$id      = $uid . '-' . $f['key'];
		$name    = 'lgf[' . $f['key'] . ']';
		$default = Merge_Tags::dynamic_default( (string) $f['default'] );
		$req     = $f['required'] ? ' required aria-required="true"' : '';
		$ph      = '' !== $f['placeholder'] ? $f['placeholder'] : ( 'floating' === $s['label_position'] ? ' ' : '' );
		$attrs   = ' data-id="' . esc_attr( $f['id'] ) . '" data-key="' . esc_attr( $f['key'] ) . '" data-type="' . esc_attr( $type ) . '"';
		if ( ! empty( $f['logic']['enabled'] ) ) {
			$attrs .= ' data-logic="' . esc_attr( (string) wp_json_encode( $f['logic'] ) ) . '"';
		}
		if ( ! empty( $f['error'] ) ) {
			$attrs .= ' data-error="' . esc_attr( $f['error'] ) . '"';
		}
		if ( 'checkbox' === $type && ( '' !== $f['min_choices'] || '' !== $f['max_choices'] ) ) {
			$attrs .= ' data-min-choices="' . esc_attr( (string) $f['min_choices'] ) . '" data-max-choices="' . esc_attr( (string) $f['max_choices'] ) . '"';
		}
		if ( in_array( $type, array( 'text', 'textarea' ), true ) && '' !== $f['minlength'] ) {
			$attrs .= ' data-minlength="' . esc_attr( (string) (int) $f['minlength'] ) . '"';
		}
		$class = 'lgf-field lgf-type-' . $type . ' lgf-w-' . $f['width'] . ( $f['required'] ? ' is-required' : '' ) . ( '' !== $f['css'] ? ' ' . $f['css'] : '' ) . ( $f['hide_label'] ? ' lgf-nolabel' : '' );

		if ( 'hidden' === $type ) {
			return '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $default ) . '"' . $attrs . ' class="lgf-hidden-field">';
		}
		if ( 'heading' === $type ) {
			$level = in_array( $f['level'], array( 'h2', 'h3', 'h4' ), true ) ? $f['level'] : 'h3';
			return '<div class="' . esc_attr( $class ) . '"' . $attrs . '><' . $level . ' class="lgf-heading">' . esc_html( $f['label'] ) . '</' . $level . '>' . ( '' !== $f['content'] ? '<p class="lgf-heading__sub">' . esc_html( $f['content'] ) . '</p>' : '' ) . '</div>';
		}
		if ( 'html' === $type ) {
			return '<div class="' . esc_attr( $class ) . '"' . $attrs . '>' . wp_kses( wpautop( $f['content'] ), Fields::allowed_html() ) . '</div>';
		}
		if ( 'divider' === $type ) {
			return '<div class="' . esc_attr( $class ) . '"' . $attrs . '><hr class="lgf-divider"></div>';
		}

		$label_html = '<span class="lgf-label__text">' . esc_html( $f['label'] ) . '</span>' . ( $f['required'] ? '<span class="lgf-req" aria-hidden="true">*</span>' : '' );
		/**
		 * Filters the field types drawn as a fieldset with a legend (groups of inputs).
		 *
		 * @param string[] $types Types.
		 */
		$group    = in_array( $type, (array) apply_filters( 'legba_form_group_types', array( 'radio', 'checkbox', 'name', 'address', 'rating', 'scale', 'consent' ) ), true );
		$help_id  = $id . '-help';
		$err_id   = $id . '-err';
		$describe = ' aria-describedby="' . esc_attr( ( '' !== $f['help'] ? $help_id . ' ' : '' ) . $err_id ) . '"';
		$input    = '';
		$counter  = '';

		switch ( $type ) {
			case 'textarea':
				$input = '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="' . esc_attr( (int) $f['rows'] ) . '" placeholder="' . esc_attr( $ph ) . '"' . ( '' !== $f['maxlength'] ? ' maxlength="' . esc_attr( (int) $f['maxlength'] ) . '"' : '' ) . $req . $describe . '>' . esc_textarea( $default ) . '</textarea>';
				break;
			case 'select':
				$multiple = ! empty( $f['multiple'] );
				$input    = '<div class="lgf-select"><select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . ( $multiple ? '[]' : '' ) ) . '"' . ( $multiple ? ' multiple' : '' ) . $req . $describe . '>';
				if ( ! $multiple ) {
					$input .= '<option value="">' . esc_html( '' !== $f['placeholder'] ? $f['placeholder'] : __( '— Choose —', 'legba-form' ) ) . '</option>';
				}
				foreach ( self::ordered_options( $f ) as $o ) {
					$input .= '<option value="' . esc_attr( $o['value'] ) . '"' . selected( ! empty( $o['selected'] ) || $default === $o['value'], true, false ) . disabled( ! empty( $o['disabled'] ), true, false ) . '>' . esc_html( $o['label'] ) . self::price_suffix( $o ) . '</option>';
				}
				$input .= '</select></div>';
				break;
			case 'radio':
			case 'checkbox':
				$input = '<div class="lgf-choices lgf-layout-' . esc_attr( $f['layout'] ) . '">';
				foreach ( self::ordered_options( $f ) as $i => $o ) {
					$oid    = $id . '-' . $i;
					$input .= '<label class="lgf-choice' . ( ! empty( $o['disabled'] ) ? ' is-disabled' : '' ) . '" for="' . esc_attr( $oid ) . '"><input type="' . esc_attr( $type ) . '" id="' . esc_attr( $oid ) . '" name="' . esc_attr( $name . ( 'checkbox' === $type ? '[]' : '' ) ) . '" value="' . esc_attr( $o['value'] ) . '"' . checked( ( ! empty( $o['selected'] ) || $default === $o['value'] ) && empty( $o['disabled'] ), true, false ) . disabled( ! empty( $o['disabled'] ), true, false ) . ( 'radio' === $type ? $req : '' ) . '><span class="lgf-choice__mark" aria-hidden="true"></span>' . ( ! empty( $o['image'] ) ? '<img class="lgf-choice__img" src="' . esc_url( $o['image'] ) . '" alt="" loading="lazy">' : '' ) . '<span class="lgf-choice__label">' . esc_html( $o['label'] ) . self::price_suffix( $o ) . '</span></label>';
				}
				if ( ! empty( $f['other'] ) ) {
					$oid    = $id . '-other';
					$input .= '<label class="lgf-choice lgf-choice--other" for="' . esc_attr( $oid ) . '"><input type="' . esc_attr( $type ) . '" id="' . esc_attr( $oid ) . '" name="' . esc_attr( $name . ( 'checkbox' === $type ? '[]' : '' ) ) . '" value="__other" data-lgf-other><span class="lgf-choice__mark" aria-hidden="true"></span><span class="lgf-choice__label">' . esc_html__( 'Other', 'legba-form' ) . '</span></label><input type="text" class="lgf-other-input" name="' . esc_attr( 'lgf[' . $f['key'] . '__other]' ) . '" aria-label="' . esc_attr__( 'Other', 'legba-form' ) . '" placeholder="' . esc_attr__( 'Please specify', 'legba-form' ) . '" hidden>';
				}
				$input .= '</div>';
				break;
			case 'name':
				$parts = 'full' === $f['format'] ? array( 'full' => __( 'Full name', 'legba-form' ) ) : ( 'first_middle_last' === $f['format'] ? array(
					'first'  => __( 'First name', 'legba-form' ),
					'middle' => __( 'Middle name', 'legba-form' ),
					'last'   => __( 'Last name', 'legba-form' ),
				) : array(
					'first' => __( 'First name', 'legba-form' ),
					'last'  => __( 'Last name', 'legba-form' ),
				) );
				$auto  = array(
					'first'  => 'given-name',
					'middle' => 'additional-name',
					'last'   => 'family-name',
					'full'   => 'name',
				);
				$input = '<div class="lgf-subfields lgf-cols-' . count( $parts ) . '">';
				foreach ( $parts as $p => $plabel ) {
					$input .= '<span class="lgf-sub"><input type="text" id="' . esc_attr( $id . '-' . $p ) . '" name="' . esc_attr( $name . '[' . $p . ']' ) . '" autocomplete="' . esc_attr( $auto[ $p ] ) . '" placeholder="' . esc_attr( 'floating' === $s['label_position'] ? ' ' : '' ) . '"' . ( $f['required'] && 'middle' !== $p ? ' required' : '' ) . '><label class="lgf-sub__label" for="' . esc_attr( $id . '-' . $p ) . '">' . esc_html( $plabel ) . '</label></span>';
				}
				$input .= '</div>';
				break;
			case 'address':
				$parts = array(
					'line1'   => array( __( 'Street address', 'legba-form' ), 'address-line1', 'full' ),
					'line2'   => array( __( 'Apartment, suite (optional)', 'legba-form' ), 'address-line2', 'full' ),
					'city'    => array( __( 'City', 'legba-form' ), 'address-level2', 'half' ),
					'state'   => array( __( 'Province / State', 'legba-form' ), 'address-level1', 'half' ),
					'postal'  => array( __( 'Postal code', 'legba-form' ), 'postal-code', 'half' ),
					'country' => array( __( 'Country', 'legba-form' ), 'country-name', 'half' ),
				);
				if ( 'simple' === $f['format'] ) {
					unset( $parts['line2'], $parts['state'], $parts['country'] );
				}
				$input = '<div class="lgf-subfields lgf-address">';
				foreach ( $parts as $p => $conf ) {
					$value  = 'country' === $p ? $f['country'] : '';
					$input .= '<span class="lgf-sub lgf-w-' . esc_attr( $conf[2] ) . '"><input type="text" id="' . esc_attr( $id . '-' . $p ) . '" name="' . esc_attr( $name . '[' . $p . ']' ) . '" autocomplete="' . esc_attr( $conf[1] ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( 'floating' === $s['label_position'] ? ' ' : '' ) . '"' . ( $f['required'] && in_array( $p, array( 'line1', 'city', 'postal' ), true ) ? ' required' : '' ) . ( 'postal' === $p ? ' data-mask="postal_ca"' : '' ) . '><label class="lgf-sub__label" for="' . esc_attr( $id . '-' . $p ) . '">' . esc_html( $conf[0] ) . '</label></span>';
				}
				$input .= '</div>';
				break;
			case 'file':
				$accept = implode(
					',',
					array_map(
						static function ( $e ) {
							return '.' . $e;
						},
						explode( ',', $f['accept'] )
					)
				);
				/* translators: 1: accepted extensions, 2: size in MB. */
				$limits = sprintf( __( '%1$s · up to %2$d MB', 'legba-form' ), strtoupper( str_replace( ',', ', ', $f['accept'] ) ), (int) $f['max_size'] );
				$input  = '<div class="lgf-drop" data-max-size="' . esc_attr( (int) $f['max_size'] ) . '" data-max-files="' . esc_attr( (int) $f['max_files'] ) . '"><input type="file" id="' . esc_attr( $id ) . '" name="' . esc_attr( 'legba_form_file_' . $f['key'] . '[]' ) . '" accept="' . esc_attr( $accept ) . '"' . ( $f['max_files'] > 1 ? ' multiple' : '' ) . $req . $describe . '><span class="lgf-drop__icon" aria-hidden="true"></span><span class="lgf-drop__text">' . esc_html__( 'Drag your file here or click to choose', 'legba-form' ) . '</span><span class="lgf-drop__limits">' . esc_html( $limits ) . '</span><ul class="lgf-drop__list" aria-live="polite"></ul></div>';
				break;
			case 'rating':
				$input = '<div class="lgf-rating" role="radiogroup">';
				for ( $i = (int) $f['stars']; $i >= 1; $i-- ) {
					/* translators: %d: number of stars. */
					$input .= '<input type="radio" id="' . esc_attr( $id . '-' . $i ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $i ) . '"' . checked( (string) $i, $default, false ) . ( 1 === $i ? $req : '' ) . '><label for="' . esc_attr( $id . '-' . $i ) . '" title="' . esc_attr( sprintf( _n( '%d star', '%d stars', $i, 'legba-form' ), $i ) ) . '"><span class="screen-reader-text">' . esc_html( sprintf( _n( '%d star', '%d stars', $i, 'legba-form' ), $i ) ) . '</span></label>';
				}
				$input .= '</div>';
				break;
			case 'scale':
				$input = '<div class="lgf-scale" role="radiogroup">';
				for ( $i = 0; $i <= 10; $i++ ) {
					$input .= '<label class="lgf-scale__opt"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $i ) . '"' . checked( (string) $i, $default, false ) . ( 0 === $i ? $req : '' ) . '><span>' . esc_html( (string) $i ) . '</span></label>';
				}
				$input .= '</div>';
				if ( '' !== $f['low_label'] || '' !== $f['high_label'] ) {
					$input .= '<div class="lgf-scale__labels"><span>' . esc_html( $f['low_label'] ) . '</span><span>' . esc_html( $f['high_label'] ) . '</span></div>';
				}
				break;
			case 'range':
				$value = '' !== $default ? $default : (string) ( ( (float) $f['min'] + (float) $f['max'] ) / 2 );
				$input = '<div class="lgf-range"><input type="range" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" min="' . esc_attr( $f['min'] ) . '" max="' . esc_attr( $f['max'] ) . '" step="' . esc_attr( '' !== $f['step'] ? $f['step'] : 1 ) . '" value="' . esc_attr( $value ) . '"' . $describe . '><output for="' . esc_attr( $id ) . '" data-prefix="' . esc_attr( $f['prefix'] ) . '" data-suffix="' . esc_attr( $f['suffix'] ) . '">' . esc_html( $f['prefix'] . $value . $f['suffix'] ) . '</output></div>';
				break;
			case 'consent':
				$text  = '' !== trim( wp_strip_all_tags( $f['text'] ) ) ? wp_kses( $f['text'], Fields::allowed_html() ) : esc_html( $f['label'] );
				$input = '<label class="lgf-choice lgf-consent" for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1"' . $req . $describe . '><span class="lgf-choice__mark" aria-hidden="true"></span><span class="lgf-choice__label">' . $text . ( $f['required'] ? '<span class="lgf-req" aria-hidden="true">*</span>' : '' ) . '</span></label>';
				break;
			default:
				$types  = array(
					'email'  => array( 'email', 'email', 'email' ),
					'phone'  => array( 'tel', 'tel', 'tel' ),
					'number' => array( 'number', '', 'decimal' ),
					'url'    => array( 'url', 'url', 'url' ),
					'date'   => array( 'date', '', '' ),
					'time'   => array( 'time', '', '' ),
					'text'   => array( 'text', '', '' ),
				);
				$custom = '';
				if ( ! isset( $types[ $type ] ) ) {
					/**
					 * Renders the input of an add-on field type ('' = default text input).
					 *
					 * @param string $html Input markup.
					 * @param array  $f    Field.
					 * @param string $id   Input id.
					 * @param string $name Input name.
					 * @param array  $s    Form settings.
					 */
					$custom = (string) apply_filters( 'legba_form_render_input', '', $f, $id, $name, $s );
				}
				if ( '' !== $custom ) {
					$input = $custom;
					break;
				}
				$t     = isset( $types[ $type ] ) ? $types[ $type ] : $types['text'];
				$extra = '';
				if ( 'number' === $type ) {
					foreach ( array( 'min', 'max', 'step' ) as $a ) {
						if ( '' !== $f[ $a ] ) {
							$extra .= ' ' . $a . '="' . esc_attr( $f[ $a ] ) . '"';
						}
					}
				}
				if ( 'date' === $type ) {
					$today = wp_date( 'Y-m-d' );
					$min   = Fields::relative_date( $f['date_min'], $today );
					$max   = Fields::relative_date( $f['date_max'], $today );
					$extra = ( '' !== $min ? ' min="' . esc_attr( $min ) . '"' : '' ) . ( '' !== $max ? ' max="' . esc_attr( $max ) . '"' : '' ) . ( ! empty( $f['no_weekends'] ) ? ' data-no-weekends="1"' : '' );
				}
				if ( 'time' === $type ) {
					$extra = ( '' !== $f['min'] ? ' min="' . esc_attr( $f['min'] ) . '"' : '' ) . ( '' !== $f['max'] ? ' max="' . esc_attr( $f['max'] ) . '"' : '' ) . ( '' !== $f['step'] ? ' step="' . esc_attr( (int) $f['step'] * 60 ) . '"' : '' );
				}
				if ( 'text' === $type ) {
					if ( '' !== $f['maxlength'] ) {
						$extra .= ' maxlength="' . esc_attr( (int) $f['maxlength'] ) . '"';
					}
					if ( '' !== $f['pattern'] ) {
						$extra .= ' pattern="' . esc_attr( $f['pattern'] ) . '"';
					}
					if ( '' !== $f['mask'] ) {
						$extra .= ' data-mask="' . esc_attr( $f['mask'] ) . '"' . ( 'custom' === $f['mask'] ? ' data-mask-pattern="' . esc_attr( $f['mask_custom'] ) . '"' : '' );
					}
				}
				if ( 'phone' === $type && '' !== $f['mask'] ) {
					$extra .= ' data-mask="phone_' . esc_attr( $f['mask'] ) . '"';
				}
				$input = '<input type="' . esc_attr( $t[0] ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $default ) . '" placeholder="' . esc_attr( $ph ) . '"' . ( '' !== $t[1] ? ' autocomplete="' . esc_attr( $t[1] ) . '"' : '' ) . ( '' !== $t[2] ? ' inputmode="' . esc_attr( $t[2] ) . '"' : '' ) . $extra . $req . $describe . '>';
				if ( 'number' === $type && ( '' !== $f['prefix'] || '' !== $f['suffix'] ) ) {
					$input = '<div class="lgf-affix">' . ( '' !== $f['prefix'] ? '<span class="lgf-affix__pre">' . esc_html( $f['prefix'] ) . '</span>' : '' ) . $input . ( '' !== $f['suffix'] ? '<span class="lgf-affix__suf">' . esc_html( $f['suffix'] ) . '</span>' : '' ) . '</div>';
				}
		}

		if ( in_array( $type, array( 'text', 'textarea' ), true ) && ! empty( $f['counter'] ) && '' !== $f['maxlength'] ) {
			$counter = '<span class="lgf-counter" aria-live="polite" data-max="' . esc_attr( (int) $f['maxlength'] ) . '">0 / ' . esc_html( (string) (int) $f['maxlength'] ) . '</span>';
		}
		$help  = '' !== $f['help'] ? '<p class="lgf-help" id="' . esc_attr( $help_id ) . '">' . esc_html( $f['help'] ) . '</p>' : '';
		$error = '<p class="lgf-error" id="' . esc_attr( $err_id ) . '" hidden></p>';

		if ( $group ) {
			$legend = 'consent' === $type ? '<legend class="screen-reader-text">' . esc_html( $f['label'] ) . '</legend>' : '<legend class="lgf-label">' . $label_html . '</legend>';
			return '<fieldset class="' . esc_attr( $class ) . '"' . $attrs . '>' . $legend . $input . $help . $error . '</fieldset>';
		}
		$label = '<label class="lgf-label" for="' . esc_attr( $id ) . '">' . $label_html . '</label>';
		if ( 'floating' === $s['label_position'] && in_array( $type, array( 'text', 'email', 'phone', 'number', 'url', 'textarea' ), true ) && '' === $f['placeholder'] ) {
			return '<div class="' . esc_attr( $class . ' lgf-float' ) . '"' . $attrs . '><div class="lgf-float__box">' . $input . $label . '</div>' . $counter . $help . $error . '</div>';
		}
		return '<div class="' . esc_attr( $class ) . '"' . $attrs . '>' . $label . $input . $counter . $help . $error . '</div>';
	}

	/**
	 * Options, shuffled when asked.
	 *
	 * @param array $f Field.
	 * @return array
	 */
	private static function ordered_options( array $f ) {
		$options = $f['options'];
		if ( ! empty( $f['randomize'] ) ) {
			shuffle( $options );
		}
		foreach ( $options as $i => $o ) {
			if ( ! empty( $o['note'] ) ) {
				$options[ $i ]['label'] = $o['label'] . ' (' . $o['note'] . ')';
			}
		}
		return $options;
	}

	/**
	 * " — 25,00 $" after a priced choice.
	 *
	 * @param array $o Option.
	 * @return string Escaped.
	 */
	private static function price_suffix( array $o ) {
		if ( ! isset( $o['price'] ) || (float) $o['price'] <= 0 ) {
			return '';
		}
		/**
		 * Filters the formatted price of a choice.
		 *
		 * @param string $text  Price text.
		 * @param float  $price Price.
		 */
		$text = (string) apply_filters( 'legba_form_format_price', number_format_i18n( (float) $o['price'], 2 ), (float) $o['price'] );
		return ' <span class="lgf-price">' . esc_html( $text ) . '</span>';
	}
}
