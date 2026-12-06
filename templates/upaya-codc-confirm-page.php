<?php
/**
 * The page a customer sees after clicking "Confirm my order" or "Cancel this order".
 *
 * Override it by copying it to yourtheme/woocommerce/upaya-codc-confirm-page.php.
 *
 * @package Upaya_CODC\Templates
 * @version 1.0.0
 *
 * @var string        $view        ask, confirmed, cancelled, done, expired, invalid or limited.
 * @var string        $tone        success, info, warning or error.
 * @var string        $title       Heading.
 * @var string        $message     Text below the heading.
 * @var WC_Order|null $order       Order (only for a valid link).
 * @var string        $action      confirm or cancel (ask view).
 * @var string        $form_url    Where the button posts to (ask view).
 * @var string        $src         Where the customer came from (ask view).
 * @var string        $other_url   Link to the opposite action (ask view).
 * @var string        $shop_url    Shop page.
 * @var bool          $show_order  Whether to show the order summary.
 * @var string        $go_field    Name of the field that performs the action.
 * @var string        $src_field   Name of the source field.
 * @var string        $nonce_field Name of the nonce field (ask view).
 * @var string        $nonce       Nonce of the form (ask view).
 * @var bool          $retry       Whether the form was sent with an old nonce and has to be sent again (ask view).
 * @var string        $deadline    Date and time of automatic cancellation, or an empty string.
 * @var string        $button_text Button label (ask view).
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="upaya-codc-page">
	<div class="upaya-codc-card upaya-codc-card--<?php echo esc_attr( $tone ); ?>">
		<span class="upaya-codc-icon" aria-hidden="true"></span>
		<h1 class="upaya-codc-title"><?php echo esc_html( $title ); ?></h1>
		<p class="upaya-codc-message"><?php echo esc_html( $message ); ?></p>

		<?php if ( $show_order ) : ?>
			<div class="upaya-codc-summary">
				<p class="upaya-codc-summary__meta">
					<?php
					printf(
						/* translators: 1: order number, 2: order date */
						esc_html__( 'Order #%1$s, placed on %2$s', 'kavach-cod-order-verification' ),
						esc_html( $order->get_order_number() ),
						esc_html( wc_format_datetime( $order->get_date_created() ) )
					);
					?>
				</p>
				<table class="upaya-codc-items">
					<tbody>
						<?php foreach ( $order->get_items() as $upaya_codc_item ) : ?>
							<tr>
								<td><?php echo esc_html( $upaya_codc_item->get_name() ); ?> <strong class="upaya-codc-qty">&times;&nbsp;<?php echo esc_html( (string) $upaya_codc_item->get_quantity() ); ?></strong></td>
								<td class="upaya-codc-num"><?php echo wp_kses_post( $order->get_formatted_line_subtotal( $upaya_codc_item ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
					<tfoot>
						<tr>
							<th scope="row"><?php esc_html_e( 'Total to pay on delivery', 'kavach-cod-order-verification' ); ?></th>
							<td class="upaya-codc-num"><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></td>
						</tr>
					</tfoot>
				</table>
			</div>
		<?php endif; ?>

		<?php if ( 'ask' === $view ) : ?>
			<?php if ( $retry ) : ?>
				<p class="upaya-codc-retry" role="alert"><?php esc_html_e( 'This page was open for a while. Please press the button again.', 'kavach-cod-order-verification' ); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( $form_url ); ?>" class="upaya-codc-form">
				<input type="hidden" name="<?php echo esc_attr( $nonce_field ); ?>" value="<?php echo esc_attr( $nonce ); ?>">
				<input type="hidden" name="<?php echo esc_attr( $go_field ); ?>" value="1">
				<input type="hidden" name="<?php echo esc_attr( $src_field ); ?>" value="<?php echo esc_attr( $src ); ?>">
				<button type="submit" class="button wp-element-button upaya-codc-button upaya-codc-button--<?php echo esc_attr( 'cancel' === $action ? 'cancel' : 'confirm' ); ?>"><?php echo esc_html( $button_text ); ?></button>
			</form>
			<?php if ( 'confirm' === $action && $deadline ) : ?>
				<p class="upaya-codc-deadline">
					<?php
					/* translators: %s: date and time */
					printf( esc_html__( 'Please confirm by %s, or the order will be cancelled automatically.', 'kavach-cod-order-verification' ), esc_html( $deadline ) );
					?>
				</p>
			<?php endif; ?>
			<p class="upaya-codc-other">
				<a href="<?php echo esc_url( $other_url ); ?>">
					<?php
					if ( 'cancel' === $action ) {
						esc_html_e( 'No, keep my order and confirm it', 'kavach-cod-order-verification' );
					} else {
						esc_html_e( 'I want to cancel this order', 'kavach-cod-order-verification' );
					}
					?>
				</a>
			</p>
		<?php else : ?>
			<p class="upaya-codc-continue">
				<a class="button wp-element-button upaya-codc-button" href="<?php echo esc_url( $shop_url ); ?>"><?php esc_html_e( 'Continue shopping', 'kavach-cod-order-verification' ); ?></a>
			</p>
		<?php endif; ?>
	</div>
</div>
