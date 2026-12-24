<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\DB;

final class Forwarding
{
    private static function requiresGlobalSource(array $policy, string $type): bool
    {
        return isset($policy['forward'][$type]) && ($type !== 'sms' || isset($policy['sources']['sms']));
    }

    public static function matchMessage(object $device, array $policy, array $data): array
    {
        if (! is_array($data) || ! in_array($data['type'] ?? null, ['sms', 'notification'], true)
            || (isset($data['uid']) && ! is_int($data['uid'])) || ! is_string($data['source'] ?? null) || ! is_string($data['title'] ?? '') || ($data['revision'] ?? null) !== (int) $device->revision ||
            ! is_string($data['content'] ?? null) || mb_strlen($data['content']) > 8192 ||
            (self::requiresGlobalSource($policy, $data['type']) && ! in_array($data['source'], $policy['sources'][$data['type']] ?? [], true)) ||
            (! isset($policy['forward'][$data['type']]) && ! DevicePolicy::allows($policy, $data)) ||
            ! ($matched = ForwardRule::first($policy, $data)) || ForwardChannel::local($policy, $matched) ||
            (isset($matched['id']) && ($data['rule_id'] ?? null) !== $matched['id'])) {
            abort(403);
        }

        return $matched;
    }

    public static function heartbeat(object $device, array $client, array $policy, $rules): array
    {
        if (! empty($policy['sources'])) {
            RuleManager::projectSources($device->id, $policy['sources']);
            $rules = DB::table('sfs_rules')->where('device_id', $device->id)->get(['type', 'source']);
        }
        $rules = $rules->filter(static fn ($r) => ! self::requiresGlobalSource($policy, $r->type) || in_array($r->source, $policy['sources'][$r->type] ?? [], true))->values();
        $data = ['status' => 'active', 'enabled' => (bool) $device->enabled, 'revision' => (int) $device->revision, 'rules' => $rules];
        $data['device_name'] = $device->name;
        $data['heartbeat_seconds'] = Presence::INTERVAL;
        $data['pulse'] = true;
        $data['policy'] = array_intersect_key($policy, array_flip(['slot', 'sms_contains', 'notification_contains', 'retries', 'channel', 'forward', 'zone', 'global_revision', 'general']));
        $data['policy']['channels'] = ForwardChannel::summaries($policy);

        if (isset($policy['general'])) {
            $data['policy']['retries'] = $policy['general']['retries'];
        }
        $enhanced = EnhancedSettings::forClient($policy['enhanced'] ?? [], $client['enhanced_support'] ?? []);
        if ($enhanced && $data['enabled']) $data['policy']['enhanced'] = $enhanced;
        $needsOptions = false;
        $needsPhone = false;
        foreach ($data['policy']['channels'] as &$channel) {
            if (($channel['execution'] ?? '') === 'phone') {
                $needsPhone = true;
                continue;
            }
            $needsOptions = $needsOptions || ! empty($channel['options'])
                || ($channel['provider'] === 'sms' && (str_contains($channel['target'], ',') || str_contains($channel['target'], '{sender}')));
            $channel['options'] = (object) array_intersect_key($channel['options'] ?? [], array_flip(['sim', 'offline', 'encode']));
        }
        unset($channel);
        if (($needsPhone && ($client['managed_version'] ?? 0) < 5) || (isset($policy['general']) && ($client['managed_version'] ?? 0) < 4) || ($needsOptions && ($client['managed_version'] ?? 0) < 3) || (isset($policy['forward']['sms']) || isset($policy['forward']['notification'])) && ($client['managed_version'] ?? 0) < 2) {
            $data['enabled'] = false;
            $data['rules'] = [];
            $data['upgrade_required'] = true;
        }

        return $data;
    }
}
