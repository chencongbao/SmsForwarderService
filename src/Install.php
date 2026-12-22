<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class Install extends Command
{
    protected $signature = 'sms-forwarder:install {--force}';

    protected $description = '安装短信转发服务的独立表和配置';

    public const PAGES = ['devices' => '设备管理', 'sims' => 'SIM 卡管理', 'sms' => '短信记录', 'notification' => '通知记录', 'rules' => '转发规则', 'config' => '设备配置', 'logs' => '通信日志', 'settings' => '系统设置'];

    public function handle(): int
    {
        if ($this->laravel->environment('production') && ! $this->option('force') && ! $this->confirm('在当前数据库安装短信转发服务？')) {
            return 1;
        }
        if ($this->call('vendor:publish', ['--tag' => 'sfs-config']) !== 0) {
            return 1;
        }
        if ($this->call('migrate', ['--path' => [realpath(__DIR__.'/../database/migrations')], '--realpath' => true, '--force' => true]) !== 0) {
            return 1;
        }
        return 0;
    }

    public static function helperNodes(int $parentId, int $rootId = 5100): array
    {
        $nodes = [['id' => $rootId, 'parent_id' => $parentId, 'title' => '短信转发管理', 'icon' => 'fa fa-comments-o', 'uri' => '']];
        foreach (self::PAGES as $key => $title) {
            $nodes[] = [
                'id' => $rootId + count($nodes),
                'parent_id' => $rootId,
                'title' => $title,
                'icon' => '',
                'uri' => 'sms-forwarder/'.$key,
            ];
        }

        return $nodes;
    }
}
