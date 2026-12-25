<?php

use Chencongbao\SmsForwarderService\DeviceApps;
use Chencongbao\SmsForwarderService\EnhancedSettings;
use Chencongbao\SmsForwarderService\RuleManager;
use Illuminate\Support\Facades\DB;
$cfgApps = fn () => callApi('heartbeat',['accepted'=>0,'enhanced_support'=>['preload','dismiss']])->getData(true);
$sample = ['name'=>'<Example>', 'package'=>'org.example.app','system'=>false];
$upload = ['stamp'=>$cfgApps()['app_inventory']['stamp'],'apps'=>[$sample]];
check(callApi('apps',$upload)->status() === 403, 'app sync disabled by default');
$globalInput = ['revision'=>RuleManager::read()['enhanced']['revision'] ?? 0,'preload'=>false,'dismiss'=>false,
    'user_apps'=>true,'system_apps'=>false,'sync'=>true,'packages'=>''];
EnhancedSettings::save($globalInput,1);
$globalApps = RuleManager::read()['enhanced'];
check($cfgApps()['app_inventory']['sync'] && callApi('apps',$upload)->status() === 409, 'global scope and stale authorization');
$beforeSave = $cfgApps()['config_stamp'];
DB::table('sfs_device_apps')->updateOrInsert(['device_id'=>$id],['settings'=>json_encode(['sync'=>false,'system_apps'=>true])]);
check($cfgApps()['app_inventory']['sync'], 'legacy per-device switch ignored');
EnhancedSettings::save(['revision'=>$globalApps['revision'],'preload'=>true]+$globalInput,1);
$globalApps = RuleManager::read()['enhanced'];
$pulse = callApi('pulse', [])->getData(true);
check($pulse['config_stamp'] !== $beforeSave && !isset($pulse['policy']), 'pulse detects global app changes');
check($cfgApps()['config_stamp'] === $pulse['config_stamp'], 'device pulls current version');
$upload['stamp'] = $cfgApps()['app_inventory']['stamp'];
check(callApi('apps',$upload,bad:true)->status() === 401, 'reject unsigned app list');
$badApps = $upload;
$badApps['apps'][0]['system'] = true;
check(callApi('apps',$badApps)->status() === 403, 'reject system app outside scope');
$badApps['apps'][0] = $sample + ['extra'=>'data'];
check(callApi('apps',$badApps)->status() === 422, 'reject extra application data');
check(callApi('apps',$upload)->getData()->count === 1, 'signed application snapshot');
check(!str_contains(DB::table('sfs_device_apps')->where('device_id',$id)->value('inventory'),'org.example.app'), 'inventory encrypted');
check(!DB::table('sfs_device_apps')->where('device_id',$two->id)->whereNotNull('inventory')->exists(), 'inventory remains device scoped');
check(DeviceApps::notificationOptions(['sync'=>false])===[], 'disabled global scope hides inventory');
