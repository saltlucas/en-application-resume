<?php
/**
 * Submission, expiry, and the "Not you?" link.
 *
 * This plugin doesn't override GPASC or Gravity Forms settings; Readiness checks them and reports in wp-admin.
 * The one exception is the visitor prompt, which has no setting, only a filter.
 */

namespace EN_Resume;

defined( 'ABSPATH' ) || exit;

class Lifecycle {

	const NOT_YOU_ACTION = 'en_resume_not_you';

	/** @var int[] Forms on this page that auto-loaded a saved draft. */
	private static $not_you_forms = array();

	public static function init() {
		add_action( 'gform_after_submission', array( __CLASS__, 'after_submission' ), 10, 2 );
		add_action( Plugin::CRON_HOOK, array( __CLASS__, 'daily' ) );

		// Priority 0: before Advanced Save & Continue reads the posted draft token (it hooks at 1).
		add_filter( 'gform_pre_process', array( __CLASS__, 'guard_draft_token' ), 0 );

		add_filter( 'gpasc_visitor_prompt_enabled', array( __CLASS__, 'no_visitor_prompt' ), 20, 2 );
		add_filter( 'gform_get_form_filter', array( __CLASS__, 'flag_not_you' ), 20, 2 );
		add_action( 'wp_footer', array( __CLASS__, 'print_not_you' ) );
		add_action( 'admin_post_nopriv_' . self::NOT_YOU_ACTION, array( __CLASS__, 'handle_not_you' ) );
		add_action( 'admin_post_' . self::NOT_YOU_ACTION, array( __CLASS__, 'handle_not_you' ) );
	}

	/**
	 * Turns off Advanced Save & Continue's "save your progress?" prompt on forms where this is on.
	 *
	 * Advanced Save & Continue shows the prompt on every auto-save form and has no setting for it, only
	 * this filter. Visitors who decline get no auto-save, so no draft and no resume email.
	 *
	 * @param bool  $enabled
	 * @param array $form
	 *
	 * @return bool
	 */
	public static function no_visitor_prompt( $enabled, $form ) {
		return Plugin::is_enabled( (int) rgar( $form, 'id' ) ) ? false : $enabled;
	}

	/**
	 * Stops a browser from saving into a draft it has no right to.
	 *
	 * "Disable Sharing Drafts" only blocks opening a draft by its token. A save that names an existing
	 * token is still written to that draft, and Advanced Save & Continue then adds the token to the
	 * saving browser, which can open the draft from then on. So a save to a draft that already has a
	 * resume email, from a browser that does not hold it, is detached from that draft here: Gravity
	 * Forms starts a new draft for a normal save, and a background auto-save is dropped.
	 *
	 * A browser holds a draft when it created it or came in through the sign-in link.
	 *
	 * @param array $form
	 *
	 * @return array Unchanged.
	 */
	public static function guard_draft_token( $form ) {
		$form_id = (int) rgar( $form, 'id' );
		$token   = sanitize_key( (string) rgpost( 'gform_resume_token' ) );

		if ( '' === $token || ! Plugin::is_enabled( $form_id ) || ! Gpasc::available() ) {
			return $form;
		}

		if ( Gpasc::browser_has_token( $token ) || current_user_can( 'gravityforms_edit_entries' ) ) {
			return $form;
		}

		if ( ! Store::token_is_claimed( $form_id, $token ) ) {
			return $form;
		}

		$_POST['gform_resume_token'] = '';
		Plugin::log( "Blocked a save to draft {$token} from a browser that does not hold it." );

		return $form;
	}

	/**
	 * @param array $entry
	 * @param array $form
	 */
	public static function after_submission( $entry, $form ) {
		$form_id = (int) rgar( $form, 'id' );
		$config  = Plugin::form_config( $form_id );
		if ( ! $config ) {
			return;
		}

		$resume_token = sanitize_key( (string) rgpost( 'gform_resume_token' ) );
		if ( '' !== $resume_token ) {
			Store::mark_submitted_by_token( $form_id, $resume_token );
		}

		// Covers a draft started on another device with the same address.
		$email = Email::normalize( rgar( $entry, (string) $config['email_field'] ) );
		if ( is_email( $email ) ) {
			Store::mark_submitted_by_email( $form_id, $email );
		}
	}

