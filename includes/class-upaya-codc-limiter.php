<?php
/**
 * Rate limits and a short per-order lock for the confirm/cancel page.
 *
 * @package Upaya_CODC
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keeps one visitor from hammering the confirm page, and stops a double click from
 * confirming or cancelling the same order twice at the same moment.
 *
 * Counters live in transients named after a salted hash of the IP address, so no IP
 * address is stored. The limits are generous because many mobile customers share one
 * public IP address (carrier-grade NAT); the signed token is the real protection.
 */
final class Upaya_CODC_Limiter {

	/**
	 * Limits.
	 *
	 * @return array{requests:int,requests_window:int,failures:int,failures_window:int}
	 */
	private static function limits() {
		/**
		 * Filters the rate limits of the confirm page.
		 *
		 * @param array $limits requests per requests_window seconds, invalid links (failures) per failures_window seconds.
		 */
		$limits = (array) apply_filters(
			'upaya_codc_rate_limits',
			array(
				'requests'        => 300,
				'requests_window' => 10 * MINUTE_IN_SECONDS,
				'failures'        => 20,
				'failures_window' => HOUR_IN_SECONDS,
			)
		);
		return array(
			'requests'        => max( 1, (int) ( $limits['requests'] ?? 300 ) ),
			'requests_window' => max( 60, (int) ( $limits['requests_window'] ?? 600 ) ),
			'failures'        => max( 1, (int) ( $limits['failures'] ?? 20 ) ),
			'failures_window' => max( 60, (int) ( $limits['failures_window'] ?? 3600 ) ),
		);
	}

	/**
	 * The visitor's IP address as WooCommerce detects it.
	 *
	 * @return string
	 */
	private static function ip() {
		$ip = class_exists( 'WC_Geolocation' ) ? WC_Geolocation::get_ip_address() : '';
		/**
		 * Filters the IP address used to rate-limit the confirm page.
		 *
		 * @param string $ip IP address.
		 */
		return (string) apply_filters( 'upaya_codc_client_ip', $ip );
	}

	/**
	 * Transient name of a counter.
	 *
	 * @param string $bucket requests or failures.
	 * @return string
	 */
	private static function key( $bucket ) {
		return 'upaya_codc_rl_' . $bucket . '_' . md5( self::ip() . '|' . wp_salt( 'nonce' ) );
	}

	/**
	 * Current value of a counter.
	 *
	 * @param string $bucket Bucket.
	 * @return int
	 */
	private static function value( $bucket ) {
		$data = get_transient( self::key( $bucket ) );
		return is_array( $data ) && isset( $data['n'], $data['until'] ) && (int) $data['until'] >= time() ? (int) $data['n'] : 0;
	}

	/**
	 * Adds one to a fixed-window counter.
	 *
	 * @param string $bucket Bucket.
	 * @param int    $window Window length in seconds.
	 * @return int New value.
	 */
	private static function hit( $bucket, $window ) {
		$key  = self::key( $bucket );
		$data = get_transient( $key );
		if ( ! is_array( $data ) || ! isset( $data['n'], $data['until'] ) || (int) $data['until'] < time() ) {
			$data = array(
				'n'     => 0,
				'until' => time() + $window,
			);
		}
		++$data['n'];
		set_transient( $key, $data, max( 1, (int) $data['until'] - time() ) );
		return (int) $data['n'];
	}

	/**
	 * Counts this request and says whether the visitor is over a limit.
	 *
	 * @return bool
	 */
	public static function blocked() {
		$limits = self::limits();
		if ( self::value( 'failures' ) >= $limits['failures'] ) {
			return true;
		}
		return self::hit( 'requests', $limits['requests_window'] ) > $limits['requests'];
	}

	/**
	 * Counts an invalid or tampered link.
	 */
	public static function failed() {
		self::hit( 'failures', self::limits()['failures_window'] );
	}

	/**
	 * Option name of an order lock.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	private static function lock_name( $order_id ) {
		return 'upaya_codc_lock_' . (int) $order_id;
	}

	/**
	 * Takes a short lock on an order (waits up to 3 seconds for another request to finish).
	 * Uses an atomic INSERT IGNORE on the options table, like WordPress core's upgrader lock.
	 *
	 * @param int $order_id Order ID.
	 * @return bool Whether the lock was taken.
	 */
	public static function lock( $order_id ) {
		global $wpdb;
		$name = self::lock_name( $order_id );
		for ( $try = 0; $try < 12; $try++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An atomic insert is the only way to take a lock; the value must not come from a cache.
			$taken = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $wpdb->options, $name, (string) time() ) );
			if ( $taken ) {
				return true;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the lock written above, bypassing the options cache on purpose.
			$since = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $name ) );
			if ( $since > 0 && $since < time() - 30 ) {
				self::unlock( $order_id );
				continue;
			}
			usleep( 250000 );
		}
		return false;
	}

	/**
	 * Releases an order lock.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function unlock( $order_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removes the lock row written by lock(), which never goes through the options cache.
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::lock_name( $order_id ) ), array( '%s' ) );
	}
}
