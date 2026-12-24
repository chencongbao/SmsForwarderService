<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DeviceOverview
{
    public static function render(Request $request): string
    {
        $tabs = ['sms' => '短信', 'call' => '通话', 'notification' => '应用'];
        $type = $request->query('type', 'sms');
        $id = $request->query('device');
        $device = null;
        $devices = DB::table('sfs_devices')->select('id', 'name', 'status', 'online', 'last_seen', 'battery', 'network', 'version', 'sims', 'device_profile', 'fingerprint', 'owner_name');
        $devices->selectRaw('CASE WHEN secret IS NULL AND installation_hash IS NOT NULL THEN 1 ELSE 0 END AS signed_out');
        $ownerColumn = config('sms-forwarder.owner_column');
        if ($ownerColumn) {
            $devices->addSelect($ownerColumn.' as bound_owner');
        }
        if ($request->has('edit')) {
            $edit = $request->query('edit');
            abort_unless(is_string($edit) && Str::isUuid($edit), 404);
            $device = $devices->where('id', $edit)->where('status', 'active')->first();
            abort_unless($device, 404);
            $profile = DeviceProfile::read($device);
            $carriers = array_column(json_decode($device->sims ?: '[]', true), 'carrier', 'slot');
            return view('sfs::device-edit', compact('device', 'profile', 'carriers'))->render();
        }
        if ($id === null) {
            $rows = $devices->orderByDesc('last_seen')->orderByDesc('id')->simplePaginate(30);
        } else {
            abort_unless(is_string($id) && Str::isUuid($id) && is_string($type) && isset($tabs[$type]), 404);
            $device = $devices->where('id', $id)->first();
            abort_unless($device, 404);
            $rows = $type === 'call' ? null : DB::table('sfs_messages')
                ->where('device_id', $id)->where('type', $type)->latest('id')
                ->simplePaginate(30, ['created_at', 'payload']);
            foreach ($rows ?? [] as $row) {
                try {
                    $row->data = json_decode(Crypt::decryptString($row->payload), true, 32, JSON_THROW_ON_ERROR);
                } catch (\Illuminate\Contracts\Encryption\DecryptException|\JsonException $e) {
                    $row->data = ['content' => '记录无法读取', 'delivery' => 'unknown'];
                }
                unset($row->payload);
            }
        }
        $url = fn (array $params) => admin_url('sms-forwarder/devices?'.http_build_query(['iframe_tab_child' => 1] + $params));
        $alerts = $device ? [] : Presence::alerts();
        return view('sfs::devices', compact('alerts', 'device', 'rows', 'tabs', 'type', 'url'))->render();
    }
}
