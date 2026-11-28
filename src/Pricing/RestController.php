<?php
namespace WBAM\Pricing;
use WBAM\Availability\Engine;
use WP_REST_Request;
use WP_REST_Response;
defined('ABSPATH')||exit;
final class RestController {
	private $calculator; private $engine;
	public function __construct( Calculator $calculator, Engine $engine ){ $this->calculator=$calculator; $this->engine=$engine; }
	public function register():void{ add_action('rest_api_init',array($this,'routes')); }
	public function routes():void{ register_rest_route('wbam/v1','/pricing/quote',array('methods'=>'POST','callback'=>array($this,'quote'),'permission_callback'=>'__return_true')); }
	public function quote(WP_REST_Request $r):WP_REST_Response{
		$request=array('location_id'=>absint($r->get_param('location_id')),'item_id'=>absint($r->get_param('item_id')),'resource_id'=>absint($r->get_param('resource_id')),'option_key'=>sanitize_title((string)$r->get_param('option_key')),'date'=>sanitize_text_field((string)$r->get_param('date')),'start_time'=>sanitize_text_field((string)$r->get_param('start_time')),'duration'=>max(1,absint($r->get_param('duration'))),'resource_quantity'=>max(1,absint($r->get_param('resource_quantity'))),'services'=>is_array($r->get_param('services'))?$r->get_param('services'):array(),'reservation_required'=>false,'include_conflict_details'=>false);
		$availability=$this->engine->evaluate($request);
		if(empty($availability['available'])) return new WP_REST_Response(array('success'=>false,'code'=>isset($availability['code'])?sanitize_key((string)$availability['code']):'unavailable','message'=>__('The requested booking is unavailable. Please choose another date or time.','jmdl-web-booking-availability-manager')),409);
		return new WP_REST_Response(array('success'=>true,'code'=>'quote_ready','quote'=>$this->calculator->quote($request,$availability)),200);
	}
}
