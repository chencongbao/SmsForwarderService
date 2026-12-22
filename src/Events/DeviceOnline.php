<?php

namespace Chencongbao\SmsForwarderService\Events;

final class DeviceOnline
{
    public function __construct(public string $deviceId) {}
}
