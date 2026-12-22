<?php

namespace Chencongbao\SmsForwarderService\Events;

final class SmsReceived
{
    public function __construct(public string $deviceId, public string $messageId, public array $payload) {}
}
