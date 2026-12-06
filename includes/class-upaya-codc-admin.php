<?php
/**
 * Admin: WooCommerce > COD Verification, order actions, bulk action and order details.
 *
 * @package Upaya_CODC
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings screen with the 30-day numbers, plus the order screen tools.
 */
final class Upaya_CODC_Admin {

	const SLUG = 'upaya-codc';

	/**
	 * Order screens (HPOS and legacy, list and edit).
	 */
	const ORDER_SCREENS = array( 'woocommerce_page_wc-orders', 'edit-shop_order', 'shop_order' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
		add_action( 'admin_post_upaya_codc_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_text' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( UPAYA_CODC_FILE ), array( __CLASS__, 'action_links' ) );

		add_filter( 'woocommerce_order_actions', array( __CLASS__, 'order_actions' ), 10, 2 );
		add_action( 'woocommerce_order_action_upaya_codc_confirm', array( __CLASS__, 'action_confirm' ) );
		add_action( 'woocommerce_order_action_upaya_codc_resend', array( __CLASS__, 'action_resend' ) );

		add_filter( 'bulk_actions-edit-shop_order', array( __CLASS__, 'bulk_actions' ), 30 );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'bulk_actions' ), 30 );
		add_filter( 'handle_bulk_actions-edit-shop_order', array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'bulk_notice' ) );

		add_action( 'woocommerce_admin_order_data_after_order_details', array( __CLASS__, 'order_info' ) );
	}

	/**
	 * Menu entry under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'COD Verification', 'kavach-cod-order-verification' ),
			__( 'COD Verification', 'kavach-cod-order-verification' ),
			'manage_woocommerce',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Stylesheet on our screen; the status color on the order screens.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( 'woocommerce_page_' . self::SLUG === $hook ) {
			wp_enqueue_style( 'upaya-codc-admin', UPAYA_CODC_URL . 'assets/css/admin.css', array(), UPAYA_CODC_VERSION );
			return;
		}
		$screen = get_current_screen();
		if ( $screen && in_array( $screen->id, self::ORDER_SCREENS, true ) && wp_style_is( 'woocommerce_admin_styles', 'registered' ) ) {
			wp_add_inline_style( 'woocommerce_admin_styles', '.order-status.status-' . Upaya_CODC_Status::SLUG . '{background:#f8dda7;color:#94660c;}' );
		}
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'kavach-cod-order-verification' ) . '</a>' );
		return $links;
	}

	/**
	 * Suggested text for the site's privacy policy.
	 */
	public static function privacy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p>' . esc_html__( 'When you place a cash on delivery order, we may ask you to confirm it before we ship it, using a link in an email or a button on the order page. We record on the order whether, when and how it was confirmed or cancelled.', 'kavach-cod-order-verification' ) . '</p>';
		$text .= '<p>' . esc_html__( 'To stop misuse of the confirmation page, we keep a counter for up to one hour that is linked to a scrambled (hashed) form of your IP address, not the address itself.', 'kavach-cod-order-verification' ) . '</p>';
		$text .= '<p>' . esc_html__( 'If you choose to confirm an order on WhatsApp, your message is sent through WhatsApp and handled under its privacy policy.', 'kavach-cod-order-verification' ) . '</p>';
		wp_add_privacy_policy_content( __( 'Kavach COD Order Verification for WooCommerce', 'kavach-cod-order-verification' ), wp_kses_post( $text ) );
	}

	/**
	 * Screen URL.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Orders list URL (HPOS or legacy), optionally filtered by status.
	 *
	 * @param string $status Status key with wc- prefix.
	 * @return string
	 */
	private static function orders_url( $status = '' ) {
		if ( class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$url = admin_url( 'admin.php?page=wc-orders' );
			return $status ? add_query_arg( 'status', $status, $url ) : $url;
		}
		$url = admin_url( 'edit.php?post_type=shop_order' );
		return $status ? add_query_arg( 'post_status', $status, $url ) : $url;
	}

	/**
	 * Settings fields.
	 *
	 * @return array
	 */
	private static function fields() {
		$currency = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES );
		return array(
			array( 'section' => __( 'Which orders need confirmation', 'kavach-cod-order-verification' ) ),
			array(
				'key'   => 'enabled',
				'type'  => 'checkbox',
				'label' => __( 'COD confirmation', 'kavach-cod-order-verification' ),
				'text'  => __( 'Ask cash on delivery buyers to confirm their order before it ships', 'kavach-cod-order-verification' ),
				'desc'  => __( 'These orders get the status "COD awaiting confirmation" instead of Processing, and the customer gets an email with Confirm and Cancel buttons. Turning this off stops new confirmations, reminders and automatic cancellations; orders already waiting stay as they are.', 'kavach-cod-order-verification' ),
			),
			array(
				'key'     => 'scope',
				'type'    => 'select',
				'label'   => __( 'Orders that need confirmation', 'kavach-cod-order-verification' ),
				'options' => array(
					'all'    => __( 'All cash on delivery orders', 'kavach-cod-order-verification' ),
					'guests' => __( 'Only orders from guests (not logged in)', 'kavach-cod-order-verification' ),
					'first'  => __( 'Only first-time customers', 'kavach-cod-order-verification' ),
					'amount' => __( 'Only orders above an amount', 'kavach-cod-order-verification' ),
				),
				'desc'    => __( 'First-time customers: no earlier Processing or Completed order with the same account, email address or phone number.', 'kavach-cod-order-verification' ),
			),
			array(
				'key'   => 'min_amount',
				/* translators: %s: currency symbol. */
				'label' => sprintf( __( 'Amount (%s)', 'kavach-cod-order-verification' ), $currency ),
				'type'  => 'decimal',
				'desc'  => __( 'Used with "Only orders above an amount": orders with a higher total need confirmation.', 'kavach-cod-order-verification' ),
			),

			array( 'section' => __( 'Reminder and automatic cancellation', 'kavach-cod-order-verification' ) ),
			array(
				'key'   => 'reminder_hours',
				'type'  => 'number',
				'min'   => 0,
				'max'   => 720,
				'label' => __( 'Send a reminder after (hours)', 'kavach-cod-order-verification' ),
				'desc'  => __( 'One reminder email when the order is still not confirmed. 0 = no reminder.', 'kavach-cod-order-verification' ),
			),
			array(
				'key'   => 'cancel_hours',
				'type'  => 'number',
				'min'   => 0,
				'max'   => 720,
				'label' => __( 'Cancel unconfirmed orders after (hours)', 'kavach-cod-order-verification' ),
				'desc'  => __( 'The order is cancelled and its stock is put back. The links in the emails stop working at the same time. 0 = never cancel automatically (the links then work for 7 days). Checked every hour.', 'kavach-cod-order-verification' ),
				'link'  => self::cancelled_email_hint(),
			),

			array( 'section' => __( 'WhatsApp', 'kavach-cod-order-verification' ) ),
			array(
				'key'         => 'whatsapp',
				'type'        => 'phone',
				'label'       => __( 'WhatsApp number', 'kavach-cod-order-verification' ),
				'placeholder' => '919876543210',
				'desc'        => __( 'With country code, digits only. Adds a "Confirm on WhatsApp" button to the order received page. The customer sends you "CONFIRM order #123"; you then use "Mark COD order as confirmed" on the order, or "Mark COD confirmed" in the orders list. Leave empty to hide the button.', 'kavach-cod-order-verification' ),
			),

			array(
				'section' => __( 'Texts for customers', 'kavach-cod-order-verification' ),
				'intro'   => __( 'Leave a field empty to use the default text shown in grey (it is translated with the plugin). The email texts are edited in WooCommerce > Settings > Emails.', 'kavach-cod-order-verification' ),
			),
			array(
				'key'         => 'notice_title',
				'type'        => 'text',
				'label'       => __( 'Order received page: heading', 'kavach-cod-order-verification' ),
				'placeholder' => Upaya_CODC_Settings::default_text( 'notice_title' ),
			),
			array(
				'key'         => 'notice_text',
				'type'        => 'textarea',
				'label'       => __( 'Order received page: text', 'kavach-cod-order-verification' ),
				'placeholder' => Upaya_CODC_Settings::default_text( 'notice_text' ),
			),
			array(
				'key'         => 'confirmed_text',
				'type'        => 'textarea',
				'label'       => __( 'Shown after confirming', 'kavach-cod-order-verification' ),
				'placeholder' => Upaya_CODC_Settings::default_text( 'confirmed_text' ),
			),
			array(
				'key'         => 'cancelled_text',
				'type'        => 'textarea',
				'label'       => __( 'Shown after cancelling', 'kavach-cod-order-verification' ),
				'placeholder' => Upaya_CODC_Settings::default_text( 'cancelled_text' ),
			),

			array( 'section' => __( 'Emails to you', 'kavach-cod-order-verification' ) ),
			array(
				'key'     => 'new_order_email',
				'type'    => 'select',
				'label'   => __( '"New order" email', 'kavach-cod-order-verification' ),
				'options' => array(
					'placed'    => __( 'When the order is placed (as WooCommerce does)', 'kavach-cod-order-verification' ),
					'confirmed' => __( 'Only when the order is confirmed', 'kavach-cod-order-verification' ),
				),
			),
			array(
				'key'   => 'admin_cancel_email',
				'type'  => 'checkbox',
				'label' => __( '"Cancelled order" email', 'kavach-cod-order-verification' ),
				'text'  => __( 'Email me when a customer cancels an order that was awaiting confirmation', 'kavach-cod-order-verification' ),
			),

			array( 'section' => __( 'Savings estimate', 'kavach-cod-order-verification' ) ),
			array(
				'key'   => 'rto_cost',
				'type'  => 'decimal',
				/* translators: %s: currency symbol. */
				'label' => sprintf( __( 'Cost of one returned parcel (%s)', 'kavach-cod-order-verification' ), $currency ),
				'desc'  => __( 'What an unpaid COD parcel that comes back (RTO) costs you: shipping both ways and packing. Used only for the "Estimated shipping saved" number.', 'kavach-cod-order-verification' ),
			),
		);
	}

	/**
	 * A pointer to WooCommerce's "Cancelled order" email for customers when it exists and is off.
	 *
	 * @return array{0:string,1:string}|null URL and text, or null.
	 */
	private static function cancelled_email_hint() {
		$mailer = WC()->mailer();
		if ( ! isset( $mailer->emails['WC_Email_Customer_Cancelled_Order'] ) || $mailer->emails['WC_Email_Customer_Cancelled_Order']->is_enabled() ) {
			return null;
		}
		return array(
			admin_url( 'admin.php?page=wc-settings&tab=email&section=wc_email_customer_cancelled_order' ),
			__( 'Customers are not emailed when an order is cancelled. To tell them, turn on WooCommerce\'s "Cancelled order" email for customers.', 'kavach-cod-order-verification' ),
		);
	}

	/**
	 * Saves the settings.
	 */
	public static function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'kavach-cod-order-verification' ) );
		}
		check_admin_referer( 'upaya_codc_save' );
		$posted = isset( $_POST['upaya_codc'] ) && is_array( $_POST['upaya_codc'] ) ? wp_unslash( $_POST['upaya_codc'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitized below by its field type.
		$values = array();
		foreach ( self::fields() as $field ) {
			if ( empty( $field['key'] ) ) {
				continue;
			}
			$values[ $field['key'] ] = self::sanitize_field( $field, isset( $posted[ $field['key'] ] ) ? $posted[ $field['key'] ] : null );
		}
		Upaya_CODC_Settings::update( $values );
		Upaya_CODC_Stats::flush();
		wp_safe_redirect( self::url( array( 'upaya_codc_notice' => 'saved' ) ) );
		exit;
	}

	/**
	 * Sanitizes one posted value.
	 *
	 * @param array $field Field definition.
	 * @param mixed $value Posted value.
	 * @return mixed
	 */
	private static function sanitize_field( array $field, $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		switch ( $field['type'] ) {
			case 'checkbox':
				return '' !== $value ? 'yes' : 'no';
			case 'select':
				$value = sanitize_key( $value );
				return isset( $field['options'][ $value ] ) ? $value : (string) Upaya_CODC_Settings::defaults()[ $field['key'] ];
			case 'number':
				return max( $field['min'], min( $field['max'], (int) $value ) );
			case 'decimal':
				return max( 0, (float) wc_format_decimal( sanitize_text_field( $value ) ) );
			case 'phone':
				return substr( preg_replace( '/\D+/', '', $value ), 0, 15 );
			case 'textarea':
				return substr( sanitize_textarea_field( $value ), 0, 1000 );
			case 'text':
				return substr( sanitize_text_field( $value ), 0, 200 );
		}
		return null;
	}

	/**
	 * Renders the screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice after the settings were saved.
		$notice = isset( $_GET['upaya_codc_notice'] ) ? sanitize_key( wp_unslash( $_GET['upaya_codc_notice'] ) ) : '';

		echo '<div class="wrap upaya-codc">';
		echo '<h1 class="upaya-codc-heading">' . esc_html__( 'COD Verification', 'kavach-cod-order-verification' ) . ' ';
		if ( Upaya_CODC_Settings::on( 'enabled' ) ) {
			echo '<span class="upaya-codc-pill is-on">' . esc_html__( 'On', 'kavach-cod-order-verification' ) . '</span>';
		} else {
			echo '<span class="upaya-codc-pill is-off">' . esc_html__( 'Off', 'kavach-cod-order-verification' ) . '</span>';
		}
		echo '</h1>';

		if ( 'saved' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'kavach-cod-order-verification' ) . '</p></div>';
		}
		self::warnings();
		self::render_stats();
		self::render_form();
		echo '</div>';
	}

	/**
	 * Things that stop the plugin from working as expected.
	 */
	private static function warnings() {
		$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		if ( ! isset( $gateways['cod'] ) || 'yes' !== $gateways['cod']->enabled ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Cash on delivery is turned off in WooCommerce, so no order needs confirmation.', 'kavach-cod-order-verification' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=cod' ) ) . '">' . esc_html__( 'Cash on delivery settings', 'kavach-cod-order-verification' ) . '</a></p></div>';
		}
		if ( ! Upaya_CODC_Emails::is_enabled( 'confirm' ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The "COD order confirmation" email is turned off, so customers can only confirm on the order received page or on WhatsApp.', 'kavach-cod-order-verification' ) . ' <a href="' . esc_url( Upaya_CODC_Emails::settings_url( 'confirm' ) ) . '">' . esc_html__( 'Email settings', 'kavach-cod-order-verification' ) . '</a></p></div>';
		}
		$reminder = Upaya_CODC_Settings::reminder_hours();
		$cancel   = Upaya_CODC_Settings::cancel_hours();
		if ( $reminder > 0 && $cancel > 0 && $reminder >= $cancel ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'The reminder is set to go out after the automatic cancellation, so it will never be sent. Use a smaller number of hours for the reminder.', 'kavach-cod-order-verification' ) . '</p></div>';
		}
	}

	/**
	 * The 30-day numbers.
	 */
	private static function render_stats() {
		$stats = Upaya_CODC_Stats::get( 30 );
		$cost  = (float) Upaya_CODC_Settings::get( 'rto_cost' );

		echo '<div class="upaya-codc-panel">';
		echo '<h2>' . esc_html__( 'Last 30 days', 'kavach-cod-order-verification' ) . '</h2>';
		echo '<div class="upaya-codc-cards">';
		self::card( number_format_i18n( $stats['needed'] ), __( 'COD orders needing confirmation', 'kavach-cod-order-verification' ) );
		$note = '';
		if ( $stats['store_confirmed'] > 0 ) {
			/* translators: %s: number of orders. */
			$note = sprintf( __( '%s of them marked by you', 'kavach-cod-order-verification' ), number_format_i18n( $stats['store_confirmed'] ) );
		}
		self::card( number_format_i18n( $stats['confirmed'] ), __( 'Confirmed', 'kavach-cod-order-verification' ), $note );
		self::card( number_format_i18n( $stats['cancelled'] ), __( 'Cancelled by the customer', 'kavach-cod-order-verification' ) );
		self::card( number_format_i18n( $stats['auto_cancelled'] ), __( 'Cancelled automatically (no reply)', 'kavach-cod-order-verification' ) );
		self::card( null === $stats['rate'] ? '–' : number_format_i18n( $stats['rate'], 1 ) . '%', __( 'Confirmation rate', 'kavach-cod-order-verification' ), __( 'Of the orders that were confirmed or cancelled', 'kavach-cod-order-verification' ) );
		self::card(
			wp_strip_all_tags( html_entity_decode( wc_price( $stats['money_saved'] ), ENT_QUOTES ) ),
			__( 'Estimated shipping saved', 'kavach-cod-order-verification' ),
			/* translators: 1: number of parcels, 2: cost of one parcel. */
			sprintf( __( '%1$s parcels not shipped × %2$s', 'kavach-cod-order-verification' ), number_format_i18n( $stats['parcels_saved'] ), wp_strip_all_tags( html_entity_decode( wc_price( $cost ), ENT_QUOTES ) ) ),
			'is-highlight'
		);
		echo '</div>';

		$waiting = Upaya_CODC_Status::count();
		echo '<p class="upaya-codc-waiting">';
		/* translators: %s: number of orders. */
		echo esc_html( sprintf( _n( '%s order is waiting for the customer right now.', '%s orders are waiting for the customer right now.', $waiting, 'kavach-cod-order-verification' ), number_format_i18n( $waiting ) ) );
		echo ' <a href="' . esc_url( self::orders_url( Upaya_CODC_Status::KEY ) ) . '">' . esc_html__( 'View them', 'kavach-cod-order-verification' ) . '</a>';
		if ( $stats['store_cancelled'] > 0 ) {
			/* translators: %s: number of orders. */
			echo ' ' . esc_html( sprintf( _n( '%s order awaiting confirmation was cancelled by you in the last 30 days (not counted as saved).', '%s orders awaiting confirmation were cancelled by you in the last 30 days (not counted as saved).', $stats['store_cancelled'], 'kavach-cod-order-verification' ), number_format_i18n( $stats['store_cancelled'] ) ) );
		}
		echo '</p>';
		echo '</div>';
	}

	/**
	 * One number card.
	 *
	 * @param string $value Value (plain text).
	 * @param string $label Label.
	 * @param string $note  Small print.
	 * @param string $class Extra class.
	 */
	private static function card( $value, $label, $note = '', $class = '' ) {
		echo '<div class="upaya-codc-card ' . esc_attr( $class ) . '"><span class="upaya-codc-card-value">' . esc_html( $value ) . '</span><span class="upaya-codc-card-label">' . esc_html( $label ) . '</span>';
		if ( '' !== $note ) {
			echo '<span class="upaya-codc-card-note">' . esc_html( $note ) . '</span>';
		}
		echo '</div>';
	}

	/**
	 * Settings form.
	 */
	private static function render_form() {
		$open = false;
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="upaya-codc-form" id="upaya-codc-settings">';
		wp_nonce_field( 'upaya_codc_save' );
		echo '<input type="hidden" name="action" value="upaya_codc_save">';
		foreach ( self::fields() as $field ) {
			if ( isset( $field['section'] ) ) {
				if ( $open ) {
					echo '</tbody></table>';
				}
				echo '<h2>' . esc_html( $field['section'] ) . '</h2>';
				if ( ! empty( $field['intro'] ) ) {
					echo '<p class="description">' . esc_html( $field['intro'] ) . '</p>';
				}
				echo '<table class="form-table" role="presentation"><tbody>';
				$open = true;
				continue;
			}
			self::render_field( $field );
		}
		if ( $open ) {
			echo '</tbody></table>';
		}
		echo '<p class="upaya-codc-email-links">';
		echo '<a href="' . esc_url( Upaya_CODC_Emails::settings_url( 'confirm' ) ) . '">' . esc_html__( 'Edit the confirmation email', 'kavach-cod-order-verification' ) . '</a> | ';
		echo '<a href="' . esc_url( Upaya_CODC_Emails::settings_url( 'reminder' ) ) . '">' . esc_html__( 'Edit the reminder email', 'kavach-cod-order-verification' ) . '</a>';
		echo '</p>';
		submit_button();
		echo '</form>';
	}

	/**
	 * One settings row.
	 *
	 * @param array $field Field definition.
	 */
	private static function render_field( array $field ) {
		$key   = $field['key'];
		$id    = 'upaya-codc-' . $key;
		$name  = 'upaya_codc[' . $key . ']';
		$value = Upaya_CODC_Settings::get( $key );

		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label></th><td>';
		switch ( $field['type'] ) {
			case 'checkbox':
				echo '<label><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="yes"' . checked( 'yes', $value, false ) . '> ' . esc_html( $field['text'] ) . '</label>';
				break;
			case 'select':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
				foreach ( $field['options'] as $option => $label ) {
					echo '<option value="' . esc_attr( $option ) . '"' . selected( $option, $value, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</select>';
				break;
			case 'number':
				echo '<input type="number" class="small-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) (int) $value ) . '" min="' . esc_attr( (string) $field['min'] ) . '" max="' . esc_attr( (string) $field['max'] ) . '">';
				break;
			case 'decimal':
				echo '<input type="text" inputmode="decimal" class="small-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( wc_format_localized_decimal( (string) $value ) ) . '">';
				break;
			case 'phone':
				echo '<input type="text" inputmode="numeric" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" placeholder="' . esc_attr( $field['placeholder'] ) . '" autocomplete="off">';
				break;
			case 'text':
				echo '<input type="text" class="large-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $value ) . '" placeholder="' . esc_attr( $field['placeholder'] ) . '">';
				break;
			case 'textarea':
				echo '<textarea class="large-text" rows="3" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" placeholder="' . esc_attr( $field['placeholder'] ) . '">' . esc_textarea( (string) $value ) . '</textarea>';
				break;
		}
		if ( ! empty( $field['desc'] ) ) {
			echo '<p class="description">' . esc_html( $field['desc'] ) . '</p>';
		}
		if ( ! empty( $field['link'] ) ) {
			echo '<p class="description"><a href="' . esc_url( $field['link'][0] ) . '">' . esc_html( $field['link'][1] ) . '</a></p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Adds the two actions to the "Order actions" box of an order awaiting confirmation.
	 *
	 * @param array         $actions Actions.
	 * @param WC_Order|null $order   Order (WooCommerce passes it since 6.x).
	 * @return array
	 */
	public static function order_actions( $actions, $order = null ) {
		if ( ! $order instanceof WC_Order ) {
			global $theorder;
			$order = $theorder;
		}
		if ( $order instanceof WC_Order && $order->has_status( Upaya_CODC_Status::SLUG ) && is_array( $actions ) ) {
			$actions['upaya_codc_confirm'] = __( 'Mark COD order as confirmed', 'kavach-cod-order-verification' );
			$actions['upaya_codc_resend']  = __( 'Resend COD confirmation email', 'kavach-cod-order-verification' );
		}
		return $actions;
	}

	/**
	 * Order action: mark as confirmed (for example after the customer confirmed on WhatsApp or by phone).
	 * WooCommerce has checked the nonce and the user's rights before running order actions.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function action_confirm( $order ) {
		if ( $order instanceof WC_Order && current_user_can( 'edit_shop_orders' ) ) {
			Upaya_CODC_Orders::confirm( $order, 'admin' );
		}
	}

	/**
	 * Order action: send the confirmation email again, with a new confirmation window.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function action_resend( $order ) {
		if ( ! $order instanceof WC_Order || ! current_user_can( 'edit_shop_orders' ) || ! $order->has_status( Upaya_CODC_Status::SLUG ) ) {
			return;
		}
		Upaya_CODC_Orders::restart_window( $order );
		$order->save();
		if ( Upaya_CODC_Emails::send( 'confirm', $order ) ) {
			$cancel_at = Upaya_CODC_Orders::cancel_at( $order );
			$note      = $cancel_at
				/* translators: %s: date and time. */
				? sprintf( __( 'COD confirmation email sent again. The customer has until %s to confirm.', 'kavach-cod-order-verification' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $cancel_at ) )
				: __( 'COD confirmation email sent again.', 'kavach-cod-order-verification' );
		} else {
			$note = __( 'The COD confirmation email could not be sent. Check that it is turned on in WooCommerce > Settings > Emails.', 'kavach-cod-order-verification' );
		}
		$order->add_order_note( $note, 0, true );
	}

	/**
	 * "Mark COD confirmed" in the orders list bulk actions (HPOS and legacy screens).
	 *
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		if ( is_array( $actions ) ) {
			// The key must not contain "mark_": WooCommerce treats those as status changes.
			$actions['upaya_codc_confirm'] = __( 'Mark COD confirmed', 'kavach-cod-order-verification' );
		}
		return $actions;
	}

	/**
	 * Runs the bulk action. WordPress (legacy screen) or WooCommerce (HPOS screen) has
	 * already checked the bulk-action nonce and the user's rights.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $action      Bulk action.
	 * @param array  $ids         Order IDs.
	 * @return string
	 */
	public static function handle_bulk( $redirect_to, $action, $ids ) {
		if ( 'upaya_codc_confirm' !== $action || ! current_user_can( 'edit_shop_orders' ) ) {
			return $redirect_to;
		}
		$done    = 0;
		$skipped = 0;
		foreach ( array_map( 'absint', (array) $ids ) as $id ) {
			$order = wc_get_order( $id );
			if ( $order instanceof WC_Order && Upaya_CODC_Orders::confirm( $order, 'admin' ) ) {
				++$done;
			} else {
				++$skipped;
			}
		}
		return add_query_arg(
			array(
				'upaya_codc_confirmed' => $done,
				'upaya_codc_skipped'   => $skipped,
			),
			remove_query_arg( array( 'upaya_codc_confirmed', 'upaya_codc_skipped', 'changed', 'bulk_action', 'ids' ), $redirect_to )
		);
	}

	/**
	 * Result of the bulk action.
	 */
	public static function bulk_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only result message after a bulk action.
		if ( ! isset( $_GET['upaya_codc_confirmed'] ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, self::ORDER_SCREENS, true ) ) {
			return;
		}
		$done    = absint( wp_unslash( $_GET['upaya_codc_confirmed'] ) );
		$skipped = isset( $_GET['upaya_codc_skipped'] ) ? absint( wp_unslash( $_GET['upaya_codc_skipped'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		/* translators: %s: number of orders. */
		$message = sprintf( _n( '%s order marked as COD confirmed.', '%s orders marked as COD confirmed.', $done, 'kavach-cod-order-verification' ), number_format_i18n( $done ) );
		if ( $skipped ) {
			/* translators: %s: number of orders. */
			$message .= ' ' . sprintf( _n( '%s order was skipped because it was not awaiting confirmation.', '%s orders were skipped because they were not awaiting confirmation.', $skipped, 'kavach-cod-order-verification' ), number_format_i18n( $skipped ) );
		}
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Confirmation details under the order status on the order screen.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function order_info( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$outcome = (string) $order->get_meta( Upaya_CODC_Orders::META_OUTCOME );
		if ( '' === $outcome ) {
			return;
		}
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$lines  = array();
		if ( Upaya_CODC_Orders::AWAITING === $outcome && $order->has_status( Upaya_CODC_Status::SLUG ) ) {
			/* translators: %s: date and time. */
			$lines[]  = sprintf( __( 'Waiting for the customer since %s.', 'kavach-cod-order-verification' ), wp_date( $format, Upaya_CODC_Orders::since( $order ) ) );
			$reminded = (int) $order->get_meta( Upaya_CODC_Orders::META_REMINDED );
			if ( $reminded ) {
				/* translators: %s: date and time. */
				$lines[] = sprintf( __( 'Reminder sent %s.', 'kavach-cod-order-verification' ), wp_date( $format, $reminded ) );
			}
			$cancel_at = Upaya_CODC_Orders::cancel_at( $order );
			if ( $cancel_at && Upaya_CODC_Settings::on( 'enabled' ) ) {
				/* translators: %s: date and time. */
				$lines[] = sprintf( __( 'Cancelled automatically after %s if not confirmed.', 'kavach-cod-order-verification' ), wp_date( $format, $cancel_at ) );
			}
		} else {
			$labels  = array(
				Upaya_CODC_Orders::CONFIRMED       => __( 'Confirmed by the customer', 'kavach-cod-order-verification' ),
				Upaya_CODC_Orders::ADMIN_CONFIRMED => __( 'Confirmed by the store', 'kavach-cod-order-verification' ),
				Upaya_CODC_Orders::CANCELLED       => __( 'Cancelled by the customer', 'kavach-cod-order-verification' ),
				Upaya_CODC_Orders::AUTO_CANCELLED  => __( 'Cancelled automatically (not confirmed in time)', 'kavach-cod-order-verification' ),
				Upaya_CODC_Orders::ADMIN_CANCELLED => __( 'Cancelled by the store', 'kavach-cod-order-verification' ),
				Upaya_CODC_Orders::AWAITING        => __( 'Was awaiting confirmation', 'kavach-cod-order-verification' ),
			);
			$done    = (int) $order->get_meta( Upaya_CODC_Orders::META_DONE );
			$lines[] = ( isset( $labels[ $outcome ] ) ? $labels[ $outcome ] : $outcome ) . ( $done ? ' (' . wp_date( $format, $done ) . ')' : '' );
		}
		echo '<p class="form-field form-field-wide upaya-codc-order-info"><strong>' . esc_html__( 'COD confirmation:', 'kavach-cod-order-verification' ) . '</strong><br>' . esc_html( implode( ' ', $lines ) ) . '</p>';
	}
}
