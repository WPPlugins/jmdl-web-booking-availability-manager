<?php

namespace WBAM\Availability;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use WBAM\Bookings\ConflictChecker;
use WBAM\Catalog\PostTypes as CatalogPostTypes;
use WBAM\Rules\PostTypes as RulePostTypes;
use WBAM\Services\InventoryChecker;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Evaluates recurring Availability Rules and actual Blocked Dates.
 *
 * Evaluates Rules, Blocked Dates, permanent Bookings, Resource
 * capacity, and Service/Add-on inventory through one native/headless service.
 */
final class Engine {

	/**
	 * Existing-booking conflict checker.
	 *
	 * @var ConflictChecker|null
	 */
	private $conflict_checker = null;

	/**
	 * Service/Add-on inventory checker.
	 *
	 * @var InventoryChecker|null
	 */
	private $inventory_checker = null;

	public function __construct( ConflictChecker $conflict_checker = null, InventoryChecker $inventory_checker = null ) {
		$this->conflict_checker  = $conflict_checker;
		$this->inventory_checker = $inventory_checker;
	}

	/**
	 * Evaluate one availability request.
	 *
	 * Supported input:
	 * - location_id
	 * - item_id
	 * - resource_id
	 * - option_key or option (resourceId|option-key)
	 * - date (YYYY-MM-DD)
	 * - start_time (HH:MM)
	 * - duration (minutes)
	 * - admin_override (bool)
	 *
	 * @param array<string,mixed> $request Availability request.
	 *
	 * @return array<string,mixed>
	 */
	public function evaluate( array $request ): array {
		$timezone = wp_timezone();
		$context  = $this->normalize_request( $request, $timezone );

		if ( ! empty( $context['error'] ) ) {
			return $this->result(
				false,
				(string) $context['error'],
				(string) $context['message'],
				$context
			);
		}

		$catalog_error = $this->validate_catalog_context( $context );

		if ( $catalog_error ) {
			return $this->result(
				false,
				(string) $catalog_error['code'],
				(string) $catalog_error['message'],
				$context
			);
		}

		$blocked = $this->find_matching_blocked_dates( $context );

		if ( $blocked ) {
			$winner           = $blocked[0];
			$override_allowed = ! empty( $winner['allow_admin_override'] );
			$overridden       = ! empty( $context['admin_override'] ) && $override_allowed;

			if ( $overridden ) {
				return $this->result(
					true,
					'admin_override',
					__( 'The requested period is blocked, but an authorized administrator override was applied.', 'jmdl-web-booking-availability-manager' ),
					$context,
					array(
						'override_applied' => true,
						'blocked_date'     => $winner,
						'matched_blocks'   => $blocked,
					)
				);
			}

			return $this->result(
				false,
				'blocked_date',
				sprintf(
					/* translators: %s: Blocked Date title. */
					__( 'The requested period is blocked by “%s”.', 'jmdl-web-booking-availability-manager' ),
					$winner['title']
				),
				$context,
				array(
					'override_allowed' => $override_allowed,
					'blocked_date'     => $winner,
					'matched_blocks'   => $blocked,
				)
			);
		}

		$candidates = $this->find_matching_rules( $context );

		if ( ! $candidates ) {
			$prevalidated_catalog = ! empty( $request['_wbam_prevalidated_catalog'] )
				&& ! empty( $request['_wbam_prevalidated_catalog_source'] )
				&& is_array( $request['_wbam_prevalidated_catalog_source'] );

			if ( $prevalidated_catalog ) {
				/*
				 * available_slots() already generated this exact start time from the
				 * resolved Catalog window and proved that start + duration fits fully
				 * inside that window. Do not resolve/re-check the same schedule again.
				 */
				$catalog_availability = $request['_wbam_prevalidated_catalog_source'];
				$catalog_availability['configured']   = true;
				$catalog_availability['matches']      = true;
				$catalog_availability['window_start'] = $context['start']->format( DATE_ATOM );
				$catalog_availability['window_end']   = $context['end']->format( DATE_ATOM );
			} else {
				$catalog_availability = $this->catalog_availability_match( $context );
			}

			if ( ! empty( $catalog_availability['configured'] ) ) {
				if ( empty( $catalog_availability['matches'] ) ) {
					return $this->result(
						false,
						'catalog_schedule_unavailable',
						__( 'The requested period is outside the configured weekly availability.', 'jmdl-web-booking-availability-manager' ),
						$context,
						array( 'catalog_availability' => $catalog_availability )
					);
				}

				$candidates[] = $this->catalog_availability_winner( $catalog_availability );
			} else {
				return $this->result(
					false,
					'no_matching_rule',
					__( 'No active Availability Rule or Catalog weekly availability permits the requested period.', 'jmdl-web-booking-availability-manager' ),
					$context
				);
			}
		}

		$winner = $this->apply_item_booking_terms( $candidates[0], absint( $context['item_id'] ?? 0 ), absint( $context['duration'] ?? 0 ) );

		if ( 'unavailable' === $winner['effect'] ) {
			$override_allowed = ! empty( $winner['allow_admin_override'] );
			$overridden       = ! empty( $context['admin_override'] ) && $override_allowed;

			if ( $overridden ) {
				return $this->result(
					true,
					'admin_override',
					__( 'The winning Availability Rule marks this period unavailable, but an authorized administrator override was applied.', 'jmdl-web-booking-availability-manager' ),
					$context,
					array(
						'override_applied' => true,
						'winning_rule'     => $winner,
						'matched_rules'    => $candidates,
					)
				);
			}

			return $this->result(
				false,
				'unavailable_rule',
				sprintf(
					/* translators: %s: Availability Rule title. */
					__( 'The requested period is unavailable under “%s”.', 'jmdl-web-booking-availability-manager' ),
					$winner['title']
				),
				$context,
				array(
					'override_allowed' => $override_allowed,
					'winning_rule'     => $winner,
					'matched_rules'    => $candidates,
				)
			);
		}

		$constraint_error = $this->validate_constraints( $context, $winner, $timezone );

		if ( $constraint_error ) {
			$override_allowed = ! empty( $winner['allow_admin_override'] );
			$overridden       = ! empty( $context['admin_override'] ) && $override_allowed;

			if ( $overridden ) {
				return $this->result(
					true,
					'admin_override',
					__( 'A booking constraint failed, but an authorized administrator override was applied.', 'jmdl-web-booking-availability-manager' ),
					$context,
					array(
						'override_applied'  => true,
						'constraint_error' => $constraint_error,
						'winning_rule'     => $winner,
						'matched_rules'    => $candidates,
					)
				);
			}

			return $this->result(
				false,
				(string) $constraint_error['code'],
				(string) $constraint_error['message'],
				$context,
				array(
					'override_allowed'  => $override_allowed,
					'constraint_error' => $constraint_error,
					'winning_rule'     => $winner,
					'matched_rules'    => $candidates,
				)
			);
		}

		if ( $this->conflict_checker && ! empty( $context['reservation_required'] ) ) {
			$conflict = $this->conflict_checker->check( $context );

			if ( ! empty( $conflict['conflict'] ) ) {
				$public_conflict = $conflict;

				if ( empty( $context['include_conflict_details'] ) ) {
					$public_conflict['booking_count'] = isset( $public_conflict['bookings'] ) && is_array( $public_conflict['bookings'] )
						? count( $public_conflict['bookings'] )
						: 0;
					$public_conflict['hold_count'] = isset( $public_conflict['holds'] ) && is_array( $public_conflict['holds'] )
						? count( $public_conflict['holds'] )
						: 0;
					unset( $public_conflict['bookings'], $public_conflict['holds'] );
				}

				if ( ! empty( $context['admin_override'] ) ) {
					return $this->result(
						true,
						'admin_override',
						__( 'An existing Booking or temporary Hold conflicts with this Resource period, but an authorized administrator override was applied.', 'jmdl-web-booking-availability-manager' ),
						$context,
						array(
							'override_applied' => true,
							'booking_conflict' => $public_conflict,
							'winning_rule'     => $winner,
							'matched_rules'    => $candidates,
						)
					);
				}

				if ( isset( $public_conflict['mode'] ) && 'quantity' === $public_conflict['mode'] ) {
					return $this->result(
						false,
						'resource_quantity_conflict',
						sprintf(
							/* translators: 1: requested quantity, 2: configured capacity, 3: remaining quantity. */
							__( 'Requested Resource Quantity %1$d cannot be reserved. Configured capacity: %2$d; remaining for this time: %3$d.', 'jmdl-web-booking-availability-manager' ),
							absint( $public_conflict['requested_quantity'] ?? 1 ),
							absint( $public_conflict['capacity'] ?? 0 ),
							absint( $public_conflict['remaining_quantity'] ?? 0 )
						),
						$context,
						array(
							'override_allowed' => true,
							'booking_conflict' => $public_conflict,
							'winning_rule'     => $winner,
							'matched_rules'    => $candidates,
						)
					);
				}

				return $this->result(
					false,
					'booking_conflict',
					__( 'The requested Resource period conflicts with an existing Booking or temporary Hold.', 'jmdl-web-booking-availability-manager' ),
					$context,
					array(
						'override_allowed' => true,
						'booking_conflict' => $public_conflict,
						'winning_rule'     => $winner,
						'matched_rules'    => $candidates,
					)
				);
			}
		}

		$service_inventory = null;

		if ( $this->inventory_checker ) {
			$service_inventory = $this->inventory_checker->check( $context );

			if ( empty( $service_inventory['available'] ) ) {
				$public_inventory = $service_inventory;

				if ( empty( $context['include_conflict_details'] ) && ! empty( $public_inventory['inventory'] ) ) {
					foreach ( $public_inventory['inventory'] as &$inventory_line ) {
						if ( is_array( $inventory_line ) ) {
							$inventory_line['booking_count'] = isset( $inventory_line['bookings'] ) && is_array( $inventory_line['bookings'] )
								? count( $inventory_line['bookings'] )
								: 0;
							$inventory_line['hold_count'] = isset( $inventory_line['holds'] ) && is_array( $inventory_line['holds'] )
								? count( $inventory_line['holds'] )
								: 0;
							unset( $inventory_line['bookings'], $inventory_line['holds'] );
						}
					}
					unset( $inventory_line );
				}

				if ( ! empty( $context['admin_override'] ) && ! empty( $service_inventory['overridable'] ) ) {
					return $this->result(
						true,
						'admin_override',
						__( 'Service or Add-on inventory is insufficient, but an authorized administrator override was applied.', 'jmdl-web-booking-availability-manager' ),
						$context,
						array(
							'override_applied' => true,
							'service_inventory'=> $public_inventory,
							'winning_rule'     => $winner,
							'matched_rules'    => $candidates,
						)
					);
				}

				return $this->result(
					false,
					isset( $service_inventory['code'] ) ? (string) $service_inventory['code'] : 'service_inventory_error',
					isset( $service_inventory['message'] ) ? (string) $service_inventory['message'] : __( 'Service or Add-on inventory is unavailable.', 'jmdl-web-booking-availability-manager' ),
					$context,
					array(
						'override_allowed' => ! empty( $service_inventory['overridable'] ),
						'service_inventory'=> $public_inventory,
						'winning_rule'     => $winner,
						'matched_rules'    => $candidates,
					)
				);
			}
		}

		return $this->result(
			true,
			'available',
			sprintf(
				/* translators: %s: Availability Rule title. */
				__( 'The requested period is available under “%s”.', 'jmdl-web-booking-availability-manager' ),
				$winner['title']
			),
			$context,
			array(
				'winning_rule'     => $winner,
				'matched_rules'    => $candidates,
				'service_inventory'=> $service_inventory,
				'constraints'   => array(
					'minimum_duration'     => absint( $winner['minimum_duration'] ?? 1 ),
					'maximum_duration'     => absint( $winner['maximum_duration'] ?? 0 ),
					'booking_interval'     => max( 1, absint( $winner['booking_interval'] ?? 60 ) ),
					'minimum_notice_hours' => absint( $winner['minimum_notice_hours'] ?? 0 ),
					'maximum_advance_days' => absint( $winner['maximum_advance_days'] ?? 0 ),
					'align_start_times'    => ! empty( $winner['align_start_times'] ),
				),
			)
		);
	}


