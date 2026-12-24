<?php

use Chencongbao\SmsForwarderService\Maintain;
use Chencongbao\SmsForwarderService\Presence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

Carbon::setTestNow(now()->startOfSecond());
$label = fn ($device) => Presence::snapshot([$device->id])['states']->{$device->id}['label'];
$countAlert = fn ($action) => DB::table('sfs_logs')->where('device_id', $id)->where('action', $action)->count();
$setAge = fn ($seconds) => DB::table('sfs_devices')->where('id', $id)->update(['last_seen'=>now()->subSeconds($seconds)]);
check($label($two) === '已退出' && $label($back) === '在线', 'switched account signed out without offline alarm');
$cfg = callApi('heartbeat', ['accepted'=>0,'battery'=>91])->getData();
check($cfg->heartbeat_seconds === 60 && $cfg->pulse, '60 second heartbeat capability');
$setAge(179);
check($label($back) === '在线', 'online before three minutes');
$setAge(180);
check($label($back) === '异常', 'abnormal at three minutes');
$setAge(299);
(new Maintain)->handle();
check($label($back) === '异常' && !$countAlert('offline'), 'no premature alert');
$setAge(300);
check($label($back) === '离线', 'offline at five minutes before scheduler');
(new Maintain)->handle();
(new Maintain)->handle();
check($countAlert('offline') === 1 && str_contains(Presence::snapshot([$id])['html'], '离线告警'), 'one outage alert');
check(callApi('pulse', [])->status() === 200 && callApi('pulse', [])->status() === 200 &&
    $label($back) === '在线' && $row($back)->battery == 91 && $countAlert('recovered') === 1 &&
    str_contains(Presence::snapshot([$id])['html'], '恢复在线'), 'one recovery and metadata intact');
$setAge(320);
callApi('pulse', []);
check($countAlert('offline') === 2 && $countAlert('recovered') === 2, 'late pulse before scheduled sweep records both transitions');
check(callApi('logout', [], bad:true)->status() === 401 && $label($back) === '在线', 'reject unsigned logout');
check(callApi('logout', [])->status() === 200 && $label($back) === '已退出', 'signed logout');
check(callApi('pulse', [])->status() === 401 && callApi('heartbeat', ['accepted'=>0])->status() === 401, 'no resurrection after logout');
(new Maintain)->handle();
check($countAlert('offline') === 2, 'logout never raises outage alert');
Carbon::setTestNow();

foreach (['offline','recovered','logout'] as $kind) {
    check(DB::table('sfs_run_logs')->where('device_id',$id)->where('kind',$kind)->exists(),'run event '.$kind);
}
check(callApi('runlog',$runBatch)->status()===401,'no run log after logout');
