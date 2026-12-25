<div class="card"><div class="card-body">
<nav class="mb-3">
@foreach(\Chencongbao\SmsForwarderService\Install::PAGES as $key=>$title)
<a class="btn {{ $page===$key?'btn-primary':'btn-light' }} mb-1" href="{{ route('sfs.show',$key) }}">{{ $title }}</a>
@endforeach
</nav>
@if($page==='settings')
<form method="post" action="{{ route('sfs.save',$page) }}">@csrf
<label>手机接入域名</label><input class="form-control mb-2" type="url" required name="url" placeholder="https://sms.example.com" value="{{ $url }}">
<p>使用 HTTPS，不含路径。域名须在宿主的 API 白名单内。更换域名后手机需重新连接。</p>
<label><input type="checkbox" name="registration" value="1" @checked($settings->registration)> 允许设备通过服务器地址注册，注册后需管理员启用转发</label>
<p>心跳间隔 60 秒，离线阈值 5 分钟。消息和日志保留 {{ config('sms-forwarder.retention_days') }} 天。</p>
<button class="btn btn-primary">保存设置</button></form>
@else
<div class="table-responsive"><table class="table"><thead><tr>
@if($page==='logs')<th>时间</th><th>设备</th><th>操作方</th><th>动作</th>
@elseif(in_array($page,['sms','notification']))<th>入库时间</th><th>设备 / 卡槽</th><th>来源</th><th>内容</th>
@else<th>设备</th><th>状态</th><th>详情</th>@endif
</tr></thead><tbody>
@forelse($rows as $row)
<tr>
@if($page==='logs')
<td>{{ $row->created_at }}</td><td>{{ $row->device_id }}</td><td>{{ $row->actor }}</td><td>{{ $row->action }}</td>
@elseif(in_array($page,['sms','notification']))
@php($payload=json_decode(\Illuminate\Support\Facades\Crypt::decryptString($row->payload),true))
<td>{{ $row->created_at }}</td><td>{{ $row->device_id }} / {{ $payload['slot']??'—' }}</td><td>{{ $payload['source'] }}</td>
<td style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $payload['title']??'' }} {{ $payload['content'] }}</td>
@else
<td>{{ $row->name }}<br><small>{{ $row->id }}</small></td>
<td>{{ ['active'=>'已绑定','pending'=>'待确认','revoked'=>'已撤销'][$row->status] }} · {{ $row->online?'在线':'离线' }}<br>{{ $row->enabled?($row->revision==$row->accepted?'已确认':'待手机确认'):'未启用' }}</td>
<td>
@if($page==='sims')
@forelse(json_decode($row->sims?:'[]',true) as $sim)
SIM {{ $sim['slot']+1 }} · {{ $sim['carrier']??'未知运营商' }}<br>
@empty 暂无卡槽信息 @endforelse
@elseif($page==='devices')
<p>电量 {{ $row->battery===null?'—':$row->battery.'%' }} · {{ $row->network??'—' }} · 版本 {{ \Chencongbao\SmsForwarderService\Versions::label($row->version) }} · 心跳 {{ $row->last_seen??'—' }}</p>
@if($row->status!=='revoked')
<form method="post" action="{{ route('sfs.save',$page) }}">@csrf
<input type="hidden" name="id" value="{{ $row->id }}">
<button class="btn btn-outline-danger" name="action" value="revoke" onclick="return confirm('确认撤销此设备？原凭证将立即失效。')">撤销</button>
</form>@endif
@elseif($row->status==='active')
<form method="post" action="{{ route('sfs.save',$page) }}">@csrf
<input type="hidden" name="id" value="{{ $row->id }}">
<input name="name" required maxlength="80" value="{{ $row->name }}">
<label><input type="checkbox" name="enabled" value="1" @checked($row->enabled)> 启用上报</label>
<button class="btn btn-primary">保存</button></form>
@php($prefs=json_decode($preferences[$row->id] ?? '{}',true)+\Chencongbao\SmsForwarderService\DevicePolicy::DEFAULTS)
<form method="post" action="{{ route('sfs.save','config') }}" class="mt-2">@csrf
<input type="hidden" name="id" value="{{ $row->id }}">
<input type="hidden" name="revision" value="{{ $row->revision }}">
<span>心跳间隔 60 秒</span>
<label>失败重试次数 <input type="number" min="0" max="10" required name="retries" value="{{ $prefs['retries'] }}"></label>
<button name="action" value="preferences" class="btn btn-primary">保存通信设置</button>
</form>
@else — @endif
</td>
@endif
</tr>
@empty<tr><td colspan="4">暂无记录</td></tr>@endforelse
</tbody></table></div>{{ $rows->links('pagination::simple-bootstrap-4') }}
@endif
</div></div>
