<?php
/**
 * Email: please confirm your cash-on-delivery order.
 *
 * @package Upaya_CODC
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sent to the customer when an order enters "COD awaiting confirmation".
 * Editable under WooCommerce > Settings > Emails.
 */
class Upaya_CODC_Email_Confirm extends Upaya_CODC_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id          = 'upaya_codc_confirm';
		$this->title       = __( 'COD order confirmation', 'kavach-cod-order-verification' );
		$this->description = __( 'Sent to customers when their cash on delivery order needs confirmation. It has big "Confirm my order" and "Cancel this order" buttons.', 'kavach-cod-order-verification' );
		$this->setup();

		add_action( 'woocommerce_order_status_' . Upaya_CODC_Status::SLUG . '_notification', array( $this, 'trigger_on_status' ), 10, 2 );

		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Please confirm your {site_title} order #{order_number}', 'kavach-cod-order-verification' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Please confirm your order', 'kavach-cod-order-verification' );
	}

	/**
	 * Sent automatically when an order enters "COD awaiting confirmation".
	 *
	 * @param int            $order_id Order ID.
	 * @param WC_Order|false $order    Order.
	 */
	public function trigger_on_status( $order_id, $order = false ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( $order instanceof WC_Order && $this->trigger( $order->get_id(), $order ) && ! Upaya_CODC_Emails::woocommerce_notes_emails() ) {
			$order->add_order_note( __( 'COD confirmation email sent to the customer.', 'kavach-cod-order-verification' ) );
		}
	}
}
