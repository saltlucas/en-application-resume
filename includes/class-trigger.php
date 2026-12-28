<?php
/**
 * Sends the resume email when an applicant passes the email question.
 *
 * GPASC already saves the draft. Our script adds `en_resume_send=1` and a Zero Spam token to the one
 * save that follows the applicant moving past the email question. Every other save returns at once.
 */

namespace EN_Resume;

defined( 'ABSPATH' ) || exit;

class Trigger {

	public static function init() {
		add_action( 'gform_incomplete_submission_post_save', array( __CLASS__, 'on_draft_saved' ), 10, 3 );
	}

	/**
	 * @param array  $submission   Draft data, including partial_entry.
	 * @param string $resume_token Draft token.
	 * @param array  $form
	 */
	public static function on_draft_saved( $submission, $resume_token, $form ) {
		if ( empty( $_POST['en_resume_send'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- GPASC verifies its nonce; Zero Spam token checked below.
			return;
		}

		$form_id = (int) rgar( $form, 'id' );
		$config  = Plugin::form_config( $form_id );
		if ( ! $config ) {
			return;
		}

		$resume_token = sanitize_key( (string) $resume_token );
		if ( '' === $resume_token ) {
			return;
		}

		if ( ! Gpasc::available() ) {
			Plugin::log( 'GPASC is not available; resume email not sent.' );

			return;
		}

		if ( ! Spam::passes( $form ) ) {
			return;
		}

		$email = Email::normalize( rgars( $submission, 'partial_entry/' . $config['email_field'] ) );
		if ( ! Email::is_deliverable( $email ) ) {
			Plugin::log( "Form {$form_id}: email missing, invalid or its domain cannot receive mail." );

			return;
		}

		$row = Store::find( $form_id, $resume_token, $email );

		if ( $row ) {
			if ( Store::STATUS_SUPERSEDED === $row->status ) {
				// They changed the email and then changed it back. That address already has its link.
				Store::update( $row->id, array( 'status' => Store::STATUS_ACTIVE ) );
				Store::supersede_others( $form_id, $resume_token, (int) $row->id );
			}

			// Active: same email advanced again. Submitted/expired: nothing to do.
			return;
		}

		$allowed = Limiter::attempt(
			array(
				array( 'resume_per_recipient', $form_id . '|' . $email ),
				array( 'resume_per_ip', Plugin::client_ip() ),
				array( 'emails_sitewide', 'all' ),
			)
		);
		if ( ! $allowed ) {
			return;
		}

		$created = Store::create( $form_id, $resume_token, $email );
		if ( ! $created ) {
			return;
		}

		if ( ! Mailer::send_resume_link( $email, $created['key'], $config ) ) {
			// Remove the row so the next advance past the email question tries again.
			Store::delete( $created['id'] );

			return;
		}

		Store::update( $created['id'], array( 'email_sent_at' => Plugin::now() ) );

		// The previous address on this draft (if any) loses its link.
		Store::supersede_others( $form_id, $resume_token, $created['id'] );

		Plugin::log( "Form {$form_id}: resume email sent for draft {$resume_token}." );
	}
}
