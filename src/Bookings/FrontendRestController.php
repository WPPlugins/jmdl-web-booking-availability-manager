<?php

namespace WBAM\Bookings;

use WBAM\Availability\Engine;
use WBAM\Pricing\Calculator;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Public frontend booking endpoint.
 *
 * Core does not create temporary holds. The final submission performs one
 * last availability check while a short per-slot mutex is held, so the first
 * successful submit wins and competing submits receive an unavailable notice.
 */
final class FrontendRestController {

	/** @var Engine */
	private $engine;

	/** @var Calculator */
	private $pricing;

	/** @var Creator */
	private $creator;

	public function __construct( Engine $engine, Calculator $pricing, Creator $creator ) {
		$this->engine  = $engine;
		$this->pricing = $pricing;
		$this->creator = $creator;
	}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			'wbam/v1',
			'/bookings/frontend',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_booking' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public function create_booking( WP_REST_Request $request ): WP_REST_Response {
		$customer   = $request->get_param( 'customer' );
		$customer   = is_array( $customer ) ? $customer : array();
		$agreements = $request->get_param( 'agreements' );
		$agreements = is_array( $agreements ) ? $agreements : array();

		if ( empty( $agreements['terms'] ) || empty( $agreements['privacy'] ) ) {
			return $this->response(
				array(
					'success' => false,
					'code'    => 'agreements_required',
					'message' => __( 'Terms and privacy agreements must be accepted before the Booking can be created.', 'jmdl-web-booking-availability-manager' ),
				),
				422
			);
		}

		$booking_request = array(
			'location_id'              => absint( $request->get_param( 'location_id' ) ),
			'item_id'                  => absint( $request->get_param( 'item_id' ) ),
			'resource_id'              => 0,
			'option_key'               => '',
			'resource_quantity'        => 1,
			'date'                     => sanitize_text_field( (string) $request->get_param( 'date' ) ),
			'start_time'               => sanitize_text_field( (string) $request->get_param( 'start_time' ) ),
			'duration'                 => max( 1, absint( $request->get_param( 'duration' ) ) ),
			'services'                 => $this->sanitize_services( $request->get_param( 'services' ) ),
			'reservation_required'     => true,
			'include_conflict_details' => false,
			'admin_override'           => false,
			'exclude_hold_id'          => 0,
		);

		$lock_key = $this->lock_key( $booking_request );
		$locked   = $this->acquire_lock( $lock_key );

		if ( is_wp_error( $locked ) ) {
			return $this->response(
				array(
					'success' => false,
					'code'    => 'booking_lock_timeout',
					'message' => $locked->get_error_message(),
				),
				409
			);
		}

		try {
			$availability = $this->engine->evaluate( $booking_request );

			if ( empty( $availability['available'] ) ) {
				return $this->response(
					array(
						'success'      => false,
						'code'         => isset( $availability['code'] ) ? sanitize_key( (string) $availability['code'] ) : 'booking_unavailable',
						'message'      => __( 'This time was just booked by another customer. Please choose another available time.', 'jmdl-web-booking-availability-manager' ),
						'availability' => array( 'available' => false, 'code' => isset( $availability['code'] ) ? sanitize_key( (string) $availability['code'] ) : 'booking_unavailable' ),
					),
					409
				);
			}

			$quote = $this->pricing->quote( $booking_request, $availability );
			$booking = $this->creator->create_from_hold(
				0,
				$availability,
				$customer,
				array(
					'notes'      => sanitize_textarea_field( (string) $request->get_param( 'notes' ) ),
					'agreements' => array(
						'terms'   => true,
						'privacy' => true,
					),
				),
				'frontend',
				is_array( $quote ) ? $quote : array()
			);

			if ( is_wp_error( $booking ) ) {
				$status = in_array( $booking->get_error_code(), array( 'customer_name_required', 'customer_email_required' ), true ) ? 422 : 409;
				return $this->response(
					array(
						'success' => false,
						'code'    => sanitize_key( $booking->get_error_code() ?: 'booking_create_failed' ),
						'message' => $booking->get_error_message(),
					),
					$status
				);
			}

			return $this->response(
				array(
					'success' => true,
					'code'    => 'booking_created',
					'message' => __( 'Booking created successfully.', 'jmdl-web-booking-availability-manager' ),
					'booking' => $booking,
				),
				201
			);
		} finally {
			$this->release_lock( $lock_key );
		}
	}

	/**
	 * @param mixed $services Raw REST services payload.
	 * @return array<int,array<string,int>>
	 */
	private function sanitize_services( $services ): array {
		if ( ! is_array( $services ) ) {
			return array();
		}

		$clean = array();
		foreach ( $services as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}
			$service_id = absint( isset( $line['service_id'] ) ? $line['service_id'] : 0 );
			$quantity   = absint( isset( $line['quantity'] ) ? $line['quantity'] : 0 );
			if ( $service_id && $quantity ) {
				$clean[] = array(
					'service_id' => $service_id,
					'quantity'   => $quantity,
				);
			}
		}
		return $clean;
	}

	private function lock_key( array $request ): string {
		$identity = implode(
			'|',
			array(
				(string) absint( $request['item_id'] ?? 0 ),
				sanitize_text_field( (string) ( $request['date'] ?? '' ) ),
				sanitize_text_field( (string) ( $request['start_time'] ?? '' ) ),
				(string) absint( $request['duration'] ?? 0 ),
			)
		);
		return '_wbam_submit_lock_' . md5( $identity );
	}

	/** @return true|WP_Error */
	private function acquire_lock( string $key ) {
		$now = time();
		if ( add_option( $key, $now, '', false ) ) {
			return true;
		}

		$created = absint( get_option( $key, 0 ) );
		if ( $created && ( $now - $created ) > 15 ) {
			delete_option( $key );
			if ( add_option( $key, $now, '', false ) ) {
				return true;
			}
		}

		return new WP_Error(
			'booking_lock_timeout',
			__( 'Another customer is completing this time slot. Please try again.', 'jmdl-web-booking-availability-manager' )
		);
	}

	private function release_lock( string $key ): void {
		delete_option( $key );
	}

	private function response( array $data, int $status ): WP_REST_Response {
		$response = new WP_REST_Response( $data, $status );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}
}
