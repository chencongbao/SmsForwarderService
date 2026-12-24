<form method="post" action="{{ admin_url('sms-forwarder/devices') }}" data-apps>
@csrf
<input type="hidden" name="action" value="apps">
<input type="hidden" name="id" value="{{ $device->id }}">
<input type="hidden" name="stamp" value="{{ $stamp }}">
<strong>{{ $device->name }}</strong>
<div class="my-2">
<label class="mr-2"><input type="radio" name="mode" value="global" @checked(!$custom)> 跟随全局</label>
<label><input type="radio" name="mode" value="custom" @checked($custom)> 单独设置</label>
<div class="text-muted" data-default-note>保存后使用全局配置，移除此设备的单独设置。</div>
</div>
<fieldset data-options @disabled(!$custom)>
@foreach(['sync'=>'允许同步应用列表','preload'=>'启动时本地预加载','user_apps'=>'用户应用','system_apps'=>'系统应用','dismiss'=>'额外消除应用通知'] as $key=>$title)
<label class="mr-2"><input type="checkbox" name="{{ $key }}" value="1" @checked(!empty($settings[$key]))> {{ $title }}</label>
@endforeach
<p class="text-muted">手机端预览并授权后才会上传清单。清除通知仍需机主确认。</p>
</fieldset>
<p>最近同步 {{ $synced ?: '暂无记录' }} · {{ count($apps) }} 个应用</p>
<div class="d-flex mb-1">
<input class="form-control mr-1" type="search" placeholder="搜索应用名称或包名" aria-label="搜索应用名称或包名" data-query>
<select class="form-control w-auto" aria-label="筛选应用类型" data-filter><option value="">全部类型</option><option value="user">用户应用</option><option value="system">系统应用</option></select>
</div>
<div style="max-height:235px;overflow:auto" class="border rounded">
@foreach($apps as $app)
<label class="d-flex align-items-center border-bottom p-1 m-0" data-kind="{{ $app['system']?'system':'user' }}">
<input class="mr-1" type="checkbox" data-package="{{ $app['package'] }}" @checked(in_array($app['package'],$settings['packages'],true))>
<span style="overflow-wrap:anywhere">{{ $app['name'] }}<small class="d-block">{{ $app['package'] }}</small></span>
<small class="ml-auto text-nowrap">{{ $app['system']?'系统':'用户' }}</small>
</label>
@endforeach
<div data-empty class="p-2 text-muted">{{ $apps ? '未找到匹配应用' : '请先在手机「设置 → 设备信息」预览并同步应用列表。' }}</div>
</div>
<label class="mt-2" for="app-targets">消除通知的包名 · 勾选应用或每行输入一个，最多 50 个</label>
<textarea class="form-control" id="app-targets" rows="2" name="packages" maxlength="4096">{{ implode(chr(10),$settings['packages']) }}</textarea>
<div class="mt-2 text-right"><button type="button" class="btn btn-light mr-1" data-dismiss-edit>取消</button><button class="btn btn-primary" type="submit">保存</button></div>
</form>
