<div class="card mx-auto" style="max-width:760px"><div class="card-body">
<h4>编辑设备</h4>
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
@if(!empty($slot['changed']))
<label class="text-warning"><input type="checkbox" name="slots[{{ $i }}][confirm]" value="1" required> 卡槽订阅已变化，旧号码和备注已停用。我已核对当前卡槽。</label>
@endif
<div class="row"><div class="col-md-6">
<label for="phone-{{ $i }}">手填号码（留空使用自动号码）</label>
<input class="form-control" type="tel" id="phone-{{ $i }}" pattern="[+]?[0-9]{4,20}" title="请输入 4 到 20 位数字，可带 + 号" name="slots[{{ $i }}][manual]" value="{{ $slot['manual'] ?? '' }}" placeholder="{{ ($slot['auto'] ?? '') ?: '未读取到号码' }}">
</div><div class="col-md-6">
<label for="note-{{ $i }}">备注</label>
<input class="form-control" id="note-{{ $i }}" maxlength="80" name="slots[{{ $i }}][note]" value="{{ $slot['note'] ?? '' }}">
</div></div></fieldset>
@endforeach
<div class="mt-3"><button class="btn btn-primary">保存</button> <a class="btn btn-light" href="{{ admin_url('sms-forwarder/devices?iframe_tab_child=1') }}">取消</a></div>
</form></div></div>
