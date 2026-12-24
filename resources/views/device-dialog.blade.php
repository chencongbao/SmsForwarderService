<style>
#sf-edit{width:min(680px,94vw);max-height:90vh;overflow:auto;border:0;border-radius:12px;padding:24px;color:inherit;background:white;box-shadow:0 16px 60px #172b4d33}
#sf-edit::backdrop{background:rgba(19,32,54,.46)}
#sf-edit label{white-space:normal;overflow-wrap:anywhere}
#sf-edit legend{float:none;width:auto}
</style>
<dialog id="sf-edit" aria-labelledby="sf-edit-title">
<div class="d-flex justify-content-between align-items-center mb-2">
<h4 id="sf-edit-title" class="m-0">编辑设备</h4>
<button type="button" class="close" aria-label="关闭" data-dismiss-edit>×</button>
</div>
<div role="alert" class="text-danger"></div>
<div data-edit-body></div>
</dialog>
<script>
(() => {
    const dialog = document.getElementById('sf-edit');
    if (!dialog || dialog.dataset.ready) return;
    dialog.dataset.ready = '1';
    const body = dialog.querySelector('[data-edit-body]');
    const error = dialog.querySelector('[role=alert]');
    const headers = {Accept:'application/json'};
    function setupApps(form) {
        const options = form.querySelector('[data-options]');
        const query = form.querySelector('[data-query]');
        const filter = form.querySelector('[data-filter]');
        const boxes = [...form.querySelectorAll('[data-package]')];
        const packages = form.elements.packages;
        const values = () => new Set(packages.value.split(/\r?\n/).map(s => s.trim()).filter(Boolean));
        function update() {
            const inherit = form.elements.mode.value === 'global';
            options.disabled = packages.disabled = inherit;
            form.querySelector('[data-default-note]').hidden = !inherit;
            const selected = values();
            let visible = 0;
            for (const box of boxes) {
                const row = box.closest('[data-kind]');
                const show = (!filter.value || filter.value === row.dataset.kind) &&
                    row.textContent.toLowerCase().includes(query.value.trim().toLowerCase());
                row.style.setProperty('display',show?'flex':'none','important');
                if (show) visible++;
                box.disabled = inherit || !box.dataset.package.includes('.');
                box.checked = selected.has(box.dataset.package);
            }
            form.querySelector('[data-empty]').hidden = visible > 0;
        }
        form.addEventListener('input', event => {
            const box = event.target;
            if (box.dataset.package) {
                const selected = values();
                if (box.checked) selected.add(box.dataset.package);
                else selected.delete(box.dataset.package);
                packages.value = [...selected].join('\n');
            }
            update();
        });
        update();
        query.focus();
    }
    let loading, saving = false;
    dialog.closest('#sf-devices').addEventListener('click', async event => {
        const button = event.target.closest('[data-edit-url]');
        if (!button || dialog.open) return;
        const controller = loading = new AbortController();
        error.textContent = '';
        body.textContent = '正在读取设备信息…';
        dialog.querySelector('#sf-edit-title').textContent = button.hasAttribute('data-app-button') ? '应用管理' : '编辑设备';
        dialog.showModal();
        try {
            const response = await fetch(button.dataset.editUrl, {headers, signal:controller.signal});
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (controller.signal.aborted) return;
            if (!data.html) throw new Error();
            body.innerHTML = data.html;
            const apps = body.querySelector('[data-apps]');
            if (apps) setupApps(apps);
            else body.querySelector('#sf-name').focus();
        } catch (e) {
            if (!controller.signal.aborted) body.textContent = '读取失败，请关闭后重试。';
        }
    });
    dialog.addEventListener('click', event => {
        if (!saving && event.target.closest('[data-dismiss-edit]')) dialog.close();
    });
    dialog.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
    dialog.addEventListener('close', () => {
        loading?.abort();
        body.replaceChildren();
    });
    dialog.addEventListener('submit', async event => {
        event.preventDefault();
        event.stopPropagation();
        if (saving) return;
        const form = event.target;
        const save = form.querySelector('[type=submit]');
        saving = save.disabled = true;
        error.textContent = '';
        try {
            const response = await fetch(form.action, {method:'POST', headers, body:new FormData(form)});
            if (response.status === 409) {
                error.textContent = '设备信息已变化，请关闭后重新编辑。';
                return;
            }
            if (response.status === 422) {
                error.textContent = form.hasAttribute('data-apps') ? '请检查应用类型与包名，开启通知清除时至少选择一个应用，最多 50 个。' : '请检查设备名称、号码和号码覆盖选项。';
                return;
            }
            if (!response.ok || !(await response.json()).saved) throw new Error();
            dialog.close();
            location.reload();
        } catch (e) {
            error.textContent = '保存未确认，请检查网络和登录状态后重试。';
        } finally {
            saving = save.disabled = false;
        }
    });
})();
</script>
