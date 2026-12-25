<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class DeviceApps
{
    private static function row(string $id)
    {
        return DB::table('sfs_device_apps')->where('device_id', $id)->first();
    }

    public static function effective(string $id, array $global): array
    {
        $row = self::row($id);
        return empty($row->settings) ? $global : json_decode($row->settings, true, 16, JSON_THROW_ON_ERROR);
    }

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
        $scope = self::scope($id, self::effective($id, RuleManager::read(true)['enhanced'] ?? []));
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

    private static function stamp($row, array $global): string
    {
        return hash('sha256', ($row->revision ?? 0).'|'.($global['revision'] ?? 0).'|'.($row->inventory ?? ''));
    }

    public static function notificationOptions(array $global): array
    {
        $options = [];
        $rows = DB::table('sfs_device_apps as a')->join('sfs_devices as d','d.id','=','a.device_id')
            ->where('d.status','active')->where('d.approval','approved')->where('d.enabled',true)
            ->whereNotNull('a.inventory')->orderByDesc('a.synced_at')->orderBy('a.device_id')
            ->select(['a.settings','a.inventory'])->cursor();
        foreach ($rows as $row) {
            $settings = empty($row->settings) ? $global : json_decode($row->settings, true);
            if (empty($settings['sync'])) continue;
            try {
                $apps = json_decode(Crypt::decryptString($row->inventory), true, 16, JSON_THROW_ON_ERROR);
            } catch (\Illuminate\Contracts\Encryption\DecryptException | \JsonException $e) {
                continue;
            }
            foreach ($apps as $app) {
                if (empty($settings[$app['system'] ? 'system_apps' : 'user_apps'])) continue;
                $package = $app['package'];
                if (strlen($package) <= 160) $options[$package] ??= $app['name'].' · '.$package;
            }
        }
        natcasesort($options);
        return $options;
    }

    public static function render(string $id): string
    {
        $device = DB::table('sfs_devices')->where('id', $id)->where('status', 'active')->first(['id','name']);
        abort_unless($device, 404);
        $row = self::row($id);
        $global = RuleManager::read()['enhanced'] ?? [];
        $stamp = self::stamp($row, $global);
        $custom = !empty($row->settings);
        $settings = ($custom ? json_decode($row->settings,true) : $global) + ['user_apps'=>true,'packages'=>[]];
        $apps = empty($row->inventory) ? [] : json_decode(Crypt::decryptString($row->inventory), true, 16, JSON_THROW_ON_ERROR);
        $synced = $row->synced_at ?? null;
        return view('sfs::device-apps', compact('device','stamp','custom','settings','apps','synced'))->render();
    }

    public static function save(array $input, int $actor): void
    {
        $a = Hub::validate($input, ['id'=>'required|uuid','stamp'=>'required|string','mode'=>'required|in:global,custom']);
        DB::transaction(function () use ($input, $actor, $a) {
            $id = $a['id'];
            abort_unless(DB::table('sfs_devices')->where('id',$id)->where('status','active')->lockForUpdate()->first(),404);
            $row = self::row($id);
            $global = RuleManager::read(true)['enhanced'] ?? [];
            abort_unless(hash_equals(self::stamp($row, $global), $a['stamp']),409);
            $revision = (int) ($row->revision ?? 0);
            $settings = null;
            if ($a['mode'] === 'custom') {
                $fields = ['revision'=>$revision,'packages'=>$input['packages'] ?? ''];
                foreach (['user_apps','system_apps','sync','preload','dismiss'] as $key) {
                    $fields[$key] = $input[$key] ?? false;
                }
                $settings = json_encode(EnhancedSettings::parse($fields), JSON_THROW_ON_ERROR);
            }
            DB::table('sfs_device_apps')->updateOrInsert(['device_id'=>$id], ['settings'=>$settings, 'revision'=>$revision+1]);
            Hub::audit('apps.'.$a['mode'], $id, 'admin:'.$actor);
        }, 3);
    }
}
