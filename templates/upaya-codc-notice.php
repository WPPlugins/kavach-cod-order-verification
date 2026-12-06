<?php
/**
 * "Please confirm your order" box on the order received page and on My Account > View order.
 *
 * Override it by copying it to yourtheme/woocommerce/upaya-codc-notice.php.
 *
 * @package Upaya_CODC\Templates
 * @version 1.0.0
 *
 * @var WC_Order $order        Order.
 * @var string   $title        Heading (WooCommerce > COD Verification > Texts).
 * @var string   $text         Text (WooCommerce > COD Verification > Texts).
 * @var string   $form_url     Where the Confirm button posts to.
 * @var string   $go_field     Name of the field that performs the action.
 * @var string   $src_field    Name of the source field.
 * @var string   $nonce_field  Name of the nonce field.
 * @var string   $nonce        Nonce of the form.
 * @var string   $src          thankyou or account.
 * @var string   $whatsapp_url WhatsApp link, or an empty string.
 * @var string   $deadline     Date and time of automatic cancellation, or an empty string.
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="upaya-codc-notice" aria-labelledby="upaya-codc-notice-title-<?php echo esc_attr( (string) $order->get_id() ); ?>">
	<h2 class="upaya-codc-notice__title" id="upaya-codc-notice-title-<?php echo esc_attr( (string) $order->get_id() ); ?>"><?php echo esc_html( $title ); ?></h2>
	<p class="upaya-codc-notice__text"><?php echo esc_html( $text ); ?></p>
	<div class="upaya-codc-actions">
		<form method="post" action="<?php echo esc_url( $form_url ); ?>" class="upaya-codc-form">
			<input type="hidden" name="<?php echo esc_attr( $nonce_field ); ?>" value="<?php echo esc_attr( $nonce ); ?>">
			<input type="hidden" name="<?php echo esc_attr( $go_field ); ?>" value="1">
			<input type="hidden" name="<?php echo esc_attr( $src_field ); ?>" value="<?php echo esc_attr( $src ); ?>">
			<button type="submit" class="button wp-element-button upaya-codc-button upaya-codc-button--confirm"><?php esc_html_e( 'Confirm my order', 'kavach-cod-order-verification' ); ?></button>
		</form>
		<?php if ( $whatsapp_url ) : ?>
			<a class="button wp-element-button upaya-codc-button upaya-codc-button--whatsapp" href="<?php echo esc_url( $whatsapp_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Confirm on WhatsApp', 'kavach-cod-order-verification' ); ?></a>
		<?php endif; ?>
	</div>
	<?php if ( $deadline ) : ?>
		<p class="upaya-codc-notice__deadline">
			<?php
			/* translators: %s: date and time */
			printf( esc_html__( 'If the order is not confirmed by %s, it will be cancelled automatically.', 'kavach-cod-order-verification' ), esc_html( $deadline ) );
			?>
		</p>
	<?php endif; ?>
</section>
