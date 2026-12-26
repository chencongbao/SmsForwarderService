<?php

namespace Chencongbao\SmsForwarderService\Handlers;

final class SmsMessageHandler
{
    public static function slot(array $content): int
    {
        $slot = $content['slot'] ?? -1;
        abort_unless(is_int($slot) && $slot >= -1, 422);
        return $slot;
    }
}
