<?php
/**
 * Spam checks for the resume-email trigger.
 */

namespace EN_Resume;

defined( 'ABSPATH' ) || exit;

class Spam {

	public static function zero_spam_available() {
		return class_exists( 'GF_Zero_Spam_Token' ) && method_exists( 'GF_Zero_Spam_Token', 'validate' );
	}

	/**
	 * Runs on the GPASC save request that carries the trigger flag.
	 *
	 * 1. Gravity Forms Zero Spam signed token (fetched by our script when the applicant passes the email
	 *    question). Fails closed if Zero Spam is not active.
	 * 2. The Gravity Forms honeypot input must be empty. GF_Honeypot_Handler::validate_honeypot() is not
	 *    used because it also requires version_hash and submission-speed data that GF only adds on
	 *    final submit, so it would reject every auto-save.
	 *
	 * @param array $form
	 *
	 * @return bool True if the request looks human.
	 */
	public static function passes( $form ) {
		$form_id = (int) rgar( $form, 'id' );

		if ( ! self::zero_spam_available() ) {
			Plugin::log( 'Zero Spam is not active; resume email not sent.' );

			return false;
		}

		$token = rgpost( 'gf_zero_spam_token' );
		if ( ! is_string( $token ) || '' === $token ) {
			Plugin::log( "Form {$form_id}: missing Zero Spam token." );

			return false;
		}

		$result = \GF_Zero_Spam_Token::validate( $token, $form_id );
		if ( empty( $result['valid'] ) ) {
			Plugin::log( "Form {$form_id}: Zero Spam token rejected (" . rgar( $result, 'reason' ) . ').' );

			return false;
		}

		if ( rgar( $form, 'enableHoneypot' ) ) {
			$handler = self::honeypot_handler();
			if ( $handler && method_exists( $handler, 'get_input_name' ) ) {
				$input_name = $handler->get_input_name( $form );
				if ( $input_name && ! rgempty( $input_name ) ) {
					Plugin::log( "Form {$form_id}: honeypot filled." );

					return false;
				}
			}
		}

		return true;
	}

	/**
	 * @return object|null
	 */
	private static function honeypot_handler() {
		$provider = 'Gravity_Forms\\Gravity_Forms\\Honeypot\\GF_Honeypot_Service_Provider';

		if ( ! method_exists( 'GFForms', 'get_service_container' ) || ! class_exists( $provider ) ) {
			return null;
		}

		try {
			return \GFForms::get_service_container()->get( constant( $provider . '::GF_HONEYPOT_HANDLER' ) );
		} catch ( \Throwable $e ) {
			return null;
		}
	}
}
