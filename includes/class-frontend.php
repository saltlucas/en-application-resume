<?php
/**
 * Loads the browser script on configured forms.
 */

namespace EN_Resume;

defined( 'ABSPATH' ) || exit;

class Frontend {

	const HANDLE = 'en-application-resume';

	public static function init() {
		add_action( 'gform_enqueue_scripts', array( __CLASS__, 'enqueue' ), 10, 2 );
	}

	/**
	 * @param array $form
	 * @param bool  $is_ajax
	 */
	public static function enqueue( $form, $is_ajax ) {
		$form_id = (int) rgar( $form, 'id' );
		$config  = Plugin::form_config( $form_id );

		if ( ! $config || is_admin() ) {
			return;
		}

		static $configured = array();

		if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
			wp_register_script( self::HANDLE, EN_RESUME_URL . 'assets/en-resume.js', array( 'jquery' ), EN_RESUME_VERSION, true );
		}

		if ( empty( $configured ) ) {
			wp_add_inline_script(
				self::HANDLE,
				'window.enResume = window.enResume || { forms: {} }; window.enResume.ajaxUrl = ' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ';',
				'before'
			);
		}

		if ( empty( $configured[ $form_id ] ) ) {
			wp_add_inline_script(
				self::HANDLE,
				sprintf( 'window.enResume.forms[%d] = %s;', $form_id, wp_json_encode( array( 'emailField' => $config['email_field'] ) ) ),
				'before'
			);
			$configured[ $form_id ] = true;
		}

		wp_enqueue_script( self::HANDLE );
	}
}
