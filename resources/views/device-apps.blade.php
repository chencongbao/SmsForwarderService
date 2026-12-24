<form method="post" action="{{ admin_url('sms-forwarder/devices') }}" data-apps>
@csrf
<input type="hidden" name="action" value="apps">
<input type="hidden" name="id" value="{{ $device->id }}">
<input type="hidden" name="stamp" value="{{ $stamp }}">
<div class="sf-app-scroll">
<section>
<div class="sf-mode"><strong>{{ $device->name }}</strong>
<label><input type="radio" name="mode" value="global" @checked(!$custom)> 跟随全局</label>
<label><input type="radio" name="mode" value="custom" @checked($custom)> 单独设置</label>
</div>
<small data-default-note>保存后跟随全局配置，移除此设备的单独设置。</small>
</section>
<fieldset data-options @disabled(!$custom)>
@foreach([
    'sync'=>['允许同步应用列表','首次授权后随设备信息同步，扩大应用范围需再次授权。'],
    'preload'=>['启动时异步获取已安装 App 列表','在手机本地预加载应用，打开列表时更快。'],
    'dismiss'=>['额外消除应用通知','选择下方应用，机主确认后才会清除可移除的通知。']
] as $key=>[$title,$description])
<section>
<label class="sf-toggle">
<span><strong>{{ $title }}</strong><small>{{ $description }}</small></span>
<input type="checkbox" role="switch" name="{{ $key }}" value="1" aria-label="{{ $title }}" @checked(!empty($settings[$key]))>
</label>
@if($key==='preload')
<div class="sf-types"><span>可选类型</span>
<label><input type="checkbox" name="user_apps" value="1" @checked(!empty($settings['user_apps']))> 用户应用</label>
<label><input type="checkbox" name="system_apps" value="1" @checked(!empty($settings['system_apps']))> 系统应用</label>
</div>
@endif
</section>
@endforeach
</fieldset>
<section>
<div class="sf-mode"><strong>应用列表 · {{ count($apps) }}</strong><small>最近同步 {{ $synced ?: '暂无记录' }}</small></div>
<div class="sf-search">
<input class="form-control" type="search" placeholder="搜索应用名称或包名" aria-label="搜索应用名称或包名" data-query>
<select class="form-control w-auto" aria-label="筛选应用类型" data-filter><option value="">全部类型</option><option value="user">用户应用</option><option value="system">系统应用</option></select>
</div>
<div class="sf-results">
@foreach($apps as $app)
<label class="sf-app-row" data-kind="{{ $app['system']?'system':'user' }}">
<input class="mr-1" type="checkbox" data-package="{{ $app['package'] }}" @checked(in_array($app['package'],$settings['packages'],true))>
<span style="overflow-wrap:anywhere">{{ $app['name'] }}<small class="d-block">{{ $app['package'] }}</small></span>
<small class="sf-app-kind">{{ $app['system']?'系统':'用户' }}</small>
</label>
@endforeach
<div data-empty class="sf-empty-apps">{{ $apps ? '未找到匹配应用' : '开启同步后，在手机「设置 → 设备信息」点击同步并授权。' }}</div>
</div>
<label class="sf-package-label" for="app-targets">消除通知的包名 <small data-count></small></label>
<textarea class="form-control" id="app-targets" rows="2" placeholder="勾选应用自动填入，或每行输入一个包名" name="packages" maxlength="4096">{{ implode(chr(10),$settings['packages']) }}</textarea>
</section>
</div>
<div class="sf-actions"><button type="button" class="btn btn-light mr-1" data-dismiss-edit>取消</button><button class="btn btn-primary" type="submit">保存</button></div>
</form>
