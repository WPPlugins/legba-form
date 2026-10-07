<?php
/**
 * Removes Legba Form data when the plugin is deleted, only if the site asked for it
 * (Settings → Privacy → "Delete forms and entries when the plugin is deleted").
 * Called by uninstall.php (free version) and by Freemius' after_uninstall hook (Pro version).
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Uninstaller.
 */
class Uninstaller {

	/**
	 * Clean-up.
	 */
	public static function run() {
		$legba_form_settings = get_option( 'legba_form_settings', array() );
		wp_clear_scheduled_hook( 'legba_form_daily' );
		wp_unschedule_hook( 'legba_form_followup' );
		if ( empty( $legba_form_settings['uninstall_data'] ) ) {
			return;
		}

		global $wpdb;
		$legba_form_forms = get_posts(
			array(
				'post_type'      => 'legba_form_form',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		foreach ( $legba_form_forms as $legba_form_id ) {
			wp_delete_post( $legba_form_id, true );
		}
		foreach ( array( 'legba_form_entries', 'legba_form_stats' ) as $legba_form_table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $legba_form_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- removing the plugin tables.
		}
		delete_option( 'legba_form_settings' );
		delete_option( 'legba_form_db_version' );
		foreach ( array( 'legba_form_custom_templates', 'legba_form_coupon_uses', 'legba_form_digest_since' ) as $legba_form_option ) {
			delete_option( $legba_form_option );
		}

		// Private uploads folder.
		$legba_form_uploads = wp_upload_dir( null, false );
		$legba_form_dir     = trailingslashit( $legba_form_uploads['basedir'] ) . 'legba-form';
		if ( is_dir( $legba_form_dir ) ) {
			$legba_form_items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $legba_form_dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
			foreach ( $legba_form_items as $legba_form_item ) {
				if ( $legba_form_item->isDir() ) {
					rmdir( $legba_form_item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- uninstall cleanup.
				} else {
					wp_delete_file( $legba_form_item->getPathname() );
				}
			}
			rmdir( $legba_form_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- uninstall cleanup.
		}
	}
}
