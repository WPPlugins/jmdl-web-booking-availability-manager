<?php

namespace WBAM\Bookings;

use WP_Error;
use WBAM\Customers\Registry as CustomerRegistry;

\defined( 'ABSPATH' ) || exit;

/**
 * Creates permanent WBAM Booking records from validated reservation data.
 *
 * Availability and locking are intentionally handled by the Hold Manager.
 * This class only validates customer data and persists a final Booking snapshot.
 */
final class Creator {

    /**
     * Create one permanent Booking from a validated Hold context.
     *
     * @param int                 $hold_id             Source Hold ID.
     * @param array<string,mixed> $availability        Final Availability Engine result.
     * @param array<string,mixed> $customer            Customer/contact payload.
     * @param array<string,mixed> $submission          Notes and agreements.
     * @param string              $conversion_source   rest|frontend|admin.
     *
     * @return array<string,mixed>|WP_Error
     */
    public function create_from_hold( int $hold_id, array $availability, array $customer, array $submission, string $conversion_source, array $quote_override = array() ) {
        $customer = $this->sanitize_customer( $customer );

        if ( '' === $customer['first_name'] && '' === $customer['last_name'] ) {
            return new WP_Error( 'customer_name_required', __( 'Customer first name or last name is required.', 'jmdl-web-booking-availability-manager' ) );
        }

        if ( '' === $customer['email'] || ! is_email( $customer['email'] ) ) {
            return new WP_Error( 'customer_email_required', __( 'A valid customer email address is required.', 'jmdl-web-booking-availability-manager' ) );
        }

        $conversion_source = in_array( $conversion_source, array( 'rest', 'frontend', 'admin' ), true ) ? $conversion_source : 'rest';
        $context = isset( $availability['context'] ) && is_array( $availability['context'] ) ? $availability['context'] : array();

        $date       = sanitize_text_field( isset( $context['date'] ) ? (string) $context['date'] : (string) get_post_meta( $hold_id, '_wbam_hold_date', true ) );
        $start_time = sanitize_text_field( isset( $context['start_time'] ) ? (string) $context['start_time'] : (string) get_post_meta( $hold_id, '_wbam_hold_start_time', true ) );
        $duration   = max( 1, absint( isset( $context['duration'] ) ? $context['duration'] : get_post_meta( $hold_id, '_wbam_hold_duration', true ) ) );
        $start_ts   = $this->timestamp( isset( $context['start'] ) ? $context['start'] : null, $date, $start_time );
        $end_ts     = $this->timestamp( isset( $context['end'] ) ? $context['end'] : null );

        if ( ! $end_ts && $start_ts ) {
            $end_ts = $start_ts + ( $duration * MINUTE_IN_SECONDS );
        }

        if ( ! $start_ts || ! $end_ts || $end_ts <= $start_ts ) {
            return new WP_Error( 'invalid_booking_period', __( 'The held booking period could not be converted into a valid permanent Booking.', 'jmdl-web-booking-availability-manager' ) );
        }

        $services = isset( $availability['service_inventory']['reservations'] ) && is_array( $availability['service_inventory']['reservations'] )
            ? $availability['service_inventory']['reservations']
            : get_post_meta( $hold_id, '_wbam_hold_services', true );
        $services = is_array( $services ) ? $services : array();

        $segments = isset( $context['segments'] ) && is_array( $context['segments'] )
            ? array_values( array_unique( array_filter( array_map( 'sanitize_title', $context['segments'] ) ) ) )
            : get_post_meta( $hold_id, '_wbam_hold_segments', true );
        $segments = is_array( $segments ) ? array_values( array_unique( array_filter( array_map( 'sanitize_title', $segments ) ) ) ) : array();

        $full_name = trim( $customer['first_name'] . ' ' . $customer['last_name'] );
        $booking_id = wp_insert_post(
            wp_slash(
                array(
                    'post_type'    => PostTypes::BOOKING,
                    'post_status'  => 'publish',
                    'post_content' => '',
                    'post_title'   => $full_name ?: __( 'WBAM Booking', 'jmdl-web-booking-availability-manager' ),
                )
            ),
            true
        );

        if ( is_wp_error( $booking_id ) ) {
            return $booking_id;
        }

        $booking_id = absint( $booking_id );
        $reference  = $this->reference( $booking_id, $start_ts );
        $service_total = 0.0;

        foreach ( $services as $line ) {
            if ( is_array( $line ) && isset( $line['line_total'] ) ) {
                $service_total += max( 0, (float) $line['line_total'] );
            }
        }

        $quote = $quote_override;
        if ( ! is_array( $quote ) || empty( $quote ) ) {
            $quote = $hold_id ? get_post_meta( $hold_id, '_wbam_hold_quote', true ) : array();
        }
        $quote = is_array( $quote ) ? $quote : array();

        $agreements = isset( $submission['agreements'] ) && is_array( $submission['agreements'] ) ? $submission['agreements'] : array();
        $notes      = isset( $submission['notes'] ) ? sanitize_textarea_field( (string) $submission['notes'] ) : '';
        $location_id = absint( isset( $context['location_id'] ) ? $context['location_id'] : get_post_meta( $hold_id, '_wbam_hold_location_id', true ) );
        $item_id     = absint( isset( $context['item_id'] ) ? $context['item_id'] : get_post_meta( $hold_id, '_wbam_hold_item_id', true ) );
        $resource_id = absint( isset( $context['resource_id'] ) ? $context['resource_id'] : get_post_meta( $hold_id, '_wbam_hold_resource_id', true ) );
        $option_key  = sanitize_title( isset( $context['option_key'] ) ? (string) $context['option_key'] : (string) get_post_meta( $hold_id, '_wbam_hold_option_key', true ) );
        $quantity    = max( 1, absint( isset( $context['resource_quantity'] ) ? $context['resource_quantity'] : get_post_meta( $hold_id, '_wbam_hold_resource_quantity', true ) ) );
        $created_by  = 'admin' === $conversion_source ? get_current_user_id() : 0;
        $now         = time();

        $customer_id = CustomerRegistry::resolve( $full_name, $customer['email'] );

        $meta = array(
            '_wbam_reference'                      => $reference,
            '_wbam_booking_status'                 => 'booking_received',
            '_wbam_booking_status_changed_ts'      => $now,
            '_wbam_booking_status_history'         => array( array( 'from' => '', 'to' => 'booking_received', 'source' => $conversion_source, 'note' => $hold_id ? __( 'Booking created from an active Hold.', 'jmdl-web-booking-availability-manager' ) : __( 'Booking created after final availability validation.', 'jmdl-web-booking-availability-manager' ), 'user_id' => get_current_user_id(), 'timestamp' => $now ) ),
            '_wbam_payment_status'                 => 'unpaid',
            '_wbam_payment_amount_paid'            => 0,
            '_wbam_payment_history'                => array(),
            '_wbam_customer_id'                    => $customer_id,
            '_wbam_customer_name'                  => $full_name,
            '_wbam_customer_first_name'            => $customer['first_name'],
            '_wbam_customer_last_name'             => $customer['last_name'],
            '_wbam_customer_email'                 => $customer['email'],
            '_wbam_customer_phone'                 => $customer['phone'],
            '_wbam_customer_address'               => $customer['address'],
            '_wbam_booking_notes'                  => $notes,
            '_wbam_booking_location_id'            => $location_id,
            '_wbam_booking_item_id'                => $item_id,
            '_wbam_booking_resource_id'            => $resource_id,
            '_wbam_booking_option_key'             => $option_key,
            '_wbam_booking_segments'               => $segments,
            '_wbam_booking_date'                   => $date,
            '_wbam_booking_start_time'             => $start_time,
            '_wbam_booking_duration'               => $duration,
            '_wbam_booking_start_ts'               => $start_ts,
            '_wbam_booking_end_ts'                 => $end_ts,
            '_wbam_booking_resource_quantity'      => $quantity,
            '_wbam_booking_override'               => false,
            '_wbam_booking_override_reason'        => '',
            '_wbam_booking_created_by'             => $created_by,
            '_wbam_booking_created_ts'             => $now,
            '_wbam_booking_conversion_source'      => $conversion_source,
            '_wbam_booking_source_hold_id'         => $hold_id,
            '_wbam_booking_agreement_terms'        => ! empty( $agreements['terms'] ),
            '_wbam_booking_agreement_privacy'      => ! empty( $agreements['privacy'] ),
            '_wbam_booking_last_availability_code' => isset( $availability['code'] ) ? sanitize_key( (string) $availability['code'] ) : '',
            '_wbam_booking_services'               => $services,
            '_wbam_booking_service_total'          => isset( $quote['service_total'] ) ? max( 0, (float) $quote['service_total'] ) : $service_total,
            '_wbam_booking_price_base_total'       => isset( $quote['base_total'] ) ? max( 0, (float) $quote['base_total'] ) : 0,
            '_wbam_booking_price_grand_total'      => isset( $quote['grand_total'] ) ? max( 0, (float) $quote['grand_total'] ) : $service_total,
            '_wbam_booking_currency'               => isset( $quote['currency'] ) ? sanitize_text_field( (string) $quote['currency'] ) : 'PHP',
            '_wbam_booking_pricing_rule_id'        => isset( $quote['pricing_rule_id'] ) ? absint( $quote['pricing_rule_id'] ) : 0,
            '_wbam_booking_quote_snapshot'         => $quote,
        );

        foreach ( $meta as $key => $value ) {
            update_post_meta( $booking_id, $key, $value );
        }

        wp_update_post(
            array(
                'ID'         => $booking_id,
                'post_title' => $reference . ( $full_name ? ' — ' . $full_name : '' ),
                'post_name'  => sanitize_title( strtolower( $reference ) ),
            )
        );

        do_action( 'wbam_booking_created', $booking_id );
        return $this->summary( $booking_id );
    }

