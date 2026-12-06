<?php
/**
 * Removes everything Kavach COD Order Verification stored.
 *
 * Orders still in "COD awaiting confirmation" are moved to "On hold" first. Without the plugin
 * WooCommerce no longer knows that status and would leave those orders out of the Orders list.
 * Their stock stays reserved, as it was. See the readme FAQ.
 *
 * @package Upaya_CODC
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// 1. Orders still awaiting confirmation: move them to On hold and leave a note.
$upaya_codc_ids  = array();
$upaya_codc_hpos = $wpdb->prefix . 'wc_orders';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall; WooCommerce APIs cannot query a status that is no longer registered.
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $upaya_codc_hpos ) ) ) === $upaya_codc_hpos ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
	$upaya_codc_ids = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE status = %s', $upaya_codc_hpos, 'wc-codc-pending' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s WHERE status = %s', $upaya_codc_hpos, 'wc-on-hold', 'wc-codc-pending' ) );
}
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
$upaya_codc_ids = array_merge( $upaya_codc_ids, (array) $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_status = %s AND post_type = %s', $wpdb->posts, 'wc-codc-pending', 'shop_order' ) ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
$wpdb->query( $wpdb->prepare( 'UPDATE %i SET post_status = %s WHERE post_status = %s', $wpdb->posts, 'wc-on-hold', 'wc-codc-pending' ) );

$upaya_codc_stats = $wpdb->prefix . 'wc_order_stats';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $upaya_codc_stats ) ) ) === $upaya_codc_stats ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Keeps WooCommerce Analytics in line with the orders.
	$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s WHERE status = %s', $upaya_codc_stats, 'wc-on-hold', 'wc-codc-pending' ) );
}

$upaya_codc_ids = array_unique( array_filter( array_map( 'absint', $upaya_codc_ids ) ) );
foreach ( $upaya_codc_ids as $upaya_codc_id ) {
	wp_insert_comment(
		array(
			'comment_post_ID'  => $upaya_codc_id,
			'comment_author'   => 'WooCommerce',
			'comment_content'  => __( 'Kavach COD Order Verification was deleted, so this order was moved from "COD awaiting confirmation" to "On hold". Check with the customer before you ship it.', 'kavach-cod-order-verification' ),
			'comment_agent'    => 'WooCommerce',
			'comment_type'     => 'order_note',
			'comment_approved' => 1,
		)
	);
}

// 2. Settings, the link secret and the settings of the two emails.
foreach ( array( 'upaya_codc_settings', 'upaya_codc_secret', 'woocommerce_upaya_codc_confirm_settings', 'woocommerce_upaya_codc_reminder_settings' ) as $upaya_codc_option ) {
	delete_option( $upaya_codc_option );
}

// 3. Cached numbers, rate-limit counters and order locks.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing the plugin's own transients and lock rows.
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_upaya_codc_' ) . '%', $wpdb->esc_like( '_transient_timeout_upaya_codc_' ) . '%', $wpdb->esc_like( 'upaya_codc_lock_' ) . '%' ) );

// 4. Order meta added by the plugin (legacy and HPOS storage).
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing the plugin's own order meta.
$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->postmeta, $wpdb->esc_like( '_upaya_codc_' ) . '%' ) );
$upaya_codc_meta = $wpdb->prefix . 'wc_orders_meta';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall.
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $upaya_codc_meta ) ) ) === $upaya_codc_meta ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing the plugin's own order meta.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $upaya_codc_meta, $wpdb->esc_like( '_upaya_codc_' ) . '%' ) );
}

// 5. Scheduled job.
wp_unschedule_hook( 'upaya_codc_hourly' );

// Orders and their meta were changed directly in the database: drop cached copies.
wp_cache_flush();
