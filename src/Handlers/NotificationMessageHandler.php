<?php

namespace Chencongbao\SmsForwarderService\Handlers;

final class NotificationMessageHandler
{
    public static function slot(array $content): int
    {
        abort_if(array_key_exists('slot', $content), 422);
        return -1;
    }
}
