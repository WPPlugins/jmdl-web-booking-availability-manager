<?php

namespace WBAM\Pricing;

use WBAM\Activator;

defined( 'ABSPATH' ) || exit;

/** Registers private pricing-rule records and REST-visible metadata. */
final class PostTypes {
	public const RULE = 'wbam_price_rule';

	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ), 5 );
		add_action( 'init', array( $this, 'register_meta' ), 6 );
	}

	public function register_post_type(): void {
		$cap = array(
			'edit_post' => Activator::CAPABILITY, 'read_post' => Activator::CAPABILITY,
			'delete_post' => Activator::CAPABILITY, 'edit_posts' => Activator::CAPABILITY,
			'edit_others_posts' => Activator::CAPABILITY, 'publish_posts' => Activator::CAPABILITY,
			'read_private_posts' => Activator::CAPABILITY, 'delete_posts' => Activator::CAPABILITY,
			'delete_private_posts' => Activator::CAPABILITY, 'delete_published_posts' => Activator::CAPABILITY,
			'delete_others_posts' => Activator::CAPABILITY, 'edit_private_posts' => Activator::CAPABILITY,
			'edit_published_posts' => Activator::CAPABILITY, 'create_posts' => Activator::CAPABILITY,
		);
		register_post_type(
			self::RULE,
			array(
				'labels' => array(
					'name' => __( 'Pricing Rules', 'jmdl-web-booking-availability-manager' ),
					'singular_name' => __( 'Pricing Rule', 'jmdl-web-booking-availability-manager' ),
				),
				'public' => false, 'publicly_queryable' => false, 'exclude_from_search' => true,
				'show_ui' => false, 'show_in_menu' => false, 'show_in_rest' => true,
				'rest_base' => 'wbam-pricing-rules', 'capabilities' => $cap, 'map_meta_cap' => false,
				'supports' => array( 'title', 'editor' ), 'rewrite' => false, 'query_var' => false,
			)
		);
	}

	public function register_meta(): void {
		$this->scalar( '_wbam_price_priority', 'integer', 10 );
		$this->scalar( '_wbam_price_mode', 'string', 'discount_percent' );
		$this->scalar( '_wbam_price_amount', 'number', 0 );
		$this->scalar( '_wbam_price_minimum', 'number', 0 );
		$this->scalar( '_wbam_price_multiply_quantity', 'boolean', false );
		$this->scalar( '_wbam_price_effective_start', 'string', '' );
		$this->scalar( '_wbam_price_effective_end', 'string', '' );
		$this->scalar( '_wbam_price_start_time', 'string', '' );
		$this->scalar( '_wbam_price_end_time', 'string', '' );
		$this->ids( '_wbam_price_location_ids' );
		$this->ids( '_wbam_price_item_ids' );
		$this->ids( '_wbam_price_resource_ids' );
		$this->strings( '_wbam_price_option_keys' );
		$this->strings( '_wbam_price_days' );
	}

	private function scalar( string $key, string $type, $default ): void {
		register_post_meta( self::RULE, $key, array(
			'type' => $type, 'single' => true, 'default' => $default, 'show_in_rest' => true,
			'auth_callback' => array( $this, 'can_manage' ), 'sanitize_callback' => array( $this, 'sanitize_scalar' ),
		) );
	}
	private function ids( string $key ): void {
		register_post_meta( self::RULE, $key, array(
			'type' => 'array', 'single' => true, 'default' => array(), 'auth_callback' => array( $this, 'can_manage' ),
			'show_in_rest' => array( 'schema' => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ) ),
		) );
	}
	private function strings( string $key ): void {
		register_post_meta( self::RULE, $key, array(
			'type' => 'array', 'single' => true, 'default' => array(), 'auth_callback' => array( $this, 'can_manage' ),
			'show_in_rest' => array( 'schema' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ) ),
		) );
	}
	public function can_manage(): bool { return current_user_can( Activator::CAPABILITY ); }
	public function sanitize_scalar( $value, string $meta_key = '', string $object_type = '', string $object_subtype = '' ) {
		unset( $object_type, $object_subtype );
		if ( '_wbam_price_priority' === $meta_key ) return absint( $value );
		if ( in_array( $meta_key, array( '_wbam_price_amount', '_wbam_price_minimum' ), true ) ) return max( 0, (float) $value );
		if ( '_wbam_price_multiply_quantity' === $meta_key ) return (bool) $value;
		return sanitize_text_field( (string) $value );
	}
}
