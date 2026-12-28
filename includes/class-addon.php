<?php
/**
 * Per-form settings tab: Form Settings > Application Resume.
 */

namespace EN_Resume;

defined( 'ABSPATH' ) || exit;

\GFForms::include_addon_framework();

class Addon extends \GFAddOn {

	const SLUG = 'en-application-resume';

	protected $_version                  = EN_RESUME_VERSION;
	protected $_min_gravityforms_version = '2.7';
	protected $_slug                     = self::SLUG;
	protected $_path                     = 'en-application-resume/en-application-resume.php';
	protected $_full_path                = EN_RESUME_FILE;
	protected $_title                    = 'EN Application Resume';
	protected $_short_title              = 'Application Resume';

	protected $_capabilities_form_settings = 'gravityforms_edit_forms';

	private static $_instance = null;

	/**
	 * @return Addon
	 */
	public static function get_instance() {
		if ( null === self::$_instance ) {
			self::$_instance = new self();
		}

		return self::$_instance;
	}

	public function get_menu_icon() {
		return 'dashicons-email-alt';
	}

	public function form_settings_fields( $form ) {
		return array(
			array(
				'title'       => esc_html__( 'Application Resume', 'en-application-resume' ),
				'description' => esc_html__( 'Emails applicants a link to finish their application on any device, once they move past the email question. Returning applicants confirm with a one-time sign-in link.', 'en-application-resume' ),
				'fields'      => array(
					array(
						'name'    => 'enabled',
						'type'    => 'toggle',
						'label'   => esc_html__( 'Enable for this form', 'en-application-resume' ),
						'tooltip' => esc_html__( 'Turning this on (and saving) also turns on "Disable Sharing Drafts" and "Hide Save and Continue Link" in this form\'s Advanced Save & Continue settings. It also turns off the "save your progress?" prompt for this form, since visitors who decline would get no resume email. Turning it off leaves the two settings as they are.', 'en-application-resume' ),
					),
					array(
						'name'          => 'email_field',
						'type'          => 'select',
						'label'         => esc_html__( 'Email field', 'en-application-resume' ),
						'tooltip'       => esc_html__( 'The resume email is sent once the applicant moves past this question. It should be one of the first questions.', 'en-application-resume' ),
						'choices'       => self::email_field_choices( $form ),
						'default_value' => self::default_email_field( $form ),
						'dependency'    => self::when_enabled(),
					),
					array(
						'name'       => 'form_page',
						'type'       => 'html',
						'label'      => esc_html__( 'Form page', 'en-application-resume' ),
						'html'       => self::form_page_html( $form ),
						'dependency' => self::when_enabled(),
					),
					array(
						'name'          => 'label',
						'type'          => 'text',
						'label'         => esc_html__( 'Name used in emails', 'en-application-resume' ),
						'description'   => esc_html__( 'What applicants see in email subjects and text, for example "Nanny application". The internal form title is never used. Left blank, emails just say "application".', 'en-application-resume' ),
						'placeholder'   => esc_attr__( 'Nanny application', 'en-application-resume' ),
						'class'         => 'medium',
						'dependency'    => self::when_enabled(),
					),
					array(
						'name'                => 'reply_to',
						'type'                => 'text',
						'label'               => esc_html__( 'Reply-to email', 'en-application-resume' ),
						'description'         => esc_html__( 'Where replies to the resume emails go, for example your office inbox. Left blank, replies go to the sending address.', 'en-application-resume' ),
						'class'               => 'medium',
						'dependency'          => self::when_enabled(),
						'validation_callback' => array( __CLASS__, 'validate_reply_to' ),
					),
					array(
						'name'       => 'readiness',
						'type'       => 'html',
						'label'      => esc_html__( 'Setup check', 'en-application-resume' ),
						'html'       => self::readiness_html( (int) rgar( $form, 'id' ) ),
						'dependency' => self::when_enabled(),
					),
				),
			),
		);
	}

	/**
	 * Saves our settings and, when enabled, turns on the two GPASC settings this feature relies on.
	 * They are written into GPASC's own settings so they stay visible and editable there.
	 */
	public function save_form_settings( $form, $settings ) {
		if ( ! empty( $settings['enabled'] ) ) {
			$gpasc = rgar( $form, 'gp-advanced-save-and-continue' );
			$gpasc = is_array( $gpasc ) ? $gpasc : array();

			$gpasc['disable_sharing_drafts']      = '1';
			$gpasc['hide_save_and_continue_link'] = '1';

			$form['gp-advanced-save-and-continue'] = $gpasc;
		}

		return parent::save_form_settings( $form, $settings );
	}

	/**
	 * @param \Gravity_Forms\Gravity_Forms\Settings\Fields\Base $field
	 * @param string                                             $value
	 */
	public static function validate_reply_to( $field, $value ) {
		$value = trim( (string) $value );
		if ( '' !== $value && ! is_email( $value ) ) {
			$field->set_error( esc_html__( 'Enter a valid email address, or leave it blank.', 'en-application-resume' ) );
		}
	}

	private static function when_enabled() {
		return array(
			'live'   => true,
			'fields' => array( array( 'field' => 'enabled' ) ),
		);
	}

	private static function email_field_choices( $form ) {
		$choices = array(
			array(
				'label' => esc_html__( 'Select a field', 'en-application-resume' ),
				'value' => '',
			),
		);

		foreach ( (array) rgar( $form, 'fields' ) as $field ) {
			if ( 'email' === $field->get_input_type() ) {
				$choices[] = array(
					'label' => sprintf( '%s (ID %d)', wp_strip_all_tags( \GFCommon::get_label( $field ) ), $field->id ),
					'value' => (string) $field->id,
				);
			}
		}

		return $choices;
	}

	private static function default_email_field( $form ) {
		foreach ( (array) rgar( $form, 'fields' ) as $field ) {
			if ( 'email' === $field->get_input_type() ) {
				return (string) $field->id;
			}
		}

		return '';
	}

	private static function form_page_html( $form ) {
		$path = Plugin::conversational_path( $form );

		if ( '' === $path ) {
			return '<p style="color:#b32d2e;">' . esc_html__( 'No published Conversational Forms page. Set one up under Form Settings > Conversational Forms.', 'en-application-resume' ) . '</p>';
		}

		return '<p><a href="' . esc_url( home_url( $path ) ) . '" target="_blank" rel="noopener">' . esc_html( $path ) . '</a> &mdash; ' . esc_html__( 'from Conversational Forms settings. Sign-in links send applicants here.', 'en-application-resume' ) . '</p>';
	}

	private static function readiness_html( $form_id ) {
		if ( ! Plugin::form_config( $form_id ) ) {
			return '<p>' . esc_html__( 'Save with the toggle on to run the setup check.', 'en-application-resume' ) . '</p>';
		}

		$issues = Readiness::issues( $form_id );

		if ( ! $issues ) {
			return '<p style="color:#008a20;">&#10003; ' . esc_html__( 'Everything this feature needs is set up.', 'en-application-resume' ) . '</p>';
		}

		$items = '';
		foreach ( $issues as $issue ) {
			$items .= '<li>' . esc_html( $issue ) . '</li>';
		}

		return '<p style="color:#b32d2e;">' . esc_html__( 'Fix these before relying on it:', 'en-application-resume' ) . '</p><ul style="list-style:disc;margin-left:20px;">' . $items . '</ul>';
	}
}
