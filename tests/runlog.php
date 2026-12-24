<?php
use Chencongbao\SmsForwarderService\DeviceOverview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

check($config->run_log === true,'log support');
$runBatch = ['events'=>[]];
foreach (['open'=>'','service_start'=>'','task_removed'=>'','service_stop'=>'','finish'=>'',
    'pulse_failed'=>'timeout','pulse_ok'=>'','sync_ok'=>'4','sync_failed'=>'http_503',
    'crash'=>'IllegalStateException@hub.Test:42'] as $kind=>$code) {
    $runBatch['events'][] = ['id'=>(string)Str::uuid(),'kind'=>$kind,'detail'=>$code,'at'=>time()];
}
check(callApi('runlog',$runBatch,bad:true)->status()===401,'reject unsigned events');
check(callApi('runlog',$runBatch)->getData()->accepted===10,'accept run events');
check(callApi('runlog',$runBatch)->status()===200 && DB::table('sfs_run_logs')->where('device_id',$id)->count()===10,'deduplicate, no initial permission event');
foreach ([['kind'=>'logout'],['detail'=>'raw text'],['extra'=>'text']] as $invalid) {
    check(callApi('runlog',['events'=>[$invalid+$runBatch['events'][0]]])->status()===422,'reject invalid run log');
}
check(callApi('runtime',['phone'=>true]+$runtime)->status()===200,'permission changed');
$runHtml = DeviceOverview::render(Request::create('/devices','GET',['device'=>$id,'type'=>'runlog']));
foreach (['电话状态 · 已开启','HTTP 503','App 启动','IllegalStateException@hub.Test:42','手机心跳恢复'] as $expected) {
    check(str_contains($runHtml,$expected),'run view '.$expected);
}
