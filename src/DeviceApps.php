<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class DeviceApps
{
    public static function scope(string $id, array $settings): array
    {
        return [
            'sync' => !empty($settings['sync']),
            'user_apps' => !empty($settings['user_apps']),
            'system_apps' => !empty($settings['system_apps']),
            'stamp' => hash('sha256', $id.json_encode($settings, JSON_THROW_ON_ERROR)),
        ];
    }

    // Signed requests already hold the active binding lock in Hub.
    public static function receive(string $id, array $data): array
    {
        $scope = self::scope($id, RuleManager::read(true)['enhanced'] ?? []);
        abort_unless($scope['sync'], 403);
        abort_unless(is_string($data['stamp'] ?? null) && hash_equals($scope['stamp'], $data['stamp']), 409);
        $apps = $data['apps'] ?? null;
        abort_unless(is_array($apps) && array_is_list($apps) && count($apps) <= 3000, 422);
        $seen = [];
        foreach ($apps as $app) {
            abort_unless(is_array($app) && count($app) === 3 && is_bool($app['system'] ?? null)
                && is_string($app['name'] ?? null) && trim($app['name']) !== '' && mb_strlen($app['name']) <= 120
                && is_string($app['package'] ?? null) && strlen($app['package']) <= 255
                && preg_match('/^[a-zA-Z][a-zA-Z0-9_]*(\.[a-zA-Z][a-zA-Z0-9_]*)*$/D', $app['package'])
                && !isset($seen[$app['package']]), 422);
            abort_unless($scope[$app['system'] ? 'system_apps' : 'user_apps'], 403);
            $seen[$app['package']] = true;
        }
        DB::table('sfs_device_apps')->updateOrInsert(['device_id'=>$id], [
            'inventory'=>Crypt::encryptString(json_encode($apps, JSON_THROW_ON_ERROR)), 'synced_at'=>now(),
        ]);
        Hub::audit('apps.sync', $id);
        return ['count'=>count($apps)];
    }

    public static function notificationOptions(array $global): array
    {
        if (empty($global['sync'])) return [];
        $options = [];
        $rows = DB::table('sfs_device_apps as a')->join('sfs_devices as d','d.id','=','a.device_id')
            ->where('d.status','active')->where('d.approval','approved')->where('d.enabled',true)
            ->whereNotNull('a.inventory')->orderByDesc('a.synced_at')->orderBy('a.device_id')
            ->select(['a.inventory'])->cursor();
        foreach ($rows as $row) {
            try {
                $apps = json_decode(Crypt::decryptString($row->inventory), true, 16, JSON_THROW_ON_ERROR);
            } catch (\Illuminate\Contracts\Encryption\DecryptException | \JsonException $e) {
                continue;
            }
            foreach ($apps as $app) {
                if (empty($global[$app['system'] ? 'system_apps' : 'user_apps'])) continue;
                $package = $app['package'];
                if (strlen($package) <= 160) $options[$package] ??= $app['name'].' · '.$package;
            }
        }
        natcasesort($options);
        return $options;
    }
}
