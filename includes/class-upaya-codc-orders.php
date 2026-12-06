<?php
/**
 * The confirmation flow: which orders wait, confirm, cancel, reminders and auto-cancel.
 *
 * @package Upaya_CODC
 */

defined( 'ABSPATH' ) || exit;

/**
 * Moves cash-on-delivery orders through "COD awaiting confirmation".
 */
final class Upaya_CODC_Orders {

	/**
	 * Order meta: Unix time the current confirmation window started.
	 */
	const META_SINCE = '_upaya_codc_since';

	/**
	 * Order meta: status to use once the order is confirmed (what WooCommerce would have used).
	 */
	const META_NEXT = '_upaya_codc_next';

	/**
	 * Order meta: Unix time the reminder was sent.
	 */
	const META_REMINDED = '_upaya_codc_reminded';

	/**
	 * Order meta: awaiting, confirmed, admin_confirmed, cancelled, auto_cancelled or admin_cancelled.
	 */
	const META_OUTCOME = '_upaya_codc_outcome';

	/**
	 * Order meta: Unix time of the outcome.
	 */
	const META_DONE = '_upaya_codc_done';

	/**
	 * Order meta: how the outcome happened (email, thankyou, account, admin, auto, manual).
	 */
	const META_VIA = '_upaya_codc_via';

	const AWAITING        = 'awaiting';
	const CONFIRMED       = 'confirmed';
	const ADMIN_CONFIRMED = 'admin_confirmed';
	const CANCELLED       = 'cancelled';
	const AUTO_CANCELLED  = 'auto_cancelled';
	const ADMIN_CANCELLED = 'admin_cancelled';

