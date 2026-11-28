<?php

namespace WBAM\Bookings;

defined( 'ABSPATH' ) || exit;

/**
 * WBAM-scoped SMTP delivery.
 *
 * Saved SMTP settings are the primary transport for WBAM email only. Other
 * WordPress plugins and core mail continue using their own mail configuration.
 */
final class SmtpMailer {

    /** @var bool */
    private static $sending = false;

    /** @var string */
    private static $last_error = '';

    /** @var string */
    private static $message_from_name = '';

    public function register(): void {
        add_action( 'phpmailer_init', array( __CLASS__, 'configure_phpmailer' ), 999 );
        add_action( 'wp_mail_failed', array( __CLASS__, 'capture_mail_error' ) );
    }

    /** @return array<string,mixed> */
    public static function settings(): array {
        return array(
            'host'       => trim( (string) get_option( 'wbam_smtp_host', '' ) ),
            'port'       => absint( get_option( 'wbam_smtp_port', 587 ) ),
            'encryption' => (string) get_option( 'wbam_smtp_encryption', 'tls' ),
            'auth'       => '1' === (string) get_option( 'wbam_smtp_auth', '1' ),
            'username'   => trim( (string) get_option( 'wbam_smtp_username', '' ) ),
            'password'   => (string) get_option( 'wbam_smtp_password', '' ),
            'from_email' => sanitize_email( (string) get_option( 'wbam_smtp_from_email', '' ) ),
            'from_name'  => trim( (string) get_option( 'wbam_smtp_from_name', '' ) ),
        );
    }

    /**
     * Send one WBAM email through WordPress. When a host is configured,
     * phpmailer_init switches this WBAM call to SMTP.
     *
     * @param string|string[] $to
     * @param string|string[] $headers
     */
    public static function send( $to, string $subject, string $message, $headers = array(), string $from_name = '', array $attachments = array() ): bool {
        self::$last_error = '';
        $settings = self::settings();
        if ( '' === $settings['host'] ) {
            self::$last_error = __( 'SMTP Host is not configured. Save the WBAM SMTP settings first.', 'jmdl-web-booking-availability-manager' );
            return false;
        }
        if ( ! empty( $settings['auth'] ) && '' === $settings['username'] ) {
            self::$last_error = __( 'SMTP authentication is enabled but the Username is empty.', 'jmdl-web-booking-availability-manager' );
            return false;
        }
        self::$message_from_name = trim( $from_name );
        self::$sending = true;
        try {
            $ok = (bool) wp_mail( $to, $subject, $message, $headers, $attachments );
        } catch ( \Throwable $e ) {
            self::$last_error = $e->getMessage();
            $ok = false;
        }
        self::$sending = false;
        self::$message_from_name = '';
        return $ok;
    }

    /** @param \PHPMailer\PHPMailer\PHPMailer|object $phpmailer */
    public static function configure_phpmailer( $phpmailer ): void {
        if ( ! self::$sending ) {
            return;
        }

        $settings = self::settings();
        if ( '' === $settings['host'] ) {
            self::$last_error = __( 'SMTP Host is not configured. Save the WBAM SMTP settings first.', 'jmdl-web-booking-availability-manager' );
            return;
        }

        try {
            $phpmailer->isSMTP();
            $phpmailer->Host = $settings['host'];
            $phpmailer->Port = $settings['port'] ?: 587;
            $phpmailer->SMTPAuth = (bool) $settings['auth'];

            if ( $settings['auth'] ) {
                $phpmailer->Username = $settings['username'];
                $phpmailer->Password = $settings['password'];
            }

            $encryption = in_array( $settings['encryption'], array( 'tls', 'ssl', 'none' ), true ) ? $settings['encryption'] : 'tls';
            if ( 'none' === $encryption ) {
                $phpmailer->SMTPSecure = '';
                $phpmailer->SMTPAutoTLS = false;
            } else {
                $phpmailer->SMTPSecure = $encryption;
                $phpmailer->SMTPAutoTLS = true;
            }

            if ( ! empty( $settings['from_email'] ) && is_email( $settings['from_email'] ) ) {
                $name = '' !== self::$message_from_name
                    ? self::$message_from_name
                    : ( '' !== $settings['from_name'] ? $settings['from_name'] : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
                $phpmailer->setFrom( $settings['from_email'], $name, false );
            }
        } catch ( \Throwable $e ) {
            self::$last_error = $e->getMessage();
        }
    }

    /** @param \WP_Error $error */
    public static function capture_mail_error( $error ): void {
        if ( ! self::$sending || ! is_wp_error( $error ) ) {
            return;
        }
        self::$last_error = $error->get_error_message();
    }

    public static function last_error(): string {
        return self::$last_error;
    }

    public static function test( string $recipient ): bool {
        $recipient = sanitize_email( $recipient );
        if ( ! $recipient || ! is_email( $recipient ) ) {
            self::$last_error = __( 'Enter a valid test recipient email address.', 'jmdl-web-booking-availability-manager' );
            return false;
        }

        $subject = sprintf( '[WBAM SMTP Test] %s', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
        $message = '<p>' . esc_html__( 'This is a WBAM SMTP test email. If you received it, the SMTP delivery settings are working.', 'jmdl-web-booking-availability-manager' ) . '</p>';
        return self::send( $recipient, $subject, $message, array( 'Content-Type: text/html; charset=UTF-8' ) );
    }
}
