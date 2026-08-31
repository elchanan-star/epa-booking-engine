<?php
/**
 * Visual separation between the two things a customer can order:
 * a Shabbat meal booking (this plugin) and takeaway or any other
 * WooCommerce product.
 *
 * They share one WooCommerce cart and become one order — WooCommerce
 * has no second cart — but the restaurant fulfils them completely
 * differently: a booking is a table on Shabbat, takeaway is a Friday
 * pickup. Showing one merged total made staff read the wrong number.
 *
 * This class adds a subtotal row per section to the cart, the checkout
 * review, the order-received page, the my-account order view and the
 * order emails. It changes nothing about pricing, tax or the order
 * itself — it only adds rows a human reads.
 *
 * Nothing renders unless BOTH sections are present. An order that is
 * only a booking, or only takeaway, already has one unambiguous total.
 *
 * Self-guarding in the same way as the other WooCommerce-facing
 * classes: no-ops entirely if WooCommerce is inactive.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Order_Sections {

	/** @var EPA_Booking_Engine_Order_Sections|null */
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

		// Cart page and checkout review table.
		add_action( 'woocommerce_cart_totals_before_order_total', array( $this, 'render_cart_sections' ) );
		add_action( 'woocommerce_review_order_before_order_total', array( $this, 'render_cart_sections' ) );

		// Order-received page, my-account order view and every order email.
		add_filter( 'woocommerce_get_order_item_totals', array( $this, 'add_order_sections' ), 10, 2 );
	}

	/* ---------------------------------------------------------------
	 * Labels
	 * ------------------------------------------------------------- */

	private function booking_label() {
		return __( 'Shabbat meals subtotal', 'epa-booking-engine' );
	}

	private function other_label() {
		return __( 'Takeaway subtotal', 'epa-booking-engine' );
	}

	/* ---------------------------------------------------------------
	 * Cart / checkout
	 * ------------------------------------------------------------- */

	/**
	 * Splits the current cart into booking and non-booking totals.
	 * Returns null when either side is empty — see the class docblock
	 * for why nothing renders in that case.
	 *
	 * @return array{booking: float, other: float}|null
	 */
	private function cart_section_totals() {
		if ( ! WC()->cart ) {
			return null;
		}

		$booking = 0.0;
		$other   = 0.0;

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$line = (float) $cart_item['line_total'] + (float) $cart_item['line_tax'];

			if ( ! empty( $cart_item['epa_booking_id'] ) ) {
				$booking += $line;
			} else {
				$other += $line;
			}
		}

		if ( $booking <= 0 || $other <= 0 ) {
			return null;
		}

		return array(
			'booking' => $booking,
			'other'   => $other,
		);
	}

	public function render_cart_sections() {
		$totals = $this->cart_section_totals();

		if ( null === $totals ) {
			return;
		}

		$this->render_row( $this->booking_label(), $totals['booking'], 'epa-booking-subtotal' );
		$this->render_row( $this->other_label(), $totals['other'], 'epa-takeaway-subtotal' );
	}

	private function render_row( $label, $amount, $css_class ) {
		?>
		<tr class="<?php echo esc_attr( $css_class ); ?>">
			<th><?php echo esc_html( $label ); ?></th>
			<td data-title="<?php echo esc_attr( $label ); ?>"><?php echo wp_kses_post( wc_price( $amount ) ); ?></td>
		</tr>
		<?php
	}

	/* ---------------------------------------------------------------
	 * Order, order-received page and emails
	 * ------------------------------------------------------------- */

	/**
	 * Inserts the two subtotal rows immediately before the order total.
	 * Uses one filter for all three surfaces — WooCommerce builds the
	 * order-received page, the my-account view and the order emails
	 * from this same array.
	 */
	public function add_order_sections( $total_rows, $order ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return $total_rows;
		}

		$booking = 0.0;
		$other   = 0.0;

		foreach ( $order->get_items() as $item ) {
			$line = (float) $order->get_line_total( $item, true );

			if ( $item->get_meta( '_epa_booking_id' ) ) {
				$booking += $line;
			} else {
				$other += $line;
			}
		}

		if ( $booking <= 0 || $other <= 0 ) {
			return $total_rows;
		}

		$sections = array(
			'epa_booking_subtotal'  => array(
				'label' => $this->booking_label() . ':',
				'value' => wc_price( $booking, array( 'currency' => $order->get_currency() ) ),
			),
			'epa_takeaway_subtotal' => array(
				'label' => $this->other_label() . ':',
				'value' => wc_price( $other, array( 'currency' => $order->get_currency() ) ),
			),
		);

		// Rebuild in order so the sections land directly above the total,
		// rather than after it. array_splice() would lose the string keys.
		$rebuilt = array();

		foreach ( $total_rows as $key => $row ) {
			if ( 'order_total' === $key ) {
				$rebuilt = array_merge( $rebuilt, $sections );
			}
			$rebuilt[ $key ] = $row;
		}

		// No order_total row (unusual, but possible if another plugin
		// removed it) — append rather than silently drop the sections.
		if ( ! isset( $total_rows['order_total'] ) ) {
			$rebuilt = array_merge( $rebuilt, $sections );
		}

		return $rebuilt;
	}
}
