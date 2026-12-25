<?php

namespace Chencongbao\SmsForwarderService\Events;

// A reported receipt is not authorization to credit an order.
final class FoneBizReceiptReceived
{
    public function __construct(public readonly string $deviceId, public readonly array $receipt) {}
}
