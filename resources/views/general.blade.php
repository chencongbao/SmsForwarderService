@php
$g = ($policy['general'] ?? []) + \Chencongbao\SmsForwarderService\GeneralSettings::DEFAULTS;
@endphp
<style>
#sf-general,div.content-header:has(+ #app #sf-general) section.breadcrumbs-top{max-width:1000px;margin-inline:auto}
#sf-general{font-size:15px;line-height:1.6;color:#283950}
#sf-general section,#sf-general footer{border-radius:10px;border:1px solid #dfe6ef;background:white;margin-bottom:14px;padding:16px 22px}
#sf-general h3{font-size:16px;font-weight:600;border-left:4px solid #576bb5;padding-left:10px;margin:2px 0 12px}
#sf-general .line,#sf-general footer,#sf-general .choices{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
#sf-general .line{justify-content:space-between;padding:12px 0;border-top:1px solid #edf0f5}
#sf-general label{font-size:15px;margin:0;cursor:pointer}
#sf-general label.line:has(>textarea),#sf-general .line>span:first-child{font-size:16px}
#sf-general small{display:block;color:#586982;font-size:14px}
#sf-general input{accent-color:#5269b5;vertical-align:middle}
#sf-general input[role=switch]{appearance:none;cursor:pointer;width:42px;height:24px;border-radius:14px;background:#c7d0dc;padding:3px}
#sf-general input[role=switch]::after{content:'';display:block;background:white;width:18px;height:18px;border-radius:50%}
#sf-general input[role=switch]:checked{background:#5269b5}
#sf-general input[role=switch]:checked::after{transform:translateX(18px)}
#sf-general input[type=range]{width:min(210px,42vw)}
#sf-general output{font-size:15px;display:inline-block;color:#435ba4;min-width:50px;text-align:right}
#sf-general .form-control{font-size:15px;width:auto;max-width:100%}
#sf-general textarea.form-control{width:100%;margin:8px 0}
#sf-general footer{justify-content:flex-end;}
#sf-general [hidden]{display:none!important}
#sf-enhanced .line>span:first-child{flex:1;min-width:180px}
#sf-enhanced p{color:#586982;margin:4px 0 16px}
#sf-enhanced input[role=switch]{flex-shrink:0}
#sf-general .source-panel{padding:0 0 14px}
#sf-general .source-panel input[type=search]{flex:1;min-width:150px}
#sf-general .source-apps{max-height:260px;overflow:auto;border:1px solid #dae1ed;border-radius:8px;margin:8px 0}
#sf-general .source-apps label{display:flex;align-items:center;gap:10px;padding:9px 12px;overflow-wrap:anywhere}
#sf-general .source-apps label:hover,#sf-general .source-apps label:has(:checked){background:#f2f5ff}
#sf-general .source-apps small{padding:12px}
</style>
<form id="sf-general" action="{{ admin_url('sms-forwarder/general') }}" method="post">
@csrf
<input type="hidden" name="revision" value="{{ $policy['global_revision'] }}">
<section><h3>转发功能</h3>
@foreach(['sms'=>'转发短信广播', 'notification'=>'转发应用通知'] as $key=>$label)
<label class="line"><span>{{ $label }}</span><input type="checkbox" role="switch" name="{{ $key }}" @checked($g[$key])></label>
<div class="source-panel" data-source="{{ $key }}" @if(!$g[$key]) hidden @endif>
@if($key==='sms')
<label for="sf-sms-source">短信来源号码</label>
<textarea id="sf-sms-source" class="form-control" name="sms_sources" rows="3" maxlength="1100" inputmode="numeric" placeholder="每行一个号码，只填数字">{{ implode(chr(10),$g['sms_sources'] ?? []) }}</textarea>
<small>最多 50 个号码，按完整号码匹配。留空不转发短信。</small>
@else
@php
 $selected = $g['notification_sources'] ?? [];
 $options = $appOptions ?? [];
 foreach ($selected as $package) $options[$package] ??= $package.' · 当前清单未收录';
