<?php

namespace WBAM\Bookings;

defined( 'ABSPATH' ) || exit;

/** Core transactional booking emails with administrator-customizable templates. */
final class EmailManager {

    public function register(): void {
        add_action( 'wbam_booking_created', array( $this, 'booking_created' ), 10, 1 );
        add_action( 'wbam_booking_status_changed', array( $this, 'status_changed' ), 10, 3 );
        add_action( 'wbam_email_dispatch_fallback_v3', array( $this, 'send_dispatched_email' ), 10, 2 );
        add_action( 'wp_ajax_wbam_dispatch_email_event', array( $this, 'handle_dispatch_email_event' ) );
        add_action( 'wp_ajax_nopriv_wbam_dispatch_email_event', array( $this, 'handle_dispatch_email_event' ) );
        $this->cleanup_legacy_dispatch_hooks();
    }

    /** Remove obsolete queues from earlier delivery engines once. */
    private function cleanup_legacy_dispatch_hooks(): void {
        if ( '1' === (string) get_option( 'wbam_email_dispatch_v3_cleanup_done', '0' ) ) {
            return;
        }
        foreach ( array( 'wbam_email_dispatch_fallback', 'wbam_send_status_emails', 'wbam_send_single_template_email' ) as $hook ) {
            wp_clear_scheduled_hook( $hook );
        }
        update_option( 'wbam_email_dispatch_v3_cleanup_done', '1', false );
    }

    /** Whether the Partial Payment workflow is enabled in Core payment settings. */
    public static function partial_payment_enabled(): bool {
        return '1' === (string) get_option( 'wbam_payment_partial_enabled', '1' );
    }

    /** @return array<string,array<string,string>> */
    public static function template_definitions(): array {
        return array(
            'customer_created' => array(
                'group'   => 'customer',
                'event'   => 'created',
                'label'   => __( 'Customer — New Booking', 'jmdl-web-booking-availability-manager' ),
                'subject' => __( 'Booking received — {reference}', 'jmdl-web-booking-availability-manager' ),
                'heading' => __( 'Booking received', 'jmdl-web-booking-availability-manager' ),
                'message' => __( 'Your booking has been received. Current status: {status}.', 'jmdl-web-booking-availability-manager' ),
            ),
            'admin_created' => array(
                'group'   => 'admin',
                'event'   => 'created',
                'label'   => __( 'Admin — New Booking', 'jmdl-web-booking-availability-manager' ),
                'subject' => __( '[WBAM] New booking — {reference}', 'jmdl-web-booking-availability-manager' ),
                'heading' => __( 'New booking', 'jmdl-web-booking-availability-manager' ),
                'message' => __( 'A new booking has been created in WBAM.', 'jmdl-web-booking-availability-manager' ),
            ),
            'customer_revised_waiting_payment' => array(
                'group'   => 'customer',
                'event'   => 'revised_waiting_payment',
                'label'   => __( 'Customer — Revised Booking', 'jmdl-web-booking-availability-manager' ),
                'subject' => __( 'Booking revised — {reference}', 'jmdl-web-booking-availability-manager' ),
                'heading' => __( 'Booking revised', 'jmdl-web-booking-availability-manager' ),
                'message' => __( 'Your booking has been revised. Current status: {status}.', 'jmdl-web-booking-availability-manager' ),
            ),
            'admin_revised_waiting_payment' => array(
                'group'   => 'admin',
                'event'   => 'revised_waiting_payment',
                'label'   => __( 'Admin — Revised Booking', 'jmdl-web-booking-availability-manager' ),
                'subject' => __( '[WBAM] Booking revised — {reference}', 'jmdl-web-booking-availability-manager' ),
                'heading' => __( 'Booking revised', 'jmdl-web-booking-availability-manager' ),
                'message' => __( 'Booking {reference} has been revised and is waiting for payment.', 'jmdl-web-booking-availability-manager' ),
            ),
            'customer_partial_payment' => array(
                'group'   => 'customer',
                'event'   => 'partial_payment',
                'label'   => __( 'Customer — Partial Payment', 'jmdl-web-booking-availability-manager' ),
                'subject' => __( 'Partial payment received — {reference}', 'jmdl-web-booking-availability-manager' ),
                'heading' => __( 'Partial payment received', 'jmdl-web-booking-availability-manager' ),
                'message' => __( 'We received a partial payment for your booking. Paid: {paid}. Remaining balance: {balance}.', 'jmdl-web-booking-availability-manager' ),
            ),
            'admin_partial_payment' => array(
                'group'   => 'admin',
                'event'   => 'partial_payment',
                'label'   => __( 'Admin — Partial Payment', 'jmdl-web-booking-availability-manager' ),
                'subject' => __( '[WBAM] Partial payment — {reference}', 'jmdl-web-booking-availability-manager' ),
                'heading' => __( 'Partial payment recorded', 'jmdl-web-booking-availability-manager' ),
                'message' => __( 'A partial payment was recorded for {reference}. Paid: {paid}. Balance: {balance}.', 'jmdl-web-booking-availability-manager' ),
            ),
            'customer_paid' => array(
                'group'   => 'customer',
                'event'   => 'paid',
                'label'   => __( 'Customer — Paid', 'jmdl-web-booking-availability-manager' ),
                'subject' => __( 'Booking paid — {reference}', 'jmdl-web-booking-availability-manager' ),
                'heading' => __( 'Booking paid', 'jmdl-web-booking-availability-manager' ),
                'message' => __( 'Your booking status is now Paid.', 'jmdl-web-booking-availability-manager' ),
            ),
            'admin_paid' => array(
                'group'   => 'admin',
                'event'   => 'paid',
                'label'   => __( 'Admin — Paid', 'jmdl-web-booking-availability-manager' ),
                'subject' => __( '[WBAM] Booking paid — {reference}', 'jmdl-web-booking-availability-manager' ),
                'heading' => __( 'Booking paid', 'jmdl-web-booking-availability-manager' ),
                'message' => __( 'Booking {reference} is now fully paid.', 'jmdl-web-booking-availability-manager' ),
            ),
            'customer_cancelled' => array(
                'group'   => 'customer',
                'event'   => 'cancelled',
                'label'   => __( 'Customer — Cancelled', 'jmdl-web-booking-availability-manager' ),
                'subject' => __( 'Booking cancelled — {reference}', 'jmdl-web-booking-availability-manager' ),
                'heading' => __( 'Booking cancelled', 'jmdl-web-booking-availability-manager' ),
                'message' => __( 'Your booking has been cancelled.', 'jmdl-web-booking-availability-manager' ),
            ),
            'admin_cancelled' => array(
                'group'   => 'admin',
                'event'   => 'cancelled',
                'label'   => __( 'Admin — Cancelled', 'jmdl-web-booking-availability-manager' ),
                'subject' => __( '[WBAM] Booking cancelled — {reference}', 'jmdl-web-booking-availability-manager' ),
                'heading' => __( 'Booking cancelled', 'jmdl-web-booking-availability-manager' ),
                'message' => __( 'Booking {reference} has been cancelled and its availability released.', 'jmdl-web-booking-availability-manager' ),
            ),
            'customer_completed' => array(
                'group'   => 'customer',
                'event'   => 'completed',
                'label'   => __( 'Customer — Completed', 'jmdl-web-booking-availability-manager' ),
                'subject' => __( 'Booking completed — {reference}', 'jmdl-web-booking-availability-manager' ),
                'heading' => __( 'Booking completed', 'jmdl-web-booking-availability-manager' ),
                'message' => __( 'Your booking is now completed. Thank you.', 'jmdl-web-booking-availability-manager' ),
            ),
            'admin_completed' => array(
                'group'   => 'admin',
                'event'   => 'completed',
                'label'   => __( 'Admin — Completed', 'jmdl-web-booking-availability-manager' ),
                'subject' => __( '[WBAM] Booking completed — {reference}', 'jmdl-web-booking-availability-manager' ),
                'heading' => __( 'Booking completed', 'jmdl-web-booking-availability-manager' ),
                'message' => __( 'Booking {reference} has been completed.', 'jmdl-web-booking-availability-manager' ),
            ),
        );
    }

