<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class RuleManager
{
    public static function read(bool $lock = false): array
    {
        $q = DB::table('sms_forwarding_config')->where('id', 1);
        $row = ($lock ? $q->lockForUpdate() : $q)->first();
        abort_unless($row, 503, '全局转发配置未初始化');

        $policy = ['global_revision' => (int) $row->revision] + json_decode($row->settings, true, 512, JSON_THROW_ON_ERROR);
        // Older phones still interpret these fields. Send a neutral schedule for stored rules.
        if (isset($policy['general'])) {
            unset($policy['general']['start'], $policy['general']['end'], $policy['general']['quiet_log']);
        }
        foreach ($policy['forward'] ?? [] as $type => $rules) {
            foreach ($rules as $index => $rule) {
                $policy['forward'][$type][$index] = ['start'=>'00:00', 'end'=>'00:00', 'days'=>[]] + $rule;
            }
        }
        foreach ($policy['channels'] ?? [] as $index=>$channel) {
            if ($channel['provider']==='webhook' && !PhoneChannel::signedWebhook($channel)) {
                $policy['channels'][$index] = ['enabled'=>false,'target'=>'旧通道已停用，请编辑并重新填写地址',
                    'defaults'=>[], 'configured'=>[], 'options'=>[]] + $channel;
            }
        }
        return $policy;
    }

    // SmsForwarderService checks exact sources per device. Its rows are a projection,
    // never the editing surface. Newly activated phones receive them on first sync.
    public static function projectSources(string $device, array $groups): void
    {
        foreach ($groups as $type => $sources) {
            $q = DB::table('sfs_rules')->where('device_id', $device)->where('type', $type);
            $existing = (clone $q)->pluck('source')->all();
            sort($existing, SORT_STRING);
            sort($sources, SORT_STRING);
            if ($existing === $sources) {
                continue;
            }
            $q->delete();
            foreach ($sources as $source) {
                DB::table('sfs_rules')->insert(['device_id' => $device, 'type' => $type, 'source' => $source]);
            }
        }
    }

    public static function withSources(array $groups, string $type, ?string $raw): array
    {
        abort_unless(in_array($type, ['sms', 'notification'], true), 422);
        $sources = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $raw ?? '')), 'strlen')));
        foreach ($sources as $source) {
            if (mb_strlen($source) > 160 || str_contains($source, '*')) {
                throw ValidationException::withMessages(['sources' => '每行一个精确来源，最多 160 个字符，不支持 *']);
            }
        }
        $groups[$type] = $sources;
        if (array_sum(array_map('count', $groups)) > 50) {
            throw ValidationException::withMessages(['sources' => '全局最多 50 个精确来源']);
        }
        return $groups;
    }

    public static function save(array $data, int $actor): array
    {
        $a = Validator::make($data, [
            'device_id' => 'prohibited', 'revision' => 'required|integer|min:1',
            'type' => ['required', Rule::in(array_keys(ForwardRule::TYPES))],
            'action' => 'required|in:general,save,delete,toggle,up,down,reset,sources,copy,channel_save,channel_toggle,channel_delete',
            'id' => 'nullable|uuid', 'sources' => 'nullable|string|max:8200',
        ])->validate();
        $action = $a['action'];
        $type = $a['type'];
        $item = $action === 'save' ? ForwardRule::parse($data) : null;

        return DB::transaction(function () use ($actor, $a, $type, $action, $item, $data) {
            $policy = self::read(true);
            abort_unless($policy['global_revision'] === (int) $a['revision'], 409, '全局配置已改变，请刷新后重试');
            $revision = $policy['global_revision'] + 1;
            unset($policy['global_revision']);
            $rules = $policy['forward'][$type] ?? [];
            $id = $a['id'] ?? null;
            $index = array_search($id, array_column($rules, 'id'), true);
            $syncSources = $action === 'sources' || ($action === 'save' && array_key_exists('sources', $data));
            if ($syncSources) {
                $policy['sources'] = self::withSources($policy['sources'] ?? [], $type, $a['sources'] ?? null);
            }
            if ($action === 'general') {
                $general = GeneralSettings::parse($data);
                $added = array_diff($general['notification_sources'], $policy['general']['notification_sources'] ?? []);
                if ($added && array_diff($added, array_keys(DeviceApps::notificationOptions($policy['enhanced'] ?? [])))) {
                    throw ValidationException::withMessages(['notification_sources'=>'请从已同步的应用列表中勾选，或刷新页面后重试']);
                }
                if (array_key_exists('enhanced', $data)) {
                    abort_unless(is_array($data['enhanced']), 422);
                    $enhanced = EnhancedSettings::parse($data['enhanced']);
                    $current = $policy['enhanced']['revision'] ?? 0;
                    abort_unless($current === $enhanced['revision'] - 1, 409);
                    if ($general === ($policy['general'] ?? null)) {
                        $saved = EnhancedSettings::save($data['enhanced'], $actor);
                        return ['revision'=>$revision-1, 'enhanced_revision'=>$saved['revision']];
                    }
                    $policy['enhanced'] = $enhanced;
                }
                $policy['general'] = $general;
                $policy['zone'] ??= config('app.timezone', 'UTC');
            } elseif ($action !== 'sources') {
                if (str_starts_with($action, 'channel_')) {
                    $channels = $policy['channels'] ?? [];
                    $pos = array_search($id, array_column($channels, 'id'), true);
                    if ($id || $action !== 'channel_save') {
                        abort_if($pos === false, 409, '通道不存在');
                    }
                    if ($action === 'channel_delete') {
                        foreach ($policy['forward'] ?? [] as $group) {
                            foreach ($group as $r) {
                                if (in_array($id, $r['channels'], true)) {
                                    throw ValidationException::withMessages(['id' => '请先解除规则引用']);
                                }
                            }
                        }
                        array_splice($channels, $pos, 1);
                    } elseif ($action === 'channel_toggle') {
                        if ($channels[$pos]['provider']==='webhook' && !PhoneChannel::signedWebhook($channels[$pos])) {
                            throw ValidationException::withMessages(['channel'=>'请先编辑并保存签名 Webhook 地址']);
                        }
                        $channels[$pos]['enabled'] = ! $channels[$pos]['enabled'];
                    } else {
                        $channel = ForwardChannel::parse($data, $id ? $channels[$pos] : null);
                        if (($channel['execution'] ?? '') === 'phone' && $id) {
                            foreach ($policy['forward'] ?? [] as $group) {
                                foreach ($group as $rule) {
                                    if (count($rule['channels'])>1 && in_array($id,$rule['channels'],true)) {
                                        throw ValidationException::withMessages(['channels'=>'请先把手机确认通道单独设置为一条规则']);
                                    }
                                }
                            }
                        }
                        $channels[$id ? $pos : count($channels)] = ['id' => $id ?: (string) Str::uuid()] + $channel;
                    }
                    abort_if(count($channels) > 30, 422, '全局最多 30 个通道');
                    $policy['channels'] = array_values($channels);
                } elseif ($action === 'reset') {
                    unset($policy['forward'][$type]);
                } else {
                    if ($item && array_diff($item['channels'], array_merge(['local', 'archive'], array_column($policy['channels'] ?? [], 'id')))) {
                        throw ValidationException::withMessages(['channels' => '通道不存在，请刷新重试']);
                    }
                    if ($action === 'save' && ! $id) {
                        $rules[] = ['id' => (string) Str::uuid()] + $item;
                    } else {
                        abort_if($index === false, 409, '规则不存在');
                        switch ($action) {
                            case 'save': $rules[$index] = ['id' => $id] + $item;
                                break;
                            case 'toggle': $rules[$index]['enabled'] = ! $rules[$index]['enabled'];
                                break;
                            case 'delete': array_splice($rules, $index, 1);
                                break;
                            case 'copy':
                                $rules[] = ['id' => (string) Str::uuid(), 'enabled' => false, 'name' => mb_substr($rules[$index]['name'], 0, 60).' 副本'] + $rules[$index];
                                break;
                            default:
                                $to = $index + ($action === 'up' ? -1 : 1);
                                abort_unless(isset($rules[$to]), 422);
                                [$rules[$index],$rules[$to]] = [$rules[$to], $rules[$index]];
                        }
                    }
                    if (count($rules) > 30) {
                        throw ValidationException::withMessages(['rules' => '每类最多 30 条规则']);
                    }
                    $policy['forward'][$type] = $rules;
                }
                foreach ($policy['forward'] ?? [] as $group) {
                    foreach ($group as $r) {
                        if (count($r['channels']) > 1 && ForwardChannel::local($policy, $r)) {
                            throw ValidationException::withMessages(['channels' => '手机确认通道只能单独使用']);
                        }
                    }
                }
                if (empty($policy['forward'])) {
                    unset($policy['forward']);
                    if (!isset($policy['general'])) unset($policy['zone']);
                } else {
                    $policy['zone'] ??= config('app.timezone', 'UTC');
                }
            }
            if (($item['preset'] ?? '') === 'kbl_receipt' && $item['enabled'] &&
                !DB::table('sfs_devices')->where('id',$item['receipt_device'])->where('status','active')->where('approval','approved')->exists()) {
                throw ValidationException::withMessages(['receipt_device'=>'请选择已授权的收款设备']);
            }
            $bound = [];
            foreach ($policy['forward']['sms'] ?? [] as $r) {
                if (!$r['enabled'] || ($r['preset'] ?? '') !== 'kbl_receipt') continue;
                $channel = array_column($policy['channels'] ?? [], null, 'id')[$r['channels'][0]] ?? [];
                if (($channel['execution'] ?? '') !== 'phone' || !in_array($channel['provider'], ['telegram','webhook'], true))
                    throw ValidationException::withMessages(['channels'=>'收款回传仅支持手机 Telegram 或签名 Webhook']);
                if (!in_array($r['receipt_source'], $policy['sources']['sms'] ?? [], true))
                    throw ValidationException::withMessages(['sources'=>'请将收款来源加入短信来源列表，移除前先停用对应规则']);
                if (isset($bound[$r['receipt_device']]))
                    throw ValidationException::withMessages(['rules'=>'同一设备仅能启用一条收款回传规则']);
                $bound[$r['receipt_device']] = true;
            }
            $json = json_encode($policy, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            abort_if(strlen(json_encode($policy, JSON_THROW_ON_ERROR)) > 50000, 422, '配置过大，请精简后再保存');
            DB::table('sms_forwarding_config')->where('id', 1)->update(['settings' => $json, 'revision' => $revision, 'admin_id' => $actor, 'updated_at' => now()]);
            // Call filters operate locally and do not change SMS/notification authorizations.
            if ($action === 'general' || $type !== 'call' || str_starts_with($action, 'channel_')) {
                $devices = DB::table('sfs_devices')->where('status', 'active');
                if ($syncSources) {
                    foreach ((clone $devices)->orderBy('id')->lockForUpdate()->pluck('id') as $device) {
                        self::projectSources($device, [$type => $policy['sources'][$type]]);
                    }
                }
                $devices->update(['revision' => DB::raw('revision + 1'), 'accepted' => 0, 'updated_at' => now()]);
            }
            Hub::audit('global.'.$type.'.'.$action.'.v'.$revision, null, $actor ? 'admin:'.$actor : 'system');

            return ['revision' => $revision] + (isset($enhanced) ? ['enhanced_revision'=>$enhanced['revision']] : []);
        }, 3);
    }
}
