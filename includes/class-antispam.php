<?php
/**
 * Spam protection: honeypot, minimum fill time, rate limit, blocklist and Akismet.
 * Visitor IPs are only hashed, never stored here.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Antispam.
 */
class Antispam {

	/**
	 * Visitor IP (for hashing and Akismet only).
	 *
	 * @return string
	 */
	public static function ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/**
	 * Rate-limit key (hashed IP).
	 *
	 * @param int $form_id Form.
	 * @return string
	 */
	private static function rate_key( $form_id ) {
		return 'legba_form_rl_' . substr( wp_hash( self::ip() . '|' . (int) $form_id ), 0, 24 );
	}

	/**
	 * Whether the visitor is over the hourly limit.
	 *
	 * @param int $form_id Form.
	 * @return bool
	 */
	public static function over_limit( $form_id ) {
		$max = (int) Settings::get( 'rate_limit' );
		return $max > 0 && (int) get_transient( self::rate_key( $form_id ) ) >= $max;
	}

	/**
	 * Counts a submission for the limit.
	 *
	 * @param int $form_id Form.
	 */
	public static function hit( $form_id ) {
		$key = self::rate_key( $form_id );
		set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );
	}

	/**
	 * Whether a text contains a blocked word or email domain. Pure.
	 *
	 * @param string $text      Text of all answers.
	 * @param string $blocklist One entry per line.
	 * @return bool
	 */
	public static function blocked( $text, $blocklist ) {
		$text = mb_strtolower( (string) $text );
		foreach ( preg_split( '/\R/', mb_strtolower( (string) $blocklist ) ) as $word ) {
			$word = trim( $word );
			if ( '' !== $word && false !== mb_strpos( $text, $word ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Asks Akismet when it is active and configured.
	 *
	 * @param array  $form  Form.
	 * @param array  $data  Answers keyed by field key.
	 * @param string $email Submitter email.
	 * @param string $name  Submitter name.
	 * @return bool True when Akismet says spam.
	 */
	public static function akismet_spam( array $form, array $data, $email, $name ) {
		if ( ! Settings::get( 'akismet' ) || ! class_exists( '\Akismet' ) || ! method_exists( '\Akismet', 'get_api_key' ) || ! \Akismet::get_api_key() ) {
			return false;
		}
		$text = array();
		foreach ( $data as $v ) {
			$text[] = is_array( $v ) ? implode( ' ', array_filter( $v, 'is_scalar' ) ) : (string) $v;
		}
		$query = array(
			'blog'                 => home_url(),
			'user_ip'              => self::ip(),
			'user_agent'           => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			'referrer'             => wp_get_referer() ? wp_get_referer() : '',
			'comment_type'         => 'contact-form',
			'comment_author'       => $name,
			'comment_author_email' => $email,
			'comment_content'      => implode( "\n", $text ),
			'blog_lang'            => get_locale(),
		);
		$res   = \Akismet::http_post( http_build_query( $query ), 'comment-check' );
		return isset( $res[1] ) && 'true' === trim( (string) $res[1] );
	}
}
