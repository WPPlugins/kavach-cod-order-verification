<?php
/**
 * Bootstraps the plugin once WooCommerce is loaded.
 *
 * @package Upaya_CODC
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
final class Upaya_CODC_Plugin {

	/**
	 * Single instance.
	 *
	 * @var Upaya_CODC_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Returns the single instance.
	 *
	 * @return Upaya_CODC_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wires everything up.
	 */
	private function __construct() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_woocommerce_notice' ) );
			return;
		}

		Upaya_CODC_Install::schedule();
		Upaya_CODC_Status::init();
		Upaya_CODC_Orders::init();
		Upaya_CODC_Emails::init();
		Upaya_CODC_Frontend::init();

		if ( is_admin() ) {
			Upaya_CODC_Admin::init();
		}
	}

	/**
	 * Shown when WooCommerce is not active, on the Plugins screen only.
	 */
	public function missing_woocommerce_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Kavach COD Order Verification needs WooCommerce to be installed and active.', 'kavach-cod-order-verification' ) . '</p></div>';
	}
}
