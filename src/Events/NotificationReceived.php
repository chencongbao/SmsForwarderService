<?php

namespace Chencongbao\SmsForwarderService\Events;

final class NotificationReceived
{
    public function __construct(public string $deviceId, public string $messageId, public array $payload) {}
}
