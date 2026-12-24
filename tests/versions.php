<?php

use Chencongbao\SmsForwarderService\Versions;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

check(str_contains(Versions::render(),'待关联产品'),'initial version view');
check(Versions::DOMAIN==='https://apps.phelotto.com' && Versions::productKey('https://apps.phelotto.com/products/luckypay-forwarder')===Versions::PRODUCT,'new distribution origin');
try {
    Versions::productKey('https://apps.phelotto.com.example.org/products/demo');
    check(false,'bad domain');
} catch (ValidationException $e) { check(true,'fixed host'); }

$release = ['actions'=>['download'=>Versions::DOMAIN.'/d/rel_demo'],'id'=>'rel_demo','version'=>'3.5.2','build'=>300057,'changelog'=>'<script>demo</script>'];
$android = ['identifier'=>Versions::PACKAGE,'platform'=>'android','published'=>true,'arch'=>'arm64-v8a','releases'=>[$release]];
$response = ['ok'=>true,'data'=>['product'=>['id'=>'demo','published'=>true],'variants'=>[
    ['identifier'=>'org.example']+$android,['platform'=>'ios']+$android,$android,
]]];
check(str_contains(Versions::render(),'value="luckypay-forwarder"'),'prefill product slug');
$other = 'https://downloads.example.org';
$alternate = $response;
foreach ($alternate['data']['variants'] as $i=>$item) {
    $alternate['data']['variants'][$i]['releases'][0]['actions']['download']=$other.'/d/rel_demo';
}
try {
    Versions::catalog($alternate,'demo');
    check(false,'no cross domain download');
} catch (ValidationException $e) { check(true,'reject cross domain download'); }
Http::fake([
    $other.'/api/products/demo'=>Http::response($alternate),
    Versions::DOMAIN.'/api/products/demo'=>Http::response($response),
    Versions::DOMAIN.'/api/products/blocked'=>Http::response('Forbidden',403),
    Versions::DOMAIN.'/api/products/html'=>Http::response('<html>wrong site</html>'),
    Versions::DOMAIN.'/api/products/missing'=>Http::response([],404),
]);
foreach (['blocked'=>'HTTP 403','html'=>'JSON','missing'=>'HTTP 404'] as $failedSlug=>$expected) {
    try {
        Versions::save(['action'=>'sync','revision'=>0,'product'=>$failedSlug],1);
        check(false,'must reject '.$failedSlug);
    } catch (ValidationException $error) {
        check(str_contains($error->validator->errors()->first(),$expected),'diagnose '.$failedSlug);
    }
}
Versions::save(['action'=>'sync','revision'=>0,'product'=>'https://apps.phelotto.com/products/demo?r=rel_demo'],1);
$checkUpdate = ['package'=>Versions::PACKAGE,'build'=>300056];
check(callApi('update',$checkUpdate)->getData()->update===null,'sync does not publish');
check(str_contains(Versions::render(),'&lt;script&gt;demo'),'escaped release notes');
$publish = ['action'=>'publish','scope'=>'selected','release'=>'rel_demo','devices'=>[$id]];
Versions::save($publish+['revision'=>1],1);
check(callApi('update',$checkUpdate,bad:true)->status()===401,'signed update');
check(callApi('update',$checkUpdate)->getData()->update->id==='rel_demo','pilot update allowed');
check(callApi('update',$checkUpdate)->getData()->update->download_url===Versions::DOMAIN.'/d/rel_demo','serve verified download URL');
check(Versions::check('other',$checkUpdate)['update']===null,'other devices excluded');
foreach ([300057,300058,100056,200056] as $build) {
    check(Versions::check($id,['build'=>$build]+$checkUpdate)['update']===null,'exclude build '.$build);
}
Versions::save(['scope'=>'all','revision'=>2]+$publish,1);
check(Versions::check('other',$checkUpdate)['update']['id']==='rel_demo','publish to all');
Versions::save(['action'=>'pause','revision'=>3],1);
check(callApi('update',$checkUpdate)->getData()->update===null,'paused update');
$syncOther = ['action'=>'sync','origin'=>$other,'product'=>'demo','revision'=>4];
try {
    Versions::save($syncOther,1);
    check(false,'untrusted server');
} catch (ValidationException $e) { check(true,'reject untrusted server before fetch'); }
$hosts = config('sms-forwarder.distribution_hosts');
config(['sms-forwarder.distribution_hosts'=>['apps.phelotto.com','downloads.example.org']]);
Versions::save($syncOther,1);
Versions::save(['revision'=>5]+$publish,1);
check(callApi('update',$checkUpdate)->getData()->update->download_url===$other.'/d/rel_demo','change download origin without new client');
check(str_contains(Versions::render(),$other.'/d/rel_demo'),'display actual URL');
config(['sms-forwarder.distribution_hosts'=>$hosts]);
check(Versions::check($id,$checkUpdate)['update']===null,'revoked domain no longer served');
Versions::save(['action'=>'pause','revision'=>6],1);
