<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DeviceOverview
{
    public static function render(Request $request, bool $snapshot = false): string|array
    {
        $filters = ['all'=>'全部', 'sms'=>'短信', 'notification'=>'应用通知'];
        $tabs = ['all' => '转发日志', 'diagnostics' => '诊断', 'runlog' => '运行日志'];
        $type = $request->query('type', 'all');
        if ($type === 'call') $type = 'sms'; // Legacy device log links.
        $id = $request->query('device');
        abort_if($snapshot && ($id !== null || $request->has('edit')), 400);
        $device = null;
        $devices = DB::table('sfs_devices')->select('id', 'approval', 'revision', 'name', 'status', 'online', 'last_seen', 'battery', 'network', 'version', 'device_profile', 'fingerprint');
        $devices->selectRaw('CASE WHEN secret IS NULL AND installation_hash IS NOT NULL THEN 1 ELSE 0 END AS signed_out');
        if ($request->has('edit')) {
            $edit = $request->query('edit');
            abort_unless(is_string($edit) && Str::isUuid($edit), 404);
            $device = $devices->addSelect('sims')->where('id', $edit)->where('status', 'active')->first();
            abort_unless($device, 404);
            $profile = DeviceProfile::read($device);
            $carriers = array_column(json_decode($device->sims ?: '[]', true), 'carrier', 'slot');
            return view('sfs::device-edit', compact('device', 'profile', 'carriers'))->render();
        }
        if ($id === null) {
            $rows = $devices->where('status','<>','deleted')->orderByDesc('last_seen')->orderByDesc('id')->simplePaginate(30, ['*'], 'page', max(1, (int) $request->query('page', 1)));
        } else {
            abort_unless(is_string($id) && Str::isUuid($id) && is_string($type) && (isset($tabs[$type]) || isset($filters[$type])), 404);
            $device = $devices->where('id', $id)->first();
            abort_unless($device, 404);
            if ($type === 'runlog') {
                $rows = DB::table('sfs_run_logs')->where('device_id',$id)
                    ->orderByDesc('occurred_at')->orderByDesc('id')
                    ->simplePaginate(30,['occurred_at','kind','detail','created_at']);
            } elseif ($type === 'diagnostics') {
                $rows = DB::table('sfs_diagnostics')->where('device_id', $id)
                    ->orderByDesc('occurred_at')->orderByDesc('id')
                    ->simplePaginate(30, ['occurred_at','type','outcome','created_at']);
            } else {
                $rows = DB::table('sfs_messages')
                    ->where('device_id', $device->id)
                    ->whereIn('type', $type === 'all' ? ['sms','notification'] : [$type])
                    ->orderByDesc('created_at')->orderByDesc('id')
                    ->simplePaginate(30, ['created_at','type','payload'], 'page', max(1, (int)$request->query('page', 1)));
                foreach ($rows ?? [] as $row) {
                    try {
                        $row->data = json_decode(Crypt::decryptString($row->payload), true, 32, JSON_THROW_ON_ERROR);
                    } catch (\Illuminate\Contracts\Encryption\DecryptException|\JsonException $e) {
                        $row->data = ['content' => '记录无法读取', 'delivery' => 'unknown'];
                    }
                    unset($row->payload);
                }
            }
        }
        $url = fn (array $params) => admin_url('sms-forwarder/devices?'.http_build_query(['iframe_tab_child' => 1] + $params));
        $alerts = $device ? [] : Presence::alerts();
        if ($snapshot) {
            return [
                'rows' => view('sfs::device-rows', compact('rows', 'url'))->render(),
                'pager' => view('sfs::device-pager', compact('rows', 'device', 'url'))->render(),
                'alerts' => view('sfs::presence-alerts', compact('alerts'))->render(),
            ];
        }
        return view('sfs::devices', compact('alerts', 'device', 'rows', 'tabs', 'type', 'filters', 'url'))->render();
    }
}
