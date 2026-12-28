<?php
/**
 * The plugin's table: one row per (form, draft, email address).
 */

namespace EN_Resume;

defined( 'ABSPATH' ) || exit;

class Store {

	const STATUS_ACTIVE     = 'active';
	const STATUS_SUPERSEDED = 'superseded';
	const STATUS_SUBMITTED  = 'submitted';
	const STATUS_EXPIRED    = 'expired';

	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'en_application_drafts';
	}

	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		// dbDelta needs two spaces after PRIMARY KEY.
		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			form_id int(10) unsigned NOT NULL,
			resume_token varchar(40) NOT NULL,
			email varchar(191) NOT NULL,
			resume_key_hash char(64) NOT NULL,
			magic_token_hash char(64) DEFAULT NULL,
			magic_expires datetime DEFAULT NULL,
			status varchar(20) NOT NULL DEFAULT 'active',
			email_sent_at datetime DEFAULT NULL,
			reminders_sent smallint(5) unsigned NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			updated datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY resume_key_hash (resume_key_hash),
			UNIQUE KEY draft_email (form_id,resume_token,email),
			KEY resume_token (resume_token),
			KEY form_email (form_id,email),
			KEY status (status)
		) {$charset};";

		dbDelta( $sql );

		update_option( Plugin::DB_VERSION_OPTION, Plugin::DB_VERSION, false );
	}

	/**
	 * @param string $resume_key Plain resume key from the emailed URL.
	 *
	 * @return object|null
	 */
	public static function find_by_key( $resume_key ) {
		global $wpdb;

		if ( '' === $resume_key ) {
			return null;
		}

		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE resume_key_hash = %s', self::table(), Plugin::hash_secret( $resume_key ) )
		);
	}

	/**
	 * @return object|null
	 */
	public static function find( $form_id, $resume_token, $email ) {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE form_id = %d AND resume_token = %s AND email = %s',
				self::table(),
				$form_id,
				$resume_token,
				$email
			)
		);
	}

	/**
	 * Whether anyone has been sent a resume email for this draft.
	 *
	 * @return bool
	 */
	public static function token_is_claimed( $form_id, $resume_token ) {
		global $wpdb;

		return (bool) $wpdb->get_var(
			$wpdb->prepare( 'SELECT 1 FROM %i WHERE form_id = %d AND resume_token = %s LIMIT 1', self::table(), $form_id, $resume_token )
		);
	}

	/**
	 * Inserts an active row with a new resume key.
	 *
	 * @return array{id:int, key:string}|null Null if the row already exists or the insert failed.
	 */
	public static function create( $form_id, $resume_token, $email ) {
		global $wpdb;

		$key = Plugin::random_secret();
		$now = Plugin::now();

		$inserted = $wpdb->insert(
			self::table(),
			array(
				'form_id'         => $form_id,
				'resume_token'    => $resume_token,
				'email'           => $email,
				'resume_key_hash' => Plugin::hash_secret( $key ),
				'status'          => self::STATUS_ACTIVE,
				'created'         => $now,
				'updated'         => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return null;
		}

		return array(
			'id'  => (int) $wpdb->insert_id,
			'key' => $key,
		);
	}

	/**
	 * Updates columns on a row. Pass null to set a column to NULL.
	 *
	 * @param int   $id
	 * @param array $data
	 */
	public static function update( $id, array $data ) {
		global $wpdb;

		$data['updated'] = Plugin::now();

		$sets   = array();
		$values = array( self::table() );
		foreach ( $data as $column => $value ) {
			$column = preg_replace( '/[^a-z_]/', '', $column );
			if ( null === $value ) {
				$sets[] = "`{$column}` = NULL";
			} else {
				$sets[]   = "`{$column}` = %s";
				$values[] = $value;
			}
		}
		$values[] = (int) $id;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Column names are sanitized above.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET ' . implode( ', ', $sets ) . ' WHERE id = %d', $values ) );
	}

	public static function delete( $id ) {
		global $wpdb;

		$wpdb->delete( self::table(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Marks every other active row for this draft as superseded, which disables their resume links.
	 */
	public static function supersede_others( $form_id, $resume_token, $keep_id ) {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, magic_token_hash = NULL, magic_expires = NULL, updated = %s
				WHERE form_id = %d AND resume_token = %s AND id <> %d AND status = %s',
				self::table(),
				self::STATUS_SUPERSEDED,
				Plugin::now(),
				$form_id,
				$resume_token,
				$keep_id,
				self::STATUS_ACTIVE
			)
		);
	}

	public static function mark_submitted_by_token( $form_id, $resume_token ) {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, magic_token_hash = NULL, magic_expires = NULL, updated = %s
				WHERE form_id = %d AND resume_token = %s AND status IN (%s, %s)',
				self::table(),
				self::STATUS_SUBMITTED,
				Plugin::now(),
				$form_id,
				$resume_token,
				self::STATUS_ACTIVE,
				self::STATUS_SUPERSEDED
			)
		);
	}

	public static function mark_submitted_by_email( $form_id, $email ) {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET status = %s, magic_token_hash = NULL, magic_expires = NULL, updated = %s
				WHERE form_id = %d AND email = %s AND status = %s',
				self::table(),
				self::STATUS_SUBMITTED,
				Plugin::now(),
				$form_id,
				$email,
				self::STATUS_ACTIVE
			)
		);
	}

	/**
	 * @return object[] Active rows with id greater than $after_id.
	 */
	public static function active_rows( $after_id, $limit = 200 ) {
		global $wpdb;

		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, form_id, resume_token FROM %i WHERE status = %s AND id > %d ORDER BY id ASC LIMIT %d',
				self::table(),
				self::STATUS_ACTIVE,
				$after_id,
				$limit
			)
		);
	}

	/**
	 * Deletes rows that are no longer active and have not changed in $days days.
	 */
	public static function purge( $days ) {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE status <> %s AND updated < %s',
				self::table(),
				self::STATUS_ACTIVE,
				Plugin::now( -1 * $days * DAY_IN_SECONDS )
			)
		);
	}
}
