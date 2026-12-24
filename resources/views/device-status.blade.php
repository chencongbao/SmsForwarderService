<div style="line-height:1.6;overflow-wrap:anywhere">
    <strong>{{ $device->name }} · {{ $presence }}</strong>
    <div class="text-muted">最后心跳 {{ $device->last_seen ?: '暂无记录' }}</div>
    @if($device->runtime_at)
        <div class="text-muted">权限与运行状态取自上次上报（{{ $device->runtime_at }}）</div>
    @else
        <p class="mt-2">尚未收到手机状态，请确认 App 已更新并完成同步。</p>
    @endif
    <div class="sf-runtime">
    @foreach($groups as $title=>$rows)
        <section><strong>{{ $title }}</strong>
        @foreach($rows as $label=>$value)
            <div class="sf-runtime-row">
                <span style="flex-shrink:0">{{ $label }}</span>
                <span class="text-right ml-2 {{ in_array($value,['已开启','已就绪','已连接','运行中']) ? 'text-success' : '' }}">{{ $value }}</span>
            </div>
        @endforeach
        </section>
    @endforeach
    </div>
</div>
