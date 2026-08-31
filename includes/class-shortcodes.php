<?php
/**
 * Renders the [epa_booking_engine] shortcode markup.
 * The step scaffolding (labels, fields, buttons) lives here; dynamic
 * content (Shabbat options, live totals) is filled in by booking.js.
 * All copy and pricing comes from EPA_Booking_Engine_Plugin::get_settings() —
 * nothing user-facing is hardcoded in this file.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EPA_Booking_Engine_Shortcodes {

	/** @var EPA_Booking_Engine_Shortcodes|null */
	private static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->hooks();
		}
		return self::$instance;
	}

	private function hooks() {
		add_shortcode( 'epa_booking_engine', array( $this, 'render' ) );
	}

	public function render( $atts = array(), $content = '' ) {
		$settings = EPA_Booking_Engine_Plugin::get_settings();
		$texts    = $settings['texts'];
		$pricing  = EPA_Booking_Engine_Plugin::get_pricing();

		ob_start();

		echo '<div class="epa-booking-engine" id="epa-booking-engine" data-current-step="1">';

		$this->render_form_title( $settings );
		$this->render_step_dots();

		echo '<form class="epa-be-form" novalidate>';

		$this->render_step_shabbat( $texts );
		$this->render_step_branch( $texts );
		$this->render_step_meals( $texts, $pricing );
		$this->render_step_diners( $texts );
		$this->render_step_identification( $texts );
		$this->render_step_summary( $texts );
		$this->render_nav( $texts );

		echo '</form></div>';

		return ob_get_clean();
	}

	private function render_form_title( $settings ) {
		if ( empty( $settings['general']['form_title'] ) ) {
			return;
		}
		?>
		<h2 class="epa-be-form-title"><?php echo esc_html( EPA_Booking_Engine_Plugin::translate_setting( $settings['general']['form_title'] ) ); ?></h2>
		<?php
	}

	private function render_step_dots() {
		?>
		<div class="epa-be-steps" aria-hidden="true">
			<span class="epa-be-step-dot is-active" data-step-dot="1">1</span>
			<span class="epa-be-step-dot" data-step-dot="2">2</span>
			<span class="epa-be-step-dot" data-step-dot="3">3</span>
			<span class="epa-be-step-dot" data-step-dot="4">4</span>
			<span class="epa-be-step-dot" data-step-dot="5">5</span>
			<span class="epa-be-step-dot" data-step-dot="6">6</span>
		</div>
		<?php
	}

	private function render_step_shabbat( $texts ) {
		?>
		<section class="epa-be-step is-active" data-step="1">
			<h3 class="epa-be-step-title"><?php echo esc_html( $texts['step1_title'] ); ?></h3>
			<div class="epa-be-shabbat-options" id="epa-be-shabbat-options"></div>
			<?php /* Filled by booking.js. Told here rather than at the summary so a guest booking two nights knows it is possible before deciding this screen only allows one. */ ?>
			<p class="epa-be-step-hint" id="epa-be-date-hint"></p>
			<p class="epa-be-error" data-error-for="shabbat"></p>
		</section>
		<?php
	}

	private function render_step_branch( $texts ) {
		$branches = EPA_Booking_Engine_Plugin::get_branches();
		?>
		<section class="epa-be-step" data-step="2">
			<h3 class="epa-be-step-title"><?php echo esc_html( $texts['step2_title'] ); ?></h3>
			<div class="epa-be-branch-options" id="epa-be-branch-options">
				<?php foreach ( $branches as $branch_key => $branch_label ) : ?>
					<div class="epa-be-branch-card" data-branch="<?php echo esc_attr( $branch_key ); ?>">
						<?php echo esc_html( $branch_label ); ?>
					</div>
				<?php endforeach; ?>
			</div>
			<?php /* Shown by booking.js once the booking has more than one date: the branch is shared by all of them. */ ?>
			<p class="epa-be-step-hint" id="epa-be-branch-note" hidden></p>
			<p class="epa-be-error" data-error-for="branch"></p>
		</section>
		<?php
	}

	private function render_step_meals( $texts, $pricing ) {
		?>
		<section class="epa-be-step" data-step="3">
			<h3 class="epa-be-step-title"><?php echo esc_html( $texts['step3_title'] ); ?></h3>
			<div class="epa-be-meal-cards">
				<?php foreach ( $pricing['meals'] as $meal_key => $meal ) : ?>
					<?php $this->render_meal_card( $meal_key, $meal, $texts, $pricing['currency'] ); ?>
				<?php endforeach; ?>
			</div>
			<p class="epa-be-error" data-error-for="meals"></p>
		</section>
		<?php
	}

	private function render_meal_card( $meal_key, $meal, $texts, $currency ) {
		$price_line = esc_html(
			EPA_Booking_Engine_Plugin::price_line( $meal['adult'], $meal['child'], $texts, $currency )
		);
		?>
		<div class="epa-be-meal-card" data-meal="<?php echo esc_attr( $meal_key ); ?>">
			<h4 class="epa-be-meal-title"><?php echo esc_html( $meal['label'] ); ?></h4>
			<p class="epa-be-meal-price"><?php echo $price_line; // phpcs:ignore -- escaped on the line above. ?></p>
			<button type="button" class="epa-be-meal-select">
				<?php echo esc_html( $texts['select_label'] ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * The actual guest fields are built by booking.js, not here — how
	 * many meal-scoped guest blocks to render (one vs. one per selected
	 * meal) depends on Step 3's selection, which doesn't exist yet at
	 * PHP render time. This just provides the container and copy.
	 */
	private function render_step_diners( $texts ) {
		?>
		<section class="epa-be-step" data-step="4">
			<h3 class="epa-be-step-title"><?php echo esc_html( $texts['step4_title'] ); ?></h3>
			<div id="epa-be-diners-container"></div>
			<p class="epa-be-error" data-error-for="guests"></p>
		</section>
		<?php
	}

	private function render_step_identification( $texts ) {
		?>
		<section class="epa-be-step" data-step="5">
			<h3 class="epa-be-step-title"><?php echo esc_html( $texts['step5_title'] ); ?></h3>

			<div class="epa-be-field">
				<label for="epa-be-first-name"><?php echo esc_html( $texts['first_name_label'] ); ?></label>
				<input type="text" id="epa-be-first-name" autocomplete="given-name" />
				<p class="epa-be-error" data-error-for="first_name"></p>
			</div>

			<div class="epa-be-field">
				<label for="epa-be-last-name"><?php echo esc_html( $texts['last_name_label'] ); ?></label>
				<input type="text" id="epa-be-last-name" autocomplete="family-name" />
				<p class="epa-be-error" data-error-for="last_name"></p>
			</div>

			<div class="epa-be-field">
				<label for="epa-be-email"><?php echo esc_html( $texts['email_label'] ); ?></label>
				<input type="email" id="epa-be-email" autocomplete="email" />
				<p class="epa-be-error" data-error-for="email"></p>
			</div>

			<div class="epa-be-field">
				<label for="epa-be-phone"><?php echo esc_html( $texts['phone_label'] ); ?></label>
				<input type="tel" id="epa-be-phone" autocomplete="tel" />
				<p class="epa-be-error" data-error-for="phone"></p>
			</div>
		</section>
		<?php
	}

	private function render_step_summary( $texts ) {
		?>
		<section class="epa-be-step" data-step="6">
			<h3 class="epa-be-step-title"><?php echo esc_html( $texts['step6_title'] ); ?></h3>

			<div class="epa-be-summary-layout">
			<div class="epa-be-summary" id="epa-be-summary">
				<?php /* The branch is chosen once and shared by every date, so it sits above them rather than repeating inside each block. */ ?>
				<div class="epa-be-summary-row">
					<span><?php echo esc_html( $texts['summary_branch_label'] ); ?></span>
					<span id="epa-be-summary-branch">—</span>
				</div>

				<?php
				/*
				 * One block per booked date, written by booking.js. The
				 * labels it needs are handed over as data-* attributes
				 * here so they stay a single source of truth with the
				 * rest of this form and keep going through the same
				 * translation path.
				 */
				?>
				<div class="epa-be-summary-dates" id="epa-be-summary-dates"
					data-label-adult="<?php echo esc_attr( $texts['adult_label'] ); ?>"
					data-label-child="<?php echo esc_attr( $texts['child_label'] ); ?>"></div>

				<div class="epa-be-summary-row epa-be-summary-total">
					<span><?php echo esc_html( $texts['total_label'] ); ?></span>
					<span id="epa-be-summary-total">—</span>
				</div>
			</div>

			<?php /* Filled by booking.js from the selected meals. Stays empty when no meal has an image. */ ?>
			<div class="epa-be-summary-media" id="epa-be-summary-media" hidden></div>
			</div>

			<?php /* Label and visibility are set by booking.js, which is the only thing that knows how many dates are already booked. */ ?>
			<button type="button" class="epa-be-btn epa-be-btn-add-date" id="epa-be-add-date" hidden></button>

			<p class="epa-be-payment-placeholder"><?php echo esc_html( $texts['payment_placeholder_text'] ); ?></p>

			<p class="epa-be-error" data-error-for="submit"></p>

			<div class="epa-be-confirmation" id="epa-be-confirmation" hidden></div>
		</section>
		<?php
	}

	private function render_nav( $texts ) {
		?>
		<div class="epa-be-nav">
			<button type="button" class="epa-be-btn epa-be-btn-prev" hidden><?php echo esc_html( $texts['back_button'] ); ?></button>
			<button type="button" class="epa-be-btn epa-be-btn-next"><?php echo esc_html( $texts['continue_button'] ); ?></button>
			<button type="button" class="epa-be-btn epa-be-btn-submit" hidden><?php echo esc_html( $texts['submit_button'] ); ?></button>
		</div>
		<?php
	}
}
