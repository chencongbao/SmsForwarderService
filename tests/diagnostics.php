<?php

use Chencongbao\SmsForwarderService\DeviceOverview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$eventsBatch = ['events'=>[]];
foreach (['offline','network','sent','unmatched','duplicate','failed','archived'] as $outcome) {
    $eventsBatch['events'][] = ['id'=>(string) Str::uuid(), 'at'=>time(), 'type'=>'sms', 'outcome'=>$outcome];
}
check(callApi('diagnostics',$eventsBatch,bad:true)->status() === 401, 'reject invalid diagnostic signature');
foreach ([['content'=>'sensitive'],['source'=>'number'],['type'=>'call'],['outcome'=>'raw error']] as $invalid) {
    $badBatch = $eventsBatch;
    $badBatch['events'][1] = $invalid + $badBatch['events'][1];
    check(callApi('diagnostics',$badBatch)->status() === 422, 'reject non-diagnostic fields or types');
}
check(!DB::table('sfs_diagnostics')->exists(), 'invalid batches are atomic');
check(callApi('diagnostics',$eventsBatch)->getData()->accepted === 7 && callApi('diagnostics',$eventsBatch)->status() === 200 &&
    DB::table('sfs_diagnostics')->where('device_id',$id)->count() === 7, 'diagnostic replay is idempotent');
$html = DeviceOverview::render(Request::create('/devices','GET',['device'=>$id,'type'=>'diagnostics']));
check(str_contains($html,'未匹配转发规则') && str_contains($html,'重复消息已过滤') && str_contains($html,'转发成功') &&
    str_contains($html,'发送通道返回失败') && str_contains($html,'请求超时或网络异常'), 'diagnostic detail view');
