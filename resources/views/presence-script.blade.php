<script>
(() => {
    const root = document.getElementById('sf-devices');
    if (!root || root.dataset.monitor) return;
    root.dataset.monitor = '1';
    const alerts = root.querySelector('[data-alerts]');
    const body = root.querySelector('.sf-list tbody');
    body.addEventListener('submit', event => {
        const form = event.target;
        if (!form.hasAttribute('data-device')) return;
        const action = event.submitter?.value;
        const hint = {delete_device:'删除后将立即撤销登录并清除设备配置、SIM 信息和应用列表。保留历史日志，重新登录需再次审批。',
            authorize:'重新授权并启用转发，允许获取全局通道凭据。',disable:'停止配置同步和消息上报。'}[action];
        if (!hint || !confirm('设备：'+form.dataset.device+'\n所属金主：'+form.dataset.owner+'\n'+hint+'\n确认操作？')) event.preventDefault();
    });
    body.addEventListener('click', event => {
        const button = event.target.closest('[popovertarget]');
        if (button) {
            const menu = button.nextElementSibling;
            const rect = button.getBoundingClientRect();
            menu.style.left = Math.max(4,rect.right-154)+'px';
            const above = innerHeight-rect.bottom < 240 && rect.top > innerHeight/2;
            menu.style.top = above ? 'auto' : rect.bottom+5+'px';
            menu.style.bottom = above ? innerHeight-rect.top+5+'px' : 'auto';
        }
        if (event.target.closest('[data-edit-url],a')) event.target.closest('.sf-more')?.hidePopover();
    });
    root.addEventListener('scroll', e => {
        if (!e.target.closest('.sf-more')) body.querySelector('.sf-more:popover-open')?.hidePopover();
    },true);
    const pager = root.querySelector('[data-list-pager]');
    const url = new URL(alerts.dataset.url, location.href);
    const filters = [...root.querySelectorAll('.sf-filters [data-filter]')];
    const reload = root.querySelector('[data-reload]');
    let timer, active = '全部';
    function render() {
        const rows = body.querySelectorAll('[data-device-id]');
        let shown = 0;
        const counts = {全部:rows.length};
        for (const row of rows) {
            const label = row.querySelector('[data-state]').dataset.state;
            counts[label] = (counts[label] || 0) + 1;
            row.hidden = active !== '全部' && active !== label;
            if (!row.hidden) shown++;
        }
        for (const button of filters) {
            button.setAttribute('aria-pressed', String(active === button.dataset.filter));
            button.querySelector('b').textContent = counts[button.dataset.filter] || 0;
        }
        root.querySelector('[data-no-match]').hidden = !rows.length || shown > 0;
        const total = alerts.querySelectorAll('.sf-signal').length;
        root.querySelector('[data-total]').textContent = '（' + total + (total === 20 ? '+' : '') + '）';
    }
    filters.forEach(button => button.onclick = () => { active = button.dataset.filter; render(); });
    render();
    reload.onclick = () => refresh(true);
    let lastRows, queued = false;
    root.addEventListener('sf-list-refresh', () => {
        if (reload.disabled) queued = true;
        else refresh();
    });
    async function refresh(manual = false) {
        if (!root.isConnected || reload.disabled) return;
        clearTimeout(timer);
        reload.disabled = true;
        if (manual) reload.textContent = '刷新中…';
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 15000);
        try {
            if (document.hidden) return;
            const response = await fetch(url,{headers:{Accept:'application/json'},cache:'no-store',signal:controller.signal});
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (!root.isConnected) return;
            if (typeof data.rows !== 'string' || !data.rows.includes('data-no-match') ||
                typeof data.pager !== 'string' || typeof data.alerts !== 'string') throw new Error();
            if (data.rows !== lastRows && !body.querySelector('.sf-more:popover-open')) {
                const scroller = body.closest('.sf-list');
                const left = scroller.scrollLeft;
                body.innerHTML = data.rows;
                scroller.scrollLeft = left;
                lastRows = data.rows;
            }
            if (pager.innerHTML !== data.pager) pager.innerHTML = data.pager;
            if (alerts.innerHTML !== data.alerts) alerts.innerHTML = data.alerts;
            render();
            root.querySelector('[data-refresh]').textContent = new Date().toLocaleTimeString('zh-CN') + ' 已更新 · 每 30 秒刷新';
        } catch {
            root.querySelector('[data-refresh]').textContent = '刷新失败，显示上次结果';
        } finally {
            clearTimeout(timeout);
            reload.disabled = false;
            reload.textContent = '刷新列表';
            if (queued) { queued = false; refresh(); return; }
            if (root.isConnected) timer = setTimeout(refresh,30000);
        }
    }
    timer = setTimeout(refresh,30000);
})();
</script>