    /** @return array<string,string> */
    public static function placeholders(): array {
        return array(
            '{reference}'      => __( 'Booking reference', 'jmdl-web-booking-availability-manager' ),
            '{customer_name}'  => __( 'Customer name', 'jmdl-web-booking-availability-manager' ),
            '{customer_email}' => __( 'Customer email', 'jmdl-web-booking-availability-manager' ),
            '{customer_phone}' => __( 'Customer phone', 'jmdl-web-booking-availability-manager' ),
            '{customer_address}' => __( 'Customer address', 'jmdl-web-booking-availability-manager' ),
            '{booking_notes}'    => __( 'Booking notes', 'jmdl-web-booking-availability-manager' ),
            '{venue}'          => __( 'Venue / court', 'jmdl-web-booking-availability-manager' ),
            '{bookable_item}'  => __( 'Bookable item', 'jmdl-web-booking-availability-manager' ),
            '{booking_date}'   => __( 'Booking date', 'jmdl-web-booking-availability-manager' ),
            '{booking_time}'   => __( 'Booking time', 'jmdl-web-booking-availability-manager' ),
            '{duration}'       => __( 'Duration', 'jmdl-web-booking-availability-manager' ),
            '{status}'         => __( 'Current booking status', 'jmdl-web-booking-availability-manager' ),
            '{total}'          => __( 'Booking total', 'jmdl-web-booking-availability-manager' ),
            '{paid}'           => __( 'Amount paid', 'jmdl-web-booking-availability-manager' ),
            '{balance}'        => __( 'Remaining balance', 'jmdl-web-booking-availability-manager' ),
            '{services}'       => __( 'Services / add-ons as text', 'jmdl-web-booking-availability-manager' ),
            '{site_name}'      => __( 'WordPress site name', 'jmdl-web-booking-availability-manager' ),
        );
    }

    /** @return array<string,mixed> */
    public static function global_settings(): array {
        $defaults = array(
            'logo_url'                 => '',
            'logo_width'               => 190,
            'logo_height'              => 90,
            'from_name'                => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
            'footer'                   => __( 'Thank you. We look forward to seeing you.', 'jmdl-web-booking-availability-manager' ),
            'customer_sections'         => array(
                'show_customer_information' => '1',
                'show_booking_information'  => '1',
                'show_payment_information'  => '1',
                'show_services'             => '1',
                'attach_paid_receipt'       => '0',
            ),
            'admin_sections'            => array(
                'show_customer_information' => '1',
                'show_booking_information'  => '1',
                'show_payment_information'  => '1',
                'show_services'             => '1',
                'attach_paid_receipt'       => '0',
            ),
        );
        $saved = get_option( 'wbam_email_global_settings', array() );
        $saved = is_array( $saved ) ? $saved : array();

        // Migrate the original shared generated-section flags without changing
        // existing email output. New installs and future saves use independent
        // customer/admin section settings.
        foreach ( array( 'customer_sections', 'admin_sections' ) as $section_key ) {
            if ( ! isset( $saved[ $section_key ] ) || ! is_array( $saved[ $section_key ] ) ) {
                $saved[ $section_key ] = array();
                foreach ( array( 'show_customer_information', 'show_booking_information', 'show_payment_information', 'show_services' ) as $legacy_key ) {
                    if ( isset( $saved[ $legacy_key ] ) ) {
                        $saved[ $section_key ][ $legacy_key ] = '1' === (string) $saved[ $legacy_key ] ? '1' : '0';
                    }
                }
            }
        }
        $merged = array_merge( $defaults, $saved );
        $merged['customer_sections'] = array_merge( $defaults['customer_sections'], is_array( $saved['customer_sections'] ?? null ) ? $saved['customer_sections'] : array() );
        $merged['admin_sections'] = array_merge( $defaults['admin_sections'], is_array( $saved['admin_sections'] ?? null ) ? $saved['admin_sections'] : array() );
        return $merged;
    }

    /** @param array<string,mixed> $settings
     *  @return array<string,mixed>
     */
    public static function sanitize_global_settings( array $settings ): array {
        $width = isset( $settings['logo_width'] ) ? absint( $settings['logo_width'] ) : 190;
        $height = isset( $settings['logo_height'] ) ? absint( $settings['logo_height'] ) : 90;
        return array(
            'logo_url'                  => isset( $settings['logo_url'] ) ? esc_url_raw( wp_unslash( $settings['logo_url'] ) ) : '',
            'logo_width'                => min( 600, max( 40, $width ) ),
            'logo_height'               => min( 300, max( 30, $height ) ),
            'from_name'                 => isset( $settings['from_name'] ) ? sanitize_text_field( wp_unslash( $settings['from_name'] ) ) : '',
            'footer'                    => isset( $settings['footer'] ) ? wp_kses_post( wp_unslash( $settings['footer'] ) ) : '',
            'customer_sections'         => self::sanitize_section_settings( isset( $settings['customer_sections'] ) && is_array( $settings['customer_sections'] ) ? $settings['customer_sections'] : array() ),
            'admin_sections'            => self::sanitize_section_settings( isset( $settings['admin_sections'] ) && is_array( $settings['admin_sections'] ) ? $settings['admin_sections'] : array() ),
        );
    }


    /** @param array<string,mixed> $settings
     *  @return array<string,string>
     */
    private static function sanitize_section_settings( array $settings ): array {
        return array(
            'show_customer_information' => isset( $settings['show_customer_information'] ) ? '1' : '0',
            'show_booking_information'  => isset( $settings['show_booking_information'] ) ? '1' : '0',
            'show_payment_information'  => isset( $settings['show_payment_information'] ) ? '1' : '0',
            'show_services'             => isset( $settings['show_services'] ) ? '1' : '0',
            'attach_paid_receipt'       => isset( $settings['attach_paid_receipt'] ) ? '1' : '0',
        );
    }

    /** @return array<string,mixed> */
    public static function template( string $key ): array {
        $definitions = self::template_definitions();
        if ( ! isset( $definitions[ $key ] ) ) {
            return array();
        }
        $saved = get_option( 'wbam_email_templates', array() );
        $saved = is_array( $saved ) ? $saved : array();
        $custom = isset( $saved[ $key ] ) && is_array( $saved[ $key ] ) ? $saved[ $key ] : array();
        return array_merge(
            $definitions[ $key ],
            array(
                'enabled' => ! isset( $custom['enabled'] ) || '0' !== (string) $custom['enabled'],
                'subject' => isset( $custom['subject'] ) && '' !== trim( (string) $custom['subject'] ) ? (string) $custom['subject'] : $definitions[ $key ]['subject'],
                'heading' => isset( $custom['heading'] ) && '' !== trim( (string) $custom['heading'] ) ? (string) $custom['heading'] : $definitions[ $key ]['heading'],
                'message' => isset( $custom['message'] ) && '' !== trim( (string) $custom['message'] ) ? (string) $custom['message'] : $definitions[ $key ]['message'],
            )
        );
    }

    /**
     * Repair the dev113+ regression where a template absent from a submitted
     * Customer/Admin tab could be saved as disabled. Only untouched default
     * templates are repaired, so deliberately customized disabled templates stay off.
     */
    private function repair_accidentally_disabled_templates(): void {
        if ( '1' === (string) get_option( 'wbam_email_template_tab_regression_repaired_v120', '0' ) ) {
            return;
        }

        $saved = get_option( 'wbam_email_templates', array() );
        $saved = is_array( $saved ) ? $saved : array();
        $affected = array(
            'customer_created', 'admin_created',
            'customer_paid', 'admin_paid',
            'customer_cancelled', 'admin_cancelled',
        );
        foreach ( $affected as $key ) {
            if ( ! isset( $saved[ $key ] ) || ! is_array( $saved[ $key ] ) ) {
                $definition = self::template_definitions()[ $key ] ?? array();
                if ( $definition ) {
                    $saved[ $key ] = array(
                        'enabled' => '1',
                        'subject' => (string) $definition['subject'],
                        'heading' => (string) $definition['heading'],
                        'message' => (string) $definition['message'],
                    );
                }
                continue;
            }
            // These six templates were all enabled before the tab regression.
            // Restore that state once; subsequent explicit user changes are preserved.
            $saved[ $key ]['enabled'] = '1';
        }
        update_option( 'wbam_email_templates', $saved, false );
        update_option( 'wbam_email_template_tab_regression_repaired_v120', '1', false );
    }

    /**
     * Dev124 targeted recovery: real event sends honor the Enabled flag while
     * test sends intentionally bypass it. Earlier tab-save regressions could
     * therefore leave Admin Paid/Cancelled disabled even though test email works.
     * Only default/untouched content is repaired so a deliberately customized
     * disabled template remains disabled.
     */
    private function repair_legacy_admin_status_templates(): void {
        if ( '1' === (string) get_option( 'wbam_email_admin_status_repaired_v124', '0' ) ) {
            return;
        }

        $definitions = self::template_definitions();
        $saved = get_option( 'wbam_email_templates', array() );
        $saved = is_array( $saved ) ? $saved : array();
        $changed = false;

        foreach ( array( 'admin_paid', 'admin_cancelled' ) as $key ) {
            $definition = $definitions[ $key ] ?? array();
            if ( ! $definition ) {
                continue;
            }

            if ( ! isset( $saved[ $key ] ) || ! is_array( $saved[ $key ] ) ) {
                $saved[ $key ] = array(
                    'enabled' => '1',
                    'subject' => (string) $definition['subject'],
                    'heading' => (string) $definition['heading'],
                    'message' => (string) $definition['message'],
                );
                $changed = true;
                continue;
            }

            $current = $saved[ $key ];
            if ( '0' !== (string) ( $current['enabled'] ?? '1' ) ) {
                continue;
            }

            $subject = trim( (string) ( $current['subject'] ?? '' ) );
            $heading = trim( (string) ( $current['heading'] ?? '' ) );
            $message = trim( wp_strip_all_tags( (string) ( $current['message'] ?? '' ) ) );
            $default_message = trim( wp_strip_all_tags( (string) $definition['message'] ) );

            $looks_untouched = ( '' === $subject || $subject === (string) $definition['subject'] )
                && ( '' === $heading || $heading === (string) $definition['heading'] )
                && ( '' === $message || $message === $default_message );

            if ( $looks_untouched ) {
                $saved[ $key ]['enabled'] = '1';
                $changed = true;
            }
        }

        if ( $changed ) {
            update_option( 'wbam_email_templates', $saved, false );
        }
        update_option( 'wbam_email_admin_status_repaired_v124', '1', false );
    }

