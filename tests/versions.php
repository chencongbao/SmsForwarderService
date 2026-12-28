<?php

use Chencongbao\SmsForwarderService\Versions;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

check(str_contains(Versions::render(),'等待首次同步'),'initial version view');
check(Versions::domain()==='https://apps.example.org' && Versions::productKey('https://apps.example.org/products/demo-forwarder')===Versions::product(),'new distribution origin');
try {
    Versions::productKey('https://apps.example.org.example.org/products/demo');
    check(false,'bad domain');
} catch (ValidationException $e) { check(true,'fixed host'); }

$release = ['channel'=>'release','actions'=>['download'=>Versions::domain().'/d/rel_demo'],'id'=>'rel_demo','version'=>'3.5.2','build'=>300057,'changelog'=>'<script>demo</script>'];
$android = ['identifier'=>Versions::package(),'platform'=>'android','published'=>true,'arch'=>'arm64-v8a','releases'=>[$release]];
$response = ['ok'=>true,'data'=>['product'=>['id'=>'demo','published'=>true],'variants'=>[
    ['identifier'=>'org.example']+$android,['platform'=>'ios']+$android,$android,
]]];
check(!str_contains(Versions::render(),'name="product"'),'no product input');
$other = 'https://downloads.example.org';
$alternate = $response;
foreach ($alternate['data']['variants'] as $i=>$item) {
    $alternate['data']['variants'][$i]['releases'][0]['actions']['download']=$other.'/d/rel_demo';
}
try {
    Versions::catalog($alternate,'demo');
    check(false,'no cross domain download');
} catch (ValidationException $e) { check(true,'reject cross domain download'); }
$response['data']['product']['slug']=Versions::product();
$alternate['data']['product']['slug']=Versions::product();
foreach ([['internal',300099],['release',300052],['beta',300090]] as [$channel,$build]) {
    $response['data']['variants'][2]['releases'][] = [
        'id'=>'rel_'.$build,'channel'=>$channel,'build'=>$build,
        'actions'=>['download'=>Versions::domain().'/d/rel_'.$build]
    ]+$release;
}
$empty=$response;
$empty['data']['variants'][2]['releases']=[];
$newRelease=$response;
$newRelease['data']['variants'][2]['releases'][0]['build']=300070;
$live = $response;
$httpStatus = 200;
$changed = $response;
$changed['data']['product']['slug'] = 'second-app';
$wrong = $changed;
$wrong['data']['product']['slug'] = 'another-app';
$wrong['data']['variants'] = [$android];
$wrong['data']['variants'][0]['identifier'] = 'org.other.app';
Http::fake([
    Versions::domain().'/api/products/another-app'=>Http::response($wrong),
    Versions::domain().'/api/products/second-app'=>Http::response($changed),
    $other.'/api/products/'.Versions::product()=>Http::response($alternate),
    Versions::domain().'/api/products/'.Versions::product()=>function () use (&$live, &$httpStatus) {
        return Http::response($live, $httpStatus);
    },
]);
$checkUpdate = ['package'=>Versions::package(),'build'=>300056];
$offer = fn()=>Versions::check($id,$checkUpdate)['update'];
check(str_contains(Versions::openPage(),'3.5.2 (300057)'),'page fetches before displaying release');
check(Versions::label('3.5.12.261224-managed5')==='3.5.12（构建号未上报）','legacy version without build');
check(Versions::label('3.5.12 (300067)-managed5')==='3.5.12 (300067)','heartbeat build label');
check(Versions::label('3.5.12.261224',300067)==='3.5.12 (300067)','distribution build label');
check(str_contains(Versions::render(),'3.5.2 (300057)'),'release label in admin');
check(callApi('update',$checkUpdate,bad:true)->status()===401,'signed update');
check(callApi('update',$checkUpdate)->getData()->update->id==='rel_demo','page sync offers highest public release');
check(str_contains(Versions::render(),'&lt;script&gt;demo'),'escaped release notes');
check(Versions::check('other',$checkUpdate)['update']['id']==='rel_demo','all compatible devices');
foreach ([300057,300058,100056,200056] as $build) {
    check(Versions::check($id,['build'=>$build]+$checkUpdate)['update']===null,'exclude build '.$build);
}
Versions::save(['action'=>'pause','revision'=>0],1);
Versions::openPage();
check($offer()===null && str_contains(Versions::render(),'恢复更新'),'pause persists through page sync');
Versions::save(['action'=>'resume','revision'=>1],1);
check($offer()['build']===300057,'resume current release');
$httpStatus = 403;
Versions::openPage();
check(callApi('update',$checkUpdate)->status()===503 && str_contains(Versions::render(),'HTTP 403'),'failure suspends stale offer');
$httpStatus = 200;
$live = $empty;
Versions::openPage();
check($offer()===null && str_contains(Versions::render(),'暂无兼容'),'withdrawn release removed');
$live = $response;
Versions::save(['action'=>'sync','product_url'=>Versions::domain().'/products/'.Versions::product(),'revision'=>2],1);
check($offer()['build']===300057,'manual refresh restores offer');
$syncOther = ['action'=>'sync','product_url'=>$other.'/products/'.Versions::product(),'revision'=>3];
try {
    Versions::save($syncOther,1);
    check(false,'untrusted server');
} catch (ValidationException $e) { check(true,'reject untrusted server before fetch'); }
$hosts = config('sms-forwarder.distribution_hosts');
config(['sms-forwarder.distribution_hosts'=>['apps.example.org','downloads.example.org']]);
Versions::save($syncOther,1);
check($offer()['download_url']===$other.'/d/rel_demo','change download origin without new client');
config(['sms-forwarder.distribution_hosts'=>$hosts]);
check(callApi('update',$checkUpdate)->status()===503,'revoked domain no longer served');

