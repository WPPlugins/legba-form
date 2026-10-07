<?php
/**
 * Privacy: WordPress personal data export/erase tools, automatic deletion of old entries
 * and a suggested privacy policy text.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Privacy.
 */
class Privacy {

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
		add_action( 'legba_form_daily', array( __CLASS__, 'retention' ) );
	}

	/**
	 * Registers the exporter.
	 *
	 * @param array $items Exporters.
	 * @return array
	 */
	public static function exporters( $items ) {
		$items['legba-form'] = array(
			'exporter_friendly_name' => __( 'Legba Form entries', 'legba-form' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $items;
	}

	/**
	 * Registers the eraser.
	 *
	 * @param array $items Erasers.
	 * @return array
	 */
	public static function erasers( $items ) {
		$items['legba-form'] = array(
			'eraser_friendly_name' => __( 'Legba Form entries', 'legba-form' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $items;
	}

	/**
	 * Exports the entries of an email address.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function export( $email ) {
		$items = array();
		foreach ( Entries::for_email( $email ) as $e ) {
			$form = Forms::get( (int) $e->form_id );
			$data = array(
				array(
					'name'  => __( 'Form', 'legba-form' ),
					'value' => $form ? $form['title'] : '#' . (int) $e->form_id,
				),
				array(
					'name'  => __( 'Date', 'legba-form' ),
					'value' => get_date_from_gmt( $e->created_at ),
				),
			);
			if ( $form ) {
				foreach ( Forms::input_fields( $form ) as $f ) {
					if ( isset( $e->data[ $f['key'] ] ) ) {
						$data[] = array(
							'name'  => $f['label'],
							'value' => Fields::display( $f, $e->data[ $f['key'] ] ),
						);
					}
				}
			}
			$items[] = array(
				'group_id'    => 'legba-form',
				'group_label' => __( 'Form entries', 'legba-form' ),
				'item_id'     => 'lgf-entry-' . (int) $e->id,
				'data'        => $data,
			);
		}
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Erases the entries of an email address.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase( $email ) {
		$ids = wp_list_pluck( Entries::for_email( $email ), 'id' );
		$n   = Entries::delete( $ids );
		return array(
			'items_removed'  => $n > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Suggested text for the privacy policy page.
	 */
	public static function policy_text() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				'Legba Form',
				'<p>' . esc_html__( 'When you fill a form on this site, we keep your answers so that we can reply and follow up on your request. Files you send are stored privately and only our team can open them. We do not keep your IP address unless stated otherwise. We also note how you reached the form (the campaign in the page address, such as utm_source, and the site you came from), without any cookie. You can ask us for a copy of your answers or for their deletion.', 'legba-form' ) . '</p>'
			);
		}
	}

	/**
	 * Deletes entries older than the retention delay (global or per form).
	 *
	 * @return int Deleted.
	 */
	public static function retention() {
		$global = (int) Settings::get( 'retention_days' );
		$n      = 0;
		foreach ( Forms::all() as $post ) {
			$form = Forms::get( $post->ID );
			$days = $form && $form['settings']['retention_days'] > 0 ? (int) $form['settings']['retention_days'] : $global;
			if ( $days <= 0 ) {
				continue;
			}
			$n += Entries::delete( Entries::older_than( $post->ID, gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
		}
		return $n;
	}
}
