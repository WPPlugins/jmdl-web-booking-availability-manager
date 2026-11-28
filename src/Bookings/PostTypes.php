<?php

namespace WBAM\Bookings;

use WBAM\Activator;

defined( 'ABSPATH' ) || exit;

/**
 * Registers private WBAM booking records and REST-visible metadata.
 */
final class PostTypes {

	public const BOOKING = 'wbam_booking';

	/**
	 * Register WordPress hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ), 5 );
		add_action( 'init', array( $this, 'register_meta' ), 6 );
	}

	/**
	 * Register the private Booking post type.
	 */
	public function register_post_type(): void {
		$capabilities = array(
			'edit_post'              => Activator::CAPABILITY,
			'read_post'              => Activator::CAPABILITY,
			'delete_post'            => Activator::CAPABILITY,
			'edit_posts'             => Activator::CAPABILITY,
			'edit_others_posts'      => Activator::CAPABILITY,
			'publish_posts'          => Activator::CAPABILITY,
			'read_private_posts'     => Activator::CAPABILITY,
			'delete_posts'           => Activator::CAPABILITY,
			'delete_private_posts'   => Activator::CAPABILITY,
			'delete_published_posts' => Activator::CAPABILITY,
			'delete_others_posts'    => Activator::CAPABILITY,
			'edit_private_posts'     => Activator::CAPABILITY,
			'edit_published_posts'   => Activator::CAPABILITY,
			'create_posts'           => Activator::CAPABILITY,
		);

		register_post_type(
			self::BOOKING,
			array(
				'labels' => array(
					'name'               => __( 'Bookings', 'jmdl-web-booking-availability-manager' ),
					'singular_name'      => __( 'Booking', 'jmdl-web-booking-availability-manager' ),
					'add_new_item'       => __( 'Create Booking', 'jmdl-web-booking-availability-manager' ),
					'edit_item'          => __( 'Edit Booking', 'jmdl-web-booking-availability-manager' ),
					'not_found'          => __( 'No bookings found.', 'jmdl-web-booking-availability-manager' ),
					'not_found_in_trash' => __( 'No bookings found in Trash.', 'jmdl-web-booking-availability-manager' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_admin_bar'   => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => true,
				'rest_base'           => 'wbam-bookings',
				'capabilities'        => $capabilities,
				'map_meta_cap'        => false,
				'hierarchical'        => false,
				'supports'            => array( 'title', 'editor' ),
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'delete_with_user'    => false,
			)
		);
	}

	/**
	 * Register Booking metadata.
	 */
	public function register_meta(): void {
		$this->scalar( '_wbam_reference', 'string', '' );
		$this->scalar( '_wbam_booking_status', 'string', 'booking_received' );
		$this->scalar( '_wbam_customer_id', 'string', '' );
		$this->scalar( '_wbam_customer_name', 'string', '' );
		$this->scalar( '_wbam_customer_email', 'string', '' );
		$this->scalar( '_wbam_customer_first_name', 'string', '' );
		$this->scalar( '_wbam_customer_last_name', 'string', '' );
		$this->scalar( '_wbam_customer_phone', 'string', '' );
		$this->scalar( '_wbam_customer_address', 'string', '' );
		$this->scalar( '_wbam_booking_notes', 'string', '' );
		$this->scalar( '_wbam_booking_location_id', 'integer', 0 );
		$this->scalar( '_wbam_booking_item_id', 'integer', 0 );
		$this->scalar( '_wbam_booking_resource_id', 'integer', 0 );
		$this->scalar( '_wbam_booking_option_key', 'string', '' );
		$this->string_list( '_wbam_booking_segments' );
		$this->scalar( '_wbam_booking_date', 'string', '' );
		$this->scalar( '_wbam_booking_start_time', 'string', '' );
		$this->scalar( '_wbam_booking_duration', 'integer', 60 );
		$this->scalar( '_wbam_booking_start_ts', 'integer', 0 );
		$this->scalar( '_wbam_booking_end_ts', 'integer', 0 );
		$this->scalar( '_wbam_booking_resource_quantity', 'integer', 1 );
		$this->scalar( '_wbam_booking_override', 'boolean', false );
		$this->scalar( '_wbam_booking_override_reason', 'string', '' );
		$this->scalar( '_wbam_booking_created_by', 'integer', 0 );
		$this->scalar( '_wbam_booking_created_ts', 'integer', 0 );
		$this->scalar( '_wbam_booking_conversion_source', 'string', '' );
		$this->scalar( '_wbam_booking_source_hold_id', 'integer', 0 );
		$this->scalar( '_wbam_booking_agreement_terms', 'boolean', false );
		$this->scalar( '_wbam_booking_agreement_privacy', 'boolean', false );
		$this->scalar( '_wbam_booking_last_availability_code', 'string', '' );
		$this->service_reservations();
		$this->scalar( '_wbam_booking_service_total', 'number', 0 );
		$this->scalar( '_wbam_booking_price_base_total', 'number', 0 );
		$this->scalar( '_wbam_booking_price_grand_total', 'number', 0 );
		$this->scalar( '_wbam_booking_currency', 'string', 'PHP' );
		$this->scalar( '_wbam_booking_pricing_rule_id', 'integer', 0 );
		$this->quote_snapshot();
		$this->scalar( '_wbam_booking_status_changed_ts', 'integer', 0 );
		$this->scalar( '_wbam_payment_status', 'string', 'unpaid' );
		$this->scalar( '_wbam_payment_amount_paid', 'number', 0 );
		$this->scalar( '_wbam_payment_last_method', 'string', '' );
		$this->scalar( '_wbam_payment_last_reference', 'string', '' );
		$this->scalar( '_wbam_payment_last_ts', 'integer', 0 );
		$this->history_meta();
	}


	/**
	 * Register the saved Service/Add-on reservation lines.
	 */
	private function service_reservations(): void {
		register_post_meta(
			self::BOOKING,
			'_wbam_booking_services',
			array(
				'type'          => 'array',
				'single'        => true,
				'default'       => array(),
				'auth_callback' => array( $this, 'can_manage' ),
				'show_in_rest'  => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'service_id'         => array( 'type' => 'integer' ),
								'service_name'       => array( 'type' => 'string' ),
								'item_id'            => array( 'type' => 'integer' ),
								'quantity'           => array( 'type' => 'integer' ),
								'inventory_mode'     => array( 'type' => 'string' ),
								'inventory_scope'    => array( 'type' => 'string' ),
								'reservation_period' => array( 'type' => 'string' ),
								'start_ts'           => array( 'type' => 'integer' ),
								'end_ts'             => array( 'type' => 'integer' ),
								'unit_price'         => array( 'type' => 'number' ),
								'line_total'         => array( 'type' => 'number' ),
							),
						),
					),
				),
			)
		);
	}

	/** Register the immutable quote used when the Booking was created. */
	private function quote_snapshot(): void {
		register_post_meta(
			self::BOOKING,
			'_wbam_booking_quote_snapshot',
			array(
				'type'          => 'object',
				'single'        => true,
				'default'       => array(),
				'show_in_rest'  => false,
				'auth_callback' => array( $this, 'can_manage' ),
			)
		);
	}


	/** Register status/payment audit arrays outside the public REST meta surface. */
	private function history_meta(): void {
		foreach ( array( '_wbam_booking_status_history', '_wbam_payment_history' ) as $key ) {
			register_post_meta( self::BOOKING, $key, array(
				'type' => 'array', 'single' => true, 'default' => array(),
				'show_in_rest' => false, 'auth_callback' => array( $this, 'can_manage' ),
			) );
		}
	}

	/**
	 * Customer-facing booking status labels.
	 *
	 * @return array<string,string>
	 */
	public static function status_labels(): array {
		return Workflow::labels();
	}

	/**
	 * Statuses that reserve a Resource period.
	 *
	 * @return string[]
	 */
	public static function reserving_statuses(): array {
		return array( 'booking_received', 'revised_waiting_payment', 'partial_payment', 'paid' );
	}

	/**
	 * Does this status reserve availability?
	 */
	public static function status_reserves( string $status ): bool {
		return in_array( $status, self::reserving_statuses(), true );
	}

	/**
	 * Register one scalar field.
	 *
	 * @param string                $key     Meta key.
	 * @param string                $type    REST type.
	 * @param string|int|bool|float $default Default.
	 */
	private function scalar( string $key, string $type, $default ): void {
		register_post_meta(
			self::BOOKING,
			$key,
			array(
				'type'              => $type,
				'single'            => true,
				'default'           => $default,
				'show_in_rest'      => true,
				'auth_callback'     => array( $this, 'can_manage' ),
				'sanitize_callback' => array( $this, 'sanitize_scalar' ),
			)
		);
	}

	/**
	 * Register a string list.
	 */
	private function string_list( string $key ): void {
		register_post_meta(
			self::BOOKING,
			$key,
			array(
				'type'          => 'array',
				'single'        => true,
				'default'       => array(),
				'auth_callback' => array( $this, 'can_manage' ),
				'show_in_rest'  => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
			)
		);
	}

	/**
	 * Metadata authorization.
	 */
	public function can_manage(): bool {
		return current_user_can( Activator::CAPABILITY );
	}

	/**
	 * Sanitize scalar metadata while accepting all WordPress hook arguments.
	 *
	 * @param mixed  $value          Submitted value.
	 * @param string $meta_key       Meta key.
	 * @param string $object_type    Object type.
	 * @param string $object_subtype Object subtype.
	 *
	 * @return mixed
	 */
	public function sanitize_scalar( $value, string $meta_key = '', string $object_type = '', string $object_subtype = '' ) {
		unset( $object_type, $object_subtype );

		$integer_keys = array(
			'_wbam_booking_location_id',
			'_wbam_booking_item_id',
			'_wbam_booking_resource_id',
			'_wbam_booking_duration',
			'_wbam_booking_start_ts',
			'_wbam_booking_end_ts',
			'_wbam_booking_resource_quantity',
			'_wbam_booking_created_by',
			'_wbam_booking_created_ts',
			'_wbam_booking_source_hold_id',
			'_wbam_booking_status_changed_ts',
			'_wbam_payment_last_ts',
		);

		if ( in_array( $meta_key, array( '_wbam_booking_service_total', '_wbam_booking_price_base_total', '_wbam_booking_price_grand_total', '_wbam_payment_amount_paid' ), true ) ) {
			return max( 0, (float) $value );
		}

		if ( '_wbam_booking_pricing_rule_id' === $meta_key ) {
			return absint( $value );
		}

		if ( in_array( $meta_key, $integer_keys, true ) ) {
			return absint( $value );
		}

		if ( in_array( $meta_key, array( '_wbam_booking_override', '_wbam_booking_agreement_terms', '_wbam_booking_agreement_privacy' ), true ) ) {
			return rest_sanitize_boolean( $value );
		}

		if ( '_wbam_customer_email' === $meta_key ) {
			return sanitize_email( (string) $value );
		}

		return sanitize_text_field( (string) $value );
	}
}
