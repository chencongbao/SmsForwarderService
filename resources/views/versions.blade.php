<style>
#sf-versions{max-width:1000px;margin:auto;color:#243850;line-height:1.6;font-size:15px}
#sf-versions section{border:1px solid #dfe6ef;border-radius:12px;background:white;padding:20px;margin-bottom:16px}
#sf-versions h3{font-size:17px;font-weight:600;margin:0 0 12px}
#sf-versions small{display:block;color:#597086;font-size:13px;margin:6px 0}
#sf-versions .sv-line{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
#sf-versions .sv-line input.form-control{flex:1;min-width:200px}
#sf-versions .sv-release{display:block;padding:12px 8px;margin:0;border-top:1px solid #e6edf4;cursor:pointer;overflow-wrap:anywhere}
#sf-versions .sv-release:has(:checked){background:#f1f6ff}
#sf-versions .sv-notes{white-space:pre-wrap;margin-left:22px}
#sf-versions input{accent-color:#5063ad}
#sf-versions summary{cursor:pointer;color:#5063ad}
#sf-versions details{margin:12px 0}
#sf-versions .sv-devices{max-height:320px;overflow:auto}
#sf-versions .sv-meta{display:flex;flex-wrap:wrap;gap:4px 16px;margin:4px 0 0 20px}
#sf-versions .sv-state{border-radius:6px;padding:2px 7px;background:#edf1f6;color:#44566f;font-size:13px}
#sf-versions .sv-state[data-state="在线"]{background:#e3f7ee;color:#08744d}
#sf-versions .sv-state[data-state="异常"]{background:#fff2d9;color:#915000}
</style>
<div id="sf-versions">
@if(session('sf_version_error'))<div class="alert alert-danger">{{ session('sf_version_error') }}</div>@endif
@if(session('sf_version_saved'))<div class="alert alert-success">版本配置已更新</div>@endif
<section>
<h3>LUCKYPAY · Android</h3>
<div class="sv-line"><code>com.luckypay.forwarder</code></div>
<small>同步只读取版本列表。切换域名前请暂停发布，重新同步后再发布。</small>
<form method="post" action="{{ admin_url('sms-forwarder/versions') }}" class="sv-line">
@csrf
<input type="hidden" name="revision" value="{{ $row->version_revision }}">
<input type="hidden" name="action" value="sync">
<label>分发域名
<select class="form-control" name="origin" required>
@foreach($origins as $origin)
<option value="{{ $origin }}" @selected($origin===session('sf_version_origin', $catalog['origin'] ?? ''))>{{ $origin }}</option>
@endforeach
</select></label>
<input class="form-control" aria-label="产品标识或分享链接" name="product" required maxlength="500" value="{{ session('sf_version_product') ?? $catalog['key'] ?? \Chencongbao\SmsForwarderService\Versions::PRODUCT }}" placeholder="产品标识或分享链接，例如 luckypay-forwarder">
<button class="btn btn-primary" type="submit">同步版本</button>
</form>
<small>{{ $catalog ? $catalog['name'].' · 最近同步 '.$catalog['at'] : '待关联产品' }}</small>
</section>
<section>
<h3>当前发布</h3>
@if($offer)
<div class="sv-line">
<strong class="text-success">{{ $offer['release']['version'] }}</strong>
<span>{{ $offer['release']['abi'] }} · {{ $offer['release']['build'] }}</span>
<span>{{ $offer['devices'] ? '指定 '.count($offer['devices']).' 台设备' : '全部兼容设备' }}</span>
<form method="post" action="{{ admin_url('sms-forwarder/versions') }}">
@csrf
<input type="hidden" name="revision" value="{{ $row->version_revision }}">
<button class="btn btn-outline-danger" name="action" value="pause">暂停发布</button>
</form>
</div>
<small>{{ $offer['release']['download_url'] ?? '旧版本缺少下载地址，请暂停后重新同步并发布' }}</small>
<small>{{ $offer['at'] }} · 暂停后不再提示此版本，已安装的设备不受影响。</small>
@else
<span>未发布</span><small>手机暂时不会收到新版本提示。</small>
@endif
</section>
@if($catalog)
<section>
<h3>选择发布版本</h3>
<form method="post" action="{{ admin_url('sms-forwarder/versions') }}" onsubmit="return confirm('确认替换当前发布策略？新版本会向所选范围内的兼容设备开放。')">
@csrf
<input type="hidden" name="revision" value="{{ $row->version_revision }}">
<input type="hidden" name="action" value="publish">
@foreach($catalog['releases'] as $release)
<label class="sv-release">
<input required type="radio" name="release" value="{{ $release['id'] }}" @checked($release['id']===($offer['release']['id'] ?? null))>
<strong>{{ $release['version'] }}</strong> · {{ $release['abi'] }} · 构建号 {{ $release['build'] }} {{ $release['channel'] }}
<small class="sv-notes">{{ $release['download_url'] ?? '请重新同步获取下载地址' }}</small>
<small class="sv-notes">{{ $release['notes'] ?: '暂无更新说明' }}</small>
</label>
@endforeach
<hr>
<div class="sv-line">
<strong>发布范围</strong>
<label><input type="radio" name="scope" value="selected" checked> 指定设备</label>
<label><input type="radio" name="scope" value="all"> 全部兼容设备</label>
</div>
<div class="sv-devices">
@forelse($devices as $device)
@php($state = \Chencongbao\SmsForwarderService\Presence::label($device))
<label class="sv-release"><input type="checkbox" name="devices[]" value="{{ $device->id }}" @checked(in_array($device->id,$offer['devices'] ?? [],true))>
{{ $device->name }} · {{ $device->owner_name }} · {{ $device->version ?: '版本未知' }}
<span class="sv-state" data-state="{{ $state }}">{{ $state }}</span>
<small class="sv-meta"><span>设备唯一标识 <code>{{ $device->fingerprint ? strtoupper(substr($device->fingerprint,0,16)) : '待重新登录' }}</code></span>
<span>最后心跳 {{ $device->last_seen ?: '暂无记录' }}</span></small>
</label>
@empty
<small>暂无可选设备</small>
@endforelse
</div>
<small>同一时间只发布一个安装包。仅向同架构、低版本的设备提供可选更新。请先在测试设备上验证签名兼容性。</small>
<button type="submit" class="btn btn-primary">发布更新</button>
</form>
</section>
@endif
</div>
<script>
(() => {
    const root = document.getElementById('sf-versions');
    const list = root.querySelector('.sv-devices');
    if (!list) return;
    root.querySelectorAll('[name=scope]').forEach(input => input.addEventListener('change', () => {
        list.hidden = root.querySelector('[name=scope]:checked').value === 'all';
        list.querySelectorAll('input').forEach(box => box.disabled = list.hidden);
    }));
})();
</script>
