<?php

use Chencongbao\SmsForwarderService\DeviceApps;
use Chencongbao\SmsForwarderService\EnhancedSettings;
use Chencongbao\SmsForwarderService\RuleManager;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

$stampFor = function ($id) {
    $form = DeviceApps::render($id);
    check(str_contains($form,'跟随全局') && str_contains($form,'单独设置'), 'app management form');
    preg_match('/name="stamp" value="([0-9a-f]+)"/', $form, $matches);
    return $matches[1];
};
$cfgApps = fn () => callApi('heartbeat',['accepted'=>0,'enhanced_support'=>['preload','dismiss']])->getData(true);
$sample = ['name'=>'<Example>', 'package'=>'org.example.app','system'=>false];
$upload = ['stamp'=>$cfgApps()['app_inventory']['stamp'],'apps'=>[$sample]];
check(callApi('apps',$upload)->status() === 403, 'app sync disabled by default');
$globalInput = ['revision'=>RuleManager::read()['enhanced']['revision'] ?? 0,'preload'=>false,'dismiss'=>false,
    'user_apps'=>true,'system_apps'=>false,'sync'=>true,'packages'=>''];
EnhancedSettings::save($globalInput,1);
$globalApps = RuleManager::read()['enhanced'];
check($cfgApps()['app_inventory']['sync'] && callApi('apps',$upload)->status() === 409, 'global scope and stale authorization');
$override = ['id'=>$id,'stamp'=>$stampFor($id),'mode'=>'custom','sync'=>1,'preload'=>1,'user_apps'=>1,'dismiss'=>1,'packages'=>'org.example.app'];
$beforeSave = $cfgApps()['config_stamp'];
DB::table('sfs_devices')->where('id', $id)->update(['online'=>false, 'last_seen'=>now()->subMinutes(10)]);
DeviceApps::save($override,1);
check(!DB::table('sfs_devices')->where('id',$id)->value('online'), 'offline save without device confirmation');
$pulse = callApi('pulse', [])->getData(true);
check($pulse['config_stamp'] !== $beforeSave && !isset($pulse['policy']), 'pulse detects app changes without pushing settings');
check($cfgApps()['config_stamp'] === $pulse['config_stamp'], 'device pulls current version');
check(DeviceApps::effective($id,$globalApps)['dismiss'] && !DeviceApps::effective($two->id,$globalApps)['dismiss'], 'app settings isolated');
$upload['stamp'] = $cfgApps()['app_inventory']['stamp'];
check(callApi('apps',$upload,bad:true)->status() === 401, 'reject unsigned app list');
$badApps = $upload;
$badApps['apps'][0]['system'] = true;
check(callApi('apps',$badApps)->status() === 403, 'reject system app outside scope');
$badApps['apps'][0] = $sample + ['extra'=>'data'];
check(callApi('apps',$badApps)->status() === 422, 'reject extra application data');
check(callApi('apps',$upload)->getData()->count === 1, 'signed application snapshot');
check(!str_contains(DB::table('sfs_device_apps')->where('device_id',$id)->value('inventory'),'org.example.app'), 'inventory encrypted');
check(str_contains(DeviceApps::render($id),'&lt;Example&gt;') && !str_contains(DeviceApps::render($two->id),'&lt;Example&gt;'), 'inventory escaped and scoped to owner');
try {
    DeviceApps::save($override,1);
    check(false,'reject stale application form');
} catch (HttpExceptionInterface $e) {
    check($e->getStatusCode() === 409,'reject stale application form');
}
DeviceApps::save(['id'=>$id,'stamp'=>$stampFor($id),'mode'=>'global'],1);
check(DeviceApps::effective($id,$globalApps) === $globalApps && str_contains(DeviceApps::render($id),'&lt;Example&gt;'), 'restore global without losing snapshot');
