<?php
/**
 * Ready-made form templates.
 *
 * @package LegbaForm
 */

namespace LegbaForm;

defined( 'ABSPATH' ) || exit;

/**
 * Templates.
 */
class Templates {

	/**
	 * Field shortcut.
	 *
	 * @param string $type  Type.
	 * @param string $label Label.
	 * @param array  $extra Extra properties.
	 * @return array
	 */
	private static function f( $type, $label, array $extra = array() ) {
		static $n = 0;
		++$n;
		return array_merge(
			array(
				'id'    => 't' . $n,
				'type'  => $type,
				'label' => $label,
			),
			$extra
		);
	}

	/**
	 * Options shortcut.
	 *
	 * @param string[] $labels Labels.
	 * @return array
	 */
	private static function o( array $labels ) {
		return array_map(
			static function ( $l ) {
				return array( 'label' => $l );
			},
			$labels
		);
	}

	/**
	 * Every template: key => [title, description, dashicon, category, form].
	 *
	 * @return array
	 */
	public static function all() {
		$f     = array( __CLASS__, 'f' );
		$o     = array( __CLASS__, 'o' );
		$req   = array( 'required' => true );
		$msg   = static function ( $text ) {
			return array(
				'confirmation' => array(
					'type'    => 'message',
					'message' => $text,
				),
			);
		};
		$ack   = static function ( $subject, $message ) {
			return array(
				'enabled' => true,
				'name'    => __( 'Confirmation to the person', 'legba-form' ),
				'to'      => '{field:email}',
				'subject' => $subject,
				'message' => $message,
			);
		};
		$admin = array(
			'enabled'  => true,
			'name'     => __( 'Admin notification', 'legba-form' ),
			'to'       => '{admin_email}',
			'subject'  => __( 'New entry: {form_title}', 'legba-form' ),
			'message'  => '{all_fields}',
			'reply_to' => '{field:email}',
			'files'    => true,
		);

		$templates = array(
			'blank'       => array(
				__( 'Blank form', 'legba-form' ),
				__( 'Start from scratch.', 'legba-form' ),
				'plus-alt',
				'basic',
				array( 'fields' => array() ),
			),
			'contact'     => array(
				__( 'Contact', 'legba-form' ),
				__( 'Name, email, subject and message.', 'legba-form' ),
				'email-alt',
				'basic',
				array(
					'fields'   => array(
						call_user_func( $f, 'name', __( 'Name', 'legba-form' ), $req ),
						call_user_func(
							$f,
							'email',
							__( 'Email', 'legba-form' ),
							$req + array(
								'key'   => 'email',
								'width' => 'half',
							)
						),
						call_user_func( $f, 'phone', __( 'Phone', 'legba-form' ), array( 'width' => 'half' ) ),
						call_user_func( $f, 'select', __( 'Subject', 'legba-form' ), $req + array( 'options' => call_user_func( $o, array( __( 'Information', 'legba-form' ), __( 'Partnership', 'legba-form' ), __( 'Volunteering', 'legba-form' ), __( 'Other', 'legba-form' ) ) ) ) ),
						call_user_func(
							$f,
							'textarea',
							__( 'Message', 'legba-form' ),
							$req + array(
								'maxlength' => 2000,
								'counter'   => true,
							)
						),
						call_user_func( $f, 'consent', __( 'Consent', 'legba-form' ), $req + array( 'text' => __( 'I agree that my information is used to answer my request.', 'legba-form' ) ) ),
					),
					'settings' => $msg( __( 'Thank you {field:name}! We will get back to you soon.', 'legba-form' ) ) + array( 'notifications' => array( $admin ) ),
				),
			),
			'event'       => array(
				__( 'Event registration', 'legba-form' ),
				__( 'Contact details, number of people, dietary needs.', 'legba-form' ),
				'calendar-alt',
				'events',
				array(
					'fields'   => array(
						call_user_func( $f, 'name', __( 'Name', 'legba-form' ), $req ),
						call_user_func(
							$f,
							'email',
							__( 'Email', 'legba-form' ),
							$req + array(
								'key'   => 'email',
								'width' => 'half',
							)
						),
						call_user_func( $f, 'phone', __( 'Phone', 'legba-form' ), array( 'width' => 'half' ) ),
						call_user_func(
							$f,
							'number',
							__( 'Number of people', 'legba-form' ),
							$req + array(
								'min'     => 1,
								'max'     => 10,
								'default' => '1',
								'width'   => 'half',
							)
						),
						call_user_func(
							$f,
							'radio',
							__( 'Will you join us for the meal?', 'legba-form' ),
							array(
								'width'   => 'half',
								'layout'  => 'inline',
								'options' => call_user_func( $o, array( __( 'Yes', 'legba-form' ), __( 'No', 'legba-form' ) ) ),
							)
						),
						call_user_func(
							$f,
							'checkbox',
							__( 'Dietary needs', 'legba-form' ),
							array(
								'layout'  => 'columns2',
								'other'   => true,
								'options' => call_user_func( $o, array( __( 'Vegetarian', 'legba-form' ), __( 'Vegan', 'legba-form' ), __( 'Halal', 'legba-form' ), __( 'Gluten-free', 'legba-form' ) ) ),
							)
						),
						call_user_func( $f, 'textarea', __( 'Accessibility needs or questions', 'legba-form' ), array( 'rows' => 3 ) ),
					),
					'settings' => $msg( __( 'See you soon, {field:name}! A confirmation was sent to {field:email}.', 'legba-form' ) ) + array( 'notifications' => array( $admin, call_user_func( $ack, __( 'Your registration: {form_title}', 'legba-form' ), __( "Hello,\n\nThank you for registering. Here is a summary of your answers:\n\n{all_fields}", 'legba-form' ) ) ) ),
				),
			),
			'volunteer'   => array(
				__( 'Volunteer application', 'legba-form' ),
				__( 'Availability, interests and skills over two steps.', 'legba-form' ),
				'groups',
				'community',
				array(
					'fields'   => array(
						call_user_func( $f, 'page', __( 'About you', 'legba-form' ) ),
						call_user_func( $f, 'name', __( 'Name', 'legba-form' ), $req ),
						call_user_func(
							$f,
							'email',
							__( 'Email', 'legba-form' ),
							$req + array(
								'key'   => 'email',
								'width' => 'half',
							)
						),
						call_user_func( $f, 'phone', __( 'Phone', 'legba-form' ), $req + array( 'width' => 'half' ) ),
						call_user_func( $f, 'address', __( 'Address', 'legba-form' ), array( 'format' => 'simple' ) ),
						call_user_func( $f, 'page', __( 'Your involvement', 'legba-form' ) ),
						call_user_func(
							$f,
							'checkbox',
							__( 'I would like to help with', 'legba-form' ),
							$req + array(
								'layout'  => 'cards',
								'options' => call_user_func( $o, array( __( 'Events', 'legba-form' ), __( 'Youth mentoring', 'legba-form' ), __( 'Translation', 'legba-form' ), __( 'Communications', 'legba-form' ), __( 'Office work', 'legba-form' ), __( 'Driving', 'legba-form' ) ) ),
							)
						),
						call_user_func(
							$f,
							'checkbox',
							__( 'Availability', 'legba-form' ),
							array(
								'layout'  => 'inline',
								'options' => call_user_func( $o, array( __( 'Weekdays', 'legba-form' ), __( 'Evenings', 'legba-form' ), __( 'Weekends', 'legba-form' ) ) ),
							)
						),
						call_user_func( $f, 'textarea', __( 'Tell us about your experience', 'legba-form' ), array( 'rows' => 4 ) ),
						call_user_func( $f, 'consent', __( 'Background check', 'legba-form' ), array( 'text' => __( 'I accept that a background check may be required for some roles.', 'legba-form' ) ) ),
					),
					'settings' => $msg( __( 'Thank you for offering your time! Our volunteer coordinator will contact you.', 'legba-form' ) ) + array(
						'progress'      => 'steps',
						'notifications' => array( $admin ),
					),
				),
			),
			'membership'  => array(
				__( 'Membership', 'legba-form' ),
				__( 'Membership request with category and consent.', 'legba-form' ),
				'id-alt',
				'community',
				array(
					'fields'   => array(
						call_user_func( $f, 'name', __( 'Name', 'legba-form' ), $req ),
						call_user_func(
							$f,
							'email',
							__( 'Email', 'legba-form' ),
							$req + array(
								'key'   => 'email',
								'width' => 'half',
							)
						),
						call_user_func( $f, 'phone', __( 'Phone', 'legba-form' ), array( 'width' => 'half' ) ),
						call_user_func( $f, 'address', __( 'Address', 'legba-form' ), $req ),
						call_user_func(
							$f,
							'radio',
							__( 'Membership type', 'legba-form' ),
							$req + array(
								'layout'  => 'cards',
								'options' => call_user_func( $o, array( __( 'Individual', 'legba-form' ), __( 'Family', 'legba-form' ), __( 'Student', 'legba-form' ), __( 'Organization', 'legba-form' ) ) ),
							)
						),
						call_user_func(
							$f,
							'text',
							__( 'Organization name', 'legba-form' ),
							array(
								'logic' => array(
									'enabled' => true,
									'action'  => 'show',
									'match'   => 'all',
									'rules'   => array(
										array(
											'field' => 't' . 0,
											'op'    => 'is',
											'value' => __( 'Organization', 'legba-form' ),
										),
									),
								),
							)
						),
						call_user_func( $f, 'consent', __( 'Consent', 'legba-form' ), $req + array( 'text' => __( 'I agree to the mission and code of conduct of the organization.', 'legba-form' ) ) ),
					),
					'settings' => $msg( __( 'Welcome! Your membership request was received.', 'legba-form' ) ) + array( 'notifications' => array( $admin ) ),
				),
			),
			'survey'      => array(
				__( 'Satisfaction survey', 'legba-form' ),
				__( 'Stars, 0–10 recommendation score and comments.', 'legba-form' ),
				'star-filled',
				'feedback',
				array(
					'fields'   => array(
						call_user_func( $f, 'rating', __( 'Overall, how satisfied are you?', 'legba-form' ), $req ),
						call_user_func(
							$f,
							'scale',
							__( 'How likely are you to recommend us to a friend?', 'legba-form' ),
							$req + array(
								'low_label'  => __( 'Not likely', 'legba-form' ),
								'high_label' => __( 'Very likely', 'legba-form' ),
							)
						),
						call_user_func(
							$f,
							'checkbox',
							__( 'What did you appreciate?', 'legba-form' ),
							array(
								'layout'  => 'columns2',
								'options' => call_user_func( $o, array( __( 'Welcome', 'legba-form' ), __( 'Content', 'legba-form' ), __( 'Organization', 'legba-form' ), __( 'Location', 'legba-form' ) ) ),
							)
						),
						call_user_func( $f, 'textarea', __( 'What could we improve?', 'legba-form' ), array( 'rows' => 3 ) ),
						call_user_func( $f, 'email', __( 'Email (optional, if you want an answer)', 'legba-form' ), array( 'key' => 'email' ) ),
					),
					'settings' => $msg( __( 'Thank you for your feedback!', 'legba-form' ) ) + array( 'notifications' => array( $admin ) ),
				),
			),
			'incident'    => array(
				__( 'Incident report', 'legba-form' ),
				__( 'Confidential report (discrimination, profiling…) with date, place, witnesses and files.', 'legba-form' ),
				'shield',
				'community',
				array(
					'fields'   => array(
						call_user_func( $f, 'page', __( 'What happened', 'legba-form' ) ),
						call_user_func(
							$f,
							'date',
							__( 'Date of the incident', 'legba-form' ),
							$req + array(
								'width'    => 'half',
								'date_max' => 'today',
							)
						),
						call_user_func( $f, 'time', __( 'Approximate time', 'legba-form' ), array( 'width' => 'half' ) ),
						call_user_func( $f, 'text', __( 'Place (city, street, building)', 'legba-form' ), $req ),
						call_user_func(
							$f,
							'checkbox',
							__( 'Type of incident', 'legba-form' ),
							$req + array(
								'layout'  => 'columns2',
								'other'   => true,
								'options' => call_user_func( $o, array( __( 'Racial profiling', 'legba-form' ), __( 'Discrimination', 'legba-form' ), __( 'Harassment', 'legba-form' ), __( 'Refusal of service', 'legba-form' ) ) ),
							)
						),
						call_user_func( $f, 'textarea', __( 'Describe what happened', 'legba-form' ), $req + array( 'rows' => 6 ) ),
						call_user_func(
							$f,
							'radio',
							__( 'Were there witnesses?', 'legba-form' ),
							array(
								'layout'  => 'inline',
								'options' => call_user_func( $o, array( __( 'Yes', 'legba-form' ), __( 'No', 'legba-form' ) ) ),
							)
						),
						call_user_func(
							$f,
							'file',
							__( 'Photos, videos or documents (optional)', 'legba-form' ),
							array(
								'accept'    => 'jpg,jpeg,png,pdf,mp4,mov',
								'max_size'  => 20,
								'max_files' => 5,
							)
						),
						call_user_func( $f, 'page', __( 'How to reach you', 'legba-form' ) ),
						call_user_func(
							$f,
							'radio',
							__( 'Do you want us to contact you?', 'legba-form' ),
							$req + array(
								'layout'  => 'inline',
								'options' => call_user_func( $o, array( __( 'Yes', 'legba-form' ), __( 'No, anonymous report', 'legba-form' ) ) ),
							)
						),
						call_user_func( $f, 'name', __( 'Name', 'legba-form' ) ),
						call_user_func(
							$f,
							'email',
							__( 'Email', 'legba-form' ),
							array(
								'key'   => 'email',
								'width' => 'half',
							)
						),
						call_user_func( $f, 'phone', __( 'Phone', 'legba-form' ), array( 'width' => 'half' ) ),
						call_user_func( $f, 'consent', __( 'Confidentiality', 'legba-form' ), $req + array( 'text' => __( 'I understand that my report is confidential and will only be shared with my permission.', 'legba-form' ) ) ),
					),
					'settings' => $msg( __( 'Thank you for your trust. Your report was received confidentially.', 'legba-form' ) ) + array(
						'progress'      => 'steps',
						'notifications' => array( $admin ),
					),
				),
			),
			'job'         => array(
				__( 'Job application', 'legba-form' ),
				__( 'Position, CV upload, cover letter and availability.', 'legba-form' ),
				'businessperson',
				'work',
				array(
					'fields'   => array(
						call_user_func( $f, 'name', __( 'Name', 'legba-form' ), $req ),
						call_user_func(
							$f,
							'email',
							__( 'Email', 'legba-form' ),
							$req + array(
								'key'   => 'email',
								'width' => 'half',
							)
						),
						call_user_func( $f, 'phone', __( 'Phone', 'legba-form' ), $req + array( 'width' => 'half' ) ),
						call_user_func( $f, 'select', __( 'Position', 'legba-form' ), $req + array( 'options' => call_user_func( $o, array( __( 'Community worker', 'legba-form' ), __( 'Project coordinator', 'legba-form' ), __( 'Internship', 'legba-form' ) ) ) ) ),
						call_user_func(
							$f,
							'file',
							__( 'CV', 'legba-form' ),
							$req + array(
								'accept'   => 'pdf,doc,docx',
								'max_size' => 5,
							)
						),
						call_user_func(
							$f,
							'textarea',
							__( 'Why do you want to join us?', 'legba-form' ),
							array(
								'rows'      => 5,
								'maxlength' => 3000,
								'counter'   => true,
							)
						),
						call_user_func(
							$f,
							'date',
							__( 'Available from', 'legba-form' ),
							array(
								'width'    => 'half',
								'date_min' => 'today',
							)
						),
						call_user_func( $f, 'url', __( 'LinkedIn or portfolio', 'legba-form' ), array( 'width' => 'half' ) ),
					),
					'settings' => $msg( __( 'Thank you for your application, {field:name}!', 'legba-form' ) ) + array( 'notifications' => array( $admin ) ),
				),
			),
			'appointment' => array(
				__( 'Appointment request', 'legba-form' ),
				__( 'Preferred date, time and reason.', 'legba-form' ),
				'clock',
				'basic',
				array(
					'fields'   => array(
						call_user_func( $f, 'name', __( 'Name', 'legba-form' ), $req ),
						call_user_func(
							$f,
							'email',
							__( 'Email', 'legba-form' ),
							$req + array(
								'key'   => 'email',
								'width' => 'half',
							)
						),
						call_user_func( $f, 'phone', __( 'Phone', 'legba-form' ), $req + array( 'width' => 'half' ) ),
						call_user_func(
							$f,
							'date',
							__( 'Preferred date', 'legba-form' ),
							$req + array(
								'width'       => 'half',
								'date_min'    => '+1 day',
								'no_weekends' => true,
							)
						),
						call_user_func(
							$f,
							'select',
							__( 'Preferred time', 'legba-form' ),
							$req + array(
								'width'   => 'half',
								'options' => call_user_func( $o, array( __( 'Morning', 'legba-form' ), __( 'Afternoon', 'legba-form' ), __( 'Evening', 'legba-form' ) ) ),
							)
						),
						call_user_func(
							$f,
							'radio',
							__( 'Meeting', 'legba-form' ),
							array(
								'layout'  => 'inline',
								'options' => call_user_func( $o, array( __( 'In person', 'legba-form' ), __( 'By phone', 'legba-form' ), __( 'Video call', 'legba-form' ) ) ),
							)
						),
						call_user_func( $f, 'textarea', __( 'Reason', 'legba-form' ), array( 'rows' => 3 ) ),
					),
					'settings' => $msg( __( 'Your request was received. We will confirm the appointment by email.', 'legba-form' ) ) + array( 'notifications' => array( $admin ) ),
				),
			),
			'newsletter'  => array(
				__( 'Newsletter signup', 'legba-form' ),
				__( 'Short form: first name, email and interests.', 'legba-form' ),
				'megaphone',
				'basic',
				array(
					'fields'   => array(
						call_user_func( $f, 'text', __( 'First name', 'legba-form' ), array( 'width' => 'half' ) ),
						call_user_func(
							$f,
							'email',
							__( 'Email', 'legba-form' ),
							$req + array(
								'key'   => 'email',
								'width' => 'half',
							)
						),
						call_user_func(
							$f,
							'checkbox',
							__( 'Topics', 'legba-form' ),
							array(
								'layout'  => 'inline',
								'options' => call_user_func( $o, array( __( 'Events', 'legba-form' ), __( 'News', 'legba-form' ), __( 'Volunteering', 'legba-form' ) ) ),
							)
						),
						call_user_func( $f, 'consent', __( 'Consent', 'legba-form' ), $req + array( 'text' => __( 'I agree to receive emails. I can unsubscribe at any time.', 'legba-form' ) ) ),
					),
					'settings' => $msg( __( 'You are subscribed. Thank you!', 'legba-form' ) ) + array(
						'submit_label'  => __( 'Subscribe', 'legba-form' ),
						'notifications' => array( $admin ),
					),
				),
			),
			'feedback'    => array(
				__( 'Suggestion box', 'legba-form' ),
				__( 'Anonymous ideas and suggestions.', 'legba-form' ),
				'lightbulb',
				'feedback',
				array(
					'fields'   => array(
						call_user_func( $f, 'select', __( 'Topic', 'legba-form' ), array( 'options' => call_user_func( $o, array( __( 'Programs', 'legba-form' ), __( 'Events', 'legba-form' ), __( 'Services', 'legba-form' ), __( 'Other', 'legba-form' ) ) ) ) ),
						call_user_func( $f, 'textarea', __( 'Your idea', 'legba-form' ), $req + array( 'rows' => 5 ) ),
						call_user_func( $f, 'html', __( 'Note', 'legba-form' ), array( 'content' => __( 'This form is anonymous: we do not ask for your name.', 'legba-form' ) ) ),
					),
					'settings' => $msg( __( 'Thank you for your idea!', 'legba-form' ) ) + array( 'notifications' => array( $admin ) ),
				),
			),
		);
		// Fix the "Organization name" condition: it depends on the "Membership type" field.
		$m                                  = &$templates['membership'][4]['fields'];
		$m[5]['logic']['rules'][0]['field'] = $m[4]['id'];
		unset( $m );
		/**
		 * Filters the templates (add-ons add payment or quiz templates).
		 *
		 * @param array $templates Templates.
		 */
		return (array) apply_filters( 'legba_form_templates', $templates );
	}

	/**
	 * Form data of a template, ready to save.
	 *
	 * @param string $key Template key.
	 * @return array|null
	 */
	public static function form( $key ) {
		$all = self::all();
		if ( ! isset( $all[ $key ] ) ) {
			return null;
		}
		$data             = $all[ $key ][4];
		$data['title']    = 'blank' === $key ? __( 'Untitled form', 'legba-form' ) : $all[ $key ][0];
		$data['settings'] = array_replace_recursive( Forms::default_settings(), isset( $data['settings'] ) ? $data['settings'] : array() );
		if ( isset( $all[ $key ][4]['settings']['notifications'] ) ) {
			$data['settings']['notifications'] = $all[ $key ][4]['settings']['notifications'];
		}
		return Forms::clean( $data );
	}
}
