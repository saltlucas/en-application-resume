<?php
/**
 * Adapter for GP Advanced Save & Continue internals.
 *
 * Everything this plugin touches inside GPASC goes through here. Re-test after every GPASC update
 * (written against GPASC 1.0.44).
 */

namespace EN_Resume;

defined( 'ABSPATH' ) || exit;

class Gpasc {

	const UNAUTHED = '\\GP_Advanced_Save_And_Continue\\Unauthenticated_User';
	const AUTHED   = '\\GP_Advanced_Save_And_Continue\\Authenticated_User';

	public static function available() {
		return function_exists( 'gp_advanced_save_and_continue' )
			&& class_exists( ltrim( self::UNAUTHED, '\\' ) )
			&& class_exists( ltrim( self::AUTHED, '\\' ) )
			&& method_exists( gp_advanced_save_and_continue(), 'get_auto_save_form_path' );
	}

	/**
	 * Adds a draft token to the current browser's GPASC token store (a cookie for visitors, user meta
	 * when logged in). With "Disable Sharing Drafts" on, this is what lets the browser load the draft.
	 *
	 * Must run before any output, since it sets a cookie.
	 *
	 * @param string $resume_token
	 * @param array  $form
	 * @param array  $config Form config from Plugin::form_config().
	 *
	 * @return bool
	 */
	public static function grant( $resume_token, $form, $config ) {
		if ( ! self::available() || headers_sent() ) {
			return false;
		}

		$form_path = gp_advanced_save_and_continue()->get_auto_save_form_path( Plugin::form_url( $config ) );

		if ( is_user_logged_in() ) {
			call_user_func( array( ltrim( self::AUTHED, '\\' ), 'save_resume_token' ), $resume_token, $form, $form_path );
		} else {
			call_user_func( array( ltrim( self::UNAUTHED, '\\' ), 'save_resume_token' ), $resume_token, $form, $form_path );
		}

		return true;
	}

	/**
	 * Whether this browser (cookie, or user meta when logged in) holds the token.
	 *
	 * @param string $resume_token
	 *
	 * @return bool
	 */
	public static function browser_has_token( $resume_token ) {
		return self::available() && gp_advanced_save_and_continue()->is_resume_token_for_current_user( $resume_token );
	}

	/**
	 * Removes every draft token for a form from the current visitor's browser ("Not you?").
	 *
	 * @param int $form_id
	 *
	 * @return bool
	 */
	public static function forget_browser( $form_id ) {
		if ( ! self::available() || headers_sent() ) {
			return false;
		}

		$class  = ltrim( self::UNAUTHED, '\\' );
		$cookie = constant( $class . '::_RESUME_TOKENS_COOKIE_NAME' ) . '-' . (int) $form_id;

		call_user_func( array( $class, 'delete_cookie' ), $cookie );

		return true;
	}
}
