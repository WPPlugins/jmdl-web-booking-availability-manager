<?php

namespace WBAM\Bookings;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/** Payment ledger for WBAM Bookings. Gateway integration is intentionally separate. */
final class PaymentManager {
    /** @return array<string,string> */
    public static function method_labels(): array {
        return array(
            'manual'        => __( 'Manual', 'jmdl-web-booking-availability-manager' ),
            'cash'          => __( 'Cash', 'jmdl-web-booking-availability-manager' ),
            'bank_transfer' => __( 'Bank transfer', 'jmdl-web-booking-availability-manager' ),
            'card'          => __( 'Card', 'jmdl-web-booking-availability-manager' ),
            'other'         => __( 'Other', 'jmdl-web-booking-availability-manager' ),
        );
    }

    public static function offline_payments_enabled(): bool {
        return '1' === (string) get_option( 'wbam_payment_offline_enabled', '1' );
    }

    /** @return array<string,string> */
    public static function enabled_method_labels(): array {
        $labels = self::method_labels();
        $saved  = get_option( 'wbam_payment_offline_methods', array_keys( $labels ) );
        $saved  = is_array( $saved ) ? array_values( array_intersect( array_keys( $labels ), array_map( 'sanitize_key', $saved ) ) ) : array_keys( $labels );
        if ( ! $saved ) { $saved = array( 'manual' ); }
        return array_intersect_key( $labels, array_flip( $saved ) );
    }

    /** @var Workflow */
    private $workflow;
    public function __construct( Workflow $workflow ) { $this->workflow = $workflow; }

    /** @return array<string,mixed>|WP_Error */
    public function record( int $booking_id, float $amount, string $method = 'manual', string $reference = '', string $note = '', string $source = 'admin' ) {
        if ( ! $booking_id || PostTypes::BOOKING !== get_post_type( $booking_id ) ) {
            return new WP_Error( 'invalid_booking', __( 'The selected Booking is invalid.', 'jmdl-web-booking-availability-manager' ) );
        }
        $amount = round( max( 0, $amount ), 2 );
        if ( $amount <= 0 ) {
            return new WP_Error( 'invalid_payment_amount', __( 'Payment amount must be greater than zero.', 'jmdl-web-booking-availability-manager' ) );
        }
        if ( 'admin' === $source || 'admin_offline' === $source ) {
            if ( ! self::offline_payments_enabled() ) {
                return new WP_Error( 'offline_payments_disabled', __( 'Offline/manual payment recording is disabled in WBAM Payment settings.', 'jmdl-web-booking-availability-manager' ) );
            }
            $enabled_methods = self::enabled_method_labels();
            $candidate_method = sanitize_key( $method ) ?: 'manual';
            if ( ! isset( $enabled_methods[ $candidate_method ] ) ) {
                return new WP_Error( 'payment_method_disabled', __( 'That offline payment method is disabled in WBAM Payment settings.', 'jmdl-web-booking-availability-manager' ) );
            }
        }
        $total = round( max( 0, (float) get_post_meta( $booking_id, '_wbam_booking_price_grand_total', true ) ), 2 );
        $paid_before = round( max( 0, (float) get_post_meta( $booking_id, '_wbam_payment_amount_paid', true ) ), 2 );
        $balance_before = round( max( 0, $total - $paid_before ), 2 );
        if ( ! Workflow::partial_payments_enabled() && $balance_before > 0 && $amount + 0.00001 < $balance_before ) {
            return new WP_Error( 'partial_payments_disabled', __( 'Partial payments are disabled. Record the full remaining balance.', 'jmdl-web-booking-availability-manager' ) );
        }
        $paid_after = round( $paid_before + $amount, 2 );
        $status = ( $total > 0 && $paid_after + 0.00001 >= $total ) ? 'paid' : 'partial';
        $method = sanitize_key( $method ) ?: 'manual';
        $entry = array(
            'type'      => 'payment',
            'amount'    => $amount,
            'currency'  => (string) get_post_meta( $booking_id, '_wbam_booking_currency', true ) ?: 'PHP',
            'method'    => $method,
            'reference' => sanitize_text_field( $reference ),
            'note'      => sanitize_textarea_field( $note ),
            'source'    => sanitize_key( $source ) ?: 'system',
            'user_id'   => get_current_user_id(),
            'timestamp' => time(),
        );
        $history = get_post_meta( $booking_id, '_wbam_payment_history', true );
        $history = is_array( $history ) ? $history : array();
        $history[] = $entry;
        if ( count( $history ) > 100 ) { $history = array_slice( $history, -100 ); }
        update_post_meta( $booking_id, '_wbam_payment_history', $history );
        update_post_meta( $booking_id, '_wbam_payment_status', $status );
        update_post_meta( $booking_id, '_wbam_payment_amount_paid', $paid_after );
        update_post_meta( $booking_id, '_wbam_payment_last_method', $method );
        update_post_meta( $booking_id, '_wbam_payment_last_reference', sanitize_text_field( $reference ) );
        update_post_meta( $booking_id, '_wbam_payment_last_ts', time() );

        $booking_status = Workflow::normalize( (string) get_post_meta( $booking_id, '_wbam_booking_status', true ) );
        if ( 'cancelled' !== $booking_status ) {
            if ( 'paid' === $status ) {
                $transition = $this->workflow->transition(
                    $booking_id,
                    'paid',
                    $source,
                    __( 'Booking automatically marked Paid after the recorded payment reached the booking total.', 'jmdl-web-booking-availability-manager' )
                );
                if ( is_wp_error( $transition ) ) { return $transition; }
            } elseif ( 'partial' === $status ) {
                $transition = $this->workflow->transition(
                    $booking_id,
                    'partial_payment',
                    $source,
                    __( 'Booking automatically marked Partial Payment after a payment was recorded with a remaining balance.', 'jmdl-web-booking-availability-manager' )
                );
                if ( is_wp_error( $transition ) ) { return $transition; }
            }
        }
        return $this->summary( $booking_id );
    }

