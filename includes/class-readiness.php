<?php
/**
 * Checks the settings each configured form needs and reports problems in wp-admin.
 *
 * The plugin never overrides these settings; they stay visible and editable in the form's settings.
 */

namespace EN_Resume;

defined( 'ABSPATH' ) || exit;

class Readiness {

	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	/**
	 * @param int $form_id
	 *
	 * @return string[] Problems, empty if the form is ready.
	 */
	public static function issues( $form_id ) {
		list( $form, $settings ) = Plugin::form_settings( $form_id );

		if ( ! $form ) {
			return array( 'The form does not exist.' );
		}

		$issues = array();

		if ( empty( $form['is_active'] ) ) {
			$issues[] = 'The form is inactive.';
		}

		$email_field = absint( rgar( $settings, 'email_field' ) );
		$field       = $email_field ? \GFAPI::get_field( $form, $email_field ) : false;
		if ( ! $field || 'email' !== $field->get_input_type() ) {
			$issues[] = 'No Email field is selected in Application Resume settings, so no resume email is sent.';
		}

		if ( '' === Plugin::conversational_path( $form ) ) {
			$issues[] = 'Conversational Forms is off for this form or its page is not published, so sign-in links have nowhere to go.';
		}

		if ( ! Gpasc::available() ) {
			$issues[] = 'GP Advanced Save & Continue is not running. It is a Gravity Wiz Perk, so it also needs the Spellbook (or Gravity Perks) plugin active. Without it nothing is saved and no resume email is sent.';
		}

		$gpasc = (array) rgar( $form, 'gp-advanced-save-and-continue' );

		if ( '1' !== rgar( $gpasc, 'auto_save_and_load_enabled' ) || ! rgars( $form, 'save/enabled' ) ) {
			$issues[] = 'Advanced Save & Continue: "Auto Save and Load" is off, so nothing is saved and no resume email is sent.';
		}

		if ( '1' !== rgar( $gpasc, 'disable_sharing_drafts' ) ) {
			$issues[] = 'Advanced Save & Continue: "Disable Sharing Drafts" is off, so anyone with a ?gf_token= link can open the draft without the sign-in link.';
		}

		if ( '1' !== rgar( $gpasc, 'hide_save_and_continue_link' ) ) {
			$issues[] = 'Advanced Save & Continue: "Hide Save and Continue Link" is off. The native link emails a raw ?gf_token= link.';
		}

		if ( function_exists( 'gp_advanced_save_and_continue' ) && isset( gp_advanced_save_and_continue()->settings )
			&& gp_advanced_save_and_continue()->settings->visitor_prompt_enabled( $form ) ) {
			$issues[] = 'Advanced Save & Continue: the visitor prompt is on. Visitors who decline it get no auto-save and no resume email.';
		}

		if ( ! Spam::zero_spam_available() || false === gf_apply_filters( array( 'gf_zero_spam_check_key_field', $form_id ), true, $form, array() ) ) {
			$issues[] = 'Gravity Forms Zero Spam is not active for this form, so no resume emails will be sent.';
		}

		if ( empty( $form['enableHoneypot'] ) ) {
			$issues[] = 'The Gravity Forms anti-spam honeypot is off (Form Settings > Form Options).';
		}

		return $issues;
	}

	/**
	 * Shown on the Plugins screen and Gravity Forms screens to people who can edit forms.
	 */
	public static function notice() {
		if ( ! current_user_can( 'gravityforms_edit_forms' ) ) {
			return;
		}

		$screen   = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$on_forms = class_exists( 'GFForms' ) && \GFForms::get_page();
		if ( ! $on_forms && ( ! $screen || 'plugins' !== $screen->id ) ) {
			return;
		}

		$blocks = '';
		foreach ( Plugin::enabled_form_ids() as $form_id ) {
			$issues = self::issues( $form_id );
			if ( ! $issues ) {
				continue;
			}

			$settings_url = admin_url( 'admin.php?page=gf_edit_forms&view=settings&subview=' . Addon::SLUG . '&id=' . $form_id );
			$items        = '';
			foreach ( $issues as $issue ) {
				$items .= '<li>' . esc_html( $issue ) . '</li>';
			}

			$blocks .= sprintf(
				'<p><strong>Form %1$d</strong> (<a href="%2$s">settings</a>)</p><ul style="list-style:disc;margin-left:20px;">%3$s</ul>',
				$form_id,
				esc_url( $settings_url ),
				$items
			);
		}

		if ( '' === $blocks ) {
			return;
		}

		echo '<div class="notice notice-warning"><p><strong>EN Application Resume: settings to fix</strong></p>' . $blocks . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
	}
}
