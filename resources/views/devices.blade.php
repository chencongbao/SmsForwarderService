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
#sf-devices .sf-list table{width:100%;min-width:1230px;table-layout:fixed;border-collapse:collapse}
#sf-devices .sf-list :is(td,th){box-sizing:border-box;border:1px solid #dfe6ef;padding:10px 8px;text-align:center;white-space:normal;overflow-wrap:anywhere;line-height:1.5}
#sf-devices .sf-list :is(th,td):first-child:not([colspan]){text-align:left;padding-left:15px}
#sf-devices .sf-list th{white-space:nowrap;font-weight:600}
#sf-devices .sf-list th:nth-child(2){width:10%}
#sf-devices .sf-list th:nth-child(3){width:7%}
#sf-devices .sf-list th:nth-child(4){width:10%}
#sf-devices .sf-list th:nth-child(5){width:8%}
#sf-devices .sf-list th:nth-child(6){width:15%}
#sf-devices .sf-list th:nth-child(7){width:14%}
#sf-devices .sf-list th:last-child{width:346px}
#sf-devices .sf-list tbody tr[data-device-id]:is(:hover,:focus-within) td{background:#f2f7ff}
#sf-devices .sf-list td :is(a,small){white-space:normal;overflow-wrap:anywhere}
#sf-devices .sf-actions-row{display:flex;align-items:center;justify-content:center;gap:6px}
#sf-devices .sf-list td .sf-detail{white-space:nowrap;font:inherit;font-size:13px;line-height:1;cursor:pointer;background:white;border:1px solid #d4dff0;border-radius:5px;padding:0 8px;height:30px;box-sizing:border-box;text-decoration:none}
#sf-devices .sf-list td .sf-detail:is(:hover,:focus-visible){border-color:#7289cf;background:#edf2ff;color:#314a9b}
#sf-devices .sf-charge{display:inline-flex;align-items:center;gap:8px;font-size:13px;font-variant-numeric:tabular-nums}
#sf-devices .sf-charge i{display:block;width:54px;height:6px;background:#e6ebf2;border-radius:4px;overflow:hidden}
#sf-devices .sf-charge i:before{content:"";display:block;width:var(--level);height:100%;border-radius:inherit;background:#21a47c}
#sf-devices .sf-charge.low i:before{background:#db4a51}
#sf-devices .sf-charge.low{color:#b62b35}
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
#sf-devices [data-alerts]{max-height:244px;overflow:auto;margin:6px 0 16px}
#sf-devices .sf-tools,#sf-devices .sf-filters,#sf-devices .sf-controls{display:flex;align-items:center;flex-wrap:wrap;gap:8px}
#sf-devices .sf-tools{justify-content:space-between;margin-bottom:14px}
#sf-devices .sf-tools button,#sf-devices summary{cursor:pointer;font-size:14px}
#sf-devices .sf-tools button{border:1px solid #dfe6ef;background:white;border-radius:6px;padding:6px 12px;color:#42516a}
#sf-devices .sf-tools button:hover,#sf-devices .sf-tools button[aria-pressed=true]{color:#3852a3;background:#eff3ff;border-color:#a5b7ea}
#sf-devices .sf-tools b{margin-left:7px;font-variant-numeric:tabular-nums}
#sf-devices .sf-controls small,#sf-devices .sf-list small{color:#66768a}
#sf-devices .sf-history{margin:0 0 14px;background:#f6f8fc;border-radius:6px;padding:9px 12px;color:#485974}
#sf-devices .sf-history summary{display:list-item}
#sf-devices .sf-signal{background:white;flex-wrap:wrap}
#sf-devices .sf-list [data-state]{display:inline-flex;align-items:center;gap:5px;font-size:13px;padding:3px 8px;border-radius:12px;background:#eef1f6;white-space:nowrap}
#sf-devices .sf-list [data-state]:before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor}
#sf-devices .sf-list [data-state="在线"]{background:#e5f7ef}
#sf-devices .sf-list [data-state="异常"]{background:#fff3d9}
#sf-devices .sf-list [data-state="离线"]{background:#ffedef}
#sf-devices .sf-list [hidden]{display:none!important}
#sf-devices .sf-list th{background:#f2f5fa;color:#3e5068}
#sf-devices .sf-list td:first-child a{font-weight:600}
#sf-devices .sf-list td[data-last]{font-size:13px;font-variant-numeric:tabular-nums}
</style>
<div id="sf-devices" class="card"><div class="card-body">
@if(!$device)
<div class="sf-tools">
<div class="sf-filters" role="group" aria-label="筛选本页设备">
@foreach(['全部','在线','异常','离线'] as $filter)
<button type="button" data-filter="{{ $filter }}" aria-pressed="{{ $filter==='全部'?'true':'false' }}">{{ $filter }}<b></b></button>
@endforeach
<small>本页设备</small>
</div>
<div class="sf-controls"><small data-refresh role="status">状态每 30 秒更新</small><button type="button" data-reload>刷新状态</button></div>
</div>
<details class="sf-history"><summary>设备通知 · 近 24 小时 <span data-total></span></summary>
<small>最近 20 条记录，按发生顺序从新到旧排列。心跳间隔 60 秒，满 3 分钟异常，满 5 分钟离线。</small>
<div data-alerts data-url="{{ $url(['presence'=>1]) }}">@include('sfs::presence-alerts')</div>
</details>
<div class="table-responsive sf-list"><table class="table table-hover">
<thead><tr><th>设备</th><th>所属金主</th><th>状态</th><th>电量</th><th>网络</th><th>版本</th><th>最后心跳</th><th>操作</th></tr></thead>
<tbody>
@forelse($rows as $item)
@php($detail = $url(['device'=>$item->id]))
@php($profile = \Chencongbao\SmsForwarderService\DeviceProfile::read($item))
<tr data-device-id="{{ $item->id }}"><td><a href="{{ $detail }}">{{ $item->name }}</a>@if(!empty($profile['model']) && !str_contains($item->name,$profile['model']))<br><small>{{ $profile['model'] }}</small>@endif</td>
<td>{{ $item->owner_name ?: (isset($item->bound_owner) ? '金主 #'.$item->bound_owner : '未绑定') }}
@if($item->owner_name && isset($item->bound_owner))<br><small>#{{ $item->bound_owner }}</small>@endif
</td>
@php($presence = \Chencongbao\SmsForwarderService\Presence::label($item))
<td><span data-state="{{ $presence }}">{{ $presence }}</span></td>
<td>
@if($item->battery===null)
—
@else
@php($level = max(0,min(100,(int)$item->battery)))
<span class="sf-charge {{ $level<=20?'low':'' }}"><i aria-hidden="true" style="--level:{{ $level }}%"></i>{{ $level }}%</span>
@endif
</td><td>{{ $item->network==='MOBILE'?'移动网络':($item->network==='WIFI'?'Wi-Fi':($item->network ?: '—')) }}</td>
<td>{{ $item->version ?: '—' }}</td><td data-last>{{ $item->last_seen ?: '等待同步' }}</td>
<td><div class="sf-actions-row"><button type="button" class="sf-detail" aria-haspopup="dialog" data-status-button data-edit-url="{{ $url(['runtime'=>$item->id]) }}">设备状态</button>@if($item->status==='active')<button type="button" class="sf-detail" aria-haspopup="dialog" data-edit-url="{{ $url(['edit'=>$item->id]) }}">编辑</button><button type="button" class="sf-detail" aria-haspopup="dialog" data-app-button data-edit-url="{{ $url(['apps'=>$item->id]) }}">应用管理</button>@endif<a class="sf-detail" href="{{ $detail }}"><span>查看日志</span>
<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16m-7-7 7 7-7 7"/></svg></a></div>
@if($item->status==='active' && (!empty($profile['slots'][0]['pending']) || !empty($profile['slots'][1]['pending'])))
<small class="d-block text-warning">新号码待确认</small>
@endif
</td></tr>
@empty
<tr><td class="sf-empty" colspan="8">暂无设备</td></tr>
@endforelse
<tr hidden data-no-match><td class="sf-empty" colspan="8">本页没有符合条件的设备</td></tr>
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
@if($type==='runlog')
<p class="text-muted">手机断网后可补传。权限变化按后台收到的时间记录。移除任务后服务可能继续运行，心跳超时也可能由断网引起。</p>
<div class="table-responsive"><table class="table table-hover">
<thead><tr><th>发生时间</th><th>事件</th><th>详情</th><th>入库时间</th></tr></thead>
<tbody>
@forelse($rows as $row)
<tr><td>{{ $row->occurred_at }}</td>
<td>{{ \Chencongbao\SmsForwarderService\RunLog::LABELS[$row->kind] ?? '未知' }}</td>
<td class="sf-text">{{ \Chencongbao\SmsForwarderService\RunLog::describe($row) }}</td>
<td>{{ $row->created_at }}</td></tr>
@empty
<tr><td class="sf-empty" colspan="4">暂无运行日志</td></tr>
@endforelse
</tbody></table></div>
@elseif($type==='diagnostics')
<p class="text-muted">仅记录已授权来源的处理结果。断网时由手机暂存，联网后补传。排队或服务端接收不代表发送成功。</p>
<div class="table-responsive"><table class="table table-hover">
<thead><tr><th>发生时间</th><th>类型</th><th>处理结果</th><th>上报时间</th></tr></thead>
<tbody>
@forelse($rows as $row)
<tr><td>{{ $row->occurred_at }}</td><td>{{ $row->type==='sms'?'短信':'应用通知' }}</td>
<td class="sf-text">{{ \Chencongbao\SmsForwarderService\ForwardDiagnostics::RESULTS[$row->outcome] ?? '未知' }}</td>
<td>{{ $row->created_at }}</td></tr>
@empty
<tr><td class="sf-empty" colspan="4">暂无诊断记录</td></tr>
@endforelse
</tbody></table></div>
@elseif($type==='call')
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
