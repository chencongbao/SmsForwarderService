@php($g = ($policy['general'] ?? []) + \Chencongbao\SmsForwarderService\GeneralSettings::DEFAULTS)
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
</style>
<form id="sf-general" action="{{ admin_url('sms-forwarder/general') }}" method="post">
@csrf
<input type="hidden" name="revision" value="{{ $policy['global_revision'] }}">
<section><h3>转发功能</h3>
@foreach(['sms'=>'转发短信广播', 'call'=>'通话记录筛选', 'notification'=>'转发应用通知'] as $key=>$label)
<label class="line"><span>{{ $label }}</span><input type="checkbox" role="switch" name="{{ $key }}" @checked($g[$key])></label>
@if($key==='call')
<div class="choices"><small>通话类型</small>
@foreach([3=>'未接来电',1=>'来电挂机',2=>'去电挂机',4=>'来电提醒',5=>'来电接通',6=>'去电拨出'] as $code=>$label)
<label><input type="checkbox" name="call_types" value="{{ $code }}" @checked(in_array($code,$g['call_types'])) @disabled($code>3)> {{ $label }}</label>
@endforeach
</div>
@endif
@endforeach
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
<label class="line"><span>启用自定义模版<small>优先级：转发规则的自定义模板 &gt; 全局自定义模板 &gt; 默认</small></span><input type="checkbox" role="switch" name="use_template" @checked($g['use_template'])></label>
<div id="sf-template-editor"><textarea class="form-control" aria-label="自定义模板内容" name="template" maxlength="1024" rows="4" placeholder="{content}">{{ $g['template'] }}</textarea>
<div class="choices">
@foreach(\Chencongbao\SmsForwarderService\ForwardRule::TAGS as $tag)
<button class="btn btn-light btn-sm" type="button" data-insert="{{ $tag }}">{{ $tag }}</button>
@endforeach
</div></div>
</section>
@include('sfs::enhanced')
<footer><span role="status"></span><button class="btn btn-primary" type="submit">保存通用设置</button></footer>
</form>
<script>
(()=>{
 const f=document.getElementById('sf-general'), el=k=>f.elements.namedItem(k), status=f.querySelector('[role=status]');
 const update=()=>{
  f.querySelector('#sf-template-editor').hidden=!el('use_template').checked;
  f.querySelectorAll('input[type=range]').forEach(i=>i.nextElementSibling.value=i.value);
 };
 update();
 f.querySelector('#sf-reset-request').onclick=({currentTarget})=>{
  for(const key of ['retries','timeout'])el(key).value=currentTarget.dataset[key];
  update();
  status.textContent='已恢复请求默认值，点击保存后生效';
 };
 f.oninput=()=>{status.textContent='';update()};
 f.querySelectorAll('[data-insert]').forEach(b=>b.onclick=()=>{
  const t=el('template');t.setRangeText(b.dataset.insert,t.selectionStart,t.selectionEnd,'end');t.focus();status.textContent='';
 });
 f.onsubmit=async e=>{
  e.preventDefault();
  const button=f.querySelector('[type=submit]');if(button.disabled)return;
  const fd=new FormData(f),data=Object.fromEntries(fd);
  data.action='general';data.type='sms';data.call_types=fd.getAll('call_types').map(Number);
  f.querySelectorAll('input[type=checkbox]:not([name=call_types])').forEach(i=>data[i.name]=i.checked);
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
