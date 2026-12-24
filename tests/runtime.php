<?php
use Chencongbao\SmsForwarderService\DeviceStatus;

$runtime = ['sms'=>true,'phone'=>false,'numbers'=>null,'listener'=>true,'connected'=>false,
    'posting'=>true,'battery'=>false,'service'=>true,'revision'=>2,'accepted'=>2,
    'queue'=>3,'sms_state'=>'ready','app_state'=>'disconnected'];
check(str_contains(DeviceStatus::render($id),'尚未收到手机状态'), 'empty runtime');
check(callApi('runtime',$runtime,bad:true)->status()===401, 'runtime signed');
check(callApi('runtime',$runtime+['content'=>'test'])->status()===422, 'no extra data');
check(callApi('runtime',['queue'=>-1]+$runtime)->status()===422, 'invalid queue');
check(callApi('runtime',$runtime)->status()===200, 'runtime accepted');
$html = DeviceStatus::render($id);
check(str_contains($html,'监听未连接') && str_contains($html,'3 条') && str_contains($html,'不适用'), 'runtime rendered');
check($config->runtime_status === true, 'runtime advertised by heartbeat');
check(callApi('runtime',['sms_state'=>'unknown']+$runtime)->status()===422, 'invalid readiness');
check(callApi('runtime',['service'=>false]+$runtime)->status()===200 &&
    str_contains(DeviceStatus::render($id),'未运行'), 'runtime updated');
