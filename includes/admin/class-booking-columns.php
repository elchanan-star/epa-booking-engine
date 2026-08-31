<?php
/**
 * Booking list table: custom columns, row actions, sortable columns.
 * Replaces the default Posts table entirely — Title/Date columns are
 * gone, replaced by booking-specific ones.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Booking_Columns {

	/** @var EPA_Booking_Engine_Booking_Columns|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->hooks();
		}
		return self::$instance;
	}

	private function hooks() {
		$post_type = EPA_Booking_Engine_Plugin::BOOKING_POST_TYPE;

		add_filter( "manage_edit-{$post_type}_columns", array( $this, 'define_columns' ) );
		add_action( "manage_{$post_type}_posts_custom_column", array( $this, 'render_column' ), 10, 2 );
		add_filter( "manage_edit-{$post_type}_sortable_columns", array( $this, 'sortable_columns' ) );
		add_filter( 'post_row_actions', array( $this, 'row_actions' ), 10, 2 );
		add_filter( "bulk_actions-edit-{$post_type}", array( $this, 'trim_bulk_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'maybe_enqueue' ) );

		// With no 'title' column, WP_List_Table's automatic primary-column
		// guess can be unreliable across versions. Force it explicitly so
		// row actions (Open Booking, etc.) and the mobile "kebab" toggle
		// always attach to a real, always-visible column.
		add_filter( 'list_table_primary_column', array( $this, 'force_primary_column' ), 10, 2 );
	}

	public function force_primary_column( $column_name, $screen_id ) {
		if ( 'edit-' . EPA_Booking_Engine_Plugin::BOOKING_POST_TYPE === $screen_id ) {
			return 'booking_number';
		}
		return $column_name;
	}

	public function define_columns( $columns ) {
		return array(
			'cb'             => $columns['cb'],
			'booking_number' => __( 'Booking #', 'epa-booking-engine' ),
			'reference'      => __( 'Reference', 'epa-booking-engine' ),
			'customer'       => __( 'Customer', 'epa-booking-engine' ),
			'phone'          => __( 'Phone', 'epa-booking-engine' ),
			'shabbat'        => __( 'Shabbat', 'epa-booking-engine' ),
			'branch'         => __( 'Branch', 'epa-booking-engine' ),
			'guests'         => __( 'Guests', 'epa-booking-engine' ),
			'total'          => __( 'Total', 'epa-booking-engine' ),
			'payment'        => __( 'Payment', 'epa-booking-engine' ),
			'booking_status' => __( 'Booking Status', 'epa-booking-engine' ),
			'wc_order'       => __( 'WooCommerce Order', 'epa-booking-engine' ),
			'created'        => __( 'Created', 'epa-booking-engine' ),
		);
	}

	public function sortable_columns( $columns ) {
		$columns['created'] = 'date';
		return $columns;
	}

	public function render_column( $column, $post_id ) {
		switch ( $column ) {
			case 'booking_number':
				printf(
					'<a class="row-title" href="%1$s">%2$s</a>',
					esc_url( get_edit_post_link( $post_id ) ),
					esc_html( $post_id )
				);
				break;

			case 'reference':
				printf(
					'<a href="%1$s">%2$s</a>',
					esc_url( get_edit_post_link( $post_id ) ),
					esc_html( EPA_Booking_Engine_Booking_Admin::get_booking_reference( $post_id ) )
				);
				break;

			case 'customer':
				$name = trim( get_post_meta( $post_id, 'first_name', true ) . ' ' . get_post_meta( $post_id, 'last_name', true ) );
				echo esc_html( $name ? $name : '—' );
				break;

			case 'phone':
				echo esc_html( get_post_meta( $post_id, 'phone', true ) ?: '—' );
				break;

			case 'shabbat':
				echo esc_html( get_post_meta( $post_id, 'shabbat_label', true ) ?: '—' );
				break;

			case 'branch':
				$this->render_branch_column( $post_id );
				break;

			case 'guests':
				$adults   = (int) get_post_meta( $post_id, 'adults', true );
				$children = (int) get_post_meta( $post_id, 'children', true );
				printf(
					/* translators: 1: adults, 2: children */
					esc_html__( '%1$d adults, %2$d children', 'epa-booking-engine' ),
					$adults,
					$children
				);
				break;

			case 'total':
				$total    = get_post_meta( $post_id, 'total', true );
				$currency = get_post_meta( $post_id, 'currency', true );
				echo esc_html( $total . $currency );
				break;

			case 'payment':
				echo EPA_Booking_Engine_Booking_Admin::render_payment_status_badge( get_post_meta( $post_id, 'payment_status', true ) ); // phpcs:ignore -- already escaped in render_badge().
				break;

			case 'booking_status':
				echo EPA_Booking_Engine_Booking_Admin::render_booking_status_badge( get_post_meta( $post_id, 'status', true ) ); // phpcs:ignore -- already escaped in render_badge().
				break;

			case 'wc_order':
				$this->render_wc_order_column( $post_id );
				break;

			case 'created':
				echo esc_html( get_the_date( '', $post_id ) );
				break;
		}
	}

	/**
	 * Empty for bookings created before the branch step existed —
	 * shown as '—', same as every other empty column on this table.
	 */
	private function render_branch_column( $booking_id ) {
		$branch_key = get_post_meta( $booking_id, 'branch', true );

		if ( ! $branch_key ) {
			echo '—';
			return;
		}

		$branches = EPA_Booking_Engine_Plugin::get_branches();
		echo esc_html( isset( $branches[ $branch_key ] ) ? $branches[ $branch_key ] : $branch_key );
	}

	private function render_wc_order_column( $booking_id ) {
		$order = EPA_Booking_Engine_Booking_Repository::find_order_for_booking( $booking_id );

		if ( ! $order ) {
			if ( EPA_Booking_Engine_Booking_Repository::is_orphaned( $booking_id ) ) {
				echo '<span class="epa-badge epa-badge-red">' . esc_html__( 'Order missing', 'epa-booking-engine' ) . '</span>';
			} else {
				echo '<span class="epa-muted">' . esc_html__( 'Not checked out', 'epa-booking-engine' ) . '</span>';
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
	 * Replaces the default Edit/Quick Edit/Trash row actions. "Quick
	 * Edit" is dropped entirely — there's nothing on this screen it
	 * could meaningfully edit. Trash is kept (record lifecycle/cleanup
	 * isn't the same thing as editing booking data).
	 */
	public function row_actions( $actions, $post ) {
		if ( EPA_Booking_Engine_Plugin::BOOKING_POST_TYPE !== $post->post_type ) {
			return $actions;
		}

		unset( $actions['inline hide-if-no-js'] );

		$new_actions = array(
			'open' => sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( get_edit_post_link( $post->ID ) ),
				esc_html__( 'Open Booking', 'epa-booking-engine' )
			),
		);

		$order = EPA_Booking_Engine_Booking_Repository::find_order_for_booking( $post->ID );
		if ( $order ) {
			$new_actions['open_order'] = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( $order->get_edit_order_url() ),
				esc_html__( 'Open WooCommerce Order', 'epa-booking-engine' )
			);
		}

		$new_actions['copy_reference'] = sprintf(
			'<a href="#" class="epa-copy-reference" data-reference="%1$s">%2$s</a>',
			esc_attr( EPA_Booking_Engine_Booking_Admin::get_booking_reference( $post->ID ) ),
			esc_html__( 'Copy Reference', 'epa-booking-engine' )
		);

		if ( isset( $actions['trash'] ) ) {
			$new_actions['trash'] = $actions['trash'];
		}

		return $new_actions;
	}

	/**
	 * The generic "Edit" bulk action opens WP's bulk-edit panel (title/
	 * status/category fields) — meaningless for a CPT with no editable
	 * fields of that kind. Everything else (Trash) is left as-is.
	 */
	public function trim_bulk_actions( $actions ) {
		unset( $actions['edit'] );
		return $actions;
	}

	public function maybe_enqueue( $hook ) {
		if ( 'edit.php' !== $hook || ! EPA_Booking_Engine_Booking_Admin::is_booking_screen() ) {
			return;
		}

		wp_enqueue_style(
			'epa-booking-engine-admin',
			EPA_BOOKING_ENGINE_URL . 'assets/css/admin.css',
			array(),
			EPA_BOOKING_ENGINE_VERSION
		);

		wp_enqueue_script(
			'epa-booking-engine-booking-admin',
			EPA_BOOKING_ENGINE_URL . 'assets/js/booking-admin.js',
			array(),
			EPA_BOOKING_ENGINE_VERSION,
			true
		);

		wp_localize_script(
			'epa-booking-engine-booking-admin',
			'EPA_BOOKING_ADMIN_I18N',
			array( 'copied' => __( 'Copied!', 'epa-booking-engine' ) )
		);
	}
}
