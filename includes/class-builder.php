<?php
/**
 * Visual form builder: screen, data passed to builder.js (field types, property schema,
 * settings schema, merge tags, texts), REST save endpoint and the preview page.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Builder.
 */
class Builder {

	const PAGE = 'lgf-builder';

	/**
	 * Hooks.
	 */
	public static function hooks() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'template_redirect', array( __CLASS__, 'preview' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * Body class of the builder screen (full-height layout).
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, self::PAGE ) ) {
			$classes .= ' lgf-builder-screen';
		}
		return $classes;
	}

	/**
	 * Preview address of a form (team only).
	 *
	 * @param int $id Form.
	 * @return string
	 */
	public static function preview_url( $id ) {
		return add_query_arg( 'legba_form_preview', (int) $id, home_url( '/' ) );
	}

	/**
	 * REST route used by the builder to save.
	 */
	public static function routes() {
		register_rest_route(
			Submit::NS,
			'/forms/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_save' ),
				'permission_callback' => static function () {
					return current_user_can( Settings::capability() );
				},
				'args'                => array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Saves a form from the builder.
	 *
	 * @param \WP_REST_Request $r Request.
	 * @return \WP_REST_Response
	 */
	public static function rest_save( \WP_REST_Request $r ) {
		$id = absint( $r['id'] );
		if ( $id && ! Forms::get( $id ) ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'This form no longer exists.', 'legba-form' ),
				),
				404
			);
		}
		$body = $r->get_json_params();
		$body = is_array( $body ) ? $body : array();
		$form = Forms::clean( $body );
		if ( isset( $body['status'] ) && in_array( $body['status'], array( 'publish', 'draft' ), true ) ) {
			$form['status'] = $body['status'];
		}
		$new = Forms::save( $id, $form );
		if ( ! $new ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'The form could not be saved.', 'legba-form' ),
				),
				500
			);
		}
		$saved = Forms::get( $new );
		return new \WP_REST_Response(
			array(
				'ok'   => true,
				'form' => self::client_form( $saved ),
			)
		);
	}

	/**
	 * Form as sent to the builder.
	 *
	 * @param array $form Form.
	 * @return array
	 */
	private static function client_form( array $form ) {
		return array(
			'id'       => (int) $form['id'],
			'title'    => $form['title'],
			'status'   => $form['status'],
			'fields'   => array_values( $form['fields'] ),
			'settings' => $form['settings'],
		);
	}

	/**
	 * Field types grouped for the palette.
	 *
	 * @return array
	 */
	private static function palette() {
		$out = array();
		foreach ( Fields::types() as $key => $t ) {
			$out[] = array(
				'type'    => $key,
				'label'   => $t[0],
				'group'   => $t[1],
				'icon'    => $t[2],
				'input'   => (bool) $t[3],
				'options' => (bool) $t[4],
			);
		}
		return $out;
	}

	/**
	 * Locked Pro field types shown in the free version (with a "Pro" badge).
	 *
	 * @return array
	 */
	private static function pro_teasers() {
		if ( Plugin::is_pro() ) {
			return array();
		}
		return array(
			array( 'calculation', __( 'Calculation', 'legba-form' ), 'calculator' ),
			array( 'payment', __( 'Payment / total', 'legba-form' ), 'cart' ),
			array( 'signature', __( 'Signature', 'legba-form' ), 'edit' ),
			array( 'matrix', __( 'Matrix (Likert)', 'legba-form' ), 'grid-view' ),
			array( 'image_choice', __( 'Image choice', 'legba-form' ), 'format-image' ),
		);
	}

	/**
	 * Field property schema rendered by builder.js.
	 * Each item: key, label, control, tab (general|advanced), types ('*' or list), help, extra.
	 *
	 * @return array
	 */
	public static function field_props() {
		$text_like = array( 'text', 'textarea', 'email', 'phone', 'number', 'url' );
		$inputs    = array_keys(
			array_filter(
				Fields::types(),
				static function ( $t ) {
					return ! empty( $t[3] );
				}
			)
		);
		$visible   = array_values( array_diff( $inputs, array( 'hidden' ) ) );
		$choices   = array( 'select', 'radio', 'checkbox' );
		$props     = array(
			array( 'label', __( 'Label', 'legba-form' ), 'text', 'general', array_values( array_diff( array_keys( Fields::types() ), array( 'divider', 'page', 'heading' ) ) ) ),
			array( 'label', __( 'Title', 'legba-form' ), 'text', 'general', array( 'heading' ) ),
			array( 'label', __( 'Step title', 'legba-form' ), 'text', 'general', array( 'page' ), __( 'Shown above the step and in the step list.', 'legba-form' ) ),
			array( 'content', __( 'Subtitle', 'legba-form' ), 'textarea', 'general', array( 'heading' ) ),
			array( 'content', __( 'Content', 'legba-form' ), 'html', 'general', array( 'html' ), __( 'Allowed: links, bold, italic, lists, images.', 'legba-form' ) ),
			array( 'text', __( 'Consent text', 'legba-form' ), 'html', 'general', array( 'consent' ), __( 'For example: I accept the <a href="/privacy">privacy policy</a>.', 'legba-form' ) ),
			array( 'options', __( 'Choices', 'legba-form' ), 'options', 'general', $choices ),
			array( 'placeholder', __( 'Placeholder', 'legba-form' ), 'text', 'general', array_merge( $text_like, array( 'select' ) ) ),
			array( 'help', __( 'Help text', 'legba-form' ), 'text', 'general', $visible ),
			array( 'required', __( 'Required', 'legba-form' ), 'toggle', 'general', $visible ),
			array(
				'format',
				__( 'Name format', 'legba-form' ),
				'select',
				'general',
				array( 'name' ),
				'',
				array(
					'choices' => array(
						'first_last'        => __( 'First and last name', 'legba-form' ),
						'full'              => __( 'Full name (one box)', 'legba-form' ),
						'first_middle_last' => __( 'First, middle and last name', 'legba-form' ),
					),
				),
			),
			array(
				'format',
				__( 'Address format', 'legba-form' ),
				'select',
				'general',
				array( 'address' ),
				'',
				array(
					'choices' => array(
						'full'   => __( 'Full address', 'legba-form' ),
						'simple' => __( 'Street, city, postal code', 'legba-form' ),
					),
				),
			),
			array( 'country', __( 'Default country', 'legba-form' ), 'text', 'general', array( 'address' ) ),
			array(
				'layout',
				__( 'Layout of the choices', 'legba-form' ),
				'select',
				'general',
				array( 'radio', 'checkbox' ),
				'',
				array(
					'choices' => array(
						'stack'    => __( 'One per line', 'legba-form' ),
						'inline'   => __( 'Side by side', 'legba-form' ),
						'columns2' => __( '2 columns', 'legba-form' ),
						'columns3' => __( '3 columns', 'legba-form' ),
						'cards'    => __( 'Cards', 'legba-form' ),
					),
				),
			),
			array( 'other', __( '"Other" choice with a text box', 'legba-form' ), 'toggle', 'general', array( 'radio', 'checkbox' ) ),
			array( 'multiple', __( 'Allow several choices', 'legba-form' ), 'toggle', 'general', array( 'select' ) ),
			array( 'min_choices', __( 'Minimum choices', 'legba-form' ), 'number', 'general', array( 'checkbox' ) ),
			array( 'max_choices', __( 'Maximum choices', 'legba-form' ), 'number', 'general', array( 'checkbox' ) ),
			array( 'randomize', __( 'Shuffle the choices', 'legba-form' ), 'toggle', 'advanced', $choices ),
			array( 'rows', __( 'Height (lines)', 'legba-form' ), 'number', 'general', array( 'textarea' ) ),
			array( 'minlength', __( 'Minimum characters', 'legba-form' ), 'number', 'general', array( 'text', 'textarea' ) ),
			array( 'maxlength', __( 'Maximum characters', 'legba-form' ), 'number', 'general', array( 'text', 'textarea' ) ),
			array( 'counter', __( 'Show a character counter', 'legba-form' ), 'toggle', 'general', array( 'text', 'textarea' ), __( 'Needs a maximum.', 'legba-form' ) ),
			array(
				'mask',
				__( 'Input mask', 'legba-form' ),
				'select',
				'advanced',
				array( 'text' ),
				'',
				array(
					'choices' => array(
						''          => __( 'None', 'legba-form' ),
						'postal_ca' => __( 'Canadian postal code (A1A 1A1)', 'legba-form' ),
						'zip_us'    => __( 'US ZIP code', 'legba-form' ),
						'nas'       => __( 'Social insurance number (999 999 999)', 'legba-form' ),
						'custom'    => __( 'Custom', 'legba-form' ),
					),
				),
			),
			array( 'mask_custom', __( 'Custom mask', 'legba-form' ), 'text', 'advanced', array( 'text' ), __( '9 = digit, A = letter, * = any. Example: AA-9999', 'legba-form' ) ),
			array( 'pattern', __( 'Validation pattern (regular expression)', 'legba-form' ), 'text', 'advanced', array( 'text' ), __( 'Example: [A-Z]{3}[0-9]{4}', 'legba-form' ) ),
			array(
				'mask',
				__( 'Phone format', 'legba-form' ),
				'select',
				'general',
				array( 'phone' ),
				'',
				array(
					'choices' => array(
						'na'   => __( 'North America (514) 555-0123', 'legba-form' ),
						'intl' => __( 'International (+ country code)', 'legba-form' ),
						''     => __( 'Free', 'legba-form' ),
					),
				),
			),
			array( 'min', __( 'Minimum', 'legba-form' ), 'number', 'general', array( 'number', 'range' ) ),
			array( 'max', __( 'Maximum', 'legba-form' ), 'number', 'general', array( 'number', 'range' ) ),
			array( 'step', __( 'Step', 'legba-form' ), 'number', 'general', array( 'number', 'range' ) ),
			array( 'prefix', __( 'Prefix', 'legba-form' ), 'text', 'general', array( 'number', 'range' ), __( 'Example: $', 'legba-form' ) ),
			array( 'suffix', __( 'Suffix', 'legba-form' ), 'text', 'general', array( 'number', 'range' ), __( 'Example: kg', 'legba-form' ) ),
			array( 'date_min', __( 'Earliest date', 'legba-form' ), 'text', 'general', array( 'date' ), __( 'A date (2026-12-31), today, +7 days, -1 year…', 'legba-form' ) ),
			array( 'date_max', __( 'Latest date', 'legba-form' ), 'text', 'general', array( 'date' ), __( 'A date (2026-12-31), today, +7 days, -1 year…', 'legba-form' ) ),
			array( 'no_weekends', __( 'Weekdays only', 'legba-form' ), 'toggle', 'general', array( 'date' ) ),
			array( 'min', __( 'Earliest time', 'legba-form' ), 'time', 'general', array( 'time' ) ),
			array( 'max', __( 'Latest time', 'legba-form' ), 'time', 'general', array( 'time' ) ),
			array( 'step', __( 'Interval (minutes)', 'legba-form' ), 'number', 'general', array( 'time' ) ),
			array( 'accept', __( 'Allowed file types', 'legba-form' ), 'text', 'general', array( 'file' ), __( 'Extensions separated by commas: pdf, jpg, png, docx', 'legba-form' ) ),
			array( 'max_size', __( 'Maximum size per file (MB)', 'legba-form' ), 'number', 'general', array( 'file' ) ),
			array( 'max_files', __( 'Maximum number of files', 'legba-form' ), 'number', 'general', array( 'file' ) ),
			array( 'stars', __( 'Number of stars', 'legba-form' ), 'number', 'general', array( 'rating' ) ),
			array( 'low_label', __( 'Label under 0', 'legba-form' ), 'text', 'general', array( 'scale' ), __( 'Example: Not likely', 'legba-form' ) ),
			array( 'high_label', __( 'Label under 10', 'legba-form' ), 'text', 'general', array( 'scale' ), __( 'Example: Very likely', 'legba-form' ) ),
			array(
				'level',
				__( 'Size', 'legba-form' ),
				'select',
				'general',
				array( 'heading' ),
				'',
				array(
					'choices' => array(
						'h2' => __( 'Large', 'legba-form' ),
						'h3' => __( 'Medium', 'legba-form' ),
						'h4' => __( 'Small', 'legba-form' ),
					),
				),
			),
			array( 'next_label', __( '"Next" button of the previous step', 'legba-form' ), 'text', 'general', array( 'page' ) ),
			array( 'prev_label', __( '"Back" button of this step', 'legba-form' ), 'text', 'general', array( 'page' ) ),
			array( 'default', __( 'Default value', 'legba-form' ), 'text', 'advanced', array_values( array_diff( $inputs, array( 'file', 'consent', 'checkbox', 'name', 'address' ) ) ), __( 'Dynamic values: {get:param} (from the address), {user:email}, {user:first_name}, {date}, {page_title}', 'legba-form' ) ),
			array( 'width', __( 'Width', 'legba-form' ), 'width', 'advanced', array_values( array_diff( array_keys( Fields::types() ), array( 'hidden', 'page' ) ) ) ),
			array( 'hide_label', __( 'Hide the label (still read by screen readers)', 'legba-form' ), 'toggle', 'advanced', $visible ),
			array( 'admin_label', __( 'Short name for entries and exports', 'legba-form' ), 'text', 'advanced', $inputs ),
			array( 'error', __( 'Custom error message', 'legba-form' ), 'text', 'advanced', $visible ),
			array( 'key', __( 'Field key', 'legba-form' ), 'key', 'advanced', $inputs, __( 'Used in merge tags {field:key} and integrations. Letters, digits and _ only.', 'legba-form' ) ),
			array( 'css', __( 'CSS classes', 'legba-form' ), 'text', 'advanced', array_values( array_diff( array_keys( Fields::types() ), array( 'hidden', 'page' ) ) ) ),
		);
		$out       = array();
		foreach ( $props as $p ) {
			$out[] = array(
				'key'     => $p[0],
				'label'   => $p[1],
				'control' => $p[2],
				'tab'     => $p[3],
				'types'   => $p[4],
				'help'    => isset( $p[5] ) ? $p[5] : '',
				'extra'   => isset( $p[6] ) ? $p[6] : new \stdClass(),
			);
		}
		/**
		 * Filters the property controls of the builder (add-ons add theirs).
		 *
		 * @param array $out Property schema.
		 */
		return (array) apply_filters( 'legba_form_builder_field_props', $out );
	}

	/**
	 * Default definition of a new field of each type (labels, starter choices).
	 *
	 * @return array
	 */
	private static function defaults() {
		$opts = array(
			array(
				'label' => __( 'First choice', 'legba-form' ),
				'value' => __( 'First choice', 'legba-form' ),
			),
			array(
				'label' => __( 'Second choice', 'legba-form' ),
				'value' => __( 'Second choice', 'legba-form' ),
			),
			array(
				'label' => __( 'Third choice', 'legba-form' ),
				'value' => __( 'Third choice', 'legba-form' ),
			),
		);
		$out  = array(
			'select'   => array( 'options' => $opts ),
			'radio'    => array( 'options' => $opts ),
			'checkbox' => array( 'options' => $opts ),
			'consent'  => array(
				'label'    => __( 'Consent', 'legba-form' ),
				'text'     => __( 'I agree that my answers are stored to process my request.', 'legba-form' ),
				'required' => true,
			),
			'heading'  => array( 'label' => __( 'Section title', 'legba-form' ) ),
			'html'     => array( 'content' => __( 'Write your text here.', 'legba-form' ) ),
			'page'     => array( 'label' => __( 'Next step', 'legba-form' ) ),
			'rating'   => array( 'stars' => 5 ),
			'range'    => array(
				'min'  => 0,
				'max'  => 100,
				'step' => 1,
			),
			'file'     => array(
				'accept'    => 'pdf,jpg,jpeg,png,doc,docx',
				'max_size'  => 5,
				'max_files' => 1,
			),
			'textarea' => array( 'rows' => 4 ),
			'phone'    => array( 'mask' => 'na' ),
			'name'     => array( 'format' => 'first_last' ),
			'address'  => array( 'format' => 'full' ),
			'scale'    => array(
				'low_label'  => __( 'Not at all', 'legba-form' ),
				'high_label' => __( 'Absolutely', 'legba-form' ),
			),
		);
		/**
		 * Filters the starting definition of new fields.
		 *
		 * @param array $out type => partial definition.
		 */
		return (array) apply_filters( 'legba_form_builder_field_defaults', $out );
	}

	/**
	 * Form settings schema rendered in the "Settings" tab.
	 * Section: {title, icon, fields: [{key, label, control, help, extra}]}; keys may be dotted
	 * (confirmation.type).
	 *
	 * @return array
	 */
	public static function settings_schema() {
		$f     = static function ( $key, $label, $control, $help = '', $extra = array() ) {
			return array(
				'key'     => $key,
				'label'   => $label,
				'control' => $control,
				'help'    => $help,
				'extra'   => $extra ? $extra : new \stdClass(),
			);
		};
		$pages = array( '0' => __( '— Choose a page —', 'legba-form' ) );
		foreach ( get_pages( array( 'number' => 300 ) ) as $p ) {
			$pages[ (string) $p->ID ] = $p->post_title;
		}
		$schema = array(
			'general'      => array(
				'title'  => __( 'General', 'legba-form' ),
				'icon'   => 'admin-generic',
				'fields' => array(
					$f( 'description', __( 'Introduction above the form', 'legba-form' ), 'html' ),
					$f( 'show_title', __( 'Show the form title', 'legba-form' ), 'toggle' ),
					$f( 'submit_label', __( 'Submit button text', 'legba-form' ), 'text' ),
					$f( 'scroll_to_top', __( 'Scroll to the top of the form when the step changes', 'legba-form' ), 'toggle' ),
				),
			),
			'design'       => array(
				'title'  => __( 'Design', 'legba-form' ),
				'icon'   => 'art',
				'fields' => array(
					$f(
						'theme',
						__( 'Style', 'legba-form' ),
						'cards',
						__( 'Colors, font and buttons are set for all forms in Legba Form → Settings.', 'legba-form' ),
						array(
							'choices' => array(
								''        => __( 'Site default', 'legba-form' ),
								'modern'  => __( 'Modern', 'legba-form' ),
								'minimal' => __( 'Minimal', 'legba-form' ),
								'rounded' => __( 'Rounded', 'legba-form' ),
								'classic' => __( 'Classic', 'legba-form' ),
							),
						)
					),
					$f(
						'label_position',
						__( 'Labels', 'legba-form' ),
						'select',
						'',
						array(
							'choices' => array(
								'top'      => __( 'Above the fields', 'legba-form' ),
								'floating' => __( 'Floating inside the fields', 'legba-form' ),
								'left'     => __( 'Left of the fields', 'legba-form' ),
							),
						)
					),
					$f(
						'progress',
						__( 'Progress of multi-step forms', 'legba-form' ),
						'select',
						'',
						array(
							'choices' => array(
								'bar'   => __( 'Progress bar', 'legba-form' ),
								'steps' => __( 'Numbered steps', 'legba-form' ),
								'none'  => __( 'Hidden', 'legba-form' ),
							),
						)
					),
					$f( 'max_width', __( 'Maximum width (px, 0 = full width)', 'legba-form' ), 'number' ),
				),
			),
			'restrictions' => array(
				'title'  => __( 'Restrictions', 'legba-form' ),
				'icon'   => 'lock',
				'fields' => array(
					$f( 'limit_entries', __( 'Maximum number of entries (0 = no limit)', 'legba-form' ), 'number' ),
					$f( 'start', __( 'Opens on', 'legba-form' ), 'datetime' ),
					$f( 'end', __( 'Closes on', 'legba-form' ), 'datetime' ),
					$f( 'closed_message', __( 'Message when the form is closed', 'legba-form' ), 'text' ),
					$f( 'login_required', __( 'Only for logged-in users', 'legba-form' ), 'toggle' ),
					$f( 'allow_files', __( 'Allow attachments in this form', 'legba-form' ), 'toggle', Settings::get( 'uploads_enabled' ) ? __( 'Off: the "File upload" fields of this form are hidden and files are refused.', 'legba-form' ) : __( 'Attachments are turned off for the whole site in Legba Form → Settings → Attachments.', 'legba-form' ) ),
					$f( 'login_message', __( 'Message for visitors who are not logged in', 'legba-form' ), 'text' ),
					$f(
						'one_per',
						__( 'One entry per', 'legba-form' ),
						'select',
						'',
						array(
							'choices' => array(
								'none'  => __( 'No limit', 'legba-form' ),
								'email' => __( 'Email address', 'legba-form' ),
								'user'  => __( 'Logged-in user', 'legba-form' ),
							),
						)
					),
				),
			),
			'privacy'      => array(
				'title'  => __( 'Privacy', 'legba-form' ),
				'icon'   => 'shield',
				'fields' => array(
					$f( 'store_entries', __( 'Keep entries in WordPress', 'legba-form' ), 'toggle', __( 'Off: answers are only sent by email.', 'legba-form' ) ),
					$f( 'retention_days', __( 'Delete entries after (days, 0 = site default)', 'legba-form' ), 'number' ),
				),
			),
			'confirmation' => array(
				'title'  => __( 'Confirmation', 'legba-form' ),
				'icon'   => 'yes-alt',
				'fields' => array(
					$f(
						'confirmation.type',
						__( 'After sending', 'legba-form' ),
						'select',
						'',
						array(
							'choices' => array(
								'message'  => __( 'Show a message', 'legba-form' ),
								'page'     => __( 'Go to a page of the site', 'legba-form' ),
								'redirect' => __( 'Go to an address', 'legba-form' ),
							),
						)
					),
					$f( 'confirmation.message', __( 'Message', 'legba-form' ), 'merge', '', array( 'show' => 'confirmation.type=message' ) ),
					$f( 'confirmation.hide', __( 'Hide the form after sending', 'legba-form' ), 'toggle', '', array( 'show' => 'confirmation.type=message' ) ),
					$f(
						'confirmation.page',
						__( 'Page', 'legba-form' ),
						'select',
						'',
						array(
							'choices' => $pages,
							'show'    => 'confirmation.type=page',
						)
					),
					$f( 'confirmation.url', __( 'Address', 'legba-form' ), 'text', __( 'Merge tags are allowed: https://example.com/thanks?name={field:name}', 'legba-form' ), array( 'show' => 'confirmation.type=redirect' ) ),
				),
			),
		);
		/**
		 * Filters the form settings sections of the builder (add-ons add theirs).
		 *
		 * @param array $schema Sections.
		 */
		return (array) apply_filters( 'legba_form_builder_settings_schema', $schema );
	}

	/**
	 * Texts of the builder.
	 *
	 * @return array
	 */
	private static function i18n() {
		return array(
			'build'          => __( 'Build', 'legba-form' ),
			'settings'       => __( 'Settings', 'legba-form' ),
			'notifications'  => __( 'Emails', 'legba-form' ),
			'share'          => __( 'Share', 'legba-form' ),
			'save'           => __( 'Save', 'legba-form' ),
			'saving'         => __( 'Saving…', 'legba-form' ),
			'saved'          => __( 'Saved', 'legba-form' ),
			'unsaved'        => __( 'Unsaved changes', 'legba-form' ),
			'saveError'      => __( 'Saving failed. Check your connection and try again.', 'legba-form' ),
			'preview'        => __( 'Preview', 'legba-form' ),
			'back'           => __( 'All forms', 'legba-form' ),
			'active'         => __( 'Active', 'legba-form' ),
			'undo'           => __( 'Undo', 'legba-form' ),
			'redo'           => __( 'Redo', 'legba-form' ),
			'search'         => __( 'Search fields…', 'legba-form' ),
			'groups'         => array(
				'basic'  => __( 'Basic fields', 'legba-form' ),
				'fancy'  => __( 'Advanced fields', 'legba-form' ),
				'layout' => __( 'Layout', 'legba-form' ),
				'pro'    => __( 'Pro fields', 'legba-form' ),
			),
			'proOnly'        => __( 'Available in Legba Form Pro.', 'legba-form' ),
			'emptyTitle'     => __( 'Drag fields here', 'legba-form' ),
			'emptyText'      => __( 'Or click a field on the left to add it.', 'legba-form' ),
			'dropHere'       => __( 'Drop here', 'legba-form' ),
			'noSelection'    => __( 'Select a field to edit it.', 'legba-form' ),
			'noSelectionTip' => __( 'Tips: drag fields to reorder them, Ctrl+D duplicates, Delete removes, Ctrl+Z undoes, Ctrl+S saves.', 'legba-form' ),
			'general'        => __( 'General', 'legba-form' ),
			'advanced'       => __( 'Advanced', 'legba-form' ),
			'logic'          => __( 'Logic', 'legba-form' ),
			'duplicate'      => __( 'Duplicate', 'legba-form' ),
			'delete'         => __( 'Delete', 'legba-form' ),
			'moveUp'         => __( 'Move up', 'legba-form' ),
			'moveDown'       => __( 'Move down', 'legba-form' ),
			'step'           => __( 'Step', 'legba-form' ),
			'required'       => __( 'Required', 'legba-form' ),
			'hiddenField'    => __( 'Hidden field (not shown to visitors)', 'legba-form' ),
			'conditional'    => __( 'Conditional', 'legba-form' ),
			'addChoice'      => __( 'Add a choice', 'legba-form' ),
			'bulkChoices'    => __( 'Paste a list', 'legba-form' ),
			'bulkHelp'       => __( 'One choice per line. Use label|value|price for separate values or prices.', 'legba-form' ),
			'apply'          => __( 'Apply', 'legba-form' ),
			'cancel'         => __( 'Cancel', 'legba-form' ),
			'choiceLabel'    => __( 'Label', 'legba-form' ),
			'choiceValue'    => __( 'Value', 'legba-form' ),
			'choicePrice'    => __( 'Price', 'legba-form' ),
			'choiceImage'    => __( 'Image address', 'legba-form' ),
			'showValues'     => __( 'Separate values', 'legba-form' ),
			'showPrices'     => __( 'Prices', 'legba-form' ),
			'showImages'     => __( 'Images', 'legba-form' ),
			'defaultChoice'  => __( 'Selected by default', 'legba-form' ),
			'remove'         => __( 'Remove', 'legba-form' ),
			'logicEnable'    => __( 'Use conditional logic', 'legba-form' ),
			'logicShow'      => __( 'Show', 'legba-form' ),
			'logicHide'      => __( 'Hide', 'legba-form' ),
			'logicThis'      => __( 'this field if', 'legba-form' ),
			'logicThisStep'  => __( 'this step if', 'legba-form' ),
			'logicSend'      => __( 'Send this email only if', 'legba-form' ),
			'logicAll'       => __( 'all', 'legba-form' ),
			'logicAny'       => __( 'any', 'legba-form' ),
			'logicOf'        => __( 'of these conditions are met:', 'legba-form' ),
			'logicAdd'       => __( 'Add a condition', 'legba-form' ),
			'logicNoFields'  => __( 'Add other fields first: conditions compare their answers.', 'legba-form' ),
			'logicValue'     => __( 'Value', 'legba-form' ),
			'ops'            => array(
				'is'           => __( 'is', 'legba-form' ),
				'is_not'       => __( 'is not', 'legba-form' ),
				'contains'     => __( 'contains', 'legba-form' ),
				'not_contains' => __( 'does not contain', 'legba-form' ),
				'starts'       => __( 'starts with', 'legba-form' ),
				'ends'         => __( 'ends with', 'legba-form' ),
				'gt'           => __( 'is greater than', 'legba-form' ),
				'lt'           => __( 'is less than', 'legba-form' ),
				'empty'        => __( 'is empty', 'legba-form' ),
				'not_empty'    => __( 'is filled', 'legba-form' ),
			),
			'widths'         => array(
				'full'       => __( 'Full', 'legba-form' ),
				'two-thirds' => '2/3',
				'half'       => '1/2',
				'third'      => '1/3',
				'quarter'    => '1/4',
			),
			'mergeTags'      => __( 'Insert a merge tag', 'legba-form' ),
			'fieldsGroup'    => __( 'Answers', 'legba-form' ),
			'otherGroup'     => __( 'Other', 'legba-form' ),
			'notification'   => __( 'Email', 'legba-form' ),
			'addNotif'       => __( 'Add an email', 'legba-form' ),
			'notifIntro'     => __( 'Send the answers to your team, a confirmation to the person, or both. Merge tags insert answers.', 'legba-form' ),
			'notifEnabled'   => __( 'Enabled', 'legba-form' ),
			'notifName'      => __( 'Name (for you)', 'legba-form' ),
			'notifTo'        => __( 'Send to', 'legba-form' ),
			'notifToHelp'    => __( 'Addresses separated by commas. {admin_email} or {field:email} for the person who answered.', 'legba-form' ),
			'notifSubject'   => __( 'Subject', 'legba-form' ),
			'notifMessage'   => __( 'Message', 'legba-form' ),
			'notifReply'     => __( 'Reply to', 'legba-form' ),
			'notifFromName'  => __( 'From name (optional)', 'legba-form' ),
			'notifFiles'     => __( 'Attach uploaded files', 'legba-form' ),
			'notifCopy'      => __( 'Confirmation for the person', 'legba-form' ),
			'notifHello'     => __( 'Hello,', 'legba-form' ),
			'notifThanks'    => __( 'Thank you, we received your answers:', 'legba-form' ),
			'notifCopySubj'  => __( 'We received your answers', 'legba-form' ),
			'shortcode'      => __( 'Shortcode', 'legba-form' ),
			'shortcodeHelp'  => __( 'Paste it in any page, post or widget.', 'legba-form' ),
			'block'          => __( 'Block editor', 'legba-form' ),
			'blockHelp'      => __( 'In the editor, add the "Legba Form" block and choose this form.', 'legba-form' ),
			'php'            => __( 'In a theme template', 'legba-form' ),
			'previewLink'    => __( 'Preview link (logged-in team only)', 'legba-form' ),
			'copy'           => __( 'Copy', 'legba-form' ),
			'copied'         => __( 'Copied!', 'legba-form' ),
			'confirmDelete'  => __( 'Delete this field? Its answers stay in existing entries.', 'legba-form' ),
			'leave'          => __( 'You have unsaved changes.', 'legba-form' ),
			'untitled'       => __( 'Untitled form', 'legba-form' ),
			'formTitle'      => __( 'Form title', 'legba-form' ),
			'fieldCount'     => __( 'fields', 'legba-form' ),
			'chooseFile'     => __( 'Drag a file here or click to choose', 'legba-form' ),
			'choose'         => __( '— Choose —', 'legba-form' ),
			'other'          => __( 'Other', 'legba-form' ),
			'firstName'      => __( 'First name', 'legba-form' ),
			'lastName'       => __( 'Last name', 'legba-form' ),
			'middleName'     => __( 'Middle name', 'legba-form' ),
			'fullName'       => __( 'Full name', 'legba-form' ),
			'street'         => __( 'Street address', 'legba-form' ),
			'city'           => __( 'City', 'legba-form' ),
			'postal'         => __( 'Postal code', 'legba-form' ),
			'stats'          => __( 'Last 30 days', 'legba-form' ),
			'views'          => __( 'views', 'legba-form' ),
			'entries'        => __( 'entries', 'legba-form' ),
			'conversion'     => __( 'conversion', 'legba-form' ),
			'openEntries'    => __( 'Open the entries', 'legba-form' ),
		);
	}

	/**
	 * Builder assets.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function enqueue( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen display.
		$id   = isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0;
		$form = $id ? Forms::get( $id ) : null;
		if ( ! $form ) {
			return;
		}
		Assets::register();
		wp_enqueue_style( 'lgf-front' );
		wp_enqueue_style( 'lgf-builder', LEGBA_FORM_URL . 'assets/css/builder.css', array( 'lgf-admin' ), LEGBA_FORM_VERSION );
		/**
		 * Fires before the builder script, so add-ons can register theirs (field previews…).
		 *
		 * @param array $form Form.
		 */
		do_action( 'legba_form_builder_enqueue', $form );
		wp_enqueue_script( 'lgf-builder', LEGBA_FORM_URL . 'assets/js/builder.js', array(), LEGBA_FORM_VERSION, true );
		$stats = Stats::summary( $id, 30 );
		wp_localize_script(
			'lgf-builder',
			'lgfBuilder',
			array(
				'form'          => self::client_form( $form ),
				'types'         => self::palette(),
				'teasers'       => self::pro_teasers(),
				'props'         => self::field_props(),
				'defaults'      => self::defaults(),
				'settings'      => self::settings_schema(),
				'mergeTags'     => Merge_Tags::catalog(),
				'operators'     => Fields::operators(),
				'save'          => esc_url_raw( rest_url( Submit::NS . '/forms/' . $id ) ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'preview'       => esc_url_raw( self::preview_url( $id ) ),
				'formsUrl'      => esc_url_raw( admin_url( 'admin.php?page=' . Admin::PAGE ) ),
				'entriesUrl'    => esc_url_raw( admin_url( 'admin.php?page=' . Entries_Admin::PAGE . '&form=' . $id ) ),
				'upgradeUrl'    => esc_url_raw( (string) apply_filters( 'legba_form_upgrade_url', 'https://legba.ca/legba-form-pro/' ) ),
				'stats'         => array(
					'views'   => (int) $stats['views'],
					'submits' => (int) $stats['submits'],
					'rate'    => (float) $stats['rate'],
					'entries' => Entries::count( $id, 'all' ),
				),
				'pro'           => Plugin::is_pro(),
				'disabledTypes' => Settings::get( 'uploads_enabled' ) ? new \stdClass() : array( 'file' => __( 'Attachments are turned off in Legba Form → Settings → Attachments.', 'legba-form' ) ),
				'optionColumns' => (array) apply_filters( 'legba_form_builder_option_columns', array() ),
				'globals'       => array(
					'theme'        => Settings::get( 'theme' ),
					'button_style' => Settings::get( 'button_style' ),
				),
				'i18n'          => self::i18n(),
			)
		);
	}

	/**
	 * Builder screen (the app is drawn by builder.js).
	 */
	public static function render() {
		if ( ! current_user_can( Settings::capability() ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screen display.
		$id = isset( $_GET['form'] ) ? absint( $_GET['form'] ) : 0;
		if ( ! $id || ! Forms::get( $id ) ) {
			Admin::header( __( 'Form not found', 'legba-form' ) );
			echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=lgf-new' ) ) . '">' . esc_html__( 'Create a form', 'legba-form' ) . '</a></p></div>';
			return;
		}
		echo '<div class="wrap lgf-admin lgf-builder-wrap"><hr class="wp-header-end"><div id="lgf-builder" class="lgf-builder" aria-busy="true"><p class="lgf-builder__loading">' . esc_html__( 'Loading the builder…', 'legba-form' ) . '</p>';
		echo '<noscript><p>' . esc_html__( 'The form builder needs JavaScript.', 'legba-form' ) . '</p></noscript></div></div>';
	}

	/**
	 * Preview page: ?legba_form_preview=ID for the team, drafts included.
	 */
	public static function preview() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only preview for logged-in team members.
		if ( ! isset( $_GET['legba_form_preview'] ) ) {
			return;
		}
		$id     = absint( $_GET['legba_form_preview'] );
		$device = isset( $_GET['legba_form_device'] ) ? sanitize_key( wp_unslash( $_GET['legba_form_device'] ) ) : 'desktop';
		// phpcs:enable
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}
		if ( ! current_user_can( Settings::capability() ) || ! Forms::get( $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'legba-form' ), 403 );
		}
		$device = in_array( $device, array( 'desktop', 'tablet', 'mobile' ), true ) ? $device : 'desktop';
		$form   = Forms::get( $id );
		$html   = Renderer::render( $id, array( 'title' => 'yes' ) );
		wp_enqueue_style( 'lgf-admin' );
		nocache_headers();
		$link = static function ( $d, $label ) use ( $id, $device ) {
			return '<a class="' . ( $d === $device ? 'is-on' : '' ) . '" href="' . esc_url(
				add_query_arg(
					array(
						'legba_form_preview' => $id,
						'legba_form_device'  => $d,
					),
					home_url( '/' )
				)
			) . '">' . esc_html( $label ) . '</a>';
		};
		?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( sprintf( /* translators: %s: form title. */ __( 'Preview: %s', 'legba-form' ), $form['title'] ) ); ?></title>
		<?php wp_head(); ?>
</head>
<body class="lgf-preview-page lgf-device-<?php echo esc_attr( $device ); ?>">
<div class="lgf-preview-bar"><strong><?php esc_html_e( 'Preview', 'legba-form' ); ?></strong><span><?php echo esc_html( $form['title'] ); ?><?php echo 'publish' !== $form['status'] ? ' · ' . esc_html__( 'Draft', 'legba-form' ) : ''; ?></span><nav><?php echo $link( 'desktop', __( 'Computer', 'legba-form' ) ) . $link( 'tablet', __( 'Tablet', 'legba-form' ) ) . $link( 'mobile', __( 'Phone', 'legba-form' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $link. ?></nav><a class="lgf-preview-bar__edit" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE . '&form=' . $id ) ); ?>"><?php esc_html_e( 'Back to the builder', 'legba-form' ); ?></a></div>
<main class="lgf-preview-main"><div class="lgf-preview-frame"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped by the renderer. ?></div></main>
		<?php wp_footer(); ?>
</body>
</html>
		<?php
		exit;
	}
}
