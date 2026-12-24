<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ForwardDiagnostics
{
    public const RESULTS = [
        'queued'=>'已加入发送队列', 'offline'=>'网络不可用，已排队',
        'unmatched'=>'未匹配转发规则', 'duplicate'=>'重复消息已过滤',
        'local'=>'仅本机记录', 'handoff'=>'等待手机确认',
        'sent'=>'转发成功', 'archived'=>'仅归档', 'received'=>'服务端已接收',
        'failed'=>'发送通道返回失败', 'network'=>'请求超时或网络异常',
        'rejected'=>'服务端拒绝请求', 'server'=>'服务端异常或限流',
        'cancelled'=>'权限或转发配置变化，已停止发送', 'error'=>'手机端处理异常',
    ];

    public static function receive(object $device, array $data): array
    {
        abort_unless($device->enabled && (int)$device->accepted > 0 &&
            (int)$device->accepted === (int)$device->revision, 403);
        $events = $data['events'] ?? null;
        abort_unless(count($data) === 1 && is_array($events) && array_is_list($events)
            && count($events) > 0 && count($events) <= 100, 422);
        $rows = [];
        $now = now();
        foreach ($events as $entry) {
            abort_unless(is_array($entry) && count($entry) === 4 &&
                is_string($entry['id'] ?? null) && Str::isUuid($entry['id']) &&
                is_int($entry['at'] ?? null) && $entry['at'] > 0 && $entry['at'] <= $now->timestamp + 300 &&
                in_array($entry['type'] ?? null, ['sms','notification'],true) &&
                is_string($entry['outcome'] ?? null) && isset(self::RESULTS[$entry['outcome']]), 422);
            $rows[] = ['device_id'=>$device->id, 'event_id'=>$entry['id'], 'type'=>$entry['type'],
                'outcome'=>$entry['outcome'], 'occurred_at'=>$now->copy()->setTimestamp($entry['at']), 'created_at'=>$now];
        }
        DB::table('sfs_diagnostics')->insertOrIgnore($rows);
        return ['accepted'=>count($rows)];
    }
}
