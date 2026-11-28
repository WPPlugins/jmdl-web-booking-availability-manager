<?php

namespace WBAM\Admin;

use DateInterval;
use DateTimeImmutable;
use WBAM\Activator;
use WBAM\Availability\Engine;
use WBAM\Bookings\PostTypes as BookingPostTypes;
use WBAM\Bookings\Workflow;
use WBAM\Bookings\PaymentManager;
use WBAM\Catalog\PostTypes as CatalogPostTypes;
use WBAM\Customers\Registry as CustomerRegistry;
use WBAM\Services\InventoryChecker;
use WBAM\Pricing\Calculator;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Custom WBAM Booking Management administrator.
 */
final class Bookings {

	/**
	 * Availability engine.
	 *
	 * @var Engine
	 */
	private $engine;

	/**
	 * Service/Add-on inventory checker.
	 *
	 * @var InventoryChecker
	 */
	private $inventory_checker;

	/** @var Calculator */
	private $pricing;

	/** @var Workflow */
	private $workflow;

	/** @var PaymentManager */
	private $payments;


	/**
	 * Booking tabs.
	 *
	 * @var array<string,string>
	 */
	private $tabs = array();

	public function __construct( Engine $engine, InventoryChecker $inventory_checker, $holds = null, Calculator $pricing = null, Workflow $workflow = null, PaymentManager $payments = null ) {
		$this->engine            = $engine;
		$this->inventory_checker = $inventory_checker;
		unset( $holds ); // Temporary Holds were removed from Core before the 1.0.0 release.
		$this->pricing           = $pricing;
		$this->workflow          = $workflow ?: new Workflow();
		$this->payments          = $payments ?: new PaymentManager( $this->workflow );
		$this->tabs   = array(
			'all'      => __( 'All Bookings', 'jmdl-web-booking-availability-manager' ),
			'create'   => __( 'Create Booking', 'jmdl-web-booking-availability-manager' ),
			'calendar' => __( 'Booking Calendar', 'jmdl-web-booking-availability-manager' ),
			'activity' => __( 'Activity', 'jmdl-web-booking-availability-manager' ),
		);
	}