    /** @param array<string,mixed> $templates */
    public static function sanitize_templates( array $templates ): array {
        $clean = array();
        $saved = get_option( 'wbam_email_templates', array() );
        $saved = is_array( $saved ) ? $saved : array();
        foreach ( self::template_definitions() as $key => $definition ) {
            // Templates hidden by another Core setting (for example Partial Payment)
            // are not posted. Preserve their saved configuration instead of resetting it.
            if ( ! isset( $templates[ $key ] ) && isset( $saved[ $key ] ) && is_array( $saved[ $key ] ) ) {
                $existing = $saved[ $key ];
                $clean[ $key ] = array(
                    'enabled' => isset( $existing['enabled'] ) && '0' === (string) $existing['enabled'] ? '0' : '1',
                    'subject' => isset( $existing['subject'] ) ? sanitize_text_field( (string) $existing['subject'] ) : $definition['subject'],
                    'heading' => isset( $existing['heading'] ) ? sanitize_text_field( (string) $existing['heading'] ) : $definition['heading'],
                    'message' => isset( $existing['message'] ) ? wp_kses_post( (string) $existing['message'] ) : $definition['message'],
                );
                continue;
            }
            if ( ! isset( $templates[ $key ] ) || ! is_array( $templates[ $key ] ) ) {
                $existing = isset( $saved[ $key ] ) && is_array( $saved[ $key ] ) ? $saved[ $key ] : array();
                $clean[ $key ] = array(
                    'enabled' => isset( $existing['enabled'] ) && '0' === (string) $existing['enabled'] ? '0' : '1',
                    'subject' => isset( $existing['subject'] ) && '' !== trim( (string) $existing['subject'] ) ? sanitize_text_field( (string) $existing['subject'] ) : $definition['subject'],
                    'heading' => isset( $existing['heading'] ) && '' !== trim( (string) $existing['heading'] ) ? sanitize_text_field( (string) $existing['heading'] ) : $definition['heading'],
                    'message' => isset( $existing['message'] ) && '' !== trim( (string) $existing['message'] ) ? wp_kses_post( (string) $existing['message'] ) : $definition['message'],
                );
                continue;
            }

            $input = $templates[ $key ];
            $clean[ $key ] = array(
                'enabled' => isset( $input['enabled'] ) ? '1' : '0',
                'subject' => isset( $input['subject'] ) ? sanitize_text_field( wp_unslash( $input['subject'] ) ) : $definition['subject'],
                'heading' => isset( $input['heading'] ) ? sanitize_text_field( wp_unslash( $input['heading'] ) ) : $definition['heading'],
                'message' => isset( $input['message'] ) ? wp_kses_post( wp_unslash( $input['message'] ) ) : $definition['message'],
            );
        }
        return $clean;
    }

    /** Send one configured template as a test using built-in sample data. */
    public static function send_test_template( string $key, string $to ): bool {
        $to = sanitize_email( $to );
        if ( ! $to || ! is_email( $to ) || ! isset( self::template_definitions()[ $key ] ) ) {
            return false;
        }
        $definition = self::template_definitions()[ $key ];
        if ( 'partial_payment' === (string) ( $definition['event'] ?? '' ) && ! self::partial_payment_enabled() ) {
            return false;
        }
        $manager = new self();
        return $manager->send_template( 0, $key, $to, true );
    }

    public function booking_created( int $booking_id ): void {
        if ( ! $booking_id || PostTypes::BOOKING !== get_post_type( $booking_id ) ) {
            return;
        }

        // New-booking notifications must not depend on a follow-up browser AJAX
        // request. Send both recipients from the server-side booking-created
        // event. send_dispatched_email() records successful deliveries, so the
        // existing browser dispatcher and cron fallback remain safe backups
        // without causing duplicate messages. Failed sends schedule their own
        // retry through the existing delivery engine.
        $this->send_dispatched_email( $booking_id, 'admin_created' );
        $this->send_dispatched_email( $booking_id, 'customer_created' );
    }

    public function status_changed( int $booking_id, string $from, string $to ): void {
        unset( $from );
        if ( ! $booking_id || PostTypes::BOOKING !== get_post_type( $booking_id ) ) {
            return;
        }
        $to = Workflow::normalize( $to );
        if ( 'partial_payment' === $to && ! self::partial_payment_enabled() ) {
            return;
        }
        if ( ! in_array( $to, array( 'revised_waiting_payment', 'partial_payment', 'paid', 'cancelled', 'completed' ), true ) ) {
            return;
        }
        $this->schedule_event_fallback( $booking_id, $to );
    }

    /** Public token embedded only in the successful frontend booking response. */
    public static function frontend_dispatch_token( int $booking_id, string $event = 'created' ): string {
        $event = sanitize_key( $event );
        $seed = 'created' === $event
            ? absint( get_post_meta( $booking_id, '_wbam_booking_created_ts', true ) )
            : absint( get_post_meta( $booking_id, '_wbam_booking_status_changed_ts', true ) );
        if ( ! $booking_id || $seed <= 0 ) {
            return '';
        }
        return hash_hmac( 'sha256', $booking_id . '|' . $event . '|' . $seed, wp_salt( 'auth' ) );
    }

    /**
     * Immediate browser-triggered background dispatch.
     *
     * The booking/payment AJAX request returns first. A second fetch calls this
     * endpoint without blocking the UI; this endpoint sends Customer then Admin
     * sequentially, so SMTP connections never race each other.
     */
    public function handle_dispatch_email_event(): void {
        $booking_id = isset( $_POST['booking_id'] ) ? absint( $_POST['booking_id'] ) : 0;
        $event      = isset( $_POST['event'] ) ? sanitize_key( wp_unslash( $_POST['event'] ) ) : '';
        $allowed    = array( 'created', 'revised_waiting_payment', 'partial_payment', 'paid', 'cancelled', 'completed' );

        if ( ! $booking_id || ! in_array( $event, $allowed, true ) || PostTypes::BOOKING !== get_post_type( $booking_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid email dispatch request.', 'jmdl-web-booking-availability-manager' ) ), 400 );
        }

        if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
            check_ajax_referer( 'wbam_dispatch_email_event', 'nonce' );
        } else {
            $token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
            $expected = self::frontend_dispatch_token( $booking_id, $event );
            if ( '' === $expected || '' === $token || ! hash_equals( $expected, $token ) ) {
                wp_send_json_error( array( 'message' => __( 'Invalid email dispatch token.', 'jmdl-web-booking-availability-manager' ) ), 403 );
            }
        }

        if ( 'created' !== $event ) {
            $current = Workflow::normalize( (string) get_post_meta( $booking_id, '_wbam_booking_status', true ) );
            if ( $current !== Workflow::normalize( $event ) ) {
                wp_send_json_success( array( 'stale' => true ) );
            }
        }

        @ignore_user_abort( true );

        $audience = isset( $_POST['audience'] ) ? sanitize_key( wp_unslash( $_POST['audience'] ) ) : '';
        if ( in_array( $audience, array( 'customer', 'admin' ), true ) ) {
            $sent = $this->send_dispatched_email( $booking_id, $audience . '_' . $event );
            wp_send_json_success( array( $audience => $sent ) );
        }

        // Backward compatibility for older frontend/admin assets that do not
        // provide an audience. Keep the original sequential behavior.
        $customer = $this->send_dispatched_email( $booking_id, 'customer_' . $event );
        $admin    = $this->send_dispatched_email( $booking_id, 'admin_' . $event );

        wp_send_json_success(
            array(
                'customer' => $customer,
                'admin'    => $admin,
            )
        );
    }

    /** Schedule recipient-specific fallback jobs. These are backup only. */
    private function schedule_event_fallback( int $booking_id, string $event ): void {
        foreach ( array( 'customer_' . $event, 'admin_' . $event ) as $key ) {
            if ( ! isset( self::template_definitions()[ $key ] ) ) {
                continue;
            }
            $args = array( $booking_id, $key );
            if ( ! wp_next_scheduled( 'wbam_email_dispatch_fallback_v3', $args ) ) {
                wp_schedule_single_event( time() + 120, 'wbam_email_dispatch_fallback_v3', $args );
            }
        }
    }

