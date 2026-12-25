<?php

use Chencongbao\SmsForwarderService\DeviceBinding;
use Chencongbao\SmsForwarderService\DeviceOwner;
use Chencongbao\SmsForwarderService\DeviceOverview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

$bind = fn(int $unused, string $seed='0') => connectTestDevice(str_repeat($seed,64));
$row = fn ($device) => DB::table('sfs_devices')->where('id', $device->id)->first();
$one = $bind(10);
check($one->device_code === '606F37860D461291', 'installation code matches Android fixture');
$id = $one->id;
$key = $one->secret;
check(callApi('heartbeat', ['accepted'=>0])->status() === 200 && $row($one)->online, 'first owner online');
DB::table('sfs_devices')->where('id', $id)->update(['name'=>'My device']);
DB::table('sfs_messages')->insert(['device_id'=>$id, 'message_id'=>(string) Str::uuid(), 'type'=>'sms',
    'payload'=>Crypt::encryptString(json_encode(['source'=>'fixture','content'=>'A history'])), 'created_at'=>now()]);
$other = $bind(10, '1');
DB::table('sfs_devices')->where('id', $other->id)->update(['online'=>true]);
check(callApi('logout',[])->status()===200 && !$row($one)->secret && $row($other)->online,'disconnect isolated');
$two = $bind(20,'2');
check(callApi('heartbeat', ['accepted'=>0])->status() === 401 && callApi('message', [])->status() === 401, 'previous credentials cannot reconnect or send');
$id = $two->id;
$key = $two->secret;
check(callApi('heartbeat', ['accepted'=>0])->status() === 200 && $row($two)->online, 'second owner online');
$view = fn ($params) => DeviceOverview::render(Request::create('/devices','GET',$params));
$list = $view([]);
check(!str_contains($list,'所属金主') && str_contains($list,$one->device_code), 'device code replaces owner column');
$legacyLog = $view(['device'=>$one->id,'type'=>'call']);
check(!str_contains($legacyLog,'type=call') && !str_contains($legacyLog,'通话日志') && str_contains($legacyLog,'A history'), 'legacy call tab opens SMS logs');
check(str_contains($view(['device'=>$one->id]),'A history') && !str_contains($view(['device'=>$two->id]),'A history'), 'history retained and isolated');
check(callApi('logout',[])->status()===200,'disconnect second device');
$back = $bind(10);
check($back->id === $one->id && $back->name === 'My device' && !$row($two)->online && $back->secret !== $one->secret, 'switch back restores original record with new credentials');
check(callApi('heartbeat', ['accepted'=>0])->status() === 401, 'second account invalidated after returning');
$id = $back->id;
$key = $back->secret;
check(callApi('heartbeat', ['accepted'=>0])->status() === 200 && DB::table('sfs_devices')->where('fingerprint',$row($back)->fingerprint)->where('online',true)->count() === 1, 'one online owner per installation');

check(callApi('heartbeat',['accepted'=>0])->getData()->approval==='pending' && callApi('apps',[])->status()===403, 'new login awaits approval');
\Chencongbao\SmsForwarderService\Dashboard::change('devices',['action'=>'authorize','id'=>$id,'stamp'=>$row($back)->revision],'admin');
