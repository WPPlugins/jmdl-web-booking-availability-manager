<?php

namespace WBAM\Services;

use DateInterval;
use DateTimeImmutable;
use WBAM\Bookings\PostTypes as BookingPostTypes;
use WBAM\Catalog\PostTypes as CatalogPostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Validates Service/Add-on quantities and calculates overlapping inventory.
 *
 * Shared finite inventory is pooled across every assigned Bookable Item.
 * Dedicated inventory gives each assigned Bookable Item its own copy of the
 * configured total quantity. Individually tracked inventory currently reserves
 * a numerical quantity; named-unit assignment will be added later.
 */
final class InventoryChecker {


	/**
	 * Check requested Service/Add-on quantities.
	 *
	 * Expected context:
	 * - item_id
	 * - location_id
	 * - start and end as DateTimeImmutable, or date/start_time/duration
	 * - services: array of service_id + quantity
	 * - exclude_booking_id
	 * - reservation_required
	 *
	 * @param array<string,mixed> $context Request context.
	 *
	 * @return array<string,mixed>
	 */
	public function check( array $context ): array {
		$services = $this->normalize_services(
			isset( $context['services'] ) && is_array( $context['services'] )
				? $context['services']
				: array()
		);

		if ( ! $services ) {
			return array(
				'available'    => true,
				'code'         => 'no_services',
				'message'      => __( 'No Services or Add-ons were selected.', 'jmdl-web-booking-availability-manager' ),
				'overridable'  => false,
				'reservations' => array(),
				'inventory'    => array(),
			);
		}

		$item_id = absint( isset( $context['item_id'] ) ? $context['item_id'] : 0 );

		if ( ! $item_id || CatalogPostTypes::ITEM !== get_post_type( $item_id ) ) {
			return $this->failure(
				'invalid_service_item',
				__( 'A valid Bookable Item is required before Services or Add-ons can be checked.', 'jmdl-web-booking-availability-manager' ),
				false
			);
		}

		$period = $this->request_period( $context );

		if ( ! $period ) {
			return $this->failure(
				'invalid_service_period',
				__( 'WBAM could not calculate the Service or Add-on reservation period.', 'jmdl-web-booking-availability-manager' ),
				false
			);
		}

		$location_id          = absint( isset( $context['location_id'] ) ? $context['location_id'] : 0 );
		$exclude_booking_id   = absint( isset( $context['exclude_booking_id'] ) ? $context['exclude_booking_id'] : 0 );
		$exclude_hold_id      = absint( isset( $context['exclude_hold_id'] ) ? $context['exclude_hold_id'] : 0 );
		$reservation_required = ! isset( $context['reservation_required'] ) || (bool) $context['reservation_required'];
		$reservations         = array();
		$inventory            = array();
		$first_conflict       = null;

		foreach ( $services as $requested ) {
			$service_id = absint( $requested['service_id'] );
			$quantity   = max( 1, absint( $requested['quantity'] ) );

			if (
				! $service_id ||
				CatalogPostTypes::SERVICE !== get_post_type( $service_id ) ||
				'publish' !== get_post_status( $service_id )
			) {
				return $this->failure(
					'invalid_service',
					__( 'One of the selected Services or Add-ons is invalid or inactive.', 'jmdl-web-booking-availability-manager' ),
					false
				);
			}

			$assigned_items = $this->id_list( $service_id, '_wbam_item_ids' );

			if ( ! in_array( $item_id, $assigned_items, true ) ) {
				return $this->failure(
					'service_not_assigned',
					sprintf(
						/* translators: %s: Service/Add-on title. */
						__( '“%s” is not assigned to the selected Bookable Item.', 'jmdl-web-booking-availability-manager' ),
						get_the_title( $service_id )
					),
					false
				);
			}

			$scope            = (string) get_post_meta( $service_id, '_wbam_inventory_scope', true );
			$service_location = absint( get_post_meta( $service_id, '_wbam_location_id', true ) );

			if ( 'location' === $scope && $service_location && $location_id && $service_location !== $location_id ) {
				return $this->failure(
					'service_location_mismatch',
					sprintf(
						/* translators: %s: Service/Add-on title. */
						__( '“%s” belongs to a different Location.', 'jmdl-web-booking-availability-manager' ),
						get_the_title( $service_id )
					),
					false
				);
			}

			$rules = $this->quantity_rules( $service_id, $item_id );
			$error = $this->validate_quantity( $service_id, $quantity, $rules );

			if ( $error ) {
				return $error;
			}

			// WBAM Core inventory is always isolated per Bookable Item. A Service may
			// be made available through a Location, but its finite stock is configured
			// on the selected Item and is never shared with sibling Items.
			$capacity = $this->item_service_capacity( $item_id, $service_id );
			$mode     = $capacity > 0 ? 'dedicated' : 'unlimited';
			$reservation_period = $this->service_period( $service_id, $period['start'], $period['end'] );

			$reserved = 0;
			$bookings = array();
			$holds    = array();

			if ( $reservation_required && 'unlimited' !== $mode ) {
				$usage = $this->existing_usage(
					$service_id,
					$item_id,
					$mode,
					$reservation_period['start_ts'],
					$reservation_period['end_ts'],
					$exclude_booking_id,
					$exclude_hold_id
				);
				$reserved = $usage['quantity'];
				$bookings = $usage['bookings'];
				$holds    = $usage['holds'];
			}

			$remaining = 'unlimited' === $mode
				? null
				: max( 0, $capacity - $reserved );
			$conflict  = $reservation_required &&
				'unlimited' !== $mode &&
				$reserved + $quantity > $capacity;

			$unit_price = max( 0, (float) get_post_meta( $service_id, '_wbam_base_price', true ) );
			$line       = array(
				'service_id'          => $service_id,
				'service_name'        => get_the_title( $service_id ),
				'item_id'             => $item_id,
				'quantity'            => $quantity,
				'inventory_mode'      => $mode,
				'inventory_scope'     => $scope ?: 'global',
				'reservation_period'  => $reservation_period['period'],
				'start_ts'            => $reservation_period['start_ts'],
				'end_ts'              => $reservation_period['end_ts'],
				'unit_price'          => $unit_price,
				'line_total'          => $unit_price * $quantity,
			);

			$reservations[] = $line;
			$inventory[]    = array(
				'service_id'          => $service_id,
				'service_name'        => get_the_title( $service_id ),
				'inventory_mode'      => $mode,
				'requested_quantity'  => $quantity,
				'capacity'            => 'unlimited' === $mode ? null : $capacity,
				'reserved_quantity'   => $reserved,
				'remaining_quantity'  => $remaining,
				'available_after'     => 'unlimited' === $mode ? null : max( 0, $capacity - $reserved - $quantity ),
				'conflict'            => $conflict,
				'bookings'            => $bookings,
				'holds'               => $holds,
				'reservation_period'  => $reservation_period['period'],
				'start'               => wp_date( DATE_ATOM, $reservation_period['start_ts'] ),
				'end'                 => wp_date( DATE_ATOM, $reservation_period['end_ts'] ),
			);

			if ( $conflict && null === $first_conflict ) {
				$first_conflict = array(
					'service_id' => $service_id,
					'name'       => get_the_title( $service_id ),
					'capacity'   => $capacity,
					'reserved'   => $reserved,
					'requested'  => $quantity,
					'remaining'  => $remaining,
				);
			}
		}

		if ( $first_conflict ) {
			return array(
				'available'    => false,
				'code'         => 'service_inventory_conflict',
				'message'      => sprintf(
					/* translators: 1: Service name, 2: requested, 3: remaining. */
					__( '“%1$s” requested %2$d, but only %3$d remain for the overlapping period.', 'jmdl-web-booking-availability-manager' ),
					$first_conflict['name'],
					$first_conflict['requested'],
					$first_conflict['remaining']
				),
				'overridable'  => false,
				'reservations' => $reservations,
				'inventory'    => $inventory,
			);
		}

		return array(
			'available'    => true,
			'code'         => 'service_inventory_available',
			'message'      => __( 'The selected Services and Add-ons have enough inventory.', 'jmdl-web-booking-availability-manager' ),
			'overridable'  => false,
			'reservations' => $reservations,
			'inventory'    => $inventory,
		);
	}