    /** Browser dispatcher and Cron fallback both use this single-template method. */
    public function send_dispatched_email( int $booking_id, string $key ): bool {
        if ( ! $booking_id || PostTypes::BOOKING !== get_post_type( $booking_id ) ) {
            return false;
        }

        $key      = sanitize_key( $key );
        $template = self::template( $key );
        if ( ! $template ) {
            return false;
        }
        // Disabled notifications are intentionally complete, not failed jobs.
        if ( empty( $template['enabled'] ) ) {
            return true;
        }

        $event = (string) ( $template['event'] ?? '' );
        if ( 'created' !== $event ) {
            $current = Workflow::normalize( (string) get_post_meta( $booking_id, '_wbam_booking_status', true ) );
            if ( Workflow::normalize( $event ) !== $current ) {
                return true;
            }
        }

        $seed = $this->dispatch_seed_v3( $booking_id, $key );
        if ( $seed <= 0 ) {
            return false;
        }

        $delivery_id = $key . ':' . $seed;
        if ( $this->was_delivered_v3( $booking_id, $delivery_id ) ) {
            return true;
        }

        $sent = $this->send_template( $booking_id, $key );
        if ( $sent ) {
            $this->mark_delivered_v3( $booking_id, $delivery_id );
            delete_post_meta( $booking_id, '_wbam_email_attempts_v3_' . md5( $delivery_id ) );
            return true;
        }

        $attempt_key = '_wbam_email_attempts_v3_' . md5( $delivery_id );
        $attempts    = absint( get_post_meta( $booking_id, $attempt_key, true ) ) + 1;
        update_post_meta( $booking_id, $attempt_key, $attempts );
        update_post_meta( $booking_id, '_wbam_last_email_error', SmtpMailer::last_error() );
        update_post_meta( $booking_id, '_wbam_last_email_error_key', $key );

        if ( $attempts < 3 ) {
            $args = array( $booking_id, $key );
            if ( ! wp_next_scheduled( 'wbam_email_dispatch_fallback_v3', $args ) ) {
                wp_schedule_single_event( time() + 120, 'wbam_email_dispatch_fallback_v3', $args );
            }
        }
        return false;
    }

    private function dispatch_seed_v3( int $booking_id, string $key ): int {
        $template = self::template( $key );
        if ( ! $template ) {
            return 0;
        }
        if ( 'created' === (string) ( $template['event'] ?? '' ) ) {
            return absint( get_post_meta( $booking_id, '_wbam_booking_created_ts', true ) );
        }
        return absint( get_post_meta( $booking_id, '_wbam_booking_status_changed_ts', true ) );
    }

    private function was_delivered_v3( int $booking_id, string $delivery_id ): bool {
        $delivered = get_post_meta( $booking_id, '_wbam_email_deliveries_v3', true );
        $delivered = is_array( $delivered ) ? $delivered : array();
        return isset( $delivered[ $delivery_id ] );
    }

    private function mark_delivered_v3( int $booking_id, string $delivery_id ): void {
        $delivered = get_post_meta( $booking_id, '_wbam_email_deliveries_v3', true );
        $delivered = is_array( $delivered ) ? $delivered : array();
        $delivered[ $delivery_id ] = time();
        if ( count( $delivered ) > 50 ) {
            asort( $delivered );
            $delivered = array_slice( $delivered, -50, null, true );
        }
        update_post_meta( $booking_id, '_wbam_email_deliveries_v3', $delivered );
    }

    /** @return bool */
    private function send_template( int $booking_id, string $key, string $forced_to = '', bool $test = false ): bool {
        $template = self::template( $key );
        if ( ! $template || ( ! $test && empty( $template['enabled'] ) ) ) {
            return false;
        }

        $values  = $this->placeholder_values( $booking_id, $test );
        $subject = $this->replace_placeholders( (string) $template['subject'], $values );
        $heading = $this->replace_placeholders( (string) $template['heading'], $values );
        $message = $this->replace_placeholders( (string) $template['message'], $values );

        if ( $test ) {
            $subject = '[TEST] ' . $subject;
        }

        $to = $forced_to;
        if ( '' === $to && 'customer' === $template['group'] ) {
            $to = sanitize_email( (string) get_post_meta( $booking_id, '_wbam_customer_email', true ) );
        } elseif ( '' === $to ) {
            $to = $this->admin_recipients();
        }

        if ( is_array( $to ) ) {
            if ( ! $to ) { return false; }
        } elseif ( ! $to || ! is_email( $to ) ) {
            return false;
        }

        $global = self::global_settings();
        $headers = array( 'Content-Type: text/html; charset=UTF-8' );
        $smtp_settings = SmtpMailer::settings();
        // Email Notifications owns the visible sender name. Read the saved value
        // directly so an intentionally blank Email Notifications name falls back
        // to the SMTP From Name instead of the global-settings site-name default.
        $saved_global = get_option( 'wbam_email_global_settings', array() );
        $saved_global = is_array( $saved_global ) ? $saved_global : array();
        $from_name = isset( $saved_global['from_name'] ) ? trim( (string) $saved_global['from_name'] ) : '';
        if ( '' === $from_name ) {
            $from_name = trim( (string) ( $smtp_settings['from_name'] ?? '' ) );
        }
        if ( '' === $from_name ) {
            $from_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        }

        $attachments = array();
        $receipt_path = '';
        $group = 'admin' === (string) ( $template['group'] ?? '' ) ? 'admin' : 'customer';
        $section_settings = isset( $global[ $group . '_sections' ] ) && is_array( $global[ $group . '_sections' ] ) ? $global[ $group . '_sections' ] : array();
        if ( 'paid' === (string) ( $template['event'] ?? '' ) && '1' === (string) ( $section_settings['attach_paid_receipt'] ?? '0' ) ) {
            $receipt_path = $this->create_receipt_pdf( $booking_id, $test, $group );
            if ( $receipt_path ) { $attachments[] = $receipt_path; }
        }

        try {
            $html = $this->html( $booking_id, $heading, $message, $key, $test );

            // Real Admin notifications may contain more than one configured
            // recipient. Send each address as its own SMTP transaction so the
            // event path behaves exactly like the working test-email path and
            // one malformed/rejected recipient cannot suppress the others.
            if ( is_array( $to ) ) {
                $attempted = false;
                $all_sent  = true;
                foreach ( $to as $recipient ) {
                    $recipient = sanitize_email( (string) $recipient );
                    if ( ! $recipient || ! is_email( $recipient ) ) {
                        continue;
                    }
                    $attempted = true;
                    if ( ! SmtpMailer::send( $recipient, $subject, $html, $headers, $from_name, $attachments ) ) {
                        $all_sent = false;
                    }
                }
                return $attempted && $all_sent;
            }

            return SmtpMailer::send(
                $to,
                $subject,
                $html,
                $headers,
                $from_name,
                $attachments
            );
        } finally {
            if ( $receipt_path && file_exists( $receipt_path ) ) { wp_delete_file( $receipt_path ); }
        }
    }

    /** @return string[] */
    private function admin_recipients(): array {
        $raw = trim( (string) get_option( 'wbam_email_admin_recipients', '' ) );
        if ( '' === $raw ) {
            $raw = (string) get_option( 'admin_email', '' );
        }
        $parts = preg_split( '/[\s,;]+/', $raw ) ?: array();
        $emails = array();
        foreach ( $parts as $email ) {
            $email = sanitize_email( $email );
            if ( $email && is_email( $email ) ) { $emails[] = $email; }
        }
        return array_values( array_unique( $emails ) );
    }

