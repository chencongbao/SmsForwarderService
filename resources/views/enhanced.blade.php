@php($g = ($policy['enhanced'] ?? []) + ['revision'=>0,'user_apps'=>true,'packages'=>[]])
<section id="sf-enhanced"><h3>增强功能</h3>
<input type="hidden" name="enhanced_revision" value="{{ $g['revision'] }}">
@foreach([
 'preload'=>['启动时异步获取已安装 App 列表','按所选类型在手机本地加载应用名称和包名，不上传应用列表。'],
 'sync'=>['允许同步应用列表','机主首次授权后，随设备信息同步应用名称、包名和类型。扩大范围需再次授权。'],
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
