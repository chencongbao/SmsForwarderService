<script>
(() => {
    const root = document.getElementById('sf-devices');
    if (!root || root.dataset.monitor) return;
    root.dataset.monitor = '1';
    const alerts = root.querySelector('[data-alerts]');
    const rows = [...root.querySelectorAll('[data-device-id]')];
    const url = new URL(alerts.dataset.url, location.href);
    rows.forEach(row => url.searchParams.append('ids[]',row.dataset.deviceId));
    async function refresh() {
        if (!root.isConnected) return;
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
            root.querySelector('[data-refresh]').textContent = '每 30 秒更新';
        } catch {
            root.querySelector('[data-refresh]').textContent = '刷新失败，显示上次结果';
        } finally {
            if (root.isConnected) setTimeout(refresh,30000);
        }
    }
    setTimeout(refresh,30000);
})();
</script>