	/**
	 * Return valid selectable start times for one booking date.
	 *
	 * Candidate times are generated from matching published Available rules,
	 * then each candidate is passed back through evaluate() so Blocked Dates,
	 * permanent Bookings, resource capacity, minimum notice,
	 * booking windows, and Service/Add-on inventory remain authoritative.
	 *
	 * @param array<string,mixed> $request Booking selector context without start_time.
	 *
	 * @return array<string,mixed>
	 */
	public function available_slots( array $request ): array {
		$date = isset( $request['date'] ) ? sanitize_text_field( (string) $request['date'] ) : '';

		if ( ! $this->valid_date( $date ) ) {
			return array(
				'success' => false,
				'code'    => 'invalid_date',
				'message' => __( 'Please select a valid booking date.', 'jmdl-web-booking-availability-manager' ),
				'slots'   => array(),
			);
		}

		$location_id = absint( isset( $request['location_id'] ) ? $request['location_id'] : 0 );
		$item_id     = absint( isset( $request['item_id'] ) ? $request['item_id'] : 0 );
		$resource_id = absint( isset( $request['resource_id'] ) ? $request['resource_id'] : 0 );
		$option_key  = isset( $request['option_key'] ) ? sanitize_title( (string) $request['option_key'] ) : '';

		// Core frontend hides the Resource selector. When the selected Bookable
		// Item has exactly one published Resource assigned, use it automatically
		// so shared-resource conflict checks remain authoritative.
		if ( ! $resource_id && $item_id ) {
			$resource_id = $this->infer_item_resource_id( $item_id, $location_id );
		}
		$duration    = max( 1, absint( isset( $request['duration'] ) ? $request['duration'] : 60 ) );

		if ( ! $item_id ) {
			return array(
				'success' => false,
				'code'    => 'missing_selection',
				'message' => __( 'Please select a Bookable Item first.', 'jmdl-web-booking-availability-manager' ),
				'slots'   => array(),
			);
		}

		$resource_mode = $resource_id ? sanitize_key( (string) get_post_meta( $resource_id, '_wbam_resource_mode', true ) ) : '';
		if ( in_array( $resource_mode, array( 'quantity_based', 'quantity-based', 'shared', 'capacity' ), true ) ) {
			$resource_mode = 'quantity';
		}
		if ( 'divisible' === $resource_mode && '' === $option_key ) {
			return array(
				'success' => false,
				'code'    => 'resource_option_required',
				'message' => __( 'Please select a Resource Option before choosing a date.', 'jmdl-web-booking-availability-manager' ),
				'slots'   => array(),
			);
		}

		$item_location     = absint( get_post_meta( $item_id, '_wbam_location_id', true ) );
		$resource_location = $resource_id ? absint( get_post_meta( $resource_id, '_wbam_location_id', true ) ) : 0;

		if ( ! $location_id ) {
			$location_id = $item_location ?: $resource_location;
		}

		$scope_context = array(
			'location_id'      => $location_id,
			'item_id'          => $item_id,
			'resource_id'      => $resource_id,
			'option_composite' => $resource_id && $option_key ? $resource_id . '|' . $option_key : '',
		);

		$timezone = wp_timezone();
		$day      = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $timezone );

		if ( ! $day ) {
			return array(
				'success' => false,
				'code'    => 'invalid_date',
				'message' => __( 'Please select a valid booking date.', 'jmdl-web-booking-availability-manager' ),
				'slots'   => array(),
			);
		}

		$candidates                 = array();
		$has_special_available_rule = false;
		$special_rule_winner         = array();

		/*
		 * Availability hierarchy for candidate generation:
		 * 1. One winning Special Availability Rule (most specific, then priority).
		 * 2. Bookable Item Catalog override.
		 * 3. Location Catalog default.
		 *
		 * Resource records never provide weekly availability. They participate
		 * later only in relationship validation, capacity and conflict checks.
		 */
		$matching_special_rules = array();

		foreach ( $this->get_posts( RulePostTypes::AVAILABILITY_RULE ) as $rule ) {
			if ( ! $this->effective_on_date( $rule->ID, $date ) ) {
				continue;
			}

			if ( 'available' !== (string) get_post_meta( $rule->ID, '_wbam_rule_effect', true ) ) {
				continue;
			}

			$scope = $this->scope_match(
				$scope_context,
				$this->id_list( $rule->ID, '_wbam_location_ids' ),
				$this->id_list( $rule->ID, '_wbam_item_ids' ),
				$this->id_list( $rule->ID, '_wbam_resource_ids' ),
				$this->string_list( $rule->ID, '_wbam_resource_option_keys' )
			);

			if ( empty( $scope['matches'] ) ) {
				continue;
			}

			$matching_special_rules[] = array(
				'id'          => absint( $rule->ID ),
				'title'       => (string) $rule->post_title,
				'specificity' => absint( $scope['specificity'] ?? 0 ),
				'priority'    => absint( get_post_meta( $rule->ID, '_wbam_rule_priority', true ) ),
			);
		}

		if ( $matching_special_rules ) {
			usort(
				$matching_special_rules,
				static function ( array $left, array $right ): int {
					if ( $left['specificity'] !== $right['specificity'] ) {
						return $right['specificity'] <=> $left['specificity'];
					}
					if ( $left['priority'] !== $right['priority'] ) {
						return $right['priority'] <=> $left['priority'];
					}
					return $left['id'] <=> $right['id'];
				}
			);

			$special_rule_winner         = $matching_special_rules[0];
			$has_special_available_rule = true;
			$rule_id                    = absint( $special_rule_winner['id'] );
			$interval                   = $this->item_booking_interval( $item_id, $duration, 60 );

			// Core Availability rules no longer own a weekly schedule. Generate
			// candidates directly from the rule's single effective date/time range.
			$ranges = get_post_meta( $rule_id, '_wbam_effective_ranges', true );
			if ( ! is_array( $ranges ) || ! $ranges ) {
				$legacy_start = (string) get_post_meta( $rule_id, '_wbam_effective_start', true );
				$legacy_end   = (string) get_post_meta( $rule_id, '_wbam_effective_end', true );
				if ( $legacy_start || $legacy_end ) {
					$ranges = array(
						array(
							'start'      => $legacy_start,
							'end'        => $legacy_end ?: $legacy_start,
							'mode'       => get_post_meta( $rule_id, '_wbam_effective_whole_day', true ) ? 'whole_day' : 'hours',
							'start_time' => (string) get_post_meta( $rule_id, '_wbam_effective_start_time', true ),
							'end_time'   => (string) get_post_meta( $rule_id, '_wbam_effective_end_time', true ),
						),
					);
				}
			}

			foreach ( (array) $ranges as $range ) {
				if ( ! is_array( $range ) ) {
					continue;
				}
				$range_start = isset( $range['start'] ) ? (string) $range['start'] : '';
				$range_end   = isset( $range['end'] ) ? (string) $range['end'] : $range_start;
				if ( $range_start && $date < $range_start ) {
					continue;
				}
				if ( $range_end && $date > $range_end ) {
					continue;
				}

				$mode = isset( $range['mode'] ) && in_array( (string) $range['mode'], array( 'hours', 'set_hours' ), true ) ? 'hours' : 'whole_day';
				$start_time = 'whole_day' === $mode ? '00:00' : (string) ( $range['start_time'] ?? '08:00' );
				$end_time   = 'whole_day' === $mode ? '24:00' : (string) ( $range['end_time'] ?? '17:00' );
				if ( '24:00' !== $end_time && ! $this->valid_time( $end_time ) ) {
					$end_time = '17:00';
				}
				if ( ! $this->valid_time( $start_time ) ) {
					$start_time = '00:00';
				}

				$window_start = $day->setTime( (int) substr( $start_time, 0, 2 ), 0 );
				$window_end   = '24:00' === $end_time
					? $day->modify( '+1 day' )->setTime( 0, 0 )
					: $day->setTime( (int) substr( $end_time, 0, 2 ), 0 );
				if ( $window_end <= $window_start ) {
					$window_end = $window_end->modify( '+1 day' );
				}

				$cursor = $window_start;
				$guard  = 0;
				while ( $cursor < $window_end && $guard < 1440 ) {
					$guard++;
					$candidate_end = $cursor->add( new DateInterval( 'PT' . $duration . 'M' ) );
					if ( $candidate_end > $window_end ) {
						break;
					}
					$candidates[ $cursor->format( 'H:i' ) ] = true;
					$cursor = $cursor->add( new DateInterval( 'PT' . $interval . 'M' ) );
				}
			}
		}

		$catalog_source = array();

		if ( ! $has_special_available_rule ) {
			$catalog_source = $this->resolve_catalog_availability( $scope_context );

			if ( ! empty( $catalog_source['configured'] ) ) {
				$this->add_catalog_schedule_candidates(
					$candidates,
					$catalog_source,
					$day,
					$date,
					$duration,
					$this->item_booking_interval( $item_id, $duration, 60 )
				);
			}
		}

		$times = array_keys( $candidates );
		sort( $times, SORT_STRING );

		$slots      = array();
		$rejections = array();

		foreach ( $times as $time ) {
			$check = $request;
			$check['location_id']          = $location_id;
			$check['item_id']              = $item_id;
			$check['resource_id']          = $resource_id;
			$check['option_key']           = $option_key;
			$check['date']                 = $date;
			$check['start_time']           = $time;
			$check['duration']             = $duration;
			$check['reservation_required'] = true;
			$check['include_conflict_details'] = false;

			if ( ! $has_special_available_rule && ! empty( $catalog_source['configured'] ) ) {
				$check['_wbam_prevalidated_catalog']        = true;
				$check['_wbam_prevalidated_catalog_source'] = $catalog_source;
			}

			try {
				$result = $this->evaluate( $check );
			} catch ( \Throwable $error ) {
				$code = 'candidate_evaluation_error';
				if ( ! isset( $rejections[ $code ] ) ) {
					$rejections[ $code ] = array(
						'count'   => 0,
						'message' => __( 'WBAM could not evaluate one or more generated start times. Check the WordPress/PHP error log for the exact runtime error.', 'jmdl-web-booking-availability-manager' ),
					);
				}
				$rejections[ $code ]['count']++;
				continue;
			}

			if ( empty( $result['available'] ) ) {
				$code = isset( $result['code'] ) ? sanitize_key( (string) $result['code'] ) : 'unavailable';
				if ( ! isset( $rejections[ $code ] ) ) {
					$rejections[ $code ] = array(
						'count'   => 0,
						'message' => isset( $result['message'] ) ? sanitize_text_field( (string) $result['message'] ) : '',
					);
					if ( 'unavailable_rule' === $code && ! empty( $result['winning_rule'] ) && is_array( $result['winning_rule'] ) ) {
						$rejections[ $code ]['winning_rule'] = $result['winning_rule'];
					}
				}
				$rejections[ $code ]['count']++;
				continue;
			}

			$slot_start = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $time, $timezone );
			$slot_end   = $slot_start ? $slot_start->add( new DateInterval( 'PT' . $duration . 'M' ) ) : null;

			$start_label = $slot_start ? wp_date( get_option( 'time_format' ), $slot_start->getTimestamp(), $timezone ) : $time;
			$end_label   = $slot_end ? wp_date( get_option( 'time_format' ), $slot_end->getTimestamp(), $timezone ) : '';

