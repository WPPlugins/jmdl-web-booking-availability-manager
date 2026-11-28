<?php

namespace WBAM\Bookings;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/** Controlled Booking lifecycle with immutable audit history. */
final class Workflow {

    /** @return array<string,string> */
    public static function labels(): array {
        return array(
            'booking_received'         => __( 'Pending Payment', 'jmdl-web-booking-availability-manager' ),
            'revised_waiting_payment'  => __( 'Revised – Waiting Payment', 'jmdl-web-booking-availability-manager' ),
            'partial_payment'          => __( 'Partial Payment', 'jmdl-web-booking-availability-manager' ),
            'paid'                     => __( 'Paid', 'jmdl-web-booking-availability-manager' ),
            'completed'                => __( 'Completed', 'jmdl-web-booking-availability-manager' ),
            'cancelled'                => __( 'Cancelled', 'jmdl-web-booking-availability-manager' ),
        );
    }

    /** Normalize statuses saved by pre-v0.12 builds. */
    public static function normalize( string $status ): string {
        $status = sanitize_key( $status );
        $map = array(
            'under_review'                 => 'booking_received',
            'awaiting_customer_acceptance' => 'revised_waiting_payment',
            'awaiting_payment'             => 'revised_waiting_payment',
            'partial'                      => 'partial_payment',
            'partially_paid'               => 'partial_payment',
            'confirmed'                    => 'paid',
            'rejected'                     => 'cancelled',
            'expired'                      => 'cancelled',
            'no_show'                      => 'cancelled',
        );
        return isset( $map[ $status ] ) ? $map[ $status ] : $status;
    }

    /** Whether companies may record a payment smaller than the remaining balance. */
    public static function partial_payments_enabled(): bool {
        return '1' === (string) get_option( 'wbam_payment_partial_enabled', '1' );
    }

    /** Status labels suitable for administrator selection/filter controls.
     * Existing Partial Payment records remain displayable through labels(), but
     * the option disappears from controls when the company disables it.
     *
     * @return array<string,string>
     */
    public static function selectable_labels( string $current = '' ): array {
        $current = self::normalize( $current );
        $labels = self::labels();
        // Completed is system-managed and cannot be selected manually.
        unset( $labels['completed'] );
        if ( ! self::partial_payments_enabled() && 'partial_payment' !== $current ) {
            unset( $labels['partial_payment'] );
        }
        if ( 'completed' === $current ) {
            return array( 'completed' => self::labels()['completed'] );
        }
        return $labels;
    }

    /** Status labels for list/calendar filters, including system-managed Completed.
     * @return array<string,string>
     */
    public static function filter_labels(): array {
        $labels = self::labels();
        if ( ! self::partial_payments_enabled() ) {
            unset( $labels['partial_payment'] );
        }
        return $labels;
    }

    /** @return array<string,string[]> */
    public static function transitions(): array {
        return array(
            'booking_received'        => array( 'booking_received', 'revised_waiting_payment', 'partial_payment', 'paid', 'cancelled' ),
            'revised_waiting_payment' => array( 'revised_waiting_payment', 'partial_payment', 'paid', 'cancelled' ),
            'partial_payment'         => array( 'partial_payment', 'revised_waiting_payment', 'paid', 'cancelled' ),
            'paid'                    => array( 'paid', 'completed', 'cancelled' ),
            'completed'               => array( 'completed' ),
            'cancelled'               => array( 'cancelled' ),
        );
    }

    public function can_transition( string $from, string $to ): bool {
        $from = self::normalize( $from );
        $to   = self::normalize( $to );
        if ( ! isset( self::labels()[ $to ] ) ) {
            return false;
        }
        if ( 'partial_payment' === $to && ! self::partial_payments_enabled() && 'partial_payment' !== $from ) {
            return false;
        }
        if ( '' === $from ) {
            return true;
        }
        $rules = self::transitions();
        return isset( $rules[ $from ] ) && in_array( $to, $rules[ $from ], true );
    }

    /** @return array<string,mixed>|WP_Error */
    public function transition( int $booking_id, string $to, string $source = 'admin', string $note = '' ) {
        if ( ! $booking_id || PostTypes::BOOKING !== get_post_type( $booking_id ) ) {
            return new WP_Error( 'invalid_booking', __( 'The selected Booking is invalid.', 'jmdl-web-booking-availability-manager' ) );
        }
        $current_raw = (string) get_post_meta( $booking_id, '_wbam_booking_status', true );
        $from = self::normalize( $current_raw );
        $to   = self::normalize( $to );
        if ( ! $this->can_transition( $from, $to ) ) {
            /* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
            return new WP_Error( 'invalid_status_transition', sprintf( __( 'Booking status cannot change from %1$s to %2$s.', 'jmdl-web-booking-availability-manager' ), $from ?: 'new', $to ) );
        }
        if ( $from === $to && $current_raw === $to ) {
            return $this->summary( $booking_id );
        }
        update_post_meta( $booking_id, '_wbam_booking_status', $to );
        update_post_meta( $booking_id, '_wbam_booking_status_changed_ts', time() );
        $history = get_post_meta( $booking_id, '_wbam_booking_status_history', true );
        $history = is_array( $history ) ? $history : array();
        $history[] = array(
            'from'      => $from,
            'to'        => $to,
            'source'    => sanitize_key( $source ) ?: 'system',
            'note'      => sanitize_textarea_field( $note ),
            'user_id'   => get_current_user_id(),
            'timestamp' => time(),
        );
        if ( count( $history ) > 100 ) {
            $history = array_slice( $history, -100 );
        }
        update_post_meta( $booking_id, '_wbam_booking_status_history', $history );
        do_action( 'wbam_booking_status_changed', $booking_id, $from, $to );
        return $this->summary( $booking_id );
    }

    /** @return array<string,mixed> */
    public function summary( int $booking_id ): array {
        $status = self::normalize( (string) get_post_meta( $booking_id, '_wbam_booking_status', true ) );
        return array(
            'booking_id' => $booking_id,
            'reference'  => (string) get_post_meta( $booking_id, '_wbam_reference', true ),
            'status'     => $status,
            'label'      => isset( self::labels()[ $status ] ) ? self::labels()[ $status ] : $status,
            'reserves'   => PostTypes::status_reserves( $status ),
            'history'    => $this->history( $booking_id ),
        );
    }

    /** @return array<int,array<string,mixed>> */
    public function history( int $booking_id ): array {
        $history = get_post_meta( $booking_id, '_wbam_booking_status_history', true );
        return is_array( $history ) ? array_values( $history ) : array();
    }
}
