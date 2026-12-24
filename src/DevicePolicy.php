<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\DB;

final class DevicePolicy
{
    public const DEFAULTS = [
        'channel' => 'archive', 'slot' => -1, 'sms_contains' => '', 'notification_contains' => '',
        'heartbeat_minutes' => 1, 'retries' => GeneralSettings::DEFAULTS['retries'],
    ];

    public static function settings(string $device): array
    {
        $raw = DB::table('sms_device_policies')->where('device_id', $device)->value('settings');

        return $raw ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : [];
    }

    public static function read(string $device, array $hostDefaults = []): array
    {
        $defaults = self::DEFAULTS + $hostDefaults;

        return RuleManager::read() + array_intersect_key(self::settings($device), $defaults) + $defaults;
    }

    public static function update(string $id, int $revision, array $changes, int $actor): void
    {
        DB::transaction(function () use ($id, $revision, $changes, $actor) {
            $query = DB::table('sfs_devices')->where('id', $id)->where('status', 'active');
            $device = $query->lockForUpdate()->first();
            abort_unless($device && (int) $device->revision === $revision, 409, '设备设置已更新，请刷新');
            DB::table('sms_device_policies')->upsert([[
                'device_id' => $id, 'settings' => json_encode($changes + self::settings($id), JSON_THROW_ON_ERROR),
                'admin_id' => $actor, 'created_at' => now(), 'updated_at' => now(),
            ]], ['device_id'], ['settings', 'admin_id', 'updated_at']);
            $query->update(['accepted' => 0, 'revision' => $revision + 1, 'updated_at' => now()]);
            Hub::audit('policy.v'.($revision + 1), $id, 'admin:'.$actor);
        });
    }

    public static function allows(array $policy, array $message): bool
    {
        $sms = ($message['type'] ?? '') === 'sms';
        if ($sms && $policy['slot'] >= 0 && ($message['slot'] ?? -1) !== $policy['slot']) {
            return false;
        }
        $keyword = $policy[$sms ? 'sms_contains' : 'notification_contains'];

        return is_string($message['content'] ?? null) && str_contains($message['content'], $keyword);
    }
}