			$slots[] = array(
				'value'       => $time,
				'label'       => $start_label,
				'end'         => $slot_end ? $slot_end->format( 'H:i' ) : '',
				'end_label'   => $end_label,
				'range_label' => $end_label ? $start_label . ' - ' . $end_label : $start_label,
			);
		}

		$diagnostic = array(
			'candidate_count' => count( $times ),
			'rejections'      => $rejections,
			'schedule_layer'  => $has_special_available_rule ? 'special_rule' : 'catalog',
		);

		if ( $has_special_available_rule && $special_rule_winner ) {
			$diagnostic['special_rule'] = array(
				'id'          => absint( $special_rule_winner['id'] ?? 0 ),
				'title'       => (string) ( $special_rule_winner['title'] ?? '' ),
				'specificity' => absint( $special_rule_winner['specificity'] ?? 0 ),
				'priority'    => absint( $special_rule_winner['priority'] ?? 0 ),
			);
		}

		if ( ! $has_special_available_rule && isset( $catalog_source ) && is_array( $catalog_source ) ) {
			$diagnostic['catalog_source'] = array(
				'source'    => isset( $catalog_source['source'] ) ? (string) $catalog_source['source'] : '',
				'source_id' => isset( $catalog_source['source_id'] ) ? absint( $catalog_source['source_id'] ) : 0,
				'title'     => isset( $catalog_source['title'] ) ? (string) $catalog_source['title'] : '',
				'configured'=> ! empty( $catalog_source['configured'] ),
			);
		}

		if ( ! $slots && ! $times ) {
			$diagnostic['primary_code'] = $has_special_available_rule ? 'special_rule_no_schedule_candidates' : 'no_schedule_candidates';
			$diagnostic['primary_message'] = $has_special_available_rule
				? __( 'A matching Special Availability Rule overrides the Catalog schedule, but it has no valid start time for this date.', 'jmdl-web-booking-availability-manager' )
				: ( ! empty( $diagnostic['catalog_source']['title'] )
					? sprintf(
						/* translators: %s: Catalog schedule source title. */
						__( 'WBAM selected the %s Catalog availability schedule, but it produced no valid start time for this date.', 'jmdl-web-booking-availability-manager' ),
						$diagnostic['catalog_source']['title']
					)
					: __( 'No configured Catalog weekly availability schedule could be resolved for this selection.', 'jmdl-web-booking-availability-manager' ) );
			if ( ! $has_special_available_rule && isset( $catalog_source ) && is_array( $catalog_source ) ) {
				$diagnostic['catalog_source'] = array(
					'source'     => isset( $catalog_source['source'] ) ? (string) $catalog_source['source'] : '',
					'source_id'  => isset( $catalog_source['source_id'] ) ? absint( $catalog_source['source_id'] ) : 0,
					'title'      => isset( $catalog_source['title'] ) ? (string) $catalog_source['title'] : '',
					'skipped_empty_overrides' => isset( $catalog_source['skipped_empty_overrides'] ) && is_array( $catalog_source['skipped_empty_overrides'] ) ? $catalog_source['skipped_empty_overrides'] : array(),
				);
			}
		} elseif ( ! $slots && $rejections ) {
			uasort(
				$rejections,
				static function ( array $left, array $right ): int {
					return absint( $right['count'] ?? 0 ) <=> absint( $left['count'] ?? 0 );
				}
			);
			$primary_code = (string) array_key_first( $rejections );
			$primary      = $rejections[ $primary_code ];
			$diagnostic['primary_code']    = $primary_code;
			$diagnostic['primary_message'] = isset( $primary['message'] ) ? (string) $primary['message'] : '';
		}

		return array(
			'success'    => true,
			'code'       => $slots ? 'slots_available' : 'no_slots',
			'message'    => $slots
				? __( 'Available start times loaded.', 'jmdl-web-booking-availability-manager' )
				: ( ! empty( $diagnostic['primary_message'] )
					? $diagnostic['primary_message']
					: __( 'No available start times were found for this date and selection.', 'jmdl-web-booking-availability-manager' ) ),
			'date'       => $date,
			'slots'      => $slots,
			'diagnostic' => $diagnostic,
		);
	}


	/**
	 * Return dates that contain at least one complete available slot for the
	 * selected duration and booking context.
	 *
	 * @param array<string,mixed> $request Selector context.
	 *
	 * @return array<string,mixed>
	 */

	/** Return a compact calendar badge when any active Core Price Discount matches this date/item/location. */
	private function discount_badge_for_date( string $date, array $request ): string {
		$item_id = absint( $request['item_id'] ?? 0 );
		$location_id = absint( $request['location_id'] ?? 0 );
		if ( ! $location_id && $item_id ) {
			$location_id = absint( get_post_meta( $item_id, '_wbam_location_id', true ) );
		}
		if ( ! $item_id || ! $location_id || ! $date ) { return ''; }
		$matches = array();
		foreach ( get_posts( array( 'post_type' => \WBAM\Pricing\PostTypes::RULE, 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $rule ) {
			$id = absint( $rule->ID );
			if ( '1' !== (string) get_post_meta( $id, '_wbam_price_show_badge', true ) ) { continue; }
			$locations = get_post_meta( $id, '_wbam_price_location_ids', true );
			$items = get_post_meta( $id, '_wbam_price_item_ids', true );
			if ( is_array( $locations ) && $locations && ! in_array( $location_id, array_map( 'absint', $locations ), true ) ) { continue; }
			if ( is_array( $items ) && $items && ! in_array( $item_id, array_map( 'absint', $items ), true ) ) { continue; }
			$start = (string) get_post_meta( $id, '_wbam_price_effective_start', true );
			$end = (string) get_post_meta( $id, '_wbam_price_effective_end', true );
			if ( $start && $date < $start ) { continue; }
			if ( $end && $date > $end ) { continue; }
			$days = get_post_meta( $id, '_wbam_price_days', true );
			if ( is_array( $days ) && $days ) {
				$day = strtolower( wp_date( 'l', strtotime( $date ) ) );
				if ( ! in_array( $day, $days, true ) ) { continue; }
			}
			$matches[] = array( 'id' => $id, 'priority' => absint( get_post_meta( $id, '_wbam_price_priority', true ) ) );
		}
		if ( ! $matches ) { return ''; }
		usort( $matches, static function( $a, $b ) { return $b['priority'] <=> $a['priority']; } );
		$id = absint( $matches[0]['id'] );
		$mode = sanitize_key( (string) get_post_meta( $id, '_wbam_price_mode', true ) );
		$value = max( 0, (float) get_post_meta( $id, '_wbam_price_amount', true ) );
		if ( 'discount_percent' === $mode ) { return '-' . rtrim( rtrim( number_format( $value, 2, '.', '' ), '0' ), '.' ) . '%'; }
		if ( 'discount_fixed' === $mode ) { $decimals = ( floor( $value ) === $value ) ? 0 : 2; return '-₱' . number_format_i18n( $value, $decimals ); }
		return '';
	}

	public function available_dates( array $request ): array {
		$timezone   = wp_timezone();
		$start_date = isset( $request['start_date'] ) ? sanitize_text_field( (string) $request['start_date'] ) : wp_date( 'Y-m-d', null, $timezone );
		$days       = min( 120, max( 1, absint( isset( $request['days'] ) ? $request['days'] : 90 ) ) );

		if ( ! $this->valid_date( $start_date ) ) {
			$start_date = wp_date( 'Y-m-d', null, $timezone );
		}

		$cursor      = DateTimeImmutable::createFromFormat( '!Y-m-d', $start_date, $timezone );
		$dates         = array();
		$calendar_days = array();
		$diagnostics   = array();

		if ( ! $cursor ) {
			return array(
				'success' => false,
				'code'    => 'invalid_start_date',
				'message' => __( 'WBAM could not determine the availability date range.', 'jmdl-web-booking-availability-manager' ),
				'dates'   => array(),
			);
		}

		for ( $i = 0; $i < $days; $i++ ) {
			$date = $cursor->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
			$slot_request         = $request;
			$slot_request['date'] = $date;

			$calendar_days[ $date ] = $this->blocked_visual_for_date( $date, $request );

			$discount_badge = $this->discount_badge_for_date( $date, $request );
			if ( $discount_badge ) {
				$calendar_days[ $date ]['discount_label'] = $discount_badge;
			}

			try {
				$slots = $this->available_slots( $slot_request );
			} catch ( \Throwable $error ) {
				continue;
			}

			if ( empty( $slots['slots'] ) ) {
				if ( empty( $calendar_days[ $date ]['block_reason'] ) && ! empty( $slots['diagnostic']['rejections']['unavailable_rule'] ) ) {
					$unavailable = $slots['diagnostic']['rejections']['unavailable_rule'];
					$winner      = isset( $unavailable['winning_rule'] ) && is_array( $unavailable['winning_rule'] ) ? $unavailable['winning_rule'] : array();
					$rule_id     = absint( $winner['id'] ?? 0 );
					$reason      = $rule_id ? sanitize_key( (string) get_post_meta( $rule_id, '_wbam_rule_reason', true ) ) : '';
					$labels      = array(
						'holiday'       => __( 'Holiday', 'jmdl-web-booking-availability-manager' ),
						'maintenance'   => __( 'Maintenance', 'jmdl-web-booking-availability-manager' ),
						'private_event' => __( 'Private event', 'jmdl-web-booking-availability-manager' ),
						'closure'       => __( 'General closure', 'jmdl-web-booking-availability-manager' ),
						'weather'       => __( 'Weather closure', 'jmdl-web-booking-availability-manager' ),
						'other'         => __( 'Other', 'jmdl-web-booking-availability-manager' ),
					);
					$calendar_days[ $date ] = array_merge(
						$calendar_days[ $date ],
						array(
							'block_title'     => sanitize_text_field( (string) ( $winner['title'] ?? '' ) ),
							'block_reason'    => $labels[ $reason ] ?? __( 'Unavailable', 'jmdl-web-booking-availability-manager' ),
							'block_full_day'  => true,
							'block_start_pct' => 0,
							'block_end_pct'   => 100,
							'block_time'      => __( 'Whole day', 'jmdl-web-booking-availability-manager' ),
						)
					);
				}
				$primary_code = isset( $slots['diagnostic']['primary_code'] )
					? sanitize_key( (string) $slots['diagnostic']['primary_code'] )
					: sanitize_key( isset( $slots['code'] ) ? (string) $slots['code'] : 'no_slots' );
				$primary_message = isset( $slots['diagnostic']['primary_message'] )
					? sanitize_text_field( (string) $slots['diagnostic']['primary_message'] )
					: sanitize_text_field( isset( $slots['message'] ) ? (string) $slots['message'] : '' );

				if ( ! isset( $diagnostics[ $primary_code ] ) ) {
					$diagnostics[ $primary_code ] = array(
						'count'   => 0,
						'message' => $primary_message,
					);
				}
				$diagnostics[ $primary_code ]['count']++;
				continue;
			}

			$date_obj = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $timezone );
			$candidate_count = isset( $slots['diagnostic']['candidate_count'] ) ? absint( $slots['diagnostic']['candidate_count'] ) : count( $slots['slots'] );
			$slot_count      = count( $slots['slots'] );

			// Capacity fill represents real reservation pressure only. Do not treat
			// elapsed time, minimum notice, blocked dates, or other policy rejections
			// as "booked" capacity.
			$conflict_count = 0;
			$rejections = isset( $slots['diagnostic']['rejections'] ) && is_array( $slots['diagnostic']['rejections'] )
				? $slots['diagnostic']['rejections']
				: array();
			foreach ( array( 'booking_conflict', 'resource_quantity_conflict' ) as $conflict_code ) {
				if ( isset( $rejections[ $conflict_code ]['count'] ) ) {
					$conflict_count += absint( $rejections[ $conflict_code ]['count'] );
				}
			}
			$occupied_pct  = $candidate_count > 0 ? min( 100, max( 0, (int) round( ( $conflict_count / $candidate_count ) * 100 ) ) ) : 0;
			$available_pct = max( 0, 100 - $occupied_pct );

			// Scale a partial unavailable-rule fill against the actual candidate
			// start times for this date, not against a 24-hour clock. This keeps a
			// two-hour maintenance block visually equal to two one-hour booking
			// slots in the calendar capacity stack.
			if (
				empty( $calendar_days[ $date ]['block_full_day'] )
				&& ! empty( $calendar_days[ $date ]['block_reason'] )
				&& $candidate_count > 0
				&& isset( $rejections['unavailable_rule']['count'] )
			) {
				$blocked_candidate_count = min( $candidate_count, absint( $rejections['unavailable_rule']['count'] ) );
				$calendar_days[ $date ]['block_size_pct'] = min( 100, max( 0, round( ( $blocked_candidate_count / $candidate_count ) * 100, 2 ) ) );
			}

			$calendar_days[ $date ]['available']       = true;
			$calendar_days[ $date ]['slot_count']      = $slot_count;
			$calendar_days[ $date ]['candidate_count'] = $candidate_count;
			$calendar_days[ $date ]['occupied_pct']    = $occupied_pct;

			$dates[]  = array(
				'value'           => $date,
				'label'           => $date_obj ? wp_date( get_option( 'date_format' ), $date_obj->getTimestamp(), $timezone ) : $date,
				'slot_count'      => $slot_count,
				'candidate_count' => $candidate_count,
				'available_pct'   => $available_pct,
				'occupied_pct'    => $occupied_pct,
			);
		}

		$primary_code    = '';
		$primary_message = '';

		if ( ! $dates && $diagnostics ) {
			uasort(
				$diagnostics,
				static function ( array $left, array $right ): int {
					return absint( $right['count'] ?? 0 ) <=> absint( $left['count'] ?? 0 );
				}
			);
			$primary_code = (string) array_key_first( $diagnostics );
			$primary      = $diagnostics[ $primary_code ];
			$primary_message = isset( $primary['message'] ) ? (string) $primary['message'] : '';
		}

		return array(
			'success' => true,
			'code'    => $dates ? 'dates_available' : 'no_dates',
			'message' => $dates
				? __( 'Available booking dates loaded.', 'jmdl-web-booking-availability-manager' )
				: ( $primary_message
					? $primary_message
					: __( 'No dates with a complete available time block were found for this duration.', 'jmdl-web-booking-availability-manager' ) ),
			'dates'         => $dates,
			'calendar_days' => array_values( $calendar_days ),
			'diagnostic'    => array(
				'primary_code'    => $primary_code,
				'primary_message' => $primary_message,
				'reasons'         => $diagnostics,
			),
		);
	}

	/**
	 * Normalize and validate the basic request.
	 *
	 * @param array<string,mixed> $request  Submitted request.
	 * @param DateTimeZone        $timezone WordPress timezone.
	 *
	 * @return array<string,mixed>
	 */
	private function normalize_request( array $request, DateTimeZone $timezone ): array {
		$location_id = absint( isset( $request['location_id'] ) ? $request['location_id'] : 0 );
		$item_id     = absint( isset( $request['item_id'] ) ? $request['item_id'] : 0 );
		$resource_id = absint( isset( $request['resource_id'] ) ? $request['resource_id'] : 0 );
		$option_key  = isset( $request['option_key'] ) ? sanitize_title( (string) $request['option_key'] ) : '';

		if ( empty( $option_key ) && ! empty( $request['option'] ) ) {
			$option = sanitize_text_field( (string) $request['option'] );

			if ( false !== strpos( $option, '|' ) ) {
				list( $option_resource, $option_slug ) = array_pad( explode( '|', $option, 2 ), 2, '' );
				$option_resource = absint( $option_resource );
				$option_slug     = sanitize_title( $option_slug );

				if ( $option_resource ) {
					$resource_id = $option_resource;
				}

				$option_key = $option_slug;
			} else {
				$option_key = sanitize_title( $option );
			}
		}

		// The Core booking form intentionally hides Resource selection. Resolve
		// the item's single assigned Resource here so Holds/Bookings persist it
		// and cross-item conflicts work for items sharing that Resource.
		if ( ! $resource_id && $item_id ) {
			$resource_id = $this->infer_item_resource_id( $item_id, $location_id );
		}

		$date       = isset( $request['date'] ) ? sanitize_text_field( (string) $request['date'] ) : '';
		$start_time = isset( $request['start_time'] ) ? sanitize_text_field( (string) $request['start_time'] ) : '';
		$duration   = max( 1, absint( isset( $request['duration'] ) ? $request['duration'] : 60 ) );
		$resource_quantity = max( 1, absint( isset( $request['resource_quantity'] ) ? $request['resource_quantity'] : 1 ) );
		$exclude_booking_id = absint( isset( $request['exclude_booking_id'] ) ? $request['exclude_booking_id'] : 0 );
		$exclude_hold_id = absint( isset( $request['exclude_hold_id'] ) ? $request['exclude_hold_id'] : 0 );
		$reservation_required = ! isset( $request['reservation_required'] ) || (bool) $request['reservation_required'];
		$include_conflict_details = ! empty( $request['include_conflict_details'] );
		$services = isset( $request['services'] ) && is_array( $request['services'] )
			? $request['services']
			: array();

		if ( ! $this->valid_date( $date ) ) {
			return array(
				'error'   => 'invalid_date',
				'message' => __( 'Please enter a valid booking date.', 'jmdl-web-booking-availability-manager' ),
			);
		}

		if ( ! $this->valid_time( $start_time ) ) {
			return array(
				'error'   => 'invalid_time',
				'message' => __( 'Please enter a valid start time.', 'jmdl-web-booking-availability-manager' ),
			);
		}

		$start = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' ' . $start_time, $timezone );

		if ( ! $start ) {
			return array(
				'error'   => 'invalid_datetime',
				'message' => __( 'WBAM could not understand the requested date and time.', 'jmdl-web-booking-availability-manager' ),
			);
		}

		$end = $start->add( new DateInterval( 'PT' . $duration . 'M' ) );

		$item_location     = $item_id ? absint( get_post_meta( $item_id, '_wbam_location_id', true ) ) : 0;
		$resource_location = $resource_id ? absint( get_post_meta( $resource_id, '_wbam_location_id', true ) ) : 0;

		if ( ! $location_id ) {
			$location_id = $item_location ?: $resource_location;
		}

		$segments = $resource_id && $option_key
			? $this->get_option_segments( $resource_id, $option_key )
			: array();

		return array(
			'location_id'       => $location_id,
			'item_id'           => $item_id,
			'resource_id'       => $resource_id,
			'option_key'        => $option_key,
			'option_composite'  => $resource_id && $option_key ? $resource_id . '|' . $option_key : '',
			'segments'          => $segments,
			'date'              => $date,
			'start_time'        => $start_time,
			'duration'          => $duration,
			'start'             => $start,
			'end'               => $end,
			'admin_override'    => ! empty( $request['admin_override'] ),
			'resource_quantity' => $resource_quantity,
			'exclude_booking_id'=> $exclude_booking_id,
			'exclude_hold_id'   => $exclude_hold_id,
			'reservation_required' => $reservation_required,
			'include_conflict_details' => $include_conflict_details,
			'services'          => $services,
			'item_location_id'  => $item_location,
			'resource_location_id' => $resource_location,
		);
	}

	/**
	 * Validate selected Catalog records and their relationships.
	 *
	 * @param array<string,mixed> $context Normalized context.
	 *
	 * @return array<string,string>|null
	 */
	private function validate_catalog_context( array $context ): ?array {
		$types = array(
			'location_id' => CatalogPostTypes::LOCATION,
			'item_id'     => CatalogPostTypes::ITEM,
			'resource_id' => CatalogPostTypes::RESOURCE,
		);

		foreach ( $types as $key => $expected_type ) {
			$id = absint( $context[ $key ] );

			if ( ! $id ) {
				continue;
			}

			if ( get_post_type( $id ) !== $expected_type ) {
				return array(
					'code'    => 'invalid_catalog_record',
					'message' => __( 'One of the selected Catalog records is invalid.', 'jmdl-web-booking-availability-manager' ),
				);
			}

			if ( 'publish' !== get_post_status( $id ) ) {
				return array(
					'code'    => 'inactive_catalog_record',
					'message' => sprintf(
						/* translators: %s: Catalog title. */
						__( '“%s” is inactive and cannot be booked.', 'jmdl-web-booking-availability-manager' ),
						get_the_title( $id )
					),
				);
			}
		}

		$location_id      = absint( $context['location_id'] );
		$item_location    = absint( $context['item_location_id'] );
		$resource_location= absint( $context['resource_location_id'] );

		if ( $location_id && $item_location && $location_id !== $item_location ) {
			return array(
				'code'    => 'item_location_mismatch',
				'message' => __( 'The selected Bookable Item does not belong to the selected Location.', 'jmdl-web-booking-availability-manager' ),
			);
		}

		if ( $location_id && $resource_location && $location_id !== $resource_location ) {
			return array(
				'code'    => 'resource_location_mismatch',
				'message' => __( 'The selected Resource does not belong to the selected Location.', 'jmdl-web-booking-availability-manager' ),
			);
		}

		if ( $item_location && $resource_location && $item_location !== $resource_location ) {
			return array(
				'code'    => 'catalog_location_mismatch',
				'message' => __( 'The selected Bookable Item and Resource belong to different Locations.', 'jmdl-web-booking-availability-manager' ),
			);
		}

		$item_id     = absint( $context['item_id'] );
		$resource_id = absint( $context['resource_id'] );

		if ( $item_id && $resource_id ) {
			$item_resources = $this->id_list( $item_id, '_wbam_resource_ids' );

			if ( ! in_array( $resource_id, $item_resources, true ) ) {
				return array(
					'code'    => 'resource_not_assigned',
					'message' => __( 'The selected Resource is not assigned to the selected Bookable Item.', 'jmdl-web-booking-availability-manager' ),
				);
			}
		}

		$resource_id   = absint( $context['resource_id'] );
		$resource_mode = $resource_id ? (string) get_post_meta( $resource_id, '_wbam_resource_mode', true ) : '';

		if ( 'divisible' === $resource_mode && empty( $context['option_key'] ) && ! empty( $context['reservation_required'] ) ) {
			return array(
				'code'    => 'resource_option_required',
				'message' => __( 'Please select a court or hall option for this divisible Resource.', 'jmdl-web-booking-availability-manager' ),
			);
		}

		if ( ! empty( $context['option_key'] ) ) {
			if ( ! $resource_id ) {
				return array(
					'code'    => 'option_without_resource',
					'message' => __( 'A Resource must be selected before testing a Resource option.', 'jmdl-web-booking-availability-manager' ),
				);
			}

			if ( ! $this->resource_option_exists( $resource_id, (string) $context['option_key'] ) ) {
				return array(
					'code'    => 'invalid_resource_option',
					'message' => __( 'The selected Resource option does not exist.', 'jmdl-web-booking-availability-manager' ),
				);
			}

			if ( $item_id && ! $this->resource_option_allows_item( $resource_id, (string) $context['option_key'], $item_id ) ) {
				return array(
					'code'    => 'resource_option_not_assigned',
					'message' => __( 'The selected Resource option is not available for this Bookable Item.', 'jmdl-web-booking-availability-manager' ),
				);
			}
		}

		return null;
	}



	/**
	 * Apply Bookable Item booking terms on top of Availability Rule/Catalog constraints.
	 *
	 * Advanced Availability Rules still provide the schedule; Item terms provide the
	 * normal customer-facing booking policy.
	 *
	 * @param array<string,mixed> $winner Winning availability definition.
	 */
	private function apply_item_booking_terms( array $winner, int $item_id, int $duration ): array {
		if ( ! $item_id ) {
			return $winner;
		}

		$min_duration = absint( get_post_meta( $item_id, '_wbam_item_min_duration_minutes', true ) );
		$max_duration = absint( get_post_meta( $item_id, '_wbam_item_max_duration_minutes', true ) );
		$min_advance  = $this->item_advance_minutes( $item_id, 'min' );
		$max_advance  = $this->item_advance_minutes( $item_id, 'max' );

		if ( $min_duration > 0 ) {
			$winner['minimum_duration'] = max( absint( $winner['minimum_duration'] ?? 1 ), $min_duration );
		}
		if ( $max_duration > 0 ) {
			$current_max = absint( $winner['maximum_duration'] ?? 0 );
			$winner['maximum_duration'] = $current_max > 0 ? min( $current_max, $max_duration ) : $max_duration;
		}

		if ( $min_advance > 0 ) {
			$winner['minimum_notice_minutes'] = max( absint( $winner['minimum_notice_minutes'] ?? 0 ), $min_advance );
		}
		if ( $max_advance > 0 ) {
			$winner['maximum_advance_minutes'] = $max_advance;
		}

		$winner['booking_interval'] = $this->item_booking_interval(
			$item_id,
			$duration,
			60
		);
		$winner['align_start_times'] = true;

		return $winner;
	}

	private function item_booking_interval( int $item_id, int $duration, int $fallback ): int {
		if ( $item_id ) {
			$minimum = max( 60, absint( get_post_meta( $item_id, '_wbam_item_min_duration_minutes', true ) ) ?: 60 );
			$maximum = absint( get_post_meta( $item_id, '_wbam_item_max_duration_minutes', true ) );
			// A fixed duration (minimum = maximum) always advances by that duration.
			// Example: 2 hours produces 8-10, 10-12, 12-2 rather than hourly starts.
			if ( $maximum > 0 && $minimum === $maximum ) {
				return max( 30, $duration );
			}
		}

		if ( $item_id && get_post_meta( $item_id, '_wbam_item_increment_by_duration', true ) ) {
			return max( 30, $duration );
		}

		if ( $item_id ) {
			$mode = sanitize_key( (string) get_post_meta( $item_id, '_wbam_catalog_availability_mode', true ) );

			if ( 'override' === $mode ) {
				$item_step = absint( get_post_meta( $item_id, '_wbam_catalog_slot_step_minutes', true ) );
				if ( in_array( $item_step, array( 30, 60 ), true ) ) {
					return $item_step;
				}
			}

			$location_id = absint( get_post_meta( $item_id, '_wbam_location_id', true ) );
			if ( $location_id ) {
				$location_step = absint( get_post_meta( $location_id, '_wbam_catalog_slot_step_minutes', true ) );
				if ( in_array( $location_step, array( 30, 60 ), true ) ) {
					return $location_step;
				}
			}
		}

		$fallback = absint( $fallback );
		return in_array( $fallback, array( 30, 60 ), true ) ? $fallback : 60;
	}

	private function item_advance_minutes( int $item_id, string $kind ): int {
		$value = absint( get_post_meta( $item_id, '_wbam_item_' . $kind . '_advance_value', true ) );
		$unit  = (string) get_post_meta( $item_id, '_wbam_item_' . $kind . '_advance_unit', true );

		if ( ! $value ) {
			return 0;
		}

		switch ( $unit ) {
			case 'hours':
				return $value * 60;
			case 'weeks':
				return $value * 7 * 24 * 60;
			case 'months':
				return $value * 30 * 24 * 60;
			case 'days':
			default:
				return $value * 24 * 60;
		}
	}

	/**
	 * Resolve the effective Catalog schedule using:
	 * Bookable Item override > Location default.
	 *
	 * Resource records never provide weekly availability.
	 *
	 * @param array<string,mixed> $context Request context.
	 *
	 * @return array<string,mixed>
	 */
	private function resolve_catalog_availability( array $context ): array {
		$item_id     = absint( isset( $context['item_id'] ) ? $context['item_id'] : 0 );
		$resource_id = absint( isset( $context['resource_id'] ) ? $context['resource_id'] : 0 );
		$location_id = absint( isset( $context['location_id'] ) ? $context['location_id'] : 0 );

		/*
		 * Availability hierarchy:
		 * 1. Bookable Item override, when explicitly configured with enabled hours.
		 * 2. Location weekly availability.
		 * 3. Special Availability Rules are evaluated separately and take precedence.
		 *
		 * Resources deliberately do NOT own weekly availability. They only control
		 * physical capacity, divisible segments/options, and conflict behavior.
		 */
		if ( $item_id ) {
			$item_mode = sanitize_key( (string) get_post_meta( $item_id, '_wbam_catalog_availability_mode', true ) );
			if ( 'override' === $item_mode ) {
				$item_source = $this->catalog_availability_source( 'item', $item_id );
				if ( $this->catalog_schedule_has_hours( $item_source['schedule'] ) ) {
					return $item_source;
				}
			}
		}

		if ( $item_id ) {
			/*
			 * The Bookable Item owns the Catalog location relationship. Do not let
			 * a Resource silently choose a different schedule source. Resource
			 * location is validated separately by validate_catalog_context().
			 */
			$item_location = absint( get_post_meta( $item_id, '_wbam_location_id', true ) );
			if ( $item_location ) {
				$location_id = $item_location;
			}
		} elseif ( ! $location_id && $resource_id ) {
			/* Backward-compatible tester context when no Bookable Item is supplied. */
			$location_id = absint( get_post_meta( $resource_id, '_wbam_location_id', true ) );
		}

		if ( $location_id ) {
			$location_source = $this->catalog_availability_source( 'location', $location_id );
			if ( $this->catalog_schedule_has_hours( $location_source['schedule'] ) ) {
				return $location_source;
			}
		}

		return array(
			'configured' => false,
			'source'     => '',
			'source_id'  => 0,
			'title'      => '',
			'schedule'   => array(),
		);
	}


	/**
	 * Return true only when a Catalog schedule contains at least one enabled,
	 * valid time period. Empty override records must not block inheritance.
	 *
	 * @param mixed $schedule Stored weekly schedule.
	 */
	/**
	 * Normalize Catalog weekly availability from current and legacy shapes.
	 *
	 * Current shape:
	 * monday => [ enabled => true, periods => [ [start,end,next_day] ] ]
	 *
	 * Legacy/alternate shape supported here:
	 * [ [ day => monday, enabled => true, start => 08:00, end => 17:00 ] ]
	 * or a keyed day row containing start/end directly.
	 *
	 * @param mixed $schedule Stored schedule.
	 * @return array<string,array<string,mixed>>
	 */
	/**
	 * Normalize Catalog time values saved by current and earlier WBAM builds.
	 *
	 * @param mixed $value Raw time value.
	 */
	private function normalize_catalog_time( $value ): string {
		$value = trim( sanitize_text_field( (string) $value ) );

		if ( $this->valid_time( $value ) ) {
			return $value;
		}

		foreach ( array( 'g:i a', 'h:i a', 'g:i A', 'h:i A', 'g a', 'h a', 'g A', 'h A' ) as $format ) {
			$parsed = DateTimeImmutable::createFromFormat( '!' . $format, $value, wp_timezone() );
			if ( $parsed instanceof DateTimeImmutable ) {
				return $parsed->format( 'H:i' );
			}
		}

		return '';
	}

	private function normalize_catalog_weekly_schedule( $schedule ): array {
		if ( ! is_array( $schedule ) ) {
			return array();
		}

		$days = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
		$out  = array();
		foreach ( $days as $day ) {
			$out[ $day ] = array( 'enabled' => false, 'periods' => array() );
		}

		foreach ( $schedule as $key => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$day = is_string( $key ) ? sanitize_key( $key ) : '';
			if ( isset( $row['day'] ) ) {
				$day = sanitize_key( (string) $row['day'] );
			}
			if ( ! in_array( $day, $days, true ) ) {
				continue;
			}

			$enabled = array_key_exists( 'enabled', $row ) ? ! empty( $row['enabled'] ) : true;
			$periods = array();
			$raw_periods = array();

			foreach ( array( 'periods', 'hours', 'slots', 'ranges' ) as $period_key ) {
				if ( ! empty( $row[ $period_key ] ) && is_array( $row[ $period_key ] ) ) {
					$raw_periods = $row[ $period_key ];
					break;
				}
			}

			if ( ! $raw_periods ) {
				$raw_periods = array( $row );
			}

			foreach ( $raw_periods as $period ) {
				if ( ! is_array( $period ) ) {
					continue;
				}

				$start_raw = $period['start'] ?? $period['start_time'] ?? $period['from'] ?? $period['open'] ?? '';
				$end_raw   = $period['end'] ?? $period['end_time'] ?? $period['to'] ?? $period['close'] ?? '';
				$start     = $this->normalize_catalog_time( $start_raw );
				$end       = $this->normalize_catalog_time( $end_raw );

				if ( '' === $start || '' === $end ) {
					continue;
				}

				$periods[] = array(
					'start'    => $start,
					'end'      => $end,
					'next_day' => ! empty( $period['next_day'] ) || ! empty( $period['ends_next_day'] ),
				);
			}

			$out[ $day ] = array(
				'enabled' => $enabled && ! empty( $periods ),
				'periods' => $periods,
			);
		}

		return $out;
	}

	private function catalog_schedule_has_hours( $schedule ): bool {
		$schedule = $this->normalize_catalog_weekly_schedule( $schedule );
		if ( ! $schedule ) {
			return false;
		}

		foreach ( $schedule as $row ) {
			if ( ! is_array( $row ) || empty( $row['enabled'] ) || empty( $row['periods'] ) || ! is_array( $row['periods'] ) ) {
				continue;
			}

			foreach ( $row['periods'] as $period ) {
				if ( ! is_array( $period ) ) {
					continue;
				}

				$start = isset( $period['start'] ) ? (string) $period['start'] : '';
				$end   = isset( $period['end'] ) ? (string) $period['end'] : '';

				if ( $this->valid_time( $start ) && $this->valid_time( $end ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function catalog_availability_source( string $source, int $source_id ): array {
		$schedule = get_post_meta( $source_id, '_wbam_catalog_weekly_schedule', true );
		$schedule = $this->normalize_catalog_weekly_schedule( $schedule );

		return array(
			'configured' => true,
			'source'     => $source,
			'source_id'  => $source_id,
			'title'      => get_the_title( $source_id ),
			'schedule'   => $schedule,
		);
	}

	/**
	 * Match a normalized request to the resolved Catalog schedule.
	 *
	 * @param array<string,mixed> $context Normalized request.
	 *
	 * @return array<string,mixed>
	 */
	private function catalog_availability_match( array $context ): array {
		$source = $this->resolve_catalog_availability( $context );

		if ( empty( $source['configured'] ) ) {
			return $source + array( 'matches' => false );
		}

		foreach ( array( $context['start']->modify( '-1 day' ), $context['start'] ) as $base_date ) {
			$day_key = strtolower( $base_date->format( 'l' ) );
			$row     = isset( $source['schedule'][ $day_key ] ) && is_array( $source['schedule'][ $day_key ] )
				? $source['schedule'][ $day_key ]
				: array();

			if ( empty( $row['enabled'] ) || empty( $row['periods'] ) || ! is_array( $row['periods'] ) ) {
				continue;
			}

			foreach ( $row['periods'] as $period ) {
				if ( ! is_array( $period ) ) {
					continue;
				}

				$start_time = isset( $period['start'] ) && $this->valid_time( (string) $period['start'] )
					? (string) $period['start']
					: '';
				$end_time = isset( $period['end'] ) && $this->valid_time( (string) $period['end'] )
					? (string) $period['end']
					: '';

				if ( '' === $start_time || '' === $end_time ) {
					continue;
				}

				$window_start = $base_date->setTime(
					(int) substr( $start_time, 0, 2 ),
					(int) substr( $start_time, 3, 2 )
				);
				$window_end = $base_date->setTime(
					(int) substr( $end_time, 0, 2 ),
					(int) substr( $end_time, 3, 2 )
				);

				if ( ! empty( $period['next_day'] ) || $window_end <= $window_start ) {
					$window_end = $window_end->modify( '+1 day' );
				}

				if ( $context['start'] >= $window_start && $context['end'] <= $window_end ) {
					return $source + array(
						'matches'      => true,
						'window_start' => $window_start->format( DATE_ATOM ),
						'window_end'   => $window_end->format( DATE_ATOM ),
					);
				}
			}
		}

		return $source + array( 'matches' => false );
	}

	/**
	 * Create an Availability-Rule-compatible winner from Catalog availability.
	 *
	 * @param array<string,mixed> $source Matched Catalog availability.
	 *
	 * @return array<string,mixed>
	 */
	private function catalog_availability_winner( array $source ): array {
		$label = isset( $source['title'] ) && $source['title']
			? (string) $source['title']
			: __( 'Catalog weekly availability', 'jmdl-web-booking-availability-manager' );

		return array(
			'id'                   => 0,
			'title'                => $label,
			'effect'               => 'available',
			'priority'             => 0,
			'specificity'          => 'item' === $source['source'] ? 10000 : 100,
			'minimum_duration'     => 1,
			'maximum_duration'     => 0,
			'booking_interval'     => 60,
			'minimum_notice_hours' => 0,
			'maximum_advance_days' => 0,
			'align_start_times'    => true,
			'allow_admin_override' => false,
			'window_start'         => (string) $source['window_start'],
			'window_end'           => (string) $source['window_end'],
			'scope'                => array( 'catalog-' . (string) $source['source'] ),
			'catalog_source'       => (string) $source['source'],
			'catalog_source_id'    => absint( $source['source_id'] ),
		);
	}

	/**
	 * Add selectable starts from the effective Catalog schedule.
	 *
	 * @param array<string,bool>   $candidates Candidate map.
	 * @param array<string,mixed>  $source Effective Catalog schedule.
	 * @param DateTimeImmutable    $day Selected day.
	 * @param string               $date Selected date string.
	 * @param int                  $duration Duration minutes.
	 * @param int                  $interval Start-time interval minutes.
	 */
	private function add_catalog_schedule_candidates( array &$candidates, array $source, DateTimeImmutable $day, string $date, int $duration, int $interval ): void {
		$schedule = isset( $source['schedule'] ) ? $this->normalize_catalog_weekly_schedule( $source['schedule'] ) : array();
		$interval = max( 1, $interval );

		foreach ( array( $day->modify( '-1 day' ), $day ) as $base_date ) {
			$day_key = strtolower( $base_date->format( 'l' ) );
			$row     = isset( $schedule[ $day_key ] ) && is_array( $schedule[ $day_key ] ) ? $schedule[ $day_key ] : array();

			if ( empty( $row['enabled'] ) || empty( $row['periods'] ) || ! is_array( $row['periods'] ) ) {
				continue;
			}

			foreach ( $row['periods'] as $period ) {
				if ( ! is_array( $period ) ) {
					continue;
				}

				$start_time = isset( $period['start'] ) && $this->valid_time( (string) $period['start'] )
					? (string) $period['start']
					: '';
				$end_time = isset( $period['end'] ) && $this->valid_time( (string) $period['end'] )
					? (string) $period['end']
					: '';

				if ( '' === $start_time || '' === $end_time ) {
					continue;
				}

				$window_start = $base_date->setTime(
					(int) substr( $start_time, 0, 2 ),
					(int) substr( $start_time, 3, 2 )
				);
				$window_end = $base_date->setTime(
					(int) substr( $end_time, 0, 2 ),
					(int) substr( $end_time, 3, 2 )
				);

				if ( ! empty( $period['next_day'] ) || $window_end <= $window_start ) {
					$window_end = $window_end->modify( '+1 day' );
				}

				$cursor = $window_start;
				$guard  = 0;

				while ( $cursor < $window_end && $guard < 1440 ) {
					$guard++;
					$candidate_end = $cursor->add( new DateInterval( 'PT' . $duration . 'M' ) );

					if ( $candidate_end > $window_end ) {
						break;
					}

					if ( $cursor->format( 'Y-m-d' ) === $date ) {
						$candidates[ $cursor->format( 'H:i' ) ] = true;
					}

					$cursor = $cursor->add( new DateInterval( 'PT' . $interval . 'M' ) );
				}
			}
		}
	}

	/**
	 * Find matching published Availability Rules.
	 *
	 * @param array<string,mixed> $context Request context.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function find_matching_rules( array $context ): array {
		$matches = array();

		foreach ( $this->get_posts( RulePostTypes::AVAILABILITY_RULE ) as $rule ) {
			if ( ! $this->effective_on_date( $rule->ID, (string) $context['date'] ) ) {
				continue;
			}

			$scope = $this->scope_match(
				$context,
				$this->id_list( $rule->ID, '_wbam_location_ids' ),
				$this->id_list( $rule->ID, '_wbam_item_ids' ),
				$this->id_list( $rule->ID, '_wbam_resource_ids' ),
				$this->string_list( $rule->ID, '_wbam_resource_option_keys' )
			);

			if ( ! $scope['matches'] ) {
				continue;
			}

			$effect      = (string) get_post_meta( $rule->ID, '_wbam_rule_effect', true );
			$effect      = 'unavailable' === $effect ? 'unavailable' : 'available';
			$time_match  = $this->rule_time_match( $rule->ID, $context, $effect );

			if ( ! $time_match['matches'] ) {
				continue;
			}

			$matches[] = array(
				'id'                    => $rule->ID,
				'title'                 => $rule->post_title,
				'effect'                => $effect,
				'priority'              => absint( get_post_meta( $rule->ID, '_wbam_rule_priority', true ) ),
				'specificity'           => $scope['specificity'],
				// Availability Rules define schedule/scope only in Core.
				// Booking policy is inherited from the Bookable Item.
				'minimum_duration'      => 1,
				'maximum_duration'      => 0,
				'booking_interval'      => 60,
				'minimum_notice_hours'  => 0,
				'maximum_advance_days'  => 0,
				'align_start_times'     => false,
				'allow_admin_override'  => false,
				'window_start'          => $time_match['window_start'],
				'window_end'            => $time_match['window_end'],
				'scope'                 => $scope['summary'],
			);
		}

		usort(
			$matches,
			static function ( array $left, array $right ): int {
				if ( $left['specificity'] !== $right['specificity'] ) {
					return $right['specificity'] <=> $left['specificity'];
				}

				if ( $left['priority'] !== $right['priority'] ) {
					return $right['priority'] <=> $left['priority'];
				}

				if ( $left['effect'] !== $right['effect'] ) {
					return 'unavailable' === $left['effect'] ? -1 : 1;
				}

				return $left['id'] <=> $right['id'];
			}
		);

		return $matches;
	}

	/**
	 * Frontend calendar metadata for the strongest Blocked Date affecting one day.
	 *
	 * @param string              $date YYYY-MM-DD.
	 * @param array<string,mixed> $request Availability request.
	 * @return array<string,mixed>
	 */
	private function blocked_visual_for_date( string $date, array $request ): array {
		$timezone = wp_timezone();
		$day_start = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $date . ' 00:00', $timezone );
		if ( ! $day_start ) { return array( 'value' => $date, 'available' => false ); }
		$day_end = $day_start->modify( '+1 day' );
		$item_id     = absint( $request['item_id'] ?? 0 );
		$location_id = absint( $request['location_id'] ?? 0 );
		if ( ! $location_id && $item_id ) {
			$location_id = absint( get_post_meta( $item_id, '_wbam_location_id', true ) );
		}
		$context = array(
			'location_id'     => $location_id,
			'item_id'         => $item_id,
			'resource_id'     => 0,
			'option_composite'=> '',
		);
		$matches = array();

		// Core Availability Rules are the primary closure source. Explicit dated
		// unavailable ranges are also exposed as frontend calendar visuals.
		foreach ( $this->get_posts( RulePostTypes::AVAILABILITY_RULE ) as $rule ) {
			if ( 'unavailable' !== (string) get_post_meta( $rule->ID, '_wbam_rule_effect', true ) ) { continue; }
			$scope = $this->scope_match(
				$context,
				$this->id_list( $rule->ID, '_wbam_location_ids' ),
				$this->id_list( $rule->ID, '_wbam_item_ids' ),
				array(), array()
			);
			if ( ! $scope['matches'] ) { continue; }
			$ranges = get_post_meta( $rule->ID, '_wbam_effective_ranges', true );
			// Older Core rules may only have the legacy single-range meta. The
			// availability evaluator already supports that format, so calendar
			// visuals must mirror the same fallback or a correctly blocked date
			// will look like a generic disabled day.
			if ( ! is_array( $ranges ) || ! $ranges ) {
				$legacy_start = (string) get_post_meta( $rule->ID, '_wbam_effective_start', true );
				$legacy_end   = (string) get_post_meta( $rule->ID, '_wbam_effective_end', true );
				if ( $legacy_start || $legacy_end ) {
					$legacy_whole = (bool) get_post_meta( $rule->ID, '_wbam_effective_whole_day', true );
					$ranges = array(
						array(
							'start'      => $legacy_start,
							'end'        => $legacy_end,
							'mode'       => $legacy_whole ? 'whole_day' : 'hours',
							'start_time' => (string) get_post_meta( $rule->ID, '_wbam_effective_start_time', true ),
							'end_time'   => (string) get_post_meta( $rule->ID, '_wbam_effective_end_time', true ),
						),
					);
				}
			}
			if ( ! is_array( $ranges ) || ! $ranges ) { continue; }
			foreach ( $ranges as $range ) {
				if ( ! is_array( $range ) ) { continue; }
				$from = (string) ( $range['start'] ?? '' );
				$to = (string) ( $range['end'] ?? '' );
				if ( $from && $date < $from ) { continue; }
				if ( $to && $date > $to ) { continue; }
				if ( ! $from && ! $to ) { continue; }
				$mode = ( isset( $range['mode'] ) && in_array( (string) $range['mode'], array( 'hours', 'set_hours' ), true ) ) ? 'hours' : 'whole_day';
				$start_minutes = 0; $end_minutes = 1440; $full_day = true;
				if ( 'hours' === $mode ) {
					$st = (string) ( $range['start_time'] ?? '08:00' );
					$et = (string) ( $range['end_time'] ?? '17:00' );
					$start_minutes = (int) substr( $st, 0, 2 ) * 60 + (int) substr( $st, 3, 2 );
					$end_minutes = (int) substr( $et, 0, 2 ) * 60 + (int) substr( $et, 3, 2 );
					if ( $end_minutes <= $start_minutes ) { $end_minutes = 1440; }
					$full_day = false;
				}
				$reason = sanitize_key( (string) get_post_meta( $rule->ID, '_wbam_rule_reason', true ) );
				$labels = array( 'holiday'=>__('Holiday','jmdl-web-booking-availability-manager'),'maintenance'=>__('Maintenance','jmdl-web-booking-availability-manager'),'private_event'=>__('Private event','jmdl-web-booking-availability-manager'),'closure'=>__('General closure','jmdl-web-booking-availability-manager'),'weather'=>__('Weather closure','jmdl-web-booking-availability-manager'),'other'=>__('Other','jmdl-web-booking-availability-manager') );
				$matches[] = array(
					'priority' => absint( get_post_meta( $rule->ID, '_wbam_rule_priority', true ) ),
					'specificity' => absint( $scope['specificity'] ?? 0 ),
					'block_title' => sanitize_text_field( $rule->post_title ),
					'block_reason' => $labels[$reason] ?? $labels['other'],
					'block_full_day' => $full_day,
					'block_start_pct' => round( ( $start_minutes / 1440 ) * 100, 2 ),
					'block_end_pct' => round( ( $end_minutes / 1440 ) * 100, 2 ),
					/* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
					'block_time' => $full_day ? __('Whole day','jmdl-web-booking-availability-manager') : sprintf('%02d:00–%02d:00',(int)floor($start_minutes/60),(int)floor($end_minutes/60)),
				);
				break;
			}
		}

		// Blocked Dates are a public Core rules feature and are enforced by the availability engine.
		foreach ( $this->get_posts( RulePostTypes::BLOCKED_DATE ) as $block ) {
			$scope = $this->scope_match(
				$context,
				$this->id_list( $block->ID, '_wbam_block_location_ids' ),
				$this->id_list( $block->ID, '_wbam_block_item_ids' ),
				$this->id_list( $block->ID, '_wbam_block_resource_ids' ),
				$this->string_list( $block->ID, '_wbam_block_resource_option_keys' )
			);
			if ( ! $scope['matches'] ) { continue; }
			foreach ( $this->blocked_intervals( $block->ID, $day_start ) as $interval ) {
				if ( ! $this->overlaps( $day_start, $day_end, $interval['start'], $interval['end'] ) ) { continue; }
				$start = $interval['start'] > $day_start ? $interval['start'] : $day_start;
				$end   = $interval['end'] < $day_end ? $interval['end'] : $day_end;
				$start_minutes = max( 0, min( 1440, (int) round( ( $start->getTimestamp() - $day_start->getTimestamp() ) / 60 ) ) );
				$end_minutes = max( 0, min( 1440, (int) round( ( $end->getTimestamp() - $day_start->getTimestamp() ) / 60 ) ) );
				$reason = sanitize_key( (string) get_post_meta( $block->ID, '_wbam_block_reason', true ) );
				$labels = array(
					'holiday' => __( 'Holiday', 'jmdl-web-booking-availability-manager' ),
					'maintenance' => __( 'Maintenance', 'jmdl-web-booking-availability-manager' ),
					'private_event' => __( 'Private event', 'jmdl-web-booking-availability-manager' ),
					'closure' => __( 'General closure', 'jmdl-web-booking-availability-manager' ),
					'weather' => __( 'Weather closure', 'jmdl-web-booking-availability-manager' ),
					'other' => __( 'Other', 'jmdl-web-booking-availability-manager' ),
				);
				$full_day = $start_minutes <= 0 && $end_minutes >= 1440;
				$matches[] = array(
					'priority' => absint( get_post_meta( $block->ID, '_wbam_block_priority', true ) ),
					'specificity' => absint( $scope['specificity'] ?? 0 ),
					'block_title' => sanitize_text_field( $block->post_title ),
					'block_reason' => $labels[ $reason ] ?? $labels['other'],
					'block_full_day' => $full_day,
					'block_start_pct' => round( ( $start_minutes / 1440 ) * 100, 2 ),
					'block_end_pct' => round( ( $end_minutes / 1440 ) * 100, 2 ),
					/* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
					'block_time' => $full_day ? __( 'Whole day', 'jmdl-web-booking-availability-manager' ) : sprintf( '%s–%s', wp_date( 'H:i', $start->getTimestamp(), $timezone ), wp_date( 'H:i', $end->getTimestamp(), $timezone ) ),
				);
				break;
			}
		}
		usort( $matches, static function( array $a, array $b ): int {
			$p = absint( $b['priority'] ?? 0 ) <=> absint( $a['priority'] ?? 0 );
			return 0 !== $p ? $p : absint( $b['specificity'] ?? 0 ) <=> absint( $a['specificity'] ?? 0 );
		} );
		$meta = array( 'value' => $date, 'available' => false );
		if ( $matches ) {
			$winner = $matches[0]; unset( $winner['priority'], $winner['specificity'] );
			$meta = array_merge( $meta, $winner );
		}
		return $meta;
	}

	/**
	 * Find matching published Blocked Dates.
	 *
	 * @param array<string,mixed> $context Request context.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function find_matching_blocked_dates( array $context ): array {
		$matches = array();

		foreach ( $this->get_posts( RulePostTypes::BLOCKED_DATE ) as $block ) {
			$scope = $this->scope_match(
				$context,
				$this->id_list( $block->ID, '_wbam_block_location_ids' ),
				$this->id_list( $block->ID, '_wbam_block_item_ids' ),
				$this->id_list( $block->ID, '_wbam_block_resource_ids' ),
				$this->string_list( $block->ID, '_wbam_block_resource_option_keys' )
			);

			if ( ! $scope['matches'] ) {
				continue;
			}

			$intervals = $this->blocked_intervals( $block->ID, $context['start'] );

			foreach ( $intervals as $interval ) {
				if ( $this->overlaps( $context['start'], $context['end'], $interval['start'], $interval['end'] ) ) {
					$matches[] = array(
						'id'                   => $block->ID,
						'title'                => $block->post_title,
						'reason'               => (string) get_post_meta( $block->ID, '_wbam_block_reason', true ),
						'priority'             => absint( get_post_meta( $block->ID, '_wbam_block_priority', true ) ),
						'specificity'          => $scope['specificity'],
						'allow_admin_override' => (bool) get_post_meta( $block->ID, '_wbam_block_allow_admin_override', true ),
						'start'                => $interval['start']->format( DATE_ATOM ),
						'end'                  => $interval['end']->format( DATE_ATOM ),
						'scope'                => $scope['summary'],
					);
					break;
				}
			}
		}

		usort(
			$matches,
			static function ( array $left, array $right ): int {
				if ( $left['specificity'] !== $right['specificity'] ) {
					return $right['specificity'] <=> $left['specificity'];
				}

				if ( $left['priority'] !== $right['priority'] ) {
					return $right['priority'] <=> $left['priority'];
				}

				return $left['id'] <=> $right['id'];
			}
		);

		return $matches;
	}

	/**
	 * Test assignment groups.
	 *
	 * Empty groups are wildcards. Non-empty groups are combined with AND logic.
	 *
	 * @param array<string,mixed> $context   Request context.
	 * @param int[]               $locations Location IDs.
	 * @param int[]               $items     Item IDs.
	 * @param int[]               $resources Resource IDs.
	 * @param string[]            $options   Composite Resource option keys.
	 *
	 * @return array<string,mixed>
	 */
	private function scope_match( array $context, array $locations, array $items, array $resources, array $options ): array {
		$checks = array(
			'location' => array( $locations, absint( $context['location_id'] ), 1 ),
			'item'     => array( $items, absint( $context['item_id'] ), 10 ),
			'resource' => array( $resources, absint( $context['resource_id'] ), 100 ),
			'option'   => array( $options, (string) $context['option_composite'], 1000 ),
		);

		$specificity = 0;
		$summary     = array();

		foreach ( $checks as $label => $data ) {
			list( $assigned, $selected, $weight ) = $data;

			if ( ! $assigned ) {
				continue;
			}

			if ( ! $selected || ! in_array( $selected, $assigned, true ) ) {
				return array(
					'matches'     => false,
					'specificity' => 0,
					'summary'     => array(),
				);
			}

			$specificity += $weight;
			$summary[]    = $label;
		}

		return array(
			'matches'     => true,
			'specificity' => $specificity,
			'summary'     => $summary,
		);
	}

	/**
	 * Test whether the requested period falls in a rule's configured schedule.
	 *
	 * @param int                 $rule_id Rule ID.
	 * @param array<string,mixed> $context Request context.
	 * @param string              $effect  available|unavailable.
	 *
	 * @return array<string,mixed>
	 */
	private function effective_time_match( int $rule_id, array $context, string $effect ): array {
		$ranges = get_post_meta( $rule_id, '_wbam_effective_ranges', true );
		if ( ! is_array( $ranges ) || ! $ranges ) {
			$legacy_start = (string) get_post_meta( $rule_id, '_wbam_effective_start', true );
			$legacy_end = (string) get_post_meta( $rule_id, '_wbam_effective_end', true );
			if ( '' === $legacy_start && '' === $legacy_end ) { return array( 'configured' => false, 'matches' => true ); }
			$legacy_whole = get_post_meta( $rule_id, '_wbam_effective_whole_day', true );
			$ranges = array( array(
				'start' => $legacy_start, 'end' => $legacy_end,
				'mode' => ( '' === $legacy_whole || (bool) $legacy_whole ) ? 'whole_day' : 'hours',
				'start_time' => (string) get_post_meta( $rule_id, '_wbam_effective_start_time', true ),
				'end_time' => (string) get_post_meta( $rule_id, '_wbam_effective_end_time', true ),
			) );
		}
		$date = (string) $context['date'];
		$had_configured = false;
		foreach ( $ranges as $range ) {
			if ( ! is_array( $range ) ) { continue; }
			$start_date = isset( $range['start'] ) ? (string) $range['start'] : '';
			$end_date = isset( $range['end'] ) ? (string) $range['end'] : '';
			if ( ! $start_date && ! $end_date ) { continue; }
			$had_configured = true;
			if ( $start_date && $date < $start_date ) { continue; }
			if ( $end_date && $date > $end_date ) { continue; }
			$mode = isset( $range['mode'] ) && in_array( (string) $range['mode'], array( 'hours', 'set_hours' ), true ) ? 'hours' : 'whole_day';
			if ( 'whole_day' === $mode ) { return array( 'configured' => true, 'matches' => true ); }
			$start_time = isset( $range['start_time'] ) ? (string) $range['start_time'] : '08:00';
			$end_time = isset( $range['end_time'] ) ? (string) $range['end_time'] : '17:00';
			$start_time = $this->valid_time( $start_time ) ? $start_time : '08:00';
			$end_time = $this->valid_time( $end_time ) ? $end_time : '17:00';
			$base = $context['start']->setTime( 0, 0 );
			$window_start = $base->setTime( (int) substr( $start_time, 0, 2 ), (int) substr( $start_time, 3, 2 ) );
			$window_end = $base->setTime( (int) substr( $end_time, 0, 2 ), (int) substr( $end_time, 3, 2 ) );
			if ( $window_end <= $window_start ) { $window_end = $window_end->modify( '+1 day' ); }
			$matches = 'unavailable' === $effect ? $this->overlaps( $context['start'], $context['end'], $window_start, $window_end ) : $context['start'] >= $window_start && $context['end'] <= $window_end;
			if ( $matches ) { return array( 'configured' => true, 'matches' => true, 'window_start' => $window_start->format( DATE_ATOM ), 'window_end' => $window_end->format( DATE_ATOM ) ); }
		}
		return array( 'configured' => $had_configured, 'matches' => ! $had_configured );
	}

	private function rule_time_match( int $rule_id, array $context, string $effect ): array {
		$effective_time = $this->effective_time_match( $rule_id, $context, $effect );

		if ( empty( $effective_time['matches'] ) ) {
			return array( 'matches' => false );
		}

		$schedule = get_post_meta( $rule_id, '_wbam_weekly_schedule', true );
		$schedule = is_array( $schedule ) ? $schedule : array();

		$rows = array();

		foreach ( $schedule as $row ) {
			if ( is_array( $row ) && ! empty( $row['day'] ) ) {
				$rows[ sanitize_key( (string) $row['day'] ) ] = $row;
			}
		}

		$has_enabled_day = false;
		foreach ( $rows as $row ) {
			if ( ! empty( $row['enabled'] ) ) {
				$has_enabled_day = true;
				break;
			}
		}

		if ( ! $has_enabled_day && ! empty( $effective_time['configured'] ) ) {
			return array(
				'matches'      => true,
				'window_start' => isset( $effective_time['window_start'] ) ? $effective_time['window_start'] : $context['start']->format( DATE_ATOM ),
				'window_end'   => isset( $effective_time['window_end'] ) ? $effective_time['window_end'] : $context['end']->format( DATE_ATOM ),
			);
		}

		$dates_to_check = array(
			$context['start']->modify( '-1 day' ),
			$context['start'],
		);

		foreach ( $dates_to_check as $base_date ) {
			$day_key = strtolower( $base_date->format( 'l' ) );

			if ( empty( $rows[ $day_key ]['enabled'] ) ) {
				continue;
			}

			$start_time = isset( $rows[ $day_key ]['start'] ) && $this->valid_time( (string) $rows[ $day_key ]['start'] )
				? (string) $rows[ $day_key ]['start']
				: '00:00';
			$end_time = isset( $rows[ $day_key ]['end'] ) && $this->valid_time( (string) $rows[ $day_key ]['end'] )
				? (string) $rows[ $day_key ]['end']
				: '00:00';
			$next_day  = ! empty( $rows[ $day_key ]['next_day'] );

			$window_start = $base_date->setTime(
				(int) substr( $start_time, 0, 2 ),
				(int) substr( $start_time, 3, 2 )
			);
			$window_end = $base_date->setTime(
				(int) substr( $end_time, 0, 2 ),
				(int) substr( $end_time, 3, 2 )
			);

			if ( $next_day || $window_end <= $window_start ) {
				$window_end = $window_end->modify( '+1 day' );
			}

			$matches = 'unavailable' === $effect
				? $this->overlaps( $context['start'], $context['end'], $window_start, $window_end )
				: $context['start'] >= $window_start && $context['end'] <= $window_end;

			if ( $matches ) {
				return array(
					'matches'      => true,
					'window_start' => $window_start->format( DATE_ATOM ),
					'window_end'   => $window_end->format( DATE_ATOM ),
				);
			}
		}

		return array( 'matches' => false );
	}

	/**
	 * Validate booking constraints from the winning Available rule.
	 *
	 * @param array<string,mixed> $context  Request context.
	 * @param array<string,mixed> $rule     Winning rule.
	 * @param DateTimeZone        $timezone WordPress timezone.
	 *
	 * @return array<string,string>|null
	 */
	private function validate_constraints( array $context, array $rule, DateTimeZone $timezone ): ?array {
		$duration = absint( $context['duration'] );

		if ( $duration < absint( $rule['minimum_duration'] ) ) {
			return array(
				'code'    => 'below_minimum_duration',
				'message' => sprintf(
					/* translators: %d: minutes. */
					__( 'The minimum booking duration is %d minutes.', 'jmdl-web-booking-availability-manager' ),
					absint( $rule['minimum_duration'] )
				),
			);
		}

		$maximum = absint( $rule['maximum_duration'] );

		if ( $maximum > 0 && $duration > $maximum ) {
			return array(
				'code'    => 'above_maximum_duration',
				'message' => sprintf(
					/* translators: %d: minutes. */
					__( 'The maximum booking duration is %d minutes.', 'jmdl-web-booking-availability-manager' ),
					$maximum
				),
			);
		}

		$now = new DateTimeImmutable( 'now', $timezone );

		if ( $context['start'] < $now ) {
			return array(
				'code'    => 'past_time',
				'message' => __( 'The requested start time is in the past.', 'jmdl-web-booking-availability-manager' ),
			);
		}

		$notice_minutes = absint( $rule['minimum_notice_minutes'] ?? 0 );
		$notice_hours   = absint( $rule['minimum_notice_hours'] ?? 0 );
		$notice_minutes = max( $notice_minutes, $notice_hours * 60 );

		if ( $notice_minutes > 0 && $context['start'] < $now->add( new DateInterval( 'PT' . $notice_minutes . 'M' ) ) ) {
			return array(
				'code'    => 'minimum_notice',
				'message' => sprintf(
					/* translators: %d: hours. */
					__( 'This booking requires at least %d minutes of advance notice.', 'jmdl-web-booking-availability-manager' ),
					$notice_minutes
				),
			);
		}

		$advance_minutes = absint( $rule['maximum_advance_minutes'] ?? 0 );
		$advance_days    = absint( $rule['maximum_advance_days'] ?? 0 );
		if ( $advance_minutes <= 0 && $advance_days > 0 ) {
			$advance_minutes = $advance_days * 24 * 60;
		}

		if ( $advance_minutes > 0 && $context['start'] > $now->add( new DateInterval( 'PT' . $advance_minutes . 'M' ) ) ) {
			return array(
				'code'    => 'maximum_advance',
				'message' => sprintf(
					/* translators: %d: days. */
					__( 'This booking is outside the maximum advance reservation window.', 'jmdl-web-booking-availability-manager' )
				),
			);
		}

		if ( ! empty( $rule['align_start_times'] ) ) {
			$window_start = new DateTimeImmutable( (string) $rule['window_start'] );
			$interval     = max( 1, absint( $rule['booking_interval'] ) );
			$seconds      = $context['start']->getTimestamp() - $window_start->getTimestamp();
			$minutes      = (int) floor( $seconds / 60 );

			if ( $minutes < 0 || 0 !== $minutes % $interval ) {
				return array(
					'code'    => 'start_not_aligned',
					'message' => sprintf(
						/* translators: %d: interval minutes. */
						__( 'The start time must align to the %d-minute booking interval.', 'jmdl-web-booking-availability-manager' ),
						$interval
					),
				);
			}
		}

		return null;
	}

	/**
	 * Test rule effective-date range.
	 */
	private function effective_on_date( int $rule_id, string $date ): bool {
		$ranges = get_post_meta( $rule_id, '_wbam_effective_ranges', true );
		if ( is_array( $ranges ) && $ranges ) {
			$has_configured = false;
			foreach ( $ranges as $range ) {
				if ( ! is_array( $range ) ) { continue; }
				$start = isset( $range['start'] ) ? (string) $range['start'] : '';
				$end = isset( $range['end'] ) ? (string) $range['end'] : '';
				if ( ! $start && ! $end ) { continue; }
				$has_configured = true;
				if ( ( ! $start || $date >= $start ) && ( ! $end || $date <= $end ) ) { return true; }
			}
			return ! $has_configured;
		}
		$start = (string) get_post_meta( $rule_id, '_wbam_effective_start', true );
		$end   = (string) get_post_meta( $rule_id, '_wbam_effective_end', true );

		// WBAM Core no longer supports open-ended/weekly Availability Rules.
		// A rule without a real effective date range is incomplete and must not
		// override the Catalog schedule or block frontend availability.
		if ( ! $start && ! $end ) { return false; }

		if ( $start && $date < $start ) { return false; }
		if ( $end && $date > $end ) { return false; }
		return true;
	}

	/**
	 * Build concrete Blocked Date intervals around the requested year.
	 *
	 * @param int               $block_id      Blocked Date ID.
	 * @param DateTimeImmutable $request_start Requested start.
	 *
	 * @return array<int,array<string,DateTimeImmutable>>
	 */
	private function blocked_intervals( int $block_id, DateTimeImmutable $request_start ): array {
		$start_date = (string) get_post_meta( $block_id, '_wbam_block_start_date', true );
		$end_date   = (string) get_post_meta( $block_id, '_wbam_block_end_date', true );
		$mode       = (string) get_post_meta( $block_id, '_wbam_block_mode', true );
		$repeat     = (bool) get_post_meta( $block_id, '_wbam_block_repeat_yearly', true );

		if ( ! $this->valid_date( $start_date ) ) {
			return array();
		}

		if ( ! $this->valid_date( $end_date ) ) {
			$end_date = $start_date;
		}

		$years = $repeat
			? array( (int) $request_start->format( 'Y' ) - 1, (int) $request_start->format( 'Y' ) )
			: array( (int) substr( $start_date, 0, 4 ) );

		$intervals = array();

		foreach ( $years as $year ) {
			$start_for_year = $repeat ? sprintf( '%04d-%s', $year, substr( $start_date, 5 ) ) : $start_date;
			$end_year       = $year;

			if ( $repeat && substr( $end_date, 5 ) < substr( $start_date, 5 ) ) {
				$end_year++;
			}

			$end_for_year = $repeat ? sprintf( '%04d-%s', $end_year, substr( $end_date, 5 ) ) : $end_date;

			if ( ! $this->valid_date( $start_for_year ) || ! $this->valid_date( $end_for_year ) ) {
				continue;
			}

			if ( 'partial_day' === $mode ) {
				$start_time = (string) get_post_meta( $block_id, '_wbam_block_start_time', true );
				$end_time   = (string) get_post_meta( $block_id, '_wbam_block_end_time', true );
				$start_time = $this->valid_time( $start_time ) ? $start_time : '00:00';
				$end_time   = $this->valid_time( $end_time ) ? $end_time : '23:59';

				$start = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $start_for_year . ' ' . $start_time, wp_timezone() );
				$end   = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $end_for_year . ' ' . $end_time, wp_timezone() );

				if ( ! $start || ! $end ) {
					continue;
				}

				if ( (bool) get_post_meta( $block_id, '_wbam_block_end_next_day', true ) || $end <= $start ) {
					$end = $end->modify( '+1 day' );
				}
			} else {
				$start = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $start_for_year . ' 00:00', wp_timezone() );
				$end   = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $end_for_year . ' 00:00', wp_timezone() );

				if ( ! $start || ! $end ) {
					continue;
				}

				$end = $end->modify( '+1 day' );
			}

			$intervals[] = array(
				'start' => $start,
				'end'   => $end,
			);
		}

		return $intervals;
	}

	/**
	 * Whether two half-open intervals overlap.
	 */
	private function overlaps( DateTimeImmutable $left_start, DateTimeImmutable $left_end, DateTimeImmutable $right_start, DateTimeImmutable $right_end ): bool {
		return $left_start < $right_end && $left_end > $right_start;
	}

	/**
	 * Get segments consumed by one selectable Resource option.
	 *
	 * @return string[]
	 */
	private function get_option_segments( int $resource_id, string $option_key ): array {
		$options = get_post_meta( $resource_id, '_wbam_resource_options', true );

		if ( ! is_array( $options ) ) {
			return array();
		}

		foreach ( $options as $option ) {
			$key = isset( $option['key'] ) ? sanitize_title( (string) $option['key'] ) : '';

			if ( $key === $option_key ) {
				$segments = isset( $option['segments'] ) && is_array( $option['segments'] )
					? array_map( 'sanitize_title', $option['segments'] )
					: array();

				return array_values( array_unique( array_filter( $segments ) ) );
			}
		}

		return array();
	}

	/**
	 * Does one selectable Resource option exist?
	 */
	private function resource_option_exists( int $resource_id, string $option_key ): bool {
		$options = get_post_meta( $resource_id, '_wbam_resource_options', true );

		if ( ! is_array( $options ) ) {
			return false;
		}

		foreach ( $options as $option ) {
			if ( isset( $option['key'] ) && sanitize_title( (string) $option['key'] ) === $option_key ) {
				return true;
			}
		}

		return false;
	}


	/** Return true when a Resource Option is available to a Bookable Item. */
	private function resource_option_allows_item( int $resource_id, string $option_key, int $item_id ): bool {
		$options = get_post_meta( $resource_id, '_wbam_resource_options', true );
		if ( ! is_array( $options ) ) {
			return false;
		}
		foreach ( $options as $option ) {
			if ( ! is_array( $option ) || sanitize_title( (string) ( $option['key'] ?? '' ) ) !== sanitize_title( $option_key ) ) {
				continue;
			}
			$item_ids = isset( $option['item_ids'] ) && is_array( $option['item_ids'] )
				? array_values( array_unique( array_filter( array_map( 'absint', $option['item_ids'] ) ) ) )
				: array();
			// Backward compatibility: options saved before v0.16.0 apply to every Item using the Resource.
			return ! $item_ids || in_array( $item_id, $item_ids, true );
		}
		return false;
	}

	/**
	 * Get published private WBAM records.
	 *
	 * @return WP_Post[]
	 */
	private function get_posts( string $post_type ): array {
		return get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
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

	/**
	 * Get string-list metadata.
	 *
	 * @return string[]
	 */
	private function string_list( int $post_id, string $key ): array {
		$value = get_post_meta( $post_id, $key, true );

		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $value ) ) ) );
	}

	/**
	 * Validate YYYY-MM-DD.
	 */
	/**
	 * Resolve the single published Resource assigned to a Bookable Item.
	 *
	 * Core can safely auto-resolve only one Resource. Multiple Resources require
	 * an explicit selection flow and are therefore not guessed here.
	 */
	private function infer_item_resource_id( int $item_id, int $location_id = 0 ): int {
		if ( ! $item_id ) {
			return 0;
		}

		$resource_ids = $this->id_list( $item_id, '_wbam_resource_ids' );
		$valid = array();

		foreach ( $resource_ids as $resource_id ) {
			$resource_id = absint( $resource_id );
			if ( ! $resource_id || CatalogPostTypes::RESOURCE !== get_post_type( $resource_id ) || 'publish' !== get_post_status( $resource_id ) ) {
				continue;
			}

			$resource_location = absint( get_post_meta( $resource_id, '_wbam_location_id', true ) );
			if ( $location_id && $resource_location && $resource_location !== $location_id ) {
				continue;
			}

			$valid[] = $resource_id;
		}

		$valid = array_values( array_unique( $valid ) );
		return 1 === count( $valid ) ? absint( $valid[0] ) : 0;
	}

	private function valid_date( string $value ): bool {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return false;
		}

		list( $year, $month, $day ) = array_map( 'absint', explode( '-', $value ) );
		return checkdate( $month, $day, $year );
	}

	/**
	 * Validate HH:MM.
	 */
	private function valid_time( string $value ): bool {
		return (bool) preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value );
	}

	/**
	 * Assemble a consistent result.
	 *
	 * @param bool                $available Availability result.
	 * @param string              $code      Result code.
	 * @param string              $message   Human-readable result.
	 * @param array<string,mixed> $context   Normalized context.
	 * @param array<string,mixed> $extra     Extra result data.
	 *
	 * @return array<string,mixed>
	 */
	private function result( bool $available, string $code, string $message, array $context, array $extra = array() ): array {
		$public_context = array(
			'location_id'      => isset( $context['location_id'] ) ? absint( $context['location_id'] ) : 0,
			'item_id'          => isset( $context['item_id'] ) ? absint( $context['item_id'] ) : 0,
			'resource_id'      => isset( $context['resource_id'] ) ? absint( $context['resource_id'] ) : 0,
			'option_key'       => isset( $context['option_key'] ) ? sanitize_title( (string) $context['option_key'] ) : '',
			'segments'         => isset( $context['segments'] ) && is_array( $context['segments'] ) ? $context['segments'] : array(),
			'date'             => isset( $context['date'] ) ? (string) $context['date'] : '',
			'start_time'       => isset( $context['start_time'] ) ? (string) $context['start_time'] : '',
			'start'            => isset( $context['start'] ) && $context['start'] instanceof DateTimeImmutable ? $context['start']->format( DATE_ATOM ) : '',
			'duration'         => isset( $context['duration'] ) ? absint( $context['duration'] ) : 0,
			'resource_quantity'=> isset( $context['resource_quantity'] ) ? absint( $context['resource_quantity'] ) : 1,
			'services'         => isset( $context['services'] ) && is_array( $context['services'] ) ? $context['services'] : array(),
			'end'              => isset( $context['end'] ) && $context['end'] instanceof DateTimeImmutable ? $context['end']->format( DATE_ATOM ) : '',
		);

		return array_merge(
			array(
				'available' => $available,
				'code'      => $code,
				'message'   => $message,
				'context'   => $public_context,
			),
			$extra
		);
	}
}
