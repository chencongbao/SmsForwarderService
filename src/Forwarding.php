<?php

namespace Chencongbao\SmsForwarderService;

final class Forwarding
{
    public static function heartbeat(object $device, array $client, array $policy): array
    {
        $supported = ($client['managed_version'] ?? null) === 8;
        $enabled = $supported && $device->enabled && !empty($device->installation_hash)
            && $device->approval === 'approved';
        $general = array_intersect_key($policy['general'] ?? [], array_flip([
            'sms','notification','retries','timeout','notice',
        ]));
        $config = [
            'status'=>'active','enabled'=>$enabled,'revision'=>(int)$device->revision,
            'device_name'=>$device->name,'heartbeat_seconds'=>Presence::INTERVAL,'pulse'=>true,
            'rules'=>$enabled ? MessageDispatcher::subscriptions($device,$policy) : [],
            'policy'=>['protocol'=>'forwarder-v1','global_revision'=>$policy['global_revision'] ?? 0,
                'general'=>$general + ['sms'=>false,'notification'=>false],
                'retries'=>$general['retries'] ?? 3],
        ];
        if ($enabled) $config['receipt_scope'] = ['mode'=>'sources'];
        if (!$supported) $config['upgrade_required'] = true;
        $enhanced = EnhancedSettings::forClient($policy['enhanced'] ?? [], $client['enhanced_support'] ?? []);
        if ($enhanced && $enabled) $config['policy']['enhanced'] = $enhanced;
        return $config;
    }
}
