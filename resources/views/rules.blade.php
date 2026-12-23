@php
    $schema=\Chencongbao\SmsForwarderService\ForwardRule::class;
    $provider=\Chencongbao\SmsForwarderService\ForwardChannel::class;
    $channels=$provider::summaries($policy);
    $optionFields=[];
    if ($page==='channels') foreach (array_keys($provider::PROVIDERS) as $key) {
        $optionFields[$key]=\Chencongbao\SmsForwarderService\ChannelOptions::fields($key);
    }
    $isChannel=$page==='channels';
    $channelForms=$isChannel ? \Chencongbao\SmsForwarderService\ChannelForms::definitions() : [];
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
#sf-rules .sf-panel strong,#sf-rules .sf-tabs :is(button,a){font-size:16px}
#sf-rules #sf-empty{font-size:15px;padding:32px 0}
#sf-rules .sf-panel{background:var(--white,#fff);border:1px solid var(--line);border-radius:10px;margin:0 0 12px;padding:14px 18px}
#sf-rules .sf-flex{display:flex;align-items:center;flex-wrap:wrap;gap:10px}
#sf-rules .sf-spread{justify-content:space-between}
#sf-rules .sf-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(260px,100%),1fr));gap:12px}
#sf-rules .sf-field{display:block;margin:10px 0;font-weight:500}
#sf-rules .form-control{height:auto;min-height:42px;margin-top:4px}
#sf-rules .sf-note{color:#52637a;font-size:14px;overflow-wrap:anywhere}
#sf-rules .sf-row{padding:14px 0;border-top:1px solid var(--line);overflow-wrap:anywhere}
#sf-rules .sf-tabs a{text-decoration:none;font-size:16px}
#sf-dialog .sf-radio{display:flex;flex-wrap:wrap;align-items:center;gap:10px 16px;margin:12px 0}
#sf-dialog .sf-radio label{display:inline-flex;align-items:center;gap:5px;margin:0;cursor:pointer}
#sf-dialog input[type=radio]{width:16px;height:16px;accent-color:#5063ad;margin:0}
#sf-dialog .sf-condition.sf-single{grid-template-columns:minmax(0,1fr)}
#sf-rules input[type=checkbox]{vertical-align:middle;accent-color:#2368cf}
#sf-rules [hidden]{display:none!important}
#sf-rules .sf-condition{display:grid;grid-template-columns:1fr 1fr 2fr auto;gap:8px;margin-bottom:8px}
#sf-rules pre{white-space:pre-wrap;overflow-wrap:anywhere}
#sf-rules .sf-tabs{display:flex;gap:20px;flex-wrap:wrap}
#sf-rules .sf-tabs :is(button,a){background:none;border:none;border-bottom:2px solid transparent;padding:8px 3px;cursor:pointer;color:inherit}
#sf-rules .sf-tabs :is(button[aria-pressed=true],a[aria-current]){color:#5063ad;border-color:currentColor;font-weight:600}
#sf-rules .sf-tabs small{display:inline-block;min-width:22px;padding:0 6px;background:#edf0f7;border-radius:12px;font-size:13px;margin-left:6px}
#sf-picker{width:min(560px,96vw);max-height:90vh;border:0;border-radius:16px;padding:0;text-align:center;background:var(--white,#fff)}
#sf-picker #sf-picker-title{padding:18px 8px;font-size:18px;color:#555f70}
#sf-picker .sf-types{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:1px;background:var(--line);border-block:1px solid var(--line)}
#sf-picker .sf-types button,#sf-picker [data-act=dismiss]{border:0;background:var(--white,#fff);cursor:pointer;color:#55657c}
#sf-picker .sf-types button{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;padding:14px 3px;min-height:110px;overflow-wrap:anywhere;font-size:14px;line-height:1.35}
#sf-picker img{width:46px;height:46px;object-fit:contain}
#sf-picker [data-act=dismiss]{width:100%;padding:13px;font-size:17px}
@media(max-width:480px){#sf-picker .sf-types button{font-size:12px;min-height:96px;gap:7px}#sf-picker img{width:38px;height:38px}}
#sf-picker .sf-types button:is(:hover,:focus-visible){color:#5063ad;border-color:currentColor;background:#f1f8ff}
#sf-dialog{width:min(520px,96vw);max-width:96vw;max-height:92dvh;padding:0;border:0;border-radius:12px;background:#edf2f5;color:#303942;box-shadow:0 20px 64px #14263a40}
#sf-picker::backdrop,#sf-dialog::backdrop{background:rgba(17,30,48,.46)}
body:has(#sf-rules dialog[open]){overflow:hidden}
#sf-dialog .sf-editor{display:flex;flex-direction:column;max-height:92vh;max-height:92dvh;margin:0}
#sf-rules dialog h4{margin:0;font-size:19px;font-weight:600}
#sf-rules dialog [aria-label="关闭"]{display:inline-grid;place-items:center;width:40px;height:40px;flex:none;padding:0!important;border-radius:50%}
#sf-rules dialog .sf-section{margin:20px 0 6px;font-weight:600;font-size:16px;display:flex;align-items:center;gap:9px}
#sf-rules dialog .sf-section:before{content:"";width:4px;height:18px;background:#3978ca;border-radius:3px}
#sf-dialog header{position:relative;flex:none;text-align:center;background:#269edf;color:white;padding:8px;font-size:21px;line-height:1.4}
#sf-dialog header small{display:block;font-size:14px}
#sf-dialog header button{position:absolute;right:10px;top:50%;transform:translateY(-50%);background:transparent;color:white;border:0;cursor:pointer}
#sf-dialog header button:is(:hover,:focus-visible){background:rgba(255,255,255,.2)}
#sf-dialog .sf-body{padding:10px;min-height:0;overflow:auto;overscroll-behavior:contain}
#sf-dialog .sf-body>div:not(.alert),#sf-dialog .sf-body>label{display:block;padding:13px;background:#fff;border-radius:10px;margin:0 0 6px}
#sf-dialog .sf-body>.sf-radio,#sf-dialog .sf-body>label.sf-inline{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
#sf-dialog strong,#sf-dialog .sf-inline{font-size:16px;color:#626c74;font-weight:600}
#sf-dialog .sf-radio strong{flex-basis:100%}
#sf-dialog .sf-radio label,#sf-dialog .sf-flex label{margin:0;font-size:14px;font-weight:400}
#sf-dialog .sf-inline{justify-content:space-between;cursor:pointer}
#sf-dialog .sf-inline .form-control{flex:1}
#sf-dialog .sf-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
#sf-rules #sf-dialog .form-control{min-width:0;max-width:100%;font-size:14px;min-height:36px;padding:6px 4px;border:0;border-radius:0;border-bottom:1px solid #b4c1ce;box-shadow:none;background-color:white}
#sf-rules #sf-dialog .form-control:focus{border-color:#269edf;box-shadow:0 1px #269edf}
#sf-dialog input[role=switch]{appearance:none;position:relative;flex:none;width:44px;height:24px;padding:0;margin:0;border:0;border-radius:16px;background:#dfe1e2;cursor:pointer}
#sf-dialog input[role=switch]:after{content:"";position:absolute;left:2px;top:2px;width:20px;height:20px;border-radius:50%;background:#f4f4f4}
#sf-dialog input[role=switch]:checked{background:#d6efff}
#sf-dialog input[role=switch]:checked:after{transform:translateX(20px);background:#269edf}
#sf-dialog #sf-selected:not(:empty),#sf-dialog #sf-logic,#sf-dialog .sf-days{margin-top:10px}
#sf-dialog #sf-dest{flex:1}
#sf-dialog .sf-days{justify-content:space-between;gap:6px}
#sf-dialog .sf-days input{appearance:none;width:15px;height:15px;border:1px solid #b4c1ce;border-radius:50%;margin:0 3px 0 0}
#sf-dialog .sf-days input:checked{border:4px solid #269edf}
#sf-dialog #sf-result{white-space:pre-wrap;overflow-wrap:anywhere;margin:6px 0 0}
#sf-dialog footer{display:flex;flex:none;gap:10px;padding:4px 14px 14px}
#sf-dialog footer button{flex:1;display:flex;align-items:center;justify-content:center;gap:7px;height:38px;border:0;border-radius:5px;background:#788994;color:white;font-size:16px}
#sf-dialog footer button:nth-child(2){background:#258dcc}
#sf-dialog footer button:last-child{background:#0b9689}
#sf-dialog footer button:hover{filter:brightness(.93)}
#sf-dialog button svg{pointer-events:none}
@media(max-width:480px){#sf-dialog .sf-grid{grid-template-columns:1fr}#sf-dialog footer button{font-size:14px}}
#sf-rules .sf-error{position:sticky;top:6px;z-index:10}
@media(max-width:680px){#sf-rules .sf-condition{grid-template-columns:1fr 1fr}}
#sf-rules .sf-tabs :is(button[aria-pressed=true],a[aria-current]) small{background:#e4e9ff}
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
<nav class="sf-tabs" aria-label="规则类型">
@foreach($schema::TYPES as $k=>$name)
<a href="{{ $link('rules',$k) }}" @if($type===$k) aria-current="page" @endif>{{ $name }}<small>{{ count($policy['forward'][$k]??[]) }}</small></a>
@endforeach
</nav>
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
本类配置规则后替代旧卡槽和关键词筛选，按顺序使用首条命中规则。通道按选择顺序执行。手机执行通道仅在手机日志中点按确认，不可与其他通道混用。后台投递会在 服务端 保存原文，模板和替换作用于发送内容。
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
<div class="sf-note">@if($type!=='notification'){{ $row['slot']===-1?'不限卡槽':'SIM-'.($row['slot']+1) }} · @endif{{ ['all'=>'全部','and'=>'全部条件','or'=>'任一条件'][$row['mode']] }} → {{ implode(' → ',array_map(fn($id)=>$choices[$id]??'不可用',$row['channels'])) }}</div>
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
@include('sfs::channel-form')
<dialog id="sf-picker" aria-labelledby="sf-picker-title">
<h4 id="sf-picker-title">请选择发送通道类型</h4>
<div class="sf-types">
@foreach($channelForms as $key=>$definition)
<button type="button" data-act="choose" data-provider="{{ $key }}"><img alt="" src="{{ \Chencongbao\SmsForwarderService\ChannelForms::icon($key) }}"><span>{{ $definition['name'] }}</span></button>
@endforeach
</div>
<button type="button" data-act="dismiss">关闭</button>
</dialog>
@else
<dialog id="sf-dialog" aria-labelledby="sf-caption">
<form id="sf-editor" class="sf-editor" autocomplete="off">
<header><button type="button" data-act="cancel" aria-label="关闭" title="关闭"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 5l14 14M19 5L5 19"/></svg></button>
<span id="sf-caption">{{ $schema::TYPES[$type] }}转发规则</span><small id="sf-subtitle">添加转发规则</small></header>
<div class="sf-body">
<div class="alert alert-danger sf-form-error" hidden role="alert"></div>
<label class="sf-inline">规则别名<input name="name" class="form-control" maxlength="64" placeholder="可选，例：快递验证码转发到钉钉"></label>
<div @if($type==='call') hidden @endif>
<div class="sf-flex"><strong>发送通道</strong>
<input id="sf-search" type="search" class="form-control" style="flex:1" placeholder="下拉选择，关键字模糊匹配" aria-label="搜索发送通道"></div>
<div class="sf-flex"><select class="form-control" id="sf-dest" aria-label="选择通道">
@foreach($choices as $key=>$label)
<option value="{{ $key }}">{{ $label }}</option>
@endforeach
</select>
<button type="button" class="btn btn-outline-primary" data-act="addChannel">加入</button>
<div id="sf-selected" class="sf-flex"></div>
</div>
<div id="sf-logic" class="sf-radio" hidden><strong>执行逻辑</strong>
@foreach(['all'=>'全部执行','failure'=>'失败即止','success'=>'成功即止'] as $key=>$label)
<label><input type="radio" name="logic" value="{{ $key }}" @checked($key==='all')>{{ $label }}</label>
@endforeach
</div>
</div>
@if($type==='notification')
<input type="hidden" name="slot" value="-1">
@else
<div class="sf-radio" role="group" aria-label="匹配卡槽"><strong>匹配卡槽</strong>
@foreach([-1=>'不限卡槽',0=>'SIM-1',1=>'SIM-2'] as $index=>$slotLabel)
<label><input type="radio" name="slot" value="{{ $index }}" @checked($index===-1)>{{ $slotLabel }}</label>
@endforeach
</div>
@endif
<div class="sf-radio" role="group" aria-label="匹配字段"><strong>匹配字段</strong>
@foreach(['all'=>'全部'] + $schema::FIELDS[$type] + ['multi'=>'多重匹配'] as $key=>$label)
<label><input type="radio" name="match_field" value="{{ $key }}" @checked($key==='all')>{{ ['source'=>$type==='notification'?'APP包名':'手机号','uid'=>'UID'][$key]??$label }}</label>
@endforeach
</div>
<select name="mode"  class="form-control mb-1" aria-label="多重匹配方式" hidden><option value="and">所有条件同时满足</option><option value="or">满足任一条件</option></select>
<div id="sf-criteria" hidden>
<div class="sf-radio" id="sf-operators"><strong>匹配模式</strong>
@foreach(['eq'=>'是','has'=>'包含','lacks'=>'不包含','start'=>'开头','end'=>'结尾','regex'=>'正则匹配','ne'=>'不等于'] as $op=>$label)
<label><input type="radio" name="single_op" value="{{ $op }}">{{ $label }}</label>
@endforeach
<strong>匹配的值</strong></div>
<div id="sf-lines"></div><button type="button" class="btn btn-light btn-sm" data-act="addLine">＋ 添加匹配条件</button></div>
<label class="sf-inline">启用自定义模版<input name="use_template" type="checkbox" role="switch"></label>
<div hidden id="sf-template"><textarea name="template" rows="3" maxlength="1024" class="form-control" placeholder="{source} · {content}"></textarea>
<div class="sf-note">点击插入变量</div>
@foreach($schema::TAGS as $tag)
<button class="btn btn-sm btn-light" type="button" data-tag="{{ $tag }}">{{ $tag }}</button>
@endforeach
</div>
<label class="sf-inline">启用正则替换内容<input name="use_replace" type="checkbox" role="switch"></label>
<div id="sf-replace" class="sf-grid" hidden><input name="pattern" class="form-control" placeholder="正则表达式，不带分隔符"><input name="replacement" class="form-control" placeholder="替换内容，留空删除，支持 $1"></div>
<label class="sf-inline">启用该条转发规则<input type="checkbox" role="switch" name="enabled" checked></label>
<div><div class="sf-flex"><strong>免打扰(禁用转发)时间段</strong>
<input name="start" aria-label="开始时间" type="time" value="00:00" class="form-control w-auto" required> ~ <input name="end" aria-label="结束时间" type="time" value="00:00" class="form-control w-auto" required></div>
<div class="sf-flex sf-days">
@foreach(['一','二','三','四','五','六','日'] as $n=>$day)
<label><input type="checkbox" name="days" value="{{ $n+1 }}"> 周{{ $day }}</label>
@endforeach
</div>
<p class="sf-note">结束早于开始表示跨天，以开始日为准。不选星期表示每天。起止相同仅限制所选整天，未选星期时不限制。</p>
</div>
<div id="sf-sample" hidden><strong>模拟测试 · 不保存、不发送</strong>
<div class="sf-grid mt-1">
<input name="source" class="form-control" placeholder="{{ $type==='notification'?'模拟应用包名':'模拟手机号' }}">
<input name="uid" type="number" min="0" class="form-control" placeholder="模拟应用 UID" @if($type!=='notification') hidden @endif>
<input name="title" class="form-control" placeholder="模拟通知标题" @if($type!=='notification') hidden @endif>
<select name="call_type" class="form-control" @if($type!=='call') hidden @endif><option>来电</option><option>去电</option><option>未接</option><option>拒接</option><option>拦截</option></select>
<select name="sample_slot" @if($type==='notification') hidden @endif class="form-control"><option value="0">SIM-1</option><option value="1">SIM-2</option><option value="-1">未知</option></select>
<input name="time" type="datetime-local" class="form-control"></div>
<textarea class="form-control" name="content" placeholder="{{ $type==='notification'?'模拟通知内容':'模拟短信内容' }}" @if($type==='call') hidden @endif></textarea>
<button type="button" data-act="test" class="btn btn-outline-primary mt-1">测试当前规则</button>
<pre id="sf-result" aria-live="polite"></pre></div>
</div>
<footer>
@foreach(['cancel'=>['丢弃','M6 6l12 12M18 6L6 18'],'save'=>['保存','M4 3h13l4 4v14H3V3h1M8 3v6h8V3M8 21v-7h8v7'],'sample'=>['测试','M9 3h6M10 3v7L4 20h16l-6-10V3M8 14h8']] as $act=>$item)
<button type="{{ $act==='save'?'submit':'button' }}" @if($act!=='save') data-act="{{ $act }}" @endif><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $item[1] }}"/></svg>{{ $item[0] }}</button>
@endforeach
</footer>
</form>
</dialog>
@endif
<script>
(function(){
const root=document.querySelector('#sf-rules'), find=s=>root.querySelector(s), form=find('#sf-editor'), field=k=>form.elements.namedItem(k);
const dialog=find('#sf-dialog');
if(dialog)dialog.oncancel=e=>{if(pending)e.preventDefault()};
if(dialog)dialog.onclose=()=>{if(!dialog.open){form.reset();find('.sf-form-error').hidden=true}};
const optionFields=@json($optionFields);
const rows=@json($rows),isChannel=@json($isChannel),choices=@json($choices);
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
const channelForms=@json($channelForms);
@include('sfs::channel-form-script')
@include('sfs::phone-channel-script')
function error(msg){
 if(nativeDialog?.open){nativeDialog.querySelector('[role=status]').textContent=msg;return}
 if(hook?.open){hook.querySelector('[role=status]').textContent=msg;return}
 const el=find(dialog?.open?'.sf-form-error':'.sf-error');el.hidden=!msg;el.textContent=msg;if(msg)el.scrollIntoView({block:'center'})}
async function post(action,data){
 if(pending)return;
 pending=true;error('');
 try{
  const res=await fetch(@json(admin_url('sms-forwarder/'.$page)),{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':@json(csrf_token())},body:JSON.stringify({...base,...data,action,_token:@json(csrf_token())})});
  const reply=await res.json().catch(()=>({}));
  if(action==='channel_check' && res.ok && reply.checked){(nativeDialog?.open?nativeDialog.querySelector('[role=status]'):hook?.open?hook.querySelector('[role=status]'):find('.sf-error')).textContent='字段格式正确，未发送消息';return}
  if(!res.ok||(!reply.revision&&action!=='test')||(action==='test'&&reply.matched===undefined))throw Error(reply.message||'保存失败，请刷新页面后重试');
  if(action==='test'){find('#sf-result').textContent=reply.matched?'已匹配\n'+reply.output:'未匹配，请检查条件、启用状态和免打扰时段';find('#sf-result').scrollIntoView({block:'nearest'})}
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
 find('#sf-logic').hidden=selected.length<2;
 const dest=find('#sf-selected');dest.replaceChildren();
 selected.forEach((id,i)=>{const b=document.createElement('button');b.type='button';b.className='btn btn-sm btn-light';b.textContent=(i+1)+' · '+choices[id]+' ×';b.onclick=()=>{selected.splice(i,1);renderChannels()};dest.append(b)})
}
function refresh(){
 const key=field('match_field').value,multi=key==='multi',lines=find('#sf-lines');
 find('#sf-criteria').hidden=key==='all';
 field('mode').hidden=!multi;
 find('#sf-operators').hidden=multi;
 find('[data-act=addLine]').hidden=!multi;
 if(key!=='all'&&!lines.children.length)addLine();
 Array.from(lines.children).forEach((row,i)=>{
  const [kind,op,input,remove]=row.children;
  if(!multi&&key!=='all'&&i===0)kind.value=key;
  row.hidden=!multi&&i>0;
  row.classList.toggle('sf-single',!multi);
  kind.hidden=op.hidden=remove.hidden=!multi;
  if(!multi&&i===0)field('single_op').value=op.value;
  input.placeholder=(multi?kind.value:key)==='call_type'?'来电、去电、未接、拒接、拦截':'请输入'+(fields[multi?kind.value:key]||'匹配内容');
 });
 find('#sf-template').hidden=!field('use_template').checked;find('#sf-replace').hidden=!field('use_replace').checked
}
function edit(row={}){
 if(isChannel){
  if(!row.id||row.execution==='phone')return openPhone(row);
  if(confirm('切换为手机执行？保存后服务端不再代发，需在手机重新填写凭据。点取消可继续编辑原通道。'))return openPhone(row);
  nativeDialog.querySelector('[value=check]').textContent='检查配置';
  return row.provider==='webhook'?openHook(row):openNative(row);
 }
 error('');find('.sf-form-error').hidden=true;form.reset();editId=row.id||null;form.querySelectorAll('details').forEach(d=>d.open=false);
 find('#sf-subtitle').textContent=editId?'编辑转发规则':'添加转发规则';
 find('#sf-sample').hidden=true;
 for(const k of ['name','provider','target','agent','slot','logic','mode','template','pattern','replacement','start','end'])if(field(k)&&row[k]!=null)field(k).value=row[k];
 field('enabled').checked=row.enabled!==false;
 if(!isChannel){
  const conditions=row.conditions||[];
  field('match_field').value=!conditions.length?'all':conditions.length===1?conditions[0].field:'multi';
  field('mode').value=row.mode==='or'?'or':'and';
  find('#sf-result').textContent='';find('#sf-lines').replaceChildren();(row.conditions||[]).forEach(addLine);
  find('#sf-search').dispatchEvent(new Event('input'));selected=[...(row.channels||(base.type==='call'?['local']:[]))];renderChannels();
  field('use_template').checked=!!row.template;field('use_replace').checked=!!row.pattern;
  form.querySelectorAll('[name=days]').forEach(e=>e.checked=(row.days||[]).includes(+e.value));
 }
 refresh();dialog.showModal();find('.sf-body').scrollTop=0;field('name').focus()
}
function save(test){
 const d=Object.fromEntries(new FormData(form));d.id=editId;d.enabled=field('enabled').checked;
 d.days=Array.from(form.querySelectorAll('[name=days]:checked'),e=>+e.value);
 if(!selected.length)return error('请选择发送通道并点击加入');
 d.channels=selected;d.use_template=field('use_template').checked;d.use_replace=field('use_replace').checked;
 const key=d.match_field;delete d.match_field;delete d.single_op;
 if(key!=='multi')d.mode=key==='all'?'all':'and';
 d.conditions=d.mode==='all'?[]:Array.from(find('#sf-lines').children,row=>{const [a,b,c]=row.children;return {field:a.value,op:b.value,value:c.value}});
 if(key!=='multi'&&key!=='all')d.conditions=[{...d.conditions[0],field:key}];
 if(test)d.sample={uid:d.uid,source:d.source,content:d.content,title:d.title,call_type:d.call_type,slot:d.sample_slot,time:d.time};
 for(const key of ['uid','source','content','title','call_type','sample_slot','time'])delete d[key];
 return post(test?'test':'save',d)
}
if(!isChannel)find('#sf-search').oninput=e=>{
 const dest=find('#sf-dest'),term=e.target.value.toLowerCase();
 for(const o of dest.options)o.hidden=!o.text.toLowerCase().includes(term);
 dest.selectedIndex=Array.from(dest.options).findIndex(o=>!o.hidden);
};
if(form)form.onsubmit=e=>{e.preventDefault();save(false)};
if(form)form.onchange=e=>{
 if(e.target.name==='single_op')find('#sf-lines').firstElementChild.children[1].value=e.target.value;
 refresh();
};
root.addEventListener('click',e=>{
 const b=e.target.closest('button[data-act],button[data-tag]');if(!b)return;
 if(b.dataset.tag){const f=field('template');f.setRangeText(b.dataset.tag,f.selectionStart,f.selectionEnd,'end');f.focus();return}
 const act=b.dataset.act,row=rows[b.parentNode.dataset.index];
 switch(act){
  case 'status':return showStatus(b.dataset.status);
  case 'new':if(!isChannel)return edit();picker.showModal();picker.scrollTop=0;return;
  case 'dismiss':return picker.close();
  case 'choose':picker.close();return edit({provider:b.dataset.provider});
  case 'edit':return edit(row);
  case 'cancel':if(!pending)dialog.close();return;
  case 'addLine':addLine();return refresh();
  case 'sample':{
   const panel=find('#sf-sample');panel.hidden=false;
   panel.scrollIntoView({block:'nearest'});field('source').focus();return
  }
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
