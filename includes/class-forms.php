<?php
/**
 * Forms: storage (private post type + one meta holding fields and settings), defaults,
 * cleaning, duplication and import/export.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Forms.
 */
class Forms {

	const POST_TYPE = 'legba_form_form';
	const META      = '_legba_form_form';

	/**
	 * Per-request cache.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the private post type.
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Forms', 'legba-form' ),
					'singular_name' => __( 'Form', 'legba-form' ),
				),
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'capability_type' => 'page',
				'map_meta_cap'    => true,
				'supports'        => array( 'title' ),
			)
		);
	}

	/**
	 * Default form settings.
	 *
	 * @return array
	 */
	public static function default_settings() {
		$settings = array(
			'description'    => '',
			'show_title'     => false,
			'submit_label'   => __( 'Send', 'legba-form' ),
			'confirmation'   => array(
				'type'    => 'message',
				'message' => __( 'Thank you! Your answers have been received.', 'legba-form' ),
				'url'     => '',
				'page'    => 0,
				'hide'    => true,
			),
			'notifications'  => array(
				array(
					'enabled'   => true,
					'name'      => __( 'Admin notification', 'legba-form' ),
					'to'        => '{admin_email}',
					'subject'   => __( 'New entry: {form_title}', 'legba-form' ),
					'message'   => '{all_fields}',
					'reply_to'  => '',
					'from_name' => '',
					'files'     => true,
					'logic'     => array(),
				),
			),
			'progress'       => 'bar',
			'label_position' => 'top',
			'theme'          => '',
			'max_width'      => 720,
			'limit_entries'  => 0,
			'start'          => '',
			'end'            => '',
			'closed_message' => __( 'This form is closed.', 'legba-form' ),
			'login_required' => false,
			'login_message'  => __( 'Please log in to fill this form.', 'legba-form' ),
			'one_per'        => 'none',
			'store_entries'  => true,
			'retention_days' => 0,
			'scroll_to_top'  => true,
			'allow_files'    => true,
		);
		/**
		 * Filters the default settings of new forms.
		 *
		 * @param array $settings Settings.
		 */
		return (array) apply_filters( 'legba_form_default_form_settings', $settings );
	}

