<?php
/**
 * Customer email: please confirm your cash on delivery order (also used for the reminder).
 *
 * Override it by copying it to yourtheme/woocommerce/emails/upaya-codc-confirm.php.
 *
 * @package Upaya_CODC\Templates
 * @version 1.0.0
 *
 * @var WC_Order $order              Order.
 * @var string   $email_heading      Heading.
 * @var string   $additional_content Text from the email settings.
 * @var bool     $sent_to_admin      Always false.
 * @var bool     $plain_text         Always false here.
 * @var WC_Email $email              Email object.
 * @var bool     $is_reminder        Whether this is the reminder.
 * @var string   $confirm_url        Confirm link.
 * @var string   $cancel_url         Cancel link.
 * @var string   $deadline           Date and time of automatic cancellation, or an empty string.
 * @var string   $button_color       Confirm button color.
 * @var string   $button_text_color  Confirm button text color.
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email hook.
?>

<p>
<?php
if ( $order->get_billing_first_name() ) {
	/* translators: %s: customer first name */
	printf( esc_html__( 'Hi %s,', 'kavach-cod-order-verification' ), esc_html( $order->get_billing_first_name() ) );
} else {
	esc_html_e( 'Hi,', 'kavach-cod-order-verification' );
}
?>
</p>

<p>
<?php
if ( $is_reminder ) {
	/* translators: %s: order number */
	printf( esc_html__( 'Your order #%s is still waiting for your confirmation. We ship cash on delivery orders only after they are confirmed.', 'kavach-cod-order-verification' ), esc_html( $order->get_order_number() ) );
} else {
	/* translators: %s: order number */
	printf( esc_html__( 'Thank you for your order #%s. You chose to pay cash on delivery, so please confirm the order and we will ship it.', 'kavach-cod-order-verification' ), esc_html( $order->get_order_number() ) );
}
?>
</p>

<table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin: 28px 0 24px;">
	<tr>
		<td align="center" style="padding: 0 0 14px;">
			<table role="presentation" border="0" cellpadding="0" cellspacing="0">
				<tr>
					<td align="center" bgcolor="<?php echo esc_attr( $button_color ); ?>" style="border-radius: 6px; background-color: <?php echo esc_attr( $button_color ); ?>;">
						<a href="<?php echo esc_url( $confirm_url ); ?>" style="display: inline-block; padding: 16px 40px; font-size: 18px; font-weight: bold; line-height: 24px; color: <?php echo esc_attr( $button_text_color ); ?>; text-decoration: none; border-radius: 6px;"><?php esc_html_e( 'Confirm my order', 'kavach-cod-order-verification' ); ?></a>
					</td>
				</tr>
			</table>
		</td>
	</tr>
	<tr>
		<td align="center">
			<table role="presentation" border="0" cellpadding="0" cellspacing="0">
				<tr>
					<td align="center" bgcolor="#ffffff" style="border-radius: 6px; background-color: #ffffff; border: 2px solid #c3c4c7;">
						<a href="<?php echo esc_url( $cancel_url ); ?>" style="display: inline-block; padding: 13px 34px; font-size: 16px; font-weight: bold; line-height: 22px; color: #3c434a; text-decoration: none; border-radius: 6px;"><?php esc_html_e( 'Cancel this order', 'kavach-cod-order-verification' ); ?></a>
					</td>
				</tr>
			</table>
		</td>
	</tr>
</table>

<?php if ( $deadline ) : ?>
<p>
	<?php
	/* translators: %s: date and time */
	printf( esc_html__( 'If the order is not confirmed by %s, it will be cancelled automatically.', 'kavach-cod-order-verification' ), esc_html( $deadline ) );
	?>
</p>
<?php endif; ?>

<p><?php esc_html_e( 'Did not place this order, or changed your mind? Press "Cancel this order". You do not have to pay anything.', 'kavach-cod-order-verification' ); ?></p>

<?php
do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email hook.
do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email hook.
do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email hook.

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email hook.
