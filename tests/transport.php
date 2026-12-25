<?php
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

(function () use ($app) {
    foreach (['register','heartbeat','pulse','webhook','apps','runtime','runlog','diagnostics','update','logout'] as $op) {
        $path = 'api/forwarder/'.$op;
        $route = $app['router']->getRoutes()->match(Request::create('https://sms.test/'.$path,'POST'));
        check($route->uri() === $path && ($op === 'register' || $route->parameter('operation') === $op), 'POST '.$path);
    }
    $post = function ($op,$body,$headers=[]) use ($app) {
        $req=Request::create('https://sms.test/api/forwarder/'.$op,'POST',[],[],[],
            $headers+['CONTENT_TYPE'=>'application/json','HTTP_X_PROTOCOL'=>'2'],json_encode($body));
        $app->instance('request',$req);
        return $app['router']->getRoutes()->match($req)->run();
    };
    $client=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_EC,'curve_name'=>'prime256v1']);
    $public=preg_replace('/-----[^-]+-----|\s/','',openssl_pkey_get_details($client)['key']);
    $hello=$post('register',compact('public'))->getData(true);
    $server=openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".$hello['public']."\n-----END PUBLIC KEY-----\n");
    $root=hash_hkdf('sha256',openssl_pkey_derive($server,$client),32,'sfs2/root',base64_decode($hello['salt']));
    $seal=function($data,$aad)use($root){
        $iv=random_bytes(12);
        $cipher=openssl_encrypt(json_encode($data),'aes-256-gcm',hash_hkdf('sha256',$root,32,'sfs2/request'),OPENSSL_RAW_DATA,$iv,$tag,$aad);
        return ['data'=>base64_encode($iv.$cipher.$tag)];
    };
    $open=function($reply,$aad)use($root){
        $data=base64_decode($reply->getData()->data);
        return json_decode(openssl_decrypt(substr($data,12,-16),'aes-256-gcm',hash_hkdf('sha256',$root,32,'sfs2/response'),
            OPENSSL_RAW_DATA,substr($data,0,12),substr($data,-16),$aad),true);
    };
    $aad="register\n".$hello['ticket'];
    $body=$seal(['installation'=>bin2hex(random_bytes(32)),'model'=>'Device test'],$aad)+['ticket'=>$hello['ticket']];
    $original = config('admin-base.brand_logo');
    config(['admin-base.brand_logo'=>' <b>系统 A</b> ']);
    $reply=$post('register',$body);
    check($reply->status()===200 && !str_contains($reply->getContent(),'Device test'),'encrypted device registration');
    $registration=$open($reply,$aad);
    check($registration['ADMIN_LOGO']==='系统 A' && !str_contains($reply->getContent(),'系统 A'),'registration includes encrypted brand');
    $device=$registration['id'];
    $row=DB::table('sfs_devices')->where('id',$device)->first();
    check(!$row->owner_id && !$row->enabled && $row->approval==='pending' && !isset($registration['secret']),'independent unapproved registration');
    check($post('register',$body)->status()===409,'one-use ticket');
    $send=function($op,$nonce,$protocol='2',$prefix='/api/forwarder/')use($device,$root,$seal,$post,$open){
        $time=(string)time();
        $aad=implode("\n",['POST',$prefix.$op,$device,$time,$nonce]);
        $body=$seal(['accepted'=>0],$aad);
        $signature=hash_hmac('sha256',$aad."\n".hash('sha256',json_encode($body)),hash_hkdf('sha256',$root,32,'sfs2/signature'));
        $reply=$post($op,$body,['HTTP_X_PROTOCOL'=>$protocol,'HTTP_X_DEVICE'=>$device,'HTTP_X_TIME'=>$time,'HTTP_X_NONCE'=>$nonce,'HTTP_X_SIGNATURE'=>$signature]);
        return $reply->status()===200 ? $open($reply,$aad) : $reply->status();
    };
    $nonce=(string)Str::uuid();
    check($send('heartbeat',(string)Str::uuid(),'2','/api/sms-forwarder/v1/')===401,'reject signature for obsolete path');
    check($send('heartbeat',$nonce)['approval']==='pending','encrypted heartbeat and reply');
    check($send('heartbeat',$nonce)===409,'duplicate request rejected');
    check($send('heartbeat',(string)Str::uuid(),'1')===426,'no protocol downgrade');
    check($send('webhook',(string)Str::uuid())===403,'unapproved device blocked');
    config(['admin-base.brand_logo'=>'系统 B']);
    check($send('heartbeat',(string)Str::uuid())['ADMIN_LOGO']==='系统 B','pending device sees new brand');
    DB::table('sfs_devices')->where('id',$device)->update(['approval'=>'approved']);
    $before=$send('heartbeat',(string)Str::uuid());
    config(['admin-base.brand_logo'=>'系统 C']);
    check($send('pulse',(string)Str::uuid())['config_stamp']!==$before['config_stamp'],'brand triggers refresh');
    check($send('heartbeat',(string)Str::uuid())['ADMIN_LOGO']==='系统 C','approved device sees new brand');
    config(['admin-base.brand_logo'=>$original]);
    check($send('logout',(string)Str::uuid())['status']==='logged_out','encrypted disconnect');
    check($send('heartbeat',(string)Str::uuid())===401,'revocation');
})();
