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

		// remove default order stock hook.
		remove_action( 'woocommerce_payment_complete', 'wc_maybe_reduce_stock_levels' );
		remove_action( 'woocommerce_order_status_completed', 'wc_maybe_reduce_stock_levels' );
		remove_action( 'woocommerce_order_status_processing', 'wc_maybe_reduce_stock_levels' );
		remove_action( 'woocommerce_order_status_on-hold', 'wc_maybe_reduce_stock_levels' );

		// Add default order stock hooks again.
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'wc_maybe_reduce_stock_levels' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'wc_maybe_reduce_stock_levels' ) );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'wc_maybe_reduce_stock_levels' ) );
		add_action( 'woocommerce_order_status_on-hold', array( __CLASS__, 'wc_maybe_reduce_stock_levels' ) );
	}

	/**
	 * Reduce stock levels for items within an order, if stock has not already been reduced for the items.
	 *
	 * @since 3.0.0
	 * @param int|WC_Order $order_id Order ID or order instance.
	 */
	public static function wc_reduce_stock_levels( $order_id ) {
		if ( is_a( $order_id, 'WC_Order' ) ) {
			$order    = $order_id;
			$order_id = $order->get_id();
		} else {
			$order = wc_get_order( $order_id );
		}
		// We need an order, and a store with stock management to continue.
		if ( ! $order || 'yes' !== get_option( 'woocommerce_manage_stock' ) || ! apply_filters( 'woocommerce_can_reduce_order_stock', true, $order ) ) {
			return;
		}

		$backorder_sessions = WC()->session->get( 'wcbs_sessions' );

		if ( empty( $backorder_sessions ) ) {
			WC()->session->set( 'wcbs_sessions', array() );
			$backorder_sessions = WC()->session->get( 'wcbs_sessions' );
		}

		$changes = array();

		// Loop over all items.
		foreach ( $order->get_items() as $item ) {
			if ( ! $item->is_type( 'line_item' ) ) {
				continue;
			}

			// Only reduce stock once for each item.
			$product            = $item->get_product();
			$item_stock_reduced = $item->get_meta( '_reduced_stock', true );

			if ( $item_stock_reduced || ! $product || ! $product->managing_stock() ) {
				continue;
			}

			$wcbs_stock_quantity = $product->get_stock_quantity();

			/**
			 * Filter order item quantity.
			 *
			 * @param int|float             $quantity Quantity.
			 * @param WC_Order              $order    Order data.
			 * @param WC_Order_Item_Product $item Order item data.
			 */
			$qty       = apply_filters( 'woocommerce_order_item_quantity', $item->get_quantity(), $order, $item );
			$item_name = $product->get_formatted_name();
			$new_stock = wc_update_product_stock( $product, $qty, 'decrease' );

			if ( is_wp_error( $new_stock ) ) {
				/* translators: %s item name. */
				$order->add_order_note( sprintf( __( 'Unable to reduce stock for item %s.', 'woocommerce' ), $item_name ) );
				continue;
			}

			$item->add_meta_data( '_reduced_stock', $qty, true );
			$item->save();

			$changes[] = array(
				'product' => $product,
				'from'    => $new_stock + $qty,
				'to'      => $new_stock,
			);

			if ( $wcbs_stock_quantity < 0 ) {
				continue;
			}

			if ( ( $product->backorders_allowed() ) && ( $new_stock < 0 ) ) {
				$product_id = $product->get_id();
				$backorder_sessions[ $product_id ] = abs( $new_stock );
			}
		}

		if ( ! empty( $backorder_sessions ) ) {
			WC()->session->set( 'wcbs_sessions', $backorder_sessions );
		}

		wc_trigger_stock_change_notifications( $order, $changes );

		do_action( 'woocommerce_reduce_order_stock', $order );
	}


	/**
	 * When a payment is complete, we can reduce stock levels for items within an order.
	 *
	 * @since 3.0.0
	 * @param int $order_id Order ID.
	 */
	public static function wc_maybe_reduce_stock_levels( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$stock_reduced  = $order->get_data_store()->get_stock_reduced( $order_id );
		$trigger_reduce = apply_filters( 'woocommerce_payment_complete_reduce_order_stock', ! $stock_reduced, $order_id );

		// Only continue if we're reducing stock.
		if ( ! $trigger_reduce ) {
			return;
		}

		self::wc_reduce_stock_levels( $order );

		// Ensure stock is marked as "reduced" in case payment complete or other stock actions are called.
		$order->get_data_store()->set_stock_reduced( $order_id, true );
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
		} else {
			// check if order items is already in backorder.
			$order_items = $order->get_items( apply_filters( 'woocommerce_purchase_order_item_types', 'line_item' ) );

			foreach ( $order_items as $item_id => $item ) {
				$product = $item->get_product();

				if ( $product ) {
					$wcbs_stock_quantity = $product->get_stock_quantity();
					if ( $wcbs_stock_quantity < 0 ) {
						$order->set_status( 'backordered' );
						$order->save();
					}
				}
			}
		}

		// update order post meta.
		update_post_meta( $order_id, '_backorder_created', 'yes' );
	}

}
