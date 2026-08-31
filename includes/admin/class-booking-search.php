<?php
/**
 * Booking list table: search by reference, customer name, phone,
 * email, or WooCommerce order number instead of the default
 * title/content search (this CPT has neither).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Booking_Search {

	/** @var EPA_Booking_Engine_Booking_Search|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->hooks();
		}
		return self::$instance;
	}

	private function hooks() {
		// Priority 30: runs after class-booking-filters.php's pre_get_posts
		// (priority 20), so any meta_query it already set is nested under
		// ours with AND, not overwritten.
		add_action( 'pre_get_posts', array( $this, 'apply_custom_search' ), 30 );
	}

	public function apply_custom_search( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( EPA_Booking_Engine_Plugin::BOOKING_POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}

		$search = trim( (string) $query->get( 's' ) );

		if ( '' === $search ) {
			return;
		}

		// Replace WP's own title/content search (this CPT has neither)
		// with a meta-based OR search.
		$query->set( 's', '' );

		// Exact reference match: "EPA-123" → booking ID 123 directly.
		if ( preg_match( '/^EPA-(\d+)$/i', $search, $matches ) ) {
			$query->set( 'post__in', array( (int) $matches[1] ) );
			return;
		}

		$search_group = array_merge( array( 'relation' => 'OR' ), $this->build_search_clauses( $search ) );

		$existing_meta_query = (array) $query->get( 'meta_query' );

		if ( empty( $existing_meta_query ) ) {
			$query->set( 'meta_query', $search_group );
		} else {
			$query->set( 'meta_query', array( 'relation' => 'AND', $existing_meta_query, $search_group ) );
		}
	}

	/**
	 * Phone/email matched whole; the search term is also split on
	 * whitespace and each word matched against first_name/last_name
	 * separately, so "John Smith" matches first_name=John, last_name=
	 * Smith even though neither meta value contains the full phrase.
	 * A purely numeric term is also matched against the linked
	 * WooCommerce order ID.
	 */
	private function build_search_clauses( $search ) {
		$clauses = array(
			array( 'key' => 'phone', 'value' => $search, 'compare' => 'LIKE' ),
			array( 'key' => 'email', 'value' => $search, 'compare' => 'LIKE' ),
		);

		foreach ( preg_split( '/\s+/', $search ) as $word ) {
			if ( '' === $word ) {
				continue;
			}
			$clauses[] = array( 'key' => 'first_name', 'value' => $word, 'compare' => 'LIKE' );
			$clauses[] = array( 'key' => 'last_name', 'value' => $word, 'compare' => 'LIKE' );
		}

		if ( ctype_digit( $search ) ) {
			$clauses[] = array( 'key' => '_wc_order_id', 'value' => (int) $search, 'compare' => '=' );
		}

		return $clauses;
	}
}
