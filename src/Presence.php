<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\DB;

final class Presence
{
    public const INTERVAL = 60;
    public const WARNING = 180;
    public const OFFLINE = 300;

    public static function label(object $device): string
    {
        if ($device->status !== 'active') {
            return $device->status === 'pending' ? '待确认' : '已撤销';
        }
        if (!empty($device->signed_out)) return '已断开';
        if (!$device->online || !$device->last_seen) return '离线';
        $age = now()->timestamp - strtotime($device->last_seen);
        return $age >= self::OFFLINE ? '离线' : ($age >= self::WARNING ? '异常' : '在线');
    }

    // Both the scheduler and the signed request handler hold the same device row lock.
    public static function touch(object $device, array $changes = []): bool
    {
        $id = $device->id;
        $late = $device->online && self::label($device) === '离线';
        if ($late) Hub::audit('offline', $id, 'system');
        DB::table('sfs_devices')->where('id', $id)->update($changes + [
            'last_seen' => now(), 'online' => true, 'updated_at' => now(),
        ]);
        if ($device->online && !$late) return false;
        $previous = DB::table('sfs_logs')->where('device_id', $id)
            ->whereIn('action', ['offline', 'online', 'logout', 'owner.switched', 'recovered'])
            ->latest('id')->value('action');
        Hub::audit($previous === 'offline' ? 'recovered' : 'online', $id);
        return true;
    }

    public static function snapshot(array $ids): array
    {
        $rows = DB::table('sfs_devices')->whereIn('id', $ids)
            ->select('id', 'status', 'online', 'last_seen')
            ->selectRaw('CASE WHEN secret IS NULL AND installation_hash IS NOT NULL THEN 1 ELSE 0 END AS signed_out')->get();
        $states = [];
        foreach ($rows as $row) {
            $states[$row->id] = ['label' => self::label($row), 'last' => $row->last_seen];
        }
        return ['states' => (object) $states, 'html' => view('sfs::presence-alerts', ['alerts'=>self::alerts()])->render()];
    }

    public static function alerts()
    {
        return DB::table('sfs_logs as l')->join('sfs_devices as d', 'd.id', '=', 'l.device_id')->where('d.status','<>','deleted')
            ->whereIn('l.action', ['offline', 'recovered'])->where('l.created_at', '>=', now()->subDay())
            ->orderByDesc('l.id')->limit(20)->get(['l.id', 'l.device_id', 'd.name', 'l.action', 'l.created_at']);
    }
}
