<?php

namespace Chencongbao\SmsForwarderService\Events;

final class DeviceOffline
{
    public function __construct(public string $deviceId) {}
}
