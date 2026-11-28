<?php

namespace WBAM\Rules;

use WBAM\Activator;

defined( 'ABSPATH' ) || exit;

/**
 * Registers WBAM rule entities and REST-visible metadata.
 */
final class PostTypes {

	public const AVAILABILITY_RULE = 'wbam_avail_rule';

	public const BLOCKED_DATE = 'wbam_blocked_date';

	/**
	 * Register WordPress hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_types' ), 5 );
		add_action( 'init', array( $this, 'register_meta' ), 6 );
	}

	/**
	 * Register private rule post types.
	 */
	public function register_post_types(): void {
		$labels = array(
			'name'               => __( 'Availability Rules', 'jmdl-web-booking-availability-manager' ),
			'singular_name'      => __( 'Availability Rule', 'jmdl-web-booking-availability-manager' ),
			'add_new_item'       => __( 'Add Availability Rule', 'jmdl-web-booking-availability-manager' ),
			'edit_item'          => __( 'Edit Availability Rule', 'jmdl-web-booking-availability-manager' ),
			'new_item'           => __( 'New Availability Rule', 'jmdl-web-booking-availability-manager' ),
			'view_item'          => __( 'View Availability Rule', 'jmdl-web-booking-availability-manager' ),
			'search_items'       => __( 'Search Availability Rules', 'jmdl-web-booking-availability-manager' ),
			'not_found'          => __( 'No availability rules found.', 'jmdl-web-booking-availability-manager' ),
			'not_found_in_trash' => __( 'No availability rules found in Trash.', 'jmdl-web-booking-availability-manager' ),
		);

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
			self::AVAILABILITY_RULE,
			array(
				'labels'              => $labels,
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_admin_bar'   => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => true,
				'rest_base'           => 'wbam-availability-rules',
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


		$blocked_labels = array(
			'name'               => __( 'Blocked Dates', 'jmdl-web-booking-availability-manager' ),
			'singular_name'      => __( 'Blocked Date', 'jmdl-web-booking-availability-manager' ),
			'add_new_item'       => __( 'Add Blocked Date', 'jmdl-web-booking-availability-manager' ),
			'edit_item'          => __( 'Edit Blocked Date', 'jmdl-web-booking-availability-manager' ),
			'new_item'           => __( 'New Blocked Date', 'jmdl-web-booking-availability-manager' ),
			'view_item'          => __( 'View Blocked Date', 'jmdl-web-booking-availability-manager' ),
			'search_items'       => __( 'Search Blocked Dates', 'jmdl-web-booking-availability-manager' ),
			'not_found'          => __( 'No blocked dates found.', 'jmdl-web-booking-availability-manager' ),
			'not_found_in_trash' => __( 'No blocked dates found in Trash.', 'jmdl-web-booking-availability-manager' ),
		);

		register_post_type(
			self::BLOCKED_DATE,
			array(
				'labels'              => $blocked_labels,
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_admin_bar'   => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => true,
				'rest_base'           => 'wbam-blocked-dates',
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
	 * Register availability-rule metadata.
	 */
	public function register_meta(): void {
		$this->register_scalar( '_wbam_rule_effect', 'string', 'available' );
		$this->register_scalar( '_wbam_rule_reason', 'string', 'maintenance' );
		$this->register_scalar( '_wbam_rule_priority', 'integer', 10 );
		$this->register_scalar( '_wbam_effective_start', 'string', '' );
		$this->register_scalar( '_wbam_effective_end', 'string', '' );
		$this->register_scalar( '_wbam_min_duration', 'integer', 60 );
		$this->register_scalar( '_wbam_max_duration', 'integer', 0 );
		$this->register_scalar( '_wbam_booking_interval', 'integer', 60 );
		$this->register_scalar( '_wbam_min_notice_hours', 'integer', 0 );
		$this->register_scalar( '_wbam_max_advance_days', 'integer', 365 );
		$this->register_scalar( '_wbam_align_start_times', 'boolean', true );
		$this->register_scalar( '_wbam_allow_admin_override', 'boolean', true );

		$this->register_integer_list( '_wbam_location_ids' );
		$this->register_integer_list( '_wbam_item_ids' );
		$this->register_integer_list( '_wbam_resource_ids' );
		$this->register_string_list( '_wbam_resource_option_keys' );
		$this->register_weekly_schedule();

		$this->register_blocked_scalar( '_wbam_block_reason', 'string', 'holiday' );
		$this->register_blocked_scalar( '_wbam_block_mode', 'string', 'full_day' );
		$this->register_blocked_scalar( '_wbam_block_start_date', 'string', '' );
		$this->register_blocked_scalar( '_wbam_block_end_date', 'string', '' );
		$this->register_blocked_scalar( '_wbam_block_start_time', 'string', '00:00' );
		$this->register_blocked_scalar( '_wbam_block_end_time', 'string', '23:59' );
		$this->register_blocked_scalar( '_wbam_block_end_next_day', 'boolean', false );
		$this->register_blocked_scalar( '_wbam_block_repeat_yearly', 'boolean', false );
		$this->register_blocked_scalar( '_wbam_block_priority', 'integer', 100 );
		$this->register_blocked_scalar( '_wbam_block_allow_admin_override', 'boolean', true );
		$this->register_blocked_integer_list( '_wbam_block_location_ids' );
		$this->register_blocked_integer_list( '_wbam_block_item_ids' );
		$this->register_blocked_integer_list( '_wbam_block_resource_ids' );
		$this->register_blocked_string_list( '_wbam_block_resource_option_keys' );
	}

	/**
	 * Register one scalar field.
	 *
	 * @param string                $key     Meta key.
	 * @param string                $type    REST type.
	 * @param string|int|bool|float $default Default value.
	 */
	private function register_scalar( string $key, string $type, $default ): void {
		register_post_meta(
			self::AVAILABILITY_RULE,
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
	 * Register an integer list.
	 *
	 * @param string $key Meta key.
	 */
	private function register_integer_list( string $key ): void {
		register_post_meta(
			self::AVAILABILITY_RULE,
			$key,
			array(
				'type'          => 'array',
				'single'        => true,
				'default'       => array(),
				'auth_callback' => array( $this, 'can_manage' ),
				'show_in_rest'  => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
				),
			)
		);
	}

	/**
	 * Register a string list.
	 *
	 * @param string $key Meta key.
	 */
	private function register_string_list( string $key ): void {
		register_post_meta(
			self::AVAILABILITY_RULE,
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
	 * Register the seven-day weekly schedule.
	 */
	private function register_weekly_schedule(): void {
		register_post_meta(
			self::AVAILABILITY_RULE,
			'_wbam_weekly_schedule',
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
								'day'      => array( 'type' => 'string' ),
								'enabled'  => array( 'type' => 'boolean' ),
								'start'    => array( 'type' => 'string' ),
								'end'      => array( 'type' => 'string' ),
								'next_day' => array( 'type' => 'boolean' ),
							),
						),
					),
				),
			)
		);
	}


	/**
	 * Register one Blocked Date scalar field.
	 *
	 * @param string                $key     Meta key.
	 * @param string                $type    REST type.
	 * @param string|int|bool|float $default Default value.
	 */
	private function register_blocked_scalar( string $key, string $type, $default ): void {
		register_post_meta(
			self::BLOCKED_DATE,
			$key,
			array(
				'type'              => $type,
				'single'            => true,
				'default'           => $default,
				'show_in_rest'      => true,
				'auth_callback'     => array( $this, 'can_manage' ),
				'sanitize_callback' => array( $this, 'sanitize_blocked_scalar' ),
			)
		);
	}

	/**
	 * Register one Blocked Date integer list.
	 *
	 * @param string $key Meta key.
	 */
	private function register_blocked_integer_list( string $key ): void {
		register_post_meta(
			self::BLOCKED_DATE,
			$key,
			array(
				'type'          => 'array',
				'single'        => true,
				'default'       => array(),
				'auth_callback' => array( $this, 'can_manage' ),
				'show_in_rest'  => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
				),
			)
		);
	}

	/**
	 * Register one Blocked Date string list.
	 *
	 * @param string $key Meta key.
	 */
	private function register_blocked_string_list( string $key ): void {
		register_post_meta(
			self::BLOCKED_DATE,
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
	 * Sanitize Blocked Date scalar metadata.
	 *
	 * @param mixed  $value          Submitted value.
	 * @param string $meta_key       Meta key.
	 * @param string $object_type    Object type.
	 * @param string $object_subtype Object subtype.
	 *
	 * @return mixed
	 */
	public function sanitize_blocked_scalar( $value, string $meta_key = '', string $object_type = '', string $object_subtype = '' ) {
		unset( $object_type, $object_subtype );

		if ( '_wbam_block_priority' === $meta_key ) {
			return absint( $value );
		}

		if (
			in_array(
				$meta_key,
				array(
					'_wbam_block_end_next_day',
					'_wbam_block_repeat_yearly',
					'_wbam_block_allow_admin_override',
				),
				true
			)
		) {
			return rest_sanitize_boolean( $value );
		}

		return sanitize_text_field( (string) $value );
	}

	/**
	 * REST/meta authorization callback.
	 *
	 * @return bool
	 */
	public function can_manage(): bool {
		return current_user_can( Activator::CAPABILITY );
	}

	/**
	 * Sanitize scalar metadata while accepting all WordPress callback arguments.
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
			'_wbam_rule_priority',
			'_wbam_min_duration',
			'_wbam_max_duration',
			'_wbam_booking_interval',
			'_wbam_min_notice_hours',
			'_wbam_max_advance_days',
		);

		$boolean_keys = array(
			'_wbam_align_start_times',
			'_wbam_allow_admin_override',
		);

		if ( in_array( $meta_key, $integer_keys, true ) ) {
			return absint( $value );
		}

		if ( in_array( $meta_key, $boolean_keys, true ) ) {
			return rest_sanitize_boolean( $value );
		}

		return sanitize_text_field( (string) $value );
	}
}