    /**
     * Public Booking summary safe to return from conversion endpoints.
     *
     * @return array<string,mixed>
     */
    public function summary( int $booking_id ): array {
        if ( ! $booking_id || PostTypes::BOOKING !== get_post_type( $booking_id ) ) {
            return array();
        }

        return array(
            'id'          => $booking_id,
            'reference'   => (string) get_post_meta( $booking_id, '_wbam_reference', true ),
            'status'      => (string) get_post_meta( $booking_id, '_wbam_booking_status', true ),
            'customer'    => array(
                'name'       => (string) get_post_meta( $booking_id, '_wbam_customer_name', true ),
                'first_name' => (string) get_post_meta( $booking_id, '_wbam_customer_first_name', true ),
                'last_name'  => (string) get_post_meta( $booking_id, '_wbam_customer_last_name', true ),
                'email'      => (string) get_post_meta( $booking_id, '_wbam_customer_email', true ),
                'phone'      => (string) get_post_meta( $booking_id, '_wbam_customer_phone', true ),
            ),
            'location_id' => absint( get_post_meta( $booking_id, '_wbam_booking_location_id', true ) ),
            'item_id'     => absint( get_post_meta( $booking_id, '_wbam_booking_item_id', true ) ),
            'resource_id' => absint( get_post_meta( $booking_id, '_wbam_booking_resource_id', true ) ),
            'option_key'  => (string) get_post_meta( $booking_id, '_wbam_booking_option_key', true ),
            'date'        => (string) get_post_meta( $booking_id, '_wbam_booking_date', true ),
            'start_time'  => (string) get_post_meta( $booking_id, '_wbam_booking_start_time', true ),
            'duration'    => absint( get_post_meta( $booking_id, '_wbam_booking_duration', true ) ),
            'services'    => is_array( get_post_meta( $booking_id, '_wbam_booking_services', true ) ) ? get_post_meta( $booking_id, '_wbam_booking_services', true ) : array(),
            'source'      => (string) get_post_meta( $booking_id, '_wbam_booking_conversion_source', true ),
            'created_at'  => absint( get_post_meta( $booking_id, '_wbam_booking_created_ts', true ) ),
            'email_dispatch' => array(
                'event' => 'created',
                'token' => EmailManager::frontend_dispatch_token( $booking_id, 'created' ),
            ),
            'pricing'     => array(
                'currency'      => (string) get_post_meta( $booking_id, '_wbam_booking_currency', true ),
                'base_total'    => (float) get_post_meta( $booking_id, '_wbam_booking_price_base_total', true ),
                'service_total' => (float) get_post_meta( $booking_id, '_wbam_booking_service_total', true ),
                'grand_total'   => (float) get_post_meta( $booking_id, '_wbam_booking_price_grand_total', true ),
            ),
        );
    }

