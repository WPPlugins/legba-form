<?php
/**
 * Field types: registry, definition cleaning, request values, validation and display.
 *
 * A form is a list of field definitions (arrays). Each definition is cleaned against a
 * whitelist when the builder saves it, so nothing unexpected is ever stored or rendered.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Fields.
 */
class Fields {

	/**
	 * Field types: key => [label, group, icon, input (stores a value), options (has choices)].
	 *
	 * @return array
	 */
	public static function types() {
		$types = array(
			'text'     => array( __( 'Single line text', 'legba-form' ), 'basic', 'editor-textcolor', true, false ),
			'textarea' => array( __( 'Paragraph text', 'legba-form' ), 'basic', 'editor-paragraph', true, false ),
			'email'    => array( __( 'Email', 'legba-form' ), 'basic', 'email', true, false ),
			'phone'    => array( __( 'Phone', 'legba-form' ), 'basic', 'phone', true, false ),
			'number'   => array( __( 'Number', 'legba-form' ), 'basic', 'calculator', true, false ),
			'select'   => array( __( 'Dropdown', 'legba-form' ), 'basic', 'arrow-down-alt2', true, true ),
			'radio'    => array( __( 'Multiple choice', 'legba-form' ), 'basic', 'marker', true, true ),
			'checkbox' => array( __( 'Checkboxes', 'legba-form' ), 'basic', 'yes-alt', true, true ),
			'name'     => array( __( 'Name', 'legba-form' ), 'fancy', 'admin-users', true, false ),
			'address'  => array( __( 'Address', 'legba-form' ), 'fancy', 'location', true, false ),
			'date'     => array( __( 'Date', 'legba-form' ), 'fancy', 'calendar-alt', true, false ),
			'time'     => array( __( 'Time', 'legba-form' ), 'fancy', 'clock', true, false ),
			'url'      => array( __( 'Website', 'legba-form' ), 'fancy', 'admin-links', true, false ),
			'file'     => array( __( 'File upload', 'legba-form' ), 'fancy', 'upload', true, false ),
			'rating'   => array( __( 'Star rating', 'legba-form' ), 'fancy', 'star-filled', true, false ),
			'scale'    => array( __( 'Opinion scale (0-10)', 'legba-form' ), 'fancy', 'chart-bar', true, false ),
			'range'    => array( __( 'Slider', 'legba-form' ), 'fancy', 'leftright', true, false ),
			'consent'  => array( __( 'Consent', 'legba-form' ), 'fancy', 'privacy', true, false ),
			'hidden'   => array( __( 'Hidden field', 'legba-form' ), 'fancy', 'hidden', true, false ),
			'heading'  => array( __( 'Section title', 'legba-form' ), 'layout', 'heading', false, false ),
			'html'     => array( __( 'Text / HTML', 'legba-form' ), 'layout', 'editor-code', false, false ),
			'divider'  => array( __( 'Divider', 'legba-form' ), 'layout', 'minus', false, false ),
			'page'     => array( __( 'Page break (new step)', 'legba-form' ), 'layout', 'media-default', false, false ),
		);
		/**
		 * Filters the field types (add-ons register more: calculation, signature…).
		 *
		 * @param array $types key => [label, group, icon, input, options].
		 */
		return (array) apply_filters( 'legba_form_field_types', $types );
	}

	/**
	 * Whether a type stores a value.
	 *
	 * @param string $type Type.
	 * @return bool
	 */
	public static function is_input( $type ) {
		$types = self::types();
		return isset( $types[ $type ] ) && ! empty( $types[ $type ][3] );
	}

	/**
	 * Whether a type has choices.
	 *
	 * @param string $type Type.
	 * @return bool
	 */
	public static function has_options( $type ) {
		$types = self::types();
		return isset( $types[ $type ] ) && ! empty( $types[ $type ][4] );
	}

	/**
	 * Comparison operators of conditional logic.
	 *
	 * @return string[]
	 */
	public static function operators() {
		return array( 'is', 'is_not', 'contains', 'not_contains', 'starts', 'ends', 'gt', 'lt', 'empty', 'not_empty' );
	}

