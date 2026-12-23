@php
    $schema=\Chencongbao\SmsForwarderService\ForwardRule::class;
    $provider=\Chencongbao\SmsForwarderService\ForwardChannel::class;
    $channels=$provider::summaries($policy);
    $optionFields=[];
    if ($page==='channels') foreach (array_keys($provider::PROVIDERS) as $key) {
        $optionFields[$key]=\Chencongbao\SmsForwarderService\ChannelOptions::fields($key);
    }
    $isChannel=$page==='channels';
    $rows=$isChannel?$channels:($policy['forward'][$type]??[]);
    $choices=$type==='call'?['local'=>'本机日志']:$schema::CHANNELS;
    if ($type!=='call') foreach ($channels as $c) $choices[$c['id']]=$c['name'].($c['enabled']?'':'（已停用）');
    $link=fn($p,$t)=>admin_url("sms-forwarder/$p?iframe_tab_child=1&type=$t");
    $returnUrl=$link($page,$type);
@endphp
<style>
div.content-header:has(+ #app #sf-rules) > section.breadcrumbs-top,
#sf-rules{max-width:1320px;margin-inline:auto}
div.content-header:has(+ #app #sf-rules) > section.breadcrumbs-top{padding-inline:0}
#sf-rules{--line:#dfe6ed;font-size:15px;line-height:1.65}
#sf-rules :is(dialog,label,button,.btn,.form-control,summary,pre){font-size:14px;line-height:1.55}
#sf-rules .btn{min-height:35px;padding:6px 13px}
#sf-rules .badge{font-size:13px}
#sf-rules h4{font-size:21px}
#sf-rules .sf-panel strong,#sf-rules .sf-tabs button{font-size:16px}
#sf-rules #sf-empty{font-size:15px;padding:32px 0}
#sf-rules .sf-panel{background:var(--white,#fff);border:1px solid var(--line);border-radius:10px;margin:0 0 12px;padding:14px 18px}
#sf-rules .sf-flex{display:flex;align-items:center;flex-wrap:wrap;gap:10px}
#sf-rules .sf-spread{justify-content:space-between}
#sf-rules .sf-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(260px,100%),1fr));gap:12px}
#sf-rules .sf-field{display:block;margin:10px 0;font-weight:500}
#sf-rules .form-control{height:auto;min-height:42px;margin-top:4px}
#sf-rules .sf-note{color:#52637a;font-size:14px;overflow-wrap:anywhere}
#sf-rules .sf-row{padding:14px 0;border-top:1px solid var(--line);overflow-wrap:anywhere}
#sf-rules input[type=checkbox]{vertical-align:middle;accent-color:#2368cf}
#sf-rules [hidden]{display:none!important}
#sf-rules .sf-condition{display:grid;grid-template-columns:1fr 1fr 2fr auto;gap:8px;margin-bottom:8px}
#sf-rules pre{white-space:pre-wrap;overflow-wrap:anywhere}
#sf-rules .sf-tabs{display:flex;gap:20px;flex-wrap:wrap}
#sf-rules .sf-tabs button{background:none;border:none;border-bottom:2px solid transparent;padding:8px 3px;cursor:pointer;color:inherit}
#sf-rules .sf-tabs button[aria-pressed=true]{color:#5063ad;border-color:currentColor;font-weight:600}
#sf-rules .sf-tabs small{display:inline-block;min-width:22px;padding:0 6px;background:#edf0f7;border-radius:12px;font-size:13px;margin-left:6px}
#sf-picker{width:min(880px,94vw);max-height:86vh;border:0;border-radius:14px;padding:22px;color:inherit;background:var(--white,#fff)}
#sf-picker .sf-types{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr));gap:12px;margin-top:10px}
#sf-picker .sf-types button{display:flex;align-items:center;justify-content:space-between;gap:8px;border:1px solid var(--line);background:transparent;color:inherit;padding:14px 12px;border-radius:9px;text-align:left;font-weight:500}
#sf-picker .sf-types button::after{content:'';flex:none;width:8px;height:8px;margin-right:4px;border:solid #346cc7;border-width:0 2px 2px 0;transform:rotate(-45deg)}
#sf-picker .sf-types button:is(:hover,:focus-visible){color:#5063ad;border-color:currentColor;background:#f1f8ff}
#sf-dialog{width:min(880px,94vw);max-height:90vh;padding:0;border:0;border-radius:14px;color:inherit;background:var(--white,#fff);box-shadow:0 20px 64px #14263a40}
#sf-picker::backdrop,#sf-dialog::backdrop{background:rgba(17,30,48,.46)}
body:has(#sf-rules dialog[open]){overflow:hidden}
#sf-dialog .sf-editor{display:flex;flex-direction:column;max-height:90vh;margin:0}
#sf-dialog header,#sf-dialog footer{padding:15px 22px;flex:none}
#sf-dialog header{border-bottom:1px solid var(--line)}
#sf-rules dialog h4{margin:0;font-size:19px;font-weight:600}
#sf-rules dialog [aria-label="关闭"]{display:inline-grid;place-items:center;width:40px;height:40px;flex:none;padding:0!important;border-radius:50%}
#sf-rules dialog .sf-section{margin:20px 0 6px;font-weight:600;font-size:16px;display:flex;align-items:center;gap:9px}
#sf-rules dialog .sf-section:before{content:"";width:4px;height:18px;background:#3978ca;border-radius:3px}
#sf-dialog .sf-section:first-of-type{margin-top:0}
#sf-rules #sf-dialog .sf-field{margin:6px 0;font-size:15px;min-width:0}
#sf-rules #sf-dialog .form-control{font-size:15px;min-height:40px;padding:7px 12px;border-radius:8px;margin-top:7px;max-width:100%;min-width:0}
#sf-dialog .sf-field>.sf-flex{margin-top:7px;min-height:46px;padding:0 10px;background:rgba(70,123,198,.07);border-radius:8px;justify-content:space-between}
#sf-dialog .sf-note:not(:empty){margin:8px 0;line-height:1.6;font-weight:400}
#sf-dialog input[type=checkbox]{width:18px;height:18px;margin-right:5px}
#sf-dialog #sf-channel-options{margin-bottom:16px;align-items:center}
#sf-dialog #sf-channel-options .sf-field:has(input[type=checkbox]){grid-column:1/-1}
#sf-dialog #sf-channel-tip:not(:empty){background:rgba(70,123,198,.07);border-radius:8px;padding:10px 14px}
#sf-dialog .sf-grid{grid-template-columns:repeat(2,minmax(0,1fr));column-gap:22px}
#sf-dialog .sf-grid>.sf-field:only-child,#sf-dialog .sf-grid>.sf-field:first-child:not(:has(~.sf-field:not([hidden]))){grid-column:1/-1}
#sf-dialog .sf-section + .sf-grid{margin-top:6px}
#sf-dialog #sf-checked{color:#087353}
#sf-dialog footer{box-shadow:0 -3px 12px #16365708}
#sf-dialog .sf-body{min-height:0}
@media(max-width:640px){
 #sf-dialog .sf-grid,#sf-dialog .sf-condition{grid-template-columns:minmax(0,1fr)}
 #sf-rules #sf-dialog :is(header,footer,.sf-body),#sf-rules #sf-picker{padding:12px 14px}
 #sf-dialog footer>.sf-flex{width:100%;justify-content:flex-end}
 #sf-dialog footer .btn{padding:7px 10px}
 #sf-picker .sf-types{grid-template-columns:repeat(2,minmax(0,1fr))}
 #sf-picker .sf-types button{padding:10px;overflow-wrap:anywhere}
}
#sf-dialog .sf-body{padding:18px 22px;overflow:auto;overscroll-behavior:contain}
#sf-dialog footer{border-top:1px solid var(--line)}
#sf-dialog footer label{margin:0}
#sf-rules .sf-error{position:sticky;top:6px;z-index:10}
@media(max-width:680px){#sf-rules .sf-condition{grid-template-columns:1fr 1fr}}
#sf-rules .sf-tabs button[aria-pressed=true] small{background:#e4e9ff}
#sf-rules .sf-panel>p.sf-note{margin:0 0 12px}
</style>
<div id="sf-rules">
<div class="alert alert-danger sf-error" hidden role="alert"></div>
<section class="sf-panel">
<div class="sf-flex sf-spread">
<strong>全局配置</strong>
<div class="sf-flex">
<a href="{{ $link('rules',$type) }}" class="btn btn-sm {{ !$isChannel?'btn-primary':'btn-light' }}">转发规则</a>
<a href="{{ $link('channels',$type) }}" class="btn btn-sm {{ $isChannel?'btn-primary':'btn-light' }}">发送通道</a>
</div></div>
</section>
<section class="sf-panel">
<div class="sf-flex sf-spread mb-1">
@if($isChannel)
<div class="sf-tabs" role="group" aria-label="通道状态">
@foreach(['enabled'=>'已启用','disabled'=>'已禁用'] as $status=>$label)
<button type="button" data-act="status" data-status="{{ $status }}" aria-pressed="{{ $status==='enabled'?'true':'false' }}">{{ $label }}<small>{{ count(array_filter($channels,fn($c)=>(bool)$c['enabled']===($status==='enabled'))) }}</small></button>
@endforeach
</div>
@else
<div class="sf-flex">
@foreach($schema::TYPES as $k=>$name)
<a class="btn {{ $type===$k?'btn-primary':'btn-light' }}" href="{{ $link('rules',$k) }}">{{ $name }} · {{ count($policy['forward'][$k]??[]) }}</a>
@endforeach
</div>
@endif
<button type="button" class="btn btn-primary" data-act="new">＋ {{ $isChannel?'新增通道':'添加'.$schema::TYPES[$type].'规则' }}</button>
</div>
@if(!$isChannel && $type==='notification')
<details class="mb-1" @if(!$sources) open @endif>
<summary>允许的应用包名（{{ count($sources) }}）</summary>
<p class="sf-note">保存后对所有手机生效。每行一个精确来源，留空保存则停止接收。手机确认后生效。「全部」只匹配已授权的来源。</p>
<textarea rows="3" class="form-control" id="sf-sources" aria-label="允许来源">{{ implode("\n",$sources) }}</textarea>
<button class="btn btn-sm btn-outline-primary mt-1" data-act="sources">保存来源</button></details>
@endif
@unless($isChannel)
<p class="sf-note">
@if($type==='call')
只筛选本机通话记录，不上传通话信息。测试请使用虚构号码。
@else
本类配置规则后替代旧卡槽和关键词筛选，按顺序使用首条命中规则。通道按选择顺序执行。短信与 URL Scheme 通道仅在手机日志中点按确认，不可与其他通道混用。后台投递会在 服务端 保存原文，模板和替换作用于发送内容。
@endif
</p>
@endunless
@forelse($rows as $i=>$row)
<div class="sf-row sf-flex sf-spread" @if($isChannel) data-state="{{ $row['enabled']?'enabled':'disabled' }}" @if(!$row['enabled']) hidden @endif @endif>
<div style="flex:1;min-width:190px">
<strong>@if(!$isChannel){{ $i+1 }}. @endif{{ $row['name'] }}</strong>
<span class="badge {{ $row['enabled']?'badge-success':'badge-secondary' }}">{{ $row['enabled']?'启用':($isChannel?'禁用':'停用') }}</span>
@if($isChannel)
<div class="sf-note">{{ $row['label'] }} · {{ $row['target'] }}</div>
@else
<div class="sf-note">{{ $row['slot']===-1?'不限卡槽':'SIM-'.($row['slot']+1) }} · {{ ['all'=>'全部','and'=>'全部条件','or'=>'任一条件'][$row['mode']] }} → {{ implode(' → ',array_map(fn($id)=>$choices[$id]??'不可用',$row['channels'])) }}</div>
@foreach($row['conditions'] as $c)
<span class="badge badge-light">{{ $schema::FIELDS[$type][$c['field']] }} {{ $schema::OPS[$c['op']] }} {{ $c['value'] }}</span>
@endforeach
@endif
</div>
<div class="sf-flex" data-index="{{ $i }}">
<button class="btn btn-sm btn-outline-primary" data-act="edit">编辑</button>
<button class="btn btn-sm btn-light" data-act="toggle">{{ $row['enabled']?($isChannel?'禁用':'停用'):'启用' }}</button>
@if(!$isChannel)
<button class="btn btn-sm btn-light" data-act="copy">复制</button>
<button class="btn btn-sm btn-light" data-act="up" @disabled($loop->first)>上移</button>
<button class="btn btn-sm btn-light" data-act="down" @disabled($loop->last)>下移</button>
@endif
<button class="btn btn-sm btn-outline-danger" data-act="delete">删除</button>
</div></div>
@empty
@if(!$isChannel)
<div class="sf-row text-center sf-note">{{ isset($policy['forward'][$type])?'该类别已停止转发':'暂无全局规则，沿用原有配置' }}</div>
@endif
@endforelse
@if($isChannel)
<div id="sf-empty" class="sf-row text-center sf-note" role="status" hidden></div>
@endif
@if(!$isChannel && isset($policy['forward'][$type]))
<button class="btn btn-link btn-sm" data-act="reset">移除本类全部规则并恢复旧策略</button>
@endif
</section>
@if($isChannel)
@include('sfs::webhook')
<dialog id="sf-picker" aria-labelledby="sf-picker-title">
<div class="sf-flex sf-spread"><h4 id="sf-picker-title">选择通道类型</h4>
<button type="button" class="btn btn-light" data-act="dismiss" aria-label="关闭"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="pointer-events:none"><path d="M4 4L14 14M14 4L4 14"/></svg></button></div>
@foreach(['手机与网络'=>['sms','scheme','webhook','socket'],'消息与推送'=>['email','telegram','bark','gotify','serverchan','pushplus'],'企业协作'=>['ding','ding_app','wework','wework_app','feishu','feishu_app']] as $group=>$keys)
<h5 class="sf-section">{{ $group }}</h5>
<div class="sf-types">
@foreach($keys as $key)
<button type="button" data-act="choose" data-provider="{{ $key }}">{{ $key==='scheme'?'URL Scheme':($key==='sms'?'短信':$provider::PROVIDERS[$key][0]) }}</button>
@endforeach
</div>
@endforeach
</dialog>
@endif
<dialog id="sf-dialog" aria-labelledby="sf-caption">
<form id="sf-editor" class="sf-editor" autocomplete="off">
<header class="sf-flex sf-spread"><h4 id="sf-caption"></h4>
<button type="button" class="btn btn-light" data-act="cancel" aria-label="关闭"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="pointer-events:none"><path d="M4 4L14 14M14 4L4 14"/></svg></button></header>
<div class="sf-body">
<div class="alert alert-danger sf-form-error" hidden role="alert"></div>
@if($isChannel)<h5 class="sf-section">基础信息</h5>@endif
<div class="sf-grid">
<label class="sf-field">{{ $isChannel?'通道名称':'规则别名' }}<input name="name" class="form-control" maxlength="48" @required($isChannel) placeholder="{{ $isChannel?'例如：运营通知':'选填' }}"></label>
@if($isChannel)
<input type="hidden" name="provider">
<div class="sf-field">通道类型<div class="sf-flex"><strong id="sf-provider"></strong>
<button type="button" data-act="reselect" class="btn btn-sm btn-link">重新选择</button></div></div>
@else
<label class="sf-field" @if($type==='notification') hidden @endif>匹配卡槽<select name="slot" class="form-control"><option value="-1">不限卡槽</option><option value="0">SIM-1</option><option value="1">SIM-2</option></select></label>
@endif
</div>
@if($isChannel)
<div class="sf-grid">
@foreach(['target','key','secret','agent'] as $field)
<label class="sf-field"><span></span><input class="form-control" type="{{ in_array($field,['key','secret'])?'password':($field==='agent'?'number':'text') }}" name="{{ $field }}" autocomplete="new-password"></label>
@endforeach
</div>
<button type="button" data-act="sender" class="btn btn-sm btn-light" hidden>插入发件人</button>
<div class="sf-note" id="sf-channel-tip"></div>
<h5 class="sf-section">发送设置</h5>
<div id="sf-channel-options" class="sf-grid"></div>
<button type="button" data-act="check" class="btn btn-outline-primary">检查配置</button> <span id="sf-checked" role="status"></span>
<div class="sf-note" id="sf-key-hint">编辑时密钥留空沿用旧值。更换接收方或类型须重新填写。请勿在地址中填写访问密钥。</div>
@else
<div class="sf-field">发送通道</div>
<div class="sf-flex">
<input id="sf-search" type="search" class="form-control w-auto" placeholder="搜索通道" @if($type==='call') hidden @endif>
<select class="form-control w-auto" id="sf-dest" aria-label="选择通道">
@foreach($choices as $key=>$label)
<option value="{{ $key }}">{{ $label }}</option>
@endforeach
</select>
<button type="button" class="btn btn-outline-primary" data-act="addChannel">加入</button>
<div id="sf-selected" class="sf-flex"></div>
</div>
<label class="sf-field">发送方式<select name="logic" class="form-control"><option value="all">依次发送全部</option><option value="success">成功后停止</option><option value="failure">失败后停止</option></select></label>
<label class="sf-field">匹配字段<select name="mode" class="form-control"><option value="all">全部</option><option value="and">所有条件同时满足</option><option value="or">满足任一条件</option></select></label>
<div id="sf-criteria" hidden><div id="sf-lines"></div><button type="button" class="btn btn-light btn-sm" data-act="addLine">＋ 添加匹配条件</button></div>
<label class="sf-field"><input name="use_template" type="checkbox"> 启用自定义模板</label>
<div hidden id="sf-template"><textarea name="template" rows="3" maxlength="1024" class="form-control" placeholder="{source} · {content}"></textarea>
<div class="sf-note">点击插入变量</div>
@foreach($schema::TAGS as $tag)
<button class="btn btn-sm btn-light" type="button" data-tag="{{ $tag }}">{{ $tag }}</button>
@endforeach
</div>
<label class="sf-field"><input name="use_replace" type="checkbox"> 正则替换正文</label>
<div id="sf-replace" class="sf-grid" hidden><input name="pattern" class="form-control" placeholder="正则表达式，不带分隔符"><input name="replacement" class="form-control" placeholder="替换内容，留空删除，支持 $1"></div>
<div class="sf-field">免打扰 · {{ $policy['zone']??config('app.timezone') }}</div>
<div class="sf-flex"><input name="start" type="time" value="00:00" class="form-control w-auto" required> 至 <input name="end" type="time" value="00:00" class="form-control w-auto" required>
@foreach(['一','二','三','四','五','六','日'] as $n=>$day)
<label><input type="checkbox" name="days" value="{{ $n+1 }}"> 周{{ $day }}</label>
@endforeach
</div>
<p class="sf-note">结束早于开始表示跨天，以开始日为准。不选星期表示每天。起止相同仅限制所选整天，未选星期时不限制。</p>
<details><summary>模拟测试 · 不保存、不发送</summary>
<div class="sf-grid mt-1">
<input name="source" class="form-control" placeholder="模拟来源">
<input name="uid" type="number" min="0" class="form-control" placeholder="模拟应用 UID" @if($type!=='notification') hidden @endif>
<input name="title" class="form-control" placeholder="模拟通知标题" @if($type!=='notification') hidden @endif>
<select name="call_type" class="form-control" @if($type!=='call') hidden @endif><option>来电</option><option>去电</option><option>未接</option><option>拒接</option><option>拦截</option></select>
<select name="sample_slot" class="form-control"><option value="0">SIM-1</option><option value="1">SIM-2</option><option value="-1">未知</option></select>
<input name="time" type="datetime-local" class="form-control"></div>
<textarea class="form-control" name="content" placeholder="模拟正文"></textarea>
<button type="button" data-act="test" class="btn btn-outline-primary mt-1">测试当前规则</button>
<pre id="sf-result" aria-live="polite"></pre></details>
@endif
</div>
<footer class="sf-flex sf-spread">
<label><input type="checkbox" name="enabled" checked> 启用{{ $isChannel?'通道':$schema::TYPES[$type].'规则' }}</label>
<div class="sf-flex"><button class="btn btn-light" type="button" data-act="cancel">取消</button><button type="submit" class="btn btn-primary">保存并等待同步</button></div>
</footer>
</form>
</dialog>
<script>
(function(){
const root=document.querySelector('#sf-rules'), find=s=>root.querySelector(s), form=find('#sf-editor'), field=k=>form.elements.namedItem(k);
const dialog=find('#sf-dialog');
dialog.oncancel=e=>{if(pending)e.preventDefault()};
dialog.onclose=()=>{if(!dialog.open){form.reset();find('.sf-form-error').hidden=true}};
const optionFields=@json($optionFields);
function configure(provider,values={}){
 find('[data-act=sender]').hidden=provider!=='sms';
 find('#sf-channel-tip').textContent=({
  sms:'{sender} 代表原短信发件号码。请在手机确认发送。多个号码时先选择一个接收方。',
  scheme:'用 {content} 插入正文。手机确认后打开应用链接。',
  socket:'只支持加密的 TCP 连接。使用公网域名和端口。',
  email:'通过 服务端 邮件服务发送，服务器与账号沿用站点设置。',
  webhook:'仅支持 HTTPS，访问令牌请单独填写。',
  telegram:'群组使用聊天 ID。发送到指定话题时填写话题 ID。'
 })[provider]||'';
 const area=find('#sf-channel-options');area.replaceChildren();
 for(const [key,[caption,initial,kind,hint]] of Object.entries(optionFields[provider])){
  const label=document.createElement('label');label.className='sf-field';
  const value=values[key]??initial;
  const input=typeof kind==='object'?options(kind,String(value)):document.createElement('input');
  input.dataset.option=key;
  if(kind==='checkbox'){
   input.type='checkbox';input.checked=value===true;label.append(input,' '+caption);
  }else{
   if(typeof kind==='string'){
    input.className='form-control';input.maxLength=320;
    input.type=kind==='https'?'url':'text';
    if(['number','ttl','priority'].includes(kind))input.inputMode='numeric';
   }
   input.value=String(value);label.append(caption,input);
  }
  if(hint){const note=document.createElement('div');note.className='sf-note';note.textContent=hint;label.append(note)}
  area.append(label)
 }
}
const rows=@json($rows),isChannel=@json($isChannel),providers=@json($provider::PROVIDERS),choices=@json($choices);
const fields=@json($schema::FIELDS[$type]),ops=@json($schema::OPS);
const base={revision:@json($policy['global_revision']),type:@json($type)};
let editId=null, selected=[],pending=false;
const picker=find('#sf-picker');
function showStatus(status){
 const visible=status==='disabled'?'disabled':'enabled';
 root.querySelectorAll('[data-status]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.status===visible)));
 let count=0;
 root.querySelectorAll('[data-state]').forEach(row=>{
  row.hidden=row.dataset.state!==visible;
  if(!row.hidden)count++;
 });
 const empty=find('#sf-empty');
 empty.hidden=count>0;
 empty.textContent=visible==='enabled'?'暂无已启用的通道':'暂无已禁用的通道';
}
if(isChannel)showStatus(new URL(location.href).searchParams.get('status'));
@include('sfs::webhook-script')
function error(msg){
 if(hook?.open){hook.querySelector('[role=status]').textContent=msg;return}
 const el=find(dialog.open?'.sf-form-error':'.sf-error');el.hidden=!msg;el.textContent=msg;if(msg)el.scrollIntoView({block:'center'})}
async function post(action,data){
 if(pending)return;
 pending=true;error('');
 try{
  const res=await fetch(@json(admin_url('sms-forwarder/'.$page)),{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':@json(csrf_token())},body:JSON.stringify({...base,...data,action,_token:@json(csrf_token())})});
  const reply=await res.json().catch(()=>({}));
  if(action==='channel_check' && res.ok && reply.checked){(hook?.open?hook.querySelector('[role=status]'):find('#sf-checked')).textContent='字段格式正确，未发送消息';return}
  if(!res.ok||(!reply.revision&&action!=='test')||(action==='test'&&reply.matched===undefined))throw Error(reply.message||'保存失败，请刷新页面后重试');
  if(action==='test')find('#sf-result').textContent=reply.matched?'已匹配\n'+reply.output:'未匹配，请检查条件、启用状态和免打扰时段';
  else {
   const status=action==='channel_save'?(data.enabled?'enabled':'disabled'):find('[data-status][aria-pressed=true]')?.dataset.status;
   const url=new URL(@json($returnUrl),location.href);
   if(isChannel)url.searchParams.set('status',status);
   if(url.href===location.href)location.reload();else location.replace(url.href);
  }
 }catch(e){error(e.message)}finally{pending=false}
}
function options(map,value){
 const s=document.createElement('select');s.className='form-control';
 Object.entries(map).forEach(([k,v])=>s.add(new Option(v,k,false,k===value)));return s
}
function addLine(c={}){
 const lines=find('#sf-lines'); if(lines.children.length>=10)return;
 const div=document.createElement('div');div.className='sf-condition';
 const input=document.createElement('input'); input.value=c.value||'';input.className='form-control';input.placeholder=base.type==='call'?'号码或来电、去电、未接、拒接、拦截':'匹配内容';
 const del=document.createElement('button');del.type='button';del.className='btn btn-light';del.textContent='移除';del.onclick=()=>div.remove();
 div.append(options(fields,c.field),options(ops,c.op),input,del);lines.append(div)
}
function renderChannels(){
 const dest=find('#sf-selected');dest.replaceChildren();
 selected.forEach((id,i)=>{const b=document.createElement('button');b.type='button';b.className='btn btn-sm btn-light';b.textContent=(i+1)+' · '+choices[id]+' ×';b.onclick=()=>{selected.splice(i,1);renderChannels()};dest.append(b)})
}
function refresh(){
 if(isChannel){
  const labels=providers[field('provider').value];
  find('#sf-key-hint').hidden=!labels[2];
  find('#sf-provider').textContent=labels[0];
  ['target','key','secret','agent'].forEach((k,i)=>{const input=field(k),label=labels[i+1];input.parentNode.hidden=!label;input.disabled=!label;input.previousElementSibling.textContent=label||'';input.required=k==='target'||(k==='agent'&&!!label)});
  return
 }
 find('#sf-criteria').hidden=field('mode').value==='all';
 if(!find('#sf-criteria').hidden&&!find('#sf-lines').children.length)addLine();
 find('#sf-template').hidden=!field('use_template').checked;find('#sf-replace').hidden=!field('use_replace').checked
}
function edit(row={}){
 if(isChannel&&row.provider==='webhook')return openHook(row);
 error('');find('.sf-form-error').hidden=true;form.reset();editId=row.id||null;form.querySelectorAll('details').forEach(d=>d.open=false);
 find('#sf-caption').textContent=(editId?'编辑':(isChannel?'新增':'添加'))+(isChannel?'通道':@json($schema::TYPES[$type])+'规则');
 for(const k of ['name','provider','target','agent','slot','logic','mode','template','pattern','replacement','start','end'])if(field(k)&&row[k]!=null)field(k).value=row[k];
 field('enabled').checked=row.enabled!==false;
 if(isChannel){configure(row.provider,row.options);find('#sf-checked').textContent=''}
 if(!isChannel){
  find('#sf-result').textContent='';find('#sf-lines').replaceChildren();(row.conditions||[]).forEach(addLine);
  find('#sf-search').dispatchEvent(new Event('input'));selected=[...(row.channels||(base.type==='call'?['local']:[]))];renderChannels();
  field('use_template').checked=!!row.template;field('use_replace').checked=!!row.pattern;
  form.querySelectorAll('[name=days]').forEach(e=>e.checked=(row.days||[]).includes(+e.value));
 }
 refresh();dialog.showModal();find('.sf-body').scrollTop=0;field('name').focus()
}
function save(test){
 const d=Object.fromEntries(new FormData(form));d.id=editId;d.enabled=field('enabled').checked;
 if(isChannel){
  d.options={};
  for(const el of form.querySelectorAll('[data-option]'))d.options[el.dataset.option]=el.type==='checkbox'?el.checked:el.value;
  return post(test?'channel_check':'channel_save',d)
 }
 d.days=Array.from(form.querySelectorAll('[name=days]:checked'),e=>+e.value);
 if(!selected.length)return error('请选择发送通道并点击加入');
 d.channels=selected;d.use_template=field('use_template').checked;d.use_replace=field('use_replace').checked;
 d.conditions=d.mode==='all'?[]:Array.from(find('#sf-lines').children,row=>{const [a,b,c]=row.children;return {field:a.value,op:b.value,value:c.value}});
 if(test)d.sample={uid:d.uid,source:d.source,content:d.content,title:d.title,call_type:d.call_type,slot:d.sample_slot,time:d.time};
 for(const key of ['uid','source','content','title','call_type','sample_slot','time'])delete d[key];
 return post(test?'test':'save',d)
}
if(!isChannel)find('#sf-search').oninput=e=>{
 const dest=find('#sf-dest'),term=e.target.value.toLowerCase();
 for(const o of dest.options)o.hidden=!o.text.toLowerCase().includes(term);
 dest.selectedIndex=Array.from(dest.options).findIndex(o=>!o.hidden);
};
if(isChannel)form.oninput=()=>find('#sf-checked').textContent='';
form.onsubmit=e=>{e.preventDefault();save(false)};
form.onchange=refresh;
root.addEventListener('click',e=>{
 const b=e.target.closest('button[data-act],button[data-tag]');if(!b)return;
 if(b.dataset.tag){const f=field('template');f.setRangeText(b.dataset.tag,f.selectionStart,f.selectionEnd,'end');f.focus();return}
 const act=b.dataset.act,row=rows[b.parentNode.dataset.index];
 switch(act){
  case 'sender':{
   const input=field('target');
   const numbers=input.value.split(',').map(v=>v.trim()).filter(Boolean);
   if(!numbers.includes('{sender}'))numbers.push('{sender}');
   input.value=numbers.join(',');input.dispatchEvent(new Event('input',{bubbles:true}));input.focus();return
  }
  case 'status':return showStatus(b.dataset.status);
  case 'new':if(!isChannel)return edit();picker.showModal();picker.scrollTop=0;return;
  case 'dismiss':return picker.close();
  case 'reselect':if(!pending)picker.showModal();return;
  case 'choose':{
   const provider=b.dataset.provider;
   picker.close();
   if(provider==='webhook'&&dialog.open){
    const current={id:editId,name:field('name').value,enabled:field('enabled').checked};
    dialog.close();return openHook(current)
   }
   if(!dialog.open)return edit({provider});
   if(field('provider').value!==provider){
    for(const k of ['key','secret','target','agent'])field(k).value='';
    field('provider').value=provider;configure(provider);find('#sf-checked').textContent='';error('');refresh();
   }
   field('target').focus();return
  }
  case 'edit':return edit(row);
  case 'cancel':if(!pending)dialog.close();return;
  case 'addLine':return addLine();
  case 'check':
  case 'test':return save(true);
  case 'sources':return post(act,{sources:find('#sf-sources').value});
  case 'addChannel':{const id=find('#sf-dest').value;if(id&&!selected.includes(id)){if(id==='local'||selected.includes('local'))selected=[];selected.push(id);renderChannels()}return}
  case 'reset':if(confirm('移除本类所有规则并恢复原有策略？'))post(act,{});return;
  case 'delete':if(!confirm('确定删除此项？'))return;
 }
 if(row)post((isChannel?'channel_':'')+act,{id:row.id})
})
})();
</script>
</div>
