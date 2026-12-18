<?php
defined('ABSPATH') || exit;
add_action('rest_api_init',static function(){
    $env = wp_get_environment_type();
    if ($env !== 'local' && !($env === 'staging' && is_ssl()
        && defined('AURELIA_DEMO_API') && AURELIA_DEMO_API === true)) return;
    register_rest_route('aurelia/v1','/compare',[
        'methods'=>'GET,POST',
        'permission_callback'=>static function(){
            return wp_get_environment_type()==='local' || is_user_logged_in();
        },
        'callback'=>static function($request){
            if(!Aurelia_Compare::available())return new WP_Error('dependency_missing','Thiếu WooCommerce hoặc YITH.',['status'=>503]);
            if($request->get_method()==='POST'){
                if(!$request->is_json_content_type() || (isset($_SERVER['HTTP_ORIGIN']) && !is_allowed_http_origin()))return new WP_Error('invalid_origin','Chỉ nhận JSON cùng nguồn.',['status'=>403]);
                $body=$request->get_json_params();
                $action=$body['action']??'';
                $id=$body['id']??0;
                $target=$action==='add'?$id:($body['target']??0);
                if(!is_int($id)||$id<1||($action==='replace'&&(!is_int($target)||$target<1)))return new WP_Error('invalid_id','ID phải là số nguyên dương.',['status'=>400]);
                $result=Aurelia_Compare_Service::change($action,$id,$target);
                if(is_wp_error($result))return $result;
            }
            $s=Aurelia_Compare_Service::state();
            foreach($s['selected'] as &$entry)unset($entry['product']);
            unset($entry);
            foreach($s['rows'] as &$row)foreach($row['values'] as &$v)$v=wp_specialchars_decode(wp_strip_all_tags($v),ENT_QUOTES);
            return new WP_REST_Response(['status'=>$s['status'],'selected'=>array_values($s['selected']),'rows'=>$s['rows'],'unavailable'=>$s['unavailable']],$s['status']==='retrieval_failed'?503:200,['Cache-Control'=>'private, no-store']);
        }
    ]);
});