	/**
	 * Marks rows whose draft is gone as expired, then deletes old inactive rows. The resume page also
	 * checks the draft at request time, so this is housekeeping only.
	 */
	public static function daily() {
		$after = 0;

		do {
			$rows = Store::active_rows( $after );
			foreach ( $rows as $row ) {
				$after = (int) $row->id;
				if ( ! Drafts::exists( $row->resume_token, (int) $row->form_id ) ) {
					Store::update(
						$row->id,
						array(
							'status'           => Store::STATUS_EXPIRED,
							'magic_token_hash' => null,
							'magic_expires'    => null,
						)
					);
				}
			}
		} while ( count( $rows ) > 0 );

		Store::purge( Plugin::PURGE_DAYS );
	}

	/**
	 * Notes forms that auto-loaded a saved draft, so print_not_you() can offer "Not you? Start a new
	 * application" to the next person on a shared computer. Hidden for logged-in users.
	 *
	 * The link is printed in the footer, not next to the form: on Conversational Forms pages the whole
	 * page is the form wrapper and its script treats the first <form> inside it as the application.
	 *
	 * @param string $markup
	 * @param array  $form
	 *
	 * @return string Unchanged.
	 */
	public static function flag_not_you( $markup, $form ) {
		$form_id = (int) rgar( $form, 'id' );

		if ( is_admin() || is_user_logged_in() || ! Plugin::form_config( $form_id ) ) {
			return $markup;
		}

		// GPASC puts the auto-loaded draft's token into $_GET['gf_token'] before the form renders.
		$token = sanitize_key( (string) rgget( 'gf_token' ) );
		if ( '' !== $token && Drafts::exists( $token, $form_id ) && Gpasc::browser_has_token( $token ) ) {
			self::$not_you_forms[ $form_id ] = $form_id;
		}

		return $markup;
	}

	public static function print_not_you() {
		if ( ! self::$not_you_forms ) {
			return;
		}

		// Bottom-left on wide screens; centered at the top on narrower ones (up to 1320px), where it would sit over the form.
		echo '<style>'
			. '.en-resume-not-you{position:fixed;left:16px;bottom:16px;z-index:9999;display:flex;align-items:center;gap:8px;margin:0;padding:6px 8px 6px 14px;border-radius:999px;background:rgba(0,0,0,.65);color:#fff;font:14px/1.4 system-ui,sans-serif;}'
			. '.en-resume-not-you button{background:none;border:0;padding:0;margin:0;color:inherit;cursor:pointer;font:inherit;}'
			. '.en-resume-not-you__start{text-decoration:underline;}'
			. '.en-resume-not-you__close{width:24px;height:24px;border-radius:50%;font-size:18px;line-height:24px;text-align:center;border:0!important;background:rgba(255,255,255,.15)!important;}'
			. '.en-resume-not-you__close:hover,.en-resume-not-you__close:focus{background:rgba(255,255,255,.28)!important;}'
			. '@media (max-width:1320px){.en-resume-not-you{top:8px;bottom:auto;left:50%;transform:translateX(-50%);width:max-content;max-width:calc(100% - 16px);}}'
			. '</style>';

		foreach ( self::$not_you_forms as $form_id ) {
			printf(
				'<form class="en-resume-not-you" method="post" action="%1$s">'
				. '<input type="hidden" name="action" value="%2$s">'
				. '<input type="hidden" name="form_id" value="%3$d">'
				. '%4$s'
				. '<span>%5$s</span>'
				. '<button type="submit" class="en-resume-not-you__start">%6$s</button>'
				. '<button type="button" class="en-resume-not-you__close" aria-label="%7$s" onclick="this.parentNode.remove()">&times;</button>'
				. '</form>',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr( self::NOT_YOU_ACTION ),
				(int) $form_id,
				wp_nonce_field( self::NOT_YOU_ACTION, '_en_nonce', false, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core markup.
				esc_html__( 'Not you?', 'en-application-resume' ),
				esc_html__( 'Start a new application', 'en-application-resume' ),
				esc_attr__( 'Dismiss', 'en-application-resume' )
			);
		}
	}

	public static function handle_not_you() {
		$nonce   = sanitize_text_field( wp_unslash( $_POST['_en_nonce'] ?? '' ) );
		$form_id = absint( $_POST['form_id'] ?? 0 );
		$config  = Plugin::form_config( $form_id );

		if ( ! $config ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}

		if ( wp_verify_nonce( $nonce, self::NOT_YOU_ACTION ) && ! is_user_logged_in() ) {
			Gpasc::forget_browser( $form_id );
		}

		wp_safe_redirect( add_query_arg( 'gpasc_new_draft', 'true', Plugin::form_url( $config ) ) );
		exit;
	}
}