    /** @return array<string,mixed> */
    public function summary( int $booking_id ): array {
        $total = round( max( 0, (float) get_post_meta( $booking_id, '_wbam_booking_price_grand_total', true ) ), 2 );
        $paid  = round( max( 0, (float) get_post_meta( $booking_id, '_wbam_payment_amount_paid', true ) ), 2 );
        $status = (string) get_post_meta( $booking_id, '_wbam_payment_status', true );
        if ( '' === $status ) { $status = $paid > 0 ? ( $total > 0 && $paid >= $total ? 'paid' : 'partial' ) : 'unpaid'; }

        // Reconcile bookings created by v0.12.0, where a partial payment was
        // saved to the payment ledger but the Booking workflow status was not.
        $booking_status = Workflow::normalize( (string) get_post_meta( $booking_id, '_wbam_booking_status', true ) );
        if ( 'cancelled' !== $booking_status ) {
            $target_status = 'paid' === $status ? 'paid' : ( 'partial' === $status ? 'partial_payment' : '' );
            if ( $target_status && $booking_status !== $target_status && $this->workflow->can_transition( $booking_status, $target_status ) ) {
                $this->workflow->transition(
                    $booking_id,
                    $target_status,
                    'system',
                    __( 'Booking workflow reconciled with the saved payment balance.', 'jmdl-web-booking-availability-manager' )
                );
            }
        }

        $history = get_post_meta( $booking_id, '_wbam_payment_history', true );
        return array(
            'status'      => $status,
            'total'       => $total,
            'paid'        => $paid,
            'balance'     => round( max( 0, $total - $paid ), 2 ),
            'currency'    => (string) get_post_meta( $booking_id, '_wbam_booking_currency', true ) ?: 'PHP',
            'last_method' => (string) get_post_meta( $booking_id, '_wbam_payment_last_method', true ),
            'last_reference' => (string) get_post_meta( $booking_id, '_wbam_payment_last_reference', true ),
            'last_ts'     => absint( get_post_meta( $booking_id, '_wbam_payment_last_ts', true ) ),
            'history'     => is_array( $history ) ? array_values( $history ) : array(),
        );
    }
}
