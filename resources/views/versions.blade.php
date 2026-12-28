<style>
#sf-versions{max-width:960px;margin:auto;color:#243850;line-height:1.65;font-size:15px}
#sf-versions section{background:white;border:1px solid #dfe6ef;border-radius:12px;padding:20px;margin-bottom:16px}
#sf-versions h3{font-size:17px;font-weight:600;margin:0}
#sf-versions .sv-line{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
#sf-versions .sv-form{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
#sf-versions .sv-form input[type=url]{flex:1 1 320px;min-width:0;height:36px;font-size:14px}
#sf-versions small{display:block;color:#597086;font-size:13px;margin:8px 0}
#sf-versions .sv-entry{border-top:1px solid #edf1f6;margin-top:12px;padding-top:12px;overflow-wrap:anywhere}
#sf-versions progress{width:100%;height:10px;accent-color:#5063ad}
</style>
<div id="sf-versions">
@if(session('sf_version_error'))<div class="alert alert-danger">{{ session('sf_version_error') }}</div>
@elseif(session('sf_version_saved') && empty($catalog['error']))<div class="alert alert-success">版本配置已更新</div>@endif
<section>
<div class="sv-line">
<h3>{{ config('sms-forwarder.app_label', '转发服务') }} · Android</h3>
<form method="post" action="{{ admin_url('sms-forwarder/versions') }}" class="sv-form">
@csrf
<input type="hidden" name="revision" value="{{ $row->version_revision }}">
@if($catalog['paused'])
<strong class="text-warning">已暂停</strong>
<button class="btn btn-primary" name="action" value="resume">恢复更新</button>
@else
<strong>自动更新提示已开启</strong>
<button class="btn btn-outline-danger" name="action" value="pause">暂停更新</button>
@endif
</form>
</div>
<form method="post" action="{{ admin_url('sms-forwarder/versions') }}" class="sv-form mt-2">
@csrf
<input type="hidden" name="revision" value="{{ $row->version_revision }}">
<input type="hidden" name="action" value="sync">
<label for="sv-product" class="mb-0">产品页地址</label>
<input id="sv-product" class="form-control" name="product_url" type="url" required maxlength="350"
       placeholder="请输入产品页地址" value="{{ session('sf_version_product_url') ?? $address }}">
<button class="btn btn-primary">保存</button>
</form>
<small>最近同步 {{ $catalog['attempt'] ?? '等待首次同步' }} · {{ isset($catalog['error']) ? '同步失败' : (isset($catalog['latest']) ? '同步成功' : '待同步') }}</small>
@if(isset($catalog['error']))
<div class="alert alert-warning">{{ $catalog['error'] }} 同步成功前暂不提供更新。上次成功同步 {{ $catalog['at'] ?? '暂无' }}</div>
@endif
</section>
<section>
<h3>最新正式版</h3>
@forelse($catalog['latest'] ?? [] as $release)
<div class="sv-entry">
<strong>{{ $release['label'] }}</strong> · {{ $release['abi'] }}
<small style="white-space:pre-wrap">{{ $release['notes'] }}</small>
</div>
@empty
<small>暂无兼容的公开正式版</small>
@endforelse
</section>
<section>
@php($total = array_sum($counts))
@php($versions = array_column($catalog['latest'] ?? [],'label'))
@php($known = $total - $unknown)
<h3>设备版本分布 · {{ $total }} 台</h3>
@if($unknown)
<small>{{ $unknown }} 台设备未上报构建号，暂不计入覆盖率。</small>
@endif
@if($known && $versions)
@php($current = array_sum(array_intersect_key($counts,array_flip($versions))))
<small>最新版本覆盖率 {{ round(100*$current/$known,1) }}% · {{ $current }} / {{ $known }} 台，按版本号和构建号统计</small>
<progress value="{{ $current }}" max="{{ $known }}"></progress>
@endif
@forelse($counts as $version=>$count)
<div class="sv-entry sv-line"><span>{{ $version }}</span><strong>{{ $count }} 台</strong></div>
@empty
<small>暂无已登录设备</small>
@endforelse
</section>
</div>
