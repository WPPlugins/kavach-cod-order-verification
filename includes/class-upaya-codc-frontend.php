<?php
/**
 * Customer-facing pages: the confirm/cancel page, the thank-you notice and My Account.
 *
 * @package Upaya_CODC
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles the links from the email and shows the "Please confirm your order" box.
 */
final class Upaya_CODC_Frontend {

	/**
	 * POST field that performs the action (a GET only shows the order and a button,
	 * so email link scanners that open links cannot confirm or cancel orders).
	 */
	const GO_FIELD = 'upaya_codc_go';

	/**
	 * Field telling where the customer confirmed from.
	 */
	const SRC_FIELD = 'upaya_codc_src';

	/**
	 * Name of the nonce field in the confirm and cancel forms.
	 */
	const NONCE_FIELD = 'upaya_codc_nonce';

	/**
	 * Orders whose notice was already printed in this request.
	 *
	 * @var array<int,bool>
	 */
	private static $shown = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_handle' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'woocommerce_before_thankyou', array( __CLASS__, 'thankyou_notice' ), 5 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'thankyou_notice' ), 1 );
		add_action( 'woocommerce_order_details_before_order_table', array( __CLASS__, 'order_details_notice' ), 5 );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'account_actions' ), 10, 2 );
	}

	/**
	 * Nonce action of the confirm and cancel forms of one order.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	public static function nonce_action( $order_id ) {
		return 'upaya_codc_go_' . absint( $order_id );
	}

	/**
	 * Handles /?upaya_codc=<token>. Opening the link (GET) only shows the order with a confirm
	 * (or cancel) button. Pressing the button (POST) performs the action, and only when two
	 * checks pass: the nonce of the form, and the signed single-use token of the link, which is
	 * compared with hash_equals() in Upaya_CODC_Token::verify(). The customer is usually not
	 * logged in, so the token is what identifies the order.
	 */
	public static function maybe_handle() {
		if ( ! isset( $_GET[ Upaya_CODC_Token::QUERY_ARG ] ) ) {
			return;
		}
		$token    = sanitize_text_field( wp_unslash( $_GET[ Upaya_CODC_Token::QUERY_ARG ] ) );
		$src      = isset( $_GET[ self::SRC_FIELD ] ) ? sanitize_key( wp_unslash( $_GET[ self::SRC_FIELD ] ) ) : '';
		$order_id = (int) strtok( $token, '.' );
		$method   = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$go       = false;
		$retry    = false;
		if ( 'POST' === $method ) {
			$nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';
			if ( wp_verify_nonce( $nonce, self::nonce_action( $order_id ) ) ) {
				$go = ! empty( $_POST[ self::GO_FIELD ] );
				if ( isset( $_POST[ self::SRC_FIELD ] ) ) {
					$src = sanitize_key( wp_unslash( $_POST[ self::SRC_FIELD ] ) );
				}
			} else {
				// The form is too old or was not sent from this site: nothing is done, the page is shown again with a new form.
				$retry = true;
			}
		}
		$src = in_array( $src, array( 'email', 'thankyou', 'account' ), true ) ? $src : 'email';

		if ( Upaya_CODC_Limiter::blocked() ) {
			self::render( 'limited', null, 429 );
		}

		// Lock the order before reading it, so a double click cannot run the action twice.
		$locked = $go && $order_id > 0 && Upaya_CODC_Limiter::lock( $order_id );
		if ( $go && ! $locked ) {
			// Another request is still busy with this order: show the page instead of acting.
			$go = false;
		}

		$check = Upaya_CODC_Token::verify( $token );
		if ( 'invalid' === $check['result'] ) {
			Upaya_CODC_Limiter::failed();
			self::finish( $locked, $order_id, 'invalid', null, 403 );
		}

		$order  = $check['order'];
		$action = $check['action'];

		if ( ! $order->has_status( Upaya_CODC_Status::SLUG ) ) {
			self::finish( $locked, $order_id, 'done', $order, 200 );
		}
		if ( 'expired' === $check['result'] ) {
			self::finish( $locked, $order_id, 'expired', $order, 410 );
		}
		if ( ! $go ) {
			self::render(
				'ask',
				$order,
				200,
				array(
					'action' => $action,
					'src'    => $src,
					'retry'  => $retry,
				)
			);
		}

		$done = 'confirm' === $action ? Upaya_CODC_Orders::confirm( $order, $src ) : Upaya_CODC_Orders::cancel( $order, $src );
		$view = 'done';
		if ( $done ) {
			$view = 'confirm' === $action ? 'confirmed' : 'cancelled';
		}
		self::finish( $locked, $order_id, $view, $order, 200 );
	}

	/**
	 * Releases the lock and renders a result.
	 *
	 * @param bool          $locked   Whether this request holds the lock.
	 * @param int           $order_id Order ID.
	 * @param string        $view     View.
	 * @param WC_Order|null $order    Order.
	 * @param int           $code     HTTP status.
	 */
	private static function finish( $locked, $order_id, $view, $order, $code ) {
		if ( $locked ) {
			Upaya_CODC_Limiter::unlock( $order_id );
		}
		self::render( $view, $order, $code );
	}

	/**
	 * Title and message of a view.
	 *
	 * @param string        $view   View.
	 * @param WC_Order|null $order  Order.
	 * @param string        $action confirm or cancel (for the ask view).
	 * @return array{0:string,1:string,2:string} Title, message and tone (success, warning, error, info).
	 */
	private static function texts( $view, $order, $action ) {
		$number = $order instanceof WC_Order ? $order->get_order_number() : '';
		switch ( $view ) {
			case 'ask':
				if ( 'cancel' === $action ) {
					return array(
						__( 'Cancel your order?', 'kavach-cod-order-verification' ),
						/* translators: %s: order number */
						sprintf( __( 'If you cancel order #%s, it will not be shipped and you do not have to pay anything.', 'kavach-cod-order-verification' ), $number ),
						'warning',
					);
				}
				return array(
					__( 'Confirm your order', 'kavach-cod-order-verification' ),
					/* translators: %s: order number */
					sprintf( __( 'Order #%s is paid by cash on delivery. We will ship it as soon as you confirm it.', 'kavach-cod-order-verification' ), $number ),
					'info',
				);
			case 'confirmed':
				return array( __( 'Order confirmed', 'kavach-cod-order-verification' ), Upaya_CODC_Settings::text( 'confirmed_text' ), 'success' );
			case 'cancelled':
				return array( __( 'Order cancelled', 'kavach-cod-order-verification' ), Upaya_CODC_Settings::text( 'cancelled_text' ), 'info' );
			case 'done':
				if ( $order instanceof WC_Order && $order->has_status( 'cancelled' ) ) {
					return array(
						__( 'This order is already cancelled', 'kavach-cod-order-verification' ),
						/* translators: %s: order number */
						sprintf( __( 'Order #%s was cancelled earlier, so this link cannot be used again. If you still want these items, please place a new order.', 'kavach-cod-order-verification' ), $number ),
						'info',
					);
				}
				if ( $order instanceof WC_Order && $order->has_status( array( 'processing', 'completed', 'on-hold' ) ) ) {
					return array(
						__( 'This order is already confirmed', 'kavach-cod-order-verification' ),
						/* translators: %s: order number */
						sprintf( __( 'Order #%s is already confirmed, so this link cannot be used again. You do not need to do anything else.', 'kavach-cod-order-verification' ), $number ),
						'success',
					);
				}
				return array(
					__( 'This link can no longer be used', 'kavach-cod-order-verification' ),
					/* translators: %s: order number */
					sprintf( __( 'Order #%s is not waiting for confirmation any more. Please contact us if you have a question about it.', 'kavach-cod-order-verification' ), $number ),
					'info',
				);
			case 'expired':
				return array(
					__( 'This link has expired', 'kavach-cod-order-verification' ),
					/* translators: %s: order number */
					sprintf( __( 'The time to confirm order #%s is over. Please contact us if you still want it.', 'kavach-cod-order-verification' ), $number ),
					'warning',
				);
			case 'limited':
				return array(
					__( 'Too many attempts', 'kavach-cod-order-verification' ),
					__( 'Please wait a while and try again.', 'kavach-cod-order-verification' ),
					'error',
				);
			default:
				return array(
					__( 'This link is not valid', 'kavach-cod-order-verification' ),
					__( 'Please open the link from the most recent email we sent you, or contact us.', 'kavach-cod-order-verification' ),
					'error',
				);
		}
	}

	/**
	 * Renders the page with the theme's header and footer, then stops.
	 *
	 * @param string        $view  ask, confirmed, cancelled, done, expired, invalid or limited.
	 * @param WC_Order|null $order Order (only for a valid link).
	 * @param int           $code  HTTP status.
	 * @param array         $extra action, src and retry for the ask view.
	 */
	private static function render( $view, $order, $code, array $extra = array() ) {
		$action                         = isset( $extra['action'] ) ? $extra['action'] : '';
		list( $title, $message, $tone ) = self::texts( $view, $order, $action );

		status_header( $code );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		wc_maybe_define_constant( 'DONOTCACHEPAGE', true );
		add_filter( 'wp_robots', 'wp_robots_no_robots' );
		add_filter(
			'document_title_parts',
			static function ( $parts ) use ( $title ) {
				$parts          = is_array( $parts ) ? $parts : array();
				$parts['title'] = $title;
				$parts['site']  = get_bloginfo( 'name', 'display' );
				unset( $parts['tagline'], $parts['page'] );
				return $parts;
			}
		);
		add_filter(
			'body_class',
			static function ( $classes ) {
				$classes[] = 'upaya-codc-landing';
				return $classes;
			}
		);
		self::enqueue_style();

		$args = array(
			'view'        => $view,
			'tone'        => $tone,
			'title'       => $title,
			'message'     => $message,
			'order'       => $order,
			'action'      => $action,
			'form_url'    => '',
			'src'         => isset( $extra['src'] ) ? $extra['src'] : 'email',
			'other_url'   => '',
			'shop_url'    => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ),
			'show_order'  => $order instanceof WC_Order && 'limited' !== $view && 'invalid' !== $view,
			'go_field'    => self::GO_FIELD,
			'src_field'   => self::SRC_FIELD,
			'nonce_field' => self::NONCE_FIELD,
			'nonce'       => '',
			'retry'       => ! empty( $extra['retry'] ),
			'deadline'    => '',
			'button_text' => '',
		);
		if ( 'ask' === $view && $order instanceof WC_Order ) {
			$other               = 'cancel' === $action ? 'confirm' : 'cancel';
			$args['form_url']    = Upaya_CODC_Token::url( $order, $action );
			$args['nonce']       = wp_create_nonce( self::nonce_action( $order->get_id() ) );
			$args['other_url']   = Upaya_CODC_Token::url( $order, $other );
			$args['button_text'] = 'cancel' === $action ? __( 'Yes, cancel my order', 'kavach-cod-order-verification' ) : __( 'Yes, confirm my order', 'kavach-cod-order-verification' );
			$cancel_at           = Upaya_CODC_Orders::cancel_at( $order );
			$args['deadline']    = $cancel_at ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $cancel_at ) : '';
		}

		self::output_page( $args );
		exit;
	}

	/**
	 * Prints a full page around the template, for block themes and classic themes.
	 *
	 * @param array $args Template arguments.
	 */
	private static function output_page( array $args ) {
		$template_path = UPAYA_CODC_DIR . 'templates/';
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			// Render the theme's header and footer parts before wp_head() so their styles load in the head.
			$header = do_blocks( '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->' );
			$footer = do_blocks( '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->' );
			?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
			<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
			<?php wp_body_open(); ?>
<div class="wp-site-blocks">
			<?php
			echo $header; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block markup rendered by WordPress from the theme's own header template part.
			echo '<main class="upaya-codc-main">';
			wc_get_template( 'upaya-codc-confirm-page.php', $args, '', $template_path );
			echo '</main>';
			echo $footer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block markup rendered by WordPress from the theme's own footer template part.
			?>
</div>
			<?php wp_footer(); ?>
</body>
</html>
			<?php
			return;
		}

		get_header();
		echo '<main id="primary" class="site-main upaya-codc-main">';
		wc_get_template( 'upaya-codc-confirm-page.php', $args, '', $template_path );
		echo '</main>';
		get_footer();
	}

	/**
	 * Registers and enqueues the small front-end stylesheet.
	 */
	private static function enqueue_style() {
		wp_enqueue_style( 'upaya-codc-front', UPAYA_CODC_URL . 'assets/css/front.css', array(), UPAYA_CODC_VERSION );
	}

	/**
	 * Loads the stylesheet on the order received and view order pages of an order awaiting confirmation.
	 */
	public static function enqueue() {
		if ( ! function_exists( 'is_order_received_page' ) ) {
			return;
		}
		$order_id = 0;
		if ( is_order_received_page() ) {
			$order_id = absint( get_query_var( 'order-received' ) );
		} elseif ( is_view_order_page() ) {
			$order_id = absint( get_query_var( 'view-order' ) );
		}
		if ( ! $order_id ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( $order instanceof WC_Order && $order->has_status( Upaya_CODC_Status::SLUG ) ) {
			self::enqueue_style();
		}
	}

	/**
	 * "Please confirm your order" on the order received page (classic and block checkout).
	 * WooCommerce only runs these hooks for a visitor allowed to see the order.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function thankyou_notice( $order_id ) {
		self::notice( wc_get_order( $order_id ), 'thankyou' );
	}

	/**
	 * The same box on My Account > Orders > View order.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_details_notice( $order ) {
		if ( function_exists( 'is_view_order_page' ) && is_view_order_page() ) {
			self::notice( $order, 'account' );
		}
	}

	/**
	 * Prints the notice once per order.
	 *
	 * @param WC_Order|false $order Order.
	 * @param string         $src   thankyou or account.
	 */
	private static function notice( $order, $src ) {
		if ( ! $order instanceof WC_Order || isset( self::$shown[ $order->get_id() ] ) || ! $order->has_status( Upaya_CODC_Status::SLUG ) ) {
			return;
		}
		$token = Upaya_CODC_Token::create( $order, 'confirm' );
		if ( '' === $token ) {
			return;
		}
		$url                             = add_query_arg( Upaya_CODC_Token::QUERY_ARG, $token, home_url( '/' ) );
		self::$shown[ $order->get_id() ] = true;
		self::enqueue_style();

		$cancel_at = Upaya_CODC_Orders::cancel_at( $order );
		wc_get_template(
			'upaya-codc-notice.php',
			array(
				'order'        => $order,
				'title'        => Upaya_CODC_Settings::text( 'notice_title' ),
				'text'         => Upaya_CODC_Settings::text( 'notice_text' ),
				'form_url'     => $url,
				'go_field'     => self::GO_FIELD,
				'src_field'    => self::SRC_FIELD,
				'nonce_field'  => self::NONCE_FIELD,
				'nonce'        => wp_create_nonce( self::nonce_action( $order->get_id() ) ),
				'src'          => $src,
				'whatsapp_url' => self::whatsapp_url( $order ),
				'deadline'     => $cancel_at ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $cancel_at ) : '',
			),
			'',
			UPAYA_CODC_DIR . 'templates/'
		);
	}

	/**
	 * Link that opens WhatsApp with "CONFIRM order #123" addressed to the store,
	 * or an empty string when no WhatsApp number is set.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function whatsapp_url( WC_Order $order ) {
		$number = Upaya_CODC_Settings::whatsapp();
		if ( '' === $number ) {
			return '';
		}
		/* translators: %s: order number. Customers send this text to the store on WhatsApp. */
		$text = sprintf( __( 'CONFIRM order #%s', 'kavach-cod-order-verification' ), $order->get_order_number() );
		/**
		 * Filters the WhatsApp message customers send to confirm an order.
		 *
		 * @param string   $text  Message.
		 * @param WC_Order $order Order.
		 */
		$text = (string) apply_filters( 'upaya_codc_whatsapp_text', $text, $order );
		return 'https://wa.me/' . $number . '?text=' . rawurlencode( $text );
	}

	/**
	 * Adds a "Confirm" button to orders awaiting confirmation in My Account > Orders.
	 *
	 * @param array    $actions Actions.
	 * @param WC_Order $order   Order.
	 * @return array
	 */
	public static function account_actions( $actions, $order ) {
		if ( ! $order instanceof WC_Order || ! $order->has_status( Upaya_CODC_Status::SLUG ) || '' === Upaya_CODC_Token::create( $order, 'confirm' ) ) {
			return $actions;
		}
		$confirm = array(
			'upaya-codc-confirm' => array(
				'url'  => add_query_arg( self::SRC_FIELD, 'account', Upaya_CODC_Token::url( $order, 'confirm' ) ),
				'name' => __( 'Confirm', 'kavach-cod-order-verification' ),
			),
		);
		return $confirm + (array) $actions;
	}
}
