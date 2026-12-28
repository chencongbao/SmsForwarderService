<?php
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Chencongbao\SmsForwarderService\Api;

function connectTestDevice($seed, $android = null) {
    $post=function($op,$data){
        return (new Api)->register(Request::create('https://sms.test/api/forwarder/register','POST',[],[],[],
          ['CONTENT_TYPE'=>'application/json','HTTP_X_PROTOCOL'=>'2'],json_encode($data)));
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
    $data=['installation'=>$seed,'model'=>'Device test'];
    if ($android !== null) $data['android_hash']=$android;
    $body=$seal($data,$aad)+['ticket'=>$hello['ticket']];
    $reply=$post('register',$body);
    if ($android !== null && $reply->status() !== 200) return (object)['status'=>$reply->status()];
    return (object)($open($reply,$aad)+['secret'=>bin2hex($root)]);
}

function secureTestRequest($id,$key,$origin,$op,$data,$nonce=null,$bad=false,$time=null){
    $root=hex2bin($key);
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
    $path='/api/forwarder/'.$op;
    $n=$nonce ?? (string)Str::uuid();
    $t=(string)($time ?? time());
    $aad=implode("\n",['POST',$path,$id,$t,$n]);
    $body=json_encode($seal($data,$aad));
    $sig=hash_hmac('sha256',$aad."\n".hash('sha256',$body),hash_hkdf('sha256',$root,32,'sfs2/signature'));
    $r=Request::create($origin.$path,'POST',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_X_PROTOCOL'=>'2',
        'HTTP_X_DEVICE'=>$id,'HTTP_X_TIME'=>$t,'HTTP_X_NONCE'=>$n,'HTTP_X_SIGNATURE'=>$bad?'bad':$sig],$body);
    $reply=(new Api)->signed($r,$op);
    return $reply->status()===200 ? response()->json($open($reply,$aad)) : $reply;
}