$versionSettings = fn()=>Illuminate\Support\Facades\DB::table('sfs_settings')->where('id',1);
$versionSettings()->update(['version_catalog'=>json_encode(['origin'=>Versions::domain(),'releases'=>[]]),'version_offer'=>null]);
Versions::openPage();
check($offer()===null && str_contains(Versions::render(),'恢复更新'),'migration preserves explicit pause');
try {
    Versions::save(['action'=>'publish','revision'=>4],1);
    check(false,'legacy publish');
} catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { check(true,'legacy publish removed'); }
try {
    Versions::save(['action'=>'resume','revision'=>1],1);
    check(false,'stale resume');
} catch (ValidationException $e) { check($offer()===null,'stale resume rejected'); }
Versions::save(['action'=>'resume','revision'=>4],1);
check($offer()['build']===300057,'resume after migration');

$manual = ['manual'=>true]+$checkUpdate;
$count = count(Http::recorded());
$startup = ['manual'=>false]+$checkUpdate;
$live = $newRelease;
check(callApi('update',$startup,bad:true)->status()===401 && count(Http::recorded())===$count,'unauthenticated request never refreshes');
check(callApi('update',$startup)->getData()->update->build===300070 && count(Http::recorded())===$count+1,'startup sees new release without opening admin');
check(str_contains(Versions::render(),'300070'),'startup updates admin catalog');
check(callApi('update',$manual)->getData()->update->build===300070 && count(Http::recorded())===$count+2,'manual check refreshes again');
$httpStatus = 503;
check(callApi('update',$startup)->status()===503 && callApi('update',$manual)->status()===503 && str_contains(Versions::render(),'300070'),'live errors retain cache without serving stale release');
$httpStatus = 200;
Versions::save(['action'=>'pause','revision'=>5],1);
$count = count(Http::recorded());
check(callApi('update',$startup)->getData()->update===null && callApi('update',$manual)->getData()->update===null && count(Http::recorded())===$count,'pause blocks live checks');
Versions::save(['action'=>'resume','revision'=>6],1);
$live = $empty;
check(callApi('update',$manual)->getData()->update===null && $offer()===null,'manual check respects withdrawal');

$pageUrl = Versions::domain().'/products/demo-forwarder';
$legacyVersionCatalog = json_decode($versionSettings()->first()->version_catalog,true);
$legacyVersionCatalog['download_url'] = Versions::domain().'/d/rel_300052';
$legacyVersionCatalog['latest'] = Versions::catalog($response,Versions::product())['latest'];
$versionSettings()->update(['version_catalog'=>json_encode($legacyVersionCatalog)]);
check($offer()===null && str_contains(Versions::render(),$pageUrl),'legacy fixed URL no longer served');
$live = $response;
Versions::openPage();
check($offer()['build']===300057 && !isset(json_decode($versionSettings()->first()->version_catalog,true)['download_url']),'page migration to product');
foreach ([Versions::domain(),'http://apps.example.org/products/demo-forwarder',Versions::domain().'/products/',Versions::domain().'/d/rel_demo',Versions::domain().'/products/another-app'] as $badLink) {
    try {
        Versions::save(['action'=>'sync','revision'=>7,'product_url'=>$badLink],1);
        check(false,'invalid product accepted');
    } catch (ValidationException $e) { check($offer()['build']===300057,'non-product rejected without changing configuration'); }
}
Versions::save(['action'=>'sync','revision'=>7,'product_url'=>$pageUrl],1);
check($offer()['build']===300057 && str_contains(Versions::render(),$pageUrl),'product page replaces pinned release');
$live = $newRelease;
Versions::openPage();
check($offer()['build']===300070 && str_contains(Versions::render(),$pageUrl),'product page tracks latest build');
check(Versions::check($id,$manual)['update']['build']===300070 && $offer()['download_url']===Versions::domain().'/d/rel_demo','product page resolves APK for mobile');

$secondUrl = Versions::domain().'/products/second-app';
Versions::save(['action'=>'sync','revision'=>8,'product_url'=>$secondUrl.'/'],1);
check(json_decode($versionSettings()->first()->version_catalog,true)['key']==='second-app','different product saved');
check(str_contains(Versions::openPage(),$secondUrl) && $offer()['build']===300057,'page and startup use selected product');
config(['sms-forwarder.product'=>'']);
check(Versions::check($id,$manual)['update']['build']===300057,'manual check needs no fixed slug');
$before=$versionSettings()->first()->version_catalog;
try {
    Versions::save(['action'=>'sync','revision'=>9,'product_url'=>Versions::domain().'/products/another-app'],1);
    check(false,'wrong package accepted');
} catch (ValidationException $e) {
    check(str_contains($e->validator->errors()->first(),'包名') && $versionSettings()->first()->version_catalog===$before,'package mismatch preserves saved catalog');
}
session()->flash('sf_version_product_url',$pageUrl);
check(str_contains(Versions::render(),'value="'.$pageUrl.'"'),'failed input retained');
session()->forget('sf_version_product_url');
