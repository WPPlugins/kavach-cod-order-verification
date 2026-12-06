<?php
/**
 * Email wiring.
 *
 * @package Upaya_CODC
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin's WooCommerce emails and connects WooCommerce's own emails
 * (New order, Processing order, Cancelled order) to the new status.
 */
final class Upaya_CODC_Emails {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'register' ) );
		add_filter( 'woocommerce_email_actions', array( __CLASS__, 'actions' ) );
		add_action( 'woocommerce_email', array( __CLASS__, 'hook_core_emails' ) );
	}

	/**
	 * Adds the confirmation and reminder emails to WooCommerce > Settings > Emails.
	 *
	 * @param array $emails Email objects.
	 * @return array
	 */
	public static function register( $emails ) {
		require_once UPAYA_CODC_DIR . 'includes/emails/class-upaya-codc-email.php';
		require_once UPAYA_CODC_DIR . 'includes/emails/class-upaya-codc-email-confirm.php';
		require_once UPAYA_CODC_DIR . 'includes/emails/class-upaya-codc-email-reminder.php';
		$emails['Upaya_CODC_Email_Confirm']  = new Upaya_CODC_Email_Confirm();
		$emails['Upaya_CODC_Email_Reminder'] = new Upaya_CODC_Email_Reminder();
		return $emails;
	}

	/**
	 * Status changes that send emails.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function actions( $actions ) {
		$slug = Upaya_CODC_Status::SLUG;
		foreach ( array(
			"woocommerce_order_status_{$slug}",
			"woocommerce_order_status_pending_to_{$slug}",
			"woocommerce_order_status_failed_to_{$slug}",
			"woocommerce_order_status_{$slug}_to_processing",
			"woocommerce_order_status_{$slug}_to_on-hold",
			"woocommerce_order_status_{$slug}_to_cancelled",
		) as $action ) {
			if ( ! in_array( $action, (array) $actions, true ) ) {
				$actions[] = $action;
			}
		}
		return $actions;
	}

	/**
	 * Connects WooCommerce's own emails to the new status:
	 * - New order (to the store): when the order is placed, or when it is confirmed (setting).
	 * - Processing order (to the customer): when the order is confirmed.
	 * - Cancelled order (to the customer, when WooCommerce has it): when an unconfirmed order is cancelled.
	 *
	 * @param WC_Emails $mailer Mailer.
	 */
	public static function hook_core_emails( $mailer ) {
		if ( ! is_object( $mailer ) || empty( $mailer->emails ) || ! is_array( $mailer->emails ) ) {
			return;
		}
		$emails = $mailer->emails;
		$slug   = Upaya_CODC_Status::SLUG;

		if ( isset( $emails['WC_Email_New_Order'] ) ) {
			$hooks = 'confirmed' === Upaya_CODC_Settings::get( 'new_order_email' )
				? array( "{$slug}_to_processing", "{$slug}_to_on-hold" )
				: array( "pending_to_{$slug}", "failed_to_{$slug}" );
			foreach ( $hooks as $hook ) {
				add_action( "woocommerce_order_status_{$hook}_notification", array( $emails['WC_Email_New_Order'], 'trigger' ), 10, 2 );
			}
		}
		if ( isset( $emails['WC_Email_Customer_Processing_Order'] ) ) {
			add_action( "woocommerce_order_status_{$slug}_to_processing_notification", array( $emails['WC_Email_Customer_Processing_Order'], 'trigger' ), 10, 2 );
		}
		if ( isset( $emails['WC_Email_Customer_On_Hold_Order'] ) ) {
			add_action( "woocommerce_order_status_{$slug}_to_on-hold_notification", array( $emails['WC_Email_Customer_On_Hold_Order'], 'trigger' ), 10, 2 );
		}
		if ( isset( $emails['WC_Email_Customer_Cancelled_Order'] ) ) {
			add_action( "woocommerce_order_status_{$slug}_to_cancelled_notification", array( $emails['WC_Email_Customer_Cancelled_Order'], 'trigger' ), 10, 2 );
		}
	}

	/**
	 * One of the plugin's email objects.
	 *
	 * @param string $type confirm or reminder.
	 * @return Upaya_CODC_Email|null
	 */
	public static function get( $type ) {
		$mailer = WC()->mailer();
		$class  = 'reminder' === $type ? 'Upaya_CODC_Email_Reminder' : 'Upaya_CODC_Email_Confirm';
		return isset( $mailer->emails[ $class ] ) ? $mailer->emails[ $class ] : null;
	}

	/**
	 * Whether an email is switched on in WooCommerce > Settings > Emails.
	 *
	 * @param string $type confirm or reminder.
	 * @return bool
	 */
	public static function is_enabled( $type ) {
		$email = self::get( $type );
		return $email instanceof WC_Email && $email->is_enabled();
	}

	/**
	 * Settings URL of an email.
	 *
	 * @param string $type confirm or reminder.
	 * @return string
	 */
	public static function settings_url( $type ) {
		$section = 'reminder' === $type ? 'upaya_codc_email_reminder' : 'upaya_codc_email_confirm';
		return admin_url( 'admin.php?page=wc-settings&tab=email&section=' . $section );
	}

	/**
	 * Sends the confirmation or reminder email now.
	 *
	 * @param string   $type  confirm or reminder.
	 * @param WC_Order $order Order.
	 * @return bool Whether it was sent.
	 */
	public static function send( $type, WC_Order $order ) {
		$email = self::get( $type );
		return $email instanceof Upaya_CODC_Email && $email->trigger( $order->get_id(), $order );
	}

	/**
	 * Whether WooCommerce itself adds an order note for every email it sends (10.9 and later),
	 * so the plugin does not add a second one.
	 *
	 * @return bool
	 */
	public static function woocommerce_notes_emails() {
		return defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '10.9', '>=' );
	}

	/**
	 * Sends WooCommerce's "Cancelled order" email to the store when a customer cancels.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function notify_store_of_cancellation( WC_Order $order ) {
		$mailer = WC()->mailer();
		if ( isset( $mailer->emails['WC_Email_Cancelled_Order'] ) ) {
			$mailer->emails['WC_Email_Cancelled_Order']->trigger( $order->get_id(), $order );
		}
	}
}
