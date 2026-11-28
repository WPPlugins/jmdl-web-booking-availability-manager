<?php

namespace WBAM\Availability;

use WBAM\Activator;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * REST access to the WBAM Availability Engine.
 */
final class RestController {

	/**
	 * Availability engine.
	 *
	 * @var Engine
	 */
	private $engine;

	public function __construct( Engine $engine ) {
		$this->engine = $engine;
	}

	/**
	 * Register REST route.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register /wp-json/wbam/v1/availability/check.
	 */
	public function register_routes(): void {
		register_rest_route(
			'wbam/v1',
			'/availability/check',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'check' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'location_id' => array(
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'item_id' => array(
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'date' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'start_time' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'duration' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'services' => array(
						'type'    => 'array',
						'default' => array(),
						'items'   => array(
							'type'       => 'object',
							'properties' => array(
								'service_id' => array( 'type' => 'integer' ),
								'quantity'   => array( 'type' => 'integer' ),
							),
						),
					),
				),
			)
		);


		register_rest_route(
			'wbam/v1',
			'/availability/dates',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'dates' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'location_id' => array( 'type' => 'integer', 'sanitize_callback' => 'absint' ),
					'item_id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ),
					'duration' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ),
					'services' => array( 'type' => 'array', 'default' => array() ),
					'start_date' => array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'days' => array( 'type' => 'integer', 'default' => 90, 'sanitize_callback' => 'absint' ),
				),
			)
		);

		register_rest_route(
			'wbam/v1',
			'/availability/durations',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'durations' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'location_id' => array(
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'item_id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'date' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'services' => array(
						'type'    => 'array',
						'default' => array(),
					),
				),
			)
		);

		register_rest_route(
			'wbam/v1',
			'/availability/slots',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'slots' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'location_id' => array(
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'item_id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'date' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'duration' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'services' => array(
						'type'    => 'array',
						'default' => array(),
					),
				),
			)
		);
	}

	/**
	 * Evaluate a REST request.
	 */
	public function check( WP_REST_Request $request ): WP_REST_Response {
		$data = array(
			'location_id'   => $request->get_param( 'location_id' ),
			'item_id'       => $request->get_param( 'item_id' ),
			'date'          => $request->get_param( 'date' ),
			'start_time'    => $request->get_param( 'start_time' ),
			'duration'      => $request->get_param( 'duration' ),
			'services'       => is_array( $request->get_param( 'services' ) ) ? $request->get_param( 'services' ) : array(),
			'reservation_required' => true,
			'include_conflict_details' => false,
			'admin_override'=> current_user_can( Activator::CAPABILITY ) && rest_sanitize_boolean( $request->get_param( 'admin_override' ) ),
		);

		return new WP_REST_Response( $this->public_check_result( $this->engine->evaluate( $data ) ), 200 );
	}


	/**
	 * Return booking dates that can accommodate the selected duration.
	 */
	public function dates( WP_REST_Request $request ): WP_REST_Response {
		$data = array(
			'location_id'       => $request->get_param( 'location_id' ),
			'item_id'           => $request->get_param( 'item_id' ),
			'duration'          => $request->get_param( 'duration' ),
			'services'          => is_array( $request->get_param( 'services' ) ) ? $request->get_param( 'services' ) : array(),
			'start_date'        => $request->get_param( 'start_date' ),
			'days'              => min( 120, max( 1, absint( $request->get_param( 'days' ) ?: 90 ) ) ),
		);

		try {
			return new WP_REST_Response( $this->public_dates_result( $this->engine->available_dates( $data ) ), 200 );
		} catch ( \Throwable $error ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'code'    => 'availability_dates_error',
					'message' => __( 'WBAM could not load available dates. Please review the selected Bookable Item availability settings.', 'jmdl-web-booking-availability-manager' ),
					'dates'   => array(),
				),
				500
			);
		}
	}

	/**
	 * Return only durations that have at least one complete available slot on the selected date.
	 */
	public function durations( WP_REST_Request $request ): WP_REST_Response {
		$item_id = absint( $request->get_param( 'item_id' ) );
		$date    = sanitize_text_field( (string) $request->get_param( 'date' ) );

		if ( ! $item_id || ! $date ) {
			return new WP_REST_Response( array( 'success' => true, 'durations' => array() ), 200 );
		}

		$minimum = max( 60, absint( get_post_meta( $item_id, '_wbam_item_min_duration_minutes', true ) ) ?: 60 );
		$maximum = absint( get_post_meta( $item_id, '_wbam_item_max_duration_minutes', true ) );
		if ( ! $maximum ) {
			// Zero means no item-specific ceiling. Let the availability engine decide
			// what actually fits inside the selected date's continuous schedule.
			$maximum = 24 * 60;
		}
		$maximum = max( $minimum, $maximum );
		$fixed_duration = ( $maximum === $minimum && absint( get_post_meta( $item_id, '_wbam_item_max_duration_minutes', true ) ) > 0 );

		$base = array(
			'location_id' => $request->get_param( 'location_id' ),
			'item_id'     => $item_id,
			'date'        => $date,
			'services'    => is_array( $request->get_param( 'services' ) ) ? $request->get_param( 'services' ) : array(),
		);

		$durations = array();
		$duration_step = get_post_meta( $item_id, '_wbam_item_increment_by_duration', true ) ? $minimum : 60;

		try {
			for ( $minutes = $minimum; $minutes <= $maximum; $minutes += $duration_step ) {
				$result = $this->engine->available_slots( array_merge( $base, array( 'duration' => $minutes ) ) );
				if ( empty( $result['slots'] ) ) {
					continue;
				}

				$hours = $minutes / 60;
				$durations[] = array(
					'value' => $minutes,
					'label' => 1 == $hours
						? __( '1 hour', 'jmdl-web-booking-availability-manager' )
						/* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
						: sprintf( __( '%s hours', 'jmdl-web-booking-availability-manager' ), number_format_i18n( $hours, 0 ) ),
				);
			}

			return new WP_REST_Response(
				array(
					'success'   => true,
					'durations' => $durations,
					'fixed_duration' => $fixed_duration,
				),
				200
			);
		} catch ( \Throwable $error ) {
			return new WP_REST_Response(
				array(
					'success'   => false,
					'code'      => 'availability_durations_error',
					'message'   => __( 'WBAM could not load available durations for this date.', 'jmdl-web-booking-availability-manager' ),
					'durations' => array(),
				),
				500
			);
		}
	}

	/**
	 * Return valid frontend start times for the selected date/context.
	 */
	public function slots( WP_REST_Request $request ): WP_REST_Response {
		$data = array(
			'location_id'       => $request->get_param( 'location_id' ),
			'item_id'           => $request->get_param( 'item_id' ),
			'date'              => $request->get_param( 'date' ),
			'duration'          => $request->get_param( 'duration' ),
			'services'          => is_array( $request->get_param( 'services' ) ) ? $request->get_param( 'services' ) : array(),
		);

		try {
			return new WP_REST_Response( $this->public_slots_result( $this->engine->available_slots( $data ) ), 200 );
		} catch ( \Throwable $error ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'code'    => 'availability_slots_error',
					'message' => __( 'WBAM could not load available times for this date.', 'jmdl-web-booking-availability-manager' ),
					'slots'   => array(),
				),
				500
			);
		}
	}


	/**
	 * Reduce an engine result to fields that are safe for an unauthenticated booking form.
	 * Private rule titles, blocked-date post titles, internal IDs, and diagnostic structures
	 * are intentionally omitted.
	 *
	 * @param array<string,mixed> $result Engine result.
	 * @return array<string,mixed>
	 */
	private function public_check_result( array $result ): array {
		$available = ! empty( $result['available'] );
		$code      = isset( $result['code'] ) ? sanitize_key( (string) $result['code'] ) : ( $available ? 'available' : 'unavailable' );
		$out = array(
			'available' => $available,
			'code'      => $code,
			'message'   => $available
				? __( 'The requested period is available.', 'jmdl-web-booking-availability-manager' )
				: __( 'The requested period is unavailable. Please choose another time.', 'jmdl-web-booking-availability-manager' ),
		);
		if ( isset( $result['service_inventory'] ) && is_array( $result['service_inventory'] ) ) {
			$out['service_inventory'] = $this->public_service_inventory( $result['service_inventory'] );
			if ( 'service_inventory_conflict' === $code ) {
				$out['message'] = __( 'One or more selected Services or Add-ons are no longer available for this time.', 'jmdl-web-booking-availability-manager' );
			}
		}
		return $out;
	}

	/** @param array<string,mixed> $inventory Inventory result. @return array<string,mixed> */
	private function public_service_inventory( array $inventory ): array {
		$rows = array();
		foreach ( isset( $inventory['inventory'] ) && is_array( $inventory['inventory'] ) ? $inventory['inventory'] : array() as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}
			$remaining = array_key_exists( 'remaining_quantity', $line ) && null !== $line['remaining_quantity'] ? max( 0, absint( $line['remaining_quantity'] ) ) : null;
			$rows[] = array(
				'service_id'         => absint( $line['service_id'] ?? 0 ),
				'remaining_quantity' => $remaining,
			);
		}
		return array(
			'available' => ! empty( $inventory['available'] ),
			'code'      => isset( $inventory['code'] ) ? sanitize_key( (string) $inventory['code'] ) : '',
			'inventory' => $rows,
		);
	}

	/** @param array<string,mixed> $result Dates result. @return array<string,mixed> */
	private function public_dates_result( array $result ): array {
		$calendar_days = array();
		foreach ( isset( $result['calendar_days'] ) && is_array( $result['calendar_days'] ) ? $result['calendar_days'] : array() as $day ) {
			if ( ! is_array( $day ) || empty( $day['value'] ) ) {
				continue;
			}
			$calendar_days[] = array(
				'value'           => sanitize_text_field( (string) $day['value'] ),
				'available'       => ! empty( $day['available'] ),
				'slot_count'      => absint( $day['slot_count'] ?? 0 ),
				'candidate_count' => absint( $day['candidate_count'] ?? 0 ),
				'occupied_pct'    => isset( $day['occupied_pct'] ) ? (float) $day['occupied_pct'] : 0,
				'block_reason'    => isset( $day['block_reason'] ) ? sanitize_text_field( (string) $day['block_reason'] ) : '',
				'block_time'      => isset( $day['block_time'] ) ? sanitize_text_field( (string) $day['block_time'] ) : '',
				'block_full_day'  => ! empty( $day['block_full_day'] ),
				'block_start_pct' => isset( $day['block_start_pct'] ) ? (float) $day['block_start_pct'] : 0,
				'block_end_pct'   => isset( $day['block_end_pct'] ) ? (float) $day['block_end_pct'] : 0,
				'block_size_pct'  => isset( $day['block_size_pct'] ) ? (float) $day['block_size_pct'] : 0,
				'discount_label'  => isset( $day['discount_label'] ) ? sanitize_text_field( (string) $day['discount_label'] ) : '',
			);
		}
		$dates = array();
		foreach ( isset( $result['dates'] ) && is_array( $result['dates'] ) ? $result['dates'] : array() as $date ) {
			if ( is_array( $date ) ) {
				$dates[] = array(
					'value'        => sanitize_text_field( (string) ( $date['value'] ?? '' ) ),
					'label'        => sanitize_text_field( (string) ( $date['label'] ?? '' ) ),
					'slot_count'   => absint( $date['slot_count'] ?? 0 ),
					'occupied_pct' => isset( $date['occupied_pct'] ) ? (float) $date['occupied_pct'] : 0,
				);
			}
		}
		$has_dates = ! empty( $dates );
		return array(
			'success'       => true,
			'code'          => $has_dates ? 'dates_available' : 'no_dates',
			'message'       => $has_dates ? __( 'Available booking dates loaded.', 'jmdl-web-booking-availability-manager' ) : __( 'No available dates were found for the selected booking.', 'jmdl-web-booking-availability-manager' ),
			'dates'         => $dates,
			'calendar_days' => $calendar_days,
			'diagnostic'    => array(
				'primary_code'    => isset( $result['diagnostic']['primary_code'] ) ? sanitize_key( (string) $result['diagnostic']['primary_code'] ) : '',
				'primary_message' => $has_dates ? '' : __( 'No available dates were found for the selected booking.', 'jmdl-web-booking-availability-manager' ),
			),
		);
	}

	/** @param array<string,mixed> $result Slots result. @return array<string,mixed> */
	private function public_slots_result( array $result ): array {
		$slots = array();
		foreach ( isset( $result['slots'] ) && is_array( $result['slots'] ) ? $result['slots'] : array() as $slot ) {
			if ( ! is_array( $slot ) ) {
				continue;
			}
			$slots[] = array(
				'value'       => sanitize_text_field( (string) ( $slot['value'] ?? '' ) ),
				'label'       => sanitize_text_field( (string) ( $slot['label'] ?? '' ) ),
				'end_label'   => sanitize_text_field( (string) ( $slot['end_label'] ?? '' ) ),
				'range_label' => sanitize_text_field( (string) ( $slot['range_label'] ?? '' ) ),
			);
		}
		return array(
			'success' => true,
			'code'    => $slots ? 'slots_available' : 'no_slots',
			'message' => $slots ? __( 'Available booking times loaded.', 'jmdl-web-booking-availability-manager' ) : __( 'No available times remain for this date and duration.', 'jmdl-web-booking-availability-manager' ),
			'slots'   => $slots,
		);
	}

}
