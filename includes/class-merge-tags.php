<?php
/**
 * Merge tags: {field:key}, {all_fields}, {form_title}, {entry_id}, {date}, {site_name},
 * {admin_email}, {page_url}, {user:email}… in emails and confirmations, and dynamic
 * default values ({get:param}, {user:first_name}, {date}) in fields.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Merge tags.
 */
class Merge_Tags {

	/**
	 * Tags offered in the builder (tag => label).
	 *
	 * @return array
	 */
	public static function catalog() {
		return array(
			'{all_fields}'  => __( 'All answers', 'legba-form' ),
			'{form_title}'  => __( 'Form title', 'legba-form' ),
			'{entry_id}'    => __( 'Entry number', 'legba-form' ),
			'{date}'        => __( 'Date', 'legba-form' ),
			'{site_name}'   => __( 'Site name', 'legba-form' ),
			'{admin_email}' => __( 'Site admin email', 'legba-form' ),
			'{page_url}'    => __( 'Page of the form', 'legba-form' ),
			'{entry_url}'   => __( 'Link to the entry (admin)', 'legba-form' ),
			'{user:email}'  => __( 'Logged-in user email', 'legba-form' ),
			'{user:name}'   => __( 'Logged-in user name', 'legba-form' ),
		);
	}

	/**
	 * Resolves a dynamic default value.
	 *
	 * @param string $value Default.
	 * @return string
	 */
	public static function dynamic_default( $value ) {
		if ( false === strpos( (string) $value, '{' ) ) {
			return (string) $value;
		}
		$user = wp_get_current_user();
		return (string) preg_replace_callback(
			'/\{(get|user|date|page_title)(?::([a-z0-9_\-]+))?\}/i',
			static function ( $m ) use ( $user ) {
				switch ( strtolower( $m[1] ) ) {
					case 'get':
						// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- prefill from the address.
						return isset( $m[2], $_GET[ $m[2] ] ) && is_scalar( $_GET[ $m[2] ] ) ? mb_substr( sanitize_text_field( wp_unslash( $_GET[ $m[2] ] ) ), 0, 200 ) : '';
					case 'user':
						if ( ! $user || ! $user->exists() || empty( $m[2] ) ) {
							return '';
						}
						$map = array(
							'email'        => $user->user_email,
							'name'         => $user->display_name,
							'display_name' => $user->display_name,
							'first_name'   => $user->first_name,
							'last_name'    => $user->last_name,
							'login'        => $user->user_login,
							'id'           => (string) $user->ID,
						);
						return isset( $map[ $m[2] ] ) ? (string) $map[ $m[2] ] : '';
					case 'date':
						return wp_date( 'Y-m-d' );
					case 'page_title':
						return (string) get_the_title();
				}
				return '';
			},
			(string) $value
		);
	}

