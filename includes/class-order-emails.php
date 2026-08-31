<?php
/**
 * Order email subject and recipient routing.
 *
 * Two problems this solves, both raised by the restaurant:
 *
 * 1. The default "New order #1057" subject told staff nothing. They
 *    run two branches and two fulfilment types, and had to open every
 *    email to find out which. The subject is now scannable in a list:
 *
 *        NEW ORDER #1057 | TBILISI | SHABBAT | 14 AUG
 *
 * 2. Both branches received every order. Each branch can now have its
 *    own address, set under EPA Booking > Branch emails. A branch with
 *    no address configured simply keeps WooCommerce's default
 *    recipient, so nothing is ever silently lost.
 *
 * Only the admin "New order" email is touched. Customer-facing emails
 * keep WooCommerce's own wording.
 *
 * Self-guarding like the other WooCommerce-facing classes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Order_Emails {

	/** @var EPA_Booking_Engine_Order_Emails|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->hooks();
		}
		return self::$instance;
	}

	private function hooks() {
		if ( ! function_exists( 'WC' ) ) {
			return;
		}

		add_filter( 'woocommerce_email_subject_new_order', array( $this, 'filter_subject' ), 10, 2 );
		add_filter( 'woocommerce_email_recipient_new_order', array( $this, 'filter_recipient' ), 10, 2 );
	}

	/* ---------------------------------------------------------------
	 * Subject
	 * ------------------------------------------------------------- */

	/**
	 * NEW ORDER #1057 | TBILISI | SHABBAT | 14 AUG
	 *
	 * Every segment after the order number is skipped when unknown, so
	 * a takeaway-only order with no branch still produces a valid,
	 * shorter subject rather than empty pipes.
	 */
	public function filter_subject( $subject, $order ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return $subject;
		}

		$parts = array( sprintf( 'NEW ORDER #%s', $order->get_order_number() ) );

		$branch = $this->order_branch( $order );
		if ( $branch ) {
			$parts[] = $this->upper( $branch );
		}

		$parts[] = $this->upper( $this->order_type( $order ) );

		$date = $this->order_shabbat_date( $order );
		if ( $date ) {
			$parts[] = $this->upper( $date );
		}

		return implode( ' | ', $parts );
	}

	/**
	 * SHABBAT, TAKEAWAY, or both. Mixed orders became possible once the
	 * cart stopped being emptied for every booking — see
	 * class-checkout-controller.php.
	 */
	private function order_type( $order ) {
		$has_booking = false;
		$has_other   = false;

		foreach ( $order->get_items() as $item ) {
			if ( $item->get_meta( '_epa_booking_id' ) ) {
				$has_booking = true;
			} else {
				$has_other = true;
			}
		}

		if ( $has_booking && $has_other ) {
			return 'SHABBAT+TAKEAWAY';
		}

		return $has_booking ? 'SHABBAT' : 'TAKEAWAY';
	}

	/* ---------------------------------------------------------------
	 * Recipient
	 * ------------------------------------------------------------- */

	/**
	 * Routes the admin notification to the branch that has to cook it.
	 * Falls back to the WooCommerce recipient whenever the branch is
	 * unknown or has no address configured.
	 */
	public function filter_recipient( $recipient, $order ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return $recipient;
		}

		$branch_key = $this->order_branch_key( $order );

		if ( ! $branch_key ) {
			return $recipient;
		}

		$emails = self::get_branch_emails();
		$email  = isset( $emails[ $branch_key ] ) ? trim( $emails[ $branch_key ] ) : '';

		return $email ? $email : $recipient;
	}

	/**
	 * Reads the configured per-branch addresses. Stored separately from
	 * the 'branches' setting so that get_branches() keeps returning a
	 * plain key => label map, which branch_label() depends on.
	 */
	public static function get_branch_emails() {
		$settings = EPA_Booking_Engine_Plugin::get_settings();

		return isset( $settings['branch_emails'] ) && is_array( $settings['branch_emails'] )
			? $settings['branch_emails']
			: array();
	}

	/* ---------------------------------------------------------------
	 * Reading the booking off the order
	 * ------------------------------------------------------------- */

	private function booking_id( $order ) {
		$booking_id = (int) $order->get_meta( '_epa_booking_id' );

		if ( $booking_id ) {
			return $booking_id;
		}

		foreach ( $order->get_items() as $item ) {
			$item_booking_id = (int) $item->get_meta( '_epa_booking_id' );
			if ( $item_booking_id ) {
				return $item_booking_id;
			}
		}

		return 0;
	}

	private function order_branch_key( $order ) {
		$booking_id = $this->booking_id( $order );

		return $booking_id ? (string) get_post_meta( $booking_id, 'branch', true ) : '';
	}

	private function order_branch( $order ) {
		$branch_key = $this->order_branch_key( $order );

		if ( ! $branch_key ) {
			return '';
		}

		$branches = EPA_Booking_Engine_Plugin::get_branches();

		return isset( $branches[ $branch_key ] ) ? $branches[ $branch_key ] : $branch_key;
	}

	/**
	 * "14 AUG" from the booking's stored Shabbat date. Falls back to the
	 * saved label when the date cannot be parsed, and to nothing at all
	 * for orders without a booking.
	 */
	private function order_shabbat_date( $order ) {
		$booking_id = $this->booking_id( $order );

		if ( ! $booking_id ) {
			return '';
		}

		$date = (string) get_post_meta( $booking_id, 'shabbat_date', true );

		if ( $date ) {
			$timestamp = strtotime( $date );
			if ( $timestamp ) {
				return gmdate( 'j M', $timestamp );
			}
		}

		return (string) get_post_meta( $booking_id, 'shabbat_label', true );
	}

	/** Multibyte-safe uppercase, so a Hebrew branch label is left alone. */
	private function upper( $text ) {
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $text, 'UTF-8' ) : strtoupper( $text );
	}
}
