<script>
(() => {
    const root = document.getElementById('sf-devices');
    if (!root || root.dataset.monitor) return;
    root.dataset.monitor = '1';
    const alerts = root.querySelector('[data-alerts]');
    const rows = [...root.querySelectorAll('[data-device-id]')];
    const url = new URL(alerts.dataset.url, location.href);
    rows.forEach(row => url.searchParams.append('ids[]',row.dataset.deviceId));
    const filters = [...root.querySelectorAll('[data-filter]')];
    const reload = root.querySelector('[data-reload]');
    let timer, active = '全部';
    function render() {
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
    reload.onclick = refresh;
    async function refresh() {
        if (!root.isConnected || reload.disabled) return;
        clearTimeout(timer);
        reload.disabled = true;
        reload.textContent = '刷新中…';
        try {
            if (document.hidden) return;
            const response = await fetch(url,{headers:{Accept:'application/json'},cache:'no-store'});
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (!data.states || typeof data.html !== 'string') throw new Error();
            for (const row of rows) {
                const device = data.states[row.dataset.deviceId];
                if (!device) continue;
                const badge = row.querySelector('[data-state]');
                badge.textContent = badge.dataset.state = device.label;
                row.querySelector('[data-last]').textContent = device.last || '等待同步';
            }
            if (alerts.innerHTML !== data.html) alerts.innerHTML = data.html;
            render();
            root.querySelector('[data-refresh]').textContent = new Date().toLocaleTimeString('zh-CN') + ' 已更新 · 每 30 秒刷新';
        } catch {
            root.querySelector('[data-refresh]').textContent = '刷新失败，显示上次结果';
        } finally {
            reload.disabled = false;
            reload.textContent = '刷新状态';
            if (root.isConnected) timer = setTimeout(refresh,30000);
        }
    }
    timer = setTimeout(refresh,30000);
})();
</script>