    /** @return array<string,string> */
    private function placeholder_values( int $booking_id, bool $sample = false ): array {
        if ( $sample ) {
            return $this->sample_placeholder_values();
        }
        $site        = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        $reference   = $this->reference( $booking_id );
        $customer    = trim( (string) get_post_meta( $booking_id, '_wbam_customer_name', true ) );
        $email       = trim( (string) get_post_meta( $booking_id, '_wbam_customer_email', true ) );
        $phone       = trim( (string) get_post_meta( $booking_id, '_wbam_customer_phone', true ) );
        $address     = trim( (string) get_post_meta( $booking_id, '_wbam_customer_address', true ) );
        $notes       = trim( (string) get_post_meta( $booking_id, '_wbam_booking_notes', true ) );
        $item_id     = $sample ? 0 : absint( get_post_meta( $booking_id, '_wbam_booking_item_id', true ) );
        $location_id = $sample ? 0 : absint( get_post_meta( $booking_id, '_wbam_booking_location_id', true ) );
        $item        = $sample ? $sample_values['{bookable_item}'] : ( $item_id ? get_the_title( $item_id ) : '' );
        $location    = $sample ? $sample_values['{venue}'] : ( $location_id ? get_the_title( $location_id ) : '' );
        $start_ts    = $sample ? strtotime( '2026-11-20 10:00:00' ) : absint( get_post_meta( $booking_id, '_wbam_booking_start_ts', true ) );
        $end_ts      = $sample ? strtotime( '2026-11-20 12:00:00' ) : absint( get_post_meta( $booking_id, '_wbam_booking_end_ts', true ) );
        $total       = $sample ? 3600.00 : (float) get_post_meta( $booking_id, '_wbam_booking_price_grand_total', true );
        $paid        = $sample ? 1800.00 : (float) get_post_meta( $booking_id, '_wbam_payment_amount_paid', true );
        $balance     = max( 0, $total - $paid );
        $currency    = $sample ? 'PHP' : ( trim( (string) get_post_meta( $booking_id, '_wbam_booking_currency', true ) ) ?: 'PHP' );
        $status      = $sample ? 'booking_received' : Workflow::normalize( (string) get_post_meta( $booking_id, '_wbam_booking_status', true ) );
        $label       = Workflow::labels()[ $status ] ?? ucwords( str_replace( '_', ' ', $status ) );
        $duration    = ( $start_ts && $end_ts && $end_ts > $start_ts ) ? max( 1, (int) round( ( $end_ts - $start_ts ) / HOUR_IN_SECONDS ) ) : 0;
        $services    = $this->services_text( $booking_id, $currency );

        return array(
            '{reference}'      => $reference,
            '{customer_name}'  => $customer,
            '{customer_email}' => $email,
            '{customer_phone}' => $phone,
            '{customer_address}' => $address,
            '{booking_notes}'    => $notes,
            '{venue}'          => $location,
            '{bookable_item}'  => $item,
            '{booking_date}'   => $start_ts ? wp_date( 'M. j, Y', $start_ts ) : '',
            '{booking_time}'   => $start_ts ? wp_date( 'g:iA', $start_ts ) . ( $end_ts ? ' – ' . wp_date( 'g:iA', $end_ts ) : '' ) : '',
            /* translators: Placeholder values are replaced with dynamic WBAM data such as counts, names, references, times, or amounts. */
            '{duration}'       => $duration ? sprintf( _n( '%d hour', '%d hours', $duration, 'jmdl-web-booking-availability-manager' ), $duration ) : '',
            '{status}'         => $label,
            '{total}'          => $currency . ' ' . number_format_i18n( $total, 2 ),
            '{paid}'           => $currency . ' ' . number_format_i18n( $paid, 2 ),
            '{balance}'        => $currency . ' ' . number_format_i18n( $balance, 2 ),
            '{services}'       => $services,
            '{site_name}'      => $site,
        );
    }

    /** @return array<string,string> */
    private function sample_placeholder_values(): array {
        return array(
            '{reference}'        => 'WBAM-2026-000001',
            '{customer_name}'    => 'Sample Customer',
            '{customer_email}'   => 'sample@example.com',
            '{customer_phone}'   => '09190000000',
            '{customer_address}' => 'Sample Address',
            '{booking_notes}'    => 'Sample booking notes',
            '{venue}'            => 'Sample Venue / Court',
            '{bookable_item}'    => 'Sample Bookable Item',
            '{booking_date}'     => 'Nov. 20, 2026',
            '{booking_time}'     => '10:00AM – 12:00PM',
            '{duration}'         => '2 hours',
            '{status}'           => 'Pending Payment',
            '{total}'            => 'PHP 3,600.00',
            '{paid}'             => 'PHP 1,800.00',
            '{balance}'          => 'PHP 1,800.00',
            '{services}'         => 'Sample Add-on × 1 — PHP 500.00',
            '{site_name}'        => 'Sample Site',
        );
    }

    /** @param array<string,string> $values */
    private function replace_placeholders( string $text, array $values ): string {
        return strtr( $text, $values );
    }

    private function reference( int $booking_id ): string {
        $ref = trim( (string) get_post_meta( $booking_id, '_wbam_reference', true ) );
        return $ref ?: '#' . $booking_id;
    }

    private function services_text( int $booking_id, string $currency ): string {
        $services = get_post_meta( $booking_id, '_wbam_booking_services', true );
        $services = is_array( $services ) ? $services : array();
        $lines = array();
        foreach ( $services as $line ) {
            if ( ! is_array( $line ) ) { continue; }
            $name = ! empty( $line['service_name'] )
                ? (string) $line['service_name']
                : ( ! empty( $line['name'] )
                    ? (string) $line['name']
                    : ( ! empty( $line['label'] )
                        ? (string) $line['label']
                        : ( ! empty( $line['service_id'] ) ? get_the_title( absint( $line['service_id'] ) ) : __( 'Add-on', 'jmdl-web-booking-availability-manager' ) ) ) );
            $qty  = max( 1, absint( $line['quantity'] ?? 1 ) );
            $line_total = isset( $line['line_total'] ) ? (float) $line['line_total'] : 0;
            $lines[] = $name . ' × ' . $qty . ' — ' . $currency . ' ' . number_format_i18n( $line_total, 2 );
        }
        return implode( ', ', $lines );
    }

