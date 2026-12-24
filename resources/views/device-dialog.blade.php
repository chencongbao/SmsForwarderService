<style>
#sf-edit{width:min(680px,94vw);max-height:90vh;overflow:auto;border:0;border-radius:12px;padding:24px;color:inherit;background:white;box-shadow:0 16px 60px #172b4d33}
#sf-edit::backdrop{background:rgba(19,32,54,.46)}
#sf-edit label{white-space:normal;overflow-wrap:anywhere}
#sf-edit legend{float:none;width:auto}
#sf-edit.sf-app-dialog{padding:0;overflow:hidden;color:#20364f;max-height:92vh;max-height:92dvh}
#sf-edit.sf-app-dialog[open],#sf-edit.sf-app-dialog [data-edit-body],#sf-edit [data-apps]{display:flex;flex-direction:column;min-height:0;margin:0}
#sf-edit.sf-app-dialog[open]{margin:auto}
#sf-edit.sf-app-dialog>div:first-child{display:flex;align-items:center;justify-content:space-between;padding:16px 20px;margin:0!important;flex:none}
#sf-edit.sf-app-dialog h4{margin:0;font-size:18px;font-weight:600}
#sf-edit.sf-app-dialog [role=alert]:not(:empty){padding:0 20px 10px;color:#ae2936}
#sf-edit .sf-app-scroll{background:#f2f6fa;overflow-y:auto;overscroll-behavior:contain;padding:12px 16px;font-size:14px;line-height:1.45}
#sf-edit .sf-app-scroll section{display:block;background:white;border-radius:12px;padding:13px 16px;margin:0 0 9px}
#sf-edit .sf-app-scroll>section:last-child{margin:0}
#sf-edit [data-options]{border:0;padding:0;margin:0;min-width:0}
#sf-edit [data-apps] label{margin:0;color:inherit;font-size:14px;cursor:pointer}
#sf-edit [data-apps] input{accent-color:#239edd;vertical-align:middle}
#sf-edit [data-apps] strong{font-size:15px;font-weight:600;overflow-wrap:anywhere}
#sf-edit [data-apps] small,#sf-edit .sf-empty-apps{font-size:13px;color:#5d7187;line-height:1.5}
#sf-edit .sf-toggle small,#sf-edit [data-default-note]:not([hidden]){display:block;margin-top:4px}
#sf-edit .sf-toggle,#sf-edit .sf-mode,#sf-edit .sf-types,#sf-edit .sf-search,#sf-edit .sf-app-row,#sf-edit .sf-package-label{display:flex;align-items:center;gap:8px 14px}
#sf-edit .sf-toggle,#sf-edit .sf-package-label{justify-content:space-between}
#sf-edit .sf-mode,#sf-edit .sf-types{flex-wrap:wrap}
#sf-edit .sf-mode strong{margin-right:auto}
#sf-edit .sf-types{margin-top:10px;border-top:1px solid #e8eef4;padding-top:10px;color:#506780}
#sf-edit .sf-toggle input[role=switch]{appearance:none;flex:none;width:44px;height:25px;margin:0;padding:3px;border:0;border-radius:16px;background:#cad4df;cursor:pointer;box-sizing:border-box}
#sf-edit .sf-toggle input[role=switch]::before{content:"";display:block;border-radius:50%;background:white;width:19px;height:19px;box-shadow:0 1px 3px #182f4826}
#sf-edit .sf-toggle input[role=switch]:checked{background:#239edd}
#sf-edit .sf-toggle input[role=switch]:checked::before{transform:translateX(19px)}
#sf-edit [data-apps] input:disabled{cursor:default;opacity:.63}
#sf-edit [data-apps] input:focus-visible{outline:2px solid #156898;outline-offset:2px}
#sf-edit .sf-search{margin:12px 0;gap:8px}
#sf-edit .sf-search input{min-width:0;flex:1}
#sf-edit .sf-search select{width:auto;flex:none}
#sf-edit .sf-results{max-height:195px;overflow:auto;border:1px solid #e1e9ef;border-radius:8px}
#sf-edit .sf-app-row{padding:9px 12px;border-bottom:1px solid #edf2f6}
#sf-edit .sf-app-kind{margin-left:auto;white-space:nowrap}
#sf-edit .sf-empty-apps{text-align:center;padding:16px}
#sf-edit .sf-package-label{padding:12px 0 6px}
#sf-edit .sf-actions{display:flex;justify-content:flex-end;gap:10px;flex:none;padding:12px 18px;border-top:1px solid #e4ebf3}
#sf-edit .sf-actions button{min-width:82px;border-radius:8px;margin:0!important}
#sf-edit .sf-actions .btn-primary{background:#168ed0!important;border-color:#168ed0!important;color:white}
@media(max-width:520px){#sf-edit .sf-mode strong{width:100%}#sf-edit .sf-app-scroll{padding:9px}#sf-edit .sf-app-scroll section{padding:12px}}
#sf-edit .sf-runtime{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(240px,100%),1fr));gap:12px;margin-top:16px}
#sf-edit .sf-runtime section{background:#f5f8fc;border-radius:10px;padding:14px;color:#263f59}
#sf-edit .sf-runtime section:last-child{grid-column:1/-1}
#sf-edit .sf-runtime-row{display:flex;justify-content:space-between;gap:10px;padding:7px 0;border-bottom:1px solid #e1e9f1;font-size:14px}
#sf-edit .sf-runtime-row:last-child{border:0}
#sf-edit .sf-runtime-row span:last-child{text-align:right}
</style>
<div data-app-saved hidden role="status" style="position:fixed;top:24px;left:50%;transform:translateX(-50%);z-index:1100;padding:10px 20px;background:#087755;color:white;border-radius:8px;pointer-events:none">保存成功</div>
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
            form.querySelector('[data-count]').textContent = selected.size + ' / 50';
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
        form.querySelector('input[name=mode]:checked').focus({preventScroll:true});
    }
    let loading, savedTimer, saving = false;
    dialog.closest('#sf-devices').addEventListener('click', async event => {
        const button = event.target.closest('[data-edit-url]');
        if (!button || dialog.open) return;
        const controller = loading = new AbortController();
        error.textContent = '';
        body.textContent = '正在读取设备信息…';
        dialog.querySelector('#sf-edit-title').textContent = button.hasAttribute('data-status-button') ? '设备状态' : button.hasAttribute('data-app-button') ? '应用管理' : '编辑设备';
        dialog.classList.toggle('sf-app-dialog', button.hasAttribute('data-app-button'));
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
            else if (!button.hasAttribute('data-status-button')) body.querySelector('#sf-name').focus();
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
            // The hidden action field shadows HTMLFormElement.action.
            const response = await fetch(form.getAttribute('action'), {method:'POST', headers, body:new FormData(form)});
            if (response.redirected || [401, 419].includes(response.status)) {
                error.textContent = '登录或页面验证已过期，请刷新页面并重新登录。';
                return;
            }
            if (response.status === 403) {
                error.textContent = '当前账号没有保存权限。';
                return;
            }
            if (response.status >= 500) {
                error.textContent = '服务器处理失败，请稍后重试。';
                return;
            }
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
            if (!form.hasAttribute('data-apps')) {
                dialog.closest('#sf-devices').dispatchEvent(new Event('sf-list-refresh'));
                return;
            }
            const notice = dialog.parentElement.querySelector('[data-app-saved]');
            notice.hidden = false;
            clearTimeout(savedTimer);
            savedTimer = setTimeout(() => { notice.hidden = true; }, 2500);
        } catch (e) {
            error.textContent = '保存未确认，请检查网络和登录状态后重试。';
        } finally {
            saving = save.disabled = false;
        }
    });
})();
</script>
