<?php

namespace WBAM\Bookings;

use DateTimeImmutable;
use WBAM\Catalog\PostTypes as CatalogPostTypes;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Checks permanent Bookings against exclusive,
 * divisible, quantity, and unlimited Resource modes.
 */
final class ConflictChecker {


	/**
	 * Check a normalized Availability Engine context.
	 *
	 * @param array<string,mixed> $context Normalized request context.
	 *
	 * @return array<string,mixed>
	 */
	public function check( array $context ): array {
		$resource_id = absint( isset( $context['resource_id'] ) ? $context['resource_id'] : 0 );

		if ( empty( $context['reservation_required'] ) ) {
			return $this->empty_result();
		}

		if (
			empty( $context['start'] ) ||
			empty( $context['end'] ) ||
			! $context['start'] instanceof DateTimeImmutable ||
			! $context['end'] instanceof DateTimeImmutable
		) {
			return $this->empty_result();
		}


		$item_id = absint( isset( $context['item_id'] ) ? $context['item_id'] : 0 );
		$buffer_minutes = $item_id ? absint( get_post_meta( $item_id, '_wbam_item_buffer_minutes', true ) ) : 0;
		$effective_start = $buffer_minutes > 0 ? $context['start']->modify( '-' . $buffer_minutes . ' minutes' ) : $context['start'];
		$effective_end   = $buffer_minutes > 0 ? $context['end']->modify( '+' . $buffer_minutes . ' minutes' ) : $context['end'];

		$max_item_bookings = $item_id ? absint( get_post_meta( $item_id, '_wbam_item_max_bookings_per_time', true ) ) : 0;
		if ( ! $max_item_bookings && $item_id ) { $max_item_bookings = absint( get_post_meta( $item_id, '_wbam_item_max_bookings', true ) ); }

		if ( $max_item_bookings > 0 ) {
			$item_booking_ids = get_posts(
				array(
					'post_type'      => PostTypes::BOOKING,
					'post_status'    => 'publish',
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'meta_query'     => array(
						'relation' => 'AND',
						array( 'key' => '_wbam_booking_item_id', 'value' => $item_id, 'compare' => '=', 'type' => 'NUMERIC' ),
						array( 'key' => '_wbam_booking_start_ts', 'value' => $effective_end->getTimestamp(), 'compare' => '<', 'type' => 'NUMERIC' ),
						array( 'key' => '_wbam_booking_end_ts', 'value' => $effective_start->getTimestamp(), 'compare' => '>', 'type' => 'NUMERIC' ),
					),
				)
			);

			$exclude_booking_id = absint( isset( $context['exclude_booking_id'] ) ? $context['exclude_booking_id'] : 0 );
			$item_booking_count = 0;

			foreach ( $item_booking_ids as $item_booking_id ) {
				$item_booking_id = absint( $item_booking_id );
				if ( ! $item_booking_id || $item_booking_id === $exclude_booking_id ) {
					continue;
				}
				if ( PostTypes::status_reserves( (string) get_post_meta( $item_booking_id, '_wbam_booking_status', true ) ) ) {
					$item_booking_count++;
				}
			}

			$item_hold_count = 0;

			if ( $item_booking_count + $item_hold_count >= $max_item_bookings ) {
				return array(
					'conflict' => true,
					'mode' => 'item_limit',
					'capacity' => $max_item_bookings,
					'reserved_quantity' => $item_booking_count + $item_hold_count,
					'requested_quantity' => 1,
					'remaining_quantity' => 0,
					'bookings' => array(),
					'holds' => array(),
				);
			}
		}

		if ( ! $resource_id ) {
			return array_merge( $this->empty_result(), array( 'mode' => 'item_limit' ) );
		}

		$mode = sanitize_key( (string) get_post_meta( $resource_id, '_wbam_resource_mode', true ) );
		if ( in_array( $mode, array( 'quantity_based', 'quantity-based', 'shared', 'capacity' ), true ) ) {
			$mode = 'quantity';
		}
		$mode = in_array( $mode, array( 'exclusive', 'divisible', 'quantity', 'unlimited' ), true ) ? $mode : 'exclusive';

		if ( 'unlimited' === $mode ) {
			return array_merge( $this->empty_result(), array( 'mode' => 'unlimited' ) );
		}

		// Query overlapping bookings first, then resolve their Resource. Older Core
		// bookings may pre-date automatic Resource persistence and therefore have no
		// _wbam_booking_resource_id. Those bookings can still safely participate in
		// conflicts when their Bookable Item currently has exactly one valid Resource.
		$booking_ids = get_posts(
			array(
				'post_type'      => PostTypes::BOOKING,
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'     => '_wbam_booking_start_ts',
						'value'   => $effective_end->getTimestamp(),
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
					array(
						'key'     => '_wbam_booking_end_ts',
						'value'   => $effective_start->getTimestamp(),
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$exclude_id         = absint( isset( $context['exclude_booking_id'] ) ? $context['exclude_booking_id'] : 0 );
		$request_segments   = isset( $context['segments'] ) && is_array( $context['segments'] )
			? array_values( array_unique( array_filter( array_map( 'sanitize_title', $context['segments'] ) ) ) )
			: array();
		$request_quantity   = max( 1, absint( isset( $context['resource_quantity'] ) ? $context['resource_quantity'] : 1 ) );
		$reserved_quantity  = 0;
		$conflicting        = array();
		$conflicting_holds  = array();

		foreach ( $booking_ids as $booking_id ) {
			$booking_id = absint( $booking_id );

			if ( ! $booking_id || $booking_id === $exclude_id ) {
				continue;
			}

			$status = (string) get_post_meta( $booking_id, '_wbam_booking_status', true );

			if ( ! PostTypes::status_reserves( $status ) ) {
				continue;
			}

			$existing_resource_id = absint( get_post_meta( $booking_id, '_wbam_booking_resource_id', true ) );
			if ( ! $existing_resource_id ) {
				$existing_item_id = absint( get_post_meta( $booking_id, '_wbam_booking_item_id', true ) );
				$existing_resource_id = $this->infer_booking_item_resource_id( $existing_item_id );
			}

			if ( $existing_resource_id !== $resource_id ) {
				continue;
			}

			$is_conflict = false;

			if ( 'exclusive' === $mode ) {
				$is_conflict = true;
			} elseif ( 'divisible' === $mode ) {
				$existing_segments = get_post_meta( $booking_id, '_wbam_booking_segments', true );
				$existing_segments = is_array( $existing_segments )
					? array_values( array_unique( array_filter( array_map( 'sanitize_title', $existing_segments ) ) ) )
					: array();

				if ( ! $existing_segments ) {
					$existing_option   = (string) get_post_meta( $booking_id, '_wbam_booking_option_key', true );
					$existing_segments = $this->option_segments( $resource_id, $existing_option );
				}

				$is_conflict = (bool) array_intersect( $request_segments, $existing_segments );
			} elseif ( 'quantity' === $mode ) {
				$reserved_quantity += max( 1, absint( get_post_meta( $booking_id, '_wbam_booking_resource_quantity', true ) ) );
				$is_conflict        = true;
			}

			if ( $is_conflict ) {
				$conflicting[] = $this->booking_summary( $booking_id );
			}
		}

		if ( 'quantity' === $mode ) {
			$capacity = max( 1, absint( get_post_meta( $resource_id, '_wbam_total_quantity', true ) ) );
			$conflict = $reserved_quantity + $request_quantity > $capacity;

			return array(
				'conflict'          => $conflict,
				'mode'              => $mode,
				'capacity'          => $capacity,
				'reserved_quantity' => $reserved_quantity,
				'requested_quantity'=> $request_quantity,
				'remaining_quantity'=> max( 0, $capacity - $reserved_quantity ),
				'bookings'          => $conflict ? $conflicting : array(),
				'holds'             => $conflict ? $conflicting_holds : array(),
			);
		}

		return array(
			'conflict'           => ! empty( $conflicting ) || ! empty( $conflicting_holds ),
			'mode'               => $mode,
			'requested_segments' => $request_segments,
			'bookings'           => $conflicting,
			'holds'              => $conflicting_holds,
		);
	}

	/**
	 * Empty no-conflict result.
	 *
	 * @return array<string,mixed>
	 */
	private function empty_result(): array {
		return array(
			'conflict' => false,
			'mode'     => '',
			'bookings' => array(),
			'holds'    => array(),
		);
	}

	/**
	 * Summarize a conflicting booking without exposing customer information.
	 *
	 * @return array<string,mixed>
	 */
	private function booking_summary( int $booking_id ): array {
		$reference = (string) get_post_meta( $booking_id, '_wbam_reference', true );
		$start_ts  = absint( get_post_meta( $booking_id, '_wbam_booking_start_ts', true ) );
		$end_ts    = absint( get_post_meta( $booking_id, '_wbam_booking_end_ts', true ) );
		$segments  = get_post_meta( $booking_id, '_wbam_booking_segments', true );

		return array(
			'id'         => $booking_id,
			'reference'  => $reference ?: sprintf( 'WBAM-%d', $booking_id ),
			'status'     => (string) get_post_meta( $booking_id, '_wbam_booking_status', true ),
			'option_key' => (string) get_post_meta( $booking_id, '_wbam_booking_option_key', true ),
			'segments'   => is_array( $segments ) ? array_values( array_map( 'sanitize_title', $segments ) ) : array(),
			'start'      => $start_ts ? wp_date( DATE_ATOM, $start_ts ) : '',
			'end'        => $end_ts ? wp_date( DATE_ATOM, $end_ts ) : '',
		);
	}



	/**
	 * Infer the single active Resource currently assigned to a Bookable Item.
	 *
	 * Used only as a legacy compatibility fallback for bookings created before
	 * Core persisted the automatically resolved Resource on each booking.
	 */
	private function infer_booking_item_resource_id( int $item_id ): int {
		if ( ! $item_id || CatalogPostTypes::ITEM !== get_post_type( $item_id ) ) {
			return 0;
		}

		$resource_ids = get_post_meta( $item_id, '_wbam_resource_ids', true );
		$resource_ids = is_array( $resource_ids ) ? array_values( array_unique( array_filter( array_map( 'absint', $resource_ids ) ) ) ) : array();
		$valid = array();

		foreach ( $resource_ids as $candidate_id ) {
			if ( CatalogPostTypes::RESOURCE !== get_post_type( $candidate_id ) || 'publish' !== get_post_status( $candidate_id ) ) {
				continue;
			}
			$valid[] = $candidate_id;
		}

		$valid = array_values( array_unique( $valid ) );
		return 1 === count( $valid ) ? absint( $valid[0] ) : 0;
	}

	/**
	 * Resolve the physical segments consumed by one Resource option.
	 *
	 * @return string[]
	 */
	private function option_segments( int $resource_id, string $option_key ): array {
		$options = get_post_meta( $resource_id, '_wbam_resource_options', true );

		if ( ! is_array( $options ) ) {
			return array();
		}

		foreach ( $options as $option ) {
			$key = isset( $option['key'] ) ? sanitize_title( (string) $option['key'] ) : '';

			if ( $key !== sanitize_title( $option_key ) ) {
				continue;
			}

			$segments = isset( $option['segments'] ) && is_array( $option['segments'] )
				? array_map( 'sanitize_title', $option['segments'] )
				: array();

			return array_values( array_unique( array_filter( $segments ) ) );
		}

		return array();
	}
}
