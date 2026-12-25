<style>
#sf-native{width:min(520px,96vw);padding:0;border:0;border-radius:12px;color:#303942;background:#edf2f5}
#sf-native::backdrop{background:#15263c70}
#sf-native form{margin:0;display:flex;flex-direction:column;max-height:92vh;max-height:92dvh}
#sf-native header{position:relative;text-align:center;font-size:21px;line-height:1.4;color:white;background:#269edf;padding:8px}
#sf-native header small{display:block;font-size:14px}
#sf-native button{border:none;background:none;color:inherit;cursor:pointer}
#sf-native header button{position:absolute;left:8px;top:50%;transform:translateY(-50%);width:44px;height:44px;display:grid;place-items:center;padding:0;color:#fff}
#sf-native .hook-body{padding:10px;overflow:auto;overscroll-behavior:contain}
#sf-native .hook-card{display:block;background:white;border-radius:10px;padding:14px 12px;margin:0 0 6px}
#sf-native .hook-line{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
#sf-native .hook-line label{display:inline-flex;align-items:center;margin:0;gap:3px;font-size:15px;font-weight:400}
#sf-native b{color:#646b71;font-size:16px;font-weight:600}
#sf-native .hook-card small{color:#69737b;font-size:13px;line-height:1.55;overflow-wrap:anywhere}
#sf-native .hook-card :is(input:not([type=radio],[type=checkbox]),textarea){display:block;width:100%;min-width:0;color:#263544;background:white;font-size:15px;border:none;border-bottom:1px solid #b4bec6;padding:8px 4px;border-radius:0}
#sf-native .hook-line input[name=name]{flex:1;min-width:80px}
#sf-native input[type=radio]{accent-color:#219de4;width:17px;height:17px;margin:0}
#sf-native input[role=switch]{appearance:none;width:44px;height:24px;border-radius:14px;background:#e1e5e8;padding:2px;margin:0;cursor:pointer}
#sf-native input[role=switch]:before{content:'';display:block;background:#9ba6af;width:20px;height:20px;border-radius:50%}
#sf-native input[role=switch]:checked{background:#d6effc}
#sf-native input[role=switch]:checked:before{transform:translateX(20px);background:#269edf}
#sf-native .hook-card button{color:#198cca;font-size:20px}
#sf-native footer{display:flex;gap:10px;padding:6px 14px 14px}
#sf-native footer button{flex:1;border-radius:5px;background:#788994;color:white;padding:8px;font-size:16px}
#sf-native footer button:nth-child(2){background:#258dcc}
#sf-native footer button:last-child{background:#0b9689}
#sf-native [role=status]:not(:empty){padding:8px 14px;color:#923526;background:#fff4ed}
</style>
<style>
#sf-native .hook-card small{display:block;white-space:pre-line}
#sf-native .hook-card select{max-width:100%;min-height:34px;border:1px solid #d7e1e8;background:white;border-radius:5px}
#sf-native .hook-card:has([role=switch]){display:flex;align-items:center;justify-content:space-between}
#sf-native .hook-card:has(input[name=name]){flex-wrap:nowrap}
#sf-native [disabled]{opacity:.55;cursor:not-allowed}
#sf-native .locked{font-size:12px;color:#69737b;margin-left:8px}
#sf-native .hook-card input[role=switch]{flex:none}
#sf-native [role=status]{max-height:100px;overflow:auto}
</style>
<dialog id="sf-native" aria-labelledby="sf-native-title">
<form autocomplete="off">
<header><button type="button" aria-label="返回"><svg aria-hidden="true" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M15.5 4L7.5 12l8 8"/></svg></button><span id="sf-native-title"></span><small></small></header>
<div class="hook-body">
<div class="hook-card hook-line"><b>通道名称/状态</b><input name="name" aria-label="通道名称" maxlength="48" required><input name="enabled" aria-label="启用通道" type="checkbox" role="switch" checked></div>
<div class="native-fields"></div>
</div>
<div role="status"></div>
<footer><button type="button">丢弃</button><button type="submit">保存</button><button type="submit" value="check">测试</button></footer>
</form>
</dialog>
