<?php
/**
 * Customer email, plain text: please confirm your cash on delivery order (also used for the reminder).
 *
 * Override it by copying it to yourtheme/woocommerce/emails/plain/upaya-codc-confirm.php.
 *
 * @package Upaya_CODC\Templates
 * @version 1.0.0
 *
 * @var WC_Order $order              Order.
 * @var string   $email_heading      Heading.
 * @var string   $additional_content Text from the email settings.
 * @var bool     $sent_to_admin      Always false.
 * @var bool     $plain_text         Always true here.
 * @var WC_Email $email              Email object.
 * @var bool     $is_reminder        Whether this is the reminder.
 * @var string   $confirm_url        Confirm link.
 * @var string   $cancel_url         Cancel link.
 * @var string   $deadline           Date and time of automatic cancellation, or an empty string.
 */

defined( 'ABSPATH' ) || exit;

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
echo esc_html( wp_strip_all_tags( $email_heading ) );
echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

if ( $order->get_billing_first_name() ) {
	/* translators: %s: customer first name */
	echo sprintf( esc_html__( 'Hi %s,', 'kavach-cod-order-verification' ), esc_html( $order->get_billing_first_name() ) ) . "\n\n";
} else {
	echo esc_html__( 'Hi,', 'kavach-cod-order-verification' ) . "\n\n";
}

if ( $is_reminder ) {
	/* translators: %s: order number */
	echo sprintf( esc_html__( 'Your order #%s is still waiting for your confirmation. We ship cash on delivery orders only after they are confirmed.', 'kavach-cod-order-verification' ), esc_html( $order->get_order_number() ) ) . "\n\n";
} else {
	/* translators: %s: order number */
	echo sprintf( esc_html__( 'Thank you for your order #%s. You chose to pay cash on delivery, so please confirm the order and we will ship it.', 'kavach-cod-order-verification' ), esc_html( $order->get_order_number() ) ) . "\n\n";
}

echo esc_html__( 'Confirm my order:', 'kavach-cod-order-verification' ) . "\n" . esc_url_raw( $confirm_url ) . "\n\n";
echo esc_html__( 'Cancel this order:', 'kavach-cod-order-verification' ) . "\n" . esc_url_raw( $cancel_url ) . "\n\n";

if ( $deadline ) {
	/* translators: %s: date and time */
	echo sprintf( esc_html__( 'If the order is not confirmed by %s, it will be cancelled automatically.', 'kavach-cod-order-verification' ), esc_html( $deadline ) ) . "\n\n";
}

echo esc_html__( 'Did not place this order, or changed your mind? Use the cancel link above. You do not have to pay anything.', 'kavach-cod-order-verification' ) . "\n\n";

echo "----------------------------------------\n\n";

do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email hook.

echo "\n----------------------------------------\n\n";

do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email hook.
do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email hook.

echo "\n\n----------------------------------------\n\n";

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) );
	echo "\n\n----------------------------------------\n\n";
}

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email hook.