    /** @return array<string,string> */
    private function sanitize_customer( array $customer ): array {
        $first = isset( $customer['first_name'] ) ? sanitize_text_field( (string) $customer['first_name'] ) : '';
        $last  = isset( $customer['last_name'] ) ? sanitize_text_field( (string) $customer['last_name'] ) : '';
        $name  = isset( $customer['name'] ) ? sanitize_text_field( (string) $customer['name'] ) : '';

        if ( '' === $first && '' === $last && '' !== $name ) {
            $parts = preg_split( '/\\s+/', trim( $name ), 2 );
            $first = isset( $parts[0] ) ? sanitize_text_field( (string) $parts[0] ) : '';
            $last  = isset( $parts[1] ) ? sanitize_text_field( (string) $parts[1] ) : '';
        }

        return array(
            'first_name' => $first,
            'last_name'  => $last,
            'email'      => isset( $customer['email'] ) ? sanitize_email( (string) $customer['email'] ) : '',
            'phone'      => isset( $customer['phone'] ) ? sanitize_text_field( (string) $customer['phone'] ) : '',
            'address'    => isset( $customer['address'] ) ? sanitize_textarea_field( (string) $customer['address'] ) : '',
        );
    }

    /**
     * Generate a WBAM-owned sequential reference number.
     *
     * WordPress post IDs are intentionally not used here because other post types
     * can consume IDs between bookings and create visible gaps in WBAM references.
     */
    private function reference( int $booking_id, int $start_ts ): string {
        unset( $booking_id );
        $year = wp_date( 'Y', $start_ts );
        $sequence = $this->next_reference_sequence( $year );
        return sprintf( 'WBAM-%s-%06d', $year, $sequence );
    }

