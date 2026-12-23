<style>
:is(#sf-hook,#sf-native){width:min(520px,96vw);padding:0;border:0;border-radius:12px;color:#303942;background:#edf2f5}
:is(#sf-hook,#sf-native)::backdrop{background:#15263c70}
:is(#sf-hook,#sf-native) form{margin:0;display:flex;flex-direction:column;max-height:92vh;max-height:92dvh}
:is(#sf-hook,#sf-native) header{position:relative;text-align:center;font-size:21px;line-height:1.4;color:white;background:#269edf;padding:8px}
:is(#sf-hook,#sf-native) header small{display:block;font-size:14px}
:is(#sf-hook,#sf-native) button{border:none;background:none;color:inherit;cursor:pointer}
:is(#sf-hook,#sf-native) header button{position:absolute;left:8px;top:50%;transform:translateY(-50%);width:44px;height:44px;display:grid;place-items:center;padding:0;color:#fff}
:is(#sf-hook,#sf-native) .hook-body{padding:10px;overflow:auto;overscroll-behavior:contain}
:is(#sf-hook,#sf-native) .hook-card{display:block;background:white;border-radius:10px;padding:14px 12px;margin:0 0 6px}
:is(#sf-hook,#sf-native) .hook-line{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
:is(#sf-hook,#sf-native) .hook-line label{display:inline-flex;align-items:center;margin:0;gap:3px;font-size:15px;font-weight:400}
:is(#sf-hook,#sf-native) b{color:#646b71;font-size:16px;font-weight:600}
:is(#sf-hook,#sf-native) .hook-card small{color:#69737b;font-size:13px;line-height:1.55;overflow-wrap:anywhere}
:is(#sf-hook,#sf-native) .hook-card :is(input:not([type=radio],[type=checkbox]),textarea){display:block;width:100%;min-width:0;color:#263544;background:white;font-size:15px;border:none;border-bottom:1px solid #b4bec6;padding:8px 4px;border-radius:0}
:is(#sf-hook,#sf-native) .hook-line input[name=name]{flex:1;min-width:80px}
:is(#sf-hook,#sf-native) input[type=radio]{accent-color:#219de4;width:17px;height:17px;margin:0}
:is(#sf-hook,#sf-native) input[role=switch]{appearance:none;width:44px;height:24px;border-radius:14px;background:#e1e5e8;padding:2px;margin:0;cursor:pointer}
:is(#sf-hook,#sf-native) input[role=switch]:before{content:'';display:block;background:#9ba6af;width:20px;height:20px;border-radius:50%}
:is(#sf-hook,#sf-native) input[role=switch]:checked{background:#d6effc}
:is(#sf-hook,#sf-native) input[role=switch]:checked:before{transform:translateX(20px);background:#269edf}
:is(#sf-hook,#sf-native) .hook-card button{color:#198cca;font-size:20px}
:is(#sf-hook,#sf-native) footer{display:flex;gap:10px;padding:6px 14px 14px}
:is(#sf-hook,#sf-native) footer button{flex:1;border-radius:5px;background:#788994;color:white;padding:8px;font-size:16px}
:is(#sf-hook,#sf-native) footer button:nth-child(2){background:#258dcc}
:is(#sf-hook,#sf-native) footer button:last-child{background:#0b9689}
:is(#sf-hook,#sf-native) [role=status]:not(:empty){padding:8px 14px;color:#923526;background:#fff4ed}
</style>
<dialog id="sf-hook" aria-labelledby="hook-title">
<form autocomplete="off">
<header><button type="button" aria-label="返回" id="hook-back"><svg aria-hidden="true" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M15.5 4L7.5 12l8 8"/></svg></button><span id="hook-title">Webhook</span><small></small></header>
<div class="hook-body">
<label class="hook-card hook-line"><b>通道名称/状态</b><input name="name" maxlength="48" required><input name="enabled" aria-label="启用通道" type="checkbox" role="switch" checked></label>
<div class="hook-card hook-line" role="radiogroup" aria-label="请求方式"><b>请求方式</b>
@foreach(['POST','GET','PUT','PATCH'] as $method)
<label><input type="radio" name="method" value="{{ $method }}" @checked($method==='POST')>{{ $method }}</label>
@endforeach
</div>
<label class="hook-card"><b>Webhook Server</b> <small>例如：https://a.b.com/msg?token=xyz</small>
<input type="url" name="target" required></label>
<label class="hook-card"><b>消息模板</b>
<small style="display:block">例如：payload=%7B%22text%22%3A%22[msg]%22%7D [msg]将被替换成短信内容。<br>支持Json格式，例如：{"text":"[msg]"}。<br>注意：除JSON格式外，msg会自动进行URLEncoder</small>
<textarea rows="3" name="message" placeholder="可选"></textarea></label>
<label class="hook-card"><b>Secret：置空则不计算sign</b><input type="password" name="sign" placeholder="可选" autocomplete="new-password"></label>
<label class="hook-card"><b>成功应答关键字：置空则http状态200即为成功</b><input name="response" placeholder="可选"></label>
<div class="hook-card"><b>Headers</b><button type="button" id="hook-add" aria-label="添加 Header">＋</button><div id="hook-headers"></div></div>
<div class="hook-card hook-line" role="radiogroup" aria-label="代理设置"><b>代理设置</b>
@foreach(['无代理','HTTP','SOCKS'] as $proxy)
<label><input type="radio" name="proxy" value="{{ $proxy }}" @checked($proxy==='无代理')>{{ $proxy }}</label>
@endforeach
</div>
<div class="hook-card" id="hook-proxy" hidden>
<input placeholder="主机名"><input placeholder="端口号" inputmode="numeric">
<label><input type="checkbox" name="auth"> 代理身份验证</label>
<div id="hook-auth" hidden><input placeholder="用户"><input type="password" autocomplete="new-password" placeholder="密码"></div>
</div>
</div>
<div role="status"></div>
<footer><button type="button" id="hook-discard">丢弃</button><button type="submit">保存</button><button type="submit" value="check">测试</button></footer>
</form>
</dialog>
