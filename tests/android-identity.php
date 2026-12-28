<?php

use Chencongbao\SmsForwarderService\Dashboard;
use Illuminate\Support\Facades\DB;

$hash = hash('sha256',"sfs-android-v1\nhttps://sms.test\n123456789abcdef0");
$first = connectTestDevice(bin2hex(random_bytes(32)), $hash);
check($first->device_code === '6FA95BE8F0C5FC8E', 'Android and PHP identity fixture');
check(!Illuminate\Support\Facades\Schema::hasColumn('sfs_devices','android_hash') && $row($first)->fingerprint === $hash, 'only fingerprint stores Android digest');
$seed = bin2hex(random_bytes(32));
$prior = connectTestDevice($seed);
$nextHash = hash('sha256','existing-install');
$updated = connectTestDevice($seed,$nextHash);
check($updated->id === $prior->id && $row($prior)->fingerprint === $nextHash && $updated->device_code === strtoupper(substr($nextHash,0,16)), 'same installation replaces old fingerprint in place');
check(connectTestDevice($seed,$hash)->status===409 && $row($prior)->fingerprint === $nextHash,'conflicting fingerprint cannot merge devices');
$before = DB::table('sfs_devices')->count();
Dashboard::change('devices',['id'=>$first->id,'action'=>'authorize','stamp'=>$row($first)->revision],'admin');
$original = $row($first);
$replacementSeed = bin2hex(random_bytes(32));
$linked = connectTestDevice($replacementSeed,$hash);
$waiting = $row($first);
check($linked->id===$first->id && $linked->device_code===$first->device_code && DB::table('sfs_devices')->count()===$before,'reinstall reuses UUID and display code');
check($waiting->approval==='pending' && !$waiting->enabled && !$waiting->accepted && !$waiting->webhook_public,'reinstall requires normal approval');
check(str_contains($view([]),'同意授权') && str_contains($view([]),$first->device_code),'standard approval on existing row');
check(secureTestRequest($linked->id,$linked->secret,'https://sms.test','heartbeat',['accepted'=>0])->getData()->approval==='pending','app receives normal pending state');
check(secureTestRequest($linked->id,$linked->secret,'https://sms.test','webhook',[])->status()===403,'pending device cannot forward');
$approval = ['id'=>$first->id,'action'=>'authorize','stamp'=>$waiting->revision];
try {
    Dashboard::change('devices',array_replace($approval,['stamp'=>$original->revision]),'admin');
    check(false,'stale approval');
} catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
    check($e->getStatusCode()===409 && $row($first)->approval==='pending','stale approval rejected');
}
$stale = Dashboard::deviceAction(array_replace($approval,['stamp'=>$original->revision]),'admin');
check(!$stale['ok'] && str_contains($stale['message'],'重新确认') && $row($first)->approval==='pending','stale request returns notice without approving');
check(Dashboard::deviceAction($approval,'admin')===['ok'=>true,'message'=>'已授权'],'approval returns inline success');
$revision = $row($first)->revision;
check(Dashboard::deviceAction($approval,'admin')===['ok'=>true,'message'=>'已授权'] && $row($first)->revision===$revision,'repeat approval does not write another revision');
foreach (['disable','delete_device'] as $action) {
    $stale = Dashboard::deviceAction(array_replace($approval,['action'=>$action]),'admin');
    check(!$stale['ok'] && $row($first)->revision===$revision && $row($first)->approval==='approved','stale '.$action.' leaves approved device unchanged');
}
check(str_contains($view([]),'data-device-notice') && str_contains($view([]),'sf-list-refresh'),'device action notice and refresh hook');
check($row($first)->approval==='approved' && !$row($first)->accepted,'admin approval does not grant local permissions');
check(secureTestRequest($first->id,$first->secret,'https://sms.test','heartbeat',['accepted'=>0])->status()===401,'previous installation cannot authenticate');
check(secureTestRequest($linked->id,$linked->secret,'https://sms.test','heartbeat',['accepted'=>0])->status()===200,'approved installation authenticates');
$otherPhone = connectTestDevice(bin2hex(random_bytes(32)),hash('sha256','other'));
check($otherPhone->id!==$first->id && DB::table('sfs_devices')->count()===$before+1,'different phones remain separate');
check(connectTestDevice(bin2hex(random_bytes(32)),'bad')->status===422,'reject malformed Android hash');
Dashboard::change('devices',['id'=>$first->id,'action'=>'disable','stamp'=>$row($first)->revision],'admin');
check(connectTestDevice(bin2hex(random_bytes(32)),$hash)->status===403,'reinstall cannot override disabled device');
