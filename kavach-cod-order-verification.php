<?php
/**
 * Plugin Name:          Kavach COD Order Verification for WooCommerce
 * Plugin URI:           https://wordpress.org/plugins/kavach-cod-order-verification/
 * Description:          Cut fake and impulse cash-on-delivery orders: buyers confirm their COD order by email, on the thank-you page or on WhatsApp before you ship. Unconfirmed orders are cancelled automatically.
 * Version:              1.0.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Upaya Labs
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          kavach-cod-order-verification
 * WC requires at least: 8.5
 * WC tested up to:      11.3
 *
 * @package Upaya_CODC
 */

defined( 'ABSPATH' ) || exit;

define( 'UPAYA_CODC_VERSION', '1.0.0' );
define( 'UPAYA_CODC_FILE', __FILE__ );
define( 'UPAYA_CODC_DIR', plugin_dir_path( __FILE__ ) );
define( 'UPAYA_CODC_URL', plugin_dir_url( __FILE__ ) );

require_once UPAYA_CODC_DIR . 'includes/class-upaya-codc-settings.php';
require_once UPAYA_CODC_DIR . 'includes/class-upaya-codc-status.php';
require_once UPAYA_CODC_DIR . 'includes/class-upaya-codc-token.php';
require_once UPAYA_CODC_DIR . 'includes/class-upaya-codc-limiter.php';
require_once UPAYA_CODC_DIR . 'includes/class-upaya-codc-stats.php';
require_once UPAYA_CODC_DIR . 'includes/class-upaya-codc-orders.php';
require_once UPAYA_CODC_DIR . 'includes/class-upaya-codc-emails.php';
require_once UPAYA_CODC_DIR . 'includes/class-upaya-codc-frontend.php';
require_once UPAYA_CODC_DIR . 'includes/class-upaya-codc-install.php';
require_once UPAYA_CODC_DIR . 'includes/class-upaya-codc-admin.php';
require_once UPAYA_CODC_DIR . 'includes/class-upaya-codc-plugin.php';

register_activation_hook( __FILE__, array( 'Upaya_CODC_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Upaya_CODC_Install', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', UPAYA_CODC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', UPAYA_CODC_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'Upaya_CODC_Plugin', 'instance' ), 20 );
