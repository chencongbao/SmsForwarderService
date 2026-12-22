<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DeviceBinding
{
    public function bind(Request $request)
    {
        abort_unless($request->isSecure() && strcasecmp($request->getSchemeAndHttpHost(), Hub::url()) === 0, 403);
        abort_unless($request->user() && app()->bound(DeviceOwner::class), 403);
        $data = $request->validate(['installation' => 'required|string|regex:/^[a-f0-9]{64}$/D', 'model' => 'required|string|max:48']);

        return DB::transaction(function () use ($request, $data) {
            $column = config('sms-forwarder.owner_column');
            $ownerId = (int) $request->user()->id;
            $username = app(DeviceOwner::class)->lockName($ownerId);
            abort_unless($ownerId > 0 && $username !== null && $column, 403);
            $key = hash('sha256', $ownerId.'|'.$data['installation']);
            $device = DB::table('sfs_devices')->where('installation_hash', $key)->lockForUpdate()->first();
            abort_if($device && ($device->status !== 'active' || (int) $device->{$column} !== (int) $ownerId), 403);
            $id = $device->id ?? (string) Str::uuid();
            $secret = bin2hex(random_bytes(32));
            $name = $device->name ?? mb_substr($username.' · '.$data['model'], 0, 80);
            $values = ['secret' => Crypt::encryptString($secret), 'accepted' => 0, 'online' => false, 'updated_at' => now()];
            if ($device) {
                DB::table('sfs_devices')->where('id', $id)->update($values);
            } else {
                DB::table('sfs_devices')->insert($values + [
                    'id' => $id, 'installation_hash' => $key, 'name' => $name, $column => $ownerId,
                    'status' => 'active', 'created_at' => now(),
                ]);
            }
            Hub::audit('owner.login', $id, 'owner:'.$ownerId);

            return response()->json(['code' => 200, 'data' => [
                'id' => $id, 'name' => $name, 'secret' => $secret, 'username' => $username,
            ]])->header('Cache-Control', 'no-store');
        }, 3);
    }
}
