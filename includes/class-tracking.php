<?php
/**
 * Campaign tracking: where each person came from (utm_* parameters of the first page of the
 * visit and the referring site), stored with the entry, shown on the entry page and
 * available as {utm:source}, {utm:campaign}… merge tags.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Tracking.
 */
class Tracking {

	const UTM = array( 'source', 'medium', 'campaign', 'term', 'content', 'referrer_host' );

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_filter( 'legba_form_prepare_entry', array( __CLASS__, 'utm' ), 50, 3 );
		add_filter( 'legba_form_merge_tag', array( __CLASS__, 'merge_tag' ), 10, 6 );
		add_action( 'legba_form_entry_detail', array( __CLASS__, 'source_box' ), 30, 2 );
	}

	/**
	 * Stores the campaign of the visit (sent by front.js).
	 *
	 * @param array $entry Entry.
	 * @param array $form  Form.
	 * @param array $raw   Raw.
	 * @return array
	 */
	public static function utm( $entry, $form, $raw ) {
		unset( $form );
		if ( empty( $raw['_utm'] ) || ! is_array( $raw['_utm'] ) ) {
			return $entry;
		}
		$utm = array();
		foreach ( self::UTM as $k ) {
			if ( isset( $raw['_utm'][ $k ] ) && is_scalar( $raw['_utm'][ $k ] ) && '' !== trim( (string) $raw['_utm'][ $k ] ) ) {
				$utm[ $k ] = mb_substr( sanitize_text_field( (string) $raw['_utm'][ $k ] ), 0, 120 );
			}
		}
		if ( $utm ) {
			$entry['meta']['utm'] = $utm;
		}
		return $entry;
	}

	/**
	 * {utm:source} and others.
	 *
	 * @param string      $value Default.
	 * @param string      $tag   Tag.
	 * @param string      $arg   Arg.
	 * @param array       $form  Form.
	 * @param object|null $entry Entry.
	 * @param bool        $html  HTML.
	 * @return string
	 */
	public static function merge_tag( $value, $tag, $arg, $form, $entry, $html ) {
		unset( $form );
		if ( 'utm' !== $tag ) {
			return $value;
		}
		$v = $entry && isset( $entry->meta['utm'][ $arg ] ) ? (string) $entry->meta['utm'][ $arg ] : '';
		return $html ? esc_html( $v ) : $v;
	}

	/**
	 * Source on the entry page.
	 *
	 * @param object     $e    Entry.
	 * @param array|null $form Form.
	 */
	public static function source_box( $e, $form ) {
		unset( $form );
		if ( empty( $e->meta['utm'] ) ) {
			return;
		}
		$labels = array(
			'source'        => __( 'Source', 'legba-form' ),
			'medium'        => __( 'Medium', 'legba-form' ),
			'campaign'      => __( 'Campaign', 'legba-form' ),
			'term'          => __( 'Keyword', 'legba-form' ),
			'content'       => __( 'Content', 'legba-form' ),
			'referrer_host' => __( 'Coming from', 'legba-form' ),
		);
		echo '<section class="lgf-box"><h2 class="lgf-box__title">' . esc_html__( 'Where the person came from', 'legba-form' ) . '</h2><dl class="lgf-answers">';
		foreach ( $e->meta['utm'] as $k => $v ) {
			if ( isset( $labels[ $k ] ) ) {
				echo '<div class="lgf-answers__row"><dt>' . esc_html( $labels[ $k ] ) . '</dt><dd>' . esc_html( $v ) . '</dd></div>';
			}
		}
		echo '</dl></section>';
	}
}
