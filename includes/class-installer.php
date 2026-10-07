<?php
/**
 * Database tables (entries and daily statistics) and upgrades.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Installer.
 */
class Installer {

	const DB_VERSION = '1';
	const OPTION     = 'legba_form_db_version';

	/**
	 * Activation.
	 */
	public static function activate() {
		self::install();
		Forms::register();
		if ( ! wp_next_scheduled( 'legba_form_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'legba_form_daily' );
		}
	}

	/**
	 * Upgrades when needed.
	 */
	public static function maybe_upgrade() {
		if ( self::DB_VERSION !== (string) get_option( self::OPTION ) ) {
			self::install();
		}
		if ( ! wp_next_scheduled( 'legba_form_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'legba_form_daily' );
		}
	}

	/**
	 * Entries table name.
	 *
	 * @return string
	 */
	public static function entries_table() {
		global $wpdb;
		return $wpdb->prefix . 'legba_form_entries';
	}

	/**
	 * Statistics table name.
	 *
	 * @return string
	 */
	public static function stats_table() {
		global $wpdb;
		return $wpdb->prefix . 'legba_form_stats';
	}

	/**
	 * Creates or updates the tables.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$entries = self::entries_table();
		$stats   = self::stats_table();
		dbDelta(
			"CREATE TABLE {$entries} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'unread',
  starred tinyint(1) NOT NULL DEFAULT 0,
  data longtext NOT NULL,
  meta longtext NOT NULL,
  email varchar(190) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  amount decimal(10,2) NOT NULL DEFAULT 0,
  currency varchar(3) NOT NULL DEFAULT '',
  pay_method varchar(20) NOT NULL DEFAULT '',
  pay_status varchar(20) NOT NULL DEFAULT '',
  pay_ref varchar(100) NOT NULL DEFAULT '',
  token varchar(40) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY form_status (form_id,status),
  KEY email (email),
  KEY token (token)
) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$stats} (
  form_id bigint(20) unsigned NOT NULL,
  day date NOT NULL,
  views int(10) unsigned NOT NULL DEFAULT 0,
  starts int(10) unsigned NOT NULL DEFAULT 0,
  submits int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (form_id,day)
) {$charset};"
		);
		update_option( self::OPTION, self::DB_VERSION, false );
	}
}
