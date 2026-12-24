@forelse($rows as $item)
@php($detail = $url(['device'=>$item->id]))
@php($profile = \Chencongbao\SmsForwarderService\DeviceProfile::read($item))
<tr data-device-id="{{ $item->id }}"><td><a href="{{ $detail }}">{{ $item->name }}</a>@if(!empty($profile['model']) && !str_contains($item->name,$profile['model']))<br><small>{{ $profile['model'] }}</small>@endif</td>
<td>{{ $item->owner_name ?: (isset($item->bound_owner) ? '金主 #'.$item->bound_owner : '未绑定') }}
@if($item->owner_name && isset($item->bound_owner))<br><small>#{{ $item->bound_owner }}</small>@endif
</td>
@php($presence = \Chencongbao\SmsForwarderService\Presence::label($item))
<td><span data-state="{{ $presence }}">{{ $presence }}</span></td>
<td style="white-space:nowrap">
@if($item->status==='active')
@php($approval = $item->approval ?? 'pending')
<strong style="color:{{ $approval==='approved'?'#087952':($approval==='disabled'?'#b42318':'#955900') }}">{{ ['approved'=>'已授权','disabled'=>'已禁用','pending'=>'待审批'][$approval] ?? '待审批' }}</strong>
<form method="post" action="{{ $url([]) }}" onsubmit="return confirm('确认更改该设备的转发授权？授权会启用设备转发，并允许获取全局通道凭据。禁用后服务端立即拒绝配置和上报。')">
@csrf
<input type="hidden" name="id" value="{{ $item->id }}">
<input type="hidden" name="stamp" value="{{ $item->revision }}">
@if($approval!=='approved')<button type="submit" class="sf-detail" name="action" value="authorize">{{ $approval==='disabled'?'重新授权':'授权并启用' }}</button>@endif
@if($approval!=='disabled')<button type="submit" class="sf-detail" name="action" value="disable">{{ $approval==='approved'?'禁用':'拒绝' }}</button>@endif
</form>
@else
不可用
@endif
</td>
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
<tr><td class="sf-empty" colspan="9">暂无设备</td></tr>
@endforelse
<tr hidden data-no-match><td class="sf-empty" colspan="9">本页没有符合条件的设备</td></tr>
