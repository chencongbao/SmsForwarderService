@forelse($alerts as $notice)
<div class="sf-signal" data-state="{{ $notice->action === 'offline' ? '离线' : '在线' }}">
<strong>{{ $notice->action === 'offline' ? '离线告警' : '恢复在线' }}</strong>
<span>{{ $notice->name }}</span>
<time>{{ $notice->created_at }}</time>
</div>
@empty
<small>近 24 小时暂无离线或恢复记录</small>
@endforelse
