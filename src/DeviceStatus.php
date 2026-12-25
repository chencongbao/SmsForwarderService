<?php

namespace Chencongbao\SmsForwarderService;

use Illuminate\Support\Facades\DB;

final class DeviceStatus
{
    private const STATES = [
        'off'=>'已关闭', 'no_rule'=>'未绑定业务来源', 'pending'=>'待手机确认',
        'denied'=>'未授权', 'disconnected'=>'监听未连接', 'ready'=>'已就绪',
    ];

    public static function receive(string $id, array $data): void
    {
        abort_unless(count($data) === 13 && array_key_exists('numbers', $data)
            && ($data['numbers'] === null || is_bool($data['numbers'])), 422);
        foreach (['sms','phone','listener','connected','posting','battery','service'] as $key) {
            abort_unless(is_bool($data[$key] ?? null), 422);
        }
        foreach (['queue','revision','accepted'] as $key) {
            abort_unless(is_int($data[$key] ?? null) && $data[$key] >= 0 && $data[$key] <= 2147483647, 422);
        }
        foreach (['sms_state','app_state'] as $key) {
            abort_unless(is_string($data[$key] ?? null) && isset(self::STATES[$data[$key]]), 422);
        }
        DB::table('sfs_devices')->where('id', $id)->update([
            'runtime_status'=>json_encode($data, JSON_THROW_ON_ERROR), 'runtime_at'=>now(),
        ]);
    }

    public static function render(string $id): string
    {
        $device = DB::table('sfs_devices')->where('id', $id)->first();
        abort_unless($device, 404);
        $device->signed_out = !$device->secret && $device->installation_hash;
        $presence = Presence::label($device);
        $data = json_decode($device->runtime_status ?? 'null', true);
        $groups = [];
        if ($data) {
            $permissions = [];
            foreach (['sms'=>'接收短信','phone'=>'电话状态','numbers'=>'读取本机号码',
                'listener'=>'通知使用权','posting'=>'发送通知','battery'=>'忽略电池优化'] as $key=>$label) {
                $permissions[$label] = $data[$key] === null ? '不适用' : ($data[$key] ? '已开启' : '未开启');
            }
            $permissions['开机自启动'] = '需手动核对';
            $groups['手机权限'] = $permissions;
            $groups['运行状态'] = [
                '心跳服务'=>$data['service'] ? '运行中' : '未运行',
                '通知监听'=>$data['connected'] ? '已连接' : '未连接',
                '短信转发'=>self::STATES[$data['sms_state']],
                '应用通知转发'=>self::STATES[$data['app_state']],
                '手机配置版本'=>'v'.$data['revision'].($data['accepted'] && $data['accepted']===$data['revision'] ? ' · 已确认' : ' · 未确认'),
                '待发送'=>$data['queue'].' 条',
            ];
        }
        $events = DB::table('sfs_diagnostics')->where('device_id',$id)->orderByDesc('occurred_at')->orderByDesc('id');
        $success = (clone $events)->where('outcome','sent')->value('occurred_at');
        $failure = $events->whereIn('outcome',['failed','network','rejected','server','error'])->first();
        $groups['转发记录'] = [
            '最近成功'=>$success ?: '暂无记录',
            '最近失败'=>$failure ? $failure->occurred_at.' · '.ForwardDiagnostics::RESULTS[$failure->outcome] : '暂无记录',
        ];
        return view('sfs::device-status',compact('device','presence','groups'))->render();
    }
}
