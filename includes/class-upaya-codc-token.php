<?php
/**
 * Signed confirm and cancel links.
 *
 * @package Upaya_CODC
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates and checks the tokens in the confirm and cancel links.
 *
 * A token looks like 123.c.1767225600.<32 hex>: order ID, action (c = confirm, x = cancel),
 * expiry time and an HMAC-SHA256 signature. The signature covers those three values, the
 * order key and a random key stored on the order. That random key is replaced every time the
 * order (re)enters "COD awaiting confirmation", so links from an earlier round stop working.
 * A link works only while the order is still awaiting confirmation, so it can be used once.
 */
final class Upaya_CODC_Token {

	/**
	 * Query argument that carries the token.
	 */
	const QUERY_ARG = 'upaya_codc';

	/**
	 * Order meta: random per-order signing key.
	 */
	const META_KEY = '_upaya_codc_key';

	/**
	 * Token actions.
	 *
	 * @var array<string,string>
	 */
	const ACTIONS = array(
		'c' => 'confirm',
		'x' => 'cancel',
	);

	/**
	 * Hours a link stays valid when automatic cancellation is off.
	 */
	const FALLBACK_HOURS = 168;

	/**
	 * Gives the order a fresh signing key (invalidates every older link).
	 *
	 * @param WC_Order $order Order (not saved here).
	 */
	public static function rotate_key( WC_Order $order ) {
		$order->update_meta_data( self::META_KEY, wp_generate_password( 20, false, false ) );
	}

	/**
	 * When the order's links expire: the end of the confirmation window.
	 *
	 * @param WC_Order $order Order.
	 * @return int Unix time.
	 */
	public static function expires( WC_Order $order ) {
		$hours = Upaya_CODC_Settings::cancel_hours();
		if ( $hours < 1 ) {
			$hours = self::FALLBACK_HOURS;
		}
		/**
		 * Filters how many hours confirm and cancel links stay valid.
		 *
		 * @param int      $hours Hours from the start of the confirmation window.
		 * @param WC_Order $order Order.
		 */
		$hours = max( 1, (int) apply_filters( 'upaya_codc_link_hours', $hours, $order ) );
		return Upaya_CODC_Orders::since( $order ) + $hours * HOUR_IN_SECONDS;
	}

	/**
	 * A token for one action, or an empty string when the order has no signing key yet.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $action confirm or cancel.
	 * @return string
	 */
	public static function create( WC_Order $order, $action ) {
		$code = array_search( $action, self::ACTIONS, true );
		$key  = (string) $order->get_meta( self::META_KEY );
		if ( false === $code || '' === $key || ! $order->get_id() ) {
			return '';
		}
		$expires = self::expires( $order );
		return $order->get_id() . '.' . $code . '.' . $expires . '.' . self::sign( $order, $code, $expires, $key );
	}

	/**
	 * The link for one action. Falls back to the home page when no token can be made
	 * (for example in the email preview, which uses a sample order).
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $action confirm or cancel.
	 * @return string
	 */
	public static function url( WC_Order $order, $action ) {
		$token = self::create( $order, $action );
		if ( '' === $token ) {
			return home_url( '/' );
		}
		return add_query_arg( self::QUERY_ARG, $token, home_url( '/' ) );
	}

	/**
	 * HMAC signature.
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $code    Action code.
	 * @param int      $expires Expiry.
	 * @param string   $key     Per-order key.
	 * @return string 32 hex characters.
	 */
	private static function sign( WC_Order $order, $code, $expires, $key ) {
		$message = implode( '|', array( 'v1', $order->get_id(), $code, (int) $expires, $order->get_order_key(), $key ) );
		return substr( hash_hmac( 'sha256', $message, Upaya_CODC_Settings::secret() ), 0, 32 );
	}

	/**
	 * Checks a token.
	 *
	 * @param string $token Token from the link.
	 * @return array {
	 *     @type string        $result  ok, invalid or expired.
	 *     @type WC_Order|null $order   The order when the signature is valid.
	 *     @type string        $action  confirm or cancel.
	 *     @type int           $expires Expiry.
	 * }
	 */
	public static function verify( $token ) {
		$invalid = array(
			'result'  => 'invalid',
			'order'   => null,
			'action'  => '',
			'expires' => 0,
		);
		if ( ! is_string( $token ) || ! preg_match( '/^([1-9][0-9]{0,19})\.([cx])\.([0-9]{9,11})\.([a-f0-9]{32})$/', $token, $m ) ) {
			return $invalid;
		}
		$order = wc_get_order( (int) $m[1] );
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) {
			return $invalid;
		}
		$key = (string) $order->get_meta( self::META_KEY );
		if ( '' === $key || ! hash_equals( self::sign( $order, $m[2], (int) $m[3], $key ), $m[4] ) ) {
			return $invalid;
		}
		return array(
			'result'  => (int) $m[3] < time() ? 'expired' : 'ok',
			'order'   => $order,
			'action'  => self::ACTIONS[ $m[2] ],
			'expires' => (int) $m[3],
		);
	}
}
