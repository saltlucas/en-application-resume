<?php
/**
 * Email address helpers.
 */

namespace EN_Resume;

defined( 'ABSPATH' ) || exit;

class Email {

	/**
	 * @param mixed $value
	 *
	 * @return string Trimmed, lowercased address, or '' if not a string.
	 */
	public static function normalize( $value ) {
		return is_string( $value ) ? strtolower( trim( $value ) ) : '';
	}

	/**
	 * Valid format and a domain that can receive mail (MX, falling back to A/AAAA). Catches typos such
	 * as gmial.com. DNS results are cached for a day.
	 *
	 * @param string $email Normalized address.
	 *
	 * @return bool
	 */
	public static function is_deliverable( $email ) {
		if ( '' === $email || strlen( $email ) > 191 || ! is_email( $email ) ) {
			return false;
		}

		$domain = substr( strrchr( $email, '@' ), 1 );
		if ( ! $domain ) {
			return false;
		}

		if ( ! function_exists( 'checkdnsrr' ) ) {
			return true;
		}

		$cache_key = 'en_resume_mx_' . md5( $domain );
		$cached    = get_transient( $cache_key );
		if ( 'y' === $cached || 'n' === $cached ) {
			return 'y' === $cached;
		}

		$fqdn = rtrim( $domain, '.' ) . '.';
		$ok   = checkdnsrr( $fqdn, 'MX' ) || checkdnsrr( $fqdn, 'A' ) || checkdnsrr( $fqdn, 'AAAA' );

		set_transient( $cache_key, $ok ? 'y' : 'n', DAY_IN_SECONDS );

		return $ok;
	}

	/**
	 * j•••@gmail.com
	 *
	 * @param string $email
	 *
	 * @return string
	 */
	public static function mask( $email ) {
		$at = strrpos( $email, '@' );
		if ( false === $at || $at < 1 ) {
			return '•••';
		}

		return substr( $email, 0, 1 ) . '•••' . substr( $email, $at );
	}
}
