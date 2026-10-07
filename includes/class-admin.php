<?php
/**
 * Admin menu, forms dashboard, template gallery and form actions (duplicate, delete,
 * export, import).
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class Admin {

	const PAGE = 'lgf-forms';

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_head', array( __CLASS__, 'hide_builder_link' ) );
		add_action( 'admin_post_legba_form_new', array( __CLASS__, 'handle_new' ) );
		add_action( 'admin_post_legba_form_form_action', array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_post_legba_form_import', array( __CLASS__, 'handle_import' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LEGBA_FORM_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		$cap    = Settings::capability();
		$unread = Entries::count( 0, 'unread' );
		$bubble = $unread ? ' <span class="awaiting-mod count-' . (int) $unread . '"><span class="pending-count">' . (int) $unread . '</span></span>' : '';
		$icon   = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M4 2h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm1 3v2h10V5H5zm0 4v2h10V9H5zm0 4v2h6v-2H5z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon.
		add_menu_page( 'Legba Form', 'Legba Form' . $bubble, $cap, self::PAGE, array( __CLASS__, 'render_forms' ), $icon, 26 );
		add_submenu_page( self::PAGE, __( 'All forms', 'legba-form' ), __( 'All forms', 'legba-form' ), $cap, self::PAGE, array( __CLASS__, 'render_forms' ) );
		add_submenu_page( self::PAGE, __( 'New form', 'legba-form' ), __( 'New form', 'legba-form' ), $cap, 'lgf-new', array( __CLASS__, 'render_new' ) );
		add_submenu_page( self::PAGE, __( 'Entries', 'legba-form' ), __( 'Entries', 'legba-form' ) . $bubble, $cap, Entries_Admin::PAGE, array( Entries_Admin::class, 'render' ) );
		add_submenu_page( self::PAGE, __( 'Form builder', 'legba-form' ), __( 'Form builder', 'legba-form' ), $cap, Builder::PAGE, array( Builder::class, 'render' ) );
		add_submenu_page( self::PAGE, __( 'Settings', 'legba-form' ), __( 'Settings', 'legba-form' ), 'manage_options', Settings::PAGE, array( Settings::class, 'render' ) );
		/**
		 * Fires after the Legba Form menu is registered (add-ons add pages).
		 */
		do_action( 'legba_form_admin_menu' );
	}

	/**
	 * Keeps the builder page out of the menu (it opens from a form).
	 */
	public static function hide_builder_link() {
		remove_submenu_page( self::PAGE, Builder::PAGE );
	}

	/**
	 * Plugins screen links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Forms', 'legba-form' ) . '</a>' );
		return $links;
	}

	/**
	 * Page header shared by every screen.
	 *
	 * @param string $title Title.
	 * @param string $sub   Subtitle.
	 * @param string $right Extra escaped HTML on the right.
	 */
	public static function header( $title, $sub = '', $right = '' ) {
		echo '<div class="wrap lgf-admin"><header class="lgf-hero"><span class="lgf-hero__logo" aria-hidden="true"><svg viewBox="0 0 48 48" width="40" height="40"><rect x="6" y="4" width="36" height="40" rx="8" fill="currentColor" opacity=".2"/><rect x="12" y="12" width="24" height="5" rx="2.5" fill="currentColor"/><rect x="12" y="21" width="24" height="5" rx="2.5" fill="currentColor" opacity=".7"/><rect x="12" y="30" width="14" height="5" rx="2.5" fill="currentColor"/><circle cx="34" cy="34" r="6" fill="currentColor"/><path d="M31.5 34l1.8 1.8 3.4-3.6" stroke="#4f46e5" stroke-width="1.8" fill="none" stroke-linecap="round"/></svg></span>';
		echo '<div class="lgf-hero__text"><p class="lgf-hero__kicker">' . esc_html( Plugin::is_pro() ? 'Legba Form Pro' : 'Legba Form' ) . ' <span>' . esc_html( LEGBA_FORM_VERSION ) . '</span></p><h1>' . esc_html( $title ) . '</h1>';
		if ( '' !== $sub ) {
			echo '<p>' . esc_html( $sub ) . '</p>';
		}
		echo '</div>' . $right . '</header><hr class="wp-header-end">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $right escaped by callers.
	}

	/**
	 * Forms dashboard.
	 */
	public static function render_forms() {
		if ( ! current_user_can( Settings::capability() ) ) {
			return;
		}
		$forms  = Forms::all();
		$stats  = Stats::summary( 0, 30 );
		$right  = '<div class="lgf-hero__stats">';
		$right .= '<span><strong>' . esc_html( number_format_i18n( count( $forms ) ) ) . '</strong>' . esc_html__( 'forms', 'legba-form' ) . '</span>';
		$right .= '<a href="' . esc_url( admin_url( 'admin.php?page=' . Entries_Admin::PAGE ) ) . '"><strong>' . esc_html( number_format_i18n( Entries::count( 0, 'unread' ) ) ) . '</strong>' . esc_html__( 'unread entries', 'legba-form' ) . '</a>';
		$right .= '<span><strong>' . esc_html( number_format_i18n( $stats['submits'] ) ) . '</strong>' . esc_html__( 'entries (30 days)', 'legba-form' ) . '</span>';
		$right .= '<span><strong>' . esc_html( number_format_i18n( $stats['rate'], 1 ) ) . ' %</strong>' . esc_html__( 'conversion', 'legba-form' ) . '</span></div>';
		self::header( __( 'Forms', 'legba-form' ), __( 'Build forms by drag and drop, collect entries and get notified by email.', 'legba-form' ), $right );
		self::notices();

		echo '<div class="lgf-toolbar"><a class="button button-primary button-hero lgf-cta" href="' . esc_url( admin_url( 'admin.php?page=lgf-new' ) ) . '"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> ' . esc_html__( 'New form', 'legba-form' ) . '</a>';
		echo '<details class="lgf-import"><summary class="button">' . esc_html__( 'Import a form', 'legba-form' ) . '</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data"><input type="hidden" name="action" value="legba_form_import">';
		wp_nonce_field( 'legba_form_import' );
		echo '<input type="file" name="legba_form_json" accept=".json,application/json" required> <button class="button button-primary">' . esc_html__( 'Import', 'legba-form' ) . '</button></form></details></div>';

		if ( ! $forms ) {
			echo '<div class="lgf-empty"><span class="dashicons dashicons-feedback" aria-hidden="true"></span><h2>' . esc_html__( 'No forms yet', 'legba-form' ) . '</h2><p>' . esc_html__( 'Start from a template or a blank form. It takes a minute.', 'legba-form' ) . '</p><a class="button button-primary button-hero" href="' . esc_url( admin_url( 'admin.php?page=lgf-new' ) ) . '">' . esc_html__( 'Create my first form', 'legba-form' ) . '</a></div></div>';
			return;
		}
		echo '<div class="lgf-cards">';
		foreach ( $forms as $post ) {
			$id     = (int) $post->ID;
			$form   = Forms::get( $id );
			$total  = Entries::count( $id, 'all' );
			$unread = Entries::count( $id, 'unread' );
			$s      = Stats::summary( $id, 30 );
			$edit   = admin_url( 'admin.php?page=' . Builder::PAGE . '&form=' . $id );
			$act    = static function ( $what ) use ( $id ) {
				return wp_nonce_url( admin_url( 'admin-post.php?action=legba_form_form_action&do=' . $what . '&form=' . $id ), 'legba_form_form_' . $id );
			};
			echo '<article class="lgf-card"><div class="lgf-card__top"><h2><a href="' . esc_url( $edit ) . '">' . esc_html( $post->post_title ) . '</a></h2>';
			echo '<span class="lgf-pill' . ( 'publish' === $post->post_status ? ' is-on' : '' ) . '">' . esc_html( 'publish' === $post->post_status ? __( 'Active', 'legba-form' ) : __( 'Draft', 'legba-form' ) ) . '</span></div>';
			echo '<p class="lgf-card__meta">' . esc_html(
				sprintf(
					/* translators: 1: number of fields, 2: modified date. */
					__( '%1$d fields · edited %2$s', 'legba-form' ),
					$form ? count( Forms::input_fields( $form ) ) : 0,
					human_time_diff( (int) get_post_modified_time( 'U', true, $post ), time() )
				)
			) . '</p>';
			echo '<div class="lgf-card__nums"><a href="' . esc_url( admin_url( 'admin.php?page=' . Entries_Admin::PAGE . '&form=' . $id ) ) . '"><strong>' . esc_html( number_format_i18n( $total ) ) . '</strong>' . esc_html__( 'entries', 'legba-form' ) . ( $unread ? ' <em>' . esc_html( (string) $unread ) . ' ' . esc_html__( 'new', 'legba-form' ) . '</em>' : '' ) . '</a>';
			echo '<span><strong>' . esc_html( number_format_i18n( $s['views'] ) ) . '</strong>' . esc_html__( 'views (30 d)', 'legba-form' ) . '</span><span><strong>' . esc_html( number_format_i18n( $s['rate'], 1 ) ) . ' %</strong>' . esc_html__( 'conversion', 'legba-form' ) . '</span></div>';
			echo self::sparkline( $s['series'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- numeric SVG.
			echo '<div class="lgf-copy"><code>[legba_form id="' . esc_html( (string) $id ) . '"]</code><button type="button" class="button-link" data-lgf-copy="' . esc_attr( '[legba_form id="' . $id . '"]' ) . '">' . esc_html__( 'Copy', 'legba-form' ) . '</button></div>';
			echo '<div class="lgf-card__actions"><a class="button button-primary" href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'legba-form' ) . '</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . Entries_Admin::PAGE . '&form=' . $id ) ) . '">' . esc_html__( 'Entries', 'legba-form' ) . '</a> <a class="button" target="_blank" href="' . esc_url( Builder::preview_url( $id ) ) . '">' . esc_html__( 'Preview', 'legba-form' ) . '</a>';
			echo '<details class="lgf-more"><summary class="button" aria-label="' . esc_attr__( 'More actions', 'legba-form' ) . '">⋯</summary><div><a href="' . esc_url( $act( 'duplicate' ) ) . '">' . esc_html__( 'Duplicate', 'legba-form' ) . '</a><a href="' . esc_url( $act( 'export' ) ) . '">' . esc_html__( 'Export (JSON)', 'legba-form' ) . '</a><a href="' . esc_url( $act( 'toggle' ) ) . '">' . esc_html( 'publish' === $post->post_status ? __( 'Deactivate', 'legba-form' ) : __( 'Activate', 'legba-form' ) ) . '</a><a class="is-danger" data-lgf-confirm href="' . esc_url( $act( 'delete' ) ) . '">' . esc_html__( 'Delete with its entries', 'legba-form' ) . '</a>';
			/**
			 * Prints extra links in the "more" menu of a form card.
			 *
			 * @param int $id Form ID.
			 */
			do_action( 'legba_form_card_actions', $id );
			echo '</div></details></div></article>';
		}
		echo '</div></div>';
	}

	/**
	 * Tiny SVG chart of daily entries.
	 *
	 * @param array $series [day, views, starts, submits] rows.
	 * @return string
	 */
	public static function sparkline( array $series ) {
		$vals = wp_list_pluck( $series, 3 );
		$max  = max( 1, max( $vals ? $vals : array( 0 ) ) );
		$n    = max( 1, count( $vals ) - 1 );
		$pts  = array();
		foreach ( $vals as $i => $v ) {
			$pts[] = round( $i * 200 / $n, 1 ) . ',' . round( 36 - ( $v / $max ) * 32, 1 );
		}
		$line = implode( ' ', $pts );
		return '<svg class="lgf-spark" viewBox="0 0 200 40" preserveAspectRatio="none" aria-hidden="true"><polyline points="0,40 ' . esc_attr( $line ) . ' 200,40" class="lgf-spark__area"/><polyline points="' . esc_attr( $line ) . '" class="lgf-spark__line"/></svg>';
	}

	/**
	 * Result notices.
	 */
	public static function notices() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$msg = isset( $_GET['legba_form_msg'] ) ? sanitize_key( wp_unslash( $_GET['legba_form_msg'] ) ) : '';
		// phpcs:enable
		$texts = array(
			'deleted'    => __( 'Form deleted.', 'legba-form' ),
			'duplicated' => __( 'Form duplicated.', 'legba-form' ),
			'imported'   => __( 'Form imported.', 'legba-form' ),
			'badimport'  => __( 'This file is not a Legba Form export.', 'legba-form' ),
			'toggled'    => __( 'Form status changed.', 'legba-form' ),
		);
		if ( isset( $texts[ $msg ] ) ) {
			echo '<div class="notice notice-' . ( 'badimport' === $msg ? 'error' : 'success' ) . ' is-dismissible"><p>' . esc_html( $texts[ $msg ] ) . '</p></div>';
		}
	}

	/**
	 * Template gallery.
	 */
	public static function render_new() {
		if ( ! current_user_can( Settings::capability() ) ) {
			return;
		}
		self::header( __( 'New form', 'legba-form' ), __( 'Choose a template. You can change everything afterwards.', 'legba-form' ) );
		echo '<div class="lgf-templates">';
		foreach ( Templates::all() as $key => $t ) {
			$count = count(
				array_filter(
					$t[4]['fields'],
					static function ( $f ) {
						return 'page' !== $f['type'];
					}
				)
			);
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="lgf-template' . ( 'blank' === $key ? ' is-blank' : '' ) . '"><input type="hidden" name="action" value="legba_form_new"><input type="hidden" name="template" value="' . esc_attr( $key ) . '">';
			wp_nonce_field( 'legba_form_new' );
			echo '<span class="lgf-template__icon dashicons dashicons-' . esc_attr( $t[2] ) . '" aria-hidden="true"></span><h2>' . esc_html( $t[0] ) . '</h2><p>' . esc_html( $t[1] ) . '</p>';
			if ( 'blank' !== $key ) {
				/* translators: %d: number of fields. */
				echo '<span class="lgf-template__count">' . esc_html( sprintf( _n( '%d field', '%d fields', $count, 'legba-form' ), $count ) ) . '</span>';
			}
			if ( ! empty( $t[5] ) ) {
				echo '<a class="lgf-template__delete" data-lgf-confirm href="' . esc_url( $t[5] ) . '">' . esc_html__( 'Delete this template', 'legba-form' ) . '</a>';
			}
			echo '<button class="button button-primary">' . esc_html( 'blank' === $key ? __( 'Start', 'legba-form' ) : __( 'Use this template', 'legba-form' ) ) . '</button></form>';
		}
		echo '</div></div>';
	}

	/**
	 * Creates a form from a template.
	 */
	public static function handle_new() {
		check_admin_referer( 'legba_form_new' );
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-form' ), 403 );
		}
		$key  = isset( $_POST['template'] ) ? sanitize_key( wp_unslash( $_POST['template'] ) ) : 'blank';
		$form = Templates::form( $key );
		$id   = $form ? Forms::save( 0, $form ) : 0;
		wp_safe_redirect( $id ? admin_url( 'admin.php?page=' . Builder::PAGE . '&form=' . $id ) : admin_url( 'admin.php?page=lgf-new' ) );
		exit;
	}

	/**
	 * Duplicate, export, activate/deactivate, delete.
	 */
	public static function handle_action() {
		$id = isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0;
		check_admin_referer( 'legba_form_form_' . $id );
		if ( ! current_user_can( Settings::capability() ) || ! Forms::get( $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-form' ), 403 );
		}
		$do   = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$back = admin_url( 'admin.php?page=' . self::PAGE );
		switch ( $do ) {
			case 'duplicate':
				Forms::duplicate( $id );
				$back = add_query_arg( 'legba_form_msg', 'duplicated', $back );
				break;
			case 'export':
				nocache_headers();
				header( 'Content-Type: application/json; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( 'legba-form-' . get_post_field( 'post_name', $id ) . '.json' ) . '"' );
				echo Forms::export( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
				exit;
			case 'toggle':
				wp_update_post(
					array(
						'ID'          => $id,
						'post_status' => 'publish' === get_post_status( $id ) ? 'draft' : 'publish',
					)
				);
				$back = add_query_arg( 'legba_form_msg', 'toggled', $back );
				break;
			case 'delete':
				$ids = wp_list_pluck(
					Entries::query(
						$id,
						array(
							'status'   => Entries::STATUSES,
							'per_page' => 5000,
						)
					),
					'id'
				);
				Entries::delete( $ids );
				Stats::forget( $id );
				wp_delete_post( $id, true );
				$back = add_query_arg( 'legba_form_msg', 'deleted', $back );
				break;
		}
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Imports a JSON export.
	 */
	public static function handle_import() {
		check_admin_referer( 'legba_form_import' );
		if ( ! current_user_can( Settings::capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-form' ), 403 );
		}
		$tmp = isset( $_FILES['legba_form_json']['tmp_name'] ) ? sanitize_text_field( $_FILES['legba_form_json']['tmp_name'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$id  = 0;
		if ( '' !== $tmp && is_uploaded_file( $tmp ) && filesize( $tmp ) < 2097152 ) {
			$id = Forms::import( (string) file_get_contents( $tmp ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- uploaded JSON.
		}
		wp_safe_redirect( add_query_arg( 'legba_form_msg', $id ? 'imported' : 'badimport', admin_url( 'admin.php?page=' . self::PAGE ) ) );
		exit;
	}
}
