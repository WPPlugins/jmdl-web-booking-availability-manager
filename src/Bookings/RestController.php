<?php

namespace WBAM\Bookings;

use WBAM\Activator;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/** Authenticated headless administration endpoints for Booking workflow/payment changes. */
final class RestController {
    /** @var Workflow */ private $workflow;
    /** @var PaymentManager */ private $payments;
    public function __construct( Workflow $workflow, PaymentManager $payments ) { $this->workflow = $workflow; $this->payments = $payments; }
    public function register(): void { add_action( 'rest_api_init', array( $this, 'routes' ) ); }
    public function routes(): void {
        register_rest_route( 'wbam/v1', '/bookings/(?P<id>\\d+)/workflow', array(
            array( 'methods'=>'GET', 'callback'=>array($this,'get'), 'permission_callback'=>array($this,'can_manage') ),
            array( 'methods'=>'POST', 'callback'=>array($this,'status'), 'permission_callback'=>array($this,'can_manage'), 'args'=>array(
                'status'=>array('type'=>'string','required'=>true,'sanitize_callback'=>'sanitize_key'),
                'note'=>array('type'=>'string','default'=>'','sanitize_callback'=>'sanitize_textarea_field'),
            ) ),
        ) );
        register_rest_route( 'wbam/v1', '/bookings/(?P<id>\\d+)/payments', array(
            'methods'=>'POST', 'callback'=>array($this,'payment'), 'permission_callback'=>array($this,'can_manage'), 'args'=>array(
                'amount'=>array('type'=>'number','required'=>true),
                'method'=>array('type'=>'string','default'=>'manual','sanitize_callback'=>'sanitize_key'),
                'reference'=>array('type'=>'string','default'=>'','sanitize_callback'=>'sanitize_text_field'),
                'note'=>array('type'=>'string','default'=>'','sanitize_callback'=>'sanitize_textarea_field'),
            )
        ) );
    }
    public function can_manage(): bool { return current_user_can( Activator::CAPABILITY ); }
    public function get( WP_REST_Request $request ): WP_REST_Response {
        $id=absint($request['id']);
        return new WP_REST_Response(array('workflow'=>$this->workflow->summary($id),'payment'=>$this->payments->summary($id)),200);
    }
    public function status( WP_REST_Request $request ): WP_REST_Response {
        $result=$this->workflow->transition(absint($request['id']), (string)$request->get_param('status'), 'rest', (string)$request->get_param('note'));
        if ( is_wp_error($result) ) { return new WP_REST_Response(array('success'=>false,'code'=>$result->get_error_code(),'message'=>$result->get_error_message()),409); }
        return new WP_REST_Response(array('success'=>true,'workflow'=>$result),200);
    }
    public function payment( WP_REST_Request $request ): WP_REST_Response {
        $result=$this->payments->record(absint($request['id']), (float)$request->get_param('amount'), (string)$request->get_param('method'), (string)$request->get_param('reference'), (string)$request->get_param('note'), 'rest');
        if ( is_wp_error($result) ) { return new WP_REST_Response(array('success'=>false,'code'=>$result->get_error_code(),'message'=>$result->get_error_message()),422); }
        return new WP_REST_Response(array('success'=>true,'payment'=>$result,'workflow'=>$this->workflow->summary(absint($request['id']))),201);
    }
}
