<?php
/**
 * Booking edit screen: meta boxes.
 *
 * Everything here is read-only except Booking Status and Payment
 * Status (two <select> fields in the "EPA Booking" box). The save
 * handler only ever reads those two fields from $_POST — nothing else
 * on this screen is wired to save anything, by design ("Booking is a
 * record. Not a form.").
 *
 * Manually changing a status here only updates this plugin's own
 * record. It does not reach into WooCommerce or change the linked
 * Order — that boundary is deliberate, matching the same "EPA Booking
 * Engine owns booking data, WooCommerce owns payment reality" split
 * used everywhere else in this plugin.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Booking_Metaboxes {

	const NONCE_ACTION = 'epa_booking_save_status';
	const NONCE_NAME    = 'epa_booking_status_nonce';
	const SYNC_ACTION   = 'epa_booking_sync_status';

	/** @var EPA_Booking_Engine_Booking_Metaboxes|null */
	private static $instance = null;

	/**
	 * Mirrors class-woocommerce.php's own status_map. Duplicated
	 * deliberately rather than reused — class-woocommerce.php is left
	 * untouched this phase, and its map is private to that class.
	 *
	 * @var array
	 */
	private static $wc_order_status_map = array(
		'pending'    => 'order_created',
		'on-hold'    => 'order_created',
		'processing' => 'confirmed',
		'completed'  => 'confirmed',
		'cancelled'  => 'cancelled',
		'refunded'   => 'refunded',
		'failed'     => 'payment_failed',
	);

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->hooks();
		}
		return self::$instance;
	}

	private function hooks() {
		add_action( 'add_meta_boxes', array( $this, 'register_metaboxes' ) );
		add_action( 'save_post_' . EPA_Booking_Engine_Plugin::BOOKING_POST_TYPE, array( $this, 'save_statuses' ) );
		add_action( 'admin_post_' . self::SYNC_ACTION, array( $this, 'handle_sync_status' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
		add_action( 'admin_notices', array( $this, 'render_admin_notices' ) );
	}

	public function maybe_enqueue( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! EPA_Booking_Engine_Booking_Admin::is_booking_screen() ) {
			return;
		}

		wp_enqueue_style(
			'epa-booking-engine-admin',
			EPA_BOOKING_ENGINE_URL . 'assets/css/admin.css',
			array(),
			EPA_BOOKING_ENGINE_VERSION
		);
	}

	public function register_metaboxes() {
		$post_type = EPA_Booking_Engine_Plugin::BOOKING_POST_TYPE;

		add_meta_box( 'epa_booking_details', __( 'EPA Booking', 'epa-booking-engine' ), array( $this, 'render_details_metabox' ), $post_type, 'normal', 'high' );
		add_meta_box( 'epa_booking_customer', __( 'Customer', 'epa-booking-engine' ), array( $this, 'render_customer_metabox' ), $post_type, 'normal', 'default' );
		add_meta_box( 'epa_booking_reservation', __( 'Reservation', 'epa-booking-engine' ), array( $this, 'render_reservation_metabox' ), $post_type, 'normal', 'default' );
		add_meta_box( 'epa_booking_woocommerce', __( 'WooCommerce', 'epa-booking-engine' ), array( $this, 'render_woocommerce_metabox' ), $post_type, 'side', 'high' );
		add_meta_box( 'epa_booking_timeline', __( 'Booking Timeline', 'epa-booking-engine' ), array( $this, 'render_timeline_metabox' ), $post_type, 'side', 'default' );
	}

	/* ---------------------------------------------------------------
	 * EPA Booking (Booking Details)
	 * ------------------------------------------------------------- */

	public function render_details_metabox( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		$status         = get_post_meta( $post->ID, 'status', true );
		$payment_status = get_post_meta( $post->ID, 'payment_status', true );
		$order          = EPA_Booking_Engine_Booking_Repository::find_order_for_booking( $post->ID );
		?>
		<table class="form-table epa-booking-details-table">
			<tr>
				<th><?php esc_html_e( 'Booking ID', 'epa-booking-engine' ); ?></th>
				<td><?php echo esc_html( $post->ID ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Booking Reference', 'epa-booking-engine' ); ?></th>
				<td><?php echo esc_html( EPA_Booking_Engine_Booking_Admin::get_booking_reference( $post->ID ) ); ?></td>
			</tr>
			<tr>
				<th><label for="epa_booking_status"><?php esc_html_e( 'Booking Status', 'epa-booking-engine' ); ?></label></th>
				<td>
					<select name="epa_booking_status" id="epa_booking_status">
						<?php foreach ( EPA_Booking_Engine_Booking_Admin::get_booking_status_map() as $value => $data ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $data['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Changing this only updates EPA Booking Engine\'s own record. It does not change the WooCommerce order.', 'epa-booking-engine' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="epa_payment_status"><?php esc_html_e( 'Payment Status', 'epa-booking-engine' ); ?></label></th>
				<td>
					<select name="epa_payment_status" id="epa_payment_status">
						<?php foreach ( EPA_Booking_Engine_Booking_Admin::get_payment_status_map() as $value => $data ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $payment_status, $value ); ?>><?php echo esc_html( $data['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Changing this only updates EPA Booking Engine\'s own record. It does not change the WooCommerce order.', 'epa-booking-engine' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'WooCommerce Order', 'epa-booking-engine' ); ?></th>
				<td><?php $this->render_order_reference( $order, $post->ID ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Creation Date', 'epa-booking-engine' ); ?></th>
				<td><?php echo esc_html( get_the_date( '', $post ) . ' ' . get_the_time( '', $post ) ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Last Update', 'epa-booking-engine' ); ?></th>
				<td><?php echo esc_html( get_the_modified_date( '', $post ) . ' ' . get_the_modified_time( '', $post ) ); ?></td>
			</tr>
		</table>
		<?php
	}

	private function render_order_reference( $order, $booking_id ) {
		if ( ! $order ) {
			if ( EPA_Booking_Engine_Booking_Repository::is_orphaned( $booking_id ) ) {
				echo '<span class="epa-badge epa-badge-red">' . esc_html__( 'Linked order not found', 'epa-booking-engine' ) . '</span>';
			} else {
				esc_html_e( '— Not checked out yet', 'epa-booking-engine' );
			}
			return;
		}

		printf(
			'<a href="%1$s">#%2$s</a>',
			esc_url( $order->get_edit_order_url() ),
			esc_html( $order->get_order_number() )
		);
	}

	/**
	 * Only reads epa_booking_status / epa_payment_status from $_POST —
	 * no other field on this screen is processed here, enforcing the
	 * read-only policy at the code level, not just in the UI.
	 */
	public function save_statuses( $booking_id ) {
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ), self::NONCE_ACTION ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $booking_id ) ) {
			return;
		}

		$status_map         = EPA_Booking_Engine_Booking_Admin::get_booking_status_map();
		$payment_status_map = EPA_Booking_Engine_Booking_Admin::get_payment_status_map();

		if ( isset( $_POST['epa_booking_status'] ) ) {
			$new_status = sanitize_text_field( wp_unslash( $_POST['epa_booking_status'] ) );
			if ( isset( $status_map[ $new_status ] ) ) {
				$this->transition_status( $booking_id, 'status', $new_status );
			}
		}

		if ( isset( $_POST['epa_payment_status'] ) ) {
			$new_payment_status = sanitize_text_field( wp_unslash( $_POST['epa_payment_status'] ) );
			if ( isset( $payment_status_map[ $new_payment_status ] ) ) {
				update_post_meta( $booking_id, 'payment_status', $new_payment_status );
			}
		}
	}

	private function transition_status( $booking_id, $meta_key, $new_value ) {
		$old_value = get_post_meta( $booking_id, $meta_key, true );

		if ( $old_value === $new_value ) {
			return;
		}

		update_post_meta( $booking_id, $meta_key, $new_value );

		if ( 'status' === $meta_key ) {
			do_action( 'epa_booking_engine_booking_status_changed', $booking_id, $old_value, $new_value );
		}
	}

	/* ---------------------------------------------------------------
	 * Customer
	 * ------------------------------------------------------------- */

	public function render_customer_metabox( $post ) {
		?>
		<table class="form-table">
			<tr>
				<th><?php esc_html_e( 'First Name', 'epa-booking-engine' ); ?></th>
				<td><?php echo esc_html( get_post_meta( $post->ID, 'first_name', true ) ?: '—' ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Last Name', 'epa-booking-engine' ); ?></th>
				<td><?php echo esc_html( get_post_meta( $post->ID, 'last_name', true ) ?: '—' ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Phone', 'epa-booking-engine' ); ?></th>
				<td>
					<?php echo esc_html( get_post_meta( $post->ID, 'phone', true ) ?: '—' ); ?>
					<?php $country_code = get_post_meta( $post->ID, 'country_code', true ); ?>
					<?php if ( $country_code ) : ?>
						<span class="epa-muted">(<?php echo esc_html( $country_code ); ?>)</span>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Email', 'epa-booking-engine' ); ?></th>
				<td>
					<?php $email = get_post_meta( $post->ID, 'email', true ); ?>
					<?php echo $email ? '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>' : '—'; ?>
				</td>
			</tr>
		</table>
		<?php
	}

	/* ---------------------------------------------------------------
	 * Reservation
	 * ------------------------------------------------------------- */

	public function render_reservation_metabox( $post ) {
		$shabbat_label = get_post_meta( $post->ID, 'shabbat_label', true );
		$shabbat_date   = get_post_meta( $post->ID, 'shabbat_date', true );
		$parasha        = $this->extract_parasha( $shabbat_label );
		$branch         = get_post_meta( $post->ID, 'branch', true );
		$meal_keys      = (array) get_post_meta( $post->ID, 'meals', true );
		$meal_guests    = (array) get_post_meta( $post->ID, 'meal_guests', true );
		$adults         = (int) get_post_meta( $post->ID, 'adults', true );
		$children       = (int) get_post_meta( $post->ID, 'children', true );
		$total          = get_post_meta( $post->ID, 'total', true );
		$currency       = get_post_meta( $post->ID, 'currency', true );
		?>
		<table class="form-table">
			<tr>
				<th><?php esc_html_e( 'Shabbat', 'epa-booking-engine' ); ?></th>
				<td><?php echo esc_html( $this->format_shabbat_date( $shabbat_date ) ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Parasha', 'epa-booking-engine' ); ?></th>
				<td><?php echo esc_html( $parasha ?: '—' ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Branch', 'epa-booking-engine' ); ?></th>
				<td><?php echo esc_html( $this->branch_label( $branch ) ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Meals', 'epa-booking-engine' ); ?></th>
				<td><?php echo esc_html( $this->meal_labels( $meal_keys ) ); ?></td>
			</tr>
			<?php if ( count( $meal_guests ) > 1 ) : ?>
				<tr>
					<th><?php esc_html_e( 'Guests per Meal', 'epa-booking-engine' ); ?></th>
					<td><?php echo $this->guests_per_meal( $meal_guests ); // phpcs:ignore -- already escaped in guests_per_meal(). ?></td>
				</tr>
			<?php endif; ?>
			<tr>
				<th><?php esc_html_e( 'Adults', 'epa-booking-engine' ); ?></th>
				<td><?php echo esc_html( $adults ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Children', 'epa-booking-engine' ); ?></th>
				<td><?php echo esc_html( $children ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Total Guests', 'epa-booking-engine' ); ?></th>
				<td><?php echo esc_html( $adults + $children ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Total Price', 'epa-booking-engine' ); ?></th>
				<td><?php echo esc_html( $total ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Currency', 'epa-booking-engine' ); ?></th>
				<td><?php echo esc_html( $currency ); ?></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Empty for bookings created before the branch step existed —
	 * displays as '—', same treatment as every other optional field
	 * on this screen.
	 */
	private function branch_label( $branch_key ) {
		if ( ! $branch_key ) {
			return '—';
		}
		$branches = EPA_Booking_Engine_Plugin::get_branches();
		return isset( $branches[ $branch_key ] ) ? $branches[ $branch_key ] : $branch_key;
	}

	/**
	 * Only rendered when a booking has more than one meal (see the
	 * `count( $meal_guests ) > 1` guard above) — a single-meal booking's
	 * guest count is already fully covered by the Adults/Children rows.
	 * Reads from full settings, same reasoning as meal_labels(): an old
	 * booking's meal choice should still show correctly even if that
	 * meal has since been disabled.
	 */
	private function guests_per_meal( array $meal_guests ) {
		$settings = EPA_Booking_Engine_Plugin::get_settings();
		$lines    = array();

		foreach ( $meal_guests as $meal_key => $guests ) {
			$label = isset( $settings['meals'][ $meal_key ] ) ? $settings['meals'][ $meal_key ]['title'] : ucwords( str_replace( '_', ' ', $meal_key ) );
			$lines[] = sprintf(
				/* translators: 1: meal title, 2: adult count, 3: child count */
				esc_html__( '%1$s: %2$d adults, %3$d children', 'epa-booking-engine' ),
				esc_html( $label ),
				(int) $guests['adults'],
				(int) $guests['children']
			);
		}

		return implode( '<br />', $lines );
	}

	/**
	 * shabbat_label is stored as "{Parasha} ({date range})", built once
	 * by booking.js at submission time. Splitting it back out is display
	 * logic only — no stored data changes, no files this phase avoids
	 * touching are involved.
	 */
	private function extract_parasha( $shabbat_label ) {
		if ( preg_match( '/^(.*?)\s*\([^)]*\)\s*$/', $shabbat_label, $matches ) ) {
			return $matches[1];
		}
		return $shabbat_label;
	}

	private function format_shabbat_date( $shabbat_date ) {
		if ( ! $shabbat_date ) {
			return '—';
		}
		$timestamp = strtotime( $shabbat_date );
		return $timestamp ? date_i18n( get_option( 'date_format' ), $timestamp ) : $shabbat_date;
	}

	/**
	 * Reads from full settings (not get_pricing(), which filters out
	 * meals since disabled) so an old booking's meal choice still shows
	 * correctly even if that meal has since been turned off.
	 */
	private function meal_labels( array $meal_keys ) {
		$settings = EPA_Booking_Engine_Plugin::get_settings();
		$labels   = array();

		foreach ( $meal_keys as $meal_key ) {
			if ( isset( $settings['meals'][ $meal_key ] ) ) {
				$labels[] = $settings['meals'][ $meal_key ]['title'];
			} else {
				$labels[] = ucwords( str_replace( '_', ' ', $meal_key ) );
			}
		}

		return $labels ? implode( ' + ', $labels ) : '—';
	}

	/* ---------------------------------------------------------------
	 * WooCommerce
	 * ------------------------------------------------------------- */

	public function render_woocommerce_metabox( $post ) {
		$booking_id = $post->ID;

		if ( ! function_exists( 'WC' ) ) {
			echo '<p class="epa-notice-warning">' . esc_html__( 'WooCommerce is not active.', 'epa-booking-engine' ) . '</p>';
			return;
		}

		$order = EPA_Booking_Engine_Booking_Repository::find_order_for_booking( $booking_id );

		if ( ! $order ) {
			if ( EPA_Booking_Engine_Booking_Repository::is_orphaned( $booking_id ) ) {
				echo '<p class="epa-notice-error">' . esc_html__( 'Orphaned booking: a WooCommerce order was linked, but it no longer exists.', 'epa-booking-engine' ) . '</p>';
				return;
			}

			echo '<p class="epa-notice-warning">' . esc_html__( 'No WooCommerce order yet — this booking has not been through checkout.', 'epa-booking-engine' ) . '</p>';

			$checkout_url = apply_filters( 'epa_booking_engine_checkout_url', null, $booking_id, array(), 0 );
			if ( $checkout_url ) {
				printf(
					'<p><a class="button" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a></p>',
					esc_url( $checkout_url ),
					esc_html__( 'Open Checkout', 'epa-booking-engine' )
				);
			}
			return;
		}

		printf( '<p><strong>%1$s</strong> #%2$s</p>', esc_html__( 'Order', 'epa-booking-engine' ), esc_html( $order->get_order_number() ) );
		echo '<p>' . EPA_Booking_Engine_Booking_Admin::render_booking_status_badge( get_post_meta( $booking_id, 'status', true ) ) . '</p>'; // phpcs:ignore -- already escaped.

		printf(
			'<p><a class="button" href="%1$s">%2$s</a></p>',
			esc_url( $order->get_edit_order_url() ),
			esc_html__( 'Open Order', 'epa-booking-engine' )
		);

		$sync_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=' . self::SYNC_ACTION . '&booking_id=' . $booking_id ),
			self::SYNC_ACTION . '_' . $booking_id
		);

		printf(
			'<p><a class="button" href="%1$s">%2$s</a></p>',
			esc_url( $sync_url ),
			esc_html__( 'Sync Status', 'epa-booking-engine' )
		);
		echo '<p class="description">' . esc_html__( 'Re-reads the current WooCommerce order status and re-applies it to this booking, in case they ever drift out of sync.', 'epa-booking-engine' ) . '</p>';
	}

	/**
	 * The "Sync Status" button. Re-applies the exact same WC-status →
	 * booking-status mapping class-woocommerce.php uses, as a manual
	 * repair tool — it does not change anything in WooCommerce itself.
	 */
	public function handle_sync_status() {
		$booking_id = isset( $_GET['booking_id'] ) ? absint( $_GET['booking_id'] ) : 0;

		if ( ! $booking_id || ! check_admin_referer( self::SYNC_ACTION . '_' . $booking_id ) || ! current_user_can( 'edit_post', $booking_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'epa-booking-engine' ), '', array( 'response' => 403 ) );
		}

		$order = EPA_Booking_Engine_Booking_Repository::find_order_for_booking( $booking_id );

		if ( $order ) {
			$wc_status = $order->get_status();
			if ( isset( self::$wc_order_status_map[ $wc_status ] ) ) {
				$this->transition_status( $booking_id, 'status', self::$wc_order_status_map[ $wc_status ] );
			}
			update_post_meta( $booking_id, 'payment_status', $order->is_paid() ? 'paid' : 'unpaid' );
		}

		wp_safe_redirect( add_query_arg( 'epa_synced', '1', get_edit_post_link( $booking_id, 'raw' ) ) );
		exit;
	}

	public function render_admin_notices() {
		global $post;

		if ( ! EPA_Booking_Engine_Booking_Admin::is_booking_screen() || ! $post ) {
			return;
		}

		if ( isset( $_GET['epa_synced'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Booking status re-synced from WooCommerce.', 'epa-booking-engine' ) . '</p></div>';
		}

		if ( ! function_exists( 'WC' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'WooCommerce is not active. This booking cannot be checked out until it is.', 'epa-booking-engine' ) . '</p></div>';
			return;
		}

		if ( EPA_Booking_Engine_Booking_Repository::is_orphaned( $post->ID ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'This booking is orphaned: it references a WooCommerce order that no longer exists.', 'epa-booking-engine' ) . '</p></div>';
		}
	}

	/* ---------------------------------------------------------------
	 * Booking Timeline
	 * ------------------------------------------------------------- */

	/**
	 * Not a stored history log — this plugin only ever kept the current
	 * status, never a transition log, and this phase deliberately avoids
	 * adding one to class-woocommerce.php. Instead this reconstructs a
	 * best-effort milestone view from data that already has real
	 * timestamps: this post's own dates, and the linked WC_Order's own
	 * date accessors (WooCommerce already tracks those precisely).
	 */
	public function render_timeline_metabox( $post ) {
		$booking_id = $post->ID;
		$status     = get_post_meta( $booking_id, 'status', true );
		$order      = EPA_Booking_Engine_Booking_Repository::find_order_for_booking( $booking_id );

		$steps = array();

		$steps[] = array( true, __( 'Booking Created', 'epa-booking-engine' ), get_the_date( '', $post ) . ' ' . get_the_time( '', $post ) );

		if ( $order ) {
			$steps[] = array( true, __( 'Order Created', 'epa-booking-engine' ), $order->get_date_created() ? $order->get_date_created()->date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '—' );

			$is_paid = $order->is_paid();
			$steps[] = array( $is_paid, __( 'Payment Completed', 'epa-booking-engine' ), $is_paid && $order->get_date_paid() ? $order->get_date_paid()->date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '' );

			$is_cancelled = 'cancelled' === $status;
			$steps[] = array( $is_cancelled, __( 'Cancelled', 'epa-booking-engine' ), $is_cancelled && $order->get_date_modified() ? $order->get_date_modified()->date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '' );

			$is_refunded = 'refunded' === $status;
			$steps[] = array( $is_refunded, __( 'Refunded', 'epa-booking-engine' ), $is_refunded && $order->get_date_modified() ? $order->get_date_modified()->date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '' );
		} else {
			$steps[] = array( false, __( 'Checkout Started', 'epa-booking-engine' ), '' );
		}

		echo '<ul class="epa-timeline">';
		foreach ( $steps as list( $reached, $label, $when ) ) {
			printf(
				'<li class="epa-timeline-step %1$s"><span class="epa-timeline-marker"></span> %2$s%3$s</li>',
				$reached ? 'is-reached' : 'is-pending',
				esc_html( $label ),
				$when ? ' <span class="epa-timeline-when">' . esc_html( $when ) . '</span>' : ''
			);
		}
		echo '</ul>';
		echo '<p class="description">' . esc_html__( 'Reconstructed from the current booking and order status — not a full historical audit log.', 'epa-booking-engine' ) . '</p>';
	}
}