	/**
	 * Cron hook for reminders and automatic cancellation.
	 */
	const CRON_HOOK = 'upaya_codc_hourly';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_cod_process_payment_order_status', array( __CLASS__, 'cod_status' ), 20, 2 );
		add_action( 'woocommerce_order_status_' . Upaya_CODC_Status::SLUG, array( __CLASS__, 'entered' ), 5, 2 );
		// Hold the stock like WooCommerce does for Processing and On hold; cancelling gives it back.
		add_action( 'woocommerce_order_status_' . Upaya_CODC_Status::SLUG, 'wc_maybe_reduce_stock_levels' );
		add_action( 'woocommerce_order_status_' . Upaya_CODC_Status::SLUG, 'wc_release_stock_for_order', 11 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'status_changed' ), 10, 4 );
		add_action( 'woocommerce_cancelled_order', array( __CLASS__, 'cancelled_from_account' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'cron' ) );
	}

	/**
	 * Sends new cash-on-delivery orders that need confirmation to "COD awaiting confirmation"
	 * instead of Processing. Runs for the block checkout (Store API), the classic checkout and
	 * the pay-for-order page, because they all call the COD gateway.
	 *
	 * Stock has already been reduced by WooCommerce at this point. Cancelling restores it.
	 *
	 * @param string        $status Status WooCommerce would use (processing, or on-hold for downloads).
	 * @param WC_Order|null $order  Order.
	 * @return string
	 */
	public static function cod_status( $status, $order = null ) {
		if ( ! $order instanceof WC_Order || ! Upaya_CODC_Settings::on( 'enabled' ) ) {
			return $status;
		}
		if ( ! in_array( $status, array( 'processing', 'on-hold' ), true ) || ! self::needs_confirmation( $order ) ) {
			return $status;
		}
		$order->update_meta_data( self::META_NEXT, $status );
		return Upaya_CODC_Status::SLUG;
	}

	/**
	 * Whether this cash-on-delivery order must be confirmed by the customer.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function needs_confirmation( WC_Order $order ) {
		switch ( (string) Upaya_CODC_Settings::get( 'scope' ) ) {
			case 'guests':
				$needs = 0 === (int) $order->get_customer_id();
				break;
			case 'first':
				$needs = self::is_first_order( $order );
				break;
			case 'amount':
				$needs = (float) $order->get_total() > (float) Upaya_CODC_Settings::get( 'min_amount' );
				break;
			default:
				$needs = true;
		}
		/**
		 * Filters whether a cash-on-delivery order has to be confirmed by the customer.
		 *
		 * @param bool     $needs Whether confirmation is needed.
		 * @param WC_Order $order Order.
		 */
		return (bool) apply_filters( 'upaya_codc_needs_confirmation', $needs, $order );
	}

	/**
	 * Whether the buyer has no earlier completed or processing order (matched by account,
	 * billing email or billing phone).
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function is_first_order( WC_Order $order ) {
		/**
		 * Filters the statuses of earlier orders that make a buyer a returning customer.
		 *
		 * @param string[] $statuses Statuses without the wc- prefix.
		 */
		$statuses = (array) apply_filters( 'upaya_codc_previous_order_statuses', array( 'completed', 'processing' ) );
		$base     = array(
			'status' => $statuses,
			'type'   => 'shop_order',
			'limit'  => 2,
			'return' => 'ids',
		);
		$lookups  = array();
		if ( $order->get_customer_id() ) {
			$lookups[] = array( 'customer_id' => (int) $order->get_customer_id() );
		}
		$email = trim( (string) $order->get_billing_email() );
		if ( '' !== $email ) {
			$lookups[] = array( 'billing_email' => $email );
			if ( strtolower( $email ) !== $email ) {
				$lookups[] = array( 'billing_email' => strtolower( $email ) );
			}
		}
		foreach ( self::phone_variants( (string) $order->get_billing_phone() ) as $phone ) {
			$lookups[] = array( 'billing_phone' => $phone );
		}
		foreach ( $lookups as $lookup ) {
			$found = array_diff( array_map( 'intval', (array) wc_get_orders( array_merge( $base, $lookup ) ) ), array( (int) $order->get_id() ) );
			if ( $found ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Ways the same phone number is commonly stored: as typed, digits only, last 10 digits.
	 *
	 * @param string $phone Phone.
	 * @return string[]
	 */
	private static function phone_variants( $phone ) {
		$phone  = trim( $phone );
		$digits = preg_replace( '/\D+/', '', $phone );
		if ( strlen( $digits ) < 6 ) {
			return array();
		}
		$variants = array( $phone, $digits );
		if ( strlen( $digits ) > 10 ) {
			$variants[] = substr( $digits, -10 );
		}
		return array_values( array_unique( $variants ) );
	}

	/**
	 * When the current confirmation window started.
	 *
	 * @param WC_Order $order Order.
	 * @return int Unix time.
	 */
	public static function since( WC_Order $order ) {
		$since = (int) $order->get_meta( self::META_SINCE );
		if ( $since > 0 ) {
			return $since;
		}
		$created = $order->get_date_created();
		return $created ? $created->getTimestamp() : time();
	}

	/**
	 * Unix time an unconfirmed order will be cancelled, or 0 when automatic cancellation is off.
	 *
	 * @param WC_Order $order Order.
	 * @return int
	 */
	public static function cancel_at( WC_Order $order ) {
		$hours = Upaya_CODC_Settings::cancel_hours();
		return $hours > 0 ? self::since( $order ) + $hours * HOUR_IN_SECONDS : 0;
	}

	/**
	 * An order entered "COD awaiting confirmation" (from checkout or changed by hand):
	 * start a new confirmation window with a new link key. The confirmation email is sent
	 * right after this by WooCommerce's email system.
	 *
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order.
	 */
	public static function entered( $order_id, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		self::start_window( $order );
		if ( ! $order->get_meta( self::META_NEXT ) ) {
			$order->update_meta_data( self::META_NEXT, 'processing' );
		}
		$order->update_meta_data( self::META_OUTCOME, self::AWAITING );
		$order->delete_meta_data( self::META_DONE );
		$order->delete_meta_data( self::META_VIA );
		$order->save();
		Upaya_CODC_Stats::flush();
	}

	/**
	 * Starts a new confirmation round: new link key (links from an earlier round stop working),
	 * the clock restarts and the reminder can be sent again. Does not save the order.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function start_window( WC_Order $order ) {
		Upaya_CODC_Token::rotate_key( $order );
		self::restart_window( $order );
	}

	/**
	 * Restarts the clock (used when the store resends the email): the customer gets the full
	 * confirmation time again and links already sent keep working. Does not save the order.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function restart_window( WC_Order $order ) {
		if ( '' === (string) $order->get_meta( Upaya_CODC_Token::META_KEY ) ) {
			Upaya_CODC_Token::rotate_key( $order );
		}
		$order->update_meta_data( self::META_SINCE, time() );
		$order->delete_meta_data( self::META_REMINDED );
	}

	/**
	 * Status to move a confirmed order to.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private static function next_status( WC_Order $order ) {
		$next  = (string) $order->get_meta( self::META_NEXT );
		$valid = array_map(
			static function ( $key ) {
				return 0 === strpos( $key, 'wc-' ) ? substr( $key, 3 ) : $key;
			},
			array_keys( wc_get_order_statuses() )
		);
		if ( '' === $next || Upaya_CODC_Status::SLUG === $next || ! in_array( $next, $valid, true ) ) {
			$next = 'processing';
		}
		/**
		 * Filters the status a confirmed order moves to.
		 *
		 * @param string   $next  processing, or on-hold for orders with downloadable items.
		 * @param WC_Order $order Order.
		 */
		return (string) apply_filters( 'upaya_codc_confirmed_status', $next, $order );
	}

	/**
	 * Confirms an order that is awaiting confirmation.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $via   email, thankyou, account or admin.
	 * @return bool False when the order was not awaiting confirmation.
	 */
	public static function confirm( WC_Order $order, $via ) {
		if ( ! $order->has_status( Upaya_CODC_Status::SLUG ) ) {
			return false;
		}
		$admin = 'admin' === $via;
		$order->update_meta_data( self::META_OUTCOME, $admin ? self::ADMIN_CONFIRMED : self::CONFIRMED );
		$order->update_meta_data( self::META_DONE, time() );
		$order->update_meta_data( self::META_VIA, sanitize_key( $via ) );
		$order->update_status( self::next_status( $order ), self::note( 'confirm', $via ), $admin );
		Upaya_CODC_Stats::flush();

		/**
		 * Fires after a COD order was confirmed.
		 *
		 * @param WC_Order $order Order.
		 * @param string   $via   email, thankyou, account or admin.
		 */
		do_action( 'upaya_codc_confirmed', $order, $via );
		return true;
	}

	/**
	 * Cancels an order that is awaiting confirmation. WooCommerce restores the stock.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $via   email, thankyou, account, admin or auto.
	 * @return bool False when the order was not awaiting confirmation.
	 */
	public static function cancel( WC_Order $order, $via ) {
		if ( ! $order->has_status( Upaya_CODC_Status::SLUG ) ) {
			return false;
		}
		if ( 'auto' === $via ) {
			$outcome = self::AUTO_CANCELLED;
		} elseif ( 'admin' === $via ) {
			$outcome = self::ADMIN_CANCELLED;
		} else {
			$outcome = self::CANCELLED;
		}
		$order->update_meta_data( self::META_OUTCOME, $outcome );
		$order->update_meta_data( self::META_DONE, time() );
		$order->update_meta_data( self::META_VIA, sanitize_key( $via ) );
		$order->update_status( 'cancelled', self::note( 'cancel', $via ), 'admin' === $via );
		Upaya_CODC_Stats::flush();

		if ( self::CANCELLED === $outcome && Upaya_CODC_Settings::on( 'admin_cancel_email' ) ) {
			Upaya_CODC_Emails::notify_store_of_cancellation( $order );
		}

		/**
		 * Fires after a COD order awaiting confirmation was cancelled.
		 *
		 * @param WC_Order $order Order.
		 * @param string   $via   email, thankyou, account, admin or auto.
		 */
		do_action( 'upaya_codc_cancelled', $order, $via );
		return true;
	}

	/**
	 * Order note for a confirmation or cancellation.
	 *
	 * @param string $what confirm or cancel.
	 * @param string $via  Channel.
	 * @return string
	 */
	private static function note( $what, $via ) {
		if ( 'confirm' === $what ) {
			switch ( $via ) {
				case 'email':
					return __( 'COD order confirmed by the customer with the link in the confirmation email.', 'kavach-cod-order-verification' );
				case 'thankyou':
					return __( 'COD order confirmed by the customer on the order received page.', 'kavach-cod-order-verification' );
				case 'account':
					return __( 'COD order confirmed by the customer from their account.', 'kavach-cod-order-verification' );
				default:
					return __( 'COD order marked as confirmed by the store.', 'kavach-cod-order-verification' );
			}
		}
		switch ( $via ) {
			case 'auto':
				return sprintf(
					/* translators: %d: number of hours. */
					_n( 'COD order not confirmed by the customer within %d hour, so it was cancelled automatically.', 'COD order not confirmed by the customer within %d hours, so it was cancelled automatically.', Upaya_CODC_Settings::cancel_hours(), 'kavach-cod-order-verification' ),
					Upaya_CODC_Settings::cancel_hours()
				);
			case 'admin':
				return __( 'COD order cancelled by the store.', 'kavach-cod-order-verification' );
			case 'email':
				return __( 'COD order cancelled by the customer with the link in the confirmation email.', 'kavach-cod-order-verification' );
			default:
				return __( 'COD order cancelled by the customer.', 'kavach-cod-order-verification' );
		}
	}

	/**
	 * Records what happened when someone moved an order out of "COD awaiting confirmation"
	 * by hand (order screen, bulk edit, REST API or another plugin).
	 *
	 * @param int           $order_id Order ID.
	 * @param string        $from     Old status.
	 * @param string        $to       New status.
	 * @param WC_Order|null $order    Order.
	 */
	public static function status_changed( $order_id, $from, $to, $order = null ) {
		if ( Upaya_CODC_Status::SLUG !== $from ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || self::AWAITING !== $order->get_meta( self::META_OUTCOME ) ) {
			return;
		}
		$not_shipping = in_array( $to, array( 'cancelled', 'failed', 'refunded', 'trash', 'pending', 'checkout-draft' ), true );
		$order->update_meta_data( self::META_OUTCOME, $not_shipping ? self::ADMIN_CANCELLED : self::ADMIN_CONFIRMED );
		$order->update_meta_data( self::META_DONE, time() );
		$order->update_meta_data( self::META_VIA, 'manual' );
		$order->save();
		Upaya_CODC_Stats::flush();
	}

	/**
	 * The customer cancelled from My Account > Orders (WooCommerce's own cancel button).
	 *
	 * @param int $order_id Order ID.
	 */
	public static function cancelled_from_account( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || self::ADMIN_CANCELLED !== $order->get_meta( self::META_OUTCOME ) || 'manual' !== $order->get_meta( self::META_VIA ) ) {
			return;
		}
		$order->update_meta_data( self::META_OUTCOME, self::CANCELLED );
		$order->update_meta_data( self::META_VIA, 'account' );
		$order->save();
		Upaya_CODC_Stats::flush();
		if ( Upaya_CODC_Settings::on( 'admin_cancel_email' ) ) {
			Upaya_CODC_Emails::notify_store_of_cancellation( $order );
		}
	}

	/**
	 * Hourly job: sends reminders, then cancels orders whose confirmation window is over.
	 * Works in batches; schedules a follow-up run when there is more to do.
	 */
	public static function cron() {
		if ( ! Upaya_CODC_Settings::on( 'enabled' ) ) {
			return;
		}
		$started  = time();
		$more     = false;
		$reminder = Upaya_CODC_Settings::reminder_hours();
		$cancel   = Upaya_CODC_Settings::cancel_hours();

		if ( $reminder > 0 && ( 0 === $cancel || $reminder < $cancel ) && Upaya_CODC_Emails::is_enabled( 'reminder' ) ) {
			$more = self::process(
				$started - $reminder * HOUR_IN_SECONDS,
				array(
					'meta_key'     => self::META_REMINDED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Small result set: only orders awaiting confirmation.
					'meta_compare' => 'NOT EXISTS',
				),
				array( __CLASS__, 'maybe_remind' ),
				$started
			);
		}
		if ( $cancel > 0 ) {
			$more = self::process( $started - $cancel * HOUR_IN_SECONDS, array(), array( __CLASS__, 'maybe_auto_cancel' ), $started ) || $more;
		}
		if ( $more && ! wp_next_scheduled( self::CRON_HOOK, array( 'more' ) ) ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::CRON_HOOK, array( 'more' ) );
		}
	}

	/**
	 * Runs a callback on orders awaiting confirmation that were created before a time,
	 * oldest first, in batches. HPOS and legacy storage safe (wc_get_orders only).
	 *
	 * @param int      $before  Unix time.
	 * @param array    $extra   Extra query arguments.
	 * @param callable $handle  Gets an order ID, returns true when it acted on the order.
	 * @param int      $started When the job started.
	 * @return bool True when orders are left for a follow-up run.
	 */
	private static function process( $before, array $extra, $handle, $started ) {
		/**
		 * Filters how many orders the hourly job loads per query.
		 *
		 * @param int $size Batch size.
		 */
		$batch   = max( 1, min( 500, (int) apply_filters( 'upaya_codc_batch_size', 50 ) ) );
		$skipped = 0;
		for ( $round = 0; $round < 4; $round++ ) {
			if ( time() - $started > 20 ) {
				return true;
			}
			$ids = wc_get_orders(
				array_merge(
					array(
						'status'       => array( Upaya_CODC_Status::KEY ),
						'type'         => 'shop_order',
						'date_created' => '<' . (int) $before,
						'orderby'      => 'date',
						'order'        => 'ASC',
						'limit'        => $batch,
						'offset'       => $skipped,
						'return'       => 'ids',
					),
					$extra
				)
			);
			if ( empty( $ids ) || ! is_array( $ids ) ) {
				return false;
			}
			foreach ( $ids as $id ) {
				// Orders that were acted on drop out of the next query; skipped ones stay.
				if ( ! call_user_func( $handle, (int) $id ) ) {
					++$skipped;
				}
			}
			if ( count( $ids ) < $batch ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Sends the reminder for one order when it is due.
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	public static function maybe_remind( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || ! $order->has_status( Upaya_CODC_Status::SLUG ) || $order->get_meta( self::META_REMINDED ) ) {
			return false;
		}
		$now    = time();
		$since  = self::since( $order );
		$cancel = self::cancel_at( $order );
		if ( $since + Upaya_CODC_Settings::reminder_hours() * HOUR_IN_SECONDS > $now || ( $cancel > 0 && $cancel <= $now ) ) {
			return false;
		}
		// Mark first, so a failing mail server never causes a reminder every hour.
		$order->update_meta_data( self::META_REMINDED, $now );
		$order->save();
		$sent = Upaya_CODC_Emails::send( 'reminder', $order );
		if ( ! Upaya_CODC_Emails::woocommerce_notes_emails() ) {
			$order->add_order_note(
				$sent
					? __( 'COD confirmation reminder sent to the customer.', 'kavach-cod-order-verification' )
					: __( 'The COD confirmation reminder could not be sent.', 'kavach-cod-order-verification' )
			);
		}
		return true;
	}

	/**
	 * Cancels one order when its confirmation window is over.
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	public static function maybe_auto_cancel( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || ! $order->has_status( Upaya_CODC_Status::SLUG ) ) {
			return false;
		}
		$cancel = self::cancel_at( $order );
		if ( 0 === $cancel || $cancel > time() ) {
			return false;
		}
		return self::cancel( $order, 'auto' );
	}
}
