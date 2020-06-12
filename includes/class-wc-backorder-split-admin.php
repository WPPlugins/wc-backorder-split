<?php
/**
 * WC Backorder Split Admin
 *
 * @version 1.4
 * @package WCBS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * WC_Backorder_Split_Admin Class
 */
class WC_Backorder_Split_Admin {

	/**
	 * Hook actions and filters
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'wcbs_admin_styles' ) );

		// Display formatted order total.
		add_filter( 'woocommerce_get_formatted_order_total', array( __CLASS__, 'wcbs_display_modified_formatted_total' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Enqueue styles.
	 */
	public static function wcbs_admin_styles() {
		wp_enqueue_style( 'wcbs-admin-css', wcbs()->plugin_url() . 'assets/admin/css/admin.css', array(), wcbs()->version );
	}

	/**
	 * Display modified formatted total.
	 *
	 * @param string   $formatted_total  Total to display.
	 * @param WC_Order $order            Order data.
	 */
	public static function wcbs_display_modified_formatted_total( $formatted_total, $order ) {
		if ( $order ) {
			$order_id = $order->get_id();
			if ( ! empty( $order_id ) ) {
				$modified_order_total = get_post_meta( $order_id, '_modified_order_total', true ) ? wc_price( get_post_meta( $order_id, '_modified_order_total', true ), array( 'currency' => $order->get_currency() ) ) : $formatted_total;
				return $modified_order_total;
			}
		}
		return $formatted_total;
	}

}
