<style>
#sf-devices{max-width:1520px;margin:auto;font-size:15px}
div.content-header:has(+ #app #sf-devices) section.breadcrumbs-top{max-width:1520px;margin-inline:auto;padding-inline:0}
#sf-devices .sf-head,#sf-devices nav{display:flex;align-items:center;gap:18px;flex-wrap:wrap}
#sf-devices .sf-back{display:inline-flex;align-items:center;gap:6px;min-height:34px;padding:0 10px 0 6px;border-radius:6px;background:#f0f3ff;color:#4258a7;font-weight:500;white-space:nowrap}
#sf-devices .sf-back:hover,#sf-devices .sf-back:focus-visible{background:#e3e9ff;color:#30488e;text-decoration:none}
#sf-devices .sf-detail{display:inline-flex;align-items:center;vertical-align:middle;gap:5px;color:#4258a7;font-weight:500}
#sf-devices .sf-detail:hover,#sf-devices .sf-detail:focus-visible{color:#30488e;text-decoration:underline;text-underline-offset:3px}
#sf-devices .sf-detail svg,#sf-devices .sf-back svg{display:block;flex:none}
#sf-devices nav{margin:16px 0;border-bottom:1px solid #dfe6ed}
#sf-devices nav a{padding:8px 12px;color:inherit}
#sf-devices nav [aria-current]{color:#5063ad;border-bottom:2px solid;font-weight:600}
#sf-devices,#sf-devices>.card-body{min-width:0;width:100%;box-sizing:border-box}
#sf-devices .sf-list{display:block;width:100%;max-width:100%;overflow-x:auto}
#sf-devices .sf-list table{width:100%;min-width:1350px;table-layout:fixed;border-collapse:collapse}
#sf-devices .sf-list :is(td,th){box-sizing:border-box;padding:12px 9px;white-space:normal;overflow-wrap:anywhere;line-height:1.5}
#sf-devices .sf-list th{white-space:nowrap}
#sf-devices .sf-list th:nth-child(2){width:92px}
#sf-devices .sf-list th:nth-child(3){width:164px}
#sf-devices .sf-list th:nth-child(4){width:21%}
#sf-devices .sf-list th:nth-child(5),#sf-devices .sf-list th:nth-child(6){width:64px}
#sf-devices .sf-list th:nth-child(7){width:82px}
#sf-devices .sf-list th:nth-child(8){width:13%}
#sf-devices .sf-list th:nth-child(9){width:110px}
#sf-devices .sf-list th:last-child{width:216px}
#sf-devices .sf-list td :is(a,small,code){white-space:normal;overflow-wrap:anywhere}
#sf-devices .sf-list code{font:12px monospace}
#sf-devices .sf-list button.sf-detail{padding:0!important;margin:0 12px 0 0!important;min-width:0;background:none;border:0;box-shadow:none}
#sf-devices .sf-list td .sf-detail{white-space:nowrap;font-size:14px;vertical-align:middle}
#sf-devices table{margin:0;font-size:14px}
#sf-devices td,#sf-devices th{padding:14px;vertical-align:middle;white-space:nowrap}
#sf-devices td.sf-text{min-width:180px;max-width:580px;white-space:pre-wrap;overflow-wrap:anywhere}
#sf-devices .sf-empty{text-align:center;color:#607189;padding:36px 0}
#sf-devices .sf-pager{display:flex;justify-content:center;gap:20px;padding-top:16px}
#sf-devices [data-state]{color:#64748b;font-weight:600}
#sf-devices [data-state="在线"]{color:#087755}
#sf-devices [data-state="异常"]{color:#985400}
#sf-devices [data-state="离线"]{color:#bc303b}
#sf-devices .sf-signal{display:flex;gap:12px;align-items:center;padding:7px 10px;background:#f7f9fc;border-radius:6px;margin-top:4px;font-size:14px}
#sf-devices .sf-signal span{color:#34445a;overflow-wrap:anywhere}
#sf-devices .sf-signal time{margin-left:auto;color:#64748b;font-size:12px}
#sf-devices [data-alerts]{max-height:112px;overflow:auto;margin:6px 0 16px}
#sf-devices .sf-list th:nth-child(5){width:72px}
</style>
<div id="sf-devices" class="card"><div class="card-body">
@if(!$device)
<div class="d-flex justify-content-between flex-wrap">
<strong>设备通知 · 近 24 小时</strong><small data-refresh>每 30 秒更新</small>
</div>
<div role="status" data-alerts data-url="{{ $url(['presence'=>1]) }}">@include('sfs::presence-alerts')</div>
<small>心跳间隔 60 秒 · 满 3 分钟异常 · 满 5 分钟离线</small>
<div class="table-responsive sf-list"><table class="table table-hover">
<thead><tr><th>设备</th><th>所属金主</th><th>设备唯一标识</th><th>SIM 卡 / 备注</th><th>状态</th><th>电量</th><th>网络</th><th>版本</th><th>最后心跳</th><th>操作</th></tr></thead>
<tbody>
@forelse($rows as $item)
@php($detail = $url(['device'=>$item->id]))
@php($profile = \Chencongbao\SmsForwarderService\DeviceProfile::read($item))
@php($carriers = array_column(json_decode($item->sims ?: '[]', true), 'carrier', 'slot'))
<tr data-device-id="{{ $item->id }}"><td><a href="{{ $detail }}">{{ $item->name }}</a><br><small>{{ $profile['model'] ?? '' }}</small></td>
<td>{{ $item->owner_name ?: (isset($item->bound_owner) ? '金主 #'.$item->bound_owner : '未绑定') }}
@if($item->owner_name && isset($item->bound_owner))<br><small>#{{ $item->bound_owner }}</small>@endif
</td>
<td><code>{{ $item->fingerprint ? strtoupper(substr($item->fingerprint, 0, 16)) : (isset($item->bound_owner) ? '待重新登录' : '—') }}</code></td>
<td>
@foreach([0,1] as $i)
@php($slot = $profile['slots'][$i] ?? [])
<div>SIM{{ $i+1 }} · {{ $carriers[$i] ?? '—' }} · {{ \Chencongbao\SmsForwarderService\DeviceProfile::masked($slot) }}
@if(!empty($slot['pending']))
<strong class="text-warning">新号码待确认</strong>
@endif
@if(!empty($slot['note']))
· {{ $slot['note'] }}
@endif
</div>
@endforeach
</td>
@php($presence = \Chencongbao\SmsForwarderService\Presence::label($item))
<td><span data-state="{{ $presence }}">{{ $presence }}</span></td>
<td>{{ $item->battery===null?'—':$item->battery.'%' }}</td><td>{{ $item->network ?: '—' }}</td>
<td>{{ $item->version ?: '—' }}</td><td data-last>{{ $item->last_seen ?: '等待同步' }}</td>
<td>@if($item->status==='active')<button type="button" class="btn btn-link sf-detail p-0 mr-2" aria-haspopup="dialog" data-edit-url="{{ $url(['edit'=>$item->id]) }}">编辑</button><button type="button" class="btn btn-link sf-detail mr-2" aria-haspopup="dialog" data-app-button data-edit-url="{{ $url(['apps'=>$item->id]) }}">应用管理</button>@endif<a class="sf-detail" href="{{ $detail }}"><span>查看日志</span>
<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16m-7-7 7 7-7 7"/></svg></a></td></tr>
@empty
<tr><td class="sf-empty" colspan="10">暂无设备</td></tr>
@endforelse
</tbody></table></div>
@include('sfs::device-dialog')
@include('sfs::presence-script')
@else
<div class="sf-head"><a class="sf-back" href="{{ $url([]) }}">
<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
<span>返回设备列表</span></a><strong>{{ $device->name }}</strong></div>
<nav aria-label="转发日志">
@foreach($tabs as $key=>$label)
<a href="{{ $url(['device'=>$device->id,'type'=>$key]) }}" @if($type===$key) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</nav>
@if($type==='call')
<div class="sf-empty">通话日志仅保存在手机上，请在该设备的「首页 → 通话」查看。</div>
@else
<div class="table-responsive"><table class="table table-hover">
<thead><tr><th>接收时间</th><th>{{ $type==='sms'?'发件人':'应用包名' }}</th><th>内容</th><th>状态</th></tr></thead>
<tbody>
@forelse($rows as $row)
<tr><td>{{ $row->created_at }}</td><td class="sf-text">{{ $row->data['source'] ?? '—' }}</td>
<td class="sf-text">@if(!empty($row->data['title']))<strong>{{ $row->data['title'] }}</strong><br>@endif{{ $row->data['content'] ?? '' }}</td>
<td>{{ ['sent'=>'发送成功','failed'=>'发送失败','archived'=>'已归档','unknown'=>'未知'][$row->data['delivery'] ?? ''] ?? '已接收' }}</td></tr>
@empty
<tr><td class="sf-empty" colspan="4">暂无{{ $tabs[$type] }}日志</td></tr>
@endforelse
</tbody></table></div>
@endif
@endif
@if($rows && ($rows->hasMorePages() || !$rows->onFirstPage()))
@php($params=$device?['device'=>$device->id,'type'=>$type]:[])
<div class="sf-pager">
@if(!$rows->onFirstPage())<a href="{{ $url($params+['page'=>$rows->currentPage()-1]) }}">上一页</a>@endif
<span>第 {{ $rows->currentPage() }} 页</span>
@if($rows->hasMorePages())<a href="{{ $url($params+['page'=>$rows->currentPage()+1]) }}">下一页</a>@endif
</div>
@endif
</div></div>
