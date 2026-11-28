<?php

namespace WBAM\Catalog;

use WBAM\Activator;

defined( 'ABSPATH' ) || exit;

/**
 * Registers WBAM catalog post types and their REST-visible metadata.
 */
final class PostTypes {

	public const LOCATION = 'wbam_location';
	public const ITEM     = 'wbam_item';
	public const RESOURCE = 'wbam_resource';
	public const SERVICE  = 'wbam_service';

	/**
	 * Register WordPress hooks.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_types' ), 5 );
		add_action( 'init', array( $this, 'register_meta' ), 6 );
	}

	/**
	 * Register the four native WordPress catalog entities.
	 */
	public function register_post_types(): void {
		$this->register_post_type(
			self::LOCATION,
			__( 'Location', 'jmdl-web-booking-availability-manager' ),
			__( 'Locations', 'jmdl-web-booking-availability-manager' ),
			'wbam-locations',
			array( 'title', 'editor', 'thumbnail' )
		);

		$this->register_post_type(
			self::ITEM,
			__( 'Bookable Item', 'jmdl-web-booking-availability-manager' ),
			__( 'Bookable Items', 'jmdl-web-booking-availability-manager' ),
			'wbam-bookable-items',
			array( 'title', 'editor', 'excerpt', 'thumbnail' )
		);

		$this->register_post_type(
			self::SERVICE,
			__( 'Service or Add-on', 'jmdl-web-booking-availability-manager' ),
			__( 'Services & Add-ons', 'jmdl-web-booking-availability-manager' ),
			'wbam-services-addons',
			array( 'title', 'editor', 'thumbnail' )
		);
	}

