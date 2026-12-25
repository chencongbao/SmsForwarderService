<?php

namespace Chencongbao\SmsForwarderService;

use Chencongbao\SmsForwarderService\Handlers\FoneBizHandler;

final class MessageDispatcher
{
    // Only explicitly registered handlers may consume a device event.
    private const HANDLERS = ['fonebiz' => FoneBizHandler::class];

    public static function dispatch(object $device, array $policy, array $data): array
    {
        // Normalize the wire envelope once. Existing receipts and listeners keep their internal schema.
        $keys = ['type','message_id','received_at','revision','content'];
        abort_if(array_diff_key($data,array_flip($keys)) || !is_array($data['content'] ?? null),422);
        $content = $data['content'];
        unset($data['content']);
        $slot = match ($data['type'] ?? null) {
            'sms' => Handlers\SmsMessageHandler::slot($content),
            'notification' => Handlers\NotificationMessageHandler::slot($content),
            default => abort(422),
        };
        $name = $content['business'] ?? null;
        abort_unless(is_string($name) && isset(self::HANDLERS[$name]), 422);
        $data['business'] = $name;
        $data['source'] = $content['source'] ?? null;
        $data['slot'] = $slot;
        $data['fields'] = array_diff_key($content, array_flip(['business','source','slot']));
        return app(self::HANDLERS[$name])->handle($device, $policy, $data);
    }

    public static function subscriptions(object $device, array $policy): array
    {
        $profile = DeviceProfile::read($device);
        $entries = [];
        foreach (self::HANDLERS as $name => $class) {
            foreach (app($class)->subscriptions($profile,$policy['general'] ?? []) as $entry) {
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
