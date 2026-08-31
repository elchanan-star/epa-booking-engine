<?php
/**
 * Booking list table: filter dropdowns (Booking Status, Payment Status,
 * Shabbat) above the table, via restrict_manage_posts + pre_get_posts.
 *
 * The native "Date" filter (by creation month) is WordPress's own
 * built-in months dropdown — shown automatically for any post type,
 * nothing to build here for that one.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Booking_Filters {

	/** @var EPA_Booking_Engine_Booking_Filters|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->hooks();
		}
		return self::$instance;
	}

	private function hooks() {
		add_action( 'restrict_manage_posts', array( $this, 'render_filters' ) );
		// Priority 20: before class-booking-search.php (30), so search
		// nests its own OR-group around whatever we set here with AND.
		add_action( 'pre_get_posts', array( $this, 'apply_filters_to_query' ), 20 );
	}

	public function render_filters( $post_type ) {
		if ( EPA_Booking_Engine_Plugin::BOOKING_POST_TYPE !== $post_type ) {
			return;
		}

		$this->render_select(
			'epa_filter_status',
			__( 'All Booking Statuses', 'epa-booking-engine' ),
			EPA_Booking_Engine_Booking_Admin::get_booking_status_map()
		);

		$this->render_select(
			'epa_filter_payment_status',
			__( 'All Payment Statuses', 'epa-booking-engine' ),
			EPA_Booking_Engine_Booking_Admin::get_payment_status_map()
		);

		$this->render_shabbat_select();
	}

	private function render_select( $name, $all_label, $status_map ) {
		$current = isset( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
		?>
		<select name="<?php echo esc_attr( $name ); ?>">
			<option value=""><?php echo esc_html( $all_label ); ?></option>
			<?php foreach ( $status_map as $value => $data ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $data['label'] ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	private function render_shabbat_select() {
		global $wpdb;

		$dates = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = 'shabbat_date' AND p.post_type = %s
				ORDER BY pm.meta_value DESC",
				EPA_Booking_Engine_Plugin::BOOKING_POST_TYPE
			)
		);

		if ( empty( $dates ) ) {
			return;
		}

		$current = isset( $_GET['epa_filter_shabbat'] ) ? sanitize_text_field( wp_unslash( $_GET['epa_filter_shabbat'] ) ) : '';
		?>
		<select name="epa_filter_shabbat">
			<option value=""><?php esc_html_e( 'All Shabbatot', 'epa-booking-engine' ); ?></option>
			<?php foreach ( $dates as $date ) : ?>
				<?php $timestamp = strtotime( $date ); ?>
				<option value="<?php echo esc_attr( $date ); ?>" <?php selected( $current, $date ); ?>>
					<?php echo esc_html( $timestamp ? date_i18n( get_option( 'date_format' ), $timestamp ) : $date ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	public function apply_filters_to_query( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( EPA_Booking_Engine_Plugin::BOOKING_POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}

		$clauses = array();

		if ( ! empty( $_GET['epa_filter_status'] ) ) {
			$clauses[] = array(
				'key'   => 'status',
				'value' => sanitize_text_field( wp_unslash( $_GET['epa_filter_status'] ) ),
			);
		}

		if ( ! empty( $_GET['epa_filter_payment_status'] ) ) {
			$clauses[] = array(
				'key'   => 'payment_status',
				'value' => sanitize_text_field( wp_unslash( $_GET['epa_filter_payment_status'] ) ),
			);
		}

		if ( ! empty( $_GET['epa_filter_shabbat'] ) ) {
			$clauses[] = array(
				'key'   => 'shabbat_date',
				'value' => sanitize_text_field( wp_unslash( $_GET['epa_filter_shabbat'] ) ),
			);
		}

		if ( empty( $clauses ) ) {
			return;
		}

		$meta_query = array_merge( array( 'relation' => 'AND' ), $clauses );
		$query->set( 'meta_query', $meta_query );
	}
}
