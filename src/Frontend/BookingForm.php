<?php

namespace WBAM\Frontend;

use WBAM\Catalog\PostTypes as CatalogPostTypes;

\defined( 'ABSPATH' ) || exit;

/**
 * Frontend booking form shortcode and public catalog bootstrap.
 */
final class BookingForm {

	/** @var bool */
	private $assets_enqueued = false;

	/**
	 * Register frontend hooks.
	 */
	public function register(): void {
		add_shortcode( 'wbam_booking_form', array( $this, 'shortcode' ) );
	}

	/**
	 * Render [wbam_booking_form].
	 *
	 * @param array<string,mixed> $atts Shortcode attributes.
	 */
	public function shortcode( $atts = array() ): string {
		$raw_atts       = (array) $atts;
		$title_explicit = array_key_exists( 'title', $raw_atts );

		$atts = shortcode_atts(
			array(
				'title'         => __( 'Book Now', 'jmdl-web-booking-availability-manager' ),
				'location'      => '',
				'items'         => '',
				'item'          => '',
				'show_location' => 'auto',
				'show_item'     => 'auto',
			),
			$raw_atts,
			'wbam_booking_form'
		);

		$this->enqueue_assets();
		$catalog = $this->catalog_payload();

		$filters = array(
			'locations' => $this->parse_filter_values( (string) $atts['location'] ),
			'items'     => $this->parse_filter_values( (string) ( $atts['items'] ?: $atts['item'] ) ),
		);

		$catalog = $this->filter_catalog( $catalog, $filters );

		$show_location = $this->visibility_mode( (string) $atts['show_location'] );

		// Core shortcode UX: Location is a customer choice only for the completely
		// unfiltered booking form. Once a venue or Bookable Item filter is supplied,
		// WBAM treats the venue as contextual and keeps the Location selector hidden.
		// An explicit show_location="yes" still overrides this convenience behavior.
		if ( 'auto' === $show_location && ( ! empty( $filters['locations'] ) || ! empty( $filters['items'] ) ) ) {
			$show_location = 'hide';
		}

		$config = array(
			'show_location' => $show_location,
			'show_item'     => $this->visibility_mode( (string) $atts['show_item'] ),
			'core_mode'     => true,
		);

		if ( ! $title_explicit && ! empty( $filters['items'] ) && 1 === count( $catalog['items'] ) ) {
			$atts['title'] = (string) $catalog['items'][0]['name'];
		}

		if ( empty( $catalog['items'] ) ) {
			return '<div class="wbam-booking-form wbam-booking-form--empty"><p>' . esc_html__( 'No bookable items are currently available.', 'jmdl-web-booking-availability-manager' ) . '</p></div>';
		}

		$instance = 'wbam-booking-form-' . wp_generate_password( 8, false, false );

		ob_start();
		?>
		<div
			id="<?php echo esc_attr( $instance ); ?>"
			class="wbam-booking-form"
			data-wbam-booking-form
			data-catalog="<?php echo esc_attr( wp_json_encode( $catalog ) ); ?>"
			data-form-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>"
		>
			<div class="wbam-booking-form__header">
				<h2><?php echo esc_html( (string) $atts['title'] ); ?></h2>
				<p><?php esc_html_e( 'Choose your schedule, then enter your details to complete the booking.', 'jmdl-web-booking-availability-manager' ); ?></p>
			</div>

			<div class="wbam-booking-alert" data-wbam-alert hidden></div>

			<section class="wbam-booking-step" data-step="1">
				<div class="wbam-booking-step__heading">
					<span class="wbam-booking-step__number">1</span>
					<div>
						<h3><?php esc_html_e( 'Choose booking details', 'jmdl-web-booking-availability-manager' ); ?></h3>
						<p><?php esc_html_e( 'WBAM will verify availability again when you submit your booking.', 'jmdl-web-booking-availability-manager' ); ?></p>
					</div>
				</div>

				<div class="wbam-booking-grid">
					<label class="wbam-field" data-selector-field="location">
						<span><?php esc_html_e( 'Location', 'jmdl-web-booking-availability-manager' ); ?></span>
						<select data-field="location_id"><option value=""><?php esc_html_e( 'Select location', 'jmdl-web-booking-availability-manager' ); ?></option></select>
					</label>
					<label class="wbam-field" data-selector-field="item">
						<span><?php esc_html_e( 'Bookable Item', 'jmdl-web-booking-availability-manager' ); ?> *</span>
						<select data-field="item_id" required><option value=""><?php esc_html_e( 'Select item', 'jmdl-web-booking-availability-manager' ); ?></option></select>
					</label>
					<input type="hidden" data-field="resource_id" value="">
					<input type="hidden" data-field="option_key" value="">
					<input type="hidden" data-field="resource_quantity" value="1">
				</div>

				<div class="wbam-schedule-picker">
					<input type="hidden" data-field="date" value="">
					<input type="hidden" data-field="start_time" value="">
					<div class="wbam-schedule-block" data-date-picker-wrap>
						<div class="wbam-schedule-block__title"><?php esc_html_e( 'Choose an available date', 'jmdl-web-booking-availability-manager' ); ?> *</div>
						<div class="wbam-calendar" data-date-calendar></div>
						<select class="wbam-schedule-select" data-date-dropdown hidden><option value=""><?php esc_html_e( 'Select available date', 'jmdl-web-booking-availability-manager' ); ?></option></select>
						<input class="wbam-schedule-native" type="date" data-date-native min="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" hidden>
						<p class="wbam-schedule-help" data-date-help><?php esc_html_e( 'Choose a date first. WBAM will then load only durations that still have a complete available time block.', 'jmdl-web-booking-availability-manager' ); ?></p>
					</div>
					<div class="wbam-schedule-block" data-duration-picker-wrap>
						<div class="wbam-schedule-block__title"><?php esc_html_e( 'Choose an available duration', 'jmdl-web-booking-availability-manager' ); ?> *</div>
						<select class="wbam-schedule-select" data-field="duration" required disabled>
							<option value="" selected><?php esc_html_e( 'Select available duration', 'jmdl-web-booking-availability-manager' ); ?></option>
						</select>
						<p class="wbam-schedule-help" data-duration-help><?php esc_html_e( 'Select an available date first.', 'jmdl-web-booking-availability-manager' ); ?></p>
					</div>
					<div class="wbam-schedule-block" data-time-picker-wrap>
						<div class="wbam-schedule-block__title"><?php esc_html_e( 'Choose an available time', 'jmdl-web-booking-availability-manager' ); ?> *</div>
						<div class="wbam-time-grid" data-time-grid></div>
						<select class="wbam-schedule-select" data-time-dropdown hidden disabled><option value=""><?php esc_html_e( 'Select a date first', 'jmdl-web-booking-availability-manager' ); ?></option></select>
						<p class="wbam-schedule-help" data-time-help><?php esc_html_e( 'Select an available duration to see complete time blocks.', 'jmdl-web-booking-availability-manager' ); ?></p>
					</div>
				</div>

				<div class="wbam-services" data-services-wrap hidden>
					<h4><?php esc_html_e( 'Services & Add-ons', 'jmdl-web-booking-availability-manager' ); ?></h4>
					<div data-services></div>
				</div>

				<div class="wbam-price-preview" data-price-preview hidden>
					<div>
						<span><?php esc_html_e( 'Estimated price', 'jmdl-web-booking-availability-manager' ); ?></span>
						<small data-price-note><?php esc_html_e( 'Select an item and duration to see the price.', 'jmdl-web-booking-availability-manager' ); ?></small>
					</div>
					<strong data-price-total>—</strong>
				</div>

				<div class="wbam-booking-actions">
					<button type="button" class="wbam-button wbam-button--primary" data-action="hold"><?php esc_html_e( 'Next', 'jmdl-web-booking-availability-manager' ); ?></button>
				</div>
			</section>

			<section class="wbam-booking-step" data-step="2" hidden>
				<div class="wbam-booking-step__heading">
					<span class="wbam-booking-step__number">2</span>
					<div>
						<h3><?php esc_html_e( 'Complete your booking', 'jmdl-web-booking-availability-manager' ); ?></h3>
						<p><?php esc_html_e( 'The selected time is not reserved until you submit this form.', 'jmdl-web-booking-availability-manager' ); ?></p>
					</div>
				</div>

				<div class="wbam-hold-summary wbam-hold-summary--no-timer">
					<div><span><?php esc_html_e( 'Base', 'jmdl-web-booking-availability-manager' ); ?></span><strong data-quote-base>—</strong></div>
					<div><span><?php esc_html_e( 'Services & Add-ons', 'jmdl-web-booking-availability-manager' ); ?></span><strong data-quote-services>—</strong></div>
					<div class="wbam-hold-summary__total"><span><?php esc_html_e( 'Total', 'jmdl-web-booking-availability-manager' ); ?></span><strong data-quote-total>—</strong></div>
				</div>

				<div class="wbam-booking-grid">
					<label class="wbam-field"><span><?php esc_html_e( 'First Name', 'jmdl-web-booking-availability-manager' ); ?> *</span><input type="text" data-customer="first_name" autocomplete="given-name" required></label>
					<label class="wbam-field"><span><?php esc_html_e( 'Last Name', 'jmdl-web-booking-availability-manager' ); ?></span><input type="text" data-customer="last_name" autocomplete="family-name"></label>

					<label class="wbam-field"><span><?php esc_html_e( 'Email Address', 'jmdl-web-booking-availability-manager' ); ?> *</span><input type="email" data-customer="email" autocomplete="email" required></label>
					<label class="wbam-field"><span><?php esc_html_e( 'Contact Number', 'jmdl-web-booking-availability-manager' ); ?> *</span><input type="tel" data-customer="phone" autocomplete="tel" required></label>

					<?php $wbam_country = (string) get_option( 'wbam_default_country', 'Philippines' ); $wbam_is_ph = in_array( strtolower( trim( $wbam_country ) ), array( 'philippines', 'philippine', 'ph' ), true ); ?>
					<label class="wbam-field"><span><?php esc_html_e( 'Country / Region', 'jmdl-web-booking-availability-manager' ); ?> *</span><input type="text" data-customer="country" value="<?php echo esc_attr( $wbam_country ); ?>" readonly required></label>
					<?php if ( $wbam_is_ph ) : ?>
					<label class="wbam-field"><span><?php esc_html_e( 'Province', 'jmdl-web-booking-availability-manager' ); ?> *</span><select data-customer="province" autocomplete="address-level1" required><option value=""><?php esc_html_e( 'Loading provinces…', 'jmdl-web-booking-availability-manager' ); ?></option></select></label>
					<label class="wbam-field"><span><?php esc_html_e( 'City / Municipality', 'jmdl-web-booking-availability-manager' ); ?> *</span><select data-customer="city" autocomplete="address-level2" disabled required><option value=""><?php esc_html_e( 'Select province first', 'jmdl-web-booking-availability-manager' ); ?></option></select></label>
					<label class="wbam-field"><span><?php esc_html_e( 'Barangay', 'jmdl-web-booking-availability-manager' ); ?> *</span><select data-customer="barangay" disabled required><option value=""><?php esc_html_e( 'Select city / municipality first', 'jmdl-web-booking-availability-manager' ); ?></option></select></label>
					<?php else : ?>
					<label class="wbam-field"><span><?php esc_html_e( 'State / Province / Region', 'jmdl-web-booking-availability-manager' ); ?> *</span><input type="text" data-customer="province" autocomplete="address-level1" required></label>
					<label class="wbam-field"><span><?php esc_html_e( 'City / Municipality', 'jmdl-web-booking-availability-manager' ); ?> *</span><input type="text" data-customer="city" autocomplete="address-level2" required></label>
					<input type="hidden" data-customer="barangay" value="">
					<?php endif; ?>

					<label class="wbam-field wbam-field--wide"><span><?php esc_html_e( 'Street Address', 'jmdl-web-booking-availability-manager' ); ?> *</span><input type="text" data-customer="street" autocomplete="address-line1" placeholder="<?php echo esc_attr__( 'House number and street name', 'jmdl-web-booking-availability-manager' ); ?>" required></label>
				</div>

				<label class="wbam-field wbam-field--wide"><span><?php esc_html_e( 'Apartment, suite, unit, etc. (optional)', 'jmdl-web-booking-availability-manager' ); ?></span><input type="text" data-customer="address_2" autocomplete="address-line2"></label>

				<label class="wbam-field wbam-field--wide"><span><?php esc_html_e( 'Booking Notes', 'jmdl-web-booking-availability-manager' ); ?></span><textarea rows="3" data-field="notes"></textarea></label>

				<div class="wbam-agreements">
					<label><input type="checkbox" data-agreement="terms" required> <span><?php esc_html_e( 'I agree to the booking terms and conditions.', 'jmdl-web-booking-availability-manager' ); ?></span></label>
					<label><input type="checkbox" data-agreement="privacy" required> <span><?php esc_html_e( 'I agree to the privacy policy and processing of my booking information.', 'jmdl-web-booking-availability-manager' ); ?></span></label>
				</div>

				<div class="wbam-booking-actions">
					<button type="button" class="wbam-button" data-action="change"><?php esc_html_e( 'Change Selection', 'jmdl-web-booking-availability-manager' ); ?></button>
					<button type="button" class="wbam-button wbam-button--primary" data-action="submit"><?php esc_html_e( 'Place Booking', 'jmdl-web-booking-availability-manager' ); ?></button>
				</div>
			</section>

			<section class="wbam-booking-step wbam-booking-success" data-step="3" hidden>
				<div class="wbam-booking-success__icon">✓</div>
				<h3><?php esc_html_e( 'Booking received', 'jmdl-web-booking-availability-manager' ); ?></h3>
				<p><?php esc_html_e( 'Your booking has been created successfully.', 'jmdl-web-booking-availability-manager' ); ?></p>
				<div class="wbam-confirmation-card">
					<div><span><?php esc_html_e( 'Reference #', 'jmdl-web-booking-availability-manager' ); ?></span><strong data-confirm-reference>—</strong></div>
					<div><span><?php esc_html_e( 'Status', 'jmdl-web-booking-availability-manager' ); ?></span><strong data-confirm-status>—</strong></div>
					<div><span><?php esc_html_e( 'Total', 'jmdl-web-booking-availability-manager' ); ?></span><strong data-confirm-total>—</strong></div>
				</div>
			</section>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/** Enqueue frontend CSS/JS once. */
	private function enqueue_assets(): void {
		if ( $this->assets_enqueued ) {
			return;
		}
		$this->assets_enqueued = true;

		wp_enqueue_style(
			'wbam-booking-form',
			WBAM_URL . 'assets/css/frontend-booking-form.css',
			array(),
			WBAM_VERSION
		);
		wp_enqueue_script(
			'wbam-booking-form',
			WBAM_URL . 'assets/js/frontend-booking-form.js',
			array(),
			WBAM_VERSION,
			true
		);
		wp_localize_script(
			'wbam-booking-form',
			'WBAMBookingForm',
			array(
				'restRoot' => esc_url_raw( rest_url( 'wbam/v1/' ) ),
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'currency' => 'PHP',
				'dateSelector' => get_option( 'wbam_frontend_date_selector', 'calendar' ),
				'timeSelector' => get_option( 'wbam_frontend_time_selector', 'grid' ),
				'psgcApi'      => 'https://psgc.cloud/api/v2',
				'defaultCountry'=> (string) get_option( 'wbam_default_country', 'Philippines' ),
				'philippineAddress' => in_array( strtolower( trim( (string) get_option( 'wbam_default_country', 'Philippines' ) ) ), array( 'philippines', 'philippine', 'ph' ), true ),
				'dateHorizon'  => min( 120, max( 30, absint( get_option( 'wbam_frontend_date_horizon', 90 ) ) ) ),
				'thankYouRedirect' => '1' === (string) get_option( 'wbam_thank_you_redirect_enabled', '0' ) ? esc_url_raw( (string) get_option( 'wbam_thank_you_redirect_url', '' ) ) : '',
				'i18n'     => array(
					'loading'       => __( 'Checking availability…', 'jmdl-web-booking-availability-manager' ),
					'creating'      => __( 'Creating your booking…', 'jmdl-web-booking-availability-manager' ),
					'selectRequired'=> __( 'Please complete the required booking fields first.', 'jmdl-web-booking-availability-manager' ),
					'loadingSlots'  => __( 'Loading available times…', 'jmdl-web-booking-availability-manager' ),
					'noSlots'       => __( 'No available times for this date. Please choose another date or selection.', 'jmdl-web-booking-availability-manager' ),
					'customerRequired'=> __( 'Please complete your name, address, contact number, email address, and both agreements.', 'jmdl-web-booking-availability-manager' ),
				),
			)
		);
	}

	/**
	 * Catalog payload needed by the frontend selector.
	 *
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	private function catalog_payload(): array {
		return array(
			'locations' => $this->locations(),
			'items'     => $this->items(),
			'resources' => array(), // Advanced Resource Conflict Engine is provided by an optional module.
			'services'  => $this->services(),
		);
	}

	/** @return array<int,array<string,mixed>> */
	private function locations(): array {
		$rows = array();
		foreach ( $this->published_ids( CatalogPostTypes::LOCATION ) as $id ) {
			$rows[] = array( 'id' => $id, 'slug' => (string) get_post_field( 'post_name', $id ), 'name' => get_the_title( $id ) );
		}
		return $rows;
	}

	/** @return array<int,array<string,mixed>> */
	private function items(): array {
		$rows = array();
		foreach ( $this->published_ids( CatalogPostTypes::ITEM ) as $id ) {
			$rows[] = array(
				'id'                      => $id,
				'slug'                    => (string) get_post_field( 'post_name', $id ),
				'name'                    => get_the_title( $id ),
				'location_id'             => absint( get_post_meta( $id, '_wbam_location_id', true ) ),
				'resource_ids'            => $this->id_list( $id, '_wbam_resource_ids' ),
				'service_ids'             => $this->id_list( $id, '_wbam_service_ids' ),
				'min_duration_minutes'    => max( 60, absint( get_post_meta( $id, '_wbam_item_min_duration_minutes', true ) ) ?: 60 ),
				'max_duration_minutes'    => absint( get_post_meta( $id, '_wbam_item_max_duration_minutes', true ) ),
				'price_mode'              => (string) get_post_meta( $id, '_wbam_item_price_mode', true ) ?: 'per_hour',
				'price_amount'            => max( 0, (float) get_post_meta( $id, '_wbam_item_price_amount', true ) ),
				'increment_by_duration'   => (bool) get_post_meta( $id, '_wbam_item_increment_by_duration', true ),
			);
		}
		return $rows;
	}

	/** @return array<int,array<string,mixed>> */
	private function resources(): array {
		$rows = array();
		foreach ( $this->published_ids( CatalogPostTypes::RESOURCE ) as $id ) {
			$options = get_post_meta( $id, '_wbam_resource_options', true );
			$options = is_array( $options ) ? $options : array();
			$clean_options = array();
			foreach ( $options as $option ) {
				if ( ! is_array( $option ) || empty( $option['key'] ) ) {
					continue;
				}
				$clean_options[] = array(
					'key'          => sanitize_title( (string) $option['key'] ),
					'name'         => sanitize_text_field( isset( $option['name'] ) ? (string) $option['name'] : (string) $option['key'] ),
					'price_source' => isset( $option['price_source'] ) ? sanitize_key( (string) $option['price_source'] ) : 'inherit',
					'price_mode'   => isset( $option['price_mode'] ) ? sanitize_key( (string) $option['price_mode'] ) : 'per_hour',
					'price_amount' => isset( $option['price_amount'] ) ? max( 0, (float) $option['price_amount'] ) : 0,
					'item_ids'     => isset( $option['item_ids'] ) && is_array( $option['item_ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', $option['item_ids'] ) ) ) ) : array(),
				);
			}

			$rows[] = array(
				'id'             => $id,
				'slug'           => (string) get_post_field( 'post_name', $id ),
				'name'           => get_the_title( $id ),
				'location_id'    => absint( get_post_meta( $id, '_wbam_location_id', true ) ),
				'mode'           => sanitize_key( (string) get_post_meta( $id, '_wbam_resource_mode', true ) ),
				'total_quantity' => max( 1, absint( get_post_meta( $id, '_wbam_total_quantity', true ) ) ),
				'item_ids'       => $this->id_list( $id, '_wbam_item_ids' ),
				'options'        => $clean_options,
			);
		}
		return $rows;
	}

	/** @return array<int,array<string,mixed>> */
	private function services(): array {
		$rows = array();
		foreach ( $this->published_ids( CatalogPostTypes::SERVICE ) as $id ) {
			$rows[] = array(
				'id'               => $id,
				'name'             => get_the_title( $id ),
				'location_id'      => absint( get_post_meta( $id, '_wbam_location_id', true ) ),
				'inventory_scope'  => sanitize_key( (string) get_post_meta( $id, '_wbam_inventory_scope', true ) ),
				'inventory_mode'   => sanitize_key( (string) get_post_meta( $id, '_wbam_inventory_mode', true ) ),
				'total_quantity'   => max( 0, absint( get_post_meta( $id, '_wbam_total_quantity', true ) ) ),
				'base_price'       => max( 0, (float) get_post_meta( $id, '_wbam_base_price', true ) ),
				'min_quantity'     => max( 0, absint( get_post_meta( $id, '_wbam_min_quantity', true ) ) ),
				'max_quantity'     => max( 0, absint( get_post_meta( $id, '_wbam_max_quantity', true ) ) ),
				'default_quantity' => max( 0, absint( get_post_meta( $id, '_wbam_default_quantity', true ) ) ),
				'quantity_step'    => max( 1, absint( get_post_meta( $id, '_wbam_quantity_step', true ) ) ),
				'item_ids'         => $this->id_list( $id, '_wbam_item_ids' ),
				'item_rules'       => $this->service_item_rules( $id ),
			);
		}
		return $rows;
	}

	/** @return array<int,array<string,int>> */
	private function service_item_rules( int $service_id ): array {
		$item_ids = get_post_meta( $service_id, '_wbam_item_ids', true );
		$item_ids = is_array( $item_ids ) ? array_values( array_unique( array_filter( array_map( 'absint', $item_ids ) ) ) ) : array();
		$global_min = max( 0, absint( get_post_meta( $service_id, '_wbam_min_quantity', true ) ) );
		$global_max = max( 0, absint( get_post_meta( $service_id, '_wbam_max_quantity', true ) ) );
		$global_default = max( 0, absint( get_post_meta( $service_id, '_wbam_default_quantity', true ) ) );
		$global_step = max( 1, absint( get_post_meta( $service_id, '_wbam_quantity_step', true ) ) );
		$clean = array();
		foreach ( $item_ids as $item_id ) {
			$item_stock = get_post_meta( $item_id, '_wbam_service_stock', true );
			$item_stock = is_array( $item_stock ) ? $item_stock : array();
			$clean[] = array(
				'item_id' => $item_id,
				'min'     => $global_min,
				'max'     => $global_max,
				'default' => $global_default,
				'step'    => $global_step,
				'stock'   => isset( $item_stock[ $service_id ] ) ? max( 0, absint( $item_stock[ $service_id ] ) ) : 0,
			);
		}
		return $clean;
	}


	/** @return string[] */
	private function parse_filter_values( string $value ): array {
		$parts = array_filter( array_map( 'trim', explode( ',', $value ) ) );
		$out   = array();

		foreach ( $parts as $part ) {
			$out[] = ctype_digit( $part ) ? (string) absint( $part ) : sanitize_title( $part );
		}

		return array_values( array_unique( array_filter( $out ) ) );
	}

	private function visibility_mode( string $value ): string {
		$value = strtolower( trim( $value ) );

		if ( in_array( $value, array( 'yes', 'show', 'visible', '1', 'true' ), true ) ) {
			return 'show';
		}

		if ( in_array( $value, array( 'no', 'hide', 'hidden', '0', 'false' ), true ) ) {
			return 'hide';
		}

		return 'auto';
	}

	/**
	 * Apply shortcode filters without modifying the saved Catalog.
	 *
	 * @param array<string,array<int,array<string,mixed>>> $catalog Catalog.
	 * @param array<string,string[]> $filters Filters.
	 *
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	private function filter_catalog( array $catalog, array $filters ): array {
		foreach ( array( 'locations', 'items', 'resources' ) as $key ) {
			$allowed = isset( $filters[ $key ] ) ? $filters[ $key ] : array();

			if ( ! $allowed ) {
				continue;
			}

			$catalog[ $key ] = array_values(
				array_filter(
					$catalog[ $key ],
					static function ( array $row ) use ( $allowed ): bool {
						$id   = isset( $row['id'] ) ? (string) absint( $row['id'] ) : '';
						$slug = isset( $row['slug'] ) ? sanitize_title( (string) $row['slug'] ) : '';
						return in_array( $id, $allowed, true ) || in_array( $slug, $allowed, true );
					}
				)
			);
		}

		if ( ! empty( $filters['options'] ) ) {
			foreach ( $catalog['resources'] as &$resource ) {
				$options = isset( $resource['options'] ) && is_array( $resource['options'] ) ? $resource['options'] : array();
				$allowed = $filters['options'];

				$resource['options'] = array_values(
					array_filter(
						$options,
						static function ( array $option ) use ( $allowed ): bool {
							$key = isset( $option['key'] ) ? sanitize_title( (string) $option['key'] ) : '';
							return in_array( $key, $allowed, true );
						}
					)
				);
			}
			unset( $resource );
		}

		return $catalog;
	}

	/** @return int[] */
	private function published_ids( string $post_type ): array {
		return array_values(
			array_map(
				'absint',
				get_posts(
					array(
						'post_type'      => $post_type,
						'post_status'    => 'publish',
						'fields'         => 'ids',
						'posts_per_page' => -1,
						'orderby'        => 'title',
						'order'          => 'ASC',
					)
				)
			)
		);
	}

	/** @return int[] */
	private function id_list( int $post_id, string $key ): array {
		$value = get_post_meta( $post_id, $key, true );
		return is_array( $value ) ? array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) ) : array();
	}
}
