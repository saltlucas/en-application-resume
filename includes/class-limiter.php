<?php
/**
 * Fixed-window rate limits stored in transients.
 */

namespace EN_Resume;

defined( 'ABSPATH' ) || exit;

class Limiter {

	/**
	 * @return array<string, array{0:int, 1:int}> Limit name => [max, window in seconds].
	 */
	public static function limits() {
		$defaults = array(
			'resume_per_recipient' => array( 3, DAY_IN_SECONDS ),
			'resume_per_ip'        => array( 10, HOUR_IN_SECONDS ),
			'signin_per_key_short' => array( 3, 15 * MINUTE_IN_SECONDS ),
			'signin_per_key_day'   => array( 10, DAY_IN_SECONDS ),
			'page_post_per_ip'     => array( 20, HOUR_IN_SECONDS ),
			'emails_sitewide'      => array( 300, DAY_IN_SECONDS ),
		);

		/**
		 * Filters the rate limits. Each value is [max, window in seconds].
		 *
		 * @param array $limits
		 */
		return apply_filters( 'en_resume_limits', $defaults );
	}

	/**
	 * Checks every limit and, only if none is exceeded, counts one hit against each.
	 *
	 * @param array $checks List of [limit name, identifier].
	 *
	 * @return bool True if allowed.
	 */
	public static function attempt( array $checks ) {
		$limits = self::limits();
		$now    = time();
		$state  = array();

		foreach ( $checks as $check ) {
			list( $name, $identifier ) = $check;
			if ( ! isset( $limits[ $name ] ) ) {
				continue;
			}

			list( $max, $window ) = $limits[ $name ];

			$key  = 'en_rl_' . md5( $name . '|' . $identifier );
			$data = get_transient( $key );

			if ( ! is_array( $data ) || empty( $data['reset'] ) || $data['reset'] <= $now ) {
				$data = array(
					'count' => 0,
					'reset' => $now + (int) $window,
				);
			}

			if ( $data['count'] >= (int) $max ) {
				Plugin::log( sprintf( 'Rate limit "%s" reached.', $name ) );

				return false;
			}

			$state[ $key ] = $data;
		}

		foreach ( $state as $key => $data ) {
			$data['count']++;
			set_transient( $key, $data, max( 1, $data['reset'] - $now ) );
		}

		return true;
	}
}
