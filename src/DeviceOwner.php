<?php

namespace Chencongbao\SmsForwarderService;

interface DeviceOwner
{
    public function lockName(int $id): ?string;

    public function active(int $id): bool;
}
