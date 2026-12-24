<style>
#sf-devices{max-width:1320px;margin:auto;font-size:15px}
div.content-header:has(+ #app #sf-devices) section.breadcrumbs-top{max-width:1320px;margin-inline:auto;padding-inline:0}
#sf-devices .sf-head,#sf-devices nav{display:flex;align-items:center;gap:18px;flex-wrap:wrap}
#sf-devices .sf-back{display:inline-flex;align-items:center;gap:6px;min-height:34px;padding:0 10px 0 6px;border-radius:6px;background:#f0f3ff;color:#4258a7;font-weight:500;white-space:nowrap}
#sf-devices .sf-back:hover,#sf-devices .sf-back:focus-visible{background:#e3e9ff;color:#30488e;text-decoration:none}
#sf-devices .sf-detail{display:inline-flex;align-items:center;vertical-align:middle;gap:5px;color:#4258a7;font-weight:500}
#sf-devices .sf-detail:hover,#sf-devices .sf-detail:focus-visible{color:#30488e;text-decoration:underline;text-underline-offset:3px}
#sf-devices .sf-detail svg,#sf-devices .sf-back svg{display:block;flex:none}
#sf-devices nav{margin:16px 0;border-bottom:1px solid #dfe6ed}
#sf-devices nav a{padding:8px 12px;color:inherit}
#sf-devices nav [aria-current]{color:#5063ad;border-bottom:2px solid;font-weight:600}
#sf-devices table{margin:0;font-size:14px}
#sf-devices td,#sf-devices th{padding:14px;vertical-align:middle;white-space:nowrap}
#sf-devices td.sf-text{min-width:180px;max-width:580px;white-space:pre-wrap;overflow-wrap:anywhere}
#sf-devices .sf-empty{text-align:center;color:#607189;padding:36px 0}
#sf-devices .sf-pager{display:flex;justify-content:center;gap:20px;padding-top:16px}
</style>
<div id="sf-devices" class="card"><div class="card-body">
@if(!$device)
<div class="table-responsive"><table class="table table-hover">
<thead><tr><th>设备</th><th>所属金主</th><th>设备唯一标识</th><th>SIM 卡 / 备注</th><th>状态</th><th>电量</th><th>网络</th><th>版本</th><th>最近同步</th><th>操作</th></tr></thead>
<tbody>
@forelse($rows as $item)
@php($detail = $url(['device'=>$item->id]))
@php($profile = \Chencongbao\SmsForwarderService\DeviceProfile::read($item))
@php($carriers = array_column(json_decode($item->sims ?: '[]', true), 'carrier', 'slot'))
<tr><td><a href="{{ $detail }}">{{ $item->name }}</a><br><small>{{ $profile['model'] ?? '' }}</small></td>
<td>{{ $item->owner_name ?: (isset($item->bound_owner) ? '金主 #'.$item->bound_owner : '未绑定') }}
@if($item->owner_name && isset($item->bound_owner))<br><small>#{{ $item->bound_owner }}</small>@endif
</td>
<td><code>{{ $item->fingerprint ? strtoupper(substr($item->fingerprint, 0, 16)) : (isset($item->bound_owner) ? '待重新登录' : '—') }}</code></td>
<td style="min-width:220px;max-width:340px;white-space:normal;overflow-wrap:anywhere">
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
<td>{{ $item->status==='active' ? ($item->online?'在线':'离线') : ($item->status==='pending'?'待确认':'已撤销') }}</td>
<td>{{ $item->battery===null?'—':$item->battery.'%' }}</td><td>{{ $item->network ?: '—' }}</td>
<td>{{ $item->version ?: '—' }}</td><td>{{ $item->last_seen ?: '等待同步' }}</td>
<td>@if($item->status==='active')<button type="button" class="btn btn-link sf-detail p-0 mr-2" aria-haspopup="dialog" data-edit-url="{{ $url(['edit'=>$item->id]) }}">编辑</button>@endif<a class="sf-detail" href="{{ $detail }}"><span>查看日志</span>
<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16m-7-7 7 7-7 7"/></svg></a></td></tr>
@empty
<tr><td class="sf-empty" colspan="10">暂无设备</td></tr>
@endforelse
</tbody></table></div>
@include('sfs::device-dialog')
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
