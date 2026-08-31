<?php
/**
 * Admin Settings Page — "EPA Booking".
 * Lets a site admin control pricing, texts and Shabbat rules without
 * touching code. Everything is stored under a single option
 * (EPA_Booking_Engine_Plugin::OPTION_NAME) via the Settings API.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Admin {

	const MENU_SLUG      = 'epa-booking-engine';
	const SETTINGS_GROUP = 'epa_booking_engine_settings_group';

	/** @var EPA_Booking_Engine_Admin|null */
	private static $instance = null;

	/** @var string Hook suffix returned by add_menu_page(), used to scope asset loading. */
	private $page_hook = '';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->hooks();
		}
		return self::$instance;
	}

	private function hooks() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
	}

	public function register_menu() {
		$this->page_hook = add_menu_page(
			__( 'EPA Booking', 'epa-booking-engine' ),
			__( 'EPA Booking', 'epa-booking-engine' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			'dashicons-calendar-alt',
			26
		);
	}

	public function maybe_enqueue( $hook ) {
		if ( $hook !== $this->page_hook ) {
			return;
		}

		wp_enqueue_style(
			'epa-booking-engine-admin',
			EPA_BOOKING_ENGINE_URL . 'assets/css/admin.css',
			array(),
			EPA_BOOKING_ENGINE_VERSION
		);

		// Required by the meal image picker - registers wp.media.
		wp_enqueue_media();

		wp_enqueue_script(
			'epa-booking-engine-admin',
			EPA_BOOKING_ENGINE_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			EPA_BOOKING_ENGINE_VERSION,
			true
		);
	}

	/* ---------------------------------------------------------------
	 * Settings API registration
	 * ------------------------------------------------------------- */

	public function register_settings() {
		register_setting(
			self::SETTINGS_GROUP,
			EPA_Booking_Engine_Plugin::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => EPA_Booking_Engine_Plugin::get_settings_defaults(),
			)
		);

		$this->register_general_section();
		$this->register_meals_section();
		$this->register_shabbat_section();
		$this->register_holidays_section();
		$this->register_texts_section();
		$this->register_woocommerce_section();
	}

	private function register_general_section() {
		$page = 'epa_booking_engine_page_general';

		add_settings_section( 'epa_be_section_general', '', '__return_false', $page );

		add_settings_field(
			'currency',
			__( 'Currency Symbol', 'epa-booking-engine' ),
			array( $this, 'render_field' ),
			$page,
			'epa_be_section_general',
			array( 'type' => 'text', 'path' => array( 'general', 'currency' ) )
		);

		add_settings_field(
			'form_title',
			__( 'Booking Form Title', 'epa-booking-engine' ),
			array( $this, 'render_field' ),
			$page,
			'epa_be_section_general',
			array( 'type' => 'text', 'path' => array( 'general', 'form_title' ) )
		);

		add_settings_field(
			'success_message',
			__( 'Success Message', 'epa-booking-engine' ),
			array( $this, 'render_field' ),
			$page,
			'epa_be_section_general',
			array( 'type' => 'textarea', 'path' => array( 'general', 'success_message' ) )
		);

		add_settings_field(
			'error_message',
			__( 'Error Message', 'epa-booking-engine' ),
			array( $this, 'render_field' ),
			$page,
			'epa_be_section_general',
			array( 'type' => 'textarea', 'path' => array( 'general', 'error_message' ) )
		);
	}

	private function register_meals_section() {
		$page  = 'epa_booking_engine_page_meals';
		$meals = array(
			'friday_night'  => __( 'Friday Night Dinner', 'epa-booking-engine' ),
			'shabbat_lunch' => __( 'Shabbat Lunch', 'epa-booking-engine' ),
		);

		foreach ( $meals as $meal_key => $meal_label ) {
			$section = 'epa_be_section_meal_' . $meal_key;

			add_settings_section( $section, $meal_label, '__return_false', $page );

			add_settings_field(
				$meal_key . '_enabled',
				__( 'Enabled', 'epa-booking-engine' ),
				array( $this, 'render_field' ),
				$page,
				$section,
				array( 'type' => 'checkbox', 'path' => array( 'meals', $meal_key, 'enabled' ) )
			);

			add_settings_field(
				$meal_key . '_title',
				__( 'Title', 'epa-booking-engine' ),
				array( $this, 'render_field' ),
				$page,
				$section,
				array( 'type' => 'text', 'path' => array( 'meals', $meal_key, 'title' ) )
			);

			add_settings_field(
				$meal_key . '_adult_price',
				__( 'Adult Price', 'epa-booking-engine' ),
				array( $this, 'render_field' ),
				$page,
				$section,
				array( 'type' => 'number', 'path' => array( 'meals', $meal_key, 'adult_price' ), 'step' => '0.01' )
			);

			add_settings_field(
				$meal_key . '_child_price',
				__( 'Child Price', 'epa-booking-engine' ),
				array( $this, 'render_field' ),
				$page,
				$section,
				array( 'type' => 'number', 'path' => array( 'meals', $meal_key, 'child_price' ), 'step' => '0.01' )
			);

			add_settings_field(
				$meal_key . '_holiday_title',
				__( 'Festival Title', 'epa-booking-engine' ),
				array( $this, 'render_field' ),
				$page,
				$section,
				array(
					'type'        => 'text',
					'path'        => array( 'meals', $meal_key, 'holiday_title' ),
					'description' => __( 'Shown instead of the title above when the booking is for a festival.', 'epa-booking-engine' ),
				)
			);

			add_settings_field(
				$meal_key . '_holiday_adult_price',
				__( 'Festival Adult Price', 'epa-booking-engine' ),
				array( $this, 'render_field' ),
				$page,
				$section,
				array(
					'type'        => 'number',
					'path'        => array( 'meals', $meal_key, 'holiday_adult_price' ),
					'step'        => '0.01',
					'description' => __( 'Leave empty to charge the same as Shabbat.', 'epa-booking-engine' ),
				)
			);

			add_settings_field(
				$meal_key . '_holiday_child_price',
				__( 'Festival Child Price', 'epa-booking-engine' ),
				array( $this, 'render_field' ),
				$page,
				$section,
				array(
					'type'        => 'number',
					'path'        => array( 'meals', $meal_key, 'holiday_child_price' ),
					'step'        => '0.01',
					'description' => __( 'Leave empty to charge the same as Shabbat.', 'epa-booking-engine' ),
				)
			);

			add_settings_field(
				$meal_key . '_image_id',
				__( 'Summary Image', 'epa-booking-engine' ),
				array( $this, 'render_field' ),
				$page,
				$section,
				array(
					'type'        => 'media',
					'path'        => array( 'meals', $meal_key, 'image_id' ),
					'description' => __( 'Shown beside the summary when a guest selects this meal. Optional.', 'epa-booking-engine' ),
				)
			);
		}
	}

	private function register_holidays_section() {
		$page = 'epa_booking_engine_page_holidays';

		add_settings_section( 'epa_be_section_holidays', '', '__return_false', $page );

		add_settings_field(
			'holidays_enabled',
			__( 'Bookable Festivals', 'epa-booking-engine' ),
			array( $this, 'render_field' ),
			$page,
			'epa_be_section_holidays',
			array( 'type' => 'holiday_list', 'path' => array( 'holidays', 'enabled' ) )
		);
	}

	private function register_shabbat_section() {
		$page = 'epa_booking_engine_page_shabbat';

		add_settings_section( 'epa_be_section_shabbat', '', '__return_false', $page );

		add_settings_field(
			'shabbat_count',
			__( 'Number of Future Shabbatot', 'epa-booking-engine' ),
			array( $this, 'render_field' ),
			$page,
			'epa_be_section_shabbat',
			array( 'type' => 'number', 'path' => array( 'shabbat', 'count' ), 'min' => 1, 'max' => 10 )
		);

		add_settings_field(
			'shabbat_mode',
			__( 'Diaspora / Israel Mode', 'epa-booking-engine' ),
			array( $this, 'render_field' ),
			$page,
			'epa_be_section_shabbat',
			array(
				'type'    => 'select',
				'path'    => array( 'shabbat', 'mode' ),
				'options' => array(
					'diaspora' => __( 'Diaspora (Hebcal i=off)', 'epa-booking-engine' ),
					'israel'   => __( 'Israel (Hebcal i=on)', 'epa-booking-engine' ),
				),
			)
		);
	}

	private function register_woocommerce_section() {
		$page = 'epa_booking_engine_page_woocommerce';

		add_settings_section( 'epa_be_section_woocommerce', '', array( $this, 'render_woocommerce_status' ), $page );

		add_settings_field(
			'woocommerce_product_id',
			__( 'WooCommerce Product ID', 'epa-booking-engine' ),
			array( $this, 'render_field' ),
			$page,
			'epa_be_section_woocommerce',
			array( 'type' => 'number', 'path' => array( 'woocommerce', 'product_id' ), 'min' => 1, 'step' => '1' )
		);

		$this->register_branch_email_fields( $page );
	}

	/**
	 * One "new order" recipient per branch, generated from the branches
	 * actually configured — adding a third branch adds its field here
	 * with no code change.
	 *
	 * Leaving a field empty is a valid choice, not an omission: that
	 * branch keeps WooCommerce's own New Order recipient. See
	 * includes/class-order-emails.php.
	 */
	private function register_branch_email_fields( $page ) {
		$branches = EPA_Booking_Engine_Plugin::get_branches();

		if ( empty( $branches ) ) {
			return;
		}

		add_settings_section(
			'epa_be_section_branch_emails',
			__( 'Order notification per branch', 'epa-booking-engine' ),
			array( $this, 'render_branch_emails_intro' ),
			$page
		);

		foreach ( $branches as $branch_key => $branch_label ) {
			add_settings_field(
				'branch_email_' . $branch_key,
				/* translators: %s: branch name */
				sprintf( __( '%s orders to', 'epa-booking-engine' ), $branch_label ),
				array( $this, 'render_field' ),
				$page,
				'epa_be_section_branch_emails',
				array( 'type' => 'email', 'path' => array( 'branch_emails', $branch_key ) )
			);
		}
	}

	public function render_branch_emails_intro() {
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'Where the New Order notification goes for each branch. Leave a branch empty to keep sending it to the default WooCommerce recipient (WooCommerce > Settings > Emails > New order). Only booking orders carry a branch; takeaway-only orders always use the WooCommerce recipient.', 'epa-booking-engine' )
		);
	}

	/**
	 * Section description callback: a plain diagnostic, not a stored
	 * setting. Tells the admin at a glance whether WooCommerce is even
	 * active and whether the configured product ID actually resolves,
	 * without them having to guess why a booking silently didn't reach
	 * checkout.
	 */
	public function render_woocommerce_status() {
		if ( ! function_exists( 'wc_get_product' ) ) {
			printf(
				'<p class="description">%s</p>',
				esc_html__( 'WooCommerce is not active. Bookings will be saved by EPA Booking Engine only, with no checkout step, until WooCommerce is installed and activated.', 'epa-booking-engine' )
			);
			return;
		}

		$product_id = EPA_Booking_Engine_Plugin::get_woocommerce_product_id();
		$product    = $product_id ? wc_get_product( $product_id ) : false;

		if ( $product ) {
			printf(
				'<p class="description">%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: product title, 2: product ID */
						__( 'WooCommerce is active. Bookings will be added to cart against: %1$s (ID %2$d).', 'epa-booking-engine' ),
						$product->get_name(),
						$product_id
					)
				)
			);
		} else {
			printf(
				'<p class="description" style="color:#b32d2e;">%s</p>',
				esc_html__( 'WooCommerce is active, but this product ID does not resolve to a real product. Bookings will still be saved, but checkout will not be offered until this is fixed.', 'epa-booking-engine' )
			);
		}
	}

	private function register_texts_section() {
		$page = 'epa_booking_engine_page_texts';

		$groups = array(
			'epa_be_section_texts_steps'      => array(
				'label' => __( 'Step Titles', 'epa-booking-engine' ),
				'keys'  => array(
					'step1_title' => __( 'Step 1 Title (Shabbat)', 'epa-booking-engine' ),
					'step2_title' => __( 'Step 2 Title (Branch)', 'epa-booking-engine' ),
					'step3_title' => __( 'Step 3 Title (Meals)', 'epa-booking-engine' ),
					'step4_title' => __( 'Step 4 Title (Diners)', 'epa-booking-engine' ),
					'step5_title' => __( 'Step 5 Title (Identification)', 'epa-booking-engine' ),
					'step6_title' => __( 'Step 6 Title (Summary)', 'epa-booking-engine' ),
				),
			),
			'epa_be_section_texts_buttons'    => array(
				'label' => __( 'Buttons', 'epa-booking-engine' ),
				'keys'  => array(
					'continue_button' => __( 'Continue Button Text', 'epa-booking-engine' ),
					'back_button'     => __( 'Back Button Text', 'epa-booking-engine' ),
					'submit_button'   => __( 'Submit Button Text', 'epa-booking-engine' ),
				),
			),
			'epa_be_section_texts_labels'     => array(
				'label' => __( 'Labels', 'epa-booking-engine' ),
				'keys'  => array(
					'adult_label'    => __( 'Adult Label', 'epa-booking-engine' ),
					'child_label'    => __( 'Child Label', 'epa-booking-engine' ),
					'total_label'    => __( 'Total Label', 'epa-booking-engine' ),
					'selected_label' => __( 'Selected Label', 'epa-booking-engine' ),
					'select_label'   => __( 'Select Label', 'epa-booking-engine' ),
				),
			),
			'epa_be_section_texts_identification' => array(
				'label' => __( 'Identification & Summary', 'epa-booking-engine' ),
				'keys'  => array(
					'first_name_label'         => __( 'First Name Field Label', 'epa-booking-engine' ),
					'last_name_label'          => __( 'Last Name Field Label', 'epa-booking-engine' ),
					'email_label'              => __( 'Email Field Label', 'epa-booking-engine' ),
					'phone_label'              => __( 'Phone Field Label', 'epa-booking-engine' ),
					'summary_shabbat_label'    => __( 'Summary: Shabbat Row Label', 'epa-booking-engine' ),
					'summary_branch_label'     => __( 'Summary: Branch Row Label', 'epa-booking-engine' ),
					'summary_meals_label'      => __( 'Summary: Meals Row Label', 'epa-booking-engine' ),
					'payment_placeholder_text' => __( 'Payment Placeholder Text', 'epa-booking-engine' ),
				),
			),
			'epa_be_section_texts_validation' => array(
				'label' => __( 'Validation Messages', 'epa-booking-engine' ),
				'keys'  => array(
					'validation_missing_shabbat'    => __( 'Validation: Missing Shabbat', 'epa-booking-engine' ),
					'validation_missing_branch'     => __( 'Validation: Missing Branch', 'epa-booking-engine' ),
					'validation_missing_meal'       => __( 'Validation: Missing Meal', 'epa-booking-engine' ),
					'validation_missing_guests'     => __( 'Validation: Missing Guests', 'epa-booking-engine' ),
					'validation_missing_first_name' => __( 'Validation: Missing First Name', 'epa-booking-engine' ),
					'validation_missing_last_name'  => __( 'Validation: Missing Last Name', 'epa-booking-engine' ),
					'validation_invalid_email'      => __( 'Validation: Invalid Email', 'epa-booking-engine' ),
					'validation_missing_phone'      => __( 'Validation: Missing Phone', 'epa-booking-engine' ),
					'validation_invalid_phone'      => __( 'Validation: Invalid Phone', 'epa-booking-engine' ),
				),
			),
		);

		$textarea_keys = array( 'payment_placeholder_text' );

		foreach ( $groups as $section_id => $group ) {
			add_settings_section( $section_id, $group['label'], '__return_false', $page );

			foreach ( $group['keys'] as $text_key => $field_label ) {
				$field_type = in_array( $text_key, $textarea_keys, true ) ? 'textarea' : 'text';

				add_settings_field(
					$text_key,
					$field_label,
					array( $this, 'render_field' ),
					$page,
					$section_id,
					array( 'type' => $field_type, 'path' => array( 'texts', $text_key ) )
				);
			}
		}
	}

	/**
	 * Generic field renderer shared by every tab. Keeps the markup for
	 * text/textarea/number/checkbox/select fields in a single place.
	 */
	public function render_field( $args ) {
		$settings = EPA_Booking_Engine_Plugin::get_settings();
		$value    = $this->get_nested_value( $settings, $args['path'] );
		$name     = EPA_Booking_Engine_Plugin::OPTION_NAME . '[' . implode( '][', $args['path'] ) . ']';
		$id       = 'epa_be_' . implode( '_', $args['path'] );

		switch ( $args['type'] ) {
			case 'media':
				$attachment_id = (int) $value;
				$preview       = $attachment_id > 0 ? wp_get_attachment_image_url( $attachment_id, 'thumbnail' ) : '';
				?>
				<div class="epa-be-media-field" data-epa-media>
					<input type="hidden" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $attachment_id ); ?>" data-epa-media-input>
					<img src="<?php echo esc_url( $preview ); ?>" alt="" class="epa-be-media-preview" data-epa-media-preview<?php echo $preview ? '' : ' hidden'; ?>>
					<p class="epa-be-media-actions">
						<button type="button" class="button" data-epa-media-choose><?php esc_html_e( 'Choose image', 'epa-booking-engine' ); ?></button>
						<button type="button" class="button-link epa-be-media-remove" data-epa-media-remove<?php echo $preview ? '' : ' hidden'; ?>><?php esc_html_e( 'Remove', 'epa-booking-engine' ); ?></button>
					</p>
				</div>
				<?php
				if ( ! empty( $args['description'] ) ) {
					printf( '<p class="description">%s</p>', esc_html( $args['description'] ) );
				}
				break;

			case 'holiday_list':
				$selected = (array) $value;
				?>
				<fieldset class="epa-be-holiday-list">
					<?php foreach ( EPA_Booking_Engine_Holidays::supported() as $slug => $label ) : ?>
						<label>
							<input type="checkbox"
								name="<?php echo esc_attr( $name ); ?>[]"
								value="<?php echo esc_attr( $slug ); ?>"
								<?php checked( in_array( $slug, $selected, true ) ); ?> />
							<?php echo esc_html( $label ); ?>
						</label>
					<?php endforeach; ?>
				</fieldset>
				<p class="description">
					<?php esc_html_e( 'Ticked festivals are offered alongside the upcoming Shabbatot, including those that do not fall on a Saturday. Festival days only - the eves and intermediate days are not offered.', 'epa-booking-engine' ); ?>
				</p>
				<p class="description">
					<?php esc_html_e( 'Yom Kippur is not listed: its meals fall before and after the fast, which the evening/day pair booked here does not describe.', 'epa-booking-engine' ); ?>
				</p>
				<?php
				break;

			case 'textarea':
				printf(
					'<textarea id="%1$s" name="%2$s" class="large-text" rows="3">%3$s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_textarea( $value )
				);
				break;

			case 'checkbox':
				printf(
					'<label><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s /> %4$s</label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( ! empty( $value ), true, false ),
					esc_html__( 'Show this meal on the front-end', 'epa-booking-engine' )
				);
				break;

			case 'number':
				$min  = isset( $args['min'] ) ? $args['min'] : 0;
				$max  = isset( $args['max'] ) ? ' max="' . esc_attr( $args['max'] ) . '"' : '';
				$step = isset( $args['step'] ) ? $args['step'] : 1;
				printf(
					'<input type="number" id="%1$s" name="%2$s" value="%3$s" min="%4$s"%5$s step="%6$s" class="small-text" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $value ),
					esc_attr( $min ),
					$max,
					esc_attr( $step )
				);
				break;

			case 'select':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
				foreach ( $args['options'] as $option_value => $option_label ) {
					printf(
						'<option value="%1$s" %2$s>%3$s</option>',
						esc_attr( $option_value ),
						selected( $value, $option_value, false ),
						esc_html( $option_label )
					);
				}
				echo '</select>';
				break;

			case 'email':
				printf(
					'<input type="email" id="%1$s" name="%2$s" value="%3$s" class="regular-text" autocomplete="off" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $value )
				);
				break;

			case 'text':
			default:
				printf(
					'<input type="text" id="%1$s" name="%2$s" value="%3$s" class="regular-text" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $value )
				);
				break;
		}
	}

	private function get_nested_value( $array, $path ) {
		$value = $array;
		foreach ( $path as $key ) {
			if ( ! is_array( $value ) || ! isset( $value[ $key ] ) ) {
				return '';
			}
			$value = $value[ $key ];
		}
		return $value;
	}

	/* ---------------------------------------------------------------
	 * Sanitization
	 * ------------------------------------------------------------- */

	public function sanitize_settings( $input ) {
		$defaults = EPA_Booking_Engine_Plugin::get_settings_defaults();

		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		return array(
			'general'     => $this->sanitize_general( $this->sub_array( $input, 'general' ), $defaults['general'] ),
			'meals'       => $this->sanitize_meals( $this->sub_array( $input, 'meals' ), $defaults['meals'] ),
			'shabbat'     => $this->sanitize_shabbat( $this->sub_array( $input, 'shabbat' ), $defaults['shabbat'] ),
			'holidays'    => $this->sanitize_holidays( $this->sub_array( $input, 'holidays' ) ),
			'texts'       => $this->sanitize_texts( $this->sub_array( $input, 'texts' ), $defaults['texts'] ),
			'woocommerce' => $this->sanitize_woocommerce( $this->sub_array( $input, 'woocommerce' ), $defaults['woocommerce'] ),
			'branches'      => $defaults['branches'],
			'branch_emails' => $this->sanitize_branch_emails( $this->sub_array( $input, 'branch_emails' ) ),
		);
	}

	private function sub_array( $input, $key ) {
		return isset( $input[ $key ] ) && is_array( $input[ $key ] ) ? $input[ $key ] : array();
	}

	/**
	 * True if $input[$key] exists and is safe to hand to a sanitizer
	 * that expects a scalar (sanitize_text_field() et al. misbehave on
	 * PHP 8 if handed an array from a tampered request).
	 */
	private function has_scalar( $input, $key ) {
		return isset( $input[ $key ] ) && is_scalar( $input[ $key ] );
	}

	/**
	 * Sanitizes a flat group of scalar fields against a map of
	 * field => sanitizer callback, falling back to defaults for any
	 * field missing (or non-scalar) in $input.
	 */
	private function sanitize_scalar_group( $input, $defaults, $sanitizers ) {
		$output = array();

		foreach ( $sanitizers as $key => $sanitizer ) {
			$output[ $key ] = $this->has_scalar( $input, $key )
				? call_user_func( $sanitizer, $input[ $key ] )
				: $defaults[ $key ];
		}

		return $output;
	}

	private function sanitize_general( $input, $defaults ) {
		return $this->sanitize_scalar_group(
			$input,
			$defaults,
			array(
				'currency'        => 'sanitize_text_field',
				'form_title'      => 'sanitize_text_field',
				'success_message' => 'sanitize_textarea_field',
				'error_message'   => 'sanitize_textarea_field',
			)
		);
	}

	/**
	 * Only slugs this plugin actually knows survive, so a tampered or
	 * stale form cannot store a festival the calendar lookup would
	 * never match.
	 */
	private function sanitize_holidays( $input ) {
		$submitted = isset( $input['enabled'] ) ? (array) $input['enabled'] : array();
		$known     = array_keys( EPA_Booking_Engine_Holidays::supported() );

		$clean = array();

		foreach ( $submitted as $slug ) {
			$slug = sanitize_key( $slug );

			if ( in_array( $slug, $known, true ) && ! in_array( $slug, $clean, true ) ) {
				$clean[] = $slug;
			}
		}

		return array( 'enabled' => $clean );
	}

	private function sanitize_meals( $input, $defaults ) {
		$output = array();

		foreach ( $defaults as $meal_key => $meal_defaults ) {
			$meal_input = $this->sub_array( $input, $meal_key );

			$output[ $meal_key ] = array(
				'enabled'     => ! empty( $meal_input['enabled'] ),
				'title'       => $this->has_scalar( $meal_input, 'title' ) ? sanitize_text_field( $meal_input['title'] ) : $meal_defaults['title'],
				'adult_price' => $this->has_scalar( $meal_input, 'adult_price' ) ? max( 0, (float) $meal_input['adult_price'] ) : $meal_defaults['adult_price'],
				'child_price' => $this->has_scalar( $meal_input, 'child_price' ) ? max( 0, (float) $meal_input['child_price'] ) : $meal_defaults['child_price'],
				'image_id'    => $this->has_scalar( $meal_input, 'image_id' ) ? absint( $meal_input['image_id'] ) : $meal_defaults['image_id'],
				'holiday_title'       => $this->has_scalar( $meal_input, 'holiday_title' ) ? sanitize_text_field( $meal_input['holiday_title'] ) : $meal_defaults['holiday_title'],
				// Empty is meaningful and must survive: it means "charge
				// the Shabbat price", which is not the same as zero.
				'holiday_adult_price' => $this->sanitize_optional_price( $meal_input, 'holiday_adult_price' ),
				'holiday_child_price' => $this->sanitize_optional_price( $meal_input, 'holiday_child_price' ),
			);
		}

		return $output;
	}

	/**
	 * A price that is allowed to be blank. Returns '' for an empty
	 * field so get_pricing() can fall back to the Shabbat rate, and a
	 * float otherwise.
	 */
	private function sanitize_optional_price( $input, $key ) {
		if ( ! $this->has_scalar( $input, $key ) || '' === trim( (string) $input[ $key ] ) ) {
			return '';
		}

		return max( 0, (float) $input[ $key ] );
	}

	private function sanitize_shabbat( $input, $defaults ) {
		$count = $this->has_scalar( $input, 'count' ) ? (int) $input['count'] : $defaults['count'];
		$mode  = $this->has_scalar( $input, 'mode' ) ? sanitize_text_field( $input['mode'] ) : $defaults['mode'];

		return array(
			'count' => max( 1, min( 10, $count ) ),
			'mode'  => in_array( $mode, array( 'diaspora', 'israel' ), true ) ? $mode : 'diaspora',
		);
	}

	private function sanitize_woocommerce( $input, $defaults ) {
		$product_id = $this->has_scalar( $input, 'product_id' ) ? (int) $input['product_id'] : $defaults['product_id'];

		return array(
			'product_id' => max( 1, $product_id ),
		);
	}

	/**
	 * Keyed by branch, so a removed branch drops its address instead of
	 * leaving an orphan. An invalid address is stored as empty rather
	 * than rejected: the fallback is WooCommerce's own recipient, so the
	 * worst case is "notification went where it used to", never "went
	 * nowhere".
	 */
	private function sanitize_branch_emails( $input ) {
		$output = array();

		foreach ( array_keys( EPA_Booking_Engine_Plugin::get_branches() ) as $branch_key ) {
			$raw = $this->has_scalar( $input, $branch_key ) ? trim( (string) $input[ $branch_key ] ) : '';

			$output[ $branch_key ] = ( '' !== $raw && is_email( $raw ) ) ? sanitize_email( $raw ) : '';
		}

		return $output;
	}

	private function sanitize_texts( $input, $defaults ) {
		$textarea_keys = array( 'payment_placeholder_text' );
		$output        = array();

		foreach ( $defaults as $text_key => $default_value ) {
			$has_value = $this->has_scalar( $input, $text_key ) && '' !== trim( (string) $input[ $text_key ] );

			if ( ! $has_value ) {
				$output[ $text_key ] = $default_value;
				continue;
			}

			$output[ $text_key ] = in_array( $text_key, $textarea_keys, true )
				? sanitize_textarea_field( $input[ $text_key ] )
				: sanitize_text_field( $input[ $text_key ] );
		}

		return $output;
	}

	/* ---------------------------------------------------------------
	 * Page render
	 * ------------------------------------------------------------- */

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tabs = array(
			'general'     => __( 'General Settings', 'epa-booking-engine' ),
			'meals'       => __( 'Meals & Pricing', 'epa-booking-engine' ),
			'shabbat'     => __( 'Shabbat Settings', 'epa-booking-engine' ),
			'holidays'    => __( 'Festivals', 'epa-booking-engine' ),
			'texts'       => __( 'Texts / Labels', 'epa-booking-engine' ),
			'woocommerce' => __( 'WooCommerce', 'epa-booking-engine' ),
		);
		?>
		<div class="wrap epa-be-admin">
			<h1><?php esc_html_e( 'EPA Booking', 'epa-booking-engine' ); ?></h1>

			<?php settings_errors(); ?>

			<nav class="epa-be-admin-tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'epa-booking-engine' ); ?>">
				<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
					<button type="button" class="epa-be-admin-tab" data-tab="<?php echo esc_attr( $tab_key ); ?>">
						<?php echo esc_html( $tab_label ); ?>
					</button>
				<?php endforeach; ?>
			</nav>

			<form method="post" action="options.php">
				<?php settings_fields( self::SETTINGS_GROUP ); ?>

				<?php foreach ( $tabs as $tab_key => $tab_label ) : ?>
					<div class="epa-be-admin-tab-panel" data-tab-panel="<?php echo esc_attr( $tab_key ); ?>">
						<?php do_settings_sections( 'epa_booking_engine_page_' . $tab_key ); ?>
					</div>
				<?php endforeach; ?>

				<?php submit_button( __( 'Save Settings', 'epa-booking-engine' ) ); ?>
			</form>
		</div>
		<?php
	}
}
