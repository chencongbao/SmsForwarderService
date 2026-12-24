<script>
(() => {
    const root = document.getElementById('sf-devices');
    if (!root || root.dataset.monitor) return;
    root.dataset.monitor = '1';
    const alerts = root.querySelector('[data-alerts]');
    const body = root.querySelector('.sf-list tbody');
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
            if (data.rows !== lastRows) {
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
