<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class Maintain extends Command
{
    protected $signature = 'sms-forwarder:maintain';

    protected $description = '检查设备离线及清理到期的短信转发数据';

    public function handle(): int
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('sfs_devices')) {
            return 0;
        }
        $cut = now()->subMinutes(max(1, config('sms-forwarder.offline_minutes')));
        $offline = DB::table('sfs_devices')->where('online', true)->where('last_seen', '<', $cut);
        foreach ((clone $offline)->pluck('id') as $id) {
            if ((clone $offline)->where('id', $id)->update(['online' => false])) {
                Hub::audit('offline', $id, 'system');
                Hub::notify(new Events\DeviceOffline($id));
            }
        }
        DB::table('sfs_nonces')->where('created_at', '<', now()->subMinutes(11))->delete();
        DB::table('sfs_tokens')->where('expires_at', '<', now())->delete();
        DB::table('sfs_devices')->where('status', 'pending')->where('created_at', '<', now()->subDay())->delete();
        foreach (['messages', 'logs'] as $table) {
            DB::table('sfs_'.$table)->where('created_at', '<', now()->subDays(max(1, config('sms-forwarder.retention_days'))))->delete();
        }

        return 0;
    }
}
