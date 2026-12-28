<?php
/**
 * Bootstrap, configuration and shared helpers.
 */

namespace EN_Resume;

defined( 'ABSPATH' ) || exit;

class Plugin {

	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'en_resume_db_version';
	const CRON_HOOK         = 'en_resume_daily';
	const QUERY_VAR         = 'en_resume';

	/** URL path of the resume page, without slashes. */
	const PAGE_PATH = 'continue-application';

	/** Sign-in (magic) link lifetime in seconds. */
	const MAGIC_TTL = 900;

	/** Days rows that are no longer active are kept before being deleted. */
	const PURGE_DAYS = 90;

	/**
	 * Raw per-form settings from Form Settings > Application Resume.
	 *
	 * @param int $form_id
	 *
	 * @return array{0: array|null, 1: array} [form or null, settings]
	 */
	public static function form_settings( $form_id ) {
		$form_id = absint( $form_id );
		$form    = ( $form_id && class_exists( 'GFAPI' ) ) ? \GFAPI::get_form( $form_id ) : false;

		if ( ! $form ) {
			return array( null, array() );
		}

		$settings = rgar( $form, Addon::SLUG );

		return array( $form, is_array( $settings ) ? $settings : array() );
	}

	/**
	 * Whether the toggle is on for this form (even if the rest of the setup is incomplete).
	 *
	 * @param int $form_id
	 *
	 * @return bool
	 */
	public static function is_enabled( $form_id ) {
		list( $form, $settings ) = self::form_settings( $form_id );

		return $form && ! empty( $settings['enabled'] );
	}

	/**
	 * Working config for a form: only returned when the toggle is on and an email field and form page
	 * are set. Everything that acts on a form checks this, so other forms are never touched.
	 *
	 * @param int $form_id
	 *
	 * @return array{email_field:int, form_url:string, label:string}|null
	 */
	public static function form_config( $form_id ) {
		list( $form, $settings ) = self::form_settings( $form_id );

		if ( ! $form || empty( $settings['enabled'] ) ) {
			return null;
		}

		$email_field = absint( rgar( $settings, 'email_field' ) );
		$form_url    = self::conversational_path( $form );

		if ( ! $email_field || '' === $form_url ) {
			return null;
		}

		$label = trim( (string) rgar( $settings, 'label' ) );

		return array(
			'email_field' => $email_field,
			'form_url'    => $form_url,
			// Never the form title: that's the internal name, which applicants shouldn't see.
			'label'       => '' !== $label ? $label : 'application',
			'reply_to'    => is_email( trim( (string) rgar( $settings, 'reply_to' ) ) ) ? trim( (string) rgar( $settings, 'reply_to' ) ) : '',
		);
	}

	/**
	 * Site-relative path of the form's Conversational Forms page, read from Conversational Forms' own
	 * settings (Form Settings > Conversational Forms > Conversational Page URL). Empty if the form has
	 * no published conversational page.
	 *
	 * @param array $form
	 *
	 * @return string
	 */
	public static function conversational_path( $form ) {
		$layers  = (array) rgar( $form, 'gf_theme_layers' );
		$post_id = absint( rgar( $layers, 'post_id' ) );

		if ( empty( $layers['enable'] ) || ! $post_id || 'publish' !== get_post_status( $post_id ) ) {
			return '';
		}

		$permalink = get_permalink( $post_id );
		if ( ! $permalink ) {
			return '';
		}

		// Conversational Forms permalinks come back without the trailing slash the site redirects to.
		return user_trailingslashit( wp_make_link_relative( $permalink ) );
	}

	/**
	 * IDs of forms with the toggle on. Loads every form, so admin-only.
	 *
	 * @return int[]
	 */
	public static function enabled_form_ids() {
		$ids = array();

		foreach ( \GFAPI::get_forms( null ) as $form ) {
			$settings = rgar( $form, Addon::SLUG );
			if ( is_array( $settings ) && ! empty( $settings['enabled'] ) ) {
				$ids[] = (int) $form['id'];
			}
		}

		return $ids;
	}

