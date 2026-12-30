<?php
/**
 * Plugin Name:       Legba Form
 * Description:       Modern drag-and-drop form builder: 23 field types, conditional logic, multi-step forms, file uploads, entries dashboard, email notifications, spam protection and statistics.
 * Version:           1.0.3
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Legba Father
 * Author URI:        https://getlegba.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       legba-form
 * Domain Path:       /languages
 *
 * @package LegbaForm
 */

defined( 'ABSPATH' ) || exit;

// Another copy (free or Pro) is already loaded: stop here instead of declaring everything twice.
if ( defined( 'LEGBA_FORM_VERSION' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html__( 'Legba Form is installed twice (free and Pro). Deactivate one of the two copies.', 'legba-form' ) . '</p></div>';
			}
		}
	);
	return;
}

define( 'LEGBA_FORM_VERSION', '1.0.3' );
define( 'LEGBA_FORM_FILE', __FILE__ );
define( 'LEGBA_FORM_DIR', plugin_dir_path( __FILE__ ) );
define( 'LEGBA_FORM_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'settings', 'fields', 'logic', 'forms', 'templates', 'installer', 'entries', 'renderer', 'merge-tags', 'mailer', 'antispam', 'uploads', 'submit', 'stats', 'privacy', 'tracking', 'excel', 'assets', 'builder', 'admin', 'entries-admin', 'block', 'plugin' ) as $legba_form_class ) {
	require_once LEGBA_FORM_DIR . 'includes/class-' . $legba_form_class . '.php';
}

// Pro features ship only in the Pro package (the free build excludes the pro/ folder).
if ( file_exists( LEGBA_FORM_DIR . 'pro/pro.php' ) ) {
	require_once LEGBA_FORM_DIR . 'pro/pro.php';
}

register_activation_hook( __FILE__, array( 'LegbaForm\Installer', 'activate' ) );
register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'legba_form_daily' );
	}
);

add_action( 'plugins_loaded', array( 'LegbaForm\Plugin', 'init' ) );
