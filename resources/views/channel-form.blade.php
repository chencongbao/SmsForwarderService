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
