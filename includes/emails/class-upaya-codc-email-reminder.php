<?php
/**
 * Email: reminder to confirm a cash-on-delivery order.
 *
 * @package Upaya_CODC
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sent once by the hourly job when an order is still awaiting confirmation after the
 * reminder delay. Editable under WooCommerce > Settings > Emails.
 */
class Upaya_CODC_Email_Reminder extends Upaya_CODC_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id          = 'upaya_codc_reminder';
		$this->title       = __( 'COD order confirmation reminder', 'kavach-cod-order-verification' );
		$this->description = __( 'Sent once to customers who have not confirmed their cash on delivery order after the reminder delay set in WooCommerce > COD Verification.', 'kavach-cod-order-verification' );
		$this->is_reminder = true;
		$this->setup();

		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Reminder: please confirm your {site_title} order #{order_number}', 'kavach-cod-order-verification' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Your order is waiting for your confirmation', 'kavach-cod-order-verification' );
	}
}
