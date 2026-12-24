<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Console\Command;

final class SyncVersions extends Command
{
    protected $signature = 'sms-forwarder:versions';
    protected $description = '同步 Android 公开正式版';

    public function handle(): int
    {
        Versions::scheduledSync();
        return self::SUCCESS;
    }
}