	/**
	 * Core add-ons are item-specific and do not share finite stock.
	 *
	 * @param array<string,mixed> $context Booking context.
	 * @return array<string,mixed>
	 */
	private function check_core_addons( array $context ): array {
		$services = $this->normalize_services(
			isset( $context['services'] ) && is_array( $context['services'] )
				? $context['services']
				: array()
		);

		if ( ! $services ) {
			return array(
				'available'    => true,
				'code'         => 'no_services',
				'message'      => __( 'No Services or Add-ons were selected.', 'jmdl-web-booking-availability-manager' ),
				'overridable'  => false,
				'reservations' => array(),
				'inventory'    => array(),
			);
		}

		$item_id = absint( isset( $context['item_id'] ) ? $context['item_id'] : 0 );
		if ( ! $item_id || CatalogPostTypes::ITEM !== get_post_type( $item_id ) ) {
			return $this->failure( 'invalid_service_item', __( 'A valid Bookable Item is required before Services or Add-ons can be checked.', 'jmdl-web-booking-availability-manager' ), false );
		}

		$reservations = array();
		foreach ( $services as $requested ) {
			$service_id = absint( $requested['service_id'] );
			$quantity   = max( 1, absint( $requested['quantity'] ) );

			if ( ! $service_id || CatalogPostTypes::SERVICE !== get_post_type( $service_id ) || 'publish' !== get_post_status( $service_id ) ) {
				return $this->failure( 'invalid_service', __( 'One of the selected Services or Add-ons is invalid or inactive.', 'jmdl-web-booking-availability-manager' ), false );
			}

			if ( ! in_array( $item_id, $this->id_list( $service_id, '_wbam_item_ids' ), true ) ) {
				return $this->failure(
					'service_not_assigned',
					/* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
					sprintf( __( '“%s” is not assigned to the selected Bookable Item.', 'jmdl-web-booking-availability-manager' ), get_the_title( $service_id ) ),
					false
				);
			}

			$rules = $this->quantity_rules( $service_id, $item_id );
			$error = $this->validate_quantity( $service_id, $quantity, $rules );
			if ( $error ) {
				return $error;
			}

			$unit_price = max( 0, (float) get_post_meta( $service_id, '_wbam_base_price', true ) );
			$reservations[] = array(
				'service_id'         => $service_id,
				'service_name'       => get_the_title( $service_id ),
				'item_id'            => $item_id,
				'quantity'           => $quantity,
				'inventory_mode'     => 'core',
				'inventory_scope'    => 'item',
				'reservation_period' => 'booking',
				'unit_price'         => $unit_price,
				'line_total'         => $unit_price * $quantity,
			);
		}

		return array(
			'available'    => true,
			'code'         => 'core_addons_available',
			'message'      => __( 'The selected Services and Add-ons are available for this Bookable Item.', 'jmdl-web-booking-availability-manager' ),
			'overridable'  => false,
			'reservations' => $reservations,
			'inventory'    => array(),
		);
	}


	/**
	 * Return live inventory remaining values for administrator forms.
	 *
	 * This method does not reserve inventory. It calculates the same overlap
	 * window used during Booking validation and excludes the Booking currently
	 * being edited.
	 *
	 * @param array<string,mixed> $context Preview context.
	 *
	 * @return array<string,mixed>
	 */
	public function snapshot( array $context ): array {
		$item_id = absint( isset( $context['item_id'] ) ? $context['item_id'] : 0 );

		if ( ! $item_id || CatalogPostTypes::ITEM !== get_post_type( $item_id ) ) {
			return $this->failure(
				'invalid_service_item',
				__( 'Select a valid Bookable Item to calculate Service inventory.', 'jmdl-web-booking-availability-manager' ),
				false
			);
		}

		$period = $this->request_period( $context );

		if ( ! $period ) {
			return $this->failure(
				'invalid_service_period',
				__( 'Select a valid date, start time, and duration to calculate Service inventory.', 'jmdl-web-booking-availability-manager' ),
				false
			);
		}

		$service_ids = isset( $context['service_ids'] ) && is_array( $context['service_ids'] )
			? array_values( array_unique( array_filter( array_map( 'absint', $context['service_ids'] ) ) ) )
			: array();
		$location_id          = absint( isset( $context['location_id'] ) ? $context['location_id'] : 0 );
		$exclude_booking_id   = absint( isset( $context['exclude_booking_id'] ) ? $context['exclude_booking_id'] : 0 );
		$exclude_hold_id      = absint( isset( $context['exclude_hold_id'] ) ? $context['exclude_hold_id'] : 0 );
		$reservation_required = ! isset( $context['reservation_required'] ) || (bool) $context['reservation_required'];
		$inventory            = array();

		foreach ( $service_ids as $service_id ) {
			if (
				CatalogPostTypes::SERVICE !== get_post_type( $service_id ) ||
				'publish' !== get_post_status( $service_id )
			) {
				continue;
			}

			$assigned_items = $this->id_list( $service_id, '_wbam_item_ids' );

			if ( ! in_array( $item_id, $assigned_items, true ) ) {
				continue;
			}

			$scope            = (string) get_post_meta( $service_id, '_wbam_inventory_scope', true );
			$service_location = absint( get_post_meta( $service_id, '_wbam_location_id', true ) );

			if ( 'location' === $scope && $service_location && $location_id && $service_location !== $location_id ) {
				continue;
			}

			$rules = $this->quantity_rules( $service_id, $item_id );
			$item_capacity = $this->item_service_capacity( $item_id, $service_id );
			$mode = $item_capacity > 0 ? 'dedicated' : 'unlimited';
			$reservation_period = $this->service_period( $service_id, $period['start'], $period['end'] );
			$capacity = 'unlimited' === $mode ? null : $item_capacity;
			$reserved           = 0;
			$bookings           = array();
			$holds              = array();

			if ( $reservation_required && 'unlimited' !== $mode && $capacity > 0 ) {
				$usage = $this->existing_usage(
					$service_id,
					$item_id,
					$mode,
					$reservation_period['start_ts'],
					$reservation_period['end_ts'],
					$exclude_booking_id,
					$exclude_hold_id
				);
				$reserved = $usage['quantity'];
				$bookings = $usage['bookings'];
				$holds    = $usage['holds'];
			}

			$remaining = null === $capacity ? null : max( 0, $capacity - $reserved );
			$allowed   = $this->allowed_maximum( $rules, $remaining );

			$inventory[] = array(
				'service_id'          => $service_id,
				'service_name'        => get_the_title( $service_id ),
				'inventory_mode'      => $mode,
				'capacity'            => $capacity,
				'reserved_quantity'   => $reserved,
				'remaining_quantity'  => $remaining,
				'allowed_maximum'     => $allowed,
				'minimum_selectable'  => $this->minimum_selectable( $rules ),
				'selectable'          => null === $allowed || $allowed >= $this->minimum_selectable( $rules ),
				'rules'               => $rules,
				'booking_count'       => count( $bookings ),
				'hold_count'          => count( $holds ),
				'reservation_period'  => $reservation_period['period'],
				'start'               => wp_date( DATE_ATOM, $reservation_period['start_ts'] ),
				'end'                 => wp_date( DATE_ATOM, $reservation_period['end_ts'] ),
			);
		}

		return array(
			'available' => true,
			'code'      => 'service_inventory_snapshot',
			'message'   => __( 'Service inventory remaining values calculated.', 'jmdl-web-booking-availability-manager' ),
			'inventory' => $inventory,
		);
	}


	/** Resolve Core stock for one Service on one Bookable Item. 0 means unlimited. */
	private function item_service_capacity( int $item_id, int $service_id ): int {
		$stock = get_post_meta( $item_id, '_wbam_service_stock', true );
		if ( ! is_array( $stock ) ) {
			return 0;
		}
		return isset( $stock[ $service_id ] ) ? max( 0, absint( $stock[ $service_id ] ) ) : 0;
	}

	/**
	 * Normalize multiple supported request shapes.
	 *
	 * @param array<mixed> $raw Raw request.
	 *
	 * @return array<int,array<string,int>>
	 */
	public function normalize_services( array $raw ): array {
		$services = array();

		foreach ( $raw as $key => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			if ( isset( $row['selected'] ) && ! $row['selected'] ) {
				continue;
			}

			$service_id = isset( $row['service_id'] )
				? absint( $row['service_id'] )
				: absint( $key );
			$quantity = isset( $row['quantity'] ) ? absint( $row['quantity'] ) : 0;

			if ( ! $service_id || $quantity < 1 ) {
				continue;
			}

			$services[ $service_id ] = array(
				'service_id' => $service_id,
				'quantity'   => $quantity,
			);
		}

		return array_values( $services );
	}

	/**
	 * Determine the requested event period.
	 *
	 * @param array<string,mixed> $context Request context.
	 *
	 * @return array<string,DateTimeImmutable>|null
	 */
	private function request_period( array $context ): ?array {
		if (
			isset( $context['start'], $context['end'] ) &&
			$context['start'] instanceof DateTimeImmutable &&
			$context['end'] instanceof DateTimeImmutable
		) {
			return array(
				'start' => $context['start'],
				'end'   => $context['end'],
			);
		}

		$date       = isset( $context['date'] ) ? sanitize_text_field( (string) $context['date'] ) : '';
		$start_time = isset( $context['start_time'] ) ? sanitize_text_field( (string) $context['start_time'] ) : '';
		$duration   = max( 1, absint( isset( $context['duration'] ) ? $context['duration'] : 60 ) );
		$start      = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $start_time, wp_timezone() );

		if ( ! $start ) {
			return null;
		}

		return array(
			'start' => $start,
			'end'   => $start->add( new DateInterval( 'PT' . $duration . 'M' ) ),
		);
	}

	/**
	 * Calculate one Service reservation window.
	 *
	 * @return array<string,int|string>
	 */
	private function service_period( int $service_id, DateTimeImmutable $event_start, DateTimeImmutable $event_end ): array {
		$period = (string) get_post_meta( $service_id, '_wbam_reservation_period', true );
		$period = in_array( $period, array( 'event_time', 'occupancy_window', 'full_day', 'custom_buffer' ), true )
			? $period
			: 'event_time';

		$start = $event_start;
		$end   = $event_end;

		if ( 'full_day' === $period ) {
			$start = $event_start->setTime( 0, 0 );
			$end   = $start->modify( '+1 day' );
		} elseif ( 'custom_buffer' === $period ) {
			$buffer = absint( get_post_meta( $service_id, '_wbam_buffer_minutes', true ) );

			if ( $buffer ) {
				$start = $event_start->sub( new DateInterval( 'PT' . $buffer . 'M' ) );
				$end   = $event_end->add( new DateInterval( 'PT' . $buffer . 'M' ) );
			}
		}

		// Access Time Rules are not connected yet, so occupancy_window currently
		// uses the event period and will expand automatically in that later step.
		return array(
			'period'   => $period,
			'start_ts' => $start->getTimestamp(),
			'end_ts'   => $end->getTimestamp(),
		);
	}

	/**
	 * Calculate existing overlapping inventory usage.
	 *
	 * @return array<string,mixed>
	 */
	private function existing_usage( int $service_id, int $item_id, string $mode, int $start_ts, int $end_ts, int $exclude_booking_id, int $exclude_hold_id = 0 ): array {
		$quantity = 0;
		$bookings = array();
		$holds    = array();

		$booking_ids = get_posts(
			array(
				'post_type'      => BookingPostTypes::BOOKING,
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		foreach ( $booking_ids as $booking_id ) {
			$booking_id = absint( $booking_id );

			if ( ! $booking_id || $booking_id === $exclude_booking_id ) {
				continue;
			}

			$status = (string) get_post_meta( $booking_id, '_wbam_booking_status', true );

			if ( ! BookingPostTypes::status_reserves( $status ) ) {
				continue;
			}

			$lines = get_post_meta( $booking_id, '_wbam_booking_services', true );

			if ( ! is_array( $lines ) ) {
				continue;
			}

			foreach ( $lines as $line ) {
				if ( ! is_array( $line ) || absint( isset( $line['service_id'] ) ? $line['service_id'] : 0 ) !== $service_id ) {
					continue;
				}

				if ( 'dedicated' === $mode && absint( isset( $line['item_id'] ) ? $line['item_id'] : 0 ) !== $item_id ) {
					continue;
				}

				$line_start = absint( isset( $line['start_ts'] ) ? $line['start_ts'] : 0 );
				$line_end   = absint( isset( $line['end_ts'] ) ? $line['end_ts'] : 0 );

				if ( ! $line_start || ! $line_end || $line_start >= $end_ts || $line_end <= $start_ts ) {
					continue;
				}

				$line_quantity = max( 1, absint( isset( $line['quantity'] ) ? $line['quantity'] : 1 ) );
				$quantity     += $line_quantity;
				$bookings[]    = array(
					'id'        => $booking_id,
					'reference' => (string) get_post_meta( $booking_id, '_wbam_reference', true ),
					'quantity'  => $line_quantity,
					'item_id'   => absint( isset( $line['item_id'] ) ? $line['item_id'] : 0 ),
					'start'     => wp_date( DATE_ATOM, $line_start ),
					'end'       => wp_date( DATE_ATOM, $line_end ),
				);
			}
		}


		return array(
			'quantity' => $quantity,
			'bookings' => $bookings,
			'holds'    => $holds,
		);
	}

	/**
	 * Resolve global and per-Bookable-Item quantity rules.
	 *
	 * @return array<string,int>
	 */
	private function quantity_rules( int $service_id, int $item_id ): array {
		$rules = array(
			'min'     => absint( get_post_meta( $service_id, '_wbam_min_quantity', true ) ),
			'max'     => absint( get_post_meta( $service_id, '_wbam_max_quantity', true ) ),
			'default' => absint( get_post_meta( $service_id, '_wbam_default_quantity', true ) ),
			'step'    => max( 1, absint( get_post_meta( $service_id, '_wbam_quantity_step', true ) ) ),
		);

		$item_rules = get_post_meta( $service_id, '_wbam_item_rules', true );

		if ( ! is_array( $item_rules ) ) {
			return $rules;
		}

		foreach ( $item_rules as $item_rule ) {
			if ( ! is_array( $item_rule ) || absint( isset( $item_rule['item_id'] ) ? $item_rule['item_id'] : 0 ) !== $item_id ) {
				continue;
			}

			foreach ( array( 'min', 'max', 'default', 'step' ) as $field ) {
				if ( isset( $item_rule[ $field ] ) && '' !== (string) $item_rule[ $field ] ) {
					$rules[ $field ] = 'step' === $field
						? max( 1, absint( $item_rule[ $field ] ) )
						: absint( $item_rule[ $field ] );
				}
			}

			break;
		}

		return $rules;
	}

	/**
	 * Validate one requested quantity.
	 *
	 * @param array<string,int> $rules Quantity rules.
	 *
	 * @return array<string,mixed>|null
	 */
	private function validate_quantity( int $service_id, int $quantity, array $rules ): ?array {
		if ( $quantity < $rules['min'] ) {
			return $this->failure(
				'service_below_minimum',
				sprintf(
					/* translators: 1: Service title, 2: minimum quantity. */
					__( '“%1$s” requires at least %2$d.', 'jmdl-web-booking-availability-manager' ),
					get_the_title( $service_id ),
					$rules['min']
				),
				false
			);
		}

		if ( $rules['max'] > 0 && $quantity > $rules['max'] ) {
			return $this->failure(
				'service_above_maximum',
				sprintf(
					/* translators: 1: Service title, 2: maximum quantity. */
					__( '“%1$s” allows no more than %2$d.', 'jmdl-web-booking-availability-manager' ),
					get_the_title( $service_id ),
					$rules['max']
				),
				false
			);
		}

		$offset = max( 0, $quantity - $rules['min'] );

		if ( $rules['step'] > 1 && 0 !== $offset % $rules['step'] ) {
			return $this->failure(
				'service_invalid_step',
				sprintf(
					/* translators: 1: Service title, 2: quantity step. */
					__( '“%1$s” must be selected in increments of %2$d.', 'jmdl-web-booking-availability-manager' ),
					get_the_title( $service_id ),
					$rules['step']
				),
				false
			);
		}

		return null;
	}


	/**
	 * First positive quantity allowed by minimum and step settings.
	 *
	 * @param array<string,int> $rules Quantity rules.
	 */
	private function minimum_selectable( array $rules ): int {
		$minimum = absint( isset( $rules['min'] ) ? $rules['min'] : 0 );
		$step    = max( 1, absint( isset( $rules['step'] ) ? $rules['step'] : 1 ) );

		return $minimum > 0 ? $minimum : $step;
	}

	/**
	 * Maximum selectable quantity after combining rule maximum and remaining
	 * finite inventory. Null means no finite maximum.
	 *
	 * @param array<string,int> $rules     Quantity rules.
	 * @param int|null          $remaining Remaining finite inventory.
	 *
	 * @return int|null
	 */
	private function allowed_maximum( array $rules, ?int $remaining ): ?int {
		$rule_max = absint( isset( $rules['max'] ) ? $rules['max'] : 0 );
		$limit    = null;

		if ( null !== $remaining ) {
			$limit = $rule_max > 0 ? min( $rule_max, $remaining ) : $remaining;
		} elseif ( $rule_max > 0 ) {
			$limit = $rule_max;
		}

		if ( null === $limit ) {
			return null;
		}

		$first = $this->minimum_selectable( $rules );
		$step  = max( 1, absint( isset( $rules['step'] ) ? $rules['step'] : 1 ) );

		if ( $limit < $first ) {
			return 0;
		}

		return $first + (int) floor( ( $limit - $first ) / $step ) * $step;
	}

	/**
	 * Standard failure result.
	 *
	 * @return array<string,mixed>
	 */
	private function failure( string $code, string $message, bool $overridable ): array {
		return array(
			'available'    => false,
			'code'         => $code,
			'message'      => $message,
			'overridable'  => $overridable,
			'reservations' => array(),
			'inventory'    => array(),
		);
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
}
