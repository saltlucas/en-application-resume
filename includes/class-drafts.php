<?php
/**
 * Read-only checks against Gravity Forms' draft table.
 */

namespace EN_Resume;

defined( 'ABSPATH' ) || exit;

class Drafts {

	/**
	 * Whether a draft still exists for this form and has not passed its expiry.
	 *
	 * Gravity Forms resets date_created on every save, so it is the last-saved time.
	 *
	 * @param string $resume_token
	 * @param int    $form_id
	 *
	 * @return bool
	 */
	public static function exists( $resume_token, $form_id ) {
		global $wpdb;

		if ( '' === (string) $resume_token || ! class_exists( 'GFFormsModel' ) ) {
			return false;
		}

		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT form_id, date_created FROM %i WHERE uuid = %s',
				\GFFormsModel::get_draft_submissions_table_name(),
				$resume_token
			)
		);

		if ( ! $row || (int) $row->form_id !== (int) $form_id ) {
			return false;
		}

		if ( strtotime( $row->date_created . ' UTC' ) < time() - Plugin::draft_days() * DAY_IN_SECONDS ) {
			return false;
		}

		return true;
	}
}
