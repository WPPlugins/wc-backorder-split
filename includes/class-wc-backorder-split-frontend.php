<?php
/**
 * WC Backorder Split Front-End
 *
 * @version 1.4
 * @package WCBS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * WC_Backorder_Split_Frontend Class
 */
class WC_Backorder_Split_Frontend {

	/**
	 * Hook actions and filters
	 */
	public static function init() {

		add_action( 'woocommerce_thankyou', array( __CLASS__, 'wcbs_review_and_split_order' ), PHP_INT_MAX );

		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'store_backorder_product_stocks_in_session' ), PHP_INT_MAX, 6 );
	}

	/**
	 * Store product quantity that are not in stock in session.
	 *
	 * @param string $cart_item_key Cart item key.
	 * @param int    $product_id Product ID.
	 * @param int    $quantity Product quantity.
	 * @param int    $variation_id Variation ID.
	 * @param array  $variation Variation data.
	 * @param array  $cart_item_data cart item data.
	 */
	public static function store_backorder_product_stocks_in_session( $cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data ) {

		$product_id = empty( $variation_id ) ? $product_id : $variation_id;

		$product = wc_get_product( $product_id );

		if ( empty( $product ) ) {
			return;
		}

		if ( ! $product->managing_stock() ) {
			return;
		}

		$backorder_sessions = WC()->session->get( 'wcbs_sessions' );

		if ( empty( $backorder_sessions ) ) {
			WC()->session->set( 'wcbs_sessions', array() );
			$backorder_sessions = WC()->session->get( 'wcbs_sessions' );
		}

		if ( $product->backorders_allowed() ) {

			$hold_stock_minutes       = (int) get_option( 'woocommerce_hold_stock_minutes', 0 );
			$current_session_order_id = isset( WC()->session->order_awaiting_payment ) ? absint( WC()->session->order_awaiting_payment ) : 0;

			// Check stock based on all items in the cart and consider any held stock within pending orders.
			$held_stock     = ( $hold_stock_minutes > 0 ) ? wc_get_held_stock_quantity( $product, $current_session_order_id ) : 0;

			if ( $product->get_stock_quantity() < ( $held_stock + $quantity ) ) {

				$backorder_stock = $quantity - $product->get_stock_quantity();
				$backorder_sessions[ $product_id ] = $backorder_stock;
				WC()->session->set( 'wcbs_sessions', $backorder_sessions );
			}
		}
	}

	/**
	 * Get product stock from session.
	 *
	 * @param mixed $product_id Product ID.
	 */
	public static function wcbs_product_session_stock( $product_id ) {
		$backorder_sessions = WC()->session->get( 'wcbs_sessions' );

		if ( empty( $backorder_sessions ) ) {
			return false;
		}

		if ( empty( $backorder_sessions[ $product_id ] ) ) {
			return false;
		}

		return $backorder_sessions[ $product_id ];
	}

	/**
	 * Check if order contains backorder products.
	 *
	 * @param  int $order_id Order ID.
	 * @return bool
	 */
	public static function wcbs_order_contains_backorder_products( $order_id ) {

		if ( ! $order_id ) {
			return false;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return false;
		}

		$order_items = $order->get_items( apply_filters( 'woocommerce_purchase_order_item_types', 'line_item' ) );

		foreach ( $order_items as $item_id => $item ) {
			$product = $item->get_product();

			if ( $product ) {

				$product_id = $product->get_id();

				// check data exists in session.
				if ( self::wcbs_product_session_stock( $product_id ) ) {
					return true;
					break;
				}
			}
		}

		return false;

	}

	/**
	 * Split products that are not in stock into separate order.
	 *
	 * @param mixed $order_id Order ID.
	 */
	public static function wcbs_review_and_split_order( $order_id ) {

		if ( ! $order_id ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$backorder_created = get_post_meta( $order_id, '_backorder_created', true );

		if ( ! empty( $backorder_created ) ) {
			return;
		}

		if ( self::wcbs_order_contains_backorder_products( $order_id ) ) {

			$original_order_total = (float) $order->get_total();
			$backorder = new WC_Order();

			$order_items = $order->get_items( apply_filters( 'woocommerce_purchase_order_item_types', 'line_item' ) );

			foreach ( $order_items as $item_id => $item ) {
				$product = $item->get_product();

				if ( $product ) {

					$product_id = $product->get_id();

					// check data exists in session.
					$backorder_stocks = self::wcbs_product_session_stock( $product_id );

					if ( ! empty( $backorder_stocks ) ) {
						$new_backorder_item_id = $backorder->add_product( $product, $backorder_stocks );

						$parent_order_item_quantity = $item->get_quantity() - max( 0, $backorder_stocks );

						if ( $parent_order_item_quantity > 0 ) {
							$item->set_quantity( $parent_order_item_quantity );
							$line_item_total = wc_get_price_excluding_tax( $product, array( 'qty' => $parent_order_item_quantity ) );
							$item->set_total( $line_item_total );
							$item->set_subtotal( $line_item_total );
							$line_item_item_id = $item->save();
						}
					}
				}
			}

			WC()->session->set( 'wcbs_sessions', array() );

			// Copy data from parent order.
			$data = $order->get_data();

			if ( ! empty( $data ) ) {

				$backorder_data = array(
					'parent_id'            => $order_id,
					'created_via'          => 'wcbs',
					'version'              => $data['version'],
					'currency'             => $data['currency'],
					'customer_id'          => $data['customer_id'],
					'customer_ip_address'  => $data['customer_ip_address'],
					'customer_user_agent'  => $data['customer_user_agent'],
					'customer_note'        => $data['customer_note'],
					'payment_method'       => $data['payment_method'],
					'payment_method_title' => $data['payment_method_title'],
					'transaction_id'       => $data['transaction_id'],
					'date_paid'            => $data['date_paid'],
					'date_paid_gmt'        => $data['date_paid_gmt'],
					'date_completed'       => $data['date_completed'],
					'date_completed_gmt'   => $data['date_completed_gmt'],
				);

				$backorder->set_props( $backorder_data );

				if ( ! empty( $data['billing'] ) ) {
					foreach ( $data['billing'] as $bkey => $bvalue ) {
						if ( is_callable( array( $backorder, 'set_billing_' . $bkey ) ) ) {
							$backorder->{"set_billing_{$bkey}"}( $bvalue );
						}
					}
				}

				if ( ! empty( $data['shipping'] ) ) {
					foreach ( $data['shipping'] as $skey => $svalue ) {
						if ( is_callable( array( $backorder, 'set_shipping_' . $skey ) ) ) {
							$backorder->{"set_shipping_{$skey}"}( $svalue );
						}
					}
				}
			}

			// Save the order.
			$backorder->calculate_totals();
			$order->calculate_totals();
			$backorder->set_status( 'backordered' );
			$backorder_id = $backorder->save();

			$backorder_total = (float) $backorder->get_total();

			if ( ! empty( $backorder_total ) ) {

				$modified_original_order_total = max( 0, $original_order_total - $backorder_total );
				update_post_meta( $order_id, '_modified_order_total', $modified_original_order_total );

			}

			$order->add_order_note( sprintf( __( 'Child Order ID #%d.', 'woocommerce' ), $backorder_id ) );
			$backorder->add_order_note( sprintf( __( 'Parent Order ID #%d.', 'woocommerce' ), $order_id ) );
		}

		// update order post meta.
		update_post_meta( $order_id, '_backorder_created', 'yes' );
	}

}
