<?php
/**
 * Daily statistics per form: views, starts (first interaction) and submissions.
 * No personal data and no cookies: only counters.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Stats.
 */
class Stats {

	/**
	 * Adds one to a counter of today.
	 *
	 * @param int    $form_id Form.
	 * @param string $col     views|starts|submits.
	 */
	public static function hit( $form_id, $col ) {
		global $wpdb;
		if ( ! in_array( $col, array( 'views', 'starts', 'submits' ), true ) ) {
			return;
		}
		$table = Installer::stats_table();
		$day   = wp_date( 'Y-m-d' );
		$done  = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i = %i + 1 WHERE form_id = %d AND day = %s', $table, $col, $col, (int) $form_id, $day ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, whitelisted column.
		if ( ! $done ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
				$table,
				array(
					'form_id' => (int) $form_id,
					'day'     => $day,
					'views'   => 'views' === $col ? 1 : 0,
					'starts'  => 'starts' === $col ? 1 : 0,
					'submits' => 'submits' === $col ? 1 : 0,
				)
			);
		}
	}

	/**
	 * Totals and daily series for the last N days.
	 *
	 * @param int $form_id Form (0 = all forms).
	 * @param int $days    Days.
	 * @return array{views: int, starts: int, submits: int, rate: float, series: array}
	 */
	public static function summary( $form_id, $days = 30 ) {
		global $wpdb;
		$table = Installer::stats_table();
		$from  = wp_date( 'Y-m-d', time() - ( (int) $days - 1 ) * DAY_IN_SECONDS );
		$rows  = $form_id
			? $wpdb->get_results( $wpdb->prepare( 'SELECT day, SUM(views) v, SUM(starts) s, SUM(submits) n FROM %i WHERE form_id = %d AND day >= %s GROUP BY day ORDER BY day', $table, (int) $form_id, $from ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
			: $wpdb->get_results( $wpdb->prepare( 'SELECT day, SUM(views) v, SUM(starts) s, SUM(submits) n FROM %i WHERE day >= %s GROUP BY day ORDER BY day', $table, $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
		$by    = array();
		foreach ( (array) $rows as $r ) {
			$by[ $r->day ] = array( (int) $r->v, (int) $r->s, (int) $r->n );
		}
		$series = array();
		$tot    = array( 0, 0, 0 );
		for ( $i = (int) $days - 1; $i >= 0; $i-- ) {
			$d        = wp_date( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
			$v        = isset( $by[ $d ] ) ? $by[ $d ] : array( 0, 0, 0 );
			$series[] = array( $d, $v[0], $v[1], $v[2] );
			$tot[0]  += $v[0];
			$tot[1]  += $v[1];
			$tot[2]  += $v[2];
		}
		return array(
			'views'   => $tot[0],
			'starts'  => $tot[1],
			'submits' => $tot[2],
			'rate'    => self::rate( $tot[2], $tot[0] ),
			'series'  => $series,
		);
	}

	/**
	 * Conversion rate in percent. Pure.
	 *
	 * @param int $submits Submissions.
	 * @param int $views   Views.
	 * @return float
	 */
	public static function rate( $submits, $views ) {
		return $views > 0 ? round( min( 100, 100 * $submits / $views ), 1 ) : 0.0;
	}

	/**
	 * Deletes the statistics of a form.
	 *
	 * @param int $form_id Form.
	 */
	public static function forget( $form_id ) {
		global $wpdb;
		$wpdb->delete( Installer::stats_table(), array( 'form_id' => (int) $form_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
	}
}