	/**
	 * Cleans one field definition coming from the builder. Pure apart from WP sanitizers.
	 *
	 * @param array $f    Raw definition.
	 * @param array $keys Keys already used in the form (to keep them unique).
	 * @return array|null Clean definition, or null when the type is unknown.
	 */
	public static function clean_definition( array $f, array &$keys = array() ) {
		$types = self::types();
		$type  = isset( $f['type'] ) ? (string) $f['type'] : '';
		if ( ! isset( $types[ $type ] ) ) {
			return null;
		}
		$text  = static function ( $key, $max = 250 ) use ( $f ) {
			return isset( $f[ $key ] ) && is_scalar( $f[ $key ] ) ? mb_substr( sanitize_text_field( (string) $f[ $key ] ), 0, $max ) : '';
		};
		$long  = static function ( $key, $max = 5000 ) use ( $f ) {
			return isset( $f[ $key ] ) && is_scalar( $f[ $key ] ) ? mb_substr( sanitize_textarea_field( (string) $f[ $key ] ), 0, $max ) : '';
		};
		$num   = static function ( $key ) use ( $f ) {
			return isset( $f[ $key ] ) && is_numeric( $f[ $key ] ) ? 0 + $f[ $key ] : '';
		};
		$bool  = static function ( $key ) use ( $f ) {
			return ! empty( $f[ $key ] ) && 'false' !== $f[ $key ];
		};
		$id    = isset( $f['id'] ) ? preg_replace( '/[^a-z0-9_]/', '', strtolower( (string) $f['id'] ) ) : '';
		$id    = '' === $id ? 'f' . substr( md5( wp_json_encode( $f ) . count( $keys ) ), 0, 8 ) : substr( $id, 0, 32 );
		$label = $text( 'label', 300 );
		$key   = isset( $f['key'] ) ? sanitize_key( (string) $f['key'] ) : '';
		$key   = '' === $key ? sanitize_key( remove_accents( str_replace( ' ', '_', strtolower( $label ) ) ) ) : $key;
		$key   = '' === $key ? $id : substr( $key, 0, 40 );
		$base  = $key;
		$n     = 2;
		while ( in_array( $key, $keys, true ) ) {
			$key = $base . '_' . ( $n++ );
		}
		$keys[] = $key;

		$out = array(
			'id'          => $id,
			'type'        => $type,
			'key'         => $key,
			'label'       => $label,
			'placeholder' => $text( 'placeholder' ),
			'help'        => $text( 'help', 500 ),
			'required'    => $bool( 'required' ),
			'default'     => $text( 'default', 500 ),
			'width'       => isset( $f['width'] ) && in_array( $f['width'], array( 'full', 'half', 'third', 'two-thirds', 'quarter' ), true ) ? $f['width'] : 'full',
			'css'         => implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', $text( 'css', 100 ) ) ) ),
			'hide_label'  => $bool( 'hide_label' ),
			'error'       => $text( 'error' ),
			'admin_label' => $text( 'admin_label' ),
		);

		switch ( $type ) {
			case 'text':
			case 'textarea':
				$out['minlength']   = $num( 'minlength' );
				$out['maxlength']   = $num( 'maxlength' );
				$out['counter']     = $bool( 'counter' );
				$out['pattern']     = isset( $f['pattern'] ) && is_scalar( $f['pattern'] ) && self::valid_regex( (string) $f['pattern'] ) ? mb_substr( (string) $f['pattern'], 0, 200 ) : '';
				$out['mask']        = isset( $f['mask'] ) && in_array( $f['mask'], array( '', 'postal_ca', 'zip_us', 'nas', 'custom' ), true ) ? $f['mask'] : '';
				$out['mask_custom'] = $text( 'mask_custom', 60 );
				$out['rows']        = 'textarea' === $type ? max( 2, min( 20, (int) ( $num( 'rows' ) ? $num( 'rows' ) : 4 ) ) ) : '';
				break;
			case 'phone':
				$out['mask'] = isset( $f['mask'] ) && in_array( $f['mask'], array( '', 'na', 'intl' ), true ) ? $f['mask'] : 'na';
				break;
			case 'number':
			case 'range':
				$out['min']    = $num( 'min' );
				$out['max']    = $num( 'max' );
				$out['step']   = $num( 'step' );
				$out['prefix'] = $text( 'prefix', 20 );
				$out['suffix'] = $text( 'suffix', 20 );
				if ( 'range' === $type ) {
					$out['min'] = '' === $out['min'] ? 0 : $out['min'];
					$out['max'] = '' === $out['max'] ? 100 : $out['max'];
				}
				break;
			case 'select':
			case 'radio':
			case 'checkbox':
				$out['options']     = self::clean_options( isset( $f['options'] ) ? $f['options'] : array() );
				$out['layout']      = isset( $f['layout'] ) && in_array( $f['layout'], array( 'stack', 'inline', 'columns2', 'columns3', 'cards' ), true ) ? $f['layout'] : 'stack';
				$out['other']       = $bool( 'other' );
				$out['multiple']    = 'select' === $type && $bool( 'multiple' );
				$out['min_choices'] = 'checkbox' === $type ? $num( 'min_choices' ) : '';
				$out['max_choices'] = 'checkbox' === $type ? $num( 'max_choices' ) : '';
				$out['randomize']   = $bool( 'randomize' );
				break;
			case 'name':
				$out['format'] = isset( $f['format'] ) && in_array( $f['format'], array( 'first_last', 'full', 'first_middle_last' ), true ) ? $f['format'] : 'first_last';
				break;
			case 'address':
				$out['format']  = isset( $f['format'] ) && in_array( $f['format'], array( 'full', 'simple' ), true ) ? $f['format'] : 'full';
				$out['country'] = $text( 'country', 60 );
				break;
			case 'date':
				$out['date_min']    = $text( 'date_min', 20 );
				$out['date_max']    = $text( 'date_max', 20 );
				$out['no_weekends'] = $bool( 'no_weekends' );
				break;
			case 'time':
				$out['min']  = $text( 'min', 5 );
				$out['max']  = $text( 'max', 5 );
				$out['step'] = $num( 'step' );
				break;
			case 'file':
				$out['accept']    = implode( ',', array_filter( array_map( 'sanitize_key', explode( ',', str_replace( array( '.', ' ' ), array( '', ',' ), $text( 'accept', 200 ) ) ) ) ) );
				$out['accept']    = '' === $out['accept'] ? 'pdf,jpg,jpeg,png,doc,docx' : $out['accept'];
				$out['max_size']  = max( 1, min( 100, (int) ( $num( 'max_size' ) ? $num( 'max_size' ) : 5 ) ) );
				$out['max_files'] = max( 1, min( 20, (int) ( $num( 'max_files' ) ? $num( 'max_files' ) : 1 ) ) );
				break;
			case 'rating':
				$out['stars'] = max( 3, min( 10, (int) ( $num( 'stars' ) ? $num( 'stars' ) : 5 ) ) );
				break;
			case 'scale':
				$out['low_label']  = $text( 'low_label', 60 );
				$out['high_label'] = $text( 'high_label', 60 );
				break;
			case 'consent':
				$out['text'] = wp_kses( isset( $f['text'] ) && is_scalar( $f['text'] ) ? (string) $f['text'] : '', self::allowed_html() );
				break;
			case 'heading':
				$out['level']   = isset( $f['level'] ) && in_array( $f['level'], array( 'h2', 'h3', 'h4' ), true ) ? $f['level'] : 'h3';
				$out['content'] = $long( 'content', 1000 );
				break;
			case 'html':
				$out['content'] = wp_kses( isset( $f['content'] ) && is_scalar( $f['content'] ) ? (string) $f['content'] : '', self::allowed_html() );
				break;
			case 'page':
				$out['next_label'] = $text( 'next_label', 60 );
				$out['prev_label'] = $text( 'prev_label', 60 );
				break;
		}
		$out['logic'] = Logic::clean( isset( $f['logic'] ) && is_array( $f['logic'] ) ? $f['logic'] : array() );

		/**
		 * Filters a cleaned field definition (add-ons clean their own properties here).
		 *
		 * @param array $out Clean definition.
		 * @param array $f   Raw definition.
		 */
		return (array) apply_filters( 'legba_form_clean_field', $out, $f );
	}