@endphp
<div class="choices">
<input class="form-control" type="search" data-search aria-label="搜索应用名称或包名" placeholder="搜索应用名称或包名">
<label><input type="checkbox" data-selected> 只看已选</label>
<small data-total></small>
</div>
<div class="source-apps">
@foreach($options as $package=>$text)
<label><input type="checkbox" data-source-app value="{{ $package }}" @checked(in_array($package,$selected,true))><span>{{ $text }}</span></label>
@endforeach
<small data-empty>{{ $options ? '未找到匹配的应用' : '暂无应用，请先开启应用列表同步，保存后在手机上授权同步并刷新此页。' }}</small>
</div>
<small>只转发勾选的应用通知。未勾选时不转发应用通知。</small>
@endif
</div>
@endforeach
<small>保存后统一下发到设备。新版手机端按类型授权一次，后续增删来源无需重新授权。来源为空时不转发该类回执。</small>
</section>
@foreach(['消息过滤'=>['duplicate_seconds'=>['自动过滤多久内重复消息',0,120,'秒','0=禁用，判断重复：类型+来源+内容']], '请求设置'=>['retries'=>['最多重试',0,10,'次','设为 0 时不重试，重试间隔逐次递增'],'timeout'=>['单次超时',1,60,'秒','手机向服务端上报消息的请求时限']]] as $title=>$fields)
<section><h3 style="display:flex;align-items:center;justify-content:space-between">{{ $title }}
@if(isset($fields['retries']))
<button type="button" id="sf-reset-request" class="btn btn-sm btn-outline-primary"
 data-retries="{{ \Chencongbao\SmsForwarderService\GeneralSettings::DEFAULTS['retries'] }}"
 data-timeout="{{ \Chencongbao\SmsForwarderService\GeneralSettings::DEFAULTS['timeout'] }}">恢复默认</button>
@endif
</h3>
@foreach($fields as $key=>$item)
<label class="line"><span>{{ $item[0] }}<small>{{ $item[4] }}</small></span><span><input type="range" min="{{ $item[1] }}" max="{{ $item[2] }}" name="{{ $key }}" value="{{ $g[$key] }}"><output>{{ $g[$key] }}</output> {{ $item[3] }}</span></label>
@endforeach
</section>
@endforeach
<section><h3>个性设置</h3>
<label class="line">通知栏文案<textarea class="form-control" rows="2" name="notice" maxlength="160" placeholder="留空显示默认心跳说明，填写后作为常驻通知正文">{{ $g['notice'] }}</textarea></label>
</section>
@include('sfs::enhanced')
<footer><span role="status"></span><button class="btn btn-primary" type="submit">保存通用设置</button></footer>
</form>
<script>
(()=>{
 const f=document.getElementById('sf-general'), el=k=>f.elements.namedItem(k), status=f.querySelector('[role=status]');
 const apps=[...f.querySelectorAll('[data-source-app]')];
 const selected=()=>apps.filter(a=>a.checked).map(a=>a.value);
 const update=()=>{
  f.querySelectorAll('[data-source]').forEach(panel=>panel.hidden=!el(panel.dataset.source).checked);
  const q=f.querySelector('[data-search]').value.trim().toLowerCase();
  const only=f.querySelector('[data-selected]').checked;
  let count=0;
  for(const app of apps){
   const row=app.closest('label');
   row.hidden=(only&&!app.checked)||!row.textContent.toLowerCase().includes(q);
   if(!row.hidden)count++;
  }
  f.querySelector('[data-empty]').hidden=count>0;
  f.querySelector('[data-total]').textContent='已选 '+selected().length+' / 50';
  f.querySelectorAll('input[type=range]').forEach(i=>i.nextElementSibling.value=i.value);
 };
 update();
 f.querySelector('#sf-reset-request').onclick=({currentTarget})=>{
  for(const key of ['retries','timeout'])el(key).value=currentTarget.dataset[key];
  update();
  status.textContent='已恢复请求默认值，点击保存后生效';
 };
 f.oninput=()=>{status.textContent='';update()};
 f.querySelector('[data-search]').onkeydown=e=>{if(e.key==='Enter')e.preventDefault()};
 f.onsubmit=async e=>{
  e.preventDefault();
  const button=f.querySelector('[type=submit]');if(button.disabled)return;
  const fd=new FormData(f),data=Object.fromEntries(fd);
  data.action='general';data.type='sms';data.call=false;data.call_types=[];
  data.sms_sources=[...new Set(data.sms_sources.split(/\r?\n/).map(x=>x.trim()).filter(Boolean))];
  data.notification_sources=selected();
  if(data.sms_sources.some(x=>!/^[0-9]{1,20}$/.test(x))){status.textContent='短信来源每行只填 1 至 20 位数字';return}
  if(data.sms_sources.length>50||data.notification_sources.length>50){status.textContent='每类最多 50 个来源';return}
  f.querySelectorAll('input[type=checkbox][name]').forEach(i=>data[i.name]=i.checked);
  data.enhanced={revision:data.enhanced_revision};
  f.querySelectorAll('#sf-enhanced [name]').forEach(i=>{
   if(i.name!=='enhanced_revision')data.enhanced[i.name]=data[i.name];
   delete data[i.name];
  });
  button.disabled=true;status.textContent='保存中…';
  try{
   const r=await fetch(f.action,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':data._token},body:JSON.stringify(data)});
   const result=await r.json();
   if(!r.ok||!result.revision)throw Error(r.status===409?'配置已更新，请刷新后重试':result.message||'保存失败');
   el('revision').value=result.revision;el('enhanced_revision').value=result.enhanced_revision;status.textContent='保存成功';
  }catch(err){status.textContent=err.message}finally{button.disabled=false}
 };
})();
</script>