	/**
	 * Replaces merge tags in a text.
	 *
	 * @param string      $text  Text.
	 * @param array       $form  Form.
	 * @param object|null $entry Entry.
	 * @param bool        $html  HTML context (values escaped, {all_fields} as a table).
	 * @return string
	 */
	public static function replace( $text, array $form, $entry, $html = false ) {
		/**
		 * Filters a text before its merge tags are replaced (conditional blocks…).
		 *
		 * @param string      $text  Text.
		 * @param array       $form  Form.
		 * @param object|null $entry Entry.
		 * @param bool        $html  HTML context.
		 */
		$text = (string) apply_filters( 'legba_form_merge_text', (string) $text, $form, $entry, $html );
		if ( false === strpos( $text, '{' ) ) {
			return $text;
		}
		$by_key = array();
		foreach ( $form['fields'] as $f ) {
			$by_key[ $f['key'] ] = $f;
		}
		$data = $entry ? $entry->data : array();
		$esc  = static function ( $s ) use ( $html ) {
			return $html ? esc_html( $s ) : $s;
		};
		$user = $entry && ! empty( $entry->user_id ) ? get_userdata( (int) $entry->user_id ) : null;
		return (string) preg_replace_callback(
			'/\{([a-z_]+)(?::([a-z0-9_\-]+))?\}/',
			static function ( $m ) use ( $form, $entry, $by_key, $data, $esc, $html, $user ) {
				$tag = $m[1];
				$arg = isset( $m[2] ) ? $m[2] : '';
				switch ( $tag ) {
					case 'field':
						if ( isset( $by_key[ $arg ] ) ) {
							return $esc( Fields::display( $by_key[ $arg ], isset( $data[ $arg ] ) ? $data[ $arg ] : '' ) );
						}
						return '';
					case 'all_fields':
						return self::all_fields( $form, $entry, $html );
					case 'form_title':
						return $esc( $form['title'] );
					case 'entry_id':
						return $entry ? (string) (int) $entry->id : '';
					case 'date':
						return $esc( $entry ? get_date_from_gmt( $entry->created_at, get_option( 'date_format' ) . ' H:i' ) : wp_date( get_option( 'date_format' ) . ' H:i' ) );
					case 'site_name':
						return $esc( get_bloginfo( 'name' ) );
					case 'admin_email':
						return $esc( (string) get_option( 'admin_email' ) );
					case 'page_url':
						return $esc( $entry && ! empty( $entry->meta['page'] ) ? $entry->meta['page'] : '' );
					case 'entry_url':
						return $entry ? $esc( admin_url( 'admin.php?page=lgf-entries&form=' . (int) $entry->form_id . '&entry=' . (int) $entry->id ) ) : '';
					case 'user':
						if ( ! $user ) {
							return '';
						}
						return $esc( 'email' === $arg ? $user->user_email : ( 'name' === $arg ? $user->display_name : '' ) );
				}
				/**
				 * Filters an unknown merge tag (add-ons: {payment_total}, {resume_link}…).
				 *
				 * @param string      $value Replacement (default: the tag itself).
				 * @param string      $tag   Tag name.
				 * @param string      $arg   Argument.
				 * @param array       $form  Form.
				 * @param object|null $entry Entry.
				 * @param bool        $html  HTML context.
				 */
				return (string) apply_filters( 'legba_form_merge_tag', $m[0], $tag, $arg, $form, $entry, $html );
			},
			$text
		);
	}

	/**
	 * Every answer, as an HTML table or plain text lines.
	 *
	 * @param array       $form  Form.
	 * @param object|null $entry Entry.
	 * @param bool        $html  HTML.
	 * @return string
	 */
	public static function all_fields( array $form, $entry, $html ) {
		if ( ! $entry ) {
			return '';
		}
		$rows = array();
		foreach ( Forms::input_fields( $form ) as $f ) {
			if ( 'hidden' === $f['type'] || ! array_key_exists( $f['key'], $entry->data ) ) {
				continue;
			}
			$value = Fields::display( $f, $entry->data[ $f['key'] ] );
			if ( '' === $value ) {
				continue;
			}
			$rows[] = array( '' !== $f['admin_label'] ? $f['admin_label'] : $f['label'], $value );
		}
		/**
		 * Filters the rows of {all_fields} (add-ons append the payment total…).
		 *
		 * @param array  $rows  [label, value] pairs.
		 * @param array  $form  Form.
		 * @param object $entry Entry.
		 */
		$rows = (array) apply_filters( 'legba_form_all_fields_rows', $rows, $form, $entry );
		if ( ! $html ) {
			$out = '';
			foreach ( $rows as $r ) {
				$out .= $r[0] . ":\n" . $r[1] . "\n\n";
			}
			return trim( $out );
		}
		$out = '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse">';
		foreach ( $rows as $r ) {
			$out .= '<tr><td style="padding:12px 0 2px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#64748b">' . esc_html( $r[0] ) . '</td></tr><tr><td style="padding:0 0 12px;border-bottom:1px solid #e2e8f0;font-size:15px;color:#0f172a">' . nl2br( esc_html( $r[1] ) ) . '</td></tr>';
		}
		return $out . '</table>';
	}
}