	/**
	 * HTML allowed in "Text / HTML" blocks and consent text.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		return array(
			'a'      => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'br'     => array(),
			'p'      => array(),
			'ul'     => array(),
			'ol'     => array(),
			'li'     => array(),
			'span'   => array( 'class' => true ),
			'img'    => array(
				'src' => true,
				'alt' => true,
			),
		);
	}

	/**
	 * Whether a regular expression (without delimiters) compiles.
	 *
	 * @param string $pattern Pattern.
	 * @return bool
	 */
	public static function valid_regex( $pattern ) {
		if ( '' === $pattern || strlen( $pattern ) > 200 ) {
			return false;
		}
		return false !== @preg_match( '/^(?:' . str_replace( '/', '\/', $pattern ) . ')$/u', '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- testing a user pattern.
	}

	/**
	 * Cleans choices: [{label, value, price}].
	 *
	 * @param mixed $options Raw.
	 * @return array
	 */
	public static function clean_options( $options ) {
		$out = array();
		foreach ( is_array( $options ) ? array_slice( $options, 0, 200 ) : array() as $o ) {
			if ( ! is_array( $o ) ) {
				$o = array( 'label' => (string) $o );
			}
			$label = isset( $o['label'] ) && is_scalar( $o['label'] ) ? mb_substr( sanitize_text_field( (string) $o['label'] ), 0, 200 ) : '';
			if ( '' === $label ) {
				continue;
			}
			$value = isset( $o['value'] ) && is_scalar( $o['value'] ) && '' !== trim( (string) $o['value'] ) ? mb_substr( sanitize_text_field( (string) $o['value'] ), 0, 200 ) : $label;
			$opt   = array(
				'label' => $label,
				'value' => $value,
			);
			if ( isset( $o['price'] ) && is_numeric( $o['price'] ) ) {
				$opt['price'] = round( (float) $o['price'], 2 );
			}
			if ( isset( $o['image'] ) && is_scalar( $o['image'] ) && '' !== $o['image'] ) {
				$opt['image'] = esc_url_raw( (string) $o['image'] );
			}
			if ( ! empty( $o['selected'] ) ) {
				$opt['selected'] = true;
			}
			/**
			 * Filters the extra numeric keys kept on choices (add-ons: limit…).
			 *
			 * @param string[] $keys Keys.
			 */
			foreach ( (array) apply_filters( 'legba_form_option_keys', array() ) as $extra ) {
				if ( isset( $o[ $extra ] ) && is_numeric( $o[ $extra ] ) ) {
					$opt[ $extra ] = 0 + $o[ $extra ];
				}
			}
			$out[] = $opt;
		}
		return $out;
	}

	/**
	 * Values allowed for a choice field (including "Other").
	 *
	 * @param array $f Field.
	 * @return string[]
	 */
	private static function choice_values( array $f ) {
		return wp_list_pluck( isset( $f['options'] ) ? $f['options'] : array(), 'value' );
	}

	/**
	 * Sanitized value of a field from raw request data. Pure apart from WP sanitizers.
	 *
	 * @param array $f   Field.
	 * @param array $raw Raw submitted values keyed by field key (already unslashed).
	 * @return mixed String, array or '' when empty.
	 */
	public static function value( array $f, array $raw ) {
		$k = $f['key'];
		$v = isset( $raw[ $k ] ) ? $raw[ $k ] : '';
		switch ( $f['type'] ) {
			case 'textarea':
				return is_scalar( $v ) ? trim( sanitize_textarea_field( (string) $v ) ) : '';
			case 'email':
				return is_scalar( $v ) ? sanitize_email( (string) $v ) : '';
			case 'url':
				$v = is_scalar( $v ) ? trim( (string) $v ) : '';
				if ( '' !== $v && ! preg_match( '#^https?://#i', $v ) ) {
					$v = 'https://' . $v;
				}
				return '' === $v ? '' : esc_url_raw( $v, array( 'http', 'https' ) );
			case 'number':
			case 'range':
				$v = is_scalar( $v ) ? str_replace( array( ' ', ',' ), array( '', '.' ), (string) $v ) : '';
				return is_numeric( $v ) ? (string) ( 0 + $v ) : '';
			case 'rating':
			case 'scale':
				return is_scalar( $v ) && preg_match( '/^\d{1,2}$/', (string) $v ) ? (string) (int) $v : '';
			case 'checkbox':
				$list = is_array( $v ) ? $v : ( '' === $v ? array() : array( $v ) );
				$list = array_values( array_unique( array_map( 'sanitize_text_field', array_filter( $list, 'is_scalar' ) ) ) );
				$ok   = self::choice_values( $f );
				$out  = array();
				foreach ( $list as $item ) {
					if ( in_array( $item, $ok, true ) ) {
						$out[] = $item;
					}
				}
				if ( ! empty( $f['other'] ) && in_array( '__other', $list, true ) && isset( $raw[ $k . '__other' ] ) && is_scalar( $raw[ $k . '__other' ] ) && '' !== trim( (string) $raw[ $k . '__other' ] ) ) {
					$out[] = mb_substr( sanitize_text_field( (string) $raw[ $k . '__other' ] ), 0, 200 );
				}
				return $out;
			case 'select':
			case 'radio':
				if ( ! empty( $f['multiple'] ) ) {
					$list = is_array( $v ) ? array_map( 'sanitize_text_field', array_filter( $v, 'is_scalar' ) ) : array();
					return array_values( array_intersect( $list, self::choice_values( $f ) ) );
				}
				$v = is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
				if ( '__other' === $v && ! empty( $f['other'] ) ) {
					return isset( $raw[ $k . '__other' ] ) && is_scalar( $raw[ $k . '__other' ] ) ? mb_substr( sanitize_text_field( (string) $raw[ $k . '__other' ] ), 0, 200 ) : '';
				}
				return in_array( $v, self::choice_values( $f ), true ) ? $v : '';
			case 'name':
				$parts = array( 'first', 'middle', 'last', 'full' );
				$out   = array();
				foreach ( $parts as $p ) {
					if ( is_array( $v ) && isset( $v[ $p ] ) && is_scalar( $v[ $p ] ) && '' !== trim( (string) $v[ $p ] ) ) {
						$out[ $p ] = mb_substr( sanitize_text_field( (string) $v[ $p ] ), 0, 100 );
					}
				}
				return $out ? $out : '';
			case 'address':
				$out = array();
				foreach ( array( 'line1', 'line2', 'city', 'state', 'postal', 'country' ) as $p ) {
					if ( is_array( $v ) && isset( $v[ $p ] ) && is_scalar( $v[ $p ] ) && '' !== trim( (string) $v[ $p ] ) ) {
						$out[ $p ] = mb_substr( sanitize_text_field( (string) $v[ $p ] ), 0, 150 );
					}
				}
				return $out ? $out : '';
			case 'date':
				return is_scalar( $v ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $v ) ? (string) $v : '';
			case 'time':
				return is_scalar( $v ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v ) ? (string) $v : '';
			case 'consent':
				return ! empty( $v ) ? '1' : '';
			case 'file':
				return ''; // Files are handled by Uploads.
		}
		/**
		 * Filters the value of an add-on field type.
		 *
		 * @param mixed $value Default sanitizing of a text value.
		 * @param array $f     Field.
		 * @param array $raw   Raw values.
		 */
		return apply_filters( 'legba_form_field_value', is_scalar( $v ) ? mb_substr( sanitize_text_field( (string) $v ), 0, 2000 ) : '', $f, $raw );
	}

	/**
	 * Whether a value is empty.
	 *
	 * @param mixed $v Value.
	 * @return bool
	 */
	public static function is_empty( $v ) {
		return '' === $v || null === $v || array() === $v;
	}

	/**
	 * Validates a value. Returns '' when valid, else an error message. Pure apart from translations.
	 *
	 * @param array  $f     Field.
	 * @param mixed  $v     Value.
	 * @param string $today Y-m-d (tests).
	 * @return string
	 */
	public static function validate( array $f, $v, $today = '' ) {
		if ( self::is_empty( $v ) ) {
			if ( ! empty( $f['required'] ) ) {
				return '' !== $f['error'] ? $f['error'] : __( 'This field is required.', 'legba-form' );
			}
			return '';
		}
		switch ( $f['type'] ) {
			case 'email':
				return is_email( $v ) ? '' : __( 'Enter a valid email address.', 'legba-form' );
			case 'phone':
				$digits = preg_replace( '/\D/', '', (string) $v );
				return strlen( $digits ) >= 7 && strlen( $digits ) <= 15 && preg_match( '/^[0-9 +().\-]+$/', (string) $v ) ? '' : __( 'Enter a valid phone number.', 'legba-form' );
			case 'url':
				return filter_var( $v, FILTER_VALIDATE_URL ) ? '' : __( 'Enter a valid web address.', 'legba-form' );
			case 'number':
			case 'range':
				if ( '' !== $f['min'] && (float) $v < (float) $f['min'] ) {
					/* translators: %s: minimum. */
					return sprintf( __( 'The minimum is %s.', 'legba-form' ), $f['min'] );
				}
				if ( '' !== $f['max'] && (float) $v > (float) $f['max'] ) {
					/* translators: %s: maximum. */
					return sprintf( __( 'The maximum is %s.', 'legba-form' ), $f['max'] );
				}
				return '';
			case 'text':
			case 'textarea':
				$len = mb_strlen( (string) $v );
				if ( '' !== $f['minlength'] && $len < (int) $f['minlength'] ) {
					/* translators: %d: number of characters. */
					return sprintf( _n( 'Enter at least %d character.', 'Enter at least %d characters.', (int) $f['minlength'], 'legba-form' ), (int) $f['minlength'] );
				}
				if ( '' !== $f['maxlength'] && $len > (int) $f['maxlength'] ) {
					/* translators: %d: number of characters. */
					return sprintf( _n( 'Enter at most %d character.', 'Enter at most %d characters.', (int) $f['maxlength'], 'legba-form' ), (int) $f['maxlength'] );
				}
				if ( '' !== $f['pattern'] && ! preg_match( '/^(?:' . str_replace( '/', '\/', $f['pattern'] ) . ')$/u', (string) $v ) ) {
					return '' !== $f['error'] ? $f['error'] : __( 'The format is not valid.', 'legba-form' );
				}
				$masks = array(
					'postal_ca' => '/^[A-Za-z]\d[A-Za-z][ -]?\d[A-Za-z]\d$/',
					'zip_us'    => '/^\d{5}(-\d{4})?$/',
					'nas'       => '/^\d{3}[ -]?\d{3}[ -]?\d{3}$/',
				);
				if ( isset( $masks[ $f['mask'] ] ) && ! preg_match( $masks[ $f['mask'] ], (string) $v ) ) {
					return __( 'The format is not valid.', 'legba-form' );
				}
				return '';
			case 'checkbox':
				$n = count( (array) $v );
				if ( '' !== $f['min_choices'] && $n < (int) $f['min_choices'] ) {
					/* translators: %d: number of choices. */
					return sprintf( _n( 'Choose at least %d option.', 'Choose at least %d options.', (int) $f['min_choices'], 'legba-form' ), (int) $f['min_choices'] );
				}
				if ( '' !== $f['max_choices'] && $n > (int) $f['max_choices'] ) {
					/* translators: %d: number of choices. */
					return sprintf( _n( 'Choose at most %d option.', 'Choose at most %d options.', (int) $f['max_choices'], 'legba-form' ), (int) $f['max_choices'] );
				}
				return '';
			case 'date':
				$today = '' !== $today ? $today : wp_date( 'Y-m-d' );
				$min   = self::relative_date( $f['date_min'], $today );
				$max   = self::relative_date( $f['date_max'], $today );
				if ( '' !== $min && $v < $min ) {
					return __( 'This date is too early.', 'legba-form' );
				}
				if ( '' !== $max && $v > $max ) {
					return __( 'This date is too late.', 'legba-form' );
				}
				if ( ! empty( $f['no_weekends'] ) && (int) gmdate( 'N', strtotime( $v . ' 12:00:00 UTC' ) ) >= 6 ) {
					return __( 'Choose a weekday.', 'legba-form' );
				}
				return '';
			case 'name':
				if ( ! empty( $f['required'] ) && 'first_last' === $f['format'] && ( empty( $v['first'] ) || empty( $v['last'] ) ) ) {
					return __( 'Enter your first and last name.', 'legba-form' );
				}
				return '';
			case 'rating':
				return (int) $v >= 1 && (int) $v <= (int) $f['stars'] ? '' : __( 'Choose a rating.', 'legba-form' );
			case 'scale':
				return (int) $v >= 0 && (int) $v <= 10 ? '' : __( 'Choose a value.', 'legba-form' );
		}
		/**
		 * Filters the validation of an add-on field type ('' = valid).
		 *
		 * @param string $error Error.
		 * @param array  $f     Field.
		 * @param mixed  $v     Value.
		 */
		return (string) apply_filters( 'legba_form_validate_field', '', $f, $v );
	}

	/**
	 * Resolves "today", "+7 days", "2026-12-31". Pure.
	 *
	 * @param string $spec  Spec.
	 * @param string $today Y-m-d.
	 * @return string Y-m-d or ''.
	 */
	public static function relative_date( $spec, $today ) {
		$spec = trim( (string) $spec );
		if ( '' === $spec ) {
			return '';
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $spec ) ) {
			return $spec;
		}
		if ( 'today' === $spec ) {
			return $today;
		}
		if ( preg_match( '/^([+-]\d{1,4})\s*(day|days|week|weeks|month|months|year|years)$/', $spec, $m ) ) {
			$d = new \DateTimeImmutable( $today . ' 12:00:00', new \DateTimeZone( 'UTC' ) );
			return $d->modify( $m[1] . ' ' . $m[2] )->format( 'Y-m-d' );
		}
		return '';
	}

