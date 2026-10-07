<?php
/**
 * Entries repository: insert, read, search, status changes, notes, deletion.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Entries.
 */
class Entries {

	const STATUSES = array( 'unread', 'read', 'spam', 'trash', 'partial', 'pending' );

	/**
	 * Decodes a row.
	 *
	 * @param object|null $row Row.
	 * @return object|null
	 */
	private static function hydrate( $row ) {
		if ( ! $row ) {
			return null;
		}
		$row->data = json_decode( (string) $row->data, true );
		$row->data = is_array( $row->data ) ? $row->data : array();
		$row->meta = json_decode( (string) $row->meta, true );
		$row->meta = is_array( $row->meta ) ? $row->meta : array();
		return $row;
	}

	/**
	 * Stores an entry.
	 *
	 * @param int    $form_id Form.
	 * @param array  $data    Values keyed by field key.
	 * @param array  $meta    Meta (page, referer, user agent…).
	 * @param string $status  Status.
	 * @param array  $extra   email, user_id, amount, currency, pay_method, pay_status, token.
	 * @return int Entry ID.
	 */
	public static function insert( $form_id, array $data, array $meta, $status = 'unread', array $extra = array() ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$row = array(
			'form_id'    => (int) $form_id,
			'status'     => in_array( $status, self::STATUSES, true ) ? $status : 'unread',
			'data'       => (string) wp_json_encode( $data, JSON_UNESCAPED_UNICODE ),
			'meta'       => (string) wp_json_encode( $meta, JSON_UNESCAPED_UNICODE ),
			'email'      => isset( $extra['email'] ) ? (string) $extra['email'] : '',
			'user_id'    => isset( $extra['user_id'] ) ? (int) $extra['user_id'] : 0,
			'amount'     => isset( $extra['amount'] ) ? (string) $extra['amount'] : '0.00',
			'currency'   => isset( $extra['currency'] ) ? (string) $extra['currency'] : '',
			'pay_method' => isset( $extra['pay_method'] ) ? (string) $extra['pay_method'] : '',
			'pay_status' => isset( $extra['pay_status'] ) ? (string) $extra['pay_status'] : '',
			'token'      => isset( $extra['token'] ) ? (string) $extra['token'] : '',
			'created_at' => $now,
			'updated_at' => $now,
		);
		$ok  = $wpdb->insert( Installer::entries_table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * One entry.
	 *
	 * @param int $id Entry ID.
	 * @return object|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$table = Installer::entries_table();
		return self::hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, (int) $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
	}

	/**
	 * Entry by its resume/payment token.
	 *
	 * @param string $token Token.
	 * @return object|null
	 */
	public static function by_token( $token ) {
		global $wpdb;
		if ( '' === (string) $token ) {
			return null;
		}
		$table = Installer::entries_table();
		return self::hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token = %s', $table, (string) $token ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
	}

	/**
	 * Updates columns of an entry (data/meta arrays are encoded).
	 *
	 * @param int   $id     Entry ID.
	 * @param array $fields Columns.
	 * @return bool
	 */
	public static function update( $id, array $fields ) {
		global $wpdb;
		$allowed = array( 'status', 'starred', 'data', 'meta', 'email', 'amount', 'currency', 'pay_method', 'pay_status', 'pay_ref', 'token' );
		$row     = array();
		foreach ( $fields as $k => $v ) {
			if ( in_array( $k, $allowed, true ) ) {
				$row[ $k ] = is_array( $v ) ? (string) wp_json_encode( $v, JSON_UNESCAPED_UNICODE ) : $v;
			}
		}
		if ( isset( $row['status'] ) && ! in_array( $row['status'], self::STATUSES, true ) ) {
			unset( $row['status'] );
		}
		if ( ! $row ) {
			return false;
		}
		$row['updated_at'] = current_time( 'mysql', true );
		return false !== $wpdb->update( Installer::entries_table(), $row, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
	}

	/**
	 * Builds the WHERE clause of a listing.
	 *
	 * @param int   $form_id Form (0 = all).
	 * @param array $args    status (string|'all'), starred (bool), search, from (Y-m-d), to (Y-m-d).
	 * @return array{0: string, 1: array}
	 */
	private static function where( $form_id, array $args ) {
		global $wpdb;
		$sql    = array( '1=1' );
		$params = array();
		if ( $form_id ) {
			$sql[]    = 'form_id = %d';
			$params[] = (int) $form_id;
		}
		$status = isset( $args['status'] ) ? $args['status'] : 'all';
		if ( 'all' === $status ) {
			$sql[] = "status IN ('unread','read')";
		} elseif ( 'starred' === $status ) {
			$sql[] = "starred = 1 AND status IN ('unread','read')";
		} elseif ( is_array( $status ) ) {
			$status = array_values( array_intersect( $status, self::STATUSES ) );
			$sql[]  = $status ? 'status IN (' . implode( ',', array_fill( 0, count( $status ), '%s' ) ) . ')' : '1=0';
			$params = array_merge( $params, $status );
		} elseif ( in_array( $status, self::STATUSES, true ) ) {
			$sql[]    = 'status = %s';
			$params[] = $status;
		}
		if ( ! empty( $args['search'] ) ) {
			$sql[]    = '(data LIKE %s OR email LIKE %s)';
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$params[] = $like;
			$params[] = $like;
		}
		if ( ! empty( $args['from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $args['from'] ) ) {
			$sql[]    = 'created_at >= %s';
			$params[] = get_gmt_from_date( $args['from'] . ' 00:00:00' );
		}
		if ( ! empty( $args['to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $args['to'] ) ) {
			$sql[]    = 'created_at <= %s';
			$params[] = get_gmt_from_date( $args['to'] . ' 23:59:59' );
		}
		return array( implode( ' AND ', $sql ), $params );
	}

	/**
	 * Lists entries.
	 *
	 * @param int   $form_id Form (0 = all).
	 * @param array $args    See where() plus per_page, page, order (desc|asc).
	 * @return object[]
	 */
	public static function query( $form_id, array $args = array() ) {
		global $wpdb;
		$table                  = Installer::entries_table();
		list( $where, $params ) = self::where( $form_id, $args );
		$per_page               = isset( $args['per_page'] ) ? max( 1, min( 5000, (int) $args['per_page'] ) ) : 25;
		$page                   = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$order                  = isset( $args['order'] ) && 'asc' === $args['order'] ? 'ASC' : 'DESC';
		$params[]               = $per_page;
		$params[]               = ( $page - 1 ) * $per_page;
		$rows                   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY id {$order} LIMIT %d OFFSET %d", array_merge( array( $table ), $params ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- custom table; $where built from placeholders.
		return array_map( array( __CLASS__, 'hydrate' ), (array) $rows );
	}

	/**
	 * Counts entries.
	 *
	 * @param int          $form_id Form (0 = all).
	 * @param string|array $status  Status, list, 'all' or 'starred'.
	 * @param array        $args    Search/date filters.
	 * @return int
	 */
	public static function count( $form_id, $status = 'all', array $args = array() ) {
		global $wpdb;
		$table                  = Installer::entries_table();
		list( $where, $params ) = self::where( $form_id, array( 'status' => $status ) + $args );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( $table ), $params ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; $where built from placeholders.
	}

	/**
	 * Whether an email or user already submitted this form.
	 *
	 * @param int    $form_id Form.
	 * @param string $email   Email ('' to skip).
	 * @param int    $user_id User (0 to skip).
	 * @return bool
	 */
	public static function exists_for( $form_id, $email, $user_id ) {
		global $wpdb;
		$table = Installer::entries_table();
		if ( $user_id ) {
			return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE form_id = %d AND user_id = %d AND status IN ('unread','read') LIMIT 1", $table, (int) $form_id, (int) $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
		}
		if ( '' !== (string) $email ) {
			return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE form_id = %d AND email = %s AND status IN ('unread','read') LIMIT 1", $table, (int) $form_id, strtolower( (string) $email ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
		}
		return false;
	}

	/**
	 * Adds an internal note.
	 *
	 * @param int    $id   Entry ID.
	 * @param string $text Note.
	 * @return bool
	 */
	public static function add_note( $id, $text ) {
		$e = self::find( $id );
		if ( ! $e || '' === trim( (string) $text ) ) {
			return false;
		}
		$meta            = $e->meta;
		$meta['notes']   = isset( $meta['notes'] ) && is_array( $meta['notes'] ) ? $meta['notes'] : array();
		$meta['notes'][] = array(
			'user' => get_current_user_id(),
			'date' => current_time( 'mysql', true ),
			'text' => mb_substr( sanitize_textarea_field( (string) $text ), 0, 3000 ),
		);
		return self::update( $id, array( 'meta' => $meta ) );
	}

	/**
	 * Deletes entries (and their uploaded files).
	 *
	 * @param int[] $ids Entry IDs.
	 * @return int Deleted.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		$n = 0;
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$e = self::find( $id );
			if ( ! $e ) {
				continue;
			}
			Uploads::delete_entry_files( $e );
			$n += (int) $wpdb->delete( Installer::entries_table(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		}
		return $n;
	}

	/**
	 * Ids of entries older than a date for a form (retention).
	 *
	 * @param int    $form_id Form.
	 * @param string $before  GMT datetime.
	 * @return int[]
	 */
	public static function older_than( $form_id, $before ) {
		global $wpdb;
		$table = Installer::entries_table();
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id = %d AND created_at < %s LIMIT 500', $table, (int) $form_id, (string) $before ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
	}

	/**
	 * Entries of an email address (privacy export/erase).
	 *
	 * @param string $email Email.
	 * @return object[]
	 */
	public static function for_email( $email ) {
		global $wpdb;
		$table = Installer::entries_table();
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s ORDER BY id DESC LIMIT 500', $table, strtolower( (string) $email ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
		return array_map( array( __CLASS__, 'hydrate' ), (array) $rows );
	}
}