    private function html( int $booking_id, string $heading, string $message, string $key = '', bool $sample = false ): string {
        $sample_values = $sample ? $this->sample_placeholder_values() : array();
        $site        = $sample ? $sample_values['{site_name}'] : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        $reference   = $sample ? $sample_values['{reference}'] : $this->reference( $booking_id );
        $customer    = $sample ? $sample_values['{customer_name}'] : (string) get_post_meta( $booking_id, '_wbam_customer_name', true );
        $email       = $sample ? $sample_values['{customer_email}'] : (string) get_post_meta( $booking_id, '_wbam_customer_email', true );
        $phone       = $sample ? $sample_values['{customer_phone}'] : (string) get_post_meta( $booking_id, '_wbam_customer_phone', true );
        $address     = $sample ? $sample_values['{customer_address}'] : (string) get_post_meta( $booking_id, '_wbam_customer_address', true );
        $notes       = trim( $sample ? $sample_values['{booking_notes}'] : (string) get_post_meta( $booking_id, '_wbam_booking_notes', true ) );
        $item_id     = $sample ? 0 : absint( get_post_meta( $booking_id, '_wbam_booking_item_id', true ) );
        $location_id = $sample ? 0 : absint( get_post_meta( $booking_id, '_wbam_booking_location_id', true ) );
        $item        = $sample ? $sample_values['{bookable_item}'] : ( $item_id ? get_the_title( $item_id ) : '' );
        $location    = $sample ? $sample_values['{venue}'] : ( $location_id ? get_the_title( $location_id ) : '' );
        $start_ts    = $sample ? strtotime( '2026-11-20 10:00:00' ) : absint( get_post_meta( $booking_id, '_wbam_booking_start_ts', true ) );
        $end_ts      = $sample ? strtotime( '2026-11-20 12:00:00' ) : absint( get_post_meta( $booking_id, '_wbam_booking_end_ts', true ) );
        $total       = $sample ? 3600.00 : (float) get_post_meta( $booking_id, '_wbam_booking_price_grand_total', true );
        $base_total  = $sample ? 3100.00 : (float) get_post_meta( $booking_id, '_wbam_booking_price_base_total', true );
        $paid        = $sample ? 1800.00 : (float) get_post_meta( $booking_id, '_wbam_payment_amount_paid', true );
        $balance     = max( 0, $total - $paid );
        $currency    = $sample ? 'PHP' : ( trim( (string) get_post_meta( $booking_id, '_wbam_booking_currency', true ) ) ?: 'PHP' );
        $status      = $sample ? 'booking_received' : Workflow::normalize( (string) get_post_meta( $booking_id, '_wbam_booking_status', true ) );
        $label       = Workflow::labels()[ $status ] ?? ucwords( str_replace( '_', ' ', $status ) );
        $services    = $sample ? array( array( 'name' => 'Sample Add-on', 'quantity' => 1, 'line_total' => 500.00 ) ) : get_post_meta( $booking_id, '_wbam_booking_services', true );
        $services    = is_array( $services ) ? $services : array();
        $global      = self::global_settings();
        $email_group = 0 === strpos( $key, 'admin_' ) ? 'admin' : 'customer';
        $section_settings = isset( $global[ $email_group . '_sections' ] ) && is_array( $global[ $email_group . '_sections' ] ) ? $global[ $email_group . '_sections' ] : array();

        $customer_rows = array(
            __( 'Customer', 'jmdl-web-booking-availability-manager' ) => $customer ?: '—',
            __( 'Email', 'jmdl-web-booking-availability-manager' ) => $email ?: '—',
            __( 'Phone', 'jmdl-web-booking-availability-manager' ) => $phone ?: '—',
            __( 'Address', 'jmdl-web-booking-availability-manager' ) => $address ?: '—',
        );
        $booking_rows = array(
            __( 'Bookable Item', 'jmdl-web-booking-availability-manager' ) => $item ?: '—',
            __( 'Booking Date & Time', 'jmdl-web-booking-availability-manager' ) => $start_ts ? wp_date( 'M. j, Y g:iA', $start_ts ) . ( $end_ts ? ' – ' . wp_date( 'M. j, Y g:iA', $end_ts ) : '' ) : '—',
            __( 'Status', 'jmdl-web-booking-availability-manager' ) => $label,
        );
        if ( '' !== $notes ) {
            $booking_rows[ __( 'Booking Notes', 'jmdl-web-booking-availability-manager' ) ] = $notes;
        }
        $booking_rows[ __( 'Price', 'jmdl-web-booking-availability-manager' ) ] = $currency . ' ' . number_format_i18n( $base_total, 2 );
        $payment_rows = array(
            __( 'Total', 'jmdl-web-booking-availability-manager' ) => $currency . ' ' . number_format_i18n( $total, 2 ),
        );
        $is_partial_payment_email = false !== strpos( $key, 'partial_payment' );
        if ( $is_partial_payment_email ) {
            $payment_rows[ __( 'Paid', 'jmdl-web-booking-availability-manager' ) ] = $currency . ' ' . number_format_i18n( $paid, 2 );
            $payment_rows[ __( 'Balance', 'jmdl-web-booking-availability-manager' ) ] = $currency . ' ' . number_format_i18n( $balance, 2 );
        }

        $badge = array( 'bg' => '#e8f0ff', 'border' => '#8fb3ff', 'text' => '#1d4ed8' );
        if ( false !== strpos( $key, 'paid' ) && false === strpos( $key, 'partial_payment' ) ) {
            $badge = array( 'bg' => '#dcfce7', 'border' => '#86d39a', 'text' => '#166534' );
        } elseif ( false !== strpos( $key, 'cancelled' ) ) {
            $badge = array( 'bg' => '#fee2e2', 'border' => '#f3a3a3', 'text' => '#991b1b' );
        } elseif ( false !== strpos( $key, 'completed' ) ) {
            $badge = array( 'bg' => '#eef2f7', 'border' => '#cbd5e1', 'text' => '#475569' );
        } elseif ( false !== strpos( $key, 'created' ) ) {
            $badge = array( 'bg' => '#fff1d6', 'border' => '#f6b85f', 'text' => '#9a4d00' );
        } elseif ( false !== strpos( $key, 'partial_payment' ) ) {
            $badge = array( 'bg' => '#e8f0ff', 'border' => '#8fb3ff', 'text' => '#1d4ed8' );
        }

        $body = '<div style="font-family:Arial,sans-serif;max-width:680px;margin:0 auto;color:#14213d">';
        $body .= '<div style="background:#14345f;padding:22px 26px;color:#fff">';
        $body .= '<table role="presentation" style="width:100%;border-collapse:collapse"><tr><td style="vertical-align:top">';
        $logo = trim( (string) ( $global['logo_url'] ?? '' ) );
        if ( $logo ) {
            $body .= '<img src="' . esc_url( $logo ) . '" alt="' . esc_attr( $site ) . '" style="display:block;max-width:' . absint( $global['logo_width'] ?? 190 ) . 'px;max-height:' . absint( $global['logo_height'] ?? 90 ) . 'px;width:auto;height:auto">';
        } else {
            $body .= '<div style="font-size:22px;font-weight:700">' . esc_html( $site ) . '</div>';
        }
        $body .= '</td><td style="vertical-align:top;text-align:right">';
        $body .= '<span style="display:inline-block;padding:8px 14px;border-radius:999px;background:' . esc_attr( $badge['bg'] ) . ';border:1px solid ' . esc_attr( $badge['border'] ) . ';color:' . esc_attr( $badge['text'] ) . ';font-size:13px;font-weight:700">' . esc_html( $heading ) . '</span>';
        $body .= '<div style="margin-top:8px;font-size:13px;color:#dbeafe">' . esc_html__( 'Reference', 'jmdl-web-booking-availability-manager' ) . ': <strong style="color:#fff">' . esc_html( $reference ) . '</strong></div>';
        $body .= '</td></tr></table></div>';
        $body .= '<div style="padding:26px;border:1px solid #dfe6ef;border-top:0">';
        $body .= '<div style="font-size:16px;margin:0 0 20px;line-height:1.6">' . wpautop( wp_kses_post( $message ) ) . '</div>';

        $render_rows = static function( array $rows ): string {
            $html = '<table role="presentation" style="width:100%;border-collapse:collapse;margin:0 0 18px">';
            foreach ( $rows as $k => $v ) {
                $html .= '<tr><td style="padding:9px 0;color:#64748b;width:38%;border-bottom:1px solid #edf1f5">' . esc_html( $k ) . '</td><td style="padding:9px 0;font-weight:600;border-bottom:1px solid #edf1f5">' . esc_html( $v ) . '</td></tr>';
            }
            return $html . '</table>';
        };

        if ( '1' === (string) ( $section_settings['show_customer_information'] ?? '1' ) ) {
            $body .= '<h3 style="font-size:15px;margin:18px 0 6px">' . esc_html__( 'Customer Information', 'jmdl-web-booking-availability-manager' ) . '</h3>';
            $body .= $render_rows( $customer_rows );
        }
        if ( '1' === (string) ( $section_settings['show_booking_information'] ?? '1' ) ) {
            $body .= '<h3 style="font-size:15px;margin:18px 0 6px">' . esc_html__( 'Booking Information', 'jmdl-web-booking-availability-manager' ) . '</h3>';
            $body .= $render_rows( $booking_rows );
        }
        if ( '1' === (string) ( $section_settings['show_services'] ?? '1' ) && $services ) {
            $body .= '<h3 style="font-size:15px;margin:22px 0 8px">' . esc_html__( 'Services & Add-ons', 'jmdl-web-booking-availability-manager' ) . '</h3>';
            $body .= '<table role="presentation" style="width:100%;border-collapse:collapse;margin:0 0 18px">';
            foreach ( $services as $line ) {
                if ( ! is_array( $line ) ) { continue; }
                $name = ! empty( $line['service_name'] )
                ? (string) $line['service_name']
                : ( ! empty( $line['name'] )
                    ? (string) $line['name']
                    : ( ! empty( $line['label'] )
                        ? (string) $line['label']
                        : ( ! empty( $line['service_id'] ) ? get_the_title( absint( $line['service_id'] ) ) : __( 'Add-on', 'jmdl-web-booking-availability-manager' ) ) ) );
                $qty  = max( 1, absint( $line['quantity'] ?? 1 ) );
                $line_total = isset( $line['line_total'] ) ? (float) $line['line_total'] : 0;
                $body .= '<tr>';
                $body .= '<td style="padding:9px 0;color:#14213d;width:38%;font-weight:400;border-bottom:1px solid #edf1f5">' . esc_html( $name ) . '</td>';
                $body .= '<td style="padding:9px 0;text-align:left;font-weight:600;border-bottom:1px solid #edf1f5">';
                $body .= '<span style="font-size:11px;font-weight:500;color:#64748b;margin-right:6px">&times;' . esc_html( (string) $qty ) . '</span>';
                $body .= esc_html( $currency . ' ' . number_format_i18n( $line_total, 2 ) );
                $body .= '</td></tr>';
            }
            $body .= '</table>';
        }
        if ( '1' === (string) ( $section_settings['show_payment_information'] ?? '1' ) ) {
            $body .= '<h3 style="font-size:15px;margin:18px 0 6px">' . esc_html__( 'Payment Information', 'jmdl-web-booking-availability-manager' ) . '</h3>';
            $body .= '<table role="presentation" style="width:100%;border-collapse:collapse;margin:0 0 18px">';
            foreach ( $payment_rows as $payment_label => $payment_value ) {
                $is_total_row = __( 'Total', 'jmdl-web-booking-availability-manager' ) === $payment_label;
                $value_style = $is_total_row ? 'font-size:22px;font-weight:800;color:#14213d;' : 'font-weight:600;';
                $body .= '<tr><td style="padding:10px 0;color:#64748b;width:38%;border-bottom:1px solid #edf1f5">' . esc_html( $payment_label ) . '</td><td style="padding:10px 0;border-bottom:1px solid #edf1f5;' . esc_attr( $value_style ) . '">' . esc_html( $payment_value ) . '</td></tr>';
            }
            $body .= '</table>';
        }

        $footer = trim( (string) ( $global['footer'] ?? '' ) );
        if ( $footer ) { $footer = $this->replace_placeholders( $footer, $this->placeholder_values( $booking_id, $sample ) ); }
        if ( $footer ) {
            $body .= '<div style="font-size:13px;color:#64748b;margin:26px 0 0;padding-top:18px;border-top:1px solid #edf1f5;line-height:1.6">' . wpautop( wp_kses_post( $footer ) ) . '</div>';
        }
        $body .= '</div></div>';
        return $body;
    }