    private function next_reference_sequence( string $year ): int {
        $option_key = 'wbam_booking_reference_sequence_' . preg_replace( '/[^0-9]/', '', $year );
        $stored = absint( get_option( $option_key, 0 ) );
        $highest = 0;

        $ids = get_posts( array(
            'post_type'      => PostTypes::BOOKING,
            'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ) );
        foreach ( $ids as $id ) {
            $reference = (string) get_post_meta( absint( $id ), '_wbam_reference', true );
            if ( preg_match( '/^WBAM-' . preg_quote( $year, '/' ) . '-(\d+)$/', $reference, $match ) ) {
                $highest = max( $highest, (int) $match[1] );
            }
        }

        $next = max( $stored, $highest ) + 1;
        update_option( $option_key, $next, false );
        return $next;
    }


    /**
     * One-time development cleanup for legacy references that inherited WordPress post IDs.
     *
     * Rebuilds WBAM references chronologically across active and trashed bookings so deleted
     * booking numbers remain consumed. Once complete, the dedicated WBAM sequence continues
     * from the highest rebuilt suffix and this routine never runs again.
     */
    public function rebuild_reference_sequence_once(): void {
        if ( '1' === (string) get_option( 'wbam_booking_reference_rebuilt_v2', '' ) ) {
            return;
        }

        $statuses = array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' );
        $ids = get_posts( array(
            'post_type'      => PostTypes::BOOKING,
            'post_status'    => $statuses,
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'orderby'        => array( 'date' => 'ASC', 'ID' => 'ASC' ),
            'order'          => 'ASC',
        ) );
        $ids = array_values( array_map( 'absint', $ids ) );

        if ( ! $ids ) {
            update_option( 'wbam_booking_reference_rebuilt_v2', '1', false );
            return;
        }

        $counters = array();
        foreach ( $ids as $id ) {
            $created_ts = (int) get_post_time( 'U', true, $id );
            if ( $created_ts <= 0 ) {
                $created_ts = time();
            }
            $year = wp_date( 'Y', $created_ts );
            if ( ! isset( $counters[ $year ] ) ) {
                $counters[ $year ] = 0;
            }
            $counters[ $year ]++;
            $reference = sprintf( 'WBAM-%s-%06d', $year, $counters[ $year ] );

            update_post_meta( $id, '_wbam_reference', $reference );

            $customer = trim( (string) get_post_meta( $id, '_wbam_customer_name', true ) );
            wp_update_post( array(
                'ID'         => $id,
                'post_title' => $customer ? $reference . ' — ' . $customer : $reference,
                'post_name'  => sanitize_title( strtolower( $reference ) ),
            ) );
        }

        foreach ( $counters as $year => $highest ) {
            update_option( 'wbam_booking_reference_sequence_' . $year, absint( $highest ), false );
        }

        update_option( 'wbam_booking_reference_rebuilt_v2', '1', false );
    }

    /**
     * Repair the final development-era gap once, then seed the dedicated sequence.
     * This only touches the newest booking when its suffix skipped exactly because
     * WordPress consumed an unrelated post ID between two WBAM bookings.
     */
    public function repair_latest_reference_gap_once(): void {
        if ( '1' === (string) get_option( 'wbam_booking_reference_sequence_migrated_v1', '' ) ) {
            return;
        }

        $ids = get_posts( array(
            'post_type'      => PostTypes::BOOKING,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'orderby'        => 'ID',
            'order'          => 'DESC',
        ) );
        $ids = array_values( array_map( 'absint', $ids ) );
        if ( ! $ids ) {
            update_option( 'wbam_booking_reference_sequence_migrated_v1', '1', false );
            return;
        }

        $latest_id = array_shift( $ids );
        $latest_reference = (string) get_post_meta( $latest_id, '_wbam_reference', true );
        if ( preg_match( '/^WBAM-(\d{4})-(\d+)$/', $latest_reference, $latest_match ) ) {
            $year = $latest_match[1];
            $latest_number = (int) $latest_match[2];
            $previous_highest = 0;
            foreach ( $ids as $id ) {
                $reference = (string) get_post_meta( $id, '_wbam_reference', true );
                if ( preg_match( '/^WBAM-' . preg_quote( $year, '/' ) . '-(\d+)$/', $reference, $match ) ) {
                    $previous_highest = max( $previous_highest, (int) $match[1] );
                }
            }
            $expected = $previous_highest + 1;
            if ( $previous_highest > 0 && $latest_number > $expected ) {
                update_post_meta( $latest_id, '_wbam_reference', sprintf( 'WBAM-%s-%06d', $year, $expected ) );
                $latest_number = $expected;
            }
            update_option( 'wbam_booking_reference_sequence_' . $year, max( $previous_highest, $latest_number ), false );
        }

        update_option( 'wbam_booking_reference_sequence_migrated_v1', '1', false );
    }

    /** @param mixed $value */
    private function timestamp( $value, string $date = '', string $time = '' ): int {
        if ( $value instanceof \DateTimeInterface ) {
            return $value->getTimestamp();
        }

        if ( is_string( $value ) && '' !== $value ) {
            $ts = strtotime( $value );
            if ( $ts ) {
                return $ts;
            }
        }

        if ( $date && $time ) {
            $ts = strtotime( $date . ' ' . $time );
            return $ts ? $ts : 0;
        }

        return 0;
    }
}
