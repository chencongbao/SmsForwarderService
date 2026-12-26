<?php

namespace Chencongbao\SmsForwarderService\Events;

/** A validated, stored report. This is not proof of payment. */
final class MessageReceived
{
    public function __construct(
        public readonly string $deviceId,
        public readonly string $storageId,
        public readonly array $message
    ) {}
}
