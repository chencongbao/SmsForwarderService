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
        $cut = now()->subSeconds(Presence::OFFLINE);
        $offline = DB::table('sfs_devices')->where('online', true)->where('last_seen', '<=', $cut);
        foreach ((clone $offline)->pluck('id') as $id) {
            $changed = DB::transaction(function () use ($offline, $id) {
                if (!(clone $offline)->where('id', $id)->update(['online' => false])) return false;
                Hub::audit('offline', $id, 'system');
                return true;
            }, 3);
            if ($changed) {
                Hub::notify(new Events\DeviceOffline($id));
            }
        }
        DB::table('sfs_nonces')->where('created_at', '<', now()->subMinutes(11))->delete();
        DB::table('sfs_tokens')->where('expires_at', '<', now())->delete();
        DB::table('sfs_devices')->where('status', 'pending')->where('created_at', '<', now()->subDay())->delete();
        foreach (['messages', 'logs', 'diagnostics', 'run_logs'] as $table) {
            DB::table('sfs_'.$table)->where('created_at', '<', now()->subDays(max(1, config('sms-forwarder.retention_days'))))->delete();
        }

        return 0;
    }
}
