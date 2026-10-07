<?php
/**
 * Deletion of the plugin (free version). The Pro version runs the same clean-up through Freemius.
 *
 * @package LegbaForm
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-uninstaller.php';
LegbaForm\Uninstaller::run();
