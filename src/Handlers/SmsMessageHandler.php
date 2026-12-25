<?php

namespace Chencongbao\SmsForwarderService\Handlers;

final class SmsMessageHandler
{
    public static function slot(array $content): int
    {
        $slot = $content['slot'] ?? null;
        abort_unless(in_array($slot, [0,1], true), 422);
        return $slot;
    }
}
