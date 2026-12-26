<?php

namespace Chencongbao\SmsForwarderService;

use Chencongbao\SmsForwarderService\Handlers\MessageReceiver;

final class MessageDispatcher
{
    public static function dispatch(object $device, array $policy, array $data): array
    {
        $data['slot'] = match ($data['type'] ?? null) {
            'sms' => Handlers\SmsMessageHandler::slot($data),
            'notification' => Handlers\NotificationMessageHandler::slot($data),
            default => abort(422),
        };
        return app(MessageReceiver::class)->handle($device, $policy, $data);
    }

    public static function subscriptions(object $device, array $policy): array
    {
        $entries = [];
        foreach (app(MessageReceiver::class)->subscriptions($policy['general'] ?? []) as $entry) {
            $type = $entry['type'];
            $allowed = $policy['general'][$type.'_sources'] ?? [];
            if (!empty($policy['general'][$type]) && is_array($allowed)
                && GeneralSettings::validSource($type,$entry['source'])
                && in_array($entry['source'],$allowed,true)) {
                $entries[] = $entry;
            }
        }
        return $entries;
    }
}