	/**
	 * Human-readable value for emails, the entries screen and exports.
	 *
	 * @param array $f Field.
	 * @param mixed $v Value.
	 * @return string
	 */
	public static function display( array $f, $v ) {
		if ( self::is_empty( $v ) ) {
			return '';
		}
		switch ( $f['type'] ) {
			case 'checkbox':
			case 'select':
			case 'radio':
				$labels = array();
				foreach ( (array) $v as $item ) {
					$label = $item;
					foreach ( $f['options'] as $o ) {
						if ( (string) $o['value'] === (string) $item ) {
							$label = $o['label'];
						}
					}
					$labels[] = $label;
				}
				return implode( ', ', $labels );
			case 'name':
				return trim( implode( ' ', array_filter( array( isset( $v['full'] ) ? $v['full'] : '', isset( $v['first'] ) ? $v['first'] : '', isset( $v['middle'] ) ? $v['middle'] : '', isset( $v['last'] ) ? $v['last'] : '' ) ) ) );
			case 'address':
				$line2 = trim( implode( ' ', array_filter( array( isset( $v['city'] ) ? $v['city'] : '', isset( $v['state'] ) ? $v['state'] : '', isset( $v['postal'] ) ? $v['postal'] : '' ) ) ) );
				return implode( ', ', array_filter( array( isset( $v['line1'] ) ? $v['line1'] : '', isset( $v['line2'] ) ? $v['line2'] : '', $line2, isset( $v['country'] ) ? $v['country'] : '' ) ) );
			case 'consent':
				return __( 'Accepted', 'legba-form' );
			case 'rating':
				return str_repeat( '★', (int) $v ) . str_repeat( '☆', max( 0, (int) $f['stars'] - (int) $v ) ) . ' (' . (int) $v . '/' . (int) $f['stars'] . ')';
			case 'file':
				return implode( ', ', wp_list_pluck( (array) $v, 'name' ) );
			case 'number':
			case 'range':
				return trim( $f['prefix'] . $v . ' ' . $f['suffix'] );
		}
		/**
		 * Filters how an add-on field value is shown.
		 *
		 * @param string $text Text.
		 * @param array  $f    Field.
		 * @param mixed  $v    Value.
		 */
		return (string) apply_filters( 'legba_form_display_value', is_array( $v ) ? implode( ', ', array_filter( $v, 'is_scalar' ) ) : (string) $v, $f, $v );
	}
}
