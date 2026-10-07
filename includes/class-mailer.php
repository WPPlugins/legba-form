<?php
/**
 * Email notifications: several per form, each with its own recipients, subject, message,
 * reply-to, attachments and conditions, in a clean HTML layout (or plain text).
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Mailer.
 */
class Mailer {

	/**
	 * Answers keyed by field id (for conditions).
	 *
	 * @param array  $form  Form.
	 * @param object $entry Entry.
	 * @return array
	 */
	public static function values_by_id( array $form, $entry ) {
		$out = array();
		foreach ( $form['fields'] as $f ) {
			$out[ $f['id'] ] = isset( $entry->data[ $f['key'] ] ) ? $entry->data[ $f['key'] ] : '';
		}
		return $out;
	}

	/**
	 * Valid addresses from a recipient list with merge tags.
	 *
	 * @param string $items Comma separated list.
	 * @param array  $form  Form.
	 * @param object $entry Entry.
	 * @return string[]
	 */
	public static function recipients( $items, array $form, $entry ) {
		$out = array();
		foreach ( preg_split( '/[,;\s]+/', Merge_Tags::replace( (string) $items, $form, $entry ) ) as $email ) {
			$email = sanitize_email( $email );
			if ( is_email( $email ) && ! in_array( $email, $out, true ) ) {
				$out[] = $email;
			}
		}
		return array_slice( $out, 0, 20 );
	}

	/**
	 * Sends every notification of a form for an entry.
	 *
	 * @param array  $form  Form.
	 * @param object $entry Entry.
	 * @return int Emails sent.
	 */
	public static function notify( array $form, $entry ) {
		$sent   = 0;
		$values = self::values_by_id( $form, $entry );
		foreach ( $form['settings']['notifications'] as $n ) {
			if ( empty( $n['enabled'] ) || ! Logic::conditions_met( $n['logic'], $values ) ) {
				continue;
			}
			if ( self::send_one( $n, $form, $entry ) ) {
				++$sent;
			}
		}
		return $sent;
	}

	/**
	 * Sends one notification.
	 *
	 * @param array  $n     Notification.
	 * @param array  $form  Form.
	 * @param object $entry Entry.
	 * @return bool
	 */
	public static function send_one( array $n, array $form, $entry ) {
		$to = self::recipients( $n['to'], $form, $entry );
		if ( ! $to ) {
			return false;
		}
		$html    = (bool) Settings::get( 'email_html' );
		$subject = wp_strip_all_tags( Merge_Tags::replace( '' !== $n['subject'] ? $n['subject'] : $form['title'], $form, $entry ) );
		$body    = Merge_Tags::replace( '' !== trim( $n['message'] ) ? $n['message'] : '{all_fields}', $form, $entry, $html );
		$headers = array();
		$reply   = self::recipients( $n['reply_to'], $form, $entry );
		if ( $reply ) {
			$headers[] = 'Reply-To: ' . $reply[0];
		}
		if ( $html ) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
			$body      = self::layout( $subject, wpautop( $body, false ) );
		} else {
			$body = wp_strip_all_tags( $body );
		}
		$files = ! empty( $n['files'] ) ? Uploads::paths( $entry ) : array();
		/**
		 * Filters the attachments of a notification.
		 *
		 * @param string[] $files Absolute paths.
		 * @param array    $n     Notification.
		 * @param array    $form  Form.
		 * @param object   $entry Entry.
		 */
		$files = (array) apply_filters( 'legba_form_notification_attachments', $files, $n, $form, $entry );

		$from_name  = '' !== $n['from_name'] ? Merge_Tags::replace( $n['from_name'], $form, $entry ) : (string) Settings::get( 'from_name' );
		$from_email = (string) Settings::get( 'from_email' );
		$name_cb    = static function ( $name ) use ( $from_name ) {
			return '' !== $from_name ? $from_name : $name;
		};
		$email_cb   = static function ( $email ) use ( $from_email ) {
			return is_email( $from_email ) ? $from_email : $email;
		};
		add_filter( 'wp_mail_from_name', $name_cb, 99 );
		add_filter( 'wp_mail_from', $email_cb, 99 );
		$ok = wp_mail( $to, $subject, $body, $headers, $files );
		remove_filter( 'wp_mail_from_name', $name_cb, 99 );
		remove_filter( 'wp_mail_from', $email_cb, 99 );
		return (bool) $ok;
	}

	/**
	 * Clean HTML email layout.
	 *
	 * @param string $title Title.
	 * @param string $body  Body HTML.
	 * @return string
	 */
	public static function layout( $title, $body ) {
		$primary = esc_attr( (string) Settings::get( 'primary_color' ) );
		$logo    = (string) Settings::get( 'email_logo' );
		$footer  = '' !== (string) Settings::get( 'email_footer' ) ? (string) Settings::get( 'email_footer' ) : get_bloginfo( 'name' );
		$head    = '' !== $logo ? '<img src="' . esc_url( $logo ) . '" alt="' . esc_attr( get_bloginfo( 'name' ) ) . '" style="max-height:48px;max-width:220px">' : '<strong style="font-size:18px;color:#fff">' . esc_html( get_bloginfo( 'name' ) ) . '</strong>';
		return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . esc_html( $title ) . '</title></head>'
			. '<body style="margin:0;padding:0;background:#f1f5f9;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#0f172a">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:28px 12px"><tr><td align="center">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#fff;border-radius:14px;overflow:hidden;box-shadow:0 8px 24px rgba(15,23,42,.08)">'
			. '<tr><td style="background:' . $primary . ';padding:20px 28px">' . $head . '</td></tr>'
			. '<tr><td style="padding:28px;font-size:15px;line-height:1.6">' . $body . '</td></tr>'
			. '<tr><td style="padding:16px 28px;background:#f8fafc;color:#64748b;font-size:12px;text-align:center">' . esc_html( $footer ) . '</td></tr>'
			. '</table></td></tr></table></body></html>';
	}
}
