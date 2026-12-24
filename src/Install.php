<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Console\Command;

class Install extends Command
{
    protected $signature = 'sms-forwarder:install {--force}';

    protected $description = '安装短信转发服务的独立表和配置';

    public const PAGES = ['devices' => '设备管理', 'sims' => 'SIM 卡管理', 'sms' => '短信记录', 'notification' => '通知记录', 'rules' => '转发规则', 'config' => '设备配置', 'logs' => '通信日志', 'settings' => '系统设置', 'channels' => '发送通道', 'general'=>'通用设置','enhanced'=>'增强功能','versions'=>'版本管理'];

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
        $nodes = [['id' => $rootId, 'parent_id' => $parentId, 'title' => '转发器管理', 'icon' => 'fa fa-comments-o', 'uri' => '']];
        foreach (['devices'=>1,'rules'=>5,'channels'=>9,'general'=>10,'versions'=>12] as $key=>$offset) {
            $title = self::PAGES[$key];
            $nodes[] = [
                'id' => $rootId + $offset,
                'parent_id' => $rootId,
                'title' => $title,
                'icon' => '',
                'uri' => 'sms-forwarder/'.$key,
            ];
        }

        return $nodes;
    }
}
