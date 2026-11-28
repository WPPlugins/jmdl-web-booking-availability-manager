<?php

namespace WBAM\Customers;

use WBAM\Bookings\PostTypes as BookingPostTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Stable customer identity shared by WBAM bookings.
 *
 * Customer records are still booking-backed in Core, but each identity now gets
 * a persistent CUS-xxxxxx identifier stored on every matching Booking snapshot.
 */
final class Registry {

    public static function resolve( string $name, string $email, string $preferred = '' ): string {
        $preferred = self::sanitize_id( $preferred );
        if ( '' !== $preferred ) {
            return $preferred;
        }

        $name  = trim( $name );
        $email = strtolower( trim( $email ) );
        if ( '' === $name && '' === $email ) {
            return '';
        }

        $matching = self::matching_booking_ids( $name, $email );
        foreach ( $matching as $booking_id ) {
            $existing = self::sanitize_id( (string) get_post_meta( $booking_id, '_wbam_customer_id', true ) );
            if ( '' !== $existing ) {
                self::attach_to_bookings( $existing, $matching );
                return $existing;
            }
        }

        $customer_id = self::next_id();
        self::attach_to_bookings( $customer_id, $matching );
        return $customer_id;
    }


    /**
     * Normalize legacy customer IDs once, then keep them immutable.
     *
     * Early Core development builds assigned IDs lazily when the Customers screen
     * was first opened. This one-time repair orders identities by their earliest
     * Booking creation time and writes one stable ID to every matching snapshot.
     */
    public static function normalize_existing_ids_once(): void {
        if ( '1' === (string) get_option( 'wbam_customer_ids_normalized_v2', '' ) ) {
            return;
        }

        $booking_ids = get_posts( array(
            'post_type'      => BookingPostTypes::BOOKING,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'orderby'        => 'ID',
            'order'          => 'ASC',
        ) );

        $groups = array();
        foreach ( array_map( 'absint', $booking_ids ) as $booking_id ) {
            $name  = trim( (string) get_post_meta( $booking_id, '_wbam_customer_name', true ) );
            $email = strtolower( trim( (string) get_post_meta( $booking_id, '_wbam_customer_email', true ) ) );
            if ( '' === $name && '' === $email ) {
                continue;
            }
            $key = '' !== $email ? 'email:' . $email : 'name:' . strtolower( $name );
            $created = absint( get_post_meta( $booking_id, '_wbam_booking_created_ts', true ) );
            if ( ! $created ) {
                $created = absint( get_post_time( 'U', true, $booking_id ) );
            }
            if ( ! isset( $groups[ $key ] ) ) {
                $groups[ $key ] = array( 'first' => $created ?: $booking_id, 'ids' => array() );
            }
            $groups[ $key ]['first'] = min( (int) $groups[ $key ]['first'], $created ?: $booking_id );
            $groups[ $key ]['ids'][] = $booking_id;
        }

        uasort( $groups, static function ( array $a, array $b ): int {
            return (int) $a['first'] <=> (int) $b['first'];
        } );

        $sequence = 0;
        foreach ( $groups as $group ) {
            $sequence++;
            $customer_id = sprintf( 'CUS-%06d', $sequence );
            self::attach_to_bookings( $customer_id, array_values( array_unique( array_map( 'absint', $group['ids'] ) ) ) );
        }

        update_option( 'wbam_customer_sequence', $sequence, false );
        update_option( 'wbam_customer_ids_normalized_v2', '1', false );
    }

    public static function for_booking( int $booking_id ): string {
        $existing = self::sanitize_id( (string) get_post_meta( $booking_id, '_wbam_customer_id', true ) );
        if ( '' !== $existing ) {
            return $existing;
        }
        return self::resolve(
            (string) get_post_meta( $booking_id, '_wbam_customer_name', true ),
            (string) get_post_meta( $booking_id, '_wbam_customer_email', true )
        );
    }

    /** @return array<int,int> */
    private static function matching_booking_ids( string $name, string $email ): array {
        $meta_query = array( 'relation' => 'AND' );
        if ( '' !== $email ) {
            $meta_query[] = array( 'key' => '_wbam_customer_email', 'value' => $email, 'compare' => '=' );
        } elseif ( '' !== $name ) {
            $meta_query[] = array( 'key' => '_wbam_customer_name', 'value' => $name, 'compare' => '=' );
        }
        if ( 1 === count( $meta_query ) ) {
            return array();
        }
        return array_map( 'absint', get_posts( array(
            'post_type'      => BookingPostTypes::BOOKING,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_query'     => $meta_query,
        ) ) );
    }

    /** @param array<int,int> $booking_ids */
    private static function attach_to_bookings( string $customer_id, array $booking_ids ): void {
        foreach ( $booking_ids as $booking_id ) {
            update_post_meta( $booking_id, '_wbam_customer_id', $customer_id );
        }
    }

    private static function next_id(): string {
        $sequence = max( 0, absint( get_option( 'wbam_customer_sequence', 0 ) ) ) + 1;
        update_option( 'wbam_customer_sequence', $sequence, false );
        return sprintf( 'CUS-%06d', $sequence );
    }

    private static function sanitize_id( string $value ): string {
        $value = strtoupper( trim( $value ) );
        return preg_match( '/^CUS-\\d{6,}$/', $value ) ? $value : '';
    }
}
