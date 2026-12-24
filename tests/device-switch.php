<?php

use Chencongbao\SmsForwarderService\DeviceBinding;
use Chencongbao\SmsForwarderService\DeviceOwner;
use Chencongbao\SmsForwarderService\DeviceOverview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

$app->instance(DeviceOwner::class, new class implements DeviceOwner {
    public function lockName(int $id): ?string { return 'merchant-'.$id; }
    public function active(int $id): bool { return true; }
});
$bind = function (int $owner, string $seed = '0') {
    $r = Request::create('https://sms.test/sms-device/bind', 'POST', [
        'installation' => str_repeat($seed, 64), 'model' => 'Model',
    ]);
    $r->setUserResolver(fn () => (object) ['id' => $owner]);
    return (new DeviceBinding)->bind($r)->getData()->data;
};
$row = fn ($device) => DB::table('sfs_devices')->where('id', $device->id)->first();
$one = $bind(10);
check($one->device_code === '606F37860D461291', 'installation code matches Android fixture');
$id = $one->id;
$key = $one->secret;
check(callApi('heartbeat', ['accepted'=>0])->status() === 200 && $row($one)->online, 'first owner online');
DB::table('sfs_devices')->where('id', $id)->update(['fingerprint'=>null, 'name'=>'My device']);
DB::table('sfs_messages')->insert(['device_id'=>$id, 'message_id'=>(string) Str::uuid(), 'type'=>'sms',
    'payload'=>Crypt::encryptString(json_encode(['source'=>'fixture','content'=>'A history'])), 'created_at'=>now()]);
$other = $bind(10, '1');
DB::table('sfs_devices')->where('id', $other->id)->update(['online'=>true]);
$two = $bind(20);
check($one->id !== $two->id && $one->device_code === $two->device_code && $row($one)->fingerprint === $row($two)->fingerprint, 'old binding matched on account switch');
check(!$row($one)->online && !$row($one)->secret && $row($other)->online, 'immediate offline only on same installation');
check(callApi('heartbeat', ['accepted'=>0])->status() === 401 && callApi('message', [])->status() === 401, 'previous credentials cannot reconnect or send');
$id = $two->id;
$key = $two->secret;
check(callApi('heartbeat', ['accepted'=>0])->status() === 200 && $row($two)->online, 'second owner online');
$view = fn ($params) => DeviceOverview::render(Request::create('/devices','GET',$params));
$list = $view([]);
check(str_contains($list,'merchant-10') && str_contains($list,'merchant-20') && !str_contains($list,$one->device_code), 'owners visible without device code');
check(str_contains($view(['device'=>$one->id]),'A history') && !str_contains($view(['device'=>$two->id]),'A history'), 'history retained and isolated');
$back = $bind(10);
check($back->id === $one->id && $back->name === 'My device' && !$row($two)->online && $back->secret !== $one->secret, 'switch back restores original record with new credentials');
check(callApi('heartbeat', ['accepted'=>0])->status() === 401, 'second account invalidated after returning');
$id = $back->id;
$key = $back->secret;
check(callApi('heartbeat', ['accepted'=>0])->status() === 200 && DB::table('sfs_devices')->where('fingerprint',$row($back)->fingerprint)->where('online',true)->count() === 1, 'one online owner per installation');

check(callApi('heartbeat',['accepted'=>0])->getData()->approval==='pending' && callApi('apps',[])->status()===403, 'new login awaits approval');
\Chencongbao\SmsForwarderService\Dashboard::change('devices',['action'=>'authorize','id'=>$id,'stamp'=>$row($back)->revision],'admin');
