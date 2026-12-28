<?php
/**
 * The /continue-application/ page.
 *
 * Email security scanners open links automatically, so a GET never sends email and never uses anything
 * up. A valid sign-in link (?k=&m=) signs the browser in on GET; the link stays valid until it expires,
 * so a scanner opening it first does no harm. Sending a sign-in email needs a button press (POST + nonce).
 */

namespace EN_Resume;

defined( 'ABSPATH' ) || exit;

class Resume_Page {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle' ), 0 );
	}

	public static function register_rewrite() {
		add_rewrite_rule( '^' . preg_quote( Plugin::PAGE_PATH, '#' ) . '/?$', 'index.php?' . Plugin::QUERY_VAR . '=1', 'top' );
	}

	public static function query_vars( $vars ) {
		$vars[] = Plugin::QUERY_VAR;

		return $vars;
	}

	public static function handle() {
		if ( ! get_query_var( Plugin::QUERY_VAR ) ) {
			return;
		}

		self::send_headers();

		if ( 'POST' === strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) ) {
			self::handle_post();
		} else {
			self::handle_get();
		}

		exit;
	}

	private static function send_headers() {
		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0', true );
		header( 'X-Kinsta-Cache-Control: no-cache' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'X-Frame-Options: DENY' );
		header( 'Content-Type: text/html; charset=UTF-8' );
	}

	private static function handle_get() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET; secrets in the URL are the credential.
		$k = Plugin::clean_secret( wp_unslash( $_GET['k'] ?? '' ) );
		$m = Plugin::clean_secret( wp_unslash( $_GET['m'] ?? '' ) );
		// phpcs:enable

		self::render_state( $k, $m );
	}

	/**
	 * Renders whatever page fits the current state. A valid sign-in link signs this browser in.
	 */
	private static function render_state( $k, $m ) {
		$row   = $k ? Store::find_by_key( $k ) : null;
		$state = self::row_state( $row );

		if ( 'ok' !== $state ) {
			self::render( $state, $row, $k );

			return;
		}

		if ( '' !== $m ) {
			// The sign-in link signs in directly. It stays valid until it expires rather than being used up,
			// so an email scanner opening it first doesn't break it for the applicant.
			self::continue_application( $row, $k, $m );

			return;
		}

		self::render( 'available', $row, $k );
	}

	private static function handle_post() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified below.
		$action = sanitize_key( wp_unslash( $_POST['en_action'] ?? '' ) );
		$k      = Plugin::clean_secret( wp_unslash( $_POST['k'] ?? '' ) );
		$m      = Plugin::clean_secret( wp_unslash( $_POST['m'] ?? '' ) );
		$nonce  = sanitize_text_field( wp_unslash( $_POST['_en_nonce'] ?? '' ) );
		// phpcs:enable

		if ( ! Limiter::attempt( array( array( 'page_post_per_ip', Plugin::client_ip() ) ) ) ) {
			self::render( 'slow_down', null, $k, $m );

			return;
		}

		if ( ! in_array( $action, array( 'send_link', 'continue' ), true ) || ! wp_verify_nonce( $nonce, 'en_resume_' . $action ) ) {
			// Stale or missing nonce: show the page again with a fresh one.
			self::render_state( $k, $m );

			return;
		}

		$row   = $k ? Store::find_by_key( $k ) : null;
		$state = self::row_state( $row );

		if ( 'ok' !== $state ) {
			self::render( $state, $row, $k );

			return;
		}

		if ( 'send_link' === $action ) {
			self::send_link( $row, $k );

			return;
		}

		self::continue_application( $row, $k, $m );
	}

	private static function send_link( $row, $k ) {
		$allowed = Limiter::attempt(
			array(
				array( 'signin_per_key_short', $row->id ),
				array( 'signin_per_key_day', $row->id ),
				array( 'emails_sitewide', 'all' ),
			)
		);

		if ( $allowed ) {
			$magic = Plugin::random_secret();

			// Replaces any earlier sign-in link, so only the latest one works.
			Store::update(
				$row->id,
				array(
					'magic_token_hash' => Plugin::hash_secret( $magic ),
					'magic_expires'    => Plugin::now( Plugin::MAGIC_TTL ),
				)
			);

			Mailer::send_signin_link( $row->email, $k, $magic, Plugin::form_config( $row->form_id ) );
		}

		// Same page either way; it tells them to wait and retry if nothing arrives.
		self::render( 'check_email', $row, $k );
	}

	private static function continue_application( $row, $k, $m ) {
		if ( ! self::magic_valid( $row, $m ) ) {
			self::render( 'expired', $row, $k );

			return;
		}

		$config = Plugin::form_config( $row->form_id );
		$form   = class_exists( 'GFAPI' ) ? \GFAPI::get_form( $row->form_id ) : false;

		if ( ! $form || ! Gpasc::grant( $row->resume_token, $form, $config ) ) {
			Plugin::log( "Could not add draft {$row->resume_token} to the browser's GPASC tokens." );
			self::render( 'error', $row, $k );

			return;
		}

		wp_safe_redirect( add_query_arg( 'gf_token', rawurlencode( $row->resume_token ), Plugin::form_url( $config ) ), 302 );
		exit;
	}

	/**
	 * @param object|null $row
	 *
	 * @return string ok|submitted|unavailable
	 */
	private static function row_state( $row ) {
		if ( ! $row || ! Plugin::form_config( $row->form_id ) ) {
			return 'unavailable';
		}

		if ( Store::STATUS_SUBMITTED === $row->status ) {
			return 'submitted';
		}

		if ( Store::STATUS_ACTIVE !== $row->status ) {
			return 'unavailable';
		}

		if ( ! Drafts::exists( $row->resume_token, (int) $row->form_id ) ) {
			Store::update(
				$row->id,
				array(
					'status'           => Store::STATUS_EXPIRED,
					'magic_token_hash' => null,
					'magic_expires'    => null,
				)
			);

			return 'unavailable';
		}

		return 'ok';
	}

	private static function magic_valid( $row, $m ) {
		if ( '' === $m || empty( $row->magic_token_hash ) || empty( $row->magic_expires ) ) {
			return false;
		}

		if ( strtotime( $row->magic_expires . ' UTC' ) < time() ) {
			return false;
		}

		return hash_equals( $row->magic_token_hash, Plugin::hash_secret( $m ) );
	}

	/**
	 * @param string      $view available|check_email|continue|expired|submitted|unavailable|slow_down|error
	 * @param object|null $row
	 * @param string      $k
	 * @param string      $m
	 */
	private static function render( $view, $row, $k = '', $m = '' ) {
		$config = $row ? Plugin::form_config( $row->form_id ) : null;

		$context = array(
			'view'       => $view,
			'k'          => $k,
			'm'          => $m,
			'masked'     => $row ? Email::mask( $row->email ) : '',
			'start_url'  => $config ? Plugin::form_url( $config ) : home_url( '/' ),
			'page_url'   => Plugin::page_url(),
			'minutes'    => (int) round( Plugin::MAGIC_TTL / 60 ),
			'draft_days' => Plugin::draft_days(),
			'site_name'  => Plugin::site_name(),
		);

		include EN_RESUME_DIR . 'templates/resume-page.php';
	}
}
