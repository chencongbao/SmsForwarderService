@php($g = ($policy['enhanced'] ?? []) + ['revision'=>0,'user_apps'=>true])
<section id="sf-enhanced"><h3>增强功能</h3>
<input type="hidden" name="enhanced_revision" value="{{ $g['revision'] }}">
@foreach([
 'preload'=>['启动时异步获取已安装 App 列表','按所选类型在手机本地加载应用名称和包名，不上传应用列表。'],
 'sync'=>['允许同步应用列表','机主首次授权后，随设备信息同步应用名称、包名和类型。扩大范围需再次授权。'],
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
</section>
