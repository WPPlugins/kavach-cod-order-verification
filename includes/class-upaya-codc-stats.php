<?php
/**
 * Numbers for the settings screen.
 *
 * @package Upaya_CODC
 */

defined( 'ABSPATH' ) || exit;

/**
 * Counts what happened to COD orders that needed confirmation, from the outcome stored
 * on each order. Count queries only (HPOS and legacy storage), cached until something changes.
 */
final class Upaya_CODC_Stats {

	/**
	 * Transient holding the last result.
	 */
	const CACHE = 'upaya_codc_stats';

	/**
	 * Stats for orders created in the last N days.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	public static function get( $days = 30 ) {
		$days   = max( 1, (int) $days );
		$stats  = get_transient( self::CACHE );
		$cached = is_array( $stats ) && isset( $stats['days'], $stats['time'] ) && $days === (int) $stats['days'] && (int) $stats['time'] > time() - HOUR_IN_SECONDS;

		if ( ! $cached ) {
			$since = time() - $days * DAY_IN_SECONDS;
			$stats = array(
				'days'            => $days,
				'time'            => time(),
				'needed'          => self::count( $since, array() ),
				'waiting'         => self::count( $since, array( Upaya_CODC_Orders::AWAITING ) ),
				'confirmed'       => self::count( $since, array( Upaya_CODC_Orders::CONFIRMED, Upaya_CODC_Orders::ADMIN_CONFIRMED ) ),
				'store_confirmed' => self::count( $since, array( Upaya_CODC_Orders::ADMIN_CONFIRMED ) ),
				'cancelled'       => self::count( $since, array( Upaya_CODC_Orders::CANCELLED ) ),
				'auto_cancelled'  => self::count( $since, array( Upaya_CODC_Orders::AUTO_CANCELLED ) ),
				'store_cancelled' => self::count( $since, array( Upaya_CODC_Orders::ADMIN_CANCELLED ) ),
			);
			set_transient( self::CACHE, $stats, HOUR_IN_SECONDS );
		}

		// Confirmation rate among orders that got an answer or timed out.
		$decided       = $stats['needed'] - $stats['waiting'];
		$stats['rate'] = $decided > 0 ? round( 100 * $stats['confirmed'] / $decided, 1 ) : null;

		// Parcels that would have gone out and most likely come back unpaid.
		$stats['parcels_saved'] = $stats['cancelled'] + $stats['auto_cancelled'];
		$stats['money_saved']   = $stats['parcels_saved'] * max( 0, (float) Upaya_CODC_Settings::get( 'rto_cost' ) );
		return $stats;
	}

	/**
	 * Orders created since a time whose outcome is one of the given values (any outcome when empty).
	 *
	 * @param int      $since    Unix time.
	 * @param string[] $outcomes Outcomes.
	 * @return int
	 */
	private static function count( $since, array $outcomes ) {
		$args = array(
			'type'         => 'shop_order',
			'date_created' => '>=' . (int) $since,
			'limit'        => 1,
			'paginate'     => true,
			'return'       => 'ids',
			'meta_key'     => Upaya_CODC_Orders::META_OUTCOME, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Count query on the settings screen only, cached.
		);
		if ( $outcomes ) {
			$args['meta_value']   = $outcomes; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Count query on the settings screen only, cached.
			$args['meta_compare'] = 'IN';
		} else {
			$args['meta_compare'] = 'EXISTS';
		}
		$result = wc_get_orders( $args );
		return is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;
	}

	/**
	 * Forgets the cached numbers (called whenever an outcome changes).
	 */
	public static function flush() {
		delete_transient( self::CACHE );
	}
}
