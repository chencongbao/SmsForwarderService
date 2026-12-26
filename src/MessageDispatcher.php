<?php

namespace Chencongbao\SmsForwarderService;

use Chencongbao\SmsForwarderService\Handlers\FoneBizHandler;

final class MessageDispatcher
{
    // Only explicitly registered handlers may consume a device event.
    private const HANDLERS = ['fonebiz' => FoneBizHandler::class];

    public static function dispatch(object $device, array $policy, array $data): array
    {
        $name = $data['business'] ?? null;
        abort_unless(is_string($name) && isset(self::HANDLERS[$name]), 422);
        $data['slot'] = match ($data['type'] ?? null) {
            'sms' => Handlers\SmsMessageHandler::slot($data),
            'notification' => Handlers\NotificationMessageHandler::slot($data),
            default => abort(422),
        };
        return app(self::HANDLERS[$name])->handle($device, $policy, $data);
    }

    public static function subscriptions(object $device, array $policy): array
    {
        $entries = [];
        foreach (self::HANDLERS as $name => $class) {
            foreach (app($class)->subscriptions($policy['general'] ?? []) as $entry) {
                $type = $entry['type'];
                $allowed = $policy['general'][$type.'_sources'] ?? [];
                if (!empty($policy['general'][$type]) && is_array($allowed)
                    && GeneralSettings::validSource($type,$entry['source'])
                    && in_array($entry['source'],$allowed,true)) {
                    $entries[] = ['business'=>$name] + $entry;
                }
            }
        }
        return $entries;
    }
}
