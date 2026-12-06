<?php
/**
 * Shared code of the confirmation and reminder emails.
 *
 * @package Upaya_CODC
 */

defined( 'ABSPATH' ) || exit;

/**
 * Base for the customer emails with the Confirm and Cancel buttons.
 * Loaded by WooCommerce's email system (WC_Email exists at that point).
 */
abstract class Upaya_CODC_Email extends WC_Email {

	/**
	 * Whether this is the reminder.
	 *
	 * @var bool
	 */
	protected $is_reminder = false;

	/**
	 * Sets the shared properties. Call before parent::__construct().
	 */
	protected function setup() {
		$this->customer_email = true;
		$this->template_html  = 'emails/upaya-codc-confirm.php';
		$this->template_plain = 'emails/plain/upaya-codc-confirm.php';
		$this->template_base  = UPAYA_CODC_DIR . 'templates/';
		$this->placeholders   = array(
			'{order_date}'   => '',
			'{order_number}' => '',
		);
		if ( property_exists( $this, 'email_group' ) ) {
			$this->email_group = 'order-updates';
		}
	}

	/**
	 * Sends the email for an order that is still awaiting confirmation.
	 *
	 * @param int            $order_id Order ID.
	 * @param WC_Order|false $order    Order.
	 * @return bool Whether it was sent.
	 */
	public function trigger( $order_id, $order = false ) {
		$this->setup_locale();

		if ( $order_id && ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}

		$sent = false;
		if ( $order instanceof WC_Order ) {
			$this->object                         = $order;
			$this->recipient                      = $order->get_billing_email();
			$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
			$this->placeholders['{order_number}'] = $order->get_order_number();

			if ( $order->has_status( Upaya_CODC_Status::SLUG ) && $this->is_enabled() && $this->get_recipient() ) {
				$sent = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
			}
		}

		$this->restore_locale();
		return $sent;
	}

	/**
	 * Values passed to the templates.
	 *
	 * @param bool $plain_text Plain text version.
	 * @return array
	 */
	protected function template_args( $plain_text ) {
		$order    = $this->object;
		$is_order = $order instanceof WC_Order;
		$deadline = $is_order ? Upaya_CODC_Orders::cancel_at( $order ) : 0;
		$color    = sanitize_hex_color( (string) get_option( 'woocommerce_email_base_color', '#720eec' ) );
		$color    = $color ? $color : '#720eec';

		return array(
			'order'              => $order,
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => false,
			'plain_text'         => $plain_text,
			'email'              => $this,
			'is_reminder'        => $this->is_reminder,
			'confirm_url'        => $is_order ? Upaya_CODC_Token::url( $order, 'confirm' ) : home_url( '/' ),
			'cancel_url'         => $is_order ? Upaya_CODC_Token::url( $order, 'cancel' ) : home_url( '/' ),
			'deadline'           => $deadline ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $deadline ) : '',
			'button_color'       => $color,
			'button_text_color'  => wc_light_or_dark( $color, '#1e1e1e', '#ffffff' ),
		);
	}

	/**
	 * HTML content.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->template_args( false ), '', $this->template_base );
	}

	/**
	 * Plain text content.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', $this->template_base );
	}

	/**
	 * Default additional content (shown below the order details).
	 *
	 * @return string
	 */
	public function get_default_additional_content() {
		return '';
	}
}
