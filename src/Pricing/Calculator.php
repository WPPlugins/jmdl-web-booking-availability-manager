<?php

namespace WBAM\Pricing;

use WBAM\Catalog\PostTypes as CatalogPostTypes;

defined( 'ABSPATH' ) || exit;

/** Resolves one deterministic base-price rule and produces a quote snapshot. */
final class Calculator {
	/** @param array<string,mixed> $request @param array<string,mixed> $availability */
	public function quote( array $request, array $availability = array() ): array {
		$item_id = absint( $request['item_id'] ?? 0 );
		$resource_id = absint( $request['resource_id'] ?? 0 );
		$location_id = absint( $request['location_id'] ?? 0 );
		$option_key = sanitize_title( (string) ( $request['option_key'] ?? '' ) );
		$date = sanitize_text_field( (string) ( $request['date'] ?? '' ) );
		$start_time = sanitize_text_field( (string) ( $request['start_time'] ?? '' ) );
		$duration = max( 1, absint( $request['duration'] ?? 1 ) );
		$quantity = max( 1, absint( $request['resource_quantity'] ?? 1 ) );
		if ( ! $location_id && $item_id ) $location_id = absint( get_post_meta( $item_id, '_wbam_location_id', true ) );

		// Core base pricing always comes from the Bookable Item.
		$mode = $item_id ? sanitize_key( (string) get_post_meta( $item_id, '_wbam_item_price_mode', true ) ) : 'fixed';
		$mode = in_array( $mode, array( 'fixed', 'per_hour' ), true ) ? $mode : 'fixed';
		$amount = $item_id ? max( 0, (float) get_post_meta( $item_id, '_wbam_item_price_amount', true ) ) : 0.0;
		$hours = $duration / 60;
		$base_before_discount = 'per_hour' === $mode ? $amount * $hours : $amount;
		$base = $base_before_discount;
		$discount_rule_id = 0;
		$discount_amount = 0.0;
		$discount_mode = '';
		$matches = array();
		foreach ( get_posts( array( 'post_type' => PostTypes::RULE, 'post_status' => 'publish', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $rule ) {
			$rule_mode = sanitize_key( (string) get_post_meta( $rule->ID, '_wbam_price_mode', true ) );
			if ( ! in_array( $rule_mode, array( 'discount_percent', 'discount_fixed' ), true ) ) { continue; }
			if ( ! $this->matches( $rule->ID, $location_id, $item_id, 0, '', $date, $start_time ) ) { continue; }
			$matches[] = array( 'id' => $rule->ID, 'specificity' => $this->specificity( $rule->ID ), 'priority' => absint( get_post_meta( $rule->ID, '_wbam_price_priority', true ) ) );
		}
		usort( $matches, static function( $a, $b ) { return $a['specificity'] === $b['specificity'] ? $b['priority'] <=> $a['priority'] : $b['specificity'] <=> $a['specificity']; } );
		if ( $matches ) {
			$discount_rule_id = absint( $matches[0]['id'] );
			$discount_mode = sanitize_key( (string) get_post_meta( $discount_rule_id, '_wbam_price_mode', true ) );
			$value = max( 0, (float) get_post_meta( $discount_rule_id, '_wbam_price_amount', true ) );
			$discount_amount = 'discount_percent' === $discount_mode ? ( $base_before_discount * min( 100, $value ) / 100 ) : min( $base_before_discount, $value );
			$base = max( 0, $base_before_discount - $discount_amount );
		}

		$service_lines = isset( $availability['service_inventory']['reservations'] ) && is_array( $availability['service_inventory']['reservations'] ) ? $availability['service_inventory']['reservations'] : array();
		$service_total = 0.0;
		foreach ( $service_lines as $line ) if ( is_array( $line ) ) $service_total += max( 0, (float) ( $line['line_total'] ?? 0 ) );
		$total = $base + $service_total;
		$pricing_source = $discount_rule_id ? 'price_discount' : 'bookable_item';
		$pricing_name = $discount_rule_id ? get_the_title( $discount_rule_id ) : ( $item_id ? get_the_title( $item_id ) : '' );

		return array(
			'currency' => (string) apply_filters( 'wbam_currency_code', get_option( 'wbam_currency', 'PHP' ) ),
			'pricing_rule_id' => $discount_rule_id,
			'pricing_rule_name' => $pricing_name,
			'pricing_source' => $pricing_source,
			'pricing_mode' => $mode,
			'unit_amount' => round( $amount, 2 ),
			'base_before_discount' => round( $base_before_discount, 2 ),
			'discount_total' => round( $discount_amount, 2 ),
			'discount_mode' => $discount_mode,
			'duration_minutes' => $duration,
			'resource_quantity' => $quantity,
			'base_total' => round( $base, 2 ),
			'service_total' => round( $service_total, 2 ),
			'grand_total' => round( $total, 2 ),
			'services' => $service_lines,
			'generated_at' => time(),
		);
	}


	/**
	 * Resolve a Resource Option price override.
	 *
	 * @return array<string,mixed>
	 */
	private function resource_option_price( int $resource_id, string $option_key ): array {
		if ( ! $resource_id || '' === $option_key ) {
			return array();
		}

		$options = get_post_meta( $resource_id, '_wbam_resource_options', true );
		$options = is_array( $options ) ? $options : array();

		foreach ( $options as $option ) {
			if ( ! is_array( $option ) ) {
				continue;
			}

			$key = isset( $option['key'] ) ? sanitize_title( (string) $option['key'] ) : '';

			if ( $key !== $option_key ) {
				continue;
			}

			$source = isset( $option['price_source'] ) ? sanitize_key( (string) $option['price_source'] ) : 'inherit';

			if ( 'override' !== $source ) {
				return array();
			}

			$mode = isset( $option['price_mode'] ) ? sanitize_key( (string) $option['price_mode'] ) : 'per_hour';
			$mode = in_array( $mode, array( 'per_hour', 'fixed' ), true ) ? $mode : 'per_hour';

			return array(
				'name'   => isset( $option['name'] ) ? sanitize_text_field( (string) $option['name'] ) : $option_key,
				'mode'   => $mode,
				'amount' => isset( $option['price_amount'] ) ? max( 0, (float) $option['price_amount'] ) : 0.0,
			);
		}

		return array();
	}

	private function specificity( int $id ): int {
		$n=0; foreach ( array('_wbam_price_location_ids','_wbam_price_item_ids','_wbam_price_resource_ids','_wbam_price_option_keys') as $k ) { $v=get_post_meta($id,$k,true); if(is_array($v)&&$v) $n++; } return $n;
	}
	private function matches( int $id, int $location, int $item, int $resource, string $option, string $date, string $time ): bool {
		$checks=array('_wbam_price_location_ids'=>$location,'_wbam_price_item_ids'=>$item,'_wbam_price_resource_ids'=>$resource);
		foreach($checks as $k=>$value){$list=get_post_meta($id,$k,true); if(is_array($list)&&$list&&!in_array($value,array_map('absint',$list),true)) return false;}
		$options=get_post_meta($id,'_wbam_price_option_keys',true); if(is_array($options)&&$options&&!in_array($resource.'|'.$option,array_map('sanitize_text_field',$options),true)) return false;
		$start=(string)get_post_meta($id,'_wbam_price_effective_start',true); $end=(string)get_post_meta($id,'_wbam_price_effective_end',true); if($start&&$date<$start)return false; if($end&&$date>$end)return false;
		$days=get_post_meta($id,'_wbam_price_days',true); if(is_array($days)&&$days&&$date){$day=strtolower(wp_date('l',strtotime($date))); if(!in_array($day,$days,true)) return false;}
		$from=(string)get_post_meta($id,'_wbam_price_start_time',true); $to=(string)get_post_meta($id,'_wbam_price_end_time',true); if($from&&$time<$from)return false; if($to&&$time>$to)return false;
		return true;
	}
}
