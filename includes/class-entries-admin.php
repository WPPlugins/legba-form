<?php
/**
 * Entries screen: list with filters, search, statuses, stars, bulk actions, detail view
 * with notes and files, CSV export.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Entries admin.
 */
class Entries_Admin {

	const PAGE = 'lgf-entries';

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'admin_post_legba_form_entries_bulk', array( __CLASS__, 'handle_bulk' ) );
		add_action( 'admin_post_legba_form_entry_action', array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_post_legba_form_entry_note', array( __CLASS__, 'handle_note' ) );
		add_action( 'admin_post_legba_form_entries_export', array( __CLASS__, 'handle_export' ) );
	}

	/**
	 * Current filters from the address.
	 *
	 * @return array
	 */
	public static function filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$get    = static function ( $key ) {
			return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		};
		$status = sanitize_key( $get( 'status' ) );
		$out    = array(
			'form'   => absint( $get( 'form' ) ),
			'status' => in_array( $status, array_merge( array( 'all', 'starred' ), Entries::STATUSES ), true ) ? $status : 'all',
			'search' => mb_substr( $get( 's' ), 0, 100 ),
			'from'   => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $get( 'from' ) ) ? $get( 'from' ) : '',
			'to'     => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $get( 'to' ) ) ? $get( 'to' ) : '',
			'paged'  => max( 1, absint( $get( 'paged' ) ) ),
		);
		// phpcs:enable
		return $out;
	}

	/**
	 * Address of the list with filters.
	 *
	 * @param array $f     Filters.
	 * @param array $extra Overrides.
	 * @return string
	 */
	public static function url( array $f, array $extra = array() ) {
		$args = array_merge(
			array(
				'page'   => self::PAGE,
				'form'   => $f['form'] ? $f['form'] : null,
				'status' => 'all' !== $f['status'] ? $f['status'] : null,
				's'      => '' !== $f['search'] ? $f['search'] : null,
				'from'   => '' !== $f['from'] ? $f['from'] : null,
				'to'     => '' !== $f['to'] ? $f['to'] : null,
				'paged'  => $f['paged'] > 1 ? $f['paged'] : null,
			),
			$extra
		);
		return add_query_arg(
			array_filter(
				$args,
				static function ( $v ) {
					return null !== $v && '' !== $v;
				}
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Screen.
	 */
	public static function render() {
		if ( ! current_user_can( Settings::capability() ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display.
		$entry_id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		if ( $entry_id ) {
			self::render_entry( $entry_id );
			return;
		}
		self::render_list();
	}

	/**
	 * Short summary columns of a form (first useful fields).
	 *
	 * @param array|null $form Form.
	 * @return array
	 */
	private static function columns( $form ) {
		if ( ! $form ) {
			return array();
		}
		$cols = array();
		foreach ( Forms::input_fields( $form ) as $f ) {
			if ( in_array( $f['type'], array( 'hidden', 'file', 'consent', 'textarea' ), true ) ) {
				continue;
			}
			$cols[] = $f;
			if ( count( $cols ) >= 3 ) {
				break;
			}
		}
		return $cols;
	}

	/**
	 * Entry list.
	 */
	private static function render_list() {
		$f     = self::filters();
		$forms = Forms::all();
		$form  = $f['form'] ? Forms::get( $f['form'] ) : null;
		$args  = array(
			'status'   => $f['status'],
			'search'   => $f['search'],
			'from'     => $f['from'],
			'to'       => $f['to'],
			'per_page' => 25,
			'page'     => $f['paged'],
		);
		$rows  = Entries::query( $f['form'], $args );
		$total = Entries::count( $f['form'], $f['status'], $args );

		$right = '';
		if ( $form ) {
			$s      = Stats::summary( $form['id'], 30 );
			$right  = '<div class="lgf-hero__stats"><span><strong>' . esc_html( number_format_i18n( $s['views'] ) ) . '</strong>' . esc_html__( 'views (30 d)', 'legba-form' ) . '</span>';
			$right .= '<span><strong>' . esc_html( number_format_i18n( $s['starts'] ) ) . '</strong>' . esc_html__( 'started', 'legba-form' ) . '</span>';
			$right .= '<span><strong>' . esc_html( number_format_i18n( $s['submits'] ) ) . '</strong>' . esc_html__( 'sent', 'legba-form' ) . '</span>';
			$right .= '<span><strong>' . esc_html( number_format_i18n( $s['rate'], 1 ) ) . ' %</strong>' . esc_html__( 'conversion', 'legba-form' ) . '</span></div>';
		}
		Admin::header( $form ? $form['title'] : __( 'Entries', 'legba-form' ), $form ? __( 'Entries of this form', 'legba-form' ) : __( 'Every answer received by your forms.', 'legba-form' ), $right );
		self::notices();

		// Filters.
		echo '<form method="get" class="lgf-filters"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">';
		if ( 'all' !== $f['status'] ) {
			echo '<input type="hidden" name="status" value="' . esc_attr( $f['status'] ) . '">';
		}
		echo '<label class="screen-reader-text" for="lgf-filter-form">' . esc_html__( 'Form', 'legba-form' ) . '</label><select id="lgf-filter-form" name="form"><option value="">' . esc_html__( 'All forms', 'legba-form' ) . '</option>';
		foreach ( $forms as $p ) {
			echo '<option value="' . esc_attr( (string) $p->ID ) . '"' . selected( $f['form'], $p->ID, false ) . '>' . esc_html( $p->post_title ) . '</option>';
		}
		echo '</select>';
		echo '<label>' . esc_html__( 'From', 'legba-form' ) . ' <input type="date" name="from" value="' . esc_attr( $f['from'] ) . '"></label>';
		echo '<label>' . esc_html__( 'to', 'legba-form' ) . ' <input type="date" name="to" value="' . esc_attr( $f['to'] ) . '"></label>';
		echo '<input type="search" name="s" value="' . esc_attr( $f['search'] ) . '" placeholder="' . esc_attr__( 'Search answers…', 'legba-form' ) . '">';
		echo '<button class="button">' . esc_html__( 'Filter', 'legba-form' ) . '</button>';
		$export = wp_nonce_url(
			add_query_arg(
				array_filter(
					array(
						'action' => 'legba_form_entries_export',
						'form'   => $f['form'],
						'status' => $f['status'],
						's'      => $f['search'],
						'from'   => $f['from'],
						'to'     => $f['to'],
					)
				),
				admin_url( 'admin-post.php' )
			),
			'legba_form_entries_export'
		);
		echo '<a class="button lgf-filters__export" href="' . esc_url( $export ) . '"><span class="dashicons dashicons-download" aria-hidden="true"></span> ' . esc_html__( 'Export CSV', 'legba-form' ) . '</a>';
		/**
		 * Prints extra buttons in the entries toolbar (Excel export, Google Sheets…).
		 *
		 * @param array $f Current filters.
		 */
		do_action( 'legba_form_entries_toolbar', $f );
		echo '</form>';

		// Status tabs.
		$tabs = array(
			'all'     => __( 'All', 'legba-form' ),
			'unread'  => __( 'Unread', 'legba-form' ),
			'starred' => __( 'Starred', 'legba-form' ),
			'partial' => __( 'Partial', 'legba-form' ),
			'pending' => __( 'Awaiting payment', 'legba-form' ),
			'spam'    => __( 'Spam', 'legba-form' ),
			'trash'   => __( 'Trash', 'legba-form' ),
		);
		echo '<ul class="subsubsub lgf-tabs">';
		$links = array();
		foreach ( $tabs as $key => $label ) {
			$n = Entries::count( $f['form'], $key );
			if ( ! $n && in_array( $key, array( 'partial', 'pending', 'spam', 'trash' ), true ) && $f['status'] !== $key ) {
				continue;
			}
			$links[] = '<li><a href="' . esc_url(
				self::url(
					$f,
					array(
						'status' => 'all' === $key ? null : $key,
						'paged'  => null,
					)
				)
			) . '"' . ( $f['status'] === $key ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="count">(' . esc_html( number_format_i18n( $n ) ) . ')</span></a></li>';
		}
		echo implode( ' | ', $links ) . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.

		if ( ! $rows ) {
			echo '<div class="lgf-empty"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span><h2>' . esc_html__( 'No entries here', 'legba-form' ) . '</h2><p>' . esc_html__( 'Answers will appear here as soon as someone fills your form.', 'legba-form' ) . '</p></div></div>';
			return;
		}

		$cols = self::columns( $form );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lgf-entries-form"><input type="hidden" name="action" value="legba_form_entries_bulk"><input type="hidden" name="back" value="' . esc_attr( self::url( $f ) ) . '">';
		wp_nonce_field( 'legba_form_entries_bulk' );
		self::bulk_select( $f['status'] );
		echo '<table class="widefat striped lgf-entries"><thead><tr><td class="check-column"><input type="checkbox" class="lgf-check-all" aria-label="' . esc_attr__( 'Select all', 'legba-form' ) . '"></td><th class="lgf-col-star"><span class="screen-reader-text">' . esc_html__( 'Star', 'legba-form' ) . '</span></th><th>#</th>';
		if ( ! $form ) {
			echo '<th>' . esc_html__( 'Form', 'legba-form' ) . '</th><th>' . esc_html__( 'Summary', 'legba-form' ) . '</th>';
		}
		foreach ( $cols as $c ) {
			echo '<th>' . esc_html( '' !== $c['admin_label'] ? $c['admin_label'] : $c['label'] ) . '</th>';
		}
		echo '<th>' . esc_html__( 'Date', 'legba-form' ) . '</th></tr></thead><tbody>';
		$cache = array();
		foreach ( $rows as $e ) {
			$view = self::url( $f, array( 'entry' => (int) $e->id ) );
			$star = wp_nonce_url( admin_url( 'admin-post.php?action=legba_form_entry_action&do=' . ( $e->starred ? 'unstar' : 'star' ) . '&entry=' . (int) $e->id . '&back=' . rawurlencode( self::url( $f ) ) ), 'legba_form_entry_' . (int) $e->id );
			echo '<tr class="' . ( 'unread' === $e->status ? 'is-unread' : '' ) . '"><th class="check-column"><input type="checkbox" name="ids[]" value="' . esc_attr( (string) $e->id ) . '"></th>';
			echo '<td class="lgf-col-star"><a class="lgf-star' . ( $e->starred ? ' is-on' : '' ) . '" href="' . esc_url( $star ) . '" aria-label="' . esc_attr( $e->starred ? __( 'Remove star', 'legba-form' ) : __( 'Add star', 'legba-form' ) ) . '">' . ( $e->starred ? '★' : '☆' ) . '</a></td>';
			echo '<td><a href="' . esc_url( $view ) . '"><strong>' . esc_html( (string) $e->id ) . '</strong></a></td>';
			if ( ! $form ) {
				$fid = (int) $e->form_id;
				if ( ! isset( $cache[ $fid ] ) ) {
					$cache[ $fid ] = Forms::get( $fid );
				}
				$ef = $cache[ $fid ];
				echo '<td>' . esc_html( $ef ? $ef['title'] : '#' . $fid ) . '</td><td><a href="' . esc_url( $view ) . '">' . esc_html( self::summary( $ef, $e ) ) . '</a></td>';
			}
			foreach ( $cols as $i => $c ) {
				$text = isset( $e->data[ $c['key'] ] ) ? Fields::display( $c, $e->data[ $c['key'] ] ) : '';
				$text = mb_strimwidth( $text, 0, 60, '…' );
				echo '<td>' . ( 0 === $i ? '<a href="' . esc_url( $view ) . '">' . esc_html( '' !== $text ? $text : '—' ) . '</a>' : esc_html( $text ) ) . '</td>';
			}
			echo '<td><time datetime="' . esc_attr( mysql2date( 'c', $e->created_at ) ) . '" title="' . esc_attr( get_date_from_gmt( $e->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) . '">' . esc_html( sprintf( /* translators: %s: time span. */ __( '%s ago', 'legba-form' ), human_time_diff( (int) mysql2date( 'U', $e->created_at ), time() ) ) ) . '</time></td></tr>';
		}
		echo '</tbody></table></form>';

		$pages = (int) ceil( $total / 25 );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
				paginate_links(
					array(
						'base'    => esc_url_raw( add_query_arg( 'paged', '%#%', self::url( $f, array( 'paged' => null ) ) ) ),
						'format'  => '',
						'current' => $f['paged'],
						'total'   => $pages,
					)
				)
			) . '</div></div>';
		}
		echo '</div>';
	}

	/**
	 * Bulk actions dropdown.
	 *
	 * @param string $status Current status.
	 */
	private static function bulk_select( $status ) {
		$actions = array(
			'read'   => __( 'Mark as read', 'legba-form' ),
			'unread' => __( 'Mark as unread', 'legba-form' ),
			'star'   => __( 'Add star', 'legba-form' ),
			'unstar' => __( 'Remove star', 'legba-form' ),
			'spam'   => __( 'Mark as spam', 'legba-form' ),
			'trash'  => __( 'Move to trash', 'legba-form' ),
		);
		if ( in_array( $status, array( 'spam', 'trash' ), true ) ) {
			$actions = array(
				'restore' => 'spam' === $status ? __( 'Not spam', 'legba-form' ) : __( 'Restore', 'legba-form' ),
				'delete'  => __( 'Delete permanently', 'legba-form' ),
			);
		}
		echo '<div class="tablenav top"><div class="alignleft actions bulkactions"><label class="screen-reader-text" for="lgf-bulk">' . esc_html__( 'Bulk actions', 'legba-form' ) . '</label><select id="lgf-bulk" name="do"><option value="">' . esc_html__( 'Bulk actions', 'legba-form' ) . '</option>';
		foreach ( $actions as $k => $label ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select> <button class="button action">' . esc_html__( 'Apply', 'legba-form' ) . '</button></div></div>';
	}

	/**
	 * One-line summary of an entry (all-forms view).
	 *
	 * @param array|null $form  Form.
	 * @param object     $entry Entry.
	 * @return string
	 */
	private static function summary( $form, $entry ) {
		$parts = array();
		foreach ( self::columns( $form ) as $c ) {
			if ( isset( $entry->data[ $c['key'] ] ) ) {
				$t = Fields::display( $c, $entry->data[ $c['key'] ] );
				if ( '' !== $t ) {
					$parts[] = $t;
				}
			}
		}
		$text = $parts ? implode( ' · ', $parts ) : (string) $entry->email;
		return '' !== $text ? mb_strimwidth( $text, 0, 90, '…' ) : __( '(no summary)', 'legba-form' );
	}

	/**
	 * Detail view.
	 *
	 * @param int $id Entry.
	 */
	private static function render_entry( $id ) {
		$e = Entries::find( $id );
		$f = self::filters();
		if ( ! $e ) {
			Admin::header( __( 'Entry not found', 'legba-form' ) );
			echo '<p><a href="' . esc_url( self::url( $f ) ) . '">' . esc_html__( 'Back to entries', 'legba-form' ) . '</a></p></div>';
			return;
		}
		if ( 'unread' === $e->status ) {
			Entries::update( $id, array( 'status' => 'read' ) );
			$e->status = 'read';
		}
		$form = Forms::get( (int) $e->form_id );
		/* translators: %d: entry number. */
		$title = sprintf( __( 'Entry #%d', 'legba-form' ), (int) $e->id );
		Admin::header( $title, $form ? $form['title'] : '' );
		self::notices();
		$act = static function ( $what ) use ( $e, $f ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=legba_form_entry_action&do=' . $what . '&entry=' . (int) $e->id . '&back=' . rawurlencode( self::url( $f, array( 'entry' => (int) $e->id ) ) ) ), 'legba_form_entry_' . (int) $e->id );
		};

		echo '<p class="lgf-back"><a href="' . esc_url( self::url( $f ) ) . '">← ' . esc_html__( 'Back to entries', 'legba-form' ) . '</a></p>';
		echo '<div class="lgf-entry"><div class="lgf-entry__main"><section class="lgf-box"><h2 class="lgf-box__title">' . esc_html__( 'Answers', 'legba-form' ) . '</h2><dl class="lgf-answers">';
		$shown = array();
		if ( $form ) {
			foreach ( $form['fields'] as $field ) {
				if ( ! Fields::is_input( $field['type'] ) ) {
					if ( in_array( $field['type'], array( 'heading', 'page' ), true ) && '' !== $field['label'] ) {
						echo '<div class="lgf-answers__section">' . esc_html( $field['label'] ) . '</div>';
					}
					continue;
				}
				$shown[ $field['key'] ] = true;
				$v                      = isset( $e->data[ $field['key'] ] ) ? $e->data[ $field['key'] ] : '';
				echo '<div class="lgf-answers__row"><dt>' . esc_html( $field['label'] ) . '</dt><dd>';
				if ( is_array( $v ) && isset( $v[0] ) && is_array( $v[0] ) && isset( $v[0]['file'] ) ) {
					echo '<ul class="lgf-files">';
					foreach ( $v as $file ) {
						if ( is_array( $file ) && isset( $file['file'] ) ) {
							echo '<li><span class="dashicons dashicons-media-default" aria-hidden="true"></span> <a href="' . esc_url( Uploads::url( (int) $e->id, $file['file'] ) ) . '">' . esc_html( $file['name'] ) . '</a> <span class="lgf-muted">' . esc_html( size_format( isset( $file['size'] ) ? (int) $file['size'] : 0 ) ) . '</span></li>';
						}
					}
					echo '</ul>';
				} else {
					$text = Fields::display( $field, $v );
					echo '' === $text ? '<span class="lgf-muted">—</span>' : nl2br( esc_html( $text ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped.
				}
				echo '</dd></div>';
			}
		}
		// Answers of fields deleted from the form since.
		foreach ( $e->data as $key => $v ) {
			if ( isset( $shown[ $key ] ) ) {
				continue;
			}
			$text = is_array( $v ) ? implode(
				', ',
				array_filter(
					array_map(
						static function ( $x ) {
							return is_array( $x ) ? ( isset( $x['name'] ) ? $x['name'] : '' ) : $x;
						},
						$v
					),
					'is_scalar'
				)
			) : (string) $v;
			echo '<div class="lgf-answers__row is-orphan"><dt>' . esc_html( (string) $key ) . '</dt><dd>' . nl2br( esc_html( $text ) ) . '</dd></div>';
		}
		echo '</dl></section>';

		// Notes.
		$notes = isset( $e->meta['notes'] ) && is_array( $e->meta['notes'] ) ? $e->meta['notes'] : array();
		echo '<section class="lgf-box"><h2 class="lgf-box__title">' . esc_html__( 'Team notes', 'legba-form' ) . '</h2>';
		if ( $notes ) {
			echo '<ul class="lgf-notes">';
			foreach ( array_reverse( $notes ) as $n ) {
				$user = get_userdata( (int) $n['user'] );
				echo '<li><p>' . nl2br( esc_html( $n['text'] ) ) . '</p><span class="lgf-muted">' . esc_html( ( $user ? $user->display_name : '—' ) . ' · ' . get_date_from_gmt( $n['date'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) . '</span></li>';
			}
			echo '</ul>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lgf-note-form"><input type="hidden" name="action" value="legba_form_entry_note"><input type="hidden" name="entry" value="' . esc_attr( (string) $e->id ) . '">';
		wp_nonce_field( 'legba_form_entry_' . (int) $e->id );
		echo '<label class="screen-reader-text" for="lgf-note">' . esc_html__( 'Note', 'legba-form' ) . '</label><textarea id="lgf-note" name="note" rows="3" required placeholder="' . esc_attr__( 'Add a private note for the team…', 'legba-form' ) . '"></textarea><button class="button">' . esc_html__( 'Add note', 'legba-form' ) . '</button></form></section>';
		/**
		 * Fires below the answers of an entry (add-ons add payment details, edit links…).
		 *
		 * @param object     $e    Entry.
		 * @param array|null $form Form.
		 */
		do_action( 'legba_form_entry_detail', $e, $form );
		echo '</div>';

		// Side panel.
		$statuses = array(
			'unread'  => __( 'Unread', 'legba-form' ),
			'read'    => __( 'Read', 'legba-form' ),
			'spam'    => __( 'Spam', 'legba-form' ),
			'trash'   => __( 'Trash', 'legba-form' ),
			'partial' => __( 'Partial', 'legba-form' ),
			'pending' => __( 'Awaiting payment', 'legba-form' ),
		);
		$fmt      = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		echo '<aside class="lgf-entry__side"><section class="lgf-box"><h2 class="lgf-box__title">' . esc_html__( 'Details', 'legba-form' ) . '</h2><ul class="lgf-meta">';
		echo '<li><span>' . esc_html__( 'Status', 'legba-form' ) . '</span><span class="lgf-pill is-' . esc_attr( $e->status ) . '">' . esc_html( isset( $statuses[ $e->status ] ) ? $statuses[ $e->status ] : $e->status ) . '</span></li>';
		echo '<li><span>' . esc_html__( 'Received', 'legba-form' ) . '</span><span>' . esc_html( get_date_from_gmt( $e->created_at, $fmt ) ) . '</span></li>';
		if ( $e->updated_at !== $e->created_at ) {
			echo '<li><span>' . esc_html__( 'Updated', 'legba-form' ) . '</span><span>' . esc_html( get_date_from_gmt( $e->updated_at, $fmt ) ) . '</span></li>';
		}
		if ( $e->user_id ) {
			$u = get_userdata( (int) $e->user_id );
			echo '<li><span>' . esc_html__( 'User', 'legba-form' ) . '</span><span>' . ( $u ? '<a href="' . esc_url( get_edit_user_link( $u->ID ) ) . '">' . esc_html( $u->display_name ) . '</a>' : '#' . (int) $e->user_id ) . '</span></li>';
		}
		if ( '' !== (string) $e->email ) {
			echo '<li><span>' . esc_html__( 'Email', 'legba-form' ) . '</span><span><a href="' . esc_url( 'mailto:' . $e->email ) . '">' . esc_html( $e->email ) . '</a></span></li>';
		}
		if ( (float) $e->amount > 0 ) {
			echo '<li><span>' . esc_html__( 'Amount', 'legba-form' ) . '</span><span>' . esc_html( number_format_i18n( (float) $e->amount, 2 ) . ' ' . $e->currency ) . '</span></li>';
			echo '<li><span>' . esc_html__( 'Payment', 'legba-form' ) . '</span><span>' . esc_html( trim( $e->pay_method . ' · ' . $e->pay_status, ' ·' ) ) . '</span></li>';
		}
		if ( ! empty( $e->meta['page'] ) ) {
			echo '<li><span>' . esc_html__( 'Page', 'legba-form' ) . '</span><span><a href="' . esc_url( $e->meta['page'] ) . '" target="_blank" rel="noopener">' . esc_html( wp_parse_url( $e->meta['page'], PHP_URL_PATH ) ? wp_parse_url( $e->meta['page'], PHP_URL_PATH ) : '/' ) . '</a></span></li>';
		}
		if ( ! empty( $e->meta['duration'] ) ) {
			/* translators: %s: duration. */
			echo '<li><span>' . esc_html__( 'Time to fill', 'legba-form' ) . '</span><span>' . esc_html( human_time_diff( 0, (int) $e->meta['duration'] ) ) . '</span></li>';
		}
		if ( ! empty( $e->meta['ip'] ) ) {
			echo '<li><span>' . esc_html__( 'IP address', 'legba-form' ) . '</span><span>' . esc_html( $e->meta['ip'] ) . '</span></li>';
		}
		if ( ! empty( $e->meta['agent'] ) ) {
			echo '<li class="lgf-meta__agent"><span>' . esc_html__( 'Browser', 'legba-form' ) . '</span><span>' . esc_html( $e->meta['agent'] ) . '</span></li>';
		}
		echo '</ul></section>';

		echo '<section class="lgf-box lgf-entry__actions"><h2 class="lgf-box__title">' . esc_html__( 'Actions', 'legba-form' ) . '</h2>';
		echo '<a class="button" href="' . esc_url( $act( $e->starred ? 'unstar' : 'star' ) ) . '">' . ( $e->starred ? '★ ' . esc_html__( 'Remove star', 'legba-form' ) : '☆ ' . esc_html__( 'Add star', 'legba-form' ) ) . '</a>';
		echo '<a class="button" href="' . esc_url( $act( 'unread' ) ) . '">' . esc_html__( 'Mark as unread', 'legba-form' ) . '</a>';
		echo '<button type="button" class="button" data-lgf-print>' . esc_html__( 'Print', 'legba-form' ) . '</button>';
		if ( '' !== (string) $e->email ) {
			echo '<a class="button" href="' . esc_url( 'mailto:' . $e->email . '?subject=' . rawurlencode( 'Re: ' . ( $form ? $form['title'] : '' ) ) ) . '">' . esc_html__( 'Reply by email', 'legba-form' ) . '</a>';
		}
		if ( in_array( $e->status, array( 'spam', 'trash' ), true ) ) {
			echo '<a class="button" href="' . esc_url( $act( 'restore' ) ) . '">' . esc_html( 'spam' === $e->status ? __( 'Not spam', 'legba-form' ) : __( 'Restore', 'legba-form' ) ) . '</a>';
			echo '<a class="button is-danger" data-lgf-confirm href="' . esc_url( $act( 'delete' ) ) . '">' . esc_html__( 'Delete permanently', 'legba-form' ) . '</a>';
		} else {
			echo '<a class="button" href="' . esc_url( $act( 'spam' ) ) . '">' . esc_html__( 'Mark as spam', 'legba-form' ) . '</a>';
			echo '<a class="button is-danger" href="' . esc_url( $act( 'trash' ) ) . '">' . esc_html__( 'Move to trash', 'legba-form' ) . '</a>';
		}
		echo '</section>';

		// Previous / next in the same form.
		$nav = self::neighbours( $e );
		if ( $nav[0] || $nav[1] ) {
			echo '<nav class="lgf-entry__nav">';
			if ( $nav[0] ) {
				echo '<a class="button" href="' . esc_url( self::url( $f, array( 'entry' => $nav[0] ) ) ) . '">← ' . esc_html__( 'Newer', 'legba-form' ) . '</a>';
			}
			if ( $nav[1] ) {
				echo '<a class="button" href="' . esc_url( self::url( $f, array( 'entry' => $nav[1] ) ) ) . '">' . esc_html__( 'Older', 'legba-form' ) . ' →</a>';
			}
			echo '</nav>';
		}
		echo '</aside></div></div>';
	}

	/**
	 * Newer and older entry IDs of the same form.
	 *
	 * @param object $e Entry.
	 * @return int[]
	 */
	private static function neighbours( $e ) {
		global $wpdb;
		$table = Installer::entries_table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table.
		$newer = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE form_id = %d AND id > %d AND status IN ('unread','read') ORDER BY id ASC LIMIT 1", $table, (int) $e->form_id, (int) $e->id ) );
		$older = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE form_id = %d AND id < %d AND status IN ('unread','read') ORDER BY id DESC LIMIT 1", $table, (int) $e->form_id, (int) $e->id ) );
		// phpcs:enable
		return array( $newer, $older );
	}

	/**
	 * Result notices.
	 */
	private static function notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$msg = isset( $_GET['legba_form_msg'] ) ? sanitize_key( wp_unslash( $_GET['legba_form_msg'] ) ) : '';
		$n   = isset( $_GET['legba_form_n'] ) ? absint( $_GET['legba_form_n'] ) : 0;
		// phpcs:enable
		if ( 'done' === $msg ) {
			/* translators: %d: number of entries. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d entry updated.', '%d entries updated.', $n, 'legba-form' ), $n ) ) . '</p></div>';
		} elseif ( 'note' === $msg ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Note added.', 'legba-form' ) . '</p></div>';
		} elseif ( 'deleted' === $msg ) {
			/* translators: %d: number of entries. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d entry deleted.', '%d entries deleted.', $n, 'legba-form' ), $n ) ) . '</p></div>';
		}
	}

	/**
	 * Applies an action to entries.
	 *
	 * @param string $action Action.
	 * @param int[]  $ids    Entries.
	 * @return int Changed.
	 */
	public static function apply( $action, array $ids ) {
		$do = $action;
		$n  = 0;
		if ( 'delete' === $do ) {
			return Entries::delete( $ids );
		}
		$map = array(
			'read'    => array( 'status' => 'read' ),
			'unread'  => array( 'status' => 'unread' ),
			'spam'    => array( 'status' => 'spam' ),
			'trash'   => array( 'status' => 'trash' ),
			'restore' => array( 'status' => 'read' ),
			'star'    => array( 'starred' => 1 ),
			'unstar'  => array( 'starred' => 0 ),
		);
		if ( ! isset( $map[ $do ] ) ) {
			return 0;
		}
		foreach ( array_map( 'absint', $ids ) as $id ) {
			if ( $id && Entries::update( $id, $map[ $do ] ) ) {
				++$n;
				/**
				 * Fires after an entry status changes from the entries screen.
				 *
				 * @param int    $id Entry.
				 * @param string $action Action.
				 */
				do_action( 'legba_form_entry_action', $id, $action );
			}
		}
		return $n;
	}

	/**
	 * Safe return address.
	 *
	 * @param string $raw Raw address.
	 * @return string
	 */
	private static function back( $raw ) {
		$back = wp_validate_redirect( esc_url_raw( (string) $raw ), '' );
		return '' !== $back ? $back : admin_url( 'admin.php?page=' . self::PAGE );
	}

	/**
	 * Bulk actions.
	 */
	public static function handle_bulk() {
		check_admin_referer( 'legba_form_entries_bulk' );
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-form' ), 403 );
		}
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$ids  = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		$back = self::back( isset( $_POST['back'] ) ? sanitize_text_field( wp_unslash( $_POST['back'] ) ) : '' );
		$n    = $ids && '' !== $do ? self::apply( $do, $ids ) : 0;
		wp_safe_redirect(
			add_query_arg(
				array(
					'legba_form_msg' => 'delete' === $do ? 'deleted' : 'done',
					'legba_form_n'   => $n,
				),
				$back
			)
		);
		exit;
	}

	/**
	 * One-entry action from a link.
	 */
	public static function handle_action() {
		$id = isset( $_GET['entry'] ) ? absint( $_GET['entry'] ) : 0;
		check_admin_referer( 'legba_form_entry_' . $id );
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-form' ), 403 );
		}
		$do   = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$back = self::back( isset( $_GET['back'] ) ? sanitize_text_field( wp_unslash( $_GET['back'] ) ) : '' );
		$e    = Entries::find( $id );
		$n    = self::apply( $do, array( $id ) );
		if ( in_array( $do, array( 'delete', 'trash', 'spam' ), true ) || 'unread' === $do ) {
			$back = remove_query_arg( 'entry', $back );
			if ( $e ) {
				$back = add_query_arg( 'form', (int) $e->form_id, $back );
			}
		}
		$back = add_query_arg(
			array(
				'legba_form_msg' => 'delete' === $do ? 'deleted' : ( in_array( $do, array( 'star', 'unstar' ), true ) ? null : 'done' ),
				'legba_form_n'   => $n,
			),
			$back
		);
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Adds a note.
	 */
	public static function handle_note() {
		$id = isset( $_POST['entry'] ) ? absint( $_POST['entry'] ) : 0;
		check_admin_referer( 'legba_form_entry_' . $id );
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-form' ), 403 );
		}
		Entries::add_note( $id, isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '' );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => self::PAGE,
					'entry'          => $id,
					'legba_form_msg' => 'note',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Neutralizes spreadsheet formulas (CSV injection).
	 *
	 * @param string $v Cell.
	 * @return string
	 */
	public static function csv_cell( $v ) {
		$v = (string) $v;
		if ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $v ) ) {
			$v = "'" . $v;
		}
		return $v;
	}

	/**
	 * Rows of a CSV export (header first).
	 *
	 * @param array|null $form    Form (null = all forms, generic columns).
	 * @param object[]   $entries Entries.
	 * @return array[]
	 */
	public static function csv_rows( $form, array $entries ) {
		$fields = $form ? Forms::input_fields( $form ) : array();
		$head   = array( __( 'Entry', 'legba-form' ), __( 'Date', 'legba-form' ), __( 'Status', 'legba-form' ) );
		if ( ! $form ) {
			$head[] = __( 'Form', 'legba-form' );
			$head[] = __( 'Email', 'legba-form' );
			$head[] = __( 'Answers', 'legba-form' );
		}
		foreach ( $fields as $f ) {
			$head[] = '' !== $f['admin_label'] ? $f['admin_label'] : ( '' !== $f['label'] ? $f['label'] : $f['key'] );
		}
		$rows = array( array_map( array( __CLASS__, 'csv_cell' ), $head ) );
		foreach ( $entries as $e ) {
			$row = array( (int) $e->id, get_date_from_gmt( $e->created_at, 'Y-m-d H:i' ), $e->status );
			if ( ! $form ) {
				$ef    = Forms::get( (int) $e->form_id );
				$row[] = $ef ? $ef['title'] : '#' . (int) $e->form_id;
				$row[] = $e->email;
				$parts = array();
				foreach ( $ef ? Forms::input_fields( $ef ) : array() as $f ) {
					if ( isset( $e->data[ $f['key'] ] ) && '' !== Fields::display( $f, $e->data[ $f['key'] ] ) ) {
						$parts[] = $f['label'] . ': ' . Fields::display( $f, $e->data[ $f['key'] ] );
					}
				}
				$row[] = implode( ' | ', $parts );
			}
			foreach ( $fields as $f ) {
				$row[] = isset( $e->data[ $f['key'] ] ) ? Fields::display( $f, $e->data[ $f['key'] ] ) : '';
			}
			$rows[] = array_map( array( __CLASS__, 'csv_cell' ), $row );
		}
		return $rows;
	}

	/**
	 * CSV download (UTF-8 with BOM so that Excel opens accents correctly).
	 */
	public static function handle_export() {
		check_admin_referer( 'legba_form_entries_export' );
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-form' ), 403 );
		}
		$f       = self::filters();
		$form    = $f['form'] ? Forms::get( $f['form'] ) : null;
		$entries = Entries::query(
			$f['form'],
			array(
				'status'   => $f['status'],
				'search'   => $f['search'],
				'from'     => $f['from'],
				'to'       => $f['to'],
				'per_page' => 5000,
				'order'    => 'asc',
			)
		);
		$name    = sanitize_file_name( 'entries-' . ( $form ? sanitize_title( $form['title'] ) : 'all' ) . '-' . gmdate( 'Y-m-d' ) . '.csv' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming download.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- BOM.
		foreach ( self::csv_rows( $form, $entries ) as $row ) {
			fputcsv( $out, $row );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming download.
		exit;
	}
}