    /** Create a styled dependency-free PDF receipt matching the Paid email layout more closely. */
    private function create_receipt_pdf( int $booking_id, bool $sample = false, string $group = 'customer' ): string {
        $values       = $this->placeholder_values( $booking_id, $sample );
        $reference    = (string) ( $values['{reference}'] ?? '' );
        $item_id      = $sample ? 0 : absint( get_post_meta( $booking_id, '_wbam_booking_item_id', true ) );
        $location_id  = $sample ? 0 : absint( get_post_meta( $booking_id, '_wbam_booking_location_id', true ) );
        $item         = $sample ? 'Sample Bookable Item' : ( $item_id ? get_the_title( $item_id ) : '' );
        $location     = $sample ? 'Sample Venue / Court' : ( $location_id ? get_the_title( $location_id ) : '' );
        $start_ts     = $sample ? strtotime( '2026-11-20 10:00:00' ) : absint( get_post_meta( $booking_id, '_wbam_booking_start_ts', true ) );
        $end_ts       = $sample ? strtotime( '2026-11-20 12:00:00' ) : absint( get_post_meta( $booking_id, '_wbam_booking_end_ts', true ) );
        $base_total   = $sample ? 3100.00 : (float) get_post_meta( $booking_id, '_wbam_booking_price_base_total', true );
        $total        = $sample ? 3600.00 : (float) get_post_meta( $booking_id, '_wbam_booking_price_grand_total', true );
        $currency     = $sample ? 'PHP' : ( trim( (string) get_post_meta( $booking_id, '_wbam_booking_currency', true ) ) ?: 'PHP' );
        $notes        = trim( $sample ? 'Sample booking notes' : (string) get_post_meta( $booking_id, '_wbam_booking_notes', true ) );
        $services     = $sample ? array( array( 'name' => 'Sample Add-on', 'quantity' => 1, 'line_total' => 500.00 ) ) : get_post_meta( $booking_id, '_wbam_booking_services', true );
        $services     = is_array( $services ) ? $services : array();
        $global       = self::global_settings();
        $group        = 'admin' === $group ? 'admin' : 'customer';
        $sections     = isset( $global[ $group . '_sections' ] ) && is_array( $global[ $group . '_sections' ] ) ? $global[ $group . '_sections' ] : array();

        $esc = static function( string $text ): string {
            $text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
            if ( function_exists( 'iconv' ) ) {
                $converted = @iconv( 'UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text );
                if ( false !== $converted ) { $text = $converted; }
            }
            return str_replace( array( '\\', '(', ')', "\r", "\n" ), array( '\\\\', '\\(', '\\)', ' ', ' ' ), $text );
        };
        $money = static function( string $currency_code, float $amount ): string {
            return $currency_code . ' ' . number_format_i18n( $amount, 2 );
        };

        $badge = array( 'bg' => '#dcfce7', 'border' => '#86d39a', 'text' => '#166534', 'label' => __( 'Booking paid', 'jmdl-web-booking-availability-manager' ) );

        $logo_image = $this->pdf_logo_image_data( trim( (string) ( $global['logo_url'] ?? '' ) ) );

        $stream = "q\n";
        $stream .= "1 1 1 rg 0 0 612 842 re f\n";
        $stream .= "0.078431 0.203922 0.372549 rg 42 705 528 95 re f\n";

        if ( $logo_image ) {
            $max_width  = max( 60, min( 240, absint( $global['logo_width'] ?? 190 ) ) );
            $max_height = max( 32, min( 90, absint( $global['logo_height'] ?? 90 ) ) );
            $draw_w = (float) $logo_image['width'];
            $draw_h = (float) $logo_image['height'];
            $scale = min( $max_width / max( 1, $draw_w ), $max_height / max( 1, $draw_h ) );
            $draw_w = round( $draw_w * $scale, 2 );
            $draw_h = round( $draw_h * $scale, 2 );
            $x = 62.0;
            $y = 705.0 + ( 95.0 - $draw_h ) / 2;
            $stream .= "q\n" . number_format( $draw_w, 2, '.', '' ) . " 0 0 " . number_format( $draw_h, 2, '.', '' ) . ' ' . number_format( $x, 2, '.', '' ) . ' ' . number_format( $y, 2, '.', '' ) . " cm /Im1 Do\nQ\n";
        } else {
            $stream .= "0.12 0.27 0.47 RG 1 w 62 736 34 34 re S\n";
            $stream .= "BT /F2 26 Tf 0.96 0.98 1 rg 72 744 Td (J) Tj ET\n";
            $stream .= "BT /F2 28 Tf 1 1 1 rg 108 746 Td (JMDL) Tj ET\n";
            $stream .= "BT /F1 6 Tf 0.88 0.93 1 rg 174 735 Td (PLUGINS) Tj ET\n";
        }

        $badge_x = 448.0;
        $badge_y = 747.0;
        $badge_w = 104.0;
        $badge_h = 30.0;
        $badge_font = 11.0;
        $badge_label = (string) $badge['label'];
        // Helvetica-Bold average glyph width is close to 0.56em for this label.
        // Calculate the text origin so the badge label is centered on both axes.
        $badge_text_w = strlen( $badge_label ) * $badge_font * 0.56;
        $badge_text_x = $badge_x + max( 0, ( $badge_w - $badge_text_w ) / 2 );
        $badge_text_y = $badge_y + ( ( $badge_h - $badge_font ) / 2 ) + 2.2;
        $path = $this->pdf_rounded_rect_path( $badge_x, $badge_y, $badge_w, $badge_h, $badge_h / 2 );
        $stream .= "0.86 0.98 0.90 rg 0.525 0.827 0.604 RG 1 w\n" . $path . "B\n";
        $stream .= "BT /F2 " . $badge_font . " Tf 0.086 0.396 0.204 rg " . number_format( $badge_text_x, 2, '.', '' ) . ' ' . number_format( $badge_text_y, 2, '.', '' ) . " Td (" . $esc( $badge_label ) . ") Tj ET\n";
        $stream .= "BT /F1 10 Tf 0.86 0.92 1 rg 404 728 Td (Reference:) Tj ET\n";
        $stream .= "BT /F2 10 Tf 1 1 1 rg 462 728 Td (" . $esc( $reference ) . ") Tj ET\n";

        $y = 674;
        $draw_heading = static function( string &$stream, string $text, float &$y, callable $esc ): void {
            $stream .= "BT /F2 13 Tf 0.08 0.13 0.24 rg 62 " . $y . " Td (" . $esc( $text ) . ") Tj ET\n";
            $y -= 22;
        };
        $draw_row = static function( string &$stream, string $label, string $value, float &$y, callable $esc, bool $large = false ): void {
            $stream .= "BT /F1 10 Tf 0.39 0.45 0.55 rg 62 " . $y . " Td (" . $esc( $label ) . ") Tj ET\n";
            $stream .= "BT /F2 " . ( $large ? '17' : '10.5' ) . " Tf 0.08 0.13 0.24 rg 250 " . ( $large ? $y - 3 : $y ) . " Td (" . $esc( $value ) . ") Tj ET\n";
            $stream .= "0.91 0.93 0.96 RG 0.5 w 62 " . ( $y - 9 ) . " m 550 " . ( $y - 9 ) . " l S\n";
            $y -= $large ? 34 : 27;
        };

        if ( '1' === (string) ( $sections['show_customer_information'] ?? '1' ) ) {
            $draw_heading( $stream, __( 'Customer Information', 'jmdl-web-booking-availability-manager' ), $y, $esc );
            $draw_row( $stream, __( 'Customer', 'jmdl-web-booking-availability-manager' ), (string) ( $values['{customer_name}'] ?? '—' ), $y, $esc );
            $draw_row( $stream, __( 'Email', 'jmdl-web-booking-availability-manager' ), (string) ( $values['{customer_email}'] ?? '—' ), $y, $esc );
            $draw_row( $stream, __( 'Phone', 'jmdl-web-booking-availability-manager' ), (string) ( $values['{customer_phone}'] ?? '—' ), $y, $esc );
            $draw_row( $stream, __( 'Address', 'jmdl-web-booking-availability-manager' ), (string) ( $values['{customer_address}'] ?? '—' ), $y, $esc );
            $y -= 8;
        }

        if ( '1' === (string) ( $sections['show_booking_information'] ?? '1' ) ) {
            $draw_heading( $stream, __( 'Booking Information', 'jmdl-web-booking-availability-manager' ), $y, $esc );
            $draw_row( $stream, __( 'Bookable Item', 'jmdl-web-booking-availability-manager' ), $item ?: '—', $y, $esc );
            $date_time = $start_ts ? wp_date( 'M. j, Y g:iA', $start_ts ) . ( $end_ts ? ' – ' . wp_date( 'M. j, Y g:iA', $end_ts ) : '' ) : '—';
            $draw_row( $stream, __( 'Booking Date & Time', 'jmdl-web-booking-availability-manager' ), $date_time, $y, $esc );
            $draw_row( $stream, __( 'Status', 'jmdl-web-booking-availability-manager' ), __( 'Paid', 'jmdl-web-booking-availability-manager' ), $y, $esc );
            if ( '' !== $notes ) {
                $draw_row( $stream, __( 'Booking Notes', 'jmdl-web-booking-availability-manager' ), $notes, $y, $esc );
            }
            $draw_row( $stream, __( 'Price', 'jmdl-web-booking-availability-manager' ), $money( $currency, $base_total ), $y, $esc );
            $y -= 8;
        }

        if ( '1' === (string) ( $sections['show_services'] ?? '1' ) && $services ) {
            $draw_heading( $stream, __( 'Services & Add-ons', 'jmdl-web-booking-availability-manager' ), $y, $esc );
            foreach ( $services as $line ) {
                if ( ! is_array( $line ) ) { continue; }
                $name = ! empty( $line['service_name'] ) ? (string) $line['service_name'] : ( ! empty( $line['name'] ) ? (string) $line['name'] : ( ! empty( $line['label'] ) ? (string) $line['label'] : __( 'Add-on', 'jmdl-web-booking-availability-manager' ) ) );
                $qty = max( 1, absint( $line['quantity'] ?? 1 ) );
                $line_total = isset( $line['line_total'] ) ? (float) $line['line_total'] : 0;
                $draw_row( $stream, $name, 'x' . $qty . '  ' . $money( $currency, $line_total ), $y, $esc );
            }
            $y -= 8;
        }

        if ( '1' === (string) ( $sections['show_payment_information'] ?? '1' ) ) {
            $draw_heading( $stream, __( 'Payment Information', 'jmdl-web-booking-availability-manager' ), $y, $esc );
            $draw_row( $stream, __( 'Total', 'jmdl-web-booking-availability-manager' ), $money( $currency, $total ), $y, $esc, true );
        }

        $footer = trim( (string) ( $global['footer'] ?? '' ) );
        if ( $footer ) {
            $footer = $this->replace_placeholders( $footer, $values );
            $stream .= "0.91 0.93 0.96 RG 0.5 w 62 74 m 550 74 l S\n";
            $stream .= "BT /F1 9 Tf 0.39 0.45 0.55 rg 62 52 Td (" . $esc( $footer ) . ") Tj ET\n";
        }
        $stream .= "Q";

        $logo_resource = '';
        $logo_object = '';
        if ( $logo_image ) {
            $logo_resource = ' /XObject << /Im1 7 0 R >>';
            $logo_object = $logo_image['object'];
        }

        $objects = array(
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 842] /Resources << /Font << /F1 5 0 R /F2 6 0 R >>' . $logo_resource . ' >> /Contents 4 0 R >>',
            '<< /Length ' . strlen( $stream ) . ">>\nstream\n" . $stream . "\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
        );
        if ( $logo_object ) {
            $objects[] = $logo_object;
        }

        $pdf = "%PDF-1.4\n";
        $offsets = array( 0 );
        foreach ( $objects as $number => $object ) {
            $offsets[] = strlen( $pdf );
            $pdf .= ( $number + 1 ) . " 0 obj\n" . $object . "\nendobj\n";
        }
        $xref = strlen( $pdf );
        $pdf .= "xref\n0 " . ( count( $objects ) + 1 ) . "\n0000000000 65535 f \n";
        foreach ( array_slice( $offsets, 1 ) as $offset ) {
            $pdf .= sprintf( "%010d 00000 n \n", $offset );
        }
        $pdf .= "trailer\n<< /Size " . ( count( $objects ) + 1 ) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";

        $tmp_dir = function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
        $filename_reference = sanitize_file_name( $reference ?: 'booking' );
        $path = trailingslashit( $tmp_dir ) . 'wbam-receipt-' . ( $filename_reference ?: 'booking' ) . '-' . wp_generate_password( 8, false, false ) . '.pdf';
        return false !== @file_put_contents( $path, $pdf ) ? $path : '';
    }

