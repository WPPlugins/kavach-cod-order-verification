<?php
/**
 * Settings storage.
 *
 * @package Upaya_CODC
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the plugin settings (one option array).
 */
final class Upaya_CODC_Settings {

	const OPTION = 'upaya_codc_settings';

	const SECRET_OPTION = 'upaya_codc_secret';

	/**
	 * Request cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default settings. Empty texts mean "use the built-in, translatable text".
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'            => 'yes',
			'scope'              => 'all',
			'min_amount'         => 0,
			'reminder_hours'     => 6,
			'cancel_hours'       => 24,
			'whatsapp'           => '',
			'notice_title'       => '',
			'notice_text'        => '',
			'confirmed_text'     => '',
			'cancelled_text'     => '',
			'rto_cost'           => 150,
			'new_order_email'    => 'placed',
			'admin_cancel_email' => 'yes',
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Whether a yes/no setting is on.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	public static function on( $key ) {
		return 'yes' === self::get( $key );
	}

	/**
	 * An integer setting clamped to a range.
	 *
	 * @param string $key Setting key.
	 * @param int    $min Minimum.
	 * @param int    $max Maximum.
	 * @return int
	 */
	public static function int( $key, $min = 0, $max = PHP_INT_MAX ) {
		return max( $min, min( $max, (int) self::get( $key ) ) );
	}

	/**
	 * Hours before the reminder email (0 = no reminder).
	 *
	 * @return int
	 */
	public static function reminder_hours() {
		return self::int( 'reminder_hours', 0, 720 );
	}

	/**
	 * Hours before an unconfirmed order is cancelled (0 = never).
	 *
	 * @return int
	 */
	public static function cancel_hours() {
		return self::int( 'cancel_hours', 0, 720 );
	}

	/**
	 * WhatsApp number as digits only (country code included), or an empty string.
	 *
	 * @return string
	 */
	public static function whatsapp() {
		$digits = preg_replace( '/\D+/', '', (string) self::get( 'whatsapp' ) );
		return strlen( $digits ) >= 8 ? $digits : '';
	}

	/**
	 * A customer-facing text: the store's own wording, or the built-in default.
	 *
	 * @param string $key notice_title, notice_text, confirmed_text or cancelled_text.
	 * @return string
	 */
	public static function text( $key ) {
		$value = trim( (string) self::get( $key ) );
		return '' !== $value ? $value : self::default_text( $key );
	}

	/**
	 * Built-in customer-facing texts.
	 *
	 * @param string $key Text key.
	 * @return string
	 */
	public static function default_text( $key ) {
		$texts = array(
			'notice_title'   => __( 'Please confirm your order', 'kavach-cod-order-verification' ),
			'notice_text'    => __( 'You chose to pay cash on delivery. Please confirm your order so we can ship it. We have also emailed you a link to confirm it.', 'kavach-cod-order-verification' ),
			'confirmed_text' => __( 'Thank you! Your order is confirmed and we will ship it soon. Please keep the amount ready for the delivery person.', 'kavach-cod-order-verification' ),
			'cancelled_text' => __( 'Your order has been cancelled and will not be shipped. You do not have to pay anything.', 'kavach-cod-order-verification' ),
		);
		return isset( $texts[ $key ] ) ? $texts[ $key ] : '';
	}

	/**
	 * Saves some settings.
	 *
	 * @param array $values Values to merge in.
	 */
	public static function update( array $values ) {
		$new = array_merge( self::all(), $values );
		update_option( self::OPTION, $new );
		self::$cache = $new;
	}

	/**
	 * Forgets the request cache (after another process changed the option).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Per-site secret used to sign confirmation links. Created on first use, never autoloaded.
	 *
	 * @return string
	 */
	public static function secret() {
		$secret = get_option( self::SECRET_OPTION );
		if ( ! is_string( $secret ) || strlen( $secret ) < 32 ) {
			$secret = wp_generate_password( 64, true, true );
			update_option( self::SECRET_OPTION, $secret, false );
		}
		return $secret;
	}
}
