<?php
/**
 * Plugin Name:       EN Application Resume
 * Description:       Emails applicants a resume link once they pass the email question on configured Conversational Forms, and lets them return on any device through a one-time sign-in link. Works on top of GP Advanced Save & Continue and Gravity Forms Zero Spam.
 * Version:           0.1.2
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Educated Nannies
 * Text Domain:       en-application-resume
 */

defined( 'ABSPATH' ) || exit;

define( 'EN_RESUME_VERSION', '0.1.2' );
define( 'EN_RESUME_FILE', __FILE__ );
define( 'EN_RESUME_DIR', plugin_dir_path( __FILE__ ) );
define( 'EN_RESUME_URL', plugin_dir_url( __FILE__ ) );

require_once EN_RESUME_DIR . 'includes/class-plugin.php';
require_once EN_RESUME_DIR . 'includes/class-store.php';
require_once EN_RESUME_DIR . 'includes/class-drafts.php';
require_once EN_RESUME_DIR . 'includes/class-gpasc.php';
require_once EN_RESUME_DIR . 'includes/class-limiter.php';
require_once EN_RESUME_DIR . 'includes/class-email.php';
require_once EN_RESUME_DIR . 'includes/class-spam.php';
require_once EN_RESUME_DIR . 'includes/class-mailer.php';
require_once EN_RESUME_DIR . 'includes/class-trigger.php';
require_once EN_RESUME_DIR . 'includes/class-resume-page.php';
require_once EN_RESUME_DIR . 'includes/class-lifecycle.php';
require_once EN_RESUME_DIR . 'includes/class-frontend.php';
require_once EN_RESUME_DIR . 'includes/class-readiness.php';

// The per-form settings tab is a Gravity Forms add-on, so it loads once Gravity Forms has.
add_action(
	'gform_loaded',
	static function () {
		require_once EN_RESUME_DIR . 'includes/class-addon.php';
		\GFAddOn::register( 'EN_Resume\\Addon' );
	},
	5
);

register_activation_hook( __FILE__, array( 'EN_Resume\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'EN_Resume\\Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'EN_Resume\\Plugin', 'boot' ), 20 );