	/**
	 * Cleans form settings coming from the builder.
	 *
	 * @param array $in Raw.
	 * @return array
	 */
	public static function clean_settings( array $in ) {
		$d    = self::default_settings();
		$text = static function ( $key, $max = 250 ) use ( $in, $d ) {
			return isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ? mb_substr( sanitize_text_field( (string) $in[ $key ] ), 0, $max ) : ( isset( $d[ $key ] ) ? $d[ $key ] : '' );
		};
		$c    = isset( $in['confirmation'] ) && is_array( $in['confirmation'] ) ? $in['confirmation'] : array();
		$out  = array(
			'description'    => wp_kses( isset( $in['description'] ) && is_scalar( $in['description'] ) ? mb_substr( (string) $in['description'], 0, 3000 ) : '', Fields::allowed_html() ),
			'show_title'     => ! empty( $in['show_title'] ),
			'submit_label'   => '' !== $text( 'submit_label', 80 ) ? $text( 'submit_label', 80 ) : $d['submit_label'],
			'confirmation'   => array(
				'type'    => isset( $c['type'] ) && in_array( $c['type'], array( 'message', 'redirect', 'page' ), true ) ? $c['type'] : 'message',
				'message' => wp_kses( isset( $c['message'] ) && is_scalar( $c['message'] ) ? mb_substr( (string) $c['message'], 0, 5000 ) : '', Fields::allowed_html() ),
				'url'     => isset( $c['url'] ) && is_scalar( $c['url'] ) ? esc_url_raw( (string) $c['url'], array( 'http', 'https' ) ) : '',
				'page'    => isset( $c['page'] ) ? absint( $c['page'] ) : 0,
				'hide'    => ! isset( $c['hide'] ) || ! empty( $c['hide'] ),
			),
			'notifications'  => array(),
			'progress'       => isset( $in['progress'] ) && in_array( $in['progress'], array( 'bar', 'steps', 'none' ), true ) ? $in['progress'] : 'bar',
			'label_position' => isset( $in['label_position'] ) && in_array( $in['label_position'], array( 'top', 'floating', 'left' ), true ) ? $in['label_position'] : 'top',
			'theme'          => isset( $in['theme'] ) && in_array( $in['theme'], array( '', 'modern', 'minimal', 'rounded', 'classic' ), true ) ? $in['theme'] : '',
			'max_width'      => isset( $in['max_width'] ) ? max( 0, min( 2000, (int) $in['max_width'] ) ) : 720,
			'limit_entries'  => isset( $in['limit_entries'] ) ? max( 0, (int) $in['limit_entries'] ) : 0,
			'start'          => isset( $in['start'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', (string) $in['start'] ) ? (string) $in['start'] : '',
			'end'            => isset( $in['end'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', (string) $in['end'] ) ? (string) $in['end'] : '',
			'closed_message' => $text( 'closed_message', 1000 ),
			'login_required' => ! empty( $in['login_required'] ),
			'login_message'  => $text( 'login_message', 1000 ),
			'one_per'        => isset( $in['one_per'] ) && in_array( $in['one_per'], array( 'none', 'user', 'email' ), true ) ? $in['one_per'] : 'none',
			'store_entries'  => ! isset( $in['store_entries'] ) || ! empty( $in['store_entries'] ),
			'retention_days' => isset( $in['retention_days'] ) ? max( 0, min( 3650, (int) $in['retention_days'] ) ) : 0,
			'scroll_to_top'  => ! isset( $in['scroll_to_top'] ) || ! empty( $in['scroll_to_top'] ),
			'allow_files'    => ! isset( $in['allow_files'] ) || ! empty( $in['allow_files'] ),
		);
		foreach ( isset( $in['notifications'] ) && is_array( $in['notifications'] ) ? array_slice( $in['notifications'], 0, 20 ) : array() as $n ) {
			if ( ! is_array( $n ) ) {
				continue;
			}
			$nt                     = static function ( $key, $max = 500 ) use ( $n ) {
				return isset( $n[ $key ] ) && is_scalar( $n[ $key ] ) ? mb_substr( sanitize_text_field( (string) $n[ $key ] ), 0, $max ) : '';
			};
			$out['notifications'][] = array(
				'enabled'   => ! empty( $n['enabled'] ),
				'name'      => $nt( 'name', 100 ),
				'to'        => $nt( 'to' ),
				'subject'   => $nt( 'subject' ),
				'message'   => wp_kses_post( isset( $n['message'] ) && is_scalar( $n['message'] ) ? mb_substr( (string) $n['message'], 0, 20000 ) : '' ),
				'reply_to'  => $nt( 'reply_to', 200 ),
				'from_name' => $nt( 'from_name', 100 ),
				'files'     => ! empty( $n['files'] ),
				'logic'     => Logic::clean( isset( $n['logic'] ) && is_array( $n['logic'] ) ? $n['logic'] : array() ),
			);
		}
		/**
		 * Filters cleaned form settings (add-ons clean their own keys here).
		 *
		 * @param array $out Clean settings.
		 * @param array $in  Raw settings.
		 */
		return (array) apply_filters( 'legba_form_clean_form_settings', $out, $in );
	}

	/**
	 * Cleans a full form payload {title, fields, settings}.
	 *
	 * @param array $in Raw.
	 * @return array
	 */
	public static function clean( array $in ) {
		$keys   = array();
		$fields = array();
		$ids    = array();
		foreach ( isset( $in['fields'] ) && is_array( $in['fields'] ) ? array_slice( $in['fields'], 0, 300 ) : array() as $f ) {
			if ( ! is_array( $f ) ) {
				continue;
			}
			$clean = Fields::clean_definition( $f, $keys );
			if ( $clean && ! isset( $ids[ $clean['id'] ] ) ) {
				$ids[ $clean['id'] ] = true;
				$fields[]            = $clean;
			}
		}
		return array(
			'title'    => isset( $in['title'] ) && is_scalar( $in['title'] ) && '' !== trim( (string) $in['title'] ) ? mb_substr( sanitize_text_field( (string) $in['title'] ), 0, 200 ) : __( 'Untitled form', 'legba-form' ),
			'fields'   => $fields,
			'settings' => self::clean_settings( isset( $in['settings'] ) && is_array( $in['settings'] ) ? $in['settings'] : array() ),
		);
	}

	/**
	 * Loads a form.
	 *
	 * @param int $id Form ID.
	 * @return array|null {id, title, status, fields, settings}
	 */
	public static function get( $id ) {
		$id = (int) $id;
		if ( isset( self::$cache[ $id ] ) ) {
			return self::$cache[ $id ];
		}
		$post = get_post( $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		$data               = get_post_meta( $id, self::META, true );
		$data               = is_array( $data ) ? $data : array();
		$form               = array(
			'id'       => $id,
			'title'    => $post->post_title,
			'status'   => $post->post_status,
			'fields'   => isset( $data['fields'] ) && is_array( $data['fields'] ) ? $data['fields'] : array(),
			'settings' => array_merge( self::default_settings(), isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array() ),
		);
		self::$cache[ $id ] = $form;
		return $form;
	}

	/**
	 * Form as used on the front end and when processing a submission: add-ons fill dynamic
	 * choices, remaining places… here. Never saved.
	 *
	 * @param array|null $form Form.
	 * @return array|null
	 */
	public static function runtime( $form ) {
		if ( ! $form ) {
			return $form;
		}
		/**
		 * Filters a form just before it is displayed or a submission is processed.
		 *
		 * @param array $form Form.
		 */
		return (array) apply_filters( 'legba_form_runtime_form', $form );
	}

	/**
	 * Saves a cleaned form (creates it when $id is 0).
	 *
	 * @param int   $id   Form ID or 0.
	 * @param array $form Clean form {title, fields, settings}.
	 * @return int Form ID (0 on failure).
	 */
	public static function save( $id, array $form ) {
		$args = array(
			'post_type'   => self::POST_TYPE,
			'post_title'  => $form['title'],
			'post_status' => isset( $form['status'] ) && in_array( $form['status'], array( 'publish', 'draft' ), true ) ? $form['status'] : ( $id && 'draft' === get_post_status( $id ) ? 'draft' : 'publish' ),
		);
		if ( $id ) {
			$args['ID'] = (int) $id;
			$id         = wp_update_post( $args, true );
		} else {
			$id = wp_insert_post( $args, true );
		}
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		update_post_meta(
			$id,
			self::META,
			array(
				'fields'   => $form['fields'],
				'settings' => $form['settings'],
				'version'  => LEGBA_FORM_VERSION,
			)
		);
		unset( self::$cache[ (int) $id ] );
		return (int) $id;
	}

	/**
	 * All forms.
	 *
	 * @return \WP_Post[]
	 */
	public static function all() {
		return get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- forms are few; one query.
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
	}

	/**
	 * Duplicates a form.
	 *
	 * @param int $id Form ID.
	 * @return int New ID.
	 */
	public static function duplicate( $id ) {
		$form = self::get( $id );
		if ( ! $form ) {
			return 0;
		}
		/* translators: %s: form title. */
		$form['title'] = sprintf( __( '%s (copy)', 'legba-form' ), $form['title'] );
		return self::save( 0, $form );
	}

	/**
	 * Portable JSON of a form.
	 *
	 * @param int $id Form ID.
	 * @return string
	 */
	public static function export( $id ) {
		$form = self::get( $id );
		if ( ! $form ) {
			return '';
		}
		return (string) wp_json_encode(
			array(
				'legba_form' => LEGBA_FORM_VERSION,
				'title'      => $form['title'],
				'fields'     => $form['fields'],
				'settings'   => $form['settings'],
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
	}

	/**
	 * Imports a form from exported JSON.
	 *
	 * @param string $json JSON.
	 * @return int New ID (0 when the file is not a Legba Form export).
	 */
	public static function import( $json ) {
		$data = json_decode( (string) $json, true );
		if ( ! is_array( $data ) || empty( $data['legba_form'] ) || empty( $data['fields'] ) ) {
			return 0;
		}
		return self::save( 0, self::clean( $data ) );
	}

	/**
	 * Fields of a form that store values (visible or not).
	 *
	 * @param array $form Form.
	 * @return array
	 */
	public static function input_fields( array $form ) {
		return array_values(
			array_filter(
				$form['fields'],
				static function ( $f ) {
					return Fields::is_input( $f['type'] );
				}
			)
		);
	}

	/**
	 * Whether the form accepts submissions now; returns '' or the reason message.
	 *
	 * @param array    $form  Form.
	 * @param int|null $now   Timestamp.
	 * @param int|null $count Entries so far.
	 * @return string
	 */
	public static function closed_reason( array $form, $now = null, $count = null ) {
		$s   = $form['settings'];
		$now = null === $now ? time() : (int) $now;
		$tz  = wp_timezone();
		if ( '' !== $s['start'] ) {
			$start = \DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $s['start'], $tz );
			if ( $start && $start->getTimestamp() > $now ) {
				return $s['closed_message'];
			}
		}
		if ( '' !== $s['end'] ) {
			$end = \DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $s['end'], $tz );
			if ( $end && $end->getTimestamp() <= $now ) {
				return $s['closed_message'];
			}
		}
		if ( $s['limit_entries'] > 0 ) {
			$count = null === $count ? Entries::count( $form['id'], array( 'unread', 'read', 'starred' ) ) : (int) $count;
			if ( $count >= $s['limit_entries'] ) {
				return $s['closed_message'];
			}
		}
		return '';
	}
}
