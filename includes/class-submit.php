<?php
/**
 * Submission pipeline shared by the REST endpoint (AJAX) and the no-JavaScript fallback:
 * checks, conditional visibility, validation, files, spam, storage, emails, confirmation.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Submit.
 */
class Submit {

	const NS = 'legba-form/v1';

	/**
	 * Nonce action of a public submission.
	 */
	const NONCE = 'legba_form_submit';

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_post_legba_form_submit', array( __CLASS__, 'handle_post' ) );
		add_action( 'admin_post_nopriv_legba_form_submit', array( __CLASS__, 'handle_post' ) );
	}

	/**
	 * REST routes.
	 */
	public static function routes() {
		register_rest_route(
			self::NS,
			'/submit',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_submit' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/nonce',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_nonce' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/view',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_view' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'form' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'kind' => array(
						'type' => 'string',
						'enum' => array( 'view', 'start' ),
					),
				),
			)
		);
	}

	/**
	 * Counts a view or a start (first interaction) for the conversion statistics.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response
	 */
	public static function rest_view( \WP_REST_Request $r ) {
		$id   = absint( $r->get_param( 'form' ) );
		$form = Forms::get( $id );
		if ( $form && 'publish' === $form['status'] ) {
			Stats::hit( $id, 'start' === $r->get_param( 'kind' ) ? 'starts' : 'views' );
		}
		return new \WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * A fresh nonce for a form shown from a cached page (the one printed in the page may be too old).
	 *
	 * @return \WP_REST_Response
	 */
	public static function rest_nonce() {
		$res = new \WP_REST_Response( array( 'nonce' => wp_create_nonce( self::NONCE ) ) );
		$res->header( 'Cache-Control', 'no-store, max-age=0' );
		return $res;
	}

	/**
	 * Whether the request carries the nonce printed in the form.
	 *
	 * @return bool
	 */
	private static function nonce_ok() {
		$nonce = isset( $_POST['legba_form_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['legba_form_nonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Failure sent when the nonce is missing or too old.
	 *
	 * @return array
	 */
	private static function nonce_failed() {
		$res         = self::fail( __( 'This page has been open for too long. Reload it and send the form again.', 'legba-form' ) );
		$res['code'] = 'nonce';
		return $res;
	}

	/**
	 * Raw answers from the request, unslashed and sanitized as text (each field then applies
	 * its own stricter rule).
	 *
	 * @return array
	 */
	private static function raw_answers() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked by nonce_ok() before this is called.
		if ( ! isset( $_POST['lgf'] ) || ! is_array( $_POST['lgf'] ) ) {
			return array();
		}
		return map_deep( wp_unslash( $_POST['lgf'] ), 'sanitize_textarea_field' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by map_deep().
		// phpcs:enable
	}

	/**
	 * Request scalar.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function post( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- see raw_answers().
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * REST submission.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response
	 */
	public static function rest_submit( \WP_REST_Request $r ) {
		unset( $r );
		if ( ! self::nonce_ok() ) {
			return new \WP_REST_Response( self::nonce_failed(), 403 );
		}
		$res = self::process( absint( self::post( 'legba_form_form' ) ), self::raw_answers() );
		return new \WP_REST_Response( $res, $res['ok'] ? 200 : 422 );
	}

	/**
	 * No-JavaScript submission: redirects back with the result.
	 */
	public static function handle_post() {
		$form_id = absint( self::post( 'legba_form_form' ) );
		$res     = self::nonce_ok() ? self::process( $form_id, self::raw_answers() ) : self::nonce_failed();
		$back    = esc_url_raw( self::post( 'legba_form_page' ) );
		$back    = '' !== $back && wp_validate_redirect( $back, '' ) ? $back : home_url( '/' );
		if ( $res['ok'] ) {
			if ( ! empty( $res['redirect'] ) ) {
				wp_safe_redirect( $res['redirect'] );
				exit;
			}
			$args = array( 'legba_form_done' => $form_id );
			if ( ! empty( $res['entry_id'] ) ) {
				$entry = Entries::find( $res['entry_id'] );
				if ( $entry ) {
					$args['legba_form_e'] = (int) $entry->id;
					$args['legba_form_k'] = self::link_key( $entry );
				}
			}
			wp_safe_redirect( add_query_arg( $args, $back ) );
			exit;
		}
		$items = $res['errors'] ? '<ul><li>' . implode( '</li><li>', array_map( 'esc_html', array_values( $res['errors'] ) ) ) . '</li></ul>' : '';
		wp_die( '<p>' . esc_html( $res['message'] ) . '</p>' . $items . '<p><a href="' . esc_url( $back ) . '">' . esc_html__( 'Back to the form', 'legba-form' ) . '</a></p>', esc_html__( 'Form', 'legba-form' ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	/**
	 * Secret key of a confirmation link.
	 *
	 * @param object $entry Entry.
	 * @return string
	 */
	public static function link_key( $entry ) {
		return substr( wp_hash( 'lgf-done|' . (int) $entry->id . '|' . $entry->created_at ), 0, 16 );
	}

	/**
	 * Entry from a confirmation link.
	 *
	 * @param int    $id  Entry.
	 * @param string $key Key.
	 * @return object|null
	 */
	public static function entry_from_link( $id, $key ) {
		$entry = Entries::find( $id );
		return $entry && hash_equals( self::link_key( $entry ), (string) $key ) ? $entry : null;
	}

	/**
	 * Builds a failure result.
	 *
	 * @param string $message Message.
	 * @param array  $errors  Field errors (key => message).
	 * @return array
	 */
	private static function fail( $message, array $errors = array() ) {
		return array(
			'ok'      => false,
			'message' => $message,
			'errors'  => $errors,
		);
	}

	/**
	 * Processes a submission.
	 *
	 * @param int   $form_id Form ID.
	 * @param array $raw     Raw answers keyed by field key.
	 * @return array{ok: bool, message: string, errors: array, html?: string, redirect?: string, hide?: bool, entry_id?: int}
	 */
	public static function process( $form_id, array $raw ) {
		$form = Forms::runtime( Forms::get( $form_id ) );
		if ( ! $form || ( 'publish' !== $form['status'] && ! current_user_can( Settings::capability() ) ) ) {
			return self::fail( __( 'This form is not available.', 'legba-form' ) );
		}
		$s = $form['settings'];

		$closed = Forms::closed_reason( $form );
		if ( '' !== $closed ) {
			return self::fail( $closed );
		}
		if ( $s['login_required'] && ! is_user_logged_in() ) {
			return self::fail( $s['login_message'] );
		}

		// Robots: honeypot filled or posted faster than a person could. Pretend success.
		$age = Renderer::token_age( self::post( 'legba_form_t' ), time() );
		if ( ( Settings::get( 'honeypot' ) && '' !== self::post( 'legba_form_hp' ) ) || ( $age >= 0 && $age < (int) Settings::get( 'min_seconds' ) ) ) {
			return self::success( $form, null );
		}
		if ( $age < 0 || $age > 2 * DAY_IN_SECONDS ) {
			return self::fail( __( 'The page expired. Please reload it and try again.', 'legba-form' ) );
		}
		if ( Antispam::over_limit( $form['id'] ) ) {
			return self::fail( __( 'Too many submissions. Please try again later.', 'legba-form' ) );
		}
		/**
		 * Extra human check (add-ons: CAPTCHA services). Return an error message to refuse.
		 *
		 * @param string $error Error message ('' = accepted).
		 * @param array  $form  Form.
		 */
		$robot = (string) apply_filters( 'legba_form_human_check', '', $form );
		if ( '' !== $robot ) {
			return self::fail( $robot );
		}

		// Values, visibility, validation.
		$values = array();
		$by_id  = array();
		foreach ( $form['fields'] as $f ) {
			if ( Fields::is_input( $f['type'] ) ) {
				$values[ $f['key'] ] = Fields::value( $f, $raw );
				$by_id[ $f['id'] ]   = $values[ $f['key'] ];
			}
		}
		$visible = Logic::visible_ids( $form['fields'], $by_id );
		$errors  = array();
		$files   = array();
		$data    = array();
		foreach ( $form['fields'] as $f ) {
			if ( ! Fields::is_input( $f['type'] ) || ! in_array( $f['id'], $visible, true ) ) {
				continue;
			}
			if ( 'file' === $f['type'] ) {
				if ( ! Uploads::enabled( $s ) ) {
					continue; // Attachments are turned off: the field is not shown and files are ignored.
				}
				$list  = Uploads::from_request( 'legba_form_file_' . $f['key'] );
				$error = Uploads::check( $f, $list );
				if ( '' !== $error ) {
					$errors[ $f['key'] ] = $error;
				} elseif ( $list ) {
					$files[ $f['key'] ] = $list;
				}
				continue;
			}
			$error = Fields::validate( $f, $values[ $f['key'] ] );
			if ( '' !== $error ) {
				$errors[ $f['key'] ] = $error;
			}
			if ( ! Fields::is_empty( $values[ $f['key'] ] ) ) {
				$data[ $f['key'] ] = $values[ $f['key'] ];
			}
		}
		/**
		 * Filters validation errors (add-ons validate payments, calculations…).
		 *
		 * @param array $errors Field key => message.
		 * @param array $form   Form.
		 * @param array $data   Visible answers.
		 * @param array $raw    Raw answers.
		 */
		$errors = (array) apply_filters( 'legba_form_validate', $errors, $form, $data, $raw );
		if ( $errors ) {
			return self::fail( __( 'Please correct the highlighted fields.', 'legba-form' ), $errors );
		}

		$email = '';
		$name  = '';
		foreach ( $form['fields'] as $f ) {
			if ( '' === $email && 'email' === $f['type'] && ! empty( $data[ $f['key'] ] ) ) {
				$email = strtolower( $data[ $f['key'] ] );
			}
			if ( '' === $name && 'name' === $f['type'] && ! empty( $data[ $f['key'] ] ) ) {
				$name = Fields::display( $f, $data[ $f['key'] ] );
			}
		}
		if ( 'email' === $s['one_per'] && '' !== $email && Entries::exists_for( $form['id'], $email, 0 ) ) {
			return self::fail( __( 'This email address has already filled this form.', 'legba-form' ) );
		}
		if ( 'user' === $s['one_per'] && is_user_logged_in() && Entries::exists_for( $form['id'], '', get_current_user_id() ) ) {
			return self::fail( __( 'You have already filled this form. Thank you!', 'legba-form' ) );
		}

		$flat = array();
		foreach ( $data as $v ) {
			$flat[] = is_array( $v ) ? implode( ' ', array_filter( $v, 'is_scalar' ) ) : (string) $v;
		}
		$spam = Antispam::blocked( implode( "\n", $flat ), (string) Settings::get( 'blocklist' ) ) || Antispam::akismet_spam( $form, $data, $email, $name );

		foreach ( $files as $key => $list ) {
			$data[ $key ] = Uploads::store( $form['id'], $list );
		}

		$meta = array(
			'page'     => esc_url_raw( self::post( 'legba_form_page' ) ),
			'referer'  => wp_get_referer() ? esc_url_raw( wp_get_referer() ) : '',
			'agent'    => isset( $_SERVER['HTTP_USER_AGENT'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 200 ) : '',
			'duration' => max( 0, $age ),
		);
		if ( Settings::get( 'store_ip' ) ) {
			$meta['ip'] = Antispam::ip();
		}
		$extra = array(
			'email'   => $email,
			'user_id' => get_current_user_id(),
		);
		/**
		 * Filters an entry just before it is stored (add-ons add payment details).
		 *
		 * @param array $entry {data, meta, status, extra}.
		 * @param array $form  Form.
		 * @param array $raw   Raw answers.
		 */
		$prepared = (array) apply_filters(
			'legba_form_prepare_entry',
			array(
				'data'   => $data,
				'meta'   => $meta,
				'status' => $spam ? 'spam' : 'unread',
				'extra'  => $extra,
			),
			$form,
			$raw
		);

		$entry_id = 0;
		/**
		 * Filters the ID of an existing entry this submission completes (saved draft being
		 * resumed). 0 = new entry.
		 *
		 * @param int   $entry_id Entry ID.
		 * @param array $form     Form.
		 * @param array $raw      Raw answers.
		 */
		$resume = (int) apply_filters( 'legba_form_resume_entry', 0, $form, $raw );
		$old    = $resume ? Entries::find( $resume ) : null;
		if ( $old && (int) $old->form_id === (int) $form['id'] && 'partial' === $old->status ) {
			Entries::update(
				$resume,
				array_merge(
					array_intersect_key( $prepared['extra'], array_flip( array( 'email', 'amount', 'currency', 'pay_method', 'pay_status' ) ) ),
					array(
						'data'   => $prepared['data'],
						'meta'   => array_merge( $old->meta, $prepared['meta'] ),
						'status' => $prepared['status'],
						'token'  => '',
					)
				)
			);
			$entry_id = $resume;
		} elseif ( $s['store_entries'] || 'unread' !== $prepared['status'] ) {
			$entry_id = Entries::insert( $form['id'], $prepared['data'], $prepared['meta'], $prepared['status'], $prepared['extra'] );
		}
		$entry = $entry_id ? Entries::find( $entry_id ) : (object) array(
			'id'         => 0,
			'form_id'    => $form['id'],
			'status'     => $prepared['status'],
			'data'       => $prepared['data'],
			'meta'       => $prepared['meta'],
			'user_id'    => get_current_user_id(),
			'created_at' => current_time( 'mysql', true ),
			'email'      => $email,
		);
		Antispam::hit( $form['id'] );
		if ( 'spam' === $prepared['status'] ) {
			return self::success( $form, null );
		}
		Stats::hit( $form['id'], 'submits' );

		/**
		 * Filters a stored entry before emails: return a URL to send the person elsewhere first
		 * (online payment). Emails are then sent by the add-on once the payment is confirmed.
		 *
		 * @param string $redirect Redirect URL ('' = continue).
		 * @param object $entry    Entry.
		 * @param array  $form     Form.
		 */
		$redirect = (string) apply_filters( 'legba_form_after_save_redirect', '', $entry, $form );
		if ( '' !== $redirect ) {
			return array(
				'ok'       => true,
				'message'  => '',
				'errors'   => array(),
				'redirect' => $redirect,
				'entry_id' => $entry_id,
			);
		}
		/**
		 * Filters whether the emails and integrations wait (email confirmation of the person…).
		 * The add-on then sends them itself and fires legba_form_entry_created.
		 *
		 * @param bool   $defer Defer.
		 * @param object $entry Entry.
		 * @param array  $form  Form.
		 */
		if ( $entry_id && apply_filters( 'legba_form_defer_notifications', false, $entry, $form ) ) {
			return self::success( $form, $entry );
		}
		Mailer::notify( $form, $entry );
		/**
		 * Fires after a new entry is stored and emails are sent (webhooks, integrations).
		 *
		 * @param object $entry Entry.
		 * @param array  $form  Form.
		 */
		do_action( 'legba_form_entry_created', $entry, $form );
		return self::success( $form, $entry );
	}

	/**
	 * Success result with the confirmation.
	 *
	 * @param array       $form  Form.
	 * @param object|null $entry Entry (null for silent spam).
	 * @return array
	 */
	public static function success( array $form, $entry ) {
		$c   = $form['settings']['confirmation'];
		$res = array(
			'ok'       => true,
			'message'  => '',
			'errors'   => array(),
			'hide'     => (bool) $c['hide'],
			'entry_id' => $entry ? (int) $entry->id : 0,
		);
		if ( 'redirect' === $c['type'] && '' !== $c['url'] ) {
			$res['redirect'] = esc_url_raw( Merge_Tags::replace( $c['url'], $form, $entry ) );
		} elseif ( 'page' === $c['type'] && $c['page'] && 'publish' === get_post_status( $c['page'] ) ) {
			$res['redirect'] = (string) get_permalink( $c['page'] );
		} else {
			$res['html'] = self::confirmation_html( $form, $entry );
		}
		return $res;
	}

	/**
	 * Confirmation message HTML.
	 *
	 * @param array       $form  Form.
	 * @param object|null $entry Entry.
	 * @return string
	 */
	public static function confirmation_html( array $form, $entry ) {
		$msg  = '' !== trim( wp_strip_all_tags( $form['settings']['confirmation']['message'] ) ) ? $form['settings']['confirmation']['message'] : __( 'Thank you! Your answers have been received.', 'legba-form' );
		$html = '<div class="lgf-success"><span class="lgf-success__icon" aria-hidden="true"></span>' . wp_kses(
			wpautop( Merge_Tags::replace( $msg, $form, $entry, true ) ),
			array_merge(
				Fields::allowed_html(),
				array(
					'table' => array(
						'style'       => true,
						'role'        => true,
						'cellpadding' => true,
						'cellspacing' => true,
					),
					'tr'    => array(),
					'td'    => array( 'style' => true ),
				)
			)
		) . '</div>';
		/**
		 * Filters the confirmation shown after sending (quiz results…).
		 *
		 * @param string      $html  HTML.
		 * @param array       $form  Form.
		 * @param object|null $entry Entry.
		 */
		return (string) apply_filters( 'legba_form_confirmation_html', $html, $form, $entry );
	}
}
