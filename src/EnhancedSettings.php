<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class EnhancedSettings
{
    public const FEATURES = ['preload','dismiss'];
    private const DISABLED = ['bluetooth','gps','sms_command','proximity'];

    public static function parse(array $input): array
    {
        $rules = ['sync'=>'sometimes|boolean', 'revision'=>'required|integer|min:0', 'packages'=>'nullable|string|max:4096'];
        foreach ([...self::FEATURES, 'user_apps', 'system_apps'] as $key) {
            $rules[$key] = 'required|boolean';
        }
        $data = Validator::make($input, $rules)->validate();
        $revision = (int) $data['revision'];
        $packages = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $data['packages'] ?? '')), 'strlen')));
        unset($data['revision'], $data['packages']);
        $data = array_map('boolval', $data);
        if (($data['preload'] || !empty($data['sync'])) && !$data['user_apps'] && !$data['system_apps']) {
            throw ValidationException::withMessages(['preload'=>'请至少选择一类应用']);
        }
        if (($data['dismiss'] && !$packages) || count($packages)>50) {
            throw ValidationException::withMessages(['packages'=>'开启通知清除时请填写包名，最多 50 个']);
        }
        foreach ($packages as $name) {
            if (strlen($name)>255 || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*(\.[a-zA-Z][a-zA-Z0-9_]*)+$/D', $name)) {
                throw ValidationException::withMessages(['packages'=>'请每行填写一个完整的应用包名']);
            }
        }
        return $data + ['packages'=>$packages, 'revision'=>$revision+1];
    }

    public static function save(array $input, int $actor): array
    {
        $settings = self::parse($input);
        $revision = $settings['revision'] - 1;
        return DB::transaction(function () use ($settings, $revision, $actor) {
            $policy = RuleManager::read(true);
            abort_unless(($policy['enhanced']['revision'] ?? 0) === $revision, 409);
            unset($policy['global_revision']);
            $policy['enhanced'] = $settings;
            $json = json_encode($policy, JSON_THROW_ON_ERROR);
            abort_if(strlen($json)>50000, 422, '全局配置过大');
            DB::table('sms_forwarding_config')->where('id', 1)->update(['settings'=>$json, 'admin_id'=>$actor, 'updated_at'=>now()]);
            Hub::audit('global.enhanced.v'.($revision+1), null, 'admin:'.$actor);
            return ['revision'=>$revision+1];
        });
    }

    public static function forClient(array $settings, mixed $supported): array
    {
        if (!$settings || !is_array($supported)) return [];
        // Explicitly turn off retired features on older clients.
        $out = array_fill_keys(array_intersect(self::DISABLED, $supported), false);
        foreach (self::FEATURES as $key) {
            if (!in_array($key, $supported, true)) continue;
            $out[$key] = $settings[$key];
            if ($key === 'preload') $out += array_intersect_key($settings, array_flip(['user_apps','system_apps']));
            if ($key === 'dismiss') $out['packages'] = $settings[$key] ? $settings['packages'] : [];
        }
        return $out ? $out + ['revision'=>$settings['revision']] : [];
    }
}
