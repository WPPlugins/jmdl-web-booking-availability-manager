<?php

namespace WBAM\Catalog;

use WP_Post;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps catalog assignments consistent when entities are changed through REST
 * and cleans relationships when catalog records are deleted.
 */
final class Relations {

	/**
	 * Register shared catalog relationship hooks.
	 */
	public function register(): void {
		add_action( 'rest_after_insert_' . PostTypes::ITEM, array( $this, 'after_rest_item' ), 10, 3 );
		add_action( 'rest_after_insert_' . PostTypes::SERVICE, array( $this, 'after_rest_service' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'cleanup_relations' ) );
	}

	/**
	 * Synchronize item assignments after a REST create or update.
	 *
	 * @param WP_Post         $post     Saved item.
	 * @param WP_REST_Request $request  REST request.
	 * @param bool            $creating Whether this is a create request.
	 */
	public function after_rest_item( WP_Post $post, WP_REST_Request $request, bool $creating ): void {
		unset( $request, $creating );
		$this->sync_item_to_entities( $post->ID, PostTypes::SERVICE, '_wbam_item_ids', $this->get_id_list( $post->ID, '_wbam_service_ids' ) );
	}

	/**
	 * Synchronize resource assignments after a REST create or update.
	 *
	 * @param WP_Post         $post     Saved resource.
	 * @param WP_REST_Request $request  REST request.
	 * @param bool            $creating Whether this is a create request.
	 */
	public function after_rest_resource( WP_Post $post, WP_REST_Request $request, bool $creating ): void {
		unset( $request, $creating );
		$this->sync_entity_to_items( $post->ID, '_wbam_resource_ids', $this->get_id_list( $post->ID, '_wbam_item_ids' ) );
	}

	/**
	 * Synchronize service assignments and prune stale item overrides after REST.
	 *
	 * @param WP_Post         $post     Saved service.
	 * @param WP_REST_Request $request  REST request.
	 * @param bool            $creating Whether this is a create request.
	 */
	public function after_rest_service( WP_Post $post, WP_REST_Request $request, bool $creating ): void {
		unset( $request, $creating );
		$item_ids = $this->get_id_list( $post->ID, '_wbam_item_ids' );
		$this->sync_entity_to_items( $post->ID, '_wbam_service_ids', $item_ids );
		$this->prune_service_rules( $post->ID, $item_ids );
	}

	/**
	 * Remove stale relationships before a catalog record is deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public function cleanup_relations( int $post_id ): void {
		$post_type = get_post_type( $post_id );

		if ( PostTypes::ITEM === $post_type ) {
			$this->sync_item_to_entities( $post_id, PostTypes::SERVICE, '_wbam_item_ids', array() );		} elseif ( PostTypes::SERVICE === $post_type ) {
			$this->sync_entity_to_items( $post_id, '_wbam_service_ids', array() );
		} elseif ( PostTypes::LOCATION === $post_type ) {
			foreach ( array( PostTypes::ITEM, PostTypes::SERVICE ) as $related_type ) {
				$ids = get_posts(
					array(
						'post_type'      => $related_type,
						'post_status'    => 'any',
						'fields'         => 'ids',
						'posts_per_page' => -1,
						'meta_key'       => '_wbam_location_id',
						'meta_value'     => $post_id,
					)
				);
				foreach ( $ids as $related_id ) {
					update_post_meta( $related_id, '_wbam_location_id', 0 );
				}
			}
		}
	}

	/**
	 * Get a normalized integer-ID meta list.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $key     Meta key.
	 *
	 * @return int[]
	 */
	private function get_id_list( int $post_id, string $key ): array {
		$value = get_post_meta( $post_id, $key, true );
		return is_array( $value ) ? array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) ) : array();
	}

	/**
	 * Synchronize one item ID across resources or services.
	 *
	 * @param int    $item_id      Bookable item ID.
	 * @param string $entity_type  Resource or service post type.
	 * @param string $entity_key   Assignment meta key.
	 * @param int[]  $selected_ids Selected entity IDs.
	 */
	private function sync_item_to_entities( int $item_id, string $entity_type, string $entity_key, array $selected_ids ): void {
		$entity_ids = get_posts(
			array(
				'post_type'      => $entity_type,
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => -1,
			)
		);

		foreach ( $entity_ids as $entity_id ) {
			$current = $this->get_id_list( $entity_id, $entity_key );
			if ( in_array( $entity_id, $selected_ids, true ) ) {
				$current[] = $item_id;
				$current   = array_values( array_unique( array_filter( array_map( 'absint', $current ) ) ) );
			} else {
				$current = array_values( array_diff( $current, array( $item_id ) ) );
			}
			update_post_meta( $entity_id, $entity_key, $current );

			if ( PostTypes::SERVICE === $entity_type && ! in_array( $entity_id, $selected_ids, true ) ) {
				$this->remove_service_rule( $entity_id, $item_id );
			}
		}
	}

	/**
	 * Synchronize one resource/service ID across all item records.
	 *
	 * @param int    $entity_id     Resource or service ID.
	 * @param string $item_meta_key Item-side relation key.
	 * @param int[]  $selected_ids  Selected item IDs.
	 */
	private function sync_entity_to_items( int $entity_id, string $item_meta_key, array $selected_ids ): void {
		$item_ids = get_posts(
			array(
				'post_type'      => PostTypes::ITEM,
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => -1,
			)
		);

		foreach ( $item_ids as $item_id ) {
			$current = $this->get_id_list( $item_id, $item_meta_key );
			if ( in_array( $item_id, $selected_ids, true ) ) {
				$current[] = $entity_id;
				$current   = array_values( array_unique( array_filter( array_map( 'absint', $current ) ) ) );
			} else {
				$current = array_values( array_diff( $current, array( $entity_id ) ) );
			}
			update_post_meta( $item_id, $item_meta_key, $current );
		}
	}

	/**
	 * Remove rules for items no longer assigned to a service.
	 *
	 * @param int   $service_id Service ID.
	 * @param int[] $item_ids   Current assigned items.
	 */
	private function prune_service_rules( int $service_id, array $item_ids ): void {
		$rules = get_post_meta( $service_id, '_wbam_item_rules', true );
		if ( ! is_array( $rules ) ) {
			return;
		}

		$rules = array_values(
			array_filter(
				$rules,
				static function ( $rule ) use ( $item_ids ): bool {
					return is_array( $rule ) && in_array( absint( isset( $rule['item_id'] ) ? $rule['item_id'] : 0 ), $item_ids, true );
				}
			)
		);
		update_post_meta( $service_id, '_wbam_item_rules', $rules );
	}

	/**
	 * Remove one item's override row from a service.
	 *
	 * @param int $service_id Service ID.
	 * @param int $item_id    Item ID.
	 */
	private function remove_service_rule( int $service_id, int $item_id ): void {
		$rules = get_post_meta( $service_id, '_wbam_item_rules', true );
		if ( ! is_array( $rules ) ) {
			return;
		}

		$rules = array_values(
			array_filter(
				$rules,
				static function ( $rule ) use ( $item_id ): bool {
					return ! is_array( $rule ) || absint( isset( $rule['item_id'] ) ? $rule['item_id'] : 0 ) !== $item_id;
				}
			)
		);
		update_post_meta( $service_id, '_wbam_item_rules', $rules );
	}
}
