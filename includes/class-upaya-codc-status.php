<?php
/**
 * The "COD awaiting confirmation" order status.
 *
 * @package Upaya_CODC
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the custom order status and makes it visible and editable everywhere
 * WooCommerce lists order statuses.
 */
final class Upaya_CODC_Status {

	/**
	 * Status slug as WooCommerce uses it in code ($order->get_status()).
	 */
	const SLUG = 'codc-pending';

	/**
	 * Status key as stored (with the wc- prefix).
	 */
	const KEY = 'wc-codc-pending';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_register_shop_order_post_statuses', array( __CLASS__, 'register' ) );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'add_to_list' ) );
		add_filter( 'bulk_actions-edit-shop_order', array( __CLASS__, 'bulk_status_action' ), 20 );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'bulk_status_action' ), 20 );
		add_filter( 'woocommerce_menu_order_count', array( __CLASS__, 'menu_count' ) );
		add_filter( 'woocommerce_analytics_settings_default_actionable_order_statuses', array( __CLASS__, 'actionable' ) );
		add_filter( 'woocommerce_valid_order_statuses_for_cancel', array( __CLASS__, 'customer_can_cancel' ), 10, 2 );
	}

	/**
	 * Human label.
	 *
	 * @return string
	 */
	public static function label() {
		return _x( 'COD awaiting confirmation', 'Order status', 'kavach-cod-order-verification' );
	}

	/**
	 * Registers the post status together with WooCommerce's own statuses.
	 *
	 * @param array $statuses Statuses.
	 * @return array
	 */
	public static function register( $statuses ) {
		$statuses[ self::KEY ] = array(
			'label'                     => self::label(),
			'public'                    => false,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: number of orders */
			'label_count'               => _n_noop( 'COD awaiting confirmation <span class="count">(%s)</span>', 'COD awaiting confirmation <span class="count">(%s)</span>', 'kavach-cod-order-verification' ),
		);
		return $statuses;
	}

	/**
	 * Adds the status to WooCommerce's list, right after "Pending payment".
	 *
	 * @param array $statuses Statuses.
	 * @return array
	 */
	public static function add_to_list( $statuses ) {
		$out = array();
		foreach ( $statuses as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'wc-pending' === $key ) {
				$out[ self::KEY ] = self::label();
			}
		}
		if ( ! isset( $out[ self::KEY ] ) ) {
			$out[ self::KEY ] = self::label();
		}
		return $out;
	}

	/**
	 * "Change status to COD awaiting confirmation" in the orders list bulk actions.
	 * WooCommerce itself handles mark_* actions for registered statuses.
	 *
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public static function bulk_status_action( $actions ) {
		if ( ! is_array( $actions ) ) {
			return $actions;
		}
		$actions[ 'mark_' . self::SLUG ] = __( 'Change status to COD awaiting confirmation', 'kavach-cod-order-verification' );
		return $actions;
	}

	/**
	 * Number of orders waiting for the customer's confirmation (cached by WooCommerce).
	 *
	 * @return int
	 */
	public static function count() {
		return (int) wc_orders_count( self::SLUG );
	}

	/**
	 * Adds waiting orders to the count bubble on the WooCommerce > Orders menu.
	 *
	 * @param int $count Processing orders.
	 * @return int
	 */
	public static function menu_count( $count ) {
		/**
		 * Filters whether orders awaiting COD confirmation are counted in the Orders menu bubble.
		 *
		 * @param bool $include Default true.
		 */
		if ( ! apply_filters( 'upaya_codc_count_in_menu', true ) ) {
			return $count;
		}
		return (int) $count + self::count();
	}

	/**
	 * Marks the status as "actionable" in WooCommerce Analytics and the activity panel
	 * (until the store owner saves their own choice there).
	 *
	 * @param array $statuses Statuses without the wc- prefix.
	 * @return array
	 */
	public static function actionable( $statuses ) {
		if ( is_array( $statuses ) && ! in_array( self::SLUG, $statuses, true ) ) {
			$statuses[] = self::SLUG;
		}
		return $statuses;
	}

	/**
	 * Lets customers cancel an order awaiting confirmation from My Account > Orders.
	 *
	 * @param array $statuses Statuses that can be cancelled.
	 * @return array
	 */
	public static function customer_can_cancel( $statuses ) {
		if ( is_array( $statuses ) && ! in_array( self::SLUG, $statuses, true ) ) {
			$statuses[] = self::SLUG;
		}
		return $statuses;
	}
}
