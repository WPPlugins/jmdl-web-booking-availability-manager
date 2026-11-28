<?php

namespace WBAM\Bookings;

defined( 'ABSPATH' ) || exit;

/** Automatic time-based booking lifecycle transitions. */
final class Lifecycle {

    public const CRON_HOOK = 'wbam_booking_lifecycle_tick';

    private Workflow $workflow;

    public function __construct( Workflow $workflow ) {
        $this->workflow = $workflow;
    }

    public function register(): void {
        add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) );
        add_action( 'init', array( $this, 'ensure_schedule' ), 12 );
        add_action( 'init', array( $this, 'maybe_process_due_bookings' ), 20 );
        add_action( 'admin_init', array( $this, 'maybe_process_due_bookings' ), 100 );
        add_action( 'wp_loaded', array( $this, 'maybe_process_due_bookings' ), 100 );
        add_action( self::CRON_HOOK, array( $this, 'process_due_bookings' ) );
    }

    /** @param array<string,array<string,mixed>> $schedules */
    public function cron_schedules( array $schedules ): array {
        if ( ! isset( $schedules['wbam_one_minute'] ) ) {
            $schedules['wbam_one_minute'] = array(
                'interval' => MINUTE_IN_SECONDS,
                'display'  => __( 'Every Minute (WBAM)', 'jmdl-web-booking-availability-manager' ),
            );
        }
        return $schedules;
    }

    public function ensure_schedule(): void {
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time() + MINUTE_IN_SECONDS, 'wbam_one_minute', self::CRON_HOOK );
        }
    }

    /** Lazy safety net so lifecycle changes also happen on normal site/admin traffic. */
    public function maybe_process_due_bookings(): void {
        if ( get_transient( 'wbam_booking_lifecycle_lock' ) ) {
            return;
        }
        set_transient( 'wbam_booking_lifecycle_lock', 1, 5 );
        $this->process_due_bookings();
    }

    public function process_due_bookings(): void {
        $now = time();

        if ( self::auto_cancel_enabled() ) {
            $this->cancel_expired_pending_payments( $now );
        }

        if ( self::auto_complete_enabled() ) {
            $this->transition_due(
                'paid',
                '_wbam_booking_end_ts',
                $now,
                'completed',
                __( 'Automatically completed because the paid booking period has ended.', 'jmdl-web-booking-availability-manager' )
            );
        }
    }

    /** Auto-cancel uses the booking received/created time, not the booked start time. */
    private function cancel_expired_pending_payments( int $now ): void {
        $delay = self::auto_cancel_delay_seconds();
        if ( $delay <= 0 ) {
            return;
        }

        // Do not rely on a WP meta_query here. Older builds have used
        // more than one raw value for the customer-facing Pending Payment state,
        // and an exact SQL meta comparison can silently skip otherwise valid rows.
        // Load the small booking ID set first, then normalize each status in PHP.
        $ids = get_posts(
            array(
                'post_type'      => PostTypes::BOOKING,
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'orderby'        => 'ID',
                'order'          => 'ASC',
                'no_found_rows'  => true,
            )
        );

        foreach ( $ids as $booking_id ) {
            $booking_id = absint( $booking_id );
            $raw_status = sanitize_key( (string) get_post_meta( $booking_id, '_wbam_booking_status', true ) );

            // Current Core stores Pending Payment as booking_received. Keep a
            // compatibility alias for builds that may have stored pending_payment.
            if ( 'pending_payment' === $raw_status ) {
                $raw_status = 'booking_received';
            }

            if ( 'booking_received' !== Workflow::normalize( $raw_status ) ) {
                continue;
            }

            $created = self::booking_created_timestamp( $booking_id );
            if ( $created <= 0 || ( $created + $delay ) > $now ) {
                continue;
            }

            $this->workflow->transition(
                $booking_id,
                'cancelled',
                'automatic_lifecycle',
                sprintf(
                    /* translators: %s: configured payment window. */
                    __( 'Automatically cancelled because payment was not received within %s of booking creation.', 'jmdl-web-booking-availability-manager' ),
                    self::auto_cancel_delay_label()
                )
            );
        }
    }

    private function transition_due( string $from, string $time_key, int $now, string $to, string $note ): void {
        $ids = get_posts(
            array(
                'post_type'      => PostTypes::BOOKING,
                'post_status'    => 'publish',
                'posts_per_page' => 200,
                'fields'         => 'ids',
                'orderby'        => 'ID',
                'order'          => 'ASC',
                'meta_query'     => array(
                    'relation' => 'AND',
                    array(
                        'key'     => '_wbam_booking_status',
                        'value'   => $from,
                        'compare' => '=',
                    ),
                    array(
                        'key'     => $time_key,
                        'value'   => 0,
                        'compare' => '>',
                        'type'    => 'NUMERIC',
                    ),
                    array(
                        'key'     => $time_key,
                        'value'   => $now,
                        'compare' => '<=',
                        'type'    => 'NUMERIC',
                    ),
                ),
            )
        );

        foreach ( $ids as $booking_id ) {
            $this->workflow->transition( absint( $booking_id ), $to, 'automatic_lifecycle', $note );
        }
    }

    public static function auto_cancel_enabled(): bool {
        return '1' === (string) get_option( 'wbam_payment_auto_cancel_enabled', '0' );
    }

    public static function auto_complete_enabled(): bool {
        return '1' === (string) get_option( 'wbam_payment_auto_complete_enabled', '1' );
    }

    public static function auto_cancel_value(): int {
        return max( 1, absint( get_option( 'wbam_payment_auto_cancel_value', 24 ) ) );
    }

    public static function auto_cancel_unit(): string {
        $unit = sanitize_key( (string) get_option( 'wbam_payment_auto_cancel_unit', 'hours' ) );
        return in_array( $unit, array( 'minutes', 'hours', 'days' ), true ) ? $unit : 'hours';
    }

    public static function auto_cancel_delay_seconds(): int {
        $multipliers = array(
            'minutes' => MINUTE_IN_SECONDS,
            'hours'   => HOUR_IN_SECONDS,
            'days'    => DAY_IN_SECONDS,
        );
        $unit = self::auto_cancel_unit();
        return self::auto_cancel_value() * $multipliers[ $unit ];
    }

    public static function auto_cancel_delay_label(): string {
        $value = self::auto_cancel_value();
        $unit  = self::auto_cancel_unit();
        $labels = array(
            'minutes' => _n( 'minute', 'minutes', $value, 'jmdl-web-booking-availability-manager' ),
            'hours'   => _n( 'hour', 'hours', $value, 'jmdl-web-booking-availability-manager' ),
            'days'    => _n( 'day', 'days', $value, 'jmdl-web-booking-availability-manager' ),
        );
        return $value . ' ' . $labels[ $unit ];
    }

    private static function booking_created_timestamp( int $booking_id ): int {
        $stored = absint( get_post_meta( $booking_id, '_wbam_booking_created_ts', true ) );
        if ( $stored > 0 ) {
            return $stored;
        }

        $post = get_post( $booking_id );
        if ( ! $post ) {
            return 0;
        }

        $created = get_post_datetime( $post, 'date', 'gmt' );
        return $created ? $created->getTimestamp() : 0;
    }

    public static function clear_schedule(): void {
        wp_clear_scheduled_hook( self::CRON_HOOK );
    }
}
