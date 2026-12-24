<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RunLog
{
    public const LABELS = [
        'open'=>'App 启动', 'finish'=>'主界面退出', 'service_start'=>'后台服务启动',
        'task_removed'=>'从最近任务移除', 'service_stop'=>'后台服务停止',
        'pulse_failed'=>'手机心跳异常', 'pulse_ok'=>'手机心跳恢复',
        'sync_ok'=>'配置同步成功', 'sync_failed'=>'配置同步失败', 'crash'=>'App 崩溃',
        'permission'=>'权限变化', 'logout'=>'退出登录', 'owner.switched'=>'切换账号',
        'offline'=>'服务端心跳超时', 'recovered'=>'服务端恢复在线',
    ];
    private const REASONS = [
        'timeout'=>'请求超时', 'dns'=>'域名解析失败', 'tls'=>'安全连接失败',
        'io'=>'网络或读写异常', 'security'=>'权限受限', 'json'=>'数据格式异常', 'other'=>'其他异常',
    ];

    public static function system(string $id, string $kind, string $detail = ''): void
    {
        DB::table('sfs_run_logs')->insert(['device_id'=>$id,'event_id'=>(string)Str::uuid(),
            'kind'=>$kind,'detail'=>$detail,'occurred_at'=>now(),'created_at'=>now()]);
    }

    public static function permissions(object $device, array $data): void
    {
        $old = json_decode($device->runtime_status ?? 'null',true);
        if (!$old) return;
        foreach (['sms'=>'接收短信','phone'=>'电话状态','numbers'=>'读取本机号码','listener'=>'通知使用权',
            'posting'=>'发送通知','battery'=>'忽略电池优化'] as $key=>$label) {
            if (is_bool($old[$key] ?? null) && is_bool($data[$key]) && $old[$key] !== $data[$key]) {
                self::system($device->id,'permission',$label.($data[$key] ? ' · 已开启' : ' · 已关闭'));
            }
        }
    }

    private static function valid(string $kind, string $detail): bool
    {
        return match ($kind) {
            'open','finish','task_removed','service_start','service_stop','pulse_ok' => $detail === '',
            'sync_ok' => (bool)preg_match('/^[0-9]{1,10}$/D',$detail),
            'sync_failed','pulse_failed' => isset(self::REASONS[$detail]) || preg_match('/^http_[1-5][0-9]{2}$/D',$detail) === 1,
            'crash' => (bool)preg_match('/^[A-Za-z0-9_]{1,48}(@[A-Za-z0-9_.]{1,80}:[0-9]{1,6})?$/D',$detail),
            default => false,
        };
    }

    public static function receive(string $id, array $data): array
    {
        $events = $data['events'] ?? null;
        abort_unless(count($data) === 1 && is_array($events) && array_is_list($events)
            && count($events) >= 1 && count($events) <= 100,422);
        $rows = [];
        $now = now();
        foreach ($events as $e) {
            abort_unless(is_array($e) && count($e) === 4 && is_string($e['id'] ?? null) && Str::isUuid($e['id'])
                && is_int($e['at'] ?? null) && $e['at'] >= 1 && $e['at'] <= $now->timestamp + 300
                && is_string($e['kind'] ?? null) && is_string($e['detail'] ?? null)
                && self::valid($e['kind'],$e['detail']),422);
            $rows[] = ['device_id'=>$id,'event_id'=>$e['id'],'kind'=>$e['kind'],'detail'=>$e['detail'],
                'occurred_at'=>$now->copy()->setTimestamp($e['at']),'created_at'=>$now];
        }
        DB::table('sfs_run_logs')->insertOrIgnore($rows);
        return ['accepted'=>count($rows)];
    }

    public static function describe(object $row): string
    {
        return match ($row->kind) {
            'sync_ok'=>'规则版本 v'.$row->detail,
            'sync_failed','pulse_failed'=>self::REASONS[$row->detail] ?? str_replace('http_', 'HTTP ', $row->detail),
            default=>$row->detail ?: '—',
        };
    }
}