	/**
	 * Absolute URL of a configured form's page.
	 *
	 * @param array $config
	 *
	 * @return string
	 */
	/**
	 * Logo shown at the top of emails and the resume page: the site's Divi logo, else the theme's custom
	 * logo. Empty means no logo. Filterable: en_resume_logo_url.
	 *
	 * @return string
	 */
	public static function logo_url() {
		$url = function_exists( 'et_get_option' ) ? (string) et_get_option( 'divi_logo' ) : '';

		if ( '' === $url && get_theme_mod( 'custom_logo' ) ) {
			$url = (string) wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' );
		}

		return (string) apply_filters( 'en_resume_logo_url', $url );
	}

	/**
	 * Site name for emails and pages, without HTML entities (Educated Nannies&#8482; -> Educated Nannies™).
	 *
	 * @return string
	 */
	public static function site_name() {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	public static function form_url( $config ) {
		return home_url( $config['form_url'] );
	}

	/**
	 * Absolute URL of the resume page.
	 *
	 * @param array $args Query args.
	 *
	 * @return string
	 */
	public static function page_url( $args = array() ) {
		return add_query_arg( $args, home_url( '/' . self::PAGE_PATH . '/' ) );
	}

	public static function boot() {
		if ( ! class_exists( 'GFForms' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'missing_dependencies_notice' ) );

			return;
		}

		self::maybe_upgrade_db();

		Trigger::init();
		Resume_Page::init();
		Lifecycle::init();
		Frontend::init();
		Readiness::init();

		if ( ! Gpasc::available() || ! Spam::zero_spam_available() ) {
			add_action( 'admin_notices', array( __CLASS__, 'missing_dependencies_notice' ) );
		}
	}

	public static function missing_dependencies_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$missing = array();
		if ( ! class_exists( 'GFForms' ) ) {
			$missing[] = 'Gravity Forms';
		}
		if ( ! Gpasc::available() ) {
			$missing[] = 'GP Advanced Save & Continue';
		}
		if ( ! Spam::zero_spam_available() ) {
			$missing[] = 'Gravity Forms Zero Spam';
		}

		if ( ! $missing ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: comma-separated plugin names */
					__( 'EN Application Resume needs these plugins active and will not send resume emails without them: %s.', 'en-application-resume' ),
					implode( ', ', $missing )
				)
			)
		);
	}

	public static function activate() {
		Store::install();

		Resume_Page::register_rewrite();
		flush_rewrite_rules();

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );

		// Our rule is still registered during this request, so force a rebuild on the next load instead of flushing now.
		delete_option( 'rewrite_rules' );
	}

	private static function maybe_upgrade_db() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			Store::install();
		}
	}

	/**
	 * Days Gravity Forms keeps a draft after its last save. Site-wide in GF (default 30, changeable only
	 * with the gform_incomplete_submissions_expiration_days filter). Read, never set, by this plugin.
	 *
	 * @return int
	 */
	public static function draft_days() {
		return max( 1, (int) apply_filters( 'gform_incomplete_submissions_expiration_days', 30 ) );
	}

	/**
	 * Current UTC time in MySQL format.
	 *
	 * @param int $offset Seconds to add.
	 *
	 * @return string
	 */
	public static function now( $offset = 0 ) {
		return gmdate( 'Y-m-d H:i:s', time() + $offset );
	}

	public static function client_ip() {
		return class_exists( 'GFFormsModel' ) ? (string) \GFFormsModel::get_ip() : (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
	}

	/**
	 * Generates a URL-safe random secret (32 bytes, base64url).
	 *
	 * @return string
	 */
	public static function random_secret() {
		return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
	}

	/**
	 * Strips anything that cannot appear in a secret generated by random_secret().
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	public static function clean_secret( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		return substr( preg_replace( '/[^A-Za-z0-9_-]/', '', $value ), 0, 64 );
	}

	public static function hash_secret( $secret ) {
		return hash( 'sha256', $secret );
	}

	/**
	 * Writes to the Gravity Forms debug log (Forms > Settings > Logging > Gravity Forms core).
	 *
	 * @param string $message
	 */
	public static function log( $message ) {
		if ( class_exists( 'GFCommon' ) ) {
			\GFCommon::log_debug( 'EN Application Resume: ' . $message );
		}
	}
}