	/**
	 * Register one catalog post type.
	 *
	 * @param string   $post_type Post type key.
	 * @param string   $singular  Singular label.
	 * @param string   $plural    Plural label.
	 * @param string   $rest_base REST collection base.
	 * @param string[] $supports  Supported editor features.
	 */
	private function register_post_type( string $post_type, string $singular, string $plural, string $rest_base, array $supports ): void {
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

		$labels = array(
			'name'                  => $plural,
			'singular_name'         => $singular,
			'menu_name'             => $plural,
			'name_admin_bar'        => $singular,
			'add_new'               => __( 'Add New', 'jmdl-web-booking-availability-manager' ),
			'add_new_item'          => sprintf(
				/* translators: %s: singular catalog entity label. */
				__( 'Add New %s', 'jmdl-web-booking-availability-manager' ),
				$singular
			),
			'new_item'              => sprintf(
				/* translators: %s: singular catalog entity label. */
				__( 'New %s', 'jmdl-web-booking-availability-manager' ),
				$singular
			),
			'edit_item'             => sprintf(
				/* translators: %s: singular catalog entity label. */
				__( 'Edit %s', 'jmdl-web-booking-availability-manager' ),
				$singular
			),
			'view_item'             => sprintf(
				/* translators: %s: singular catalog entity label. */
				__( 'View %s', 'jmdl-web-booking-availability-manager' ),
				$singular
			),
			'all_items'             => $plural,
			'search_items'          => sprintf(
				/* translators: %s: plural catalog entity label. */
				__( 'Search %s', 'jmdl-web-booking-availability-manager' ),
				$plural
			),
			'not_found'             => sprintf(
				/* translators: %s: plural catalog entity label. */
				__( 'No %s found.', 'jmdl-web-booking-availability-manager' ),
				strtolower( $plural )
			),
			'not_found_in_trash'    => sprintf(
				/* translators: %s: plural catalog entity label. */
				__( 'No %s found in Trash.', 'jmdl-web-booking-availability-manager' ),
				strtolower( $plural )
			),
			'featured_image'        => __( 'Catalog image', 'jmdl-web-booking-availability-manager' ),
			'set_featured_image'    => __( 'Set catalog image', 'jmdl-web-booking-availability-manager' ),
			'remove_featured_image' => __( 'Remove catalog image', 'jmdl-web-booking-availability-manager' ),
			'use_featured_image'    => __( 'Use as catalog image', 'jmdl-web-booking-availability-manager' ),
		);

		register_post_type(
			$post_type,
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
				'rest_base'           => $rest_base,
				'capabilities'        => $capabilities,
				'map_meta_cap'        => false,
				'hierarchical'        => false,
				'supports'            => $supports,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'delete_with_user'    => false,
			)
		);
	}

	/**
	 * Register catalog metadata for the block editor and REST API.
	 */
	public function register_meta(): void {
		// Locations.
		foreach ( array( '_wbam_address_1', '_wbam_address_2', '_wbam_city', '_wbam_region', '_wbam_postal_code', '_wbam_country', '_wbam_timezone' ) as $key ) {
			$this->register_scalar_meta( self::LOCATION, $key, 'string', '' );
		}

		// Bookable items.
		$this->register_scalar_meta( self::ITEM, '_wbam_location_id', 'integer', 0 );
		$this->register_scalar_meta( self::ITEM, '_wbam_item_type', 'string', 'activity' );
		$this->register_id_list_meta( self::ITEM, '_wbam_resource_ids' );
		$this->register_id_list_meta( self::ITEM, '_wbam_service_ids' );

		// Services and add-ons.
		$this->register_scalar_meta( self::SERVICE, '_wbam_min_quantity', 'integer', 0 );
		$this->register_scalar_meta( self::SERVICE, '_wbam_max_quantity', 'integer', 0 );
		$this->register_scalar_meta( self::SERVICE, '_wbam_default_quantity', 'integer', 0 );
		$this->register_scalar_meta( self::SERVICE, '_wbam_quantity_step', 'integer', 1 );
		$this->register_scalar_meta( self::SERVICE, '_wbam_base_price', 'number', 0 );
		$this->register_id_list_meta( self::SERVICE, '_wbam_item_ids' );
		$this->register_service_item_rules_meta();
	}

	/**
	 * Register a scalar metadata field.
	 *
	 * @param string               $post_type Post type.
	 * @param string               $key       Meta key.
	 * @param string               $type      REST type.
	 * @param string|int|float|bool $default   Default value.
	 */
	private function register_scalar_meta( string $post_type, string $key, string $type, $default ): void {
		register_post_meta(
			$post_type,
			$key,
			array(
				'type'              => $type,
				'single'            => true,
				'default'           => $default,
				'show_in_rest'      => true,
				'auth_callback'     => '__return_true',
				'sanitize_callback' => $this->get_sanitize_callback( $type ),
			)
		);
	}

	/**
	 * Register an integer-ID list metadata field.
	 *
	 * @param string $post_type Post type.
	 * @param string $key       Meta key.
	 */
	private function register_id_list_meta( string $post_type, string $key ): void {
		register_post_meta(
			$post_type,
			$key,
			array(
				'type'          => 'array',
				'single'        => true,
				'default'       => array(),
				'auth_callback' => '__return_true',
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
	 * Register resource segments metadata.
	 */
	private function register_segments_meta(): void {
		register_post_meta(
			self::RESOURCE,
			'_wbam_segments',
			array(
				'type'          => 'array',
				'single'        => true,
				'default'       => array(),
				'auth_callback' => '__return_true',
				'show_in_rest'  => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'key'  => array( 'type' => 'string' ),
								'name' => array( 'type' => 'string' ),
							),
						),
					),
				),
			)
		);
	}

	/**
	 * Register selectable resource options metadata.
	 */
	private function register_resource_options_meta(): void {
		register_post_meta(
			self::RESOURCE,
			'_wbam_resource_options',
			array(
				'type'          => 'array',
				'single'        => true,
				'default'       => array(),
				'auth_callback' => '__return_true',
				'show_in_rest'  => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'key'          => array( 'type' => 'string' ),
								'name'         => array( 'type' => 'string' ),
								'price_source' => array( 'type' => 'string' ),
								'price_mode'   => array( 'type' => 'string' ),
								'price_amount' => array( 'type' => 'number' ),
								'item_ids'     => array(
									'type'  => 'array',
									'items' => array( 'type' => 'integer' ),
								),
								'segments'     => array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
							),
						),
					),
				),
			)
		);
	}


	/**
	 * Register per-bookable-item service quantity overrides.
	 */
	private function register_service_item_rules_meta(): void {
		register_post_meta(
			self::SERVICE,
			'_wbam_item_rules',
			array(
				'type'          => 'array',
				'single'        => true,
				'default'       => array(),
				'auth_callback' => '__return_true',
				'show_in_rest'  => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'item_id' => array( 'type' => 'integer' ),
								'min'     => array( 'type' => 'integer' ),
								'max'     => array( 'type' => 'integer' ),
								'default' => array( 'type' => 'integer' ),
								'step'    => array( 'type' => 'integer' ),
							),
						),
					),
				),
			)
		);
	}


	/**
	 * Sanitize numeric metadata while accepting WordPress hook arguments.
	 *
	 * WordPress may pass the value, meta key, object type, and subtype to a
	 * metadata sanitizer. Built-in floatval() accepts only one argument.
	 *
	 * @param mixed  $value          Submitted value.
	 * @param string $meta_key       Meta key.
	 * @param string $object_type    Object type.
	 * @param string $object_subtype Object subtype.
	 *
	 * @return float
	 */
	public function sanitize_number_meta( $value, string $meta_key = '', string $object_type = '', string $object_subtype = '' ): float {
		unset( $meta_key, $object_type, $object_subtype );
		return (float) $value;
	}

	/**
	 * Return a sanitizer suitable for a scalar REST field.
	 *
	 * @param string $type Field type.
	 *
	 * @return callable|string
	 */
	private function get_sanitize_callback( string $type ) {
		switch ( $type ) {
			case 'integer':
				return 'absint';
			case 'number':
				return array( $this, 'sanitize_number_meta' );
			case 'boolean':
				return 'rest_sanitize_boolean';
			default:
				return 'sanitize_text_field';
		}
	}
}