    /**
     * Convert the configured email logo into an embedded PDF image object.
     *
     * @return array<string,mixed>|null
     */
    private function pdf_logo_image_data( string $logo_url ): ?array {
        if ( '' === $logo_url || ! function_exists( 'imagecreatefromstring' ) || ! function_exists( 'gzcompress' ) ) {
            return null;
        }

        $bytes = $this->read_logo_bytes( $logo_url );
        if ( '' === $bytes ) {
            return null;
        }

        $size = @getimagesizefromstring( $bytes );
        if ( ! is_array( $size ) || empty( $size[0] ) || empty( $size[1] ) ) {
            return null;
        }

        $image = @imagecreatefromstring( $bytes );
        if ( ! $image ) {
            return null;
        }

        $width  = (int) imagesx( $image );
        $height = (int) imagesy( $image );
        if ( $width <= 0 || $height <= 0 ) {
            imagedestroy( $image );
            return null;
        }

        if ( ! imageistruecolor( $image ) ) {
            imagepalettetotruecolor( $image );
        }

        // PDF Image XObjects here are RGB-only. Composite transparent logo pixels onto
        // the same navy used by the email/PDF header instead of letting transparent PNG
        // pixels become a white rectangle in the attachment.
        $header_rgb = array( 20, 52, 95 ); // #14345f.
        $raw = '';
        for ( $y = 0; $y < $height; $y++ ) {
            for ( $x = 0; $x < $width; $x++ ) {
                $rgba = imagecolorat( $image, $x, $y );
                $src_r = ( $rgba >> 16 ) & 0xFF;
                $src_g = ( $rgba >> 8 ) & 0xFF;
                $src_b = $rgba & 0xFF;
                $alpha = ( $rgba & 0x7F000000 ) >> 24; // GD: 0 opaque, 127 transparent.
                $opacity = 1 - ( max( 0, min( 127, $alpha ) ) / 127 );
                $r = (int) round( ( $src_r * $opacity ) + ( $header_rgb[0] * ( 1 - $opacity ) ) );
                $g = (int) round( ( $src_g * $opacity ) + ( $header_rgb[1] * ( 1 - $opacity ) ) );
                $b = (int) round( ( $src_b * $opacity ) + ( $header_rgb[2] * ( 1 - $opacity ) ) );
                $raw .= chr( $r ) . chr( $g ) . chr( $b );
            }
        }
        imagedestroy( $image );

        $compressed = gzcompress( $raw );
        if ( false === $compressed ) {
            return null;
        }

        return array(
            'width'  => $width,
            'height' => $height,
            'object' => '<< /Type /XObject /Subtype /Image /Width ' . $width . ' /Height ' . $height . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /Length ' . strlen( $compressed ) . ">>\nstream\n" . $compressed . "\nendstream",
        );
    }

    private function read_logo_bytes( string $logo_url ): string {
        $logo_url = trim( $logo_url );
        if ( '' === $logo_url ) {
            return '';
        }

        $uploads = function_exists( 'wp_get_upload_dir' ) ? wp_get_upload_dir() : array();
        if ( ! empty( $uploads['baseurl'] ) && ! empty( $uploads['basedir'] ) && 0 === strpos( $logo_url, (string) $uploads['baseurl'] ) ) {
            $candidate = trailingslashit( (string) $uploads['basedir'] ) . ltrim( substr( $logo_url, strlen( (string) $uploads['baseurl'] ) ), '/' );
            if ( is_readable( $candidate ) ) {
                $contents = @file_get_contents( $candidate );
                if ( false !== $contents ) {
                    return (string) $contents;
                }
            }
        }

        $attachment_id = function_exists( 'attachment_url_to_postid' ) ? absint( attachment_url_to_postid( $logo_url ) ) : 0;
        if ( $attachment_id && function_exists( 'get_attached_file' ) ) {
            $attached = (string) get_attached_file( $attachment_id );
            if ( $attached && is_readable( $attached ) ) {
                $contents = @file_get_contents( $attached );
                if ( false !== $contents ) {
                    return (string) $contents;
                }
            }
        }

        if ( preg_match( '#^https?://#i', $logo_url ) && function_exists( 'wp_remote_get' ) ) {
            $response = wp_remote_get( $logo_url, array( 'timeout' => 15, 'redirection' => 3 ) );
            if ( ! is_wp_error( $response ) ) {
                $body = wp_remote_retrieve_body( $response );
                if ( is_string( $body ) && '' !== $body ) {
                    return $body;
                }
            }
        }

        return '';
    }

    private function pdf_rounded_rect_path( float $x, float $y, float $w, float $h, float $r ): string {
        $r = max( 0.0, min( $r, min( $w / 2, $h / 2 ) ) );
        $c = $r * 0.5522847498;

        return sprintf(
            "%.3F %.3F m\n%.3F %.3F l\n%.3F %.3F %.3F %.3F %.3F %.3F c\n%.3F %.3F l\n%.3F %.3F %.3F %.3F %.3F %.3F c\n%.3F %.3F l\n%.3F %.3F %.3F %.3F %.3F %.3F c\n%.3F %.3F l\n%.3F %.3F %.3F %.3F %.3F %.3F c\nh\n",
            $x + $r, $y,
            $x + $w - $r, $y,
            $x + $w - $r + $c, $y, $x + $w, $y + $r - $c, $x + $w, $y + $r,
            $x + $w, $y + $h - $r,
            $x + $w, $y + $h - $r + $c, $x + $w - $r + $c, $y + $h, $x + $w - $r, $y + $h,
            $x + $r, $y + $h,
            $x + $r - $c, $y + $h, $x, $y + $h - $r + $c, $x, $y + $h - $r,
            $x, $y + $r,
            $x, $y + $r - $c, $x + $r - $c, $y, $x + $r, $y
        );
    }


}
