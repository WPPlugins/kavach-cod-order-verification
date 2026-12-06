<?php
/**
 * Activation, deactivation and the hourly schedule.
 *
 * @package Upaya_CODC
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sets up default settings and the hourly job.
 */
final class Upaya_CODC_Install {

	/**
	 * Runs on plugin activation.
	 */
	public static function activate() {
		Upaya_CODC_Settings::secret();
		if ( false === get_option( Upaya_CODC_Settings::OPTION ) ) {
			add_option( Upaya_CODC_Settings::OPTION, Upaya_CODC_Settings::defaults() );
		}
		self::schedule();
	}

	/**
	 * Runs on plugin deactivation. Orders are left as they are (see the readme FAQ).
	 */
	public static function deactivate() {
		wp_unschedule_hook( Upaya_CODC_Orders::CRON_HOOK );
	}

	/**
	 * Makes sure the hourly job is scheduled.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( Upaya_CODC_Orders::CRON_HOOK ) ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'hourly', Upaya_CODC_Orders::CRON_HOOK );
		}
	}
}