	/**
	 * Register administrator actions and assets.
	 */
	public function register(): void {
		add_action( 'admin_post_wbam_save_booking', array( $this, 'handle_save' ) );
		add_action( 'admin_post_wbam_delete_booking', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_wbam_record_payment', array( $this, 'handle_payment' ) );
		add_action( 'admin_post_wbam_change_booking_status', array( $this, 'handle_status_change' ) );
		add_action( 'wp_ajax_wbam_service_inventory_preview', array( $this, 'handle_inventory_preview' ) );
		add_action( 'wp_ajax_wbam_booking_notifications', array( $this, 'handle_booking_notifications' ) );
		add_action( 'wp_ajax_wbam_quick_booking_status', array( $this, 'handle_quick_booking_status' ) );
		add_action( 'wp_ajax_wbam_quick_record_payment', array( $this, 'handle_quick_record_payment' ) );
		add_action( 'wp_ajax_wbam_admin_schedule_options', array( $this, 'handle_admin_schedule_options' ) );
		add_action( 'wp_ajax_wbam_filter_bookings', array( $this, 'handle_filter_bookings' ) );
		add_action( 'wp_ajax_wbam_search_existing_customers', array( $this, 'handle_search_existing_customers' ) );
		add_action( 'wp_ajax_wbam_admin_price_preview', array( $this, 'handle_admin_price_preview' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Load Booking JavaScript.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		unset( $hook_suffix );

		if ( ! current_user_can( Activator::CAPABILITY ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		$alerts_enabled  = '1' === (string) get_option( 'wbam_admin_new_booking_alerts', '1' );
		$desktop_enabled = '1' === (string) get_option( 'wbam_admin_desktop_notifications', '1' );

		if ( $alerts_enabled ) {
			wp_enqueue_style(
				'wbam-booking-notifications',
				WBAM_URL . 'assets/admin/css/booking-notifications.css',
				array(),
				WBAM_VERSION
			);

			wp_enqueue_script(
				'wbam-booking-notifications',
				WBAM_URL . 'assets/admin/js/booking-notifications.js',
				array(),
				WBAM_VERSION,
				true
			);
			wp_localize_script(
				'wbam-booking-notifications',
				'WBAMBookingNotifications',
				array(
					'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
					'nonce'            => wp_create_nonce( 'wbam_booking_notifications' ),
					'latestId'         => $this->latest_booking_id(),
					'bookingsUrl'      => $this->url( array( 'tab' => 'all' ) ),
					'desktopEnabled'   => $desktop_enabled,
					'texts'            => array(
						'newBooking'    => __( 'New booking received', 'jmdl-web-booking-availability-manager' ),
						'viewBooking'   => __( 'View booking', 'jmdl-web-booking-availability-manager' ),
						'enableDesktop' => __( 'Enable desktop notifications', 'jmdl-web-booking-availability-manager' ),
					),
				)
			);
		}

		if ( 'wbam-bookings' !== $page ) {
			return;
		}

		wp_enqueue_script(
			'wbam-bookings',
			WBAM_URL . 'assets/admin/js/bookings.js',
			array(),
			WBAM_VERSION,
			true
		);

		wp_localize_script(
			'wbam-bookings',
			'WBAMBookings',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'wbam_service_inventory_preview' ),
				'statusNonce'   => wp_create_nonce( 'wbam_quick_booking_status' ),
				'paymentNonce'  => wp_create_nonce( 'wbam_quick_record_payment' ),
				'emailDispatchNonce' => wp_create_nonce( 'wbam_dispatch_email_event' ),
				'scheduleNonce' => wp_create_nonce( 'wbam_admin_schedule_options' ),
				'filterNonce'   => wp_create_nonce( 'wbam_filter_bookings' ),
				'customerNonce' => wp_create_nonce( 'wbam_search_existing_customers' ),
				'priceNonce'    => wp_create_nonce( 'wbam_admin_price_preview' ),
				'viewModalEnabled' => '1' === (string) get_option( 'wbam_admin_booking_view_modal', '1' ),
				'texts'   => array(
					'checking'       => __( 'Checking…', 'jmdl-web-booking-availability-manager' ),
					'unlimited'      => __( 'Unlimited', 'jmdl-web-booking-availability-manager' ),
					'unavailable'    => __( 'Unavailable', 'jmdl-web-booking-availability-manager' ),
					'soldOut'        => __( 'No inventory remains for this period.', 'jmdl-web-booking-availability-manager' ),
					/* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
					'reservedOf'     => __( '%1$d reserved of %2$d', 'jmdl-web-booking-availability-manager' ),
					/* translators: %d is the maximum quantity allowed for this booking. */
					'bookingMaximum' => __( 'Maximum allowed for this booking: %d', 'jmdl-web-booking-availability-manager' ),
					'quantityReduced'=> __( 'Quantity reduced to the remaining maximum.', 'jmdl-web-booking-availability-manager' ),
					'previewFailed'  => __( 'Remaining inventory could not be loaded.', 'jmdl-web-booking-availability-manager' ),
					'customerSearch' => __( 'Search customer name or email…', 'jmdl-web-booking-availability-manager' ),
					'customerEmpty'  => __( 'No matching customers found.', 'jmdl-web-booking-availability-manager' ),
				),
			)
		);
	}

	/**
	 * Return the newest Booking to admin notification polling.
	 */
	public function handle_booking_notifications(): void {
		$this->guard();
		check_ajax_referer( 'wbam_booking_notifications', 'nonce' );
		$after_id = isset( $_POST['after_id'] ) ? absint( $_POST['after_id'] ) : 0;
		$latest_id = $this->latest_booking_id();
		if ( ! $latest_id || $latest_id <= $after_id ) {
			wp_send_json_success( array( 'latest_id' => $latest_id, 'booking' => null ) );
		}
		wp_send_json_success( array( 'latest_id' => $latest_id, 'booking' => $this->booking_view_data( $latest_id ) ) );
	}



	/** Search previously booked customers for the Create Booking customer picker. */
	public function handle_search_existing_customers(): void {
		$this->guard();
		check_ajax_referer( 'wbam_search_existing_customers', 'nonce' );

		$query = isset( $_POST['query'] ) ? sanitize_text_field( wp_unslash( $_POST['query'] ) ) : '';
		$query = trim( $query );
		if ( strlen( $query ) < 2 ) {
			wp_send_json_success( array( 'customers' => array() ) );
		}

		$bookings = get_posts(
			array(
				'post_type'      => BookingPostTypes::BOOKING,
				'post_status'    => 'publish',
				'posts_per_page' => 30,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'     => '_wbam_customer_name',
						'value'   => $query,
						'compare' => 'LIKE',
					),
					array(
						'key'     => '_wbam_customer_email',
						'value'   => $query,
						'compare' => 'LIKE',
					),
				),
			)
		);

		$customers = array();
		$indexes   = array();
		foreach ( $bookings as $booking_id ) {
			$name  = trim( (string) get_post_meta( $booking_id, '_wbam_customer_name', true ) );
			$email = trim( (string) get_post_meta( $booking_id, '_wbam_customer_email', true ) );
			$phone = trim( (string) get_post_meta( $booking_id, '_wbam_customer_phone', true ) );
			$customer_id = CustomerRegistry::for_booking( $booking_id );
			if ( '' === $name && '' === $email ) {
				continue;
			}

			// Merge repeated bookings for the same customer instead of discarding them.
			// The newest record supplies the primary name/email, while older bookings may
			// backfill a phone number that was not stored on the newest booking.
			$key = strtolower( $email ?: $name );
			if ( isset( $indexes[ $key ] ) ) {
				$index = $indexes[ $key ];
				if ( '' === $customers[ $index ]['phone'] && '' !== $phone ) {
					$customers[ $index ]['phone'] = $phone;
				}
				if ( '' === $customers[ $index ]['name'] && '' !== $name ) {
					$customers[ $index ]['name'] = $name;
				}
				continue;
			}

			$indexes[ $key ] = count( $customers );
			$customers[]     = array(
				'id'    => $customer_id,
				'name'  => $name,
				'email' => $email,
				'phone' => $phone,
				'label' => $name && $email ? $name . ' — ' . $email : ( $name ?: $email ),
			);
		}

		$customers = array_slice( $customers, 0, 10 );
		wp_send_json_success( array( 'customers' => $customers ) );
	}

	/** Update a Booking status directly from the View modal. */
	public function handle_quick_booking_status(): void {
		$this->guard();
		check_ajax_referer( 'wbam_quick_booking_status', 'nonce' );
		$booking_id = isset( $_POST['booking_id'] ) ? absint( $_POST['booking_id'] ) : 0;
		$status = isset( $_POST['booking_status'] ) ? sanitize_key( wp_unslash( $_POST['booking_status'] ) ) : '';
		if ( 'cancelled' !== $status ) {
			wp_send_json_error( array( 'message' => __( 'The Booking View popup can only confirm cancellation directly. Partial and paid statuses must be created by recording a payment.', 'jmdl-web-booking-availability-manager' ) ), 400 );
		}
		if ( ! $booking_id || BookingPostTypes::BOOKING !== get_post_type( $booking_id ) ) {
			wp_send_json_error( array( 'message' => __( 'The selected Booking is invalid.', 'jmdl-web-booking-availability-manager' ) ), 400 );
		}
		$result = $this->workflow->transition( $booking_id, $status, 'admin', __( 'Status updated from the Booking View popup.', 'jmdl-web-booking-availability-manager' ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'booking' => $this->booking_view_data( $booking_id ) ) );
	}

	/** Record an offline/manual payment directly from the Booking View modal. */
	public function handle_quick_record_payment(): void {
		$this->guard();
		check_ajax_referer( 'wbam_quick_record_payment', 'nonce' );
		$booking_id = isset( $_POST['booking_id'] ) ? absint( $_POST['booking_id'] ) : 0;
		if ( ! $booking_id || BookingPostTypes::BOOKING !== get_post_type( $booking_id ) ) {
			wp_send_json_error( array( 'message' => __( 'The selected Booking is invalid.', 'jmdl-web-booking-availability-manager' ) ), 400 );
		}
		$amount = isset( $_POST['payment_amount'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['payment_amount'] ) ) : 0;
		$method = isset( $_POST['payment_method'] ) ? sanitize_key( wp_unslash( $_POST['payment_method'] ) ) : 'manual';
		$reference = isset( $_POST['payment_reference'] ) ? sanitize_text_field( wp_unslash( $_POST['payment_reference'] ) ) : '';
		$note = isset( $_POST['payment_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['payment_note'] ) ) : '';
		$result = $this->payments->record( $booking_id, $amount, $method, $reference, $note, 'admin_offline' );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( array( 'booking' => $this->booking_view_data( $booking_id ) ) );
	}

	/** Return Date -> available Duration -> available Time choices for the admin Booking form. */
	public function handle_admin_schedule_options(): void {
		$this->guard();
		check_ajax_referer( 'wbam_admin_schedule_options', 'nonce' );
		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'durations';
		$item_id = isset( $_POST['item_id'] ) ? absint( $_POST['item_id'] ) : 0;
		$date = isset( $_POST['booking_date'] ) ? sanitize_text_field( wp_unslash( $_POST['booking_date'] ) ) : '';
		if ( ! $item_id || ! $date ) {
			wp_send_json_success( array( 'durations' => array(), 'slots' => array() ) );
		}
		$resource_id = isset( $_POST['resource_id'] ) ? absint( $_POST['resource_id'] ) : 0;
		$option_key = '';
		$resource_option = isset( $_POST['resource_option'] ) ? sanitize_text_field( wp_unslash( $_POST['resource_option'] ) ) : '';
		if ( $resource_option && false !== strpos( $resource_option, '|' ) ) {
			list( $option_resource, $option_key_raw ) = array_pad( explode( '|', $resource_option, 2 ), 2, '' );
			$resource_id = absint( $option_resource ) ?: $resource_id;
			$option_key = sanitize_title( $option_key_raw );
		}
		$base = array(
			'location_id'       => isset( $_POST['location_id'] ) ? absint( $_POST['location_id'] ) : 0,
			'item_id'           => $item_id,
			'resource_id'       => $resource_id,
			'option_key'        => $option_key,
			'date'              => $date,
			'resource_quantity' => isset( $_POST['resource_quantity'] ) ? max( 1, absint( $_POST['resource_quantity'] ) ) : 1,
			'exclude_booking_id'=> isset( $_POST['booking_id'] ) ? absint( $_POST['booking_id'] ) : 0,
		);
		if ( 'times' === $mode ) {
			$duration = isset( $_POST['booking_duration'] ) ? max( 1, absint( $_POST['booking_duration'] ) ) : 0;
			if ( ! $duration ) { wp_send_json_success( array( 'slots' => array() ) ); }
			$result = $this->engine->available_slots( array_merge( $base, array( 'duration' => $duration ) ) );
			wp_send_json_success( array( 'slots' => isset( $result['slots'] ) && is_array( $result['slots'] ) ? $result['slots'] : array() ) );
		}
		$minimum = max( 60, absint( get_post_meta( $item_id, '_wbam_item_min_duration_minutes', true ) ) ?: 60 );
		$maximum = absint( get_post_meta( $item_id, '_wbam_item_max_duration_minutes', true ) );
		if ( ! $maximum ) {
			// Zero means no item-specific ceiling. Let the availability engine decide
			// what actually fits inside the selected date's continuous schedule.
			$maximum = 24 * 60;
		}
		$maximum = max( $minimum, $maximum );
		$duration_step = get_post_meta( $item_id, '_wbam_item_increment_by_duration', true ) ? $minimum : 60;
		$durations = array();
		for ( $minutes = $minimum; $minutes <= $maximum; $minutes += $duration_step ) {
			$result = $this->engine->available_slots( array_merge( $base, array( 'duration' => $minutes ) ) );
			if ( ! empty( $result['slots'] ) ) {
				$hours = $minutes / 60;
				/* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
				$durations[] = array( 'value' => $minutes, 'label' => 1 == $hours ? __( '1 hour', 'jmdl-web-booking-availability-manager' ) : sprintf( __( '%s hours', 'jmdl-web-booking-availability-manager' ), number_format_i18n( $hours, 0 ) ) );
			}
		}
		$fixed_duration = absint( get_post_meta( $item_id, '_wbam_item_max_duration_minutes', true ) ) > 0 && absint( get_post_meta( $item_id, '_wbam_item_max_duration_minutes', true ) ) === $minimum;
		wp_send_json_success( array( 'durations' => $durations, 'fixed_duration' => $fixed_duration ) );
	}


	/** AJAX refresh for All Bookings filters and status tabs. */
	public function handle_filter_bookings(): void {
		$this->guard();
		check_ajax_referer( 'wbam_filter_bookings', 'nonce' );

		$filters = $this->sanitize_booking_filters( $_POST );
		$all_bookings = $this->get_bookings( $filters );
		$total_bookings = count( $all_bookings );
		$total_pages = max( 1, (int) ceil( $total_bookings / $filters['per_page'] ) );
		$filters['paged'] = min( $filters['paged'], $total_pages );
		$bookings = array_slice( $all_bookings, ( $filters['paged'] - 1 ) * $filters['per_page'], $filters['per_page'] );

		ob_start();
		if ( ! $bookings ) {
			echo '<tr><td colspan="10" class="wbam-empty-row">' . esc_html__( 'No bookings match these filters.', 'jmdl-web-booking-availability-manager' ) . '</td></tr>';
		} else {
			foreach ( $bookings as $booking ) {
				$this->render_row( $booking );
			}
		}
		$rows = ob_get_clean();

		$count_filters = $filters;
		$count_filters['status'] = '';
		$matching = $this->get_bookings( $count_filters );
		$counts = array( 'all' => count( $matching ), 'upcoming' => $this->status_count_for_filters( 'upcoming', $filters ) );
		foreach ( Workflow::filter_labels() as $key => $label ) {
			$counts[ $key ] = 0;
		}
		foreach ( $matching as $booking ) {
			$status = Workflow::normalize( (string) get_post_meta( $booking->ID, '_wbam_booking_status', true ) );
			if ( isset( $counts[ $status ] ) ) {
				$counts[ $status ]++;
			}
		}

		wp_send_json_success( array( 'rows' => $rows, 'counts' => $counts, 'total' => $total_bookings, 'pagination' => $this->render_pagination_html( $filters['paged'], $total_pages, $total_bookings ), 'page' => $filters['paged'], 'pages' => $total_pages ) );
	}

	/**
	 * Return live Service/Add-on remaining values to the Booking form.
	 */
	public function handle_inventory_preview(): void {
		$this->guard();
		check_ajax_referer( 'wbam_service_inventory_preview', 'nonce' );

		$service_ids = isset( $_POST['service_ids'] ) && is_array( $_POST['service_ids'] )
			? array_values( array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['service_ids'] ) ) ) ) )
			: array();
		$status = isset( $_POST['booking_status'] ) ? sanitize_key( wp_unslash( $_POST['booking_status'] ) ) : 'booking_received';

		$result = $this->inventory_checker->snapshot(
			array(
				'location_id'          => isset( $_POST['location_id'] ) ? absint( $_POST['location_id'] ) : 0,
				'item_id'              => isset( $_POST['item_id'] ) ? absint( $_POST['item_id'] ) : 0,
				'date'                 => isset( $_POST['booking_date'] ) ? sanitize_text_field( wp_unslash( $_POST['booking_date'] ) ) : '',
				'start_time'           => isset( $_POST['booking_start_time'] ) ? sanitize_text_field( wp_unslash( $_POST['booking_start_time'] ) ) : '',
				'duration'             => isset( $_POST['booking_duration'] ) ? max( 1, absint( $_POST['booking_duration'] ) ) : 60,
				'service_ids'          => $service_ids,
				'exclude_booking_id'   => isset( $_POST['booking_id'] ) ? absint( $_POST['booking_id'] ) : 0,
				'reservation_required' => BookingPostTypes::status_reserves( $status ),
			)
		);

		if ( empty( $result['available'] ) ) {
			wp_send_json_error( $result, 400 );
		}

		wp_send_json_success( $result );
	}


	/**
	 * Return a live booking price preview for Create/Edit Booking.
	 */
	public function handle_admin_price_preview(): void {
		$this->guard();
		check_ajax_referer( 'wbam_admin_price_preview', 'nonce' );

		$item_id  = isset( $_POST['item_id'] ) ? absint( $_POST['item_id'] ) : 0;
		$duration = isset( $_POST['booking_duration'] ) ? max( 0, absint( $_POST['booking_duration'] ) ) : 0;
		if ( ! $item_id || ! $duration ) {
			wp_send_json_success( array(
				'currency'      => (string) apply_filters( 'wbam_currency_code', get_option( 'wbam_currency', 'PHP' ) ),
				'base_total'    => 0,
				'service_total' => 0,
				'grand_total'   => 0,
				'ready'         => false,
			) );
		}

		$service_lines = array();
		$services = isset( $_POST['services'] ) && is_array( $_POST['services'] ) ? wp_unslash( $_POST['services'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each service line is validated below before use.
		foreach ( $services as $line ) {
			if ( ! is_array( $line ) ) continue;
			$service_id = absint( $line['service_id'] ?? 0 );
			$quantity   = max( 0, absint( $line['quantity'] ?? 0 ) );
			if ( ! $service_id || ! $quantity || CatalogPostTypes::SERVICE !== get_post_type( $service_id ) ) continue;
			$assigned = $this->id_list( $service_id, '_wbam_item_ids' );
			if ( ! in_array( $item_id, $assigned, true ) ) continue;
			$unit = max( 0, (float) get_post_meta( $service_id, '_wbam_base_price', true ) );
			$service_lines[] = array(
				'service_id' => $service_id,
				'name'       => get_the_title( $service_id ),
				'quantity'   => $quantity,
				'unit_price' => round( $unit, 2 ),
				'line_total' => round( $unit * $quantity, 2 ),
			);
		}

		$quote = $this->pricing->quote(
			array(
				'item_id'           => $item_id,
				'location_id'       => isset( $_POST['location_id'] ) ? absint( $_POST['location_id'] ) : 0,
				'resource_id'       => isset( $_POST['resource_id'] ) ? absint( $_POST['resource_id'] ) : 0,
				'option_key'        => isset( $_POST['resource_option'] ) ? sanitize_text_field( wp_unslash( $_POST['resource_option'] ) ) : '',
				'date'              => isset( $_POST['booking_date'] ) ? sanitize_text_field( wp_unslash( $_POST['booking_date'] ) ) : '',
				'start_time'        => isset( $_POST['booking_start_time'] ) ? sanitize_text_field( wp_unslash( $_POST['booking_start_time'] ) ) : '',
				'duration'          => $duration,
				'resource_quantity' => isset( $_POST['resource_quantity'] ) ? max( 1, absint( $_POST['resource_quantity'] ) ) : 1,
			),
			array( 'service_inventory' => array( 'reservations' => $service_lines ) )
		);
		$quote['ready'] = true;
		$quote['service_lines'] = array_map( static function ( array $line ): array {
			return array(
				'name'       => (string) ( $line['name'] ?? '' ),
				'quantity'   => absint( $line['quantity'] ?? 0 ),
				'line_total' => (float) ( $line['line_total'] ?? 0 ),
			);
		}, $service_lines );
		wp_send_json_success( $quote );
	}

	/**
	 * Render Booking Management.
	 */
	public function render_page(): void {
		$this->guard();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'all';
		$tab    = isset( $this->tabs[ $tab ] ) ? $tab : 'all';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$action = isset( $_GET['booking_action'] ) ? sanitize_key( wp_unslash( $_GET['booking_action'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$id     = isset( $_GET['booking_id'] ) ? absint( $_GET['booking_id'] ) : 0;

		if ( 'edit' === $action ) {
			$tab = 'create';
		}
		?>
		<div class="wrap wbam-wrap wbam-bookings-wrap">
			<header class="wbam-page-header wbam-jmdl-header">
				<div class="wbam-jmdl-header__brand">
					<h1 class="wbam-brand-title">
						<img class="wbam-brand-title__logo" src="<?php echo esc_url( WBAM_URL . 'assets/admin/images/jmdl-plugins-title-logo.png' ); ?>" alt="<?php esc_attr_e( 'JMDL Plugins', 'jmdl-web-booking-availability-manager' ); ?>">
						<span class="wbam-brand-title__product"><?php esc_html_e( 'Web Booking & Availability Manager', 'jmdl-web-booking-availability-manager' ); ?></span>
						<span class="wbam-version"><?php echo esc_html( 'v' . WBAM_VERSION ); ?></span>
					</h1>
					<p><?php esc_html_e( 'Flexible booking, availability, resources, pricing, and customer scheduling for WordPress.', 'jmdl-web-booking-availability-manager' ); ?></p>
					<div class="wbam-header-meta-row">
						<strong class="wbam-header-badge"><?php esc_html_e( 'Bookings', 'jmdl-web-booking-availability-manager' ); ?></strong>
						<span class="wbam-header-page-description"><?php esc_html_e( 'Booking management and Resource reservations', 'jmdl-web-booking-availability-manager' ); ?></span>
					</div>
				</div>
			</header>

			<div class="wbam-breadcrumb">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wbam-dashboard' ) ); ?>"><?php esc_html_e( 'WBAM', 'jmdl-web-booking-availability-manager' ); ?></a>
				<span>/</span>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wbam-bookings' ) ); ?>"><?php esc_html_e( 'Bookings', 'jmdl-web-booking-availability-manager' ); ?></a>
				<span>/</span>
				<strong><?php echo esc_html( $this->tabs[ $tab ] ); ?></strong>
			</div>

			<nav class="nav-tab-wrapper wbam-settings-tabs" aria-label="<?php esc_attr_e( 'Booking sections', 'jmdl-web-booking-availability-manager' ); ?>">
				<?php foreach ( $this->tabs as $tab_key => $label ) : ?>
					<a href="<?php echo esc_url( $this->url( array( 'tab' => $tab_key ) ) ); ?>" class="nav-tab <?php echo $tab === $tab_key ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $label ); ?>
						<?php if ( 'all' === $tab_key ) : ?><span class="wbam-tab-count"><?php echo esc_html( (string) count( $this->get_bookings() ) ); ?></span><?php endif; ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php $this->render_notice(); ?>

			<section class="wbam-settings-panel">
				<?php
				if ( 'create' === $tab ) {
					$this->render_form( $id );
				} elseif ( 'all' === $tab ) {
					$this->render_list();
				} elseif ( 'calendar' === $tab ) {
					$this->render_calendar();
				} elseif ( 'activity' === $tab ) {
					$this->render_activity();
				} else {
					$this->render_placeholder( $tab );
				}
				?>
			</section>

			<footer class="wbam-admin-footer">
				<p><strong><?php esc_html_e( 'JMDL Web Booking & Availability Manager (WBAM)', 'jmdl-web-booking-availability-manager' ); ?></strong></p>
				<p><?php echo esc_html( 'Version ' . WBAM_VERSION ); ?></p>
			</footer>
		</div>
		<?php
	}

	/**
	 * Save a Booking and its reservation.
	 */
	public function handle_save(): void {
		$this->guard();
		check_admin_referer( 'wbam_save_booking', 'wbam_nonce' );

		$booking_id   = isset( $_POST['booking_id'] ) ? absint( $_POST['booking_id'] ) : 0;
		$is_new_booking = ! $booking_id;
		$customer     = isset( $_POST['customer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_name'] ) ) : '';
		$email        = isset( $_POST['customer_email'] ) ? sanitize_email( wp_unslash( $_POST['customer_email'] ) ) : '';
		$phone        = isset( $_POST['customer_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_phone'] ) ) : '';
		$customer_id  = isset( $_POST['customer_id'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_id'] ) ) : '';
		$location_id  = isset( $_POST['location_id'] ) ? absint( $_POST['location_id'] ) : 0;
		$item_id      = isset( $_POST['item_id'] ) ? absint( $_POST['item_id'] ) : 0;
		$resource_id  = isset( $_POST['resource_id'] ) ? absint( $_POST['resource_id'] ) : 0;
		$option_value = isset( $_POST['resource_option'] ) ? sanitize_text_field( wp_unslash( $_POST['resource_option'] ) ) : '';
		$date         = isset( $_POST['booking_date'] ) ? sanitize_text_field( wp_unslash( $_POST['booking_date'] ) ) : '';
		$start_time   = isset( $_POST['booking_start_time'] ) ? sanitize_text_field( wp_unslash( $_POST['booking_start_time'] ) ) : '';
		$duration     = max( 1, absint( isset( $_POST['booking_duration'] ) ? $_POST['booking_duration'] : 60 ) );
		$quantity     = max( 1, absint( isset( $_POST['resource_quantity'] ) ? $_POST['resource_quantity'] : 1 ) );
		$status       = Workflow::normalize( isset( $_POST['booking_status'] ) ? sanitize_key( wp_unslash( $_POST['booking_status'] ) ) : 'booking_received' );
		$override     = ! empty( $_POST['booking_override'] );
		$reason       = isset( $_POST['booking_override_reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['booking_override_reason'] ) ) : '';
		$services     = $this->parse_service_submission( isset( $_POST['booking_services'] ) ? wp_unslash( $_POST['booking_services'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parse_service_submission sanitizes every field.

		if ( ! isset( BookingPostTypes::status_labels()[ $status ] ) ) {
			$status = 'booking_received';
		}

		if ( $booking_id && BookingPostTypes::BOOKING !== get_post_type( $booking_id ) ) {
			$this->redirect_error( 'invalid_booking', $booking_id );
		}

		if ( $booking_id ) {
			// Customer identity is read-only when editing an existing Booking.
			$customer = (string) get_post_meta( $booking_id, '_wbam_customer_name', true );
			$email    = (string) get_post_meta( $booking_id, '_wbam_customer_email', true );
			// Phone may be corrected from Edit Booking while name/email remain immutable.
			$phone    = isset( $_POST['customer_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_phone'] ) ) : (string) get_post_meta( $booking_id, '_wbam_customer_phone', true );
			$customer_id = (string) get_post_meta( $booking_id, '_wbam_customer_id', true );
		}

		if ( ! $item_id || CatalogPostTypes::ITEM !== get_post_type( $item_id ) ) {
			$this->redirect_error( 'item_required', $booking_id );
		}

		// Core admin forms derive Venue / Court and Resource from the selected Bookable Item.
		$location_id = absint( get_post_meta( $item_id, '_wbam_location_id', true ) );
		$resource_id = 0;
		$option_value = '';
		$quantity = 1;
		$override = false;
		$reason = '';


		$option_key = '';
		if ( $option_value && false !== strpos( $option_value, '|' ) ) {
			list( $option_resource, $option_key ) = array_pad( explode( '|', $option_value, 2 ), 2, '' );
			$option_resource = absint( $option_resource );
			$option_key      = sanitize_title( $option_key );

			if ( $option_resource ) {
				$resource_id = $option_resource;
			}
		}

		if ( $booking_id ) {
			$current_status = Workflow::normalize( (string) get_post_meta( $booking_id, '_wbam_booking_status', true ) );
			$payment_state  = $this->payments->summary( $booking_id );

			// Paid / Partial Payment are ledger-driven states. They cannot be created by
			// changing the Booking dropdown alone; Record Payment must create the ledger entry.
			if ( 'paid' === $status && 'paid' !== (string) $payment_state['status'] ) {
				$this->redirect_error( 'payment_required_for_status', $booking_id );
			}
			if ( 'partial_payment' === $status && 'partial' !== (string) $payment_state['status'] ) {
				$this->redirect_error( 'payment_required_for_status', $booking_id );
			}

			if ( ! $this->workflow->can_transition( $current_status, $status ) ) {
				$this->redirect_error( 'invalid_status_transition', $booking_id );
			}
		}

		$values = array(
			'customer_name'     => $customer,
			'customer_email'    => $email,
			'customer_phone'    => $phone,
			'location_id'       => $location_id,
			'item_id'           => $item_id,
			'resource_id'       => $resource_id,
			'resource_option'   => $resource_id && $option_key ? $resource_id . '|' . $option_key : '',
			'booking_date'      => $date,
			'booking_start_time'=> $start_time,
			'booking_duration'  => $duration,
			'resource_quantity' => $quantity,
			'booking_status'    => $status,
			'booking_override'  => $override,
			'booking_override_reason' => $reason,
			'booking_services' => $services,
		);

		$result = $this->engine->evaluate(
			array(
				'location_id'             => $location_id,
				'item_id'                 => $item_id,
				'resource_id'             => $resource_id,
				'option_key'              => $option_key,
				'date'                    => $date,
				'start_time'              => $start_time,
				'duration'                => $duration,
				'resource_quantity'       => $quantity,
				'services'                => $services,
				'exclude_booking_id'      => $booking_id,
				'reservation_required'    => BookingPostTypes::status_reserves( $status ),
				'include_conflict_details'=> true,
				'admin_override'          => false,
			)
		);

		if ( empty( $result['available'] ) ) {
			if ( ! $override ) {
				$this->store_attempt( $values, $result );
				$this->redirect_error( 'availability_failed', $booking_id );
			}

			if ( '' === $reason ) {
				$this->store_attempt( $values, $result );
				$this->redirect_error( 'override_reason_required', $booking_id );
			}

			// Invalid dates and Catalog relationships cannot be overridden.
			$non_overridable = array(
				'invalid_date',
				'invalid_time',
				'invalid_datetime',
				'invalid_catalog_record',
				'inactive_catalog_record',
				'item_location_mismatch',
				'resource_location_mismatch',
				'catalog_location_mismatch',
				'resource_not_assigned',
				'invalid_resource_option',
				'resource_option_required',
			);

			if ( in_array( isset( $result['code'] ) ? (string) $result['code'] : '', $non_overridable, true ) ) {
				$this->store_attempt( $values, $result );
				$this->redirect_error( 'invalid_request', $booking_id );
			}
		}

		$start = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $start_time, wp_timezone() );

		if ( ! $start ) {
			$this->store_attempt( $values, $result );
			$this->redirect_error( 'invalid_request', $booking_id );
		}

		$end      = $start->add( new DateInterval( 'PT' . $duration . 'M' ) );

		$service_result = $this->inventory_checker->check(
			array(
				'location_id'          => ! empty( $result['context']['location_id'] ) ? absint( $result['context']['location_id'] ) : $location_id,
				'item_id'              => $item_id,
				'start'                => $start,
				'end'                  => $end,
				'services'             => $services,
				'exclude_booking_id'   => $booking_id,
				'reservation_required' => BookingPostTypes::status_reserves( $status ),
			)
		);

		if ( empty( $service_result['available'] ) ) {
			if ( ! $override ) {
				$this->store_attempt( $values, $service_result );
				$this->redirect_error( 'service_inventory_failed', $booking_id );
			}

			if ( empty( $service_result['overridable'] ) ) {
				$this->store_attempt( $values, $service_result );
				$this->redirect_error( 'invalid_service_request', $booking_id );
			}

			if ( '' === $reason ) {
				$this->store_attempt( $values, $service_result );
				$this->redirect_error( 'override_reason_required', $booking_id );
			}
		}

		$segments = isset( $result['context']['segments'] ) && is_array( $result['context']['segments'] )
			? array_values( array_unique( array_filter( array_map( 'sanitize_title', $result['context']['segments'] ) ) ) )
			: array();
		$location_id = ! empty( $result['context']['location_id'] ) ? absint( $result['context']['location_id'] ) : $location_id;
		$resource_id = ! empty( $result['context']['resource_id'] ) ? absint( $result['context']['resource_id'] ) : $resource_id;
		$option_key  = ! empty( $result['context']['option_key'] ) ? sanitize_title( (string) $result['context']['option_key'] ) : '';

		$quote = $this->pricing ? $this->pricing->quote(
			array(
				'location_id' => $location_id, 'item_id' => $item_id, 'resource_id' => $resource_id,
				'option_key' => $option_key, 'date' => $date, 'start_time' => $start_time,
				'duration' => $duration, 'resource_quantity' => $quantity, 'services' => $services,
			),
			array( 'service_inventory' => $service_result )
		) : array();

		try {
			$post_data = array(
				'post_type'    => BookingPostTypes::BOOKING,
				'post_status'  => 'publish',
				'post_content' => '',
				'post_title'   => $customer ?: __( 'WBAM Booking', 'jmdl-web-booking-availability-manager' ),
			);

			if ( $booking_id ) {
				$post_data['ID'] = $booking_id;
				$saved           = wp_update_post( wp_slash( $post_data ), true );
			} else {
				$saved = wp_insert_post( wp_slash( $post_data ), true );
			}

			if ( is_wp_error( $saved ) ) {
				throw new \RuntimeException( $saved->get_error_message() );
			}

			$booking_id = absint( $saved );

			// Admin-created bookings must keep an immutable Unix creation timestamp.
			// Do this only on first creation so later edits never change Created Date.
			if ( ! isset( $post_data['ID'] ) && ! get_post_meta( $booking_id, '_wbam_booking_created_ts', true ) ) {
				update_post_meta( $booking_id, '_wbam_booking_created_ts', current_datetime()->getTimestamp() );
			}

			$customer_id = CustomerRegistry::resolve( $customer, $email, $customer_id );

			$reference  = (string) get_post_meta( $booking_id, '_wbam_reference', true );

			if ( '' === $reference ) {
				$reference = sprintf(
					'WBAM-%s-%06d',
					wp_date( 'Y', $start->getTimestamp() ),
					$booking_id
				);
			}

			wp_update_post(
				array(
					'ID'         => $booking_id,
					'post_title' => $customer ? $reference . ' — ' . $customer : $reference,
					'post_name'  => sanitize_title( strtolower( $reference ) ),
				)
			);

			$meta = array(
				'_wbam_reference'                     => $reference,
				'_wbam_customer_id'                   => $customer_id,
				'_wbam_customer_name'                 => $customer,
				'_wbam_customer_email'                => $email,
				'_wbam_customer_phone'                => $phone,
				'_wbam_booking_location_id'           => $location_id,
				'_wbam_booking_item_id'               => $item_id,
				'_wbam_booking_resource_id'           => $resource_id,
				'_wbam_booking_option_key'            => $option_key,
				'_wbam_booking_segments'              => $segments,
				'_wbam_booking_date'                  => $date,
				'_wbam_booking_start_time'            => $start_time,
				'_wbam_booking_duration'              => $duration,
				'_wbam_booking_start_ts'              => $start->getTimestamp(),
				'_wbam_booking_end_ts'                => $end->getTimestamp(),
				'_wbam_booking_resource_quantity'     => $quantity,
				'_wbam_booking_override'              => $override,
				'_wbam_booking_override_reason'       => $override ? $reason : '',
				'_wbam_booking_created_by'            => get_current_user_id(),
				'_wbam_booking_conversion_source'      => $is_new_booking ? 'admin' : (string) get_post_meta( $booking_id, '_wbam_booking_conversion_source', true ),
				'_wbam_booking_last_availability_code'=> isset( $result['code'] ) ? sanitize_key( (string) $result['code'] ) : '',
				'_wbam_booking_services'              => isset( $service_result['reservations'] ) && is_array( $service_result['reservations'] ) ? $service_result['reservations'] : array(),
				'_wbam_booking_service_total'         => isset( $quote['service_total'] ) ? (float) $quote['service_total'] : $this->service_total( isset( $service_result['reservations'] ) && is_array( $service_result['reservations'] ) ? $service_result['reservations'] : array() ),
				'_wbam_booking_price_base_total'      => isset( $quote['base_total'] ) ? (float) $quote['base_total'] : 0,
				'_wbam_booking_price_grand_total'     => isset( $quote['grand_total'] ) ? (float) $quote['grand_total'] : 0,
				'_wbam_booking_currency'              => isset( $quote['currency'] ) ? sanitize_text_field( (string) $quote['currency'] ) : 'PHP',
				'_wbam_booking_pricing_rule_id'       => isset( $quote['pricing_rule_id'] ) ? absint( $quote['pricing_rule_id'] ) : 0,
				'_wbam_booking_quote_snapshot'        => $quote,
			);

			foreach ( $meta as $key => $value ) {
				update_post_meta( $booking_id, $key, $value );
			}

			$status_result = $this->workflow->transition( $booking_id, $status, 'admin', __( 'Booking saved from the administrator.', 'jmdl-web-booking-availability-manager' ) );
			if ( is_wp_error( $status_result ) ) {
				throw new \RuntimeException( $status_result->get_error_message() );
			}
			if ( '' === (string) get_post_meta( $booking_id, '_wbam_payment_status', true ) ) {
				update_post_meta( $booking_id, '_wbam_payment_status', 'unpaid' );
			}

			// A new administrator-created booking saved directly as Paid represents a
			// walk-in/offline payment. Create the real payment ledger entry at the same
			// time so Booking status and Payment status can never disagree.
			if ( $is_new_booking && 'paid' === $status ) {
				$grand_total = round( max( 0, (float) get_post_meta( $booking_id, '_wbam_booking_price_grand_total', true ) ), 2 );
				if ( $grand_total > 0 ) {
					$payment_result = $this->payments->record(
						$booking_id,
						$grand_total,
						'manual',
						'',
						__( 'Full payment recorded automatically for an administrator-created walk-in booking.', 'jmdl-web-booking-availability-manager' ),
						'admin_walkin'
					);
					if ( is_wp_error( $payment_result ) ) {
						throw new \RuntimeException( $payment_result->get_error_message() );
					}
				}
			}
		} catch ( \Throwable $exception ) {
			$this->store_attempt(
				$values,
				array(
					'available' => false,
					'code'      => 'runtime_save_error',
					'message'   => $exception->getMessage(),
				)
			);
			$this->redirect_error( 'runtime_save_error', $booking_id );
		}

		delete_transient( 'wbam_booking_attempt_' . get_current_user_id() );

		wp_safe_redirect(
			$this->url(
				array(
					'tab'            => 'create',
					'booking_action' => 'edit',
					'booking_id'     => $booking_id,
					'wbam_notice'    => 'booking_saved',
				)
			)
		);
		exit;
	}


	/** Record a payment independently from the Booking edit form. */
	public function handle_payment(): void {
		$this->guard();
		$booking_id = isset( $_POST['booking_id'] ) ? absint( $_POST['booking_id'] ) : 0;
		check_admin_referer( 'wbam_record_payment_' . $booking_id, 'wbam_payment_nonce' );
		$result = $this->payments->record(
			$booking_id,
			isset( $_POST['payment_amount'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['payment_amount'] ) ) : 0,
			isset( $_POST['payment_method'] ) ? sanitize_key( wp_unslash( $_POST['payment_method'] ) ) : 'manual',
			isset( $_POST['payment_reference'] ) ? sanitize_text_field( wp_unslash( $_POST['payment_reference'] ) ) : '',
			isset( $_POST['payment_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['payment_note'] ) ) : '',
			'admin'
		);
		if ( is_wp_error( $result ) ) { $this->redirect_error( 'payment_failed', $booking_id ); }
		wp_safe_redirect( $this->url( array( 'tab'=>'create', 'booking_action'=>'edit', 'booking_id'=>$booking_id, 'wbam_notice'=>'payment_recorded' ) ) ); exit;
	}

	/** Dedicated quick status action used by future UI/headless integrations. */
	public function handle_status_change(): void {
		$this->guard();
		$booking_id = isset( $_POST['booking_id'] ) ? absint( $_POST['booking_id'] ) : 0;
		check_admin_referer( 'wbam_change_booking_status_' . $booking_id, 'wbam_status_nonce' );
		$status = isset( $_POST['booking_status'] ) ? sanitize_key( wp_unslash( $_POST['booking_status'] ) ) : '';
		$note = isset( $_POST['status_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['status_note'] ) ) : '';
		$result = $this->workflow->transition( $booking_id, $status, 'admin', $note );
		if ( is_wp_error( $result ) ) { $this->redirect_error( 'invalid_status_transition', $booking_id ); }
		wp_safe_redirect( $this->url( array( 'tab'=>'create', 'booking_action'=>'edit', 'booking_id'=>$booking_id, 'wbam_notice'=>'status_changed' ) ) ); exit;
	}

	/**
	 * Delete a Booking.
	 */
	public function handle_delete(): void {
		$this->guard();

		$booking_id = isset( $_GET['booking_id'] ) ? absint( $_GET['booking_id'] ) : 0;

		if ( ! $booking_id || BookingPostTypes::BOOKING !== get_post_type( $booking_id ) ) {
			$this->redirect_error( 'invalid_booking' );
		}

		check_admin_referer( 'wbam_delete_booking_' . $booking_id );

		if ( ! wp_delete_post( $booking_id, true ) ) {
			$this->redirect_error( 'delete_failed' );
		}

		wp_safe_redirect( $this->url( array( 'wbam_notice' => 'booking_deleted' ) ) );
		exit;
	}

	/**
	 * Render the Booking list.
	 */
	private function render_list(): void {
		$filters  = $this->booking_filters();
		$all_bookings = $this->get_bookings( $filters );
		$total_bookings = count( $all_bookings );
		$total_pages = max( 1, (int) ceil( $total_bookings / $filters['per_page'] ) );
		$filters['paged'] = min( $filters['paged'], $total_pages );
		$bookings = array_slice( $all_bookings, ( $filters['paged'] - 1 ) * $filters['per_page'], $filters['per_page'] );
		?>
		<div class="wbam-section-heading">
			<div>
				<h2><?php esc_html_e( 'All Bookings', 'jmdl-web-booking-availability-manager' ); ?></h2>
				<p><?php esc_html_e( 'Bookings in reserving statuses immediately participate in Resource conflict checks.', 'jmdl-web-booking-availability-manager' ); ?></p>
			</div>
			<a class="button button-primary" href="<?php echo esc_url( $this->url( array( 'tab' => 'create' ) ) ); ?>"><?php esc_html_e( 'Create Booking', 'jmdl-web-booking-availability-manager' ); ?></a>
		</div>

		<?php
		$all_count = $this->status_count_for_filters( '', $filters );
		$upcoming_count = $this->status_count_for_filters( 'upcoming', $filters );
		$status_counts = array();
		foreach ( Workflow::filter_labels() as $status_key => $status_label ) {
			$status_counts[ $status_key ] = $this->status_count_for_filters( $status_key, $filters );
		}
		?>
		<div class="wbam-booking-status-tabs" data-wbam-status-tabs>
			<button type="button" class="wbam-booking-status-tab <?php echo '' === $filters['status'] ? 'is-active' : ''; ?>" data-status=""><span><?php esc_html_e( 'All', 'jmdl-web-booking-availability-manager' ); ?></span><strong data-wbam-status-count="all"><?php echo esc_html( (string) $all_count ); ?></strong></button>
			<button type="button" <?php echo $upcoming_count > 0 ? '' : 'hidden'; ?> class="wbam-booking-status-tab <?php echo 'upcoming' === $filters['status'] ? 'is-active' : ''; ?>" data-status="upcoming"><span><?php esc_html_e( 'Upcoming', 'jmdl-web-booking-availability-manager' ); ?></span><strong data-wbam-status-count="upcoming"><?php echo esc_html( (string) $upcoming_count ); ?></strong></button>
			<?php foreach ( Workflow::filter_labels() as $status_key => $status_label ) : ?>
				<button type="button" <?php echo ! empty( $status_counts[ $status_key ] ) ? '' : 'hidden'; ?> class="wbam-booking-status-tab <?php echo $filters['status'] === $status_key ? 'is-active' : ''; ?>" data-status="<?php echo esc_attr( $status_key ); ?>"><span><?php echo esc_html( $status_label ); ?></span><strong data-wbam-status-count="<?php echo esc_attr( $status_key ); ?>"><?php echo esc_html( (string) $status_counts[ $status_key ] ); ?></strong></button>
			<?php endforeach; ?>
		</div>

		<form method="get" class="wbam-booking-filters" data-wbam-booking-filters>
			<input type="hidden" name="page" value="wbam-bookings">
			<input type="hidden" name="tab" value="all">
			<input type="hidden" name="booking_status" value="<?php echo esc_attr( $filters['status'] ); ?>" data-wbam-status-input>
			<input type="hidden" name="booking_sort" value="<?php echo esc_attr( $filters['sort'] ); ?>" data-wbam-sort-input>
			<input type="hidden" name="booking_order" value="<?php echo esc_attr( $filters['order'] ); ?>" data-wbam-order-input>
			<input type="hidden" name="booking_paged" value="<?php echo esc_attr( (string) $filters['paged'] ); ?>" data-wbam-page-input>
			<label class="wbam-booking-filter-search">
				<span><?php esc_html_e( 'Search', 'jmdl-web-booking-availability-manager' ); ?></span>
				<input type="search" name="booking_search" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'Reference, customer, email', 'jmdl-web-booking-availability-manager' ); ?>" autocomplete="off">
			</label>
			<label>
				<span><?php esc_html_e( 'Venue / Court', 'jmdl-web-booking-availability-manager' ); ?></span>
				<select name="booking_location_id">
					<option value="0"><?php esc_html_e( 'All venues / courts', 'jmdl-web-booking-availability-manager' ); ?></option>
					<?php foreach ( $this->catalog_posts( CatalogPostTypes::LOCATION ) as $location ) : ?>
						<option value="<?php echo esc_attr( (string) $location->ID ); ?>" <?php selected( $filters['location_id'], $location->ID ); ?>><?php echo esc_html( $location->post_title ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label>
				<span><?php esc_html_e( 'Bookable Item', 'jmdl-web-booking-availability-manager' ); ?></span>
				<select name="booking_item_id">
					<option value="0"><?php esc_html_e( 'All bookable items', 'jmdl-web-booking-availability-manager' ); ?></option>
					<?php foreach ( $this->catalog_posts( CatalogPostTypes::ITEM ) as $item ) : ?>
						<option value="<?php echo esc_attr( (string) $item->ID ); ?>" <?php selected( $filters['item_id'], $item->ID ); ?>><?php echo esc_html( $item->post_title ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<div class="wbam-date-range-field" data-wbam-date-range data-range-empty-label="All booking dates">
				<span><?php esc_html_e( 'Booking Date & Time', 'jmdl-web-booking-availability-manager' ); ?></span>
				<button type="button" class="wbam-date-range-trigger" data-wbam-range-trigger>
					<span data-wbam-range-label><?php echo esc_html( $this->format_filter_date_range( $filters['date_from'], $filters['date_to'], __( 'All booking dates', 'jmdl-web-booking-availability-manager' ) ) ); ?></span>
					<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
				</button>
				<input type="hidden" name="booking_date_from" value="<?php echo esc_attr( $filters['date_from'] ); ?>" data-wbam-range-from>
				<input type="hidden" name="booking_date_to" value="<?php echo esc_attr( $filters['date_to'] ); ?>" data-wbam-range-to>
				<div class="wbam-date-range-popover" data-wbam-range-popover hidden></div>
			</div>
			<div class="wbam-date-range-field" data-wbam-date-range data-range-empty-label="All created dates">
				<span><?php esc_html_e( 'Created Date', 'jmdl-web-booking-availability-manager' ); ?></span>
				<button type="button" class="wbam-date-range-trigger" data-wbam-range-trigger>
					<span data-wbam-range-label><?php echo esc_html( $this->format_filter_date_range( $filters['created_from'], $filters['created_to'], __( 'All created dates', 'jmdl-web-booking-availability-manager' ) ) ); ?></span>
					<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
				</button>
				<input type="hidden" name="booking_created_from" value="<?php echo esc_attr( $filters['created_from'] ); ?>" data-wbam-range-from>
				<input type="hidden" name="booking_created_to" value="<?php echo esc_attr( $filters['created_to'] ); ?>" data-wbam-range-to>
				<div class="wbam-date-range-popover" data-wbam-range-popover hidden></div>
			</div>
			<button type="button" class="button wbam-clear-booking-filters" data-wbam-clear-filters><?php esc_html_e( 'Clear filters', 'jmdl-web-booking-availability-manager' ); ?></button>
			<span class="spinner" data-wbam-filter-spinner></span>
		</form>

		<div class="wbam-table-scroll">
			<table class="widefat striped wbam-catalog-table wbam-bookings-table">
				<thead>
					<tr>
						<th><button type="button" class="wbam-sort-header" data-wbam-sort="reference"><?php esc_html_e( 'Reference', 'jmdl-web-booking-availability-manager' ); ?><span class="dashicons <?php echo 'reference' === $filters['sort'] ? ( 'ASC' === $filters['order'] ? 'dashicons-arrow-up-alt2' : 'dashicons-arrow-down-alt2' ) : 'dashicons-sort'; ?>" aria-hidden="true"></span></button></th>
						<th><button type="button" class="wbam-sort-header" data-wbam-sort="created"><?php esc_html_e( 'Created Date', 'jmdl-web-booking-availability-manager' ); ?><span class="dashicons <?php echo 'created' === $filters['sort'] ? ( 'ASC' === $filters['order'] ? 'dashicons-arrow-up-alt2' : 'dashicons-arrow-down-alt2' ) : 'dashicons-sort'; ?>" aria-hidden="true"></span></button></th>
						<th><?php esc_html_e( 'Customer', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Bookable Item', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Services & Add-ons', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Booking Date & Time', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Duration', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Total', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Status', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th class="wbam-actions-column"><?php esc_html_e( 'Actions', 'jmdl-web-booking-availability-manager' ); ?></th>
					</tr>
				</thead>
				<tbody data-wbam-booking-rows>
					<?php if ( ! $bookings ) : ?>
						<tr><td colspan="9" class="wbam-empty-row"><?php esc_html_e( 'No bookings have been created yet.', 'jmdl-web-booking-availability-manager' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $bookings as $booking ) : ?>
							<?php $this->render_row( $booking ); ?>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<div class="wbam-booking-list-footer" data-wbam-booking-list-footer>
			<label class="wbam-rows-per-page"><span><?php esc_html_e( 'Rows per page', 'jmdl-web-booking-availability-manager' ); ?></span><select name="booking_per_page" form="wbam-none" data-wbam-per-page><?php foreach ( array(10,20,30,40,50,60,70,80,90,100) as $size ) : ?><option value="<?php echo esc_attr( (string) $size ); ?>" <?php selected( $filters['per_page'], $size ); ?>><?php echo esc_html( (string) $size ); ?></option><?php endforeach; ?></select></label>
			<div class="wbam-booking-pagination" data-wbam-pagination><?php echo $this->render_pagination_html( $filters['paged'], $total_pages, $total_bookings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		</div>
		<div class="wbam-booking-view-modal" data-wbam-booking-modal hidden aria-hidden="true">
			<div class="wbam-booking-view-modal__backdrop" data-wbam-booking-close></div>
			<div class="wbam-booking-view-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="wbam-booking-view-title">
				<div class="wbam-booking-view-modal__header">
					<div><span class="wbam-booking-view-modal__eyebrow"><?php esc_html_e( 'Booking details', 'jmdl-web-booking-availability-manager' ); ?></span><h2 id="wbam-booking-view-title" data-wbam-view-reference>—</h2></div>
					<div class="wbam-booking-view-modal__header-actions"><span class="wbam-booking-payment-status-badge" data-wbam-payment-status-badge hidden></span><button type="button" class="wbam-booking-view-modal__close" data-wbam-booking-close aria-label="<?php esc_attr_e( 'Close', 'jmdl-web-booking-availability-manager' ); ?>">&times;</button></div>
				</div>
				<div class="wbam-booking-view-modal__body" data-wbam-booking-modal-body></div>
				<div class="wbam-booking-view-modal__footer"><button type="button" class="button" data-wbam-booking-close><?php esc_html_e( 'Close', 'jmdl-web-booking-availability-manager' ); ?></button></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render one Booking row.
	 */
	private function render_row( WP_Post $booking ): void {
		$edit_url = $this->url(
			array(
				'tab'            => 'create',
				'booking_action' => 'edit',
				'booking_id'     => $booking->ID,
			)
		);
		$delete_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'     => 'wbam_delete_booking',
					'booking_id' => $booking->ID,
				),
				admin_url( 'admin-post.php' )
			),
			'wbam_delete_booking_' . $booking->ID
		);
		$status = Workflow::normalize( (string) get_post_meta( $booking->ID, '_wbam_booking_status', true ) );
		$labels = BookingPostTypes::status_labels();
		$view_data = $this->booking_view_data( $booking->ID );
		$view_json = wp_json_encode( $view_data );
		?>
		<tr data-wbam-booking-row data-booking="<?php echo esc_attr( $view_json ); ?>">
			<td><strong><button type="button" class="button-link wbam-booking-reference-link" data-wbam-booking-view><?php echo esc_html( (string) get_post_meta( $booking->ID, '_wbam_reference', true ) ); ?></button></strong></td>
			<td><?php echo esc_html( $this->format_created_date( $booking->ID ) ); ?></td>
			<td>
				<?php echo esc_html( (string) get_post_meta( $booking->ID, '_wbam_customer_name', true ) ?: '—' ); ?>
				<?php if ( get_post_meta( $booking->ID, '_wbam_customer_email', true ) ) : ?><small class="wbam-item-location"><?php echo esc_html( (string) get_post_meta( $booking->ID, '_wbam_customer_email', true ) ); ?></small><?php endif; ?>
				<?php if ( $this->is_admin_created_booking( $booking->ID ) ) : ?><small class="wbam-booked-by-admin"><?php esc_html_e( 'Booked by Admin', 'jmdl-web-booking-availability-manager' ); ?></small><?php endif; ?>
			</td>
			<td><?php echo esc_html( get_the_title( absint( get_post_meta( $booking->ID, '_wbam_booking_item_id', true ) ) ) ?: '—' ); ?></td>
			<td><?php $this->render_booking_services_compact( $booking->ID ); ?></td>
			<td><?php echo esc_html( $this->format_booking_period( $booking->ID ) ); ?></td>
			<td><?php echo esc_html( $this->format_duration_label( absint( get_post_meta( $booking->ID, '_wbam_booking_duration', true ) ) ) ); ?></td>
			<td><?php $currency = (string) get_post_meta( $booking->ID, '_wbam_booking_currency', true ); $currency = $currency ?: 'PHP'; $grand = (float) get_post_meta( $booking->ID, '_wbam_booking_price_grand_total', true ); $payment = $this->payments->summary( $booking->ID ); echo esc_html( $currency . ' ' . number_format_i18n( $grand, 2 ) ); ?><?php if ( 'partial_payment' === $status ) : ?><small class="wbam-item-location"><?php echo esc_html( 'Paid ' . $currency . ' ' . number_format_i18n( (float) $payment['paid'], 2 ) ); ?></small><?php endif; ?></td>
			<td><span class="wbam-booking-status wbam-booking-status-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( isset( $labels[ $status ] ) ? $labels[ $status ] : $status ); ?></span></td>
			<td class="wbam-row-actions">
				<button type="button" class="button button-small" data-wbam-booking-view><?php esc_html_e( 'View', 'jmdl-web-booking-availability-manager' ); ?></button>
				<a class="button button-small" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'jmdl-web-booking-availability-manager' ); ?></a>
				<a class="button-link-delete wbam-delete-link" href="<?php echo esc_url( $delete_url ); ?>" onclick="return window.confirm('<?php echo esc_js( __( 'Delete this Booking permanently?', 'jmdl-web-booking-availability-manager' ) ); ?>');"><?php esc_html_e( 'Delete', 'jmdl-web-booking-availability-manager' ); ?></a>
			</td>
		</tr>
		<?php
	}


	/** Format a booking duration for list display. */
	private function format_duration_label( int $minutes ): string {
		$minutes = max( 0, $minutes );
		if ( $minutes && 0 === $minutes % 60 ) {
			$hours = (int) ( $minutes / 60 );
			/* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
			return sprintf( _n( '%d hour', '%d hours', $hours, 'jmdl-web-booking-availability-manager' ), $hours );
		}
		/* translators: %d is the booking duration in minutes. */
		return sprintf( _n( '%d minute', '%d minutes', $minutes, 'jmdl-web-booking-availability-manager' ), $minutes );
	}

	/**
	 * Render create/edit Booking form.
	 */
	private function render_form( int $booking_id ): void {
		$booking = $booking_id ? get_post( $booking_id ) : null;

		if ( $booking_id && ( ! $booking || BookingPostTypes::BOOKING !== $booking->post_type ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The selected Booking could not be found.', 'jmdl-web-booking-availability-manager' ) . '</p></div>';
			return;
		}

		$attempt = get_transient( 'wbam_booking_attempt_' . get_current_user_id() );
		$attempt = is_array( $attempt ) ? $attempt : array();
		$values  = isset( $attempt['values'] ) && is_array( $attempt['values'] ) ? $attempt['values'] : array();
		$result  = isset( $attempt['result'] ) && is_array( $attempt['result'] ) ? $attempt['result'] : array();

		$defaults = $booking ? $this->booking_values( $booking_id ) : array(
			'customer_name'             => '',
			'customer_email'            => '',
			'customer_phone'            => '',
			'location_id'               => 0,
			'item_id'                   => 0,
			'resource_id'               => 0,
			'resource_option'           => '',
			'booking_date'              => wp_date( 'Y-m-d', time() + DAY_IN_SECONDS ),
			'booking_start_time'        => '08:00',
			'booking_duration'          => 60,
			'resource_quantity'         => 1,
			'booking_status'            => 'booking_received',
			'booking_override'          => false,
			'booking_override_reason'   => '',
			'booking_services'          => array(),
		);

		if ( $values ) {
			$defaults = array_merge( $defaults, $values );
		}

		$is_new  = ! $booking;
		$payment = $is_new ? null : $this->payments->summary( $booking_id );
		$is_completed = $booking_id && 'completed' === Workflow::normalize( (string) get_post_meta( $booking_id, '_wbam_booking_status', true ) );
		?>
		<div class="wbam-section-heading">
			<div>
				<h2><?php
 /* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
 echo esc_html( $is_new ? __( 'Create Booking', 'jmdl-web-booking-availability-manager' ) : sprintf( __( 'Edit: %s', 'jmdl-web-booking-availability-manager' ), get_post_meta( $booking_id, '_wbam_reference', true ) ) ); ?></h2>
				<p><?php esc_html_e( 'Saving a reserving status creates or updates the Resource reservation immediately.', 'jmdl-web-booking-availability-manager' ); ?></p>
			</div>
			<a class="button" href="<?php echo esc_url( $this->url() ); ?>"><?php esc_html_e( 'Back to list', 'jmdl-web-booking-availability-manager' ); ?></a>
		</div>

		<?php if ( ! $is_new ) : ?>
			<?php
			$item_title   = absint( $defaults['item_id'] ) ? get_the_title( absint( $defaults['item_id'] ) ) : __( 'Booking', 'jmdl-web-booking-availability-manager' );
			$status_key   = Workflow::normalize( (string) $defaults['booking_status'] );
			$status_labels = Workflow::labels();
			$status_label = isset( $status_labels[ $status_key ] ) ? $status_labels[ $status_key ] : (string) $defaults['booking_status'];
			?>
			<div class="wbam-booking-edit-summary">
				<div class="wbam-booking-edit-summary__item">
					<strong><?php echo esc_html( $item_title ); ?></strong>
				</div>
				<span class="wbam-booking-edit-summary__status wbam-payment-state-<?php echo esc_attr( $status_key ); ?>"><?php echo esc_html( $status_label ); ?></span>
			</div>
		<?php endif; ?>

		<?php if ( $result ) : ?>
			<div class="wbam-test-result wbam-test-result--unavailable">
				<h4><?php esc_html_e( 'Booking was not saved', 'jmdl-web-booking-availability-manager' ); ?> <code><?php echo esc_html( isset( $result['code'] ) ? (string) $result['code'] : '' ); ?></code></h4>
				<p><?php echo esc_html( isset( $result['message'] ) ? (string) $result['message'] : '' ); ?></p>
				<?php if ( ! empty( $result['inventory'] ) && is_array( $result['inventory'] ) ) : ?>
					<?php foreach ( $result['inventory'] as $inventory_line ) : ?>
						<?php if ( ! empty( $inventory_line['conflict'] ) ) : ?>
							<p>
								<strong><?php echo esc_html( isset( $inventory_line['service_name'] ) ? (string) $inventory_line['service_name'] : __( 'Service or Add-on', 'jmdl-web-booking-availability-manager' ) ); ?>:</strong>
								<?php
								printf(
									/* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
									esc_html__( '%1$d requested, %2$d remaining.', 'jmdl-web-booking-availability-manager' ),
									absint( isset( $inventory_line['requested_quantity'] ) ? $inventory_line['requested_quantity'] : 0 ),
									absint( isset( $inventory_line['remaining_quantity'] ) ? $inventory_line['remaining_quantity'] : 0 )
								);
								?>
							</p>
						<?php endif; ?>
					<?php endforeach; ?>
				<?php endif; ?>

				<?php if ( ! empty( $result['booking_conflict']['bookings'] ) ) : ?>
					<p><strong><?php esc_html_e( 'Conflicts:', 'jmdl-web-booking-availability-manager' ); ?></strong>
						<?php
						$references = array();
						foreach ( $result['booking_conflict']['bookings'] as $conflict ) {
							if ( ! empty( $conflict['reference'] ) ) {
								$references[] = (string) $conflict['reference'];
							}
						}
						echo esc_html( implode( ', ', $references ) );
						?>
					</p>
				<?php endif; ?>
				<?php if ( ! empty( $result['booking_conflict']['holds'] ) ) : ?>
					<p><strong><?php esc_html_e( 'Temporary Hold conflicts:', 'jmdl-web-booking-availability-manager' ); ?></strong>
						<?php
						$hold_hints = array();
						foreach ( $result['booking_conflict']['holds'] as $hold_conflict ) {
							if ( ! empty( $hold_conflict['token_hint'] ) ) {
								$hold_hints[] = (string) $hold_conflict['token_hint'];
							}
						}
						echo esc_html( implode( ', ', $hold_hints ) );
						?>
					</p>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<form class="wbam-catalog-form wbam-booking-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wbam_save_booking">
			<input type="hidden" name="booking_id" value="<?php echo esc_attr( (string) $booking_id ); ?>">
			<input type="hidden" name="customer_id" id="customer_id" value="<?php echo esc_attr( $booking_id ? (string) get_post_meta( $booking_id, '_wbam_customer_id', true ) : '' ); ?>">
			<?php wp_nonce_field( 'wbam_save_booking', 'wbam_nonce' ); ?>

			<div class="wbam-form-card">
				<h3><?php esc_html_e( 'Customer and status', 'jmdl-web-booking-availability-manager' ); ?></h3>
				<table class="form-table wbam-form-table" role="presentation">
					<tbody>
						<?php if ( $is_new ) : ?>
						<tr>
							<th scope="row"><label for="customer_source"><?php esc_html_e( 'Customer', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td>
								<select id="customer_source" name="customer_source" data-wbam-customer-source>
									<option value="new" selected><?php esc_html_e( 'New Customer', 'jmdl-web-booking-availability-manager' ); ?></option>
									<option value="existing"><?php esc_html_e( 'Existing Customer', 'jmdl-web-booking-availability-manager' ); ?></option>
								</select>
							</td>
						</tr>
						<tr data-wbam-existing-customer-row hidden>
							<th scope="row"><label for="existing_customer_search"><?php esc_html_e( 'Find customer', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td>
								<div class="wbam-customer-lookup" data-wbam-customer-lookup>
									<input class="regular-text" type="search" id="existing_customer_search" autocomplete="off" placeholder="<?php esc_attr_e( 'Search customer name or email…', 'jmdl-web-booking-availability-manager' ); ?>" data-wbam-customer-search>
									<div class="wbam-customer-results" data-wbam-customer-results hidden></div>
								</div>
								<p class="description"><?php esc_html_e( 'Search customers from previous WBAM bookings, then select one to fill the booking customer details.', 'jmdl-web-booking-availability-manager' ); ?></p>
							</td>
						</tr>
						<?php endif; ?>
						<tr><th scope="row"><label for="customer_name"><?php esc_html_e( 'Customer name', 'jmdl-web-booking-availability-manager' ); ?></label></th><td><input class="regular-text<?php echo $is_new ? '' : ' wbam-readonly-field'; ?>" type="text" id="customer_name" name="customer_name" value="<?php echo esc_attr( (string) $defaults['customer_name'] ); ?>" <?php echo $is_new ? '' : 'readonly'; ?>></td></tr>
						<tr><th scope="row"><label for="customer_email"><?php esc_html_e( 'Customer email', 'jmdl-web-booking-availability-manager' ); ?></label></th><td><input class="regular-text<?php echo $is_new ? '' : ' wbam-readonly-field'; ?>" type="email" id="customer_email" name="customer_email" value="<?php echo esc_attr( (string) $defaults['customer_email'] ); ?>" <?php echo $is_new ? '' : 'readonly'; ?>></td></tr>
						<tr><th scope="row"><label for="customer_phone"><?php esc_html_e( 'Phone number', 'jmdl-web-booking-availability-manager' ); ?></label></th><td><input class="regular-text" type="tel" id="customer_phone" name="customer_phone" value="<?php echo esc_attr( (string) $defaults['customer_phone'] ); ?>" autocomplete="tel"></td></tr>
						<?php if ( ! $is_new ) : ?>
						<tr class="wbam-edit-amount-row"><th scope="row"><?php esc_html_e( 'Amount', 'jmdl-web-booking-availability-manager' ); ?></th><td><div class="wbam-booking-amount-highlight"><strong><?php $saved_total = (float) get_post_meta( $booking_id, '_wbam_booking_price_grand_total', true ); echo esc_html( ( $payment ? $payment['currency'] : 'PHP' ) . ' ' . number_format_i18n( $saved_total, 2 ) ); ?></strong></div></td></tr>
						<?php endif; ?>
						<tr>
							<th scope="row"><label for="booking_status"><?php esc_html_e( 'Booking status', 'jmdl-web-booking-availability-manager' ); ?></label></th>
							<td>
								<?php
								$status_options = $is_new
									? array(
										'booking_received' => __( 'Pending Payment', 'jmdl-web-booking-availability-manager' ),
										'paid'             => __( 'Paid', 'jmdl-web-booking-availability-manager' ),
									)
									: Workflow::selectable_labels( (string) $defaults['booking_status'] );
								?>
								<select id="booking_status" name="booking_status"<?php echo ! $is_new ? ' data-wbam-edit-status data-current-payment-status="' . esc_attr( (string) $payment['status'] ) . '"' : ''; ?><?php disabled( $is_completed ); ?>>
									<?php foreach ( $status_options as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $defaults['booking_status'], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
								</select>
								<?php if ( $is_completed ) : ?><input type="hidden" name="booking_status" value="completed"><?php endif; ?>
								<?php if ( $is_new ) : ?>
									<p class="description"><?php esc_html_e( 'New bookings can be created as Pending Payment or Paid.', 'jmdl-web-booking-availability-manager' ); ?></p>
								<?php else : ?>
									<?php if ( $is_completed ) : ?>
						<p class="description"><?php esc_html_e( 'Completed is set automatically after a paid booking ends and cannot be changed manually.', 'jmdl-web-booking-availability-manager' ); ?></p>
					<?php else : ?>
						<p class="description"><?php echo esc_html( Workflow::partial_payments_enabled() ? __( 'Pending Payment and Cancelled may be changed directly. Paid and Partial Payment require Record Payment below. Revised – Waiting Payment is retained for booking revisions.', 'jmdl-web-booking-availability-manager' ) : __( 'Pending Payment and Cancelled may be changed directly. Paid requires Record Payment below. Partial Payment is disabled in Settings. Revised – Waiting Payment is retained for booking revisions.', 'jmdl-web-booking-availability-manager' ) ); ?></p>
					<?php endif; ?>
								<?php endif; ?>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<?php if ( ! $is_new && $payment ) : ?>
			<div class="wbam-form-card wbam-edit-payment-card" data-wbam-edit-payment-card data-booking-id="<?php echo esc_attr( (string) $booking_id ); ?>" data-payment-status="<?php echo esc_attr( (string) $payment['status'] ); ?>" data-payment-balance="<?php echo esc_attr( number_format( (float) $payment['balance'], 2, '.', '' ) ); ?>"<?php echo ( 'unpaid' === (string) $payment['status'] && empty( $payment['history'] ) && ! in_array( Workflow::normalize( (string) $defaults['booking_status'] ), array( 'paid', 'partial_payment' ), true ) ) ? ' hidden' : ''; ?>>
				<h3><?php esc_html_e( 'Payment', 'jmdl-web-booking-availability-manager' ); ?></h3>
				<p class="wbam-edit-payment-summary"><strong><?php esc_html_e( 'Payment status:', 'jmdl-web-booking-availability-manager' ); ?></strong> <?php $payment_status_label = 'partial' === (string) $payment['status'] ? __( 'Partial Payment', 'jmdl-web-booking-availability-manager' ) : ( 'paid' === (string) $payment['status'] ? __( 'Paid', 'jmdl-web-booking-availability-manager' ) : __( 'Unpaid', 'jmdl-web-booking-availability-manager' ) ); echo esc_html( $payment_status_label ); ?> &nbsp; <strong><?php esc_html_e( 'Paid:', 'jmdl-web-booking-availability-manager' ); ?></strong> <?php echo esc_html( $payment['currency'] . ' ' . number_format_i18n( (float) $payment['paid'], 2 ) ); ?> &nbsp; <strong><?php esc_html_e( 'Balance:', 'jmdl-web-booking-availability-manager' ); ?></strong> <?php echo esc_html( $payment['currency'] . ' ' . number_format_i18n( (float) $payment['balance'], 2 ) ); ?></p>

				<?php if ( \WBAM\Bookings\PaymentManager::offline_payments_enabled() && 'paid' !== (string) $payment['status'] && 'cancelled' !== Workflow::normalize( (string) $defaults['booking_status'] ) ) : ?>
				<div class="wbam-edit-payment-fields" data-wbam-edit-payment-fields hidden>
					<table class="form-table wbam-form-table" role="presentation"><tbody>
					<tr><th><label for="edit_payment_amount"><?php esc_html_e( 'Amount', 'jmdl-web-booking-availability-manager' ); ?></label></th><td><input type="number" min="0.01" step="0.01" id="edit_payment_amount" value="<?php echo esc_attr( number_format( (float) $payment['balance'], 2, '.', '' ) ); ?>" data-wbam-edit-payment-amount> <?php echo esc_html( $payment['currency'] ); ?></td></tr>
					<tr><th><label for="edit_payment_method"><?php esc_html_e( 'Method', 'jmdl-web-booking-availability-manager' ); ?></label></th><td><select id="edit_payment_method" data-wbam-edit-payment-method><?php foreach ( \WBAM\Bookings\PaymentManager::enabled_method_labels() as $method_key => $method_label ) : ?><option value="<?php echo esc_attr( $method_key ); ?>"><?php echo esc_html( $method_label ); ?></option><?php endforeach; ?></select></td></tr>
					<tr><th><label for="edit_payment_reference"><?php esc_html_e( 'Payment reference', 'jmdl-web-booking-availability-manager' ); ?></label></th><td><input class="regular-text" id="edit_payment_reference" type="text" data-wbam-edit-payment-reference></td></tr>
					<tr><th><label for="edit_payment_note"><?php esc_html_e( 'Note', 'jmdl-web-booking-availability-manager' ); ?></label></th><td><textarea class="large-text" rows="2" id="edit_payment_note" data-wbam-edit-payment-note></textarea></td></tr>
					</tbody></table>
					<button type="button" class="button button-primary" data-wbam-edit-record-payment><?php esc_html_e( 'Record Payment', 'jmdl-web-booking-availability-manager' ); ?></button>
					<small class="wbam-edit-payment-message" data-wbam-edit-payment-message></small>
				</div>
				<?php endif; ?>

				<?php if ( ! empty( $payment['history'] ) ) : ?>
				<div class="wbam-payment-history">
					<h4><?php esc_html_e( 'Payment History', 'jmdl-web-booking-availability-manager' ); ?></h4>
					<div class="wbam-table-scroll"><table class="widefat striped wbam-catalog-table"><thead><tr><th><?php esc_html_e( 'Date', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Method', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Reference', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Note', 'jmdl-web-booking-availability-manager' ); ?></th><th><?php esc_html_e( 'Amount', 'jmdl-web-booking-availability-manager' ); ?></th></tr></thead><tbody>
					<?php foreach ( array_reverse( $payment['history'] ) as $entry ) : if ( ! is_array( $entry ) ) { continue; } ?>
					<tr><td><?php echo esc_html( ! empty( $entry['timestamp'] ) ? wp_date( 'M j, Y H:i', absint( $entry['timestamp'] ) ) : '—' ); ?></td><td><?php echo esc_html( ucwords( str_replace( '_', ' ', (string) ( $entry['method'] ?? 'manual' ) ) ) ); ?></td><td><?php echo esc_html( (string) ( $entry['reference'] ?? '' ) ?: '—' ); ?></td><td><?php echo esc_html( (string) ( $entry['note'] ?? '' ) ?: '—' ); ?></td><td><?php echo esc_html( (string) ( $entry['currency'] ?? $payment['currency'] ) . ' ' . number_format_i18n( (float) ( $entry['amount'] ?? 0 ), 2 ) ); ?></td></tr>
					<?php endforeach; ?>
					</tbody></table></div>
				</div>
				<?php endif; ?>
			</div>
			<?php endif; ?>

			<div class="wbam-form-card" data-wbam-booking-period-card>
				<h3><?php esc_html_e( 'Booking period', 'jmdl-web-booking-availability-manager' ); ?></h3>
				<table class="form-table wbam-form-table" role="presentation">
					<tbody>
						<tr><th scope="row"><label for="item_id"><?php esc_html_e( 'Bookable Item', 'jmdl-web-booking-availability-manager' ); ?></label></th><td><?php $this->render_select( 'item_id', CatalogPostTypes::ITEM, absint( $defaults['item_id'] ), __( 'Select a Bookable Item', 'jmdl-web-booking-availability-manager' ), true ); ?></td></tr>
						<tr><th scope="row"><label for="booking_date"><?php esc_html_e( 'Date', 'jmdl-web-booking-availability-manager' ); ?></label></th><td><input type="date" id="booking_date" name="booking_date" required value="<?php echo esc_attr( (string) $defaults['booking_date'] ); ?>"><p class="description"><?php esc_html_e( 'Choose a date first. WBAM will then load only durations that still have a complete available time block.', 'jmdl-web-booking-availability-manager' ); ?></p></td></tr>
						<tr><th scope="row"><label for="booking_duration"><?php esc_html_e( 'Duration', 'jmdl-web-booking-availability-manager' ); ?></label></th><td><select id="booking_duration" name="booking_duration" required data-current="<?php echo esc_attr( (string) absint( $defaults['booking_duration'] ) ); ?>"><option value=""><?php esc_html_e( 'Select available duration', 'jmdl-web-booking-availability-manager' ); ?></option><?php if ( absint( $defaults['booking_duration'] ) ) : ?><option value="<?php echo esc_attr( (string) absint( $defaults['booking_duration'] ) ); ?>" selected><?php
 /* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
 $hours = absint( $defaults['booking_duration'] ) / 60; echo esc_html( 1 == $hours ? __( '1 hour', 'jmdl-web-booking-availability-manager' ) : sprintf( __( '%s hours', 'jmdl-web-booking-availability-manager' ), number_format_i18n( $hours, 0 ) ) ); ?></option><?php endif; ?></select><span class="spinner" data-wbam-schedule-spinner></span></td></tr>
						<tr><th scope="row"><label for="booking_start_time"><?php esc_html_e( 'Available time', 'jmdl-web-booking-availability-manager' ); ?></label></th><td><select id="booking_start_time" name="booking_start_time" required data-current="<?php echo esc_attr( (string) $defaults['booking_start_time'] ); ?>"><option value=""><?php esc_html_e( 'Select available time', 'jmdl-web-booking-availability-manager' ); ?></option><?php if ( (string) $defaults['booking_start_time'] ) : ?><option value="<?php echo esc_attr( (string) $defaults['booking_start_time'] ); ?>" selected><?php $start_ts = strtotime( '2000-01-01 ' . (string) $defaults['booking_start_time'] ); $end_ts = $start_ts ? $start_ts + absint( $defaults['booking_duration'] ) * MINUTE_IN_SECONDS : 0; echo esc_html( $start_ts && $end_ts ? wp_date( 'H:i', $start_ts ) . ' – ' . wp_date( 'H:i', $end_ts ) : (string) $defaults['booking_start_time'] ); ?></option><?php endif; ?></select><p class="description" data-wbam-schedule-help><?php esc_html_e( 'Select a date and duration to load available time blocks.', 'jmdl-web-booking-availability-manager' ); ?></p></td></tr>
					</tbody>
				</table>
			</div>

			<?php if ( $is_new ) : ?>
			<div class="wbam-live-price-card" data-wbam-live-price-card hidden>
				<span class="wbam-live-price-label"><?php esc_html_e( 'Booking Total', 'jmdl-web-booking-availability-manager' ); ?></span>
				<div class="wbam-live-price-breakdown" data-wbam-live-price-breakdown></div>
				<strong class="wbam-live-price-amount" data-wbam-live-total>PHP 0.00</strong>
			</div>
			<?php endif; ?>

			<div class="wbam-form-card">
				<h3><?php esc_html_e( 'Services & Add-ons', 'jmdl-web-booking-availability-manager' ); ?></h3>
				<?php $this->render_service_fields( isset( $defaults['booking_services'] ) && is_array( $defaults['booking_services'] ) ? $defaults['booking_services'] : array(), absint( $defaults['item_id'] ) ); ?>
			</div>

			<div class="wbam-form-actions">
				<?php submit_button( $is_new ? __( 'Create Booking', 'jmdl-web-booking-availability-manager' ) : __( 'Save Booking', 'jmdl-web-booking-availability-manager' ), 'primary', 'submit', false, $is_new ? array() : array( 'data-wbam-edit-save-booking' => '1' ) ); ?>
				<a class="button button-secondary" href="<?php echo esc_url( $this->url() ); ?>"><?php esc_html_e( 'Cancel', 'jmdl-web-booking-availability-manager' ); ?></a>
			</div>

		</form>
		<?php
	}


	/** Render recent status and payment activity across Bookings. */
	private function render_activity(): void {
		$events = array();
		foreach ( $this->get_bookings() as $booking ) {
			$reference = (string) get_post_meta( $booking->ID, '_wbam_reference', true );
			foreach ( $this->workflow->history( $booking->ID ) as $entry ) {
				if ( ! is_array( $entry ) ) { continue; }
				$events[] = array( 'timestamp'=>absint($entry['timestamp'] ?? 0), 'reference'=>$reference, 'type'=>'Status', 'detail'=>sprintf('%s → %s', (string)($entry['from'] ?? 'New') ?: 'New', (string)($entry['to'] ?? '')), 'source'=>(string)($entry['source'] ?? ''), 'note'=>(string)($entry['note'] ?? '') );
			}
			$payment = $this->payments->summary( $booking->ID );
			foreach ( $payment['history'] as $entry ) {
				if ( ! is_array( $entry ) ) { continue; }
				$events[] = array( 'timestamp'=>absint($entry['timestamp'] ?? 0), 'reference'=>$reference, 'type'=>'Payment', 'detail'=>($entry['currency'] ?? 'PHP') . ' ' . number_format_i18n((float)($entry['amount'] ?? 0),2) . ' · ' . ($entry['method'] ?? 'manual'), 'source'=>(string)($entry['source'] ?? ''), 'note'=>(string)($entry['note'] ?? '') );
			}
		}
		usort( $events, static function($a,$b){ return $b['timestamp'] <=> $a['timestamp']; } );
		$events = array_slice( $events, 0, 200 );
		?>
		<div class="wbam-section-heading"><div><h2><?php esc_html_e( 'Activity', 'jmdl-web-booking-availability-manager' ); ?></h2><p><?php esc_html_e( 'Auditable Booking status and payment changes. Latest activity is shown first.', 'jmdl-web-booking-availability-manager' ); ?></p></div></div>
		<div class="wbam-table-scroll"><table class="widefat striped wbam-catalog-table"><thead><tr><th>Date</th><th>Reference</th><th>Action</th><th>Details</th><th>Source</th><th>Note</th></tr></thead><tbody>
		<?php if ( ! $events ) : ?><tr><td colspan="6" class="wbam-empty-row"><?php esc_html_e( 'No workflow activity has been recorded yet.', 'jmdl-web-booking-availability-manager' ); ?></td></tr><?php else : foreach ( $events as $event ) : ?>
		<tr><td><?php echo esc_html( $event['timestamp'] ? wp_date( 'M j, Y H:i', $event['timestamp'] ) : '—' ); ?></td><td><strong><?php echo esc_html($event['reference']); ?></strong></td><td><?php echo esc_html($event['type']); ?></td><td><?php echo esc_html($event['detail']); ?></td><td><?php echo esc_html($event['source']); ?></td><td><?php echo esc_html($event['note'] ?: '—'); ?></td></tr>
		<?php endforeach; endif; ?></tbody></table></div>
		<?php
	}


	/** Render the Core Booking Calendar. */
	private function render_calendar(): void {
		$events = array();
		foreach ( $this->get_bookings() as $booking ) {
			$start = absint( get_post_meta( $booking->ID, '_wbam_booking_start_ts', true ) );
			$end   = absint( get_post_meta( $booking->ID, '_wbam_booking_end_ts', true ) );
			if ( ! $start || ! $end ) { continue; }
			$status = Workflow::normalize( (string) get_post_meta( $booking->ID, '_wbam_booking_status', true ) );
			$events[] = array(
				'id'          => $booking->ID,
				'reference'   => (string) get_post_meta( $booking->ID, '_wbam_reference', true ),
				'start'       => $start * 1000,
				'end'         => $end * 1000,
				'status'      => $status,
				'statusLabel' => BookingPostTypes::status_labels()[ $status ] ?? $status,
				'locationId'  => absint( get_post_meta( $booking->ID, '_wbam_booking_location_id', true ) ),
				'itemId'      => absint( get_post_meta( $booking->ID, '_wbam_booking_item_id', true ) ),
				'location'    => get_the_title( absint( get_post_meta( $booking->ID, '_wbam_booking_location_id', true ) ) ) ?: '—',
				'item'        => get_the_title( absint( get_post_meta( $booking->ID, '_wbam_booking_item_id', true ) ) ) ?: '—',
				'view'        => $this->booking_view_data( $booking->ID ),
			);
		}
		?>
		<div class="wbam-section-heading wbam-calendar-heading">
			<div><h2><?php esc_html_e( 'Booking Calendar', 'jmdl-web-booking-availability-manager' ); ?></h2><p><?php esc_html_e( 'View bookings by date, Venue / Court, Bookable Item, and status. Cancelled bookings are hidden by default.', 'jmdl-web-booking-availability-manager' ); ?></p></div>
			<a class="button button-primary" href="<?php echo esc_url( $this->url( array( 'tab' => 'create' ) ) ); ?>"><?php esc_html_e( 'Create Booking', 'jmdl-web-booking-availability-manager' ); ?></a>
		</div>
		<div class="wbam-admin-calendar" data-wbam-admin-calendar data-events="<?php echo esc_attr( wp_json_encode( $events ) ); ?>">
			<div class="wbam-admin-calendar__toolbar">
				<div class="wbam-calendar-nav"><button type="button" class="button" data-cal-prev aria-label="<?php esc_attr_e( 'Previous', 'jmdl-web-booking-availability-manager' ); ?>">‹</button><button type="button" class="button" data-cal-today><?php esc_html_e( 'Today', 'jmdl-web-booking-availability-manager' ); ?></button><button type="button" class="button" data-cal-next aria-label="<?php esc_attr_e( 'Next', 'jmdl-web-booking-availability-manager' ); ?>">›</button></div>
				<h3 data-cal-title></h3>
				<div class="wbam-calendar-view-switch" role="group" aria-label="<?php esc_attr_e( 'Calendar view', 'jmdl-web-booking-availability-manager' ); ?>"><button type="button" class="button is-active" data-cal-view="month"><?php esc_html_e( 'Month', 'jmdl-web-booking-availability-manager' ); ?></button><button type="button" class="button" data-cal-view="week"><?php esc_html_e( 'Week', 'jmdl-web-booking-availability-manager' ); ?></button><button type="button" class="button" data-cal-view="day"><?php esc_html_e( 'Day', 'jmdl-web-booking-availability-manager' ); ?></button></div>
			</div>
			<div class="wbam-admin-calendar__filters">
				<label><span><?php esc_html_e( 'Venue / Court', 'jmdl-web-booking-availability-manager' ); ?></span><select data-cal-location><option value="0"><?php esc_html_e( 'All venues / courts', 'jmdl-web-booking-availability-manager' ); ?></option><?php foreach ( $this->catalog_posts( CatalogPostTypes::LOCATION ) as $location ) : ?><option value="<?php echo esc_attr( (string) $location->ID ); ?>"><?php echo esc_html( $location->post_title ); ?></option><?php endforeach; ?></select></label>
				<label><span><?php esc_html_e( 'Bookable Item', 'jmdl-web-booking-availability-manager' ); ?></span><select data-cal-item><option value="0"><?php esc_html_e( 'All bookable items', 'jmdl-web-booking-availability-manager' ); ?></option><?php foreach ( $this->catalog_posts( CatalogPostTypes::ITEM ) as $item ) : ?><option value="<?php echo esc_attr( (string) $item->ID ); ?>"><?php echo esc_html( $item->post_title ); ?></option><?php endforeach; ?></select></label>
				<label><span><?php esc_html_e( 'Status', 'jmdl-web-booking-availability-manager' ); ?></span><select data-cal-status><option value="default"><?php esc_html_e( 'All active statuses', 'jmdl-web-booking-availability-manager' ); ?></option><option value="all"><?php esc_html_e( 'All including Cancelled', 'jmdl-web-booking-availability-manager' ); ?></option><?php foreach ( Workflow::filter_labels() as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
			</div>
			<?php
			$calendar_status_counts = array();
			foreach ( $events as $event ) {
				$event_status = isset( $event['status'] ) ? (string) $event['status'] : '';
				if ( '' !== $event_status ) {
					$calendar_status_counts[ $event_status ] = isset( $calendar_status_counts[ $event_status ] ) ? $calendar_status_counts[ $event_status ] + 1 : 1;
				}
			}
			?>
			<div class="wbam-calendar-legend"><?php foreach ( Workflow::filter_labels() as $key => $label ) : ?><?php if ( empty( $calendar_status_counts[ $key ] ) ) { continue; } ?><span><i class="wbam-cal-dot wbam-cal-status-<?php echo esc_attr( $key ); ?>"></i><?php echo esc_html( $label ); ?></span><?php endforeach; ?></div>
			<div class="wbam-admin-calendar__canvas" data-cal-canvas></div>
		</div>
		<?php $this->render_booking_view_modal(); ?>
		<?php
	}

	/** Render the shared booking View modal. */
	private function render_booking_view_modal(): void {
		?>
		<div class="wbam-booking-view-modal" data-wbam-booking-modal hidden aria-hidden="true">
			<div class="wbam-booking-view-modal__backdrop" data-wbam-booking-close></div>
			<div class="wbam-booking-view-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="wbam-booking-view-title">
				<div class="wbam-booking-view-modal__header"><div><span class="wbam-booking-view-modal__eyebrow"><?php esc_html_e( 'Booking details', 'jmdl-web-booking-availability-manager' ); ?></span><h2 id="wbam-booking-view-title" data-wbam-view-reference>—</h2></div><div class="wbam-booking-view-modal__header-actions"><span class="wbam-booking-payment-status-badge" data-wbam-payment-status-badge hidden></span><button type="button" class="wbam-booking-view-modal__close" data-wbam-booking-close aria-label="<?php esc_attr_e( 'Close', 'jmdl-web-booking-availability-manager' ); ?>">&times;</button></div></div>
				<div class="wbam-booking-view-modal__body" data-wbam-booking-modal-body></div>
				<div class="wbam-booking-view-modal__footer"><button type="button" class="button" data-wbam-booking-close><?php esc_html_e( 'Close', 'jmdl-web-booking-availability-manager' ); ?></button></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a future Booking tab.
	 */
	private function render_placeholder( string $tab ): void {
		?>
		<div class="wbam-empty-state">
			<span class="dashicons dashicons-hammer"></span>
			<h2><?php echo esc_html( isset( $this->tabs[ $tab ] ) ? $this->tabs[ $tab ] : __( 'Booking module', 'jmdl-web-booking-availability-manager' ) ); ?></h2>
			<p><?php esc_html_e( 'All Bookings and Create Booking are available in Core. This page remains registered for a later booking-management step.', 'jmdl-web-booking-availability-manager' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Render standard notices.
	 */
	private function render_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$notice = isset( $_GET['wbam_notice'] ) ? sanitize_key( wp_unslash( $_GET['wbam_notice'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		$error  = isset( $_GET['wbam_error'] ) ? sanitize_key( wp_unslash( $_GET['wbam_error'] ) ) : '';

		if ( 'booking_saved' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Booking saved. Its Resource reservation is active according to the selected status.', 'jmdl-web-booking-availability-manager' ) . '</p></div>';
		} elseif ( 'payment_recorded' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Payment recorded and the Booking workflow updated.', 'jmdl-web-booking-availability-manager' ) . '</p></div>';
		} elseif ( 'status_changed' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Booking status updated.', 'jmdl-web-booking-availability-manager' ) . '</p></div>';
		} elseif ( 'booking_deleted' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Booking deleted and its Resource reservation released.', 'jmdl-web-booking-availability-manager' ) . '</p></div>';
		}

		if ( ! $error ) {
			return;
		}

		$messages = array(
			'invalid_booking'          => __( 'The selected Booking is invalid.', 'jmdl-web-booking-availability-manager' ),
			'item_required'            => __( 'Please select a valid Bookable Item.', 'jmdl-web-booking-availability-manager' ),
			'resource_required'        => __( 'Please select a valid Resource.', 'jmdl-web-booking-availability-manager' ),
			'availability_failed'      => __( 'The Booking was not saved because the requested period is unavailable.', 'jmdl-web-booking-availability-manager' ),
			'service_inventory_failed' => __( 'The Booking was not saved because a Service or Add-on does not have enough remaining inventory.', 'jmdl-web-booking-availability-manager' ),
			'invalid_service_request'  => __( 'A selected Service, assignment, or quantity is invalid and cannot be overridden.', 'jmdl-web-booking-availability-manager' ),
			'override_reason_required' => __( 'Enter an override reason before saving an unavailable period.', 'jmdl-web-booking-availability-manager' ),
			'invalid_request'          => __( 'The selected date, Catalog relationship, or Resource option is invalid and cannot be overridden.', 'jmdl-web-booking-availability-manager' ),
			'runtime_save_error'       => __( 'WBAM stopped a Booking save error before WordPress displayed a critical-error page.', 'jmdl-web-booking-availability-manager' ),
			'invalid_status_transition' => __( 'That Booking status change is not allowed by the workflow.', 'jmdl-web-booking-availability-manager' ),
			'payment_failed'          => __( 'The payment could not be recorded.', 'jmdl-web-booking-availability-manager' ),
			'payment_required_for_status' => __( 'Paid and Partial Payment statuses must be created by recording a payment. Use the Payment panel below the status field.', 'jmdl-web-booking-availability-manager' ),
			'delete_failed'            => __( 'WordPress could not delete the Booking.', 'jmdl-web-booking-availability-manager' ),
		);

		echo '<div class="notice notice-error"><p><strong>' . esc_html( isset( $messages[ $error ] ) ? $messages[ $error ] : __( 'An unexpected Booking error occurred.', 'jmdl-web-booking-availability-manager' ) ) . '</strong></p></div>';
	}

	/**
	 * Store an attempted form and result.
	 */
	private function store_attempt( array $values, array $result ): void {
		set_transient(
			'wbam_booking_attempt_' . get_current_user_id(),
			array(
				'values' => $values,
				'result' => $result,
			),
			10 * MINUTE_IN_SECONDS
		);
	}

	/**
	 * Redirect back to the Booking form/list with an error.
	 */
	private function redirect_error( string $error, int $booking_id = 0 ): void {
		$args = array(
			'tab'        => $booking_id ? 'create' : 'create',
			'wbam_error' => $error,
		);

		if ( $booking_id ) {
			$args['booking_action'] = 'edit';
			$args['booking_id']     = $booking_id;
		}

		wp_safe_redirect( $this->url( $args ) );
		exit;
	}

	/**
	 * Build one Booking URL.
	 */
	private function url( array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => 'wbam-bookings',
					'tab'  => 'all',
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Active Booking records.
	 *
	 * @return WP_Post[]
	 */
	private function get_bookings( array $filters = array() ): array {
		$bookings = get_posts(
			array(
				'post_type'      => BookingPostTypes::BOOKING,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);

		if ( $filters ) {
			$bookings = array_values( array_filter( $bookings, function ( WP_Post $booking ) use ( $filters ): bool {
				if ( 'upcoming' === $filters['status'] ) {
					$upcoming_start = absint( get_post_meta( $booking->ID, '_wbam_booking_start_ts', true ) );
					$upcoming_status = Workflow::normalize( (string) get_post_meta( $booking->ID, '_wbam_booking_status', true ) );
					if ( ! $upcoming_start || $upcoming_start < current_time( 'timestamp' ) || 'cancelled' === $upcoming_status ) return false;
				} elseif ( ! empty( $filters['status'] ) && Workflow::normalize( (string) get_post_meta( $booking->ID, '_wbam_booking_status', true ) ) !== $filters['status'] ) return false;
				if ( ! empty( $filters['location_id'] ) && absint( get_post_meta( $booking->ID, '_wbam_booking_location_id', true ) ) !== absint( $filters['location_id'] ) ) return false;
				if ( ! empty( $filters['item_id'] ) && absint( get_post_meta( $booking->ID, '_wbam_booking_item_id', true ) ) !== absint( $filters['item_id'] ) ) return false;

				$start_ts = absint( get_post_meta( $booking->ID, '_wbam_booking_start_ts', true ) );
				$booking_date = $start_ts ? wp_date( 'Y-m-d', $start_ts ) : (string) get_post_meta( $booking->ID, '_wbam_booking_date', true );
				if ( ! empty( $filters['date_from'] ) && $booking_date && $booking_date < $filters['date_from'] ) return false;
				if ( ! empty( $filters['date_to'] ) && $booking_date && $booking_date > $filters['date_to'] ) return false;

				$created_ts = $this->booking_created_ts( $booking->ID );
				$created_date = $created_ts ? wp_date( 'Y-m-d', $created_ts ) : '';
				if ( ! empty( $filters['created_from'] ) && $created_date && $created_date < $filters['created_from'] ) return false;
				if ( ! empty( $filters['created_to'] ) && $created_date && $created_date > $filters['created_to'] ) return false;

				if ( ! empty( $filters['search'] ) ) {
					$haystack = implode( ' ', array( (string) get_post_meta( $booking->ID, '_wbam_reference', true ), (string) get_post_meta( $booking->ID, '_wbam_customer_name', true ), (string) get_post_meta( $booking->ID, '_wbam_customer_email', true ) ) );
					if ( false === stripos( $haystack, $filters['search'] ) ) return false;
				}
				return true;
			} ) );
		}

		$sort = ! empty( $filters['sort'] ) ? $filters['sort'] : 'created';
		$order = ! empty( $filters['order'] ) ? $filters['order'] : 'DESC';
		usort( $bookings, function ( WP_Post $a, WP_Post $b ) use ( $sort, $order ): int {
			if ( 'reference' === $sort ) {
				$av = (string) get_post_meta( $a->ID, '_wbam_reference', true );
				$bv = (string) get_post_meta( $b->ID, '_wbam_reference', true );
				$cmp = strnatcasecmp( $av, $bv );
			} elseif ( 'booking_date' === $sort ) {
				$cmp = absint( get_post_meta( $a->ID, '_wbam_booking_start_ts', true ) ) <=> absint( get_post_meta( $b->ID, '_wbam_booking_start_ts', true ) );
			} else {
				$cmp = $this->booking_created_ts( $a->ID ) <=> $this->booking_created_ts( $b->ID );
			}

			// Keep the default newest-first list deterministic when two records share the same second.
			if ( 0 === $cmp ) {
				$cmp = $a->ID <=> $b->ID;
			}
			return 'ASC' === $order ? $cmp : -$cmp;
		} );
		return $bookings;
	}

	/** Return the immutable creation timestamp, with a timezone-safe WordPress post date fallback. */
	private function booking_created_ts( int $booking_id ): int {
		$created = absint( get_post_meta( $booking_id, '_wbam_booking_created_ts', true ) );
		if ( $created ) return $created;

		$post = get_post( $booking_id );
		if ( ! $post ) return 0;

		// get_post_time( 'U', false ) can reinterpret the local post_date through the
		// server timezone and then wp_date() applies the site offset again. Build the
		// legacy timestamp from WordPress' own local DateTime instead.
		$created_datetime = get_post_datetime( $post, 'date' );
		return $created_datetime ? $created_datetime->getTimestamp() : 0;
	}

	/** Human-readable Created Date for the booking list. */
	private function format_created_date( int $booking_id ): string {
		$created = $this->booking_created_ts( $booking_id );
		return $created ? wp_date( 'M. j, Y g:iA', $created ) : '—';
	}

	/** Read and sanitize All Bookings filters from the query string. */
	private function booking_filters(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing, filter, search, or notice parameter; no state is changed.
		return $this->sanitize_booking_filters( $_GET );
	}

	/** Sanitize booking filters from GET or AJAX POST input. */
	private function sanitize_booking_filters( array $source ): array {
		$status = isset( $source['booking_status'] ) ? sanitize_key( wp_unslash( $source['booking_status'] ) ) : '';
		$status = $status ? sanitize_key( $status ) : '';
		if ( $status && 'upcoming' !== $status ) {
			$status = Workflow::normalize( $status );
			if ( ! isset( BookingPostTypes::status_labels()[ $status ] ) ) $status = '';
		}
		$clean_date = static function ( $value ): string { $value = sanitize_text_field( wp_unslash( $value ) ); return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : ''; };
		$from = isset( $source['booking_date_from'] ) ? $clean_date( $source['booking_date_from'] ) : '';
		$to = isset( $source['booking_date_to'] ) ? $clean_date( $source['booking_date_to'] ) : '';
		$created_from = isset( $source['booking_created_from'] ) ? $clean_date( $source['booking_created_from'] ) : '';
		$created_to = isset( $source['booking_created_to'] ) ? $clean_date( $source['booking_created_to'] ) : '';
		if ( $from && $to && $from > $to ) { $tmp=$from; $from=$to; $to=$tmp; }
		if ( $created_from && $created_to && $created_from > $created_to ) { $tmp=$created_from; $created_from=$created_to; $created_to=$tmp; }
		$default_status = isset( $source['booking_status'] ) ? sanitize_key( wp_unslash( $source['booking_status'] ) ) : '';
		$default_sort = 'upcoming' === $default_status ? 'booking_date' : 'created';
		$sort = isset( $source['booking_sort'] ) ? sanitize_key( wp_unslash( $source['booking_sort'] ) ) : $default_sort;
		if ( ! in_array( $sort, array( 'created', 'reference', 'booking_date' ), true ) ) $sort = 'created';
		$default_order = 'upcoming' === $status ? 'ASC' : 'DESC';
		$order = isset( $source['booking_order'] ) ? strtoupper( sanitize_key( wp_unslash( $source['booking_order'] ) ) ) : $default_order;
		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) $order = 'DESC';
		return array(
			'search' => isset( $source['booking_search'] ) ? sanitize_text_field( wp_unslash( $source['booking_search'] ) ) : '',
			'status' => $status, 'location_id' => isset( $source['booking_location_id'] ) ? absint( $source['booking_location_id'] ) : 0,
			'item_id' => isset( $source['booking_item_id'] ) ? absint( $source['booking_item_id'] ) : 0,
			'date_from' => $from, 'date_to' => $to, 'created_from' => $created_from, 'created_to' => $created_to,
			'sort' => $sort, 'order' => $order,
			'per_page' => in_array( isset( $source['booking_per_page'] ) ? absint( $source['booking_per_page'] ) : 10, array(10,20,30,40,50,60,70,80,90,100), true ) ? ( isset( $source['booking_per_page'] ) ? absint( $source['booking_per_page'] ) : 10 ) : 10,
			'paged' => max( 1, isset( $source['booking_paged'] ) ? absint( $source['booking_paged'] ) : 1 ),
		);
	}

	/** Render compact AJAX pagination for the Booking list. */
	private function render_pagination_html( int $current, int $pages, int $total ): string {
		/* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
		if ( $pages <= 1 ) return '<span class="wbam-pagination-summary">' . esc_html( sprintf( _n( '%d booking', '%d bookings', $total, 'jmdl-web-booking-availability-manager' ), $total ) ) . '</span>';
		/* translators: 1: total bookings, 2: current page, 3: total pages. */
		$html = '<span class="wbam-pagination-summary">' . esc_html( sprintf( __( '%1$d bookings · Page %2$d of %3$d', 'jmdl-web-booking-availability-manager' ), $total, $current, $pages ) ) . '</span>';
		$html .= '<div class="wbam-pagination-buttons">';
		$html .= '<button type="button" class="button" data-wbam-page="' . esc_attr( (string) max( 1, $current - 1 ) ) . '"' . ( $current <= 1 ? ' disabled' : '' ) . '>&lsaquo;</button>';
		$start = max( 1, $current - 2 ); $end = min( $pages, $current + 2 );
		for ( $i=$start; $i<=$end; $i++ ) $html .= '<button type="button" class="button ' . ( $i === $current ? 'button-primary' : '' ) . '" data-wbam-page="' . esc_attr( (string) $i ) . '">' . esc_html( (string) $i ) . '</button>';
		$html .= '<button type="button" class="button" data-wbam-page="' . esc_attr( (string) min( $pages, $current + 1 ) ) . '"' . ( $current >= $pages ? ' disabled' : '' ) . '>&rsaquo;</button></div>';
		return $html;
	}

	/** Count one status while respecting all non-status filters. */
	private function status_count_for_filters( string $status, array $filters ): int {
		$count_filters = $filters;
		$count_filters['status'] = $status;
		return count( $this->get_bookings( $count_filters ) );
	}

	/** Human readable date-range filter label. */
	private function format_filter_date_range( string $from, string $to, string $empty_label = '' ): string {
		if ( ! $from && ! $to ) {
			return $empty_label ?: __( 'All booking dates', 'jmdl-web-booking-availability-manager' );
		}
		$from_ts = $from ? strtotime( $from . ' 00:00:00' ) : 0;
		$to_ts   = $to ? strtotime( $to . ' 00:00:00' ) : 0;
		if ( $from_ts && $to_ts ) {
			return wp_date( 'j F Y', $from_ts ) . ' - ' . wp_date( 'j F Y', $to_ts );
		}
		return $from_ts ? wp_date( 'j F Y', $from_ts ) : wp_date( 'j F Y', $to_ts );
	}

	/**
	 * Existing Booking values.
	 *
	 * @return array<string,mixed>
	 */
	private function booking_values( int $booking_id ): array {
		$resource_id = $this->resolve_booking_resource_id( $booking_id );
		$option_key  = (string) get_post_meta( $booking_id, '_wbam_booking_option_key', true );

		return array(
			'customer_name'             => (string) get_post_meta( $booking_id, '_wbam_customer_name', true ),
			'customer_email'            => (string) get_post_meta( $booking_id, '_wbam_customer_email', true ),
			'customer_phone'            => (string) get_post_meta( $booking_id, '_wbam_customer_phone', true ),
			'location_id'               => absint( get_post_meta( $booking_id, '_wbam_booking_location_id', true ) ),
			'item_id'                   => absint( get_post_meta( $booking_id, '_wbam_booking_item_id', true ) ),
			'resource_id'               => $resource_id,
			'resource_option'           => $resource_id && $option_key ? $resource_id . '|' . $option_key : '',
			'booking_date'              => (string) get_post_meta( $booking_id, '_wbam_booking_date', true ),
			'booking_start_time'        => (string) get_post_meta( $booking_id, '_wbam_booking_start_time', true ),
			'booking_duration'          => absint( get_post_meta( $booking_id, '_wbam_booking_duration', true ) ),
			'resource_quantity'         => max( 1, absint( get_post_meta( $booking_id, '_wbam_booking_resource_quantity', true ) ) ),
			'booking_status'            => Workflow::normalize( (string) get_post_meta( $booking_id, '_wbam_booking_status', true ) ),
			'booking_override'          => (bool) get_post_meta( $booking_id, '_wbam_booking_override', true ),
			'booking_override_reason'   => (string) get_post_meta( $booking_id, '_wbam_booking_override_reason', true ),
			'booking_services'          => $this->booking_service_values( $booking_id ),
		);
	}

	/**
	 * Render one Catalog select.
	 */
	private function render_select( string $name, string $post_type, int $selected, string $empty_label, bool $required = false ): void {
		?>
		<select id="<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" <?php echo $required ? 'required' : ''; ?>>
			<option value="0"><?php echo esc_html( $empty_label ); ?></option>
			<?php foreach ( $this->catalog_posts( $post_type ) as $post ) : ?>
				<option value="<?php echo esc_attr( (string) $post->ID ); ?>" <?php selected( $selected, $post->ID ); ?>><?php echo esc_html( $post->post_title ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Divisible Resource options.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function resource_options(): array {
		$groups = array();

		foreach ( $this->catalog_posts( CatalogPostTypes::RESOURCE ) as $resource ) {
			$options = get_post_meta( $resource->ID, '_wbam_resource_options', true );

			if ( ! is_array( $options ) || ! $options ) {
				continue;
			}

			$clean = array();

			foreach ( $options as $option ) {
				$key  = isset( $option['key'] ) ? sanitize_title( (string) $option['key'] ) : '';
				$name = isset( $option['name'] ) ? sanitize_text_field( (string) $option['name'] ) : $key;

				if ( $key ) {
					$clean[] = array(
						'key'  => $key,
						'name' => $name,
					);
				}
			}

			if ( $clean ) {
				$groups[ $resource->ID ] = array(
					'title'   => $resource->post_title,
					'options' => $clean,
				);
			}
		}

		return $groups;
	}

	/**
	 * Active Catalog records.
	 *
	 * @return WP_Post[]
	 */
	private function catalog_posts( string $post_type ): array {
		return get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}


	/**
	 * Parse submitted Service/Add-on rows.
	 *
	 * @param mixed $raw Submitted rows.
	 *
	 * @return array<int,array<string,int>>
	 */
	private function parse_service_submission( $raw ): array {
		$raw = is_array( $raw ) ? wp_unslash( $raw ) : array();
		$selected = array();

		// Admin booking rows always include service_id, but an unchecked checkbox is
		// omitted by the browser. Only explicitly checked rows may become booking
		// services; this prevents default quantities from selecting every add-on.
		foreach ( $raw as $key => $row ) {
			if ( ! is_array( $row ) || empty( $row['selected'] ) ) {
				continue;
			}

			$selected[ $key ] = $row;
		}

		return $this->inventory_checker->normalize_services( $selected );
	}

	/**
	 * Render Service/Add-on selection rows.
	 *
	 * @param array<int,array<string,int>> $selected Selected values.
	 * @param int                          $item_id  Current Bookable Item.
	 */
	private function render_service_fields( array $selected, int $item_id ): void {
		$selected_map = array();

		foreach ( $selected as $line ) {
			if ( is_array( $line ) && ! empty( $line['service_id'] ) ) {
				$selected_map[ absint( $line['service_id'] ) ] = max( 1, absint( isset( $line['quantity'] ) ? $line['quantity'] : 1 ) );
			}
		}

		$services = $this->catalog_posts( CatalogPostTypes::SERVICE );

		if ( ! $services ) {
			echo '<p class="description">' . esc_html__( 'No active Services or Add-ons exist yet.', 'jmdl-web-booking-availability-manager' ) . '</p>';
			return;
		}
		?>
		<div class="wbam-table-scroll">
			<table class="widefat striped wbam-service-selection-table" data-wbam-service-table>
				<thead>
					<tr>
						<th><?php esc_html_e( 'Use', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Service or Add-on', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Quantity', 'jmdl-web-booking-availability-manager' ); ?></th>
						<th><?php esc_html_e( 'Price each', 'jmdl-web-booking-availability-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $services as $service ) : ?>
						<?php
						$assigned_items = $this->id_list( $service->ID, '_wbam_item_ids' );
						$rules          = $this->service_rule_payload( $service->ID );
						$current_rule   = $this->service_quantity_rule( $service->ID, $item_id );
						$is_assigned    = $item_id && in_array( $item_id, $assigned_items, true );
						$is_selected    = isset( $selected_map[ $service->ID ] );
						$quantity       = $is_selected ? $selected_map[ $service->ID ] : '';
						$mode           = (string) get_post_meta( $service->ID, '_wbam_inventory_mode', true );
						?>
						<tr
							data-wbam-service-row
							data-service-id="<?php echo esc_attr( (string) $service->ID ); ?>"
							data-item-ids="<?php echo esc_attr( implode( ',', $assigned_items ) ); ?>"
							data-rules="<?php echo esc_attr( wp_json_encode( $rules ) ); ?>"
							<?php echo $item_id && ! $is_assigned ? 'hidden' : ''; ?>
						>
							<td>
								<input type="hidden" name="booking_services[<?php echo esc_attr( (string) $service->ID ); ?>][service_id]" value="<?php echo esc_attr( (string) $service->ID ); ?>">
								<input type="checkbox" data-wbam-service-use name="booking_services[<?php echo esc_attr( (string) $service->ID ); ?>][selected]" value="1" <?php checked( $is_selected ); ?> <?php disabled( $item_id && ! $is_assigned ); ?>>
							</td>
							<td>
								<strong><?php echo esc_html( $service->post_title ); ?></strong>
							</td>
							<td>
								<input
									type="number"
									data-wbam-service-quantity
									data-rule-max="<?php echo esc_attr( (string) absint( $current_rule['max'] ) ); ?>"
									min="<?php echo esc_attr( (string) max( 1, $current_rule['min'] ?: $current_rule['step'] ) ); ?>"
									<?php echo $current_rule['max'] > 0 ? 'max="' . esc_attr( (string) $current_rule['max'] ) . '"' : ''; ?>
									step="<?php echo esc_attr( (string) max( 1, $current_rule['step'] ) ); ?>"
									name="booking_services[<?php echo esc_attr( (string) $service->ID ); ?>][quantity]"
									value="<?php echo esc_attr( (string) $quantity ); ?>"
									<?php disabled( ! $is_selected ); ?>
								>
								<small class="wbam-service-quantity-message" data-wbam-service-quantity-message hidden></small>
							</td>
							<td><?php echo esc_html( number_format_i18n( (float) get_post_meta( $service->ID, '_wbam_base_price', true ), 2 ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="description" data-wbam-no-services <?php echo $item_id ? 'hidden' : ''; ?>><?php esc_html_e( 'Select a Bookable Item to see its assigned Services and Add-ons.', 'jmdl-web-booking-availability-manager' ); ?></p>
		<?php
	}

	/**
	 * Get per-item/global quantity rules for a Service.
	 *
	 * @return array<string,int>
	 */
	private function service_quantity_rule( int $service_id, int $item_id ): array {
		$rule = array(
			'min'     => absint( get_post_meta( $service_id, '_wbam_min_quantity', true ) ),
			'max'     => absint( get_post_meta( $service_id, '_wbam_max_quantity', true ) ),
			'default' => absint( get_post_meta( $service_id, '_wbam_default_quantity', true ) ),
			'step'    => max( 1, absint( get_post_meta( $service_id, '_wbam_quantity_step', true ) ) ),
		);

		$item_rules = get_post_meta( $service_id, '_wbam_item_rules', true );

		if ( ! is_array( $item_rules ) ) {
			return $rule;
		}

		foreach ( $item_rules as $item_rule ) {
			if ( ! is_array( $item_rule ) || absint( isset( $item_rule['item_id'] ) ? $item_rule['item_id'] : 0 ) !== $item_id ) {
				continue;
			}

			foreach ( array( 'min', 'max', 'default', 'step' ) as $field ) {
				if ( isset( $item_rule[ $field ] ) && '' !== (string) $item_rule[ $field ] ) {
					$rule[ $field ] = 'step' === $field
						? max( 1, absint( $item_rule[ $field ] ) )
						: absint( $item_rule[ $field ] );
				}
			}
			break;
		}

		return $rule;
	}

	/**
	 * Quantity-rule payload used by the administrator JavaScript.
	 *
	 * @return array<string,mixed>
	 */
	private function service_rule_payload( int $service_id ): array {
		$payload = array(
			'global' => $this->service_quantity_rule( $service_id, 0 ),
			'items'  => array(),
		);
		$item_rules = get_post_meta( $service_id, '_wbam_item_rules', true );

		if ( is_array( $item_rules ) ) {
			foreach ( $item_rules as $item_rule ) {
				$item_id = is_array( $item_rule ) ? absint( isset( $item_rule['item_id'] ) ? $item_rule['item_id'] : 0 ) : 0;

				if ( $item_id ) {
					$payload['items'][ (string) $item_id ] = $this->service_quantity_rule( $service_id, $item_id );
				}
			}
		}

		return $payload;
	}

	/**
	 * Format quantity-rule text.
	 */
	private function format_service_rule( array $rule ): string {
		$parts = array(
			/* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
			sprintf( __( 'Min %d', 'jmdl-web-booking-availability-manager' ), absint( $rule['min'] ) ),
			$rule['max'] > 0
				/* translators: %d is the maximum allowed quantity. */
				? sprintf( __( 'Max %d', 'jmdl-web-booking-availability-manager' ), absint( $rule['max'] ) )
				: __( 'No set maximum', 'jmdl-web-booking-availability-manager' ),
			/* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
			sprintf( __( 'Step %d', 'jmdl-web-booking-availability-manager' ), max( 1, absint( $rule['step'] ) ) ),
		);

		return implode( ' · ', $parts );
	}

	/**
	 * Inventory-mode label.
	 */
	private function service_mode_label( string $mode ): string {
		$labels = array(
			'unlimited'  => __( 'Unlimited', 'jmdl-web-booking-availability-manager' ),
			'shared'     => __( 'Shared finite', 'jmdl-web-booking-availability-manager' ),
			'dedicated'  => __( 'Dedicated per item', 'jmdl-web-booking-availability-manager' ),
			'individual' => __( 'Individually tracked', 'jmdl-web-booking-availability-manager' ),
		);

		return isset( $labels[ $mode ] ) ? $labels[ $mode ] : $labels['unlimited'];
	}

	/**
	 * Convert saved Service reservations to editable form values.
	 *
	 * @return array<int,array<string,int>>
	 */
	private function booking_service_values( int $booking_id ): array {
		$lines  = get_post_meta( $booking_id, '_wbam_booking_services', true );
		$values = array();

		if ( ! is_array( $lines ) ) {
			return $values;
		}

		foreach ( $lines as $line ) {
			if ( ! is_array( $line ) || empty( $line['service_id'] ) ) {
				continue;
			}

			$values[] = array(
				'service_id' => absint( $line['service_id'] ),
				'quantity'   => max( 1, absint( isset( $line['quantity'] ) ? $line['quantity'] : 1 ) ),
			);
		}

		return $values;
	}

	/**
	 * Total saved Service/Add-on amount.
	 *
	 * @param array<int,array<string,mixed>> $reservations Reservation lines.
	 */
	private function service_total( array $reservations ): float {
		$total = 0.0;

		foreach ( $reservations as $line ) {
			if ( is_array( $line ) ) {
				$total += max( 0, (float) ( isset( $line['line_total'] ) ? $line['line_total'] : 0 ) );
			}
		}

		return $total;
	}

	/**
	 * Format saved Services for the Booking list.
	 */
	private function booking_service_parts( int $booking_id ): array {
		$lines = get_post_meta( $booking_id, '_wbam_booking_services', true );

		if ( ! is_array( $lines ) || ! $lines ) {
			return array();
		}

		$parts = array();
		$currency = (string) get_post_meta( $booking_id, '_wbam_booking_currency', true );
		$currency = $currency ?: 'PHP';

		foreach ( $lines as $line ) {
			if ( ! is_array( $line ) || empty( $line['service_id'] ) ) {
				continue;
			}

			$name = ! empty( $line['service_name'] )
				? (string) $line['service_name']
				: get_the_title( absint( $line['service_id'] ) );
			$quantity = max( 1, absint( isset( $line['quantity'] ) ? $line['quantity'] : 1 ) );
			$line_total = isset( $line['line_total'] ) ? max( 0, (float) $line['line_total'] ) : 0;
			$parts[] = $name . ' × ' . $quantity . ' — ' . $currency . ' ' . number_format_i18n( $line_total, 2 );
		}

		return $parts;
	}

	private function format_booking_services( int $booking_id ): string {
		$parts = $this->booking_service_parts( $booking_id );
		return $parts ? implode( ', ', $parts ) : '—';
	}

	private function render_booking_services_compact( int $booking_id ): void {
		$parts = $this->booking_service_parts( $booking_id );
		if ( ! $parts ) {
			echo '—';
			return;
		}

		echo '<span class="wbam-booking-services-compact">' . esc_html( $parts[0] );
		if ( count( $parts ) > 1 ) {
			$more = count( $parts ) - 1;
			$tooltip = implode( "\n", $parts );
			echo ' <span class="wbam-booking-services-more wbam-instant-tooltip" tabindex="0" aria-label="' . esc_attr( $tooltip ) . '" data-tooltip="' . esc_attr( $tooltip ) . '">+' . esc_html( (string) $more ) . ' ' . esc_html( _n( 'more', 'more', $more, 'jmdl-web-booking-availability-manager' ) ) . '</span>';
		}
		echo '</span>';
	}

	/**
	 * Latest Booking post ID by creation time.
	 */
	private function latest_booking_id(): int {
		$ids = get_posts( array( 'post_type' => BookingPostTypes::BOOKING, 'post_status' => 'publish', 'posts_per_page' => 1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'DESC' ) );
		return $ids ? absint( $ids[0] ) : 0;
	}

	/**
	 * Compact Booking data used by the View modal and admin notifications.
	 *
	 * @return array<string,mixed>
	 */
	private function booking_view_data( int $booking_id ): array {
		$status = Workflow::normalize( (string) get_post_meta( $booking_id, '_wbam_booking_status', true ) );
		$labels = BookingPostTypes::status_labels();
		$currency = (string) get_post_meta( $booking_id, '_wbam_booking_currency', true );
		$currency = $currency ?: 'PHP';
		$payment = $this->payments->summary( $booking_id );
		$location_id = absint( get_post_meta( $booking_id, '_wbam_booking_location_id', true ) );
		$item_id = absint( get_post_meta( $booking_id, '_wbam_booking_item_id', true ) );
		$resource_id = $this->resolve_booking_resource_id( $booking_id );
		$transitions = Workflow::transitions();
		$allowed_statuses = array();
		$transition_list = isset( $transitions[ $status ] ) ? $transitions[ $status ] : array( $status );
		// Quick View is action-oriented: revised_waiting_payment is system/edit-generated only,
		// while Partial Payment and Paid are completed by recording a real payment.
		foreach ( $transition_list as $allowed_status ) {
			if ( 'revised_waiting_payment' === $allowed_status && 'revised_waiting_payment' !== $status ) { continue; }
			if ( 'partial_payment' === $allowed_status && ! Workflow::partial_payments_enabled() && 'partial_payment' !== $status ) { continue; }
			if ( isset( $labels[ $allowed_status ] ) ) { $allowed_statuses[ $allowed_status ] = $labels[ $allowed_status ]; }
		}
		if ( 'revised_waiting_payment' === $status && isset( $labels['revised_waiting_payment'] ) ) {
			$allowed_statuses = array( 'revised_waiting_payment' => $labels['revised_waiting_payment'] ) + $allowed_statuses;
		}
		return array(
			'id' => $booking_id,
			'reference' => (string) get_post_meta( $booking_id, '_wbam_reference', true ),
			'customer' => (string) get_post_meta( $booking_id, '_wbam_customer_name', true ),
			'email' => (string) get_post_meta( $booking_id, '_wbam_customer_email', true ),
			'booked_by_admin' => $this->is_admin_created_booking( $booking_id ),
			'phone' => (string) get_post_meta( $booking_id, '_wbam_customer_phone', true ),
			'address' => (string) get_post_meta( $booking_id, '_wbam_customer_address', true ),
			'location' => $location_id ? get_the_title( $location_id ) : '—',
			'item' => $item_id ? get_the_title( $item_id ) : '—',
			'resource' => $resource_id ? get_the_title( $resource_id ) : '—',
			'option' => (string) get_post_meta( $booking_id, '_wbam_booking_option_key', true ),
			'services' => $this->format_booking_services( $booking_id ),
			'service_lines' => $this->booking_service_parts( $booking_id ),
			'period' => $this->format_booking_period( $booking_id ),
			'duration' => $this->format_duration_label( absint( get_post_meta( $booking_id, '_wbam_booking_duration', true ) ) ),
			'base' => $currency . ' ' . number_format_i18n( (float) get_post_meta( $booking_id, '_wbam_booking_price_base_total', true ), 2 ),
			'service_total' => $currency . ' ' . number_format_i18n( (float) get_post_meta( $booking_id, '_wbam_booking_service_total', true ), 2 ),
			'total' => $currency . ' ' . number_format_i18n( (float) get_post_meta( $booking_id, '_wbam_booking_price_grand_total', true ), 2 ),
			'status' => isset( $labels[ $status ] ) ? $labels[ $status ] : $status,
			'status_key' => $status,
			'status_locked' => 'completed' === $status,
			'status_options' => $allowed_statuses,
			'payment' => ucfirst( (string) $payment['status'] ) . ' · Paid ' . $currency . ' ' . number_format_i18n( (float) $payment['paid'], 2 ) . ( (float) $payment['balance'] > 0 ? ' · Balance ' . $currency . ' ' . number_format_i18n( (float) $payment['balance'], 2 ) : '' ),
			'payment_status_key' => (string) $payment['status'],
			'payment_paid_value' => (float) $payment['paid'],
			'payment_balance_value' => (float) $payment['balance'],
			'payment_currency' => $currency,
			'can_record_payment' => \WBAM\Bookings\PaymentManager::offline_payments_enabled() && (float) $payment['balance'] > 0 && ! in_array( $status, array( 'cancelled', 'completed' ), true ),
			'partial_payments_enabled' => Workflow::partial_payments_enabled(),
			'payment_methods' => \WBAM\Bookings\PaymentManager::enabled_method_labels(),
			'notes' => (string) get_post_meta( $booking_id, '_wbam_booking_notes', true ),
			'edit_url' => $this->url( array( 'tab' => 'create', 'booking_action' => 'edit', 'booking_id' => $booking_id ) ),
		);
	}

	/** Whether a Booking originated from the administrator booking form. */
	private function is_admin_created_booking( int $booking_id ): bool {
		$source = sanitize_key( (string) get_post_meta( $booking_id, '_wbam_booking_conversion_source', true ) );
		if ( 'admin' === $source ) {
			return true;
		}
		// Compatibility for administrator-created bookings from older Core builds.
		return absint( get_post_meta( $booking_id, '_wbam_booking_created_by', true ) ) > 0;
	}

	/**
	 * Get integer-list metadata.
	 *
	 * @return int[]
	 */
	private function id_list( int $post_id, string $key ): array {
		$value = get_post_meta( $post_id, $key, true );
		return is_array( $value ) ? array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) ) : array();
	}


	/** Resolve the stored or safely inferred Core Resource for a booking. */
	private function resolve_booking_resource_id( int $booking_id ): int {
		$resource_id = absint( get_post_meta( $booking_id, '_wbam_booking_resource_id', true ) );
		if ( $resource_id ) {
			return $resource_id;
		}
		$item_id = absint( get_post_meta( $booking_id, '_wbam_booking_item_id', true ) );
		if ( ! $item_id ) {
			return 0;
		}
		$resource_ids = $this->id_list( $item_id, '_wbam_resource_ids' );
		return 1 === count( $resource_ids ) ? absint( $resource_ids[0] ) : 0;
	}

	/**
	 * Format a Booking period in the WordPress timezone.
	 */
	private function format_booking_period( int $booking_id ): string {
		$start = absint( get_post_meta( $booking_id, '_wbam_booking_start_ts', true ) );
		$end   = absint( get_post_meta( $booking_id, '_wbam_booking_end_ts', true ) );

		if ( ! $start || ! $end ) {
			return '—';
		}

		return wp_date( 'M. j, Y g:iA', $start ) . ' - ' . wp_date( 'M. j, Y g:iA', $end );
	}

	/**
	 * Capability guard.
	 */
	private function guard(): void {
		if ( ! current_user_can( Activator::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to manage WBAM Bookings.', 'jmdl-web-booking-availability-manager' ) );
		}
	}
}
