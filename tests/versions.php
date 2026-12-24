<?php

use Chencongbao\SmsForwarderService\Versions;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

check(str_contains(Versions::render(),'待关联产品'),'initial version view');
try {
    Versions::productKey('https://app.phelotto.com.example.org/products/demo');
    check(false,'bad domain');
} catch (ValidationException $e) { check(true,'fixed host'); }

$release = ['id'=>'rel_demo','version'=>'3.5.2','build'=>300057,'changelog'=>'<script>demo</script>'];
$android = ['identifier'=>Versions::PACKAGE,'platform'=>'android','published'=>true,'arch'=>'arm64-v8a','releases'=>[$release]];
$response = ['ok'=>true,'data'=>['product'=>['id'=>'demo','published'=>true],'variants'=>[
    ['identifier'=>'org.example']+$android,['platform'=>'ios']+$android,$android,
]]];
Http::fake(['https://app.phelotto.com/api/products/demo'=>Http::response($response)]);
Versions::save(['action'=>'sync','revision'=>0,'product'=>'https://app.phelotto.com/products/demo?r=rel_demo'],1);
$checkUpdate = ['package'=>Versions::PACKAGE,'build'=>300056];
check(callApi('update',$checkUpdate)->getData()->update===null,'sync does not publish');
check(str_contains(Versions::render(),'&lt;script&gt;demo'),'escaped release notes');
$publish = ['action'=>'publish','scope'=>'selected','release'=>'rel_demo','devices'=>[$id]];
Versions::save($publish+['revision'=>1],1);
check(callApi('update',$checkUpdate,bad:true)->status()===401,'signed update');
check(callApi('update',$checkUpdate)->getData()->update->id==='rel_demo','pilot update allowed');
check(Versions::check('other',$checkUpdate)['update']===null,'other devices excluded');
foreach ([300057,300058,100056,200056] as $build) {
    check(Versions::check($id,['build'=>$build]+$checkUpdate)['update']===null,'exclude build '.$build);
}
Versions::save(['scope'=>'all','revision'=>2]+$publish,1);
check(Versions::check('other',$checkUpdate)['update']['id']==='rel_demo','publish to all');
Versions::save(['action'=>'pause','revision'=>3],1);
check(callApi('update',$checkUpdate)->getData()->update===null,'paused update');
