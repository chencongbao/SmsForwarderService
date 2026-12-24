<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DeviceBinding
{
    public function bind(Request $request)
    {
        abort_unless($request->isSecure() && strcasecmp($request->getSchemeAndHttpHost(), Hub::url()) === 0, 403);
        abort_unless($request->user() && app()->bound(DeviceOwner::class), 403);
        $data = Hub::validate($request->all(), ['installation' => 'required|string|regex:/^[a-f0-9]{64}$/D', 'model' => 'required|string|max:48']);

        [$response, $offline] = DB::transaction(function () use ($request, $data) {
            $column = config('sms-forwarder.owner_column');
            $ownerId = (int) $request->user()->id;
            $username = app(DeviceOwner::class)->lockName($ownerId);
            abort_unless($ownerId > 0 && $username !== null && $column, 403);
            $fingerprint = hash('sha256', 'sfs-install:'.$data['installation']);
            // Serialize even the first two logins for a previously unseen installation.
            DB::table('sfs_installations')->insertOrIgnore(['fingerprint' => $fingerprint]);
            abort_unless(DB::table('sfs_installations')->where('fingerprint', $fingerprint)->lockForUpdate()->first(), 409);

            // Before this migration only the owner-specific digest was stored.
            $legacy = DB::table('sfs_devices')->whereNull('fingerprint')->whereNotNull('installation_hash')
                ->whereNotNull($column)->distinct()->pluck($column);
            foreach ($legacy->chunk(400) as $owners) {
                $keys = $owners->map(fn ($owner) => hash('sha256', $owner.'|'.$data['installation']));
                DB::table('sfs_devices')->whereNull('fingerprint')->whereIn('installation_hash', $keys)
                    ->update(['fingerprint' => $fingerprint]);
            }
            $key = hash('sha256', $ownerId.'|'.$data['installation']);
            $device = DB::table('sfs_devices')->where('installation_hash', $key)->lockForUpdate()->first();
            abort_if($device && ($device->status !== 'active' || (int) $device->{$column} !== (int) $ownerId), 403);
            $id = $device->id ?? (string) Str::uuid();
            $others = DB::table('sfs_devices')->where('fingerprint', $fingerprint)
                ->where('id', '<>', $id)->where('status', 'active')
                ->where(fn ($q) => $q->whereNotNull('secret')->orWhere('online', true))
                ->lockForUpdate()->get(['id', 'online']);
            $offline = [];
            foreach ($others as $old) {
                DB::table('sfs_devices')->where('id', $old->id)->update([
                    'online' => false, 'secret' => null, 'accepted' => 0, 'updated_at' => now(),
                ]);
                Hub::audit('owner.switched', $old->id, 'system');
                if ($old->online) {
                    $offline[] = $old->id;
                }
            }
            $secret = bin2hex(random_bytes(32));
            $name = $device->name ?? mb_substr($username.' · '.$data['model'], 0, 80);
            $values = ['fingerprint' => $fingerprint, 'owner_name' => $username, 'secret' => Crypt::encryptString($secret), 'accepted' => 0, 'online' => false, 'updated_at' => now()];
            if ($device) {
                DB::table('sfs_devices')->where('id', $id)->update($values);
            } else {
                DB::table('sfs_devices')->insert($values + [
                    'id' => $id, 'installation_hash' => $key, 'name' => $name, $column => $ownerId,
                    'status' => 'active', 'created_at' => now(),
                ]);
            }
            Hub::audit('owner.login', $id, 'owner:'.$ownerId);

            return [(new JsonResponse(['code' => 200, 'data' => [
                'id' => $id, 'name' => $name, 'secret' => $secret, 'username' => $username,
                'device_code' => strtoupper(substr($fingerprint, 0, 16)),
            ]]))->header('Cache-Control', 'no-store'), $offline];
        }, 3);
        foreach ($offline as $previous) {
            Hub::notify(new Events\DeviceOffline($previous));
        }

        return $response;
    }
}
