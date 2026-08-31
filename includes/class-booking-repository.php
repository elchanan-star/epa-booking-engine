<?php
/**
 * Booking ↔ WooCommerce Order relationship lookup.
 *
 * The single place anything in this plugin resolves "which WooCommerce
 * order belongs to this booking" — replacing 6 call sites across the
 * admin classes that each read `_wc_order_id` post meta directly with
 * no fallback, which was the root cause of bookings showing "Not
 * checked out yet" even when a real, correctly-linked order existed.
 *
 * find_order_for_booking() tries the fast path first (`_wc_order_id`
 * meta on the booking). If that's missing or stale, it falls back to
 * searching WooCommerce orders by `_epa_booking_id` — the order's own
 * side of the same link, written by class-woocommerce.php at the same
 * moment, in the same method call, as the booking's `_wc_order_id`. If
 * that search finds a match, the booking's `_wc_order_id` is repaired
 * on the spot, so every subsequent lookup hits the fast path again.
 *
 * This does not touch class-rest.php, class-checkout-controller.php or
 * class-woocommerce.php — it only adds a recovery path in front of a
 * relationship those files already establish.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Booking_Repository {

	/**
	 * @param int $booking_id
	 * @return WC_Order|null
	 */
	public static function find_order_for_booking( $booking_id ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return null;
		}

		$order_id = (int) get_post_meta( $booking_id, '_wc_order_id', true );

		if ( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				return $order;
			}
			// $order_id was set but no longer resolves (e.g. the order
			// was deleted). Fall through to the recovery search instead
			// of reporting "no order" — the booking meta may just be
			// pointing at a stale ID while a real order still exists.
		}

		$order = self::search_order_by_booking_id( $booking_id );

		if ( $order ) {
			self::repair_link( $booking_id, $order );
		}

		return $order;
	}

	/**
	 * True only when there was evidence of a link that's now broken
	 * (a non-empty _wc_order_id that no longer resolves) AND the
	 * recovery search in find_order_for_booking() also failed to find
	 * a substitute. Distinct from "never checked out" (no order ID was
	 * ever set and none was found either).
	 */
	public static function is_orphaned( $booking_id ) {
		$order_id = (int) get_post_meta( $booking_id, '_wc_order_id', true );

		if ( ! $order_id || ! function_exists( 'wc_get_order' ) ) {
			return false;
		}

		if ( wc_get_order( $order_id ) ) {
			return false;
		}

		return null === self::search_order_by_booking_id( $booking_id );
	}

	/**
	 * _epa_booking_id is written at two different levels by
	 * class-woocommerce.php: on the order ITEM (copy_booking_meta_to_line_item(),
	 * tied to woocommerce_checkout_create_order_line_item — always fires
	 * during checkout), and separately on the ORDER itself
	 * (link_order_to_booking(), tied to the later woocommerce_checkout_order_created
	 * hook). If the order-level write ever fails to complete, the
	 * item-level one still reliably exists. So: try order-level meta
	 * first (wc_get_orders(), HPOS-safe CRUD), then fall back to order
	 * item meta if that comes up empty.
	 */
	private static function search_order_by_booking_id( $booking_id ) {
		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'meta_key'   => '_epa_booking_id',
				'meta_value' => $booking_id,
				'return'     => 'objects',
			)
		);

		if ( ! empty( $orders ) ) {
			return $orders[0];
		}

		return self::search_order_by_line_item_meta( $booking_id );
	}

	/**
	 * Order items and order item meta live in the {$wpdb->prefix}woocommerce_order_items /
	 * {$wpdb->prefix}woocommerce_order_itemmeta tables in both legacy and
	 * HPOS storage — HPOS only moves order-level data to custom tables,
	 * line items are unaffected — so this direct, prepared query (table
	 * names built from $wpdb->prefix, never hardcoded) is safe under
	 * either, and on any site regardless of table prefix. There is no
	 * higher-level WC_Order_Item_Query API for "find the order that owns
	 * an item with this meta value", hence $wpdb here.
	 */
	private static function search_order_by_line_item_meta( $booking_id ) {
		global $wpdb;

		$order_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT order_items.order_id
				FROM {$wpdb->prefix}woocommerce_order_itemmeta AS item_meta
				INNER JOIN {$wpdb->prefix}woocommerce_order_items AS order_items
					ON order_items.order_item_id = item_meta.order_item_id
				WHERE item_meta.meta_key = '_epa_booking_id'
				AND item_meta.meta_value = %d
				LIMIT 1",
				$booking_id
			)
		);

		return $order_id ? wc_get_order( (int) $order_id ) : null;
	}

	/**
	 * Repairs both sides: the booking's _wc_order_id (the fast path for
	 * every future lookup), and — if it was missing — the order's own
	 * order-level _epa_booking_id meta, so link_order_to_booking()'s own
	 * "already linked" guard is consistent too if it ever runs again for
	 * this order.
	 */
	private static function repair_link( $booking_id, $order ) {
		update_post_meta( $booking_id, '_wc_order_id', $order->get_id() );

		if ( ! $order->get_meta( '_epa_booking_id' ) ) {
			$order->update_meta_data( '_epa_booking_id', $booking_id );
			$order->update_meta_data( '_epa_booking_reference', EPA_Booking_Engine_Booking_Admin::get_booking_reference( $booking_id ) );
			$order->save();
		}
	}
}
