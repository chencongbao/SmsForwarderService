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
        return app(self::HANDLERS[$name])->handle($device, $policy, $data);
    }

    public static function subscriptions(object $device, array $policy): array
    {
        $profile = DeviceProfile::read($device);
        $entries = [];
        foreach (self::HANDLERS as $name => $class) {
            foreach (app($class)->subscriptions($profile) as $entry) {
                if ($policy['general'][$entry['type']] ?? true) {
                    $entries[] = ['business'=>$name] + $entry;
                }
            }
        }
        return $entries;
    }
}
