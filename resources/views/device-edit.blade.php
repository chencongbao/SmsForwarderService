
<form method="post" action="{{ admin_url('sms-forwarder/devices') }}" autocomplete="off">
@csrf
<input type="hidden" name="action" value="edit">
<input type="hidden" name="id" value="{{ $device->id }}">
<input type="hidden" name="stamp" value="{{ \Chencongbao\SmsForwarderService\DeviceProfile::stamp($device) }}">
<label for="sf-name">设备名称 · {{ $profile['model'] ?? '型号待同步' }}</label>
<input id="sf-name" class="form-control" required maxlength="80" name="name" value="{{ $device->name }}">
@foreach([0,1] as $i)
@php($slot = $profile['slots'][$i] ?? [])
<fieldset class="border-top mt-2 pt-2">
<legend style="font-size:16px">SIM{{ $i+1 }} · {{ $carriers[$i] ?? '暂无运营商信息' }}</legend>
@if(!empty($slot['pending']))
<div class="p-2 mb-1 rounded bg-light">
<strong>检测到新号码</strong>
<p class="mb-1">请选择是否覆盖当前号码，备注保持不变。</p>
<label class="d-block"><input type="radio" name="slots[{{ $i }}][decision]" value="keep" required> 保留原号码 · {{ \Chencongbao\SmsForwarderService\DeviceProfile::number($slot) }}</label>
<label class="d-block"><input type="radio" name="slots[{{ $i }}][decision]" value="replace" required> 使用新号码 · {{ $slot['pending'] }}</label>
<div>备注 · {{ ($slot['note'] ?? '') ?: '—' }}</div>
</div>
@else
<div class="row"><div class="col-md-6">
<label for="phone-{{ $i }}">手填号码（留空使用自动号码）</label>
<input class="form-control" type="tel" id="phone-{{ $i }}" pattern="[+]?[0-9]{4,20}" title="请输入 4 到 20 位数字，可带 + 号" name="slots[{{ $i }}][manual]" value="{{ $slot['manual'] ?? '' }}" placeholder="{{ ($slot['auto'] ?? '') ?: '未读取到号码' }}">
</div><div class="col-md-6">
<label for="note-{{ $i }}">备注</label>
<input class="form-control" id="note-{{ $i }}" maxlength="80" name="slots[{{ $i }}][note]" value="{{ $slot['note'] ?? '' }}">
</div></div>
@endif
</fieldset>
@endforeach
<fieldset class="mt-3">
<legend>FoneBiz 收款事件</legend>
<p>通过设备绑定的服务器接收 KBL 成功回执。来源还需在通用设置中启用并选中。清空编号和来源可停用，修改后手机需要重新授权。</p>
<label>收款人编号<input class="form-control" name="fonebiz[payee]" maxlength="48" value="{{ $profile['fonebiz']['payee'] ?? '' }}"></label>
<label>短信来源号码<input class="form-control" name="fonebiz[sms]" inputmode="numeric" pattern="[0-9]{1,20}" maxlength="20" value="{{ $profile['fonebiz']['sms'] ?? '' }}"></label>
<label>短信卡槽<select class="form-control" name="fonebiz[slot]"><option value="">请选择</option>
@foreach([0,1] as $i)
<option value="{{ $i }}" @selected(($profile['fonebiz']['slot'] ?? -1)===$i)>SIM {{ $i+1 }}</option>
@endforeach
</select></label>
<label>应用包名<input class="form-control" name="fonebiz[notification]" maxlength="160" value="{{ $profile['fonebiz']['notification'] ?? '' }}"></label>
</fieldset>
<div class="mt-3 text-right"><button type="button" class="btn btn-light mr-1" data-dismiss-edit>取消</button><button type="submit" class="btn btn-primary">保存</button></div>
</form>
