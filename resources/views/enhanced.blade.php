@php($g = ($policy['enhanced'] ?? []) + ['revision'=>0,'user_apps'=>true,'packages'=>[]])
<section id="sf-enhanced"><h3>增强功能</h3>
<input type="hidden" name="enhanced_revision" value="{{ $g['revision'] }}">
<p>全局设置仅下发给报告支持的设备。蓝牙、定位、短信指令和清除通知需在手机上操作。保存配置不会自动执行这些操作。</p>
@foreach([
 'bluetooth'=>['发现蓝牙设备服务','机主确认并授权后在前台扫描，最多 30 秒，仅在手机显示设备数量。'],
 'gps'=>['GPS 定位服务','机主确认并授权后单次定位，坐标只在手机显示。'],
 'sms_command'=>['短信指令','仅在短信日志详情识别 smsf#wifi#on 和 smsf#wifi#off，机主可打开系统 Wi-Fi 设置。'],
 'proximity'=>['靠近听筒关屏','遮住距离传感器时熄屏，移开后亮屏。仅适用于支持的设备。'],
 'preload'=>['启动时异步获取已安装 App 列表','按所选类型在手机本地加载应用名称和包名，不上传应用列表。'],
 'dismiss'=>['额外消除应用通知','仅匹配下方包名的普通应用。机主核对后清除当前可移除的通知，不自动清除新通知。']
] as $key=>$item)
<label class="line"><span>{{ $item[0] }}<small>{{ $item[1] }}</small></span>
<input type="checkbox" role="switch" name="{{ $key }}" @checked(!empty($g[$key]))></label>
@if($key==='preload')
<div class="choices">应用类型
@foreach(['user_apps'=>'用户应用','system_apps'=>'系统应用'] as $field=>$label)
<label><input type="checkbox" name="{{ $field }}" @checked(!empty($g[$field]))> {{ $label }}</label>
@endforeach
</div>
@endif
@endforeach
<label for="sf-packages">应用包名</label>
<textarea id="sf-packages" class="form-control" rows="4" name="packages" maxlength="4096" placeholder="每行一个包名，最多 50 个">{{ implode(chr(10),$g['packages']) }}</textarea>
</section>
