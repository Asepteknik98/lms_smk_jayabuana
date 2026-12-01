(() => {
    'use strict';
    const configNode = document.getElementById('rapor-autosave-config');
    if (!configNode || document.getElementById('rapor-locked-notice')) return;
    const config = JSON.parse(configNode.textContent);
    const states = new Map();
    let queue = Promise.resolve(), reloadNeeded = false, navigating = false;
    const key = value => value.toLocaleLowerCase().replace(/[^\p{L}\p{N}]/gu, '');
    const kindOf = form => form.getAttribute('id') === 'rapor-form' ? 'single' : form.querySelector('#note-text') ? 'notes' : form.querySelector('[name="batch_action"]')?.value;
    const forms = [...document.querySelectorAll('.rapor-batch form, #rapor-form, .notes-editor-card form')].filter(form => ['prepare', 'attendance', 'extras', 'single', 'notes'].includes(kindOf(form)));
    const signature = form => {
        if (kindOf(form) === 'extras') return JSON.stringify([...form.querySelectorAll('[data-report-id]')].map(row => [row.dataset.reportId, [...row.querySelectorAll('[data-extra-name]')].filter(cell => cell.dataset.grade).map(cell => [cell.dataset.extraName, cell.dataset.grade])]));
        return JSON.stringify([...new FormData(form)].filter(([name]) => !/^(csrf_token|version|id|wizard_step|prepare_versions|request_id|autosave_kind)$|\[(version|id)\]$/.test(name)));
    };
    const requestId = () => [...crypto.getRandomValues(new Uint8Array(16))].map(n => n.toString(16).padStart(2, '0')).join('');
    function status(state, mode, message) {
        state.status.dataset.state = mode;
        state.message.textContent = message;
        state.retry.hidden = mode !== 'error';
        state.form.setAttribute('aria-busy', String(mode === 'saving'));
    }
    function schedule(state) {
        clearTimeout(state.timer);
        state.timer = setTimeout(() => saveOnce(state), 1000);
    }
    function changed(state, event) {
        if (event.target?.closest?.('[data-rapor-view-control]')) return;
        state.revision++;
        state.dirty = signature(state.form) !== state.baseline;
        if (!state.dirty) { clearTimeout(state.timer); status(state, 'idle', 'Semua perubahan sudah tersimpan.'); return; }
        status(state, 'pending', 'Perubahan akan disimpan otomatis…');
        schedule(state);
    }
    function updateSnapshots(response, source, sent) {
        const versions = {};
        response.reports.forEach(report => {
            versions[report.id] = report.version;
            document.querySelectorAll('#rapor-review tbody tr').forEach(row => {
                const id = row.querySelector('input[name$="[id]"]');
                if (id?.value === String(report.id)) row.querySelector('input[name$="[version]"]').value = report.version;
            });
            document.querySelectorAll('[data-report-id]').forEach(row => {
                if (row.dataset.reportId !== String(report.id)) return;
                row.dataset.version = report.version;
                row.querySelectorAll('[data-extra-name]').forEach(cell => { cell.dataset.originalGrade = report.grades[key(cell.dataset.extraName)] || ''; });
            });
            const single = document.getElementById('rapor-form');
            if (single && source.kind === 'single') {
                single.querySelector('[name="id"]').value = report.id;
                single.querySelector('[name="version"]').value = report.version;
                document.querySelectorAll('#mapel-rows tr').forEach(row => {
                    const saved = report.mapel.find(m => String(m.pengajaran_id) === row.dataset.pengajaran);
                    const id = row.querySelector('input[name$="[id]"]');
                    if (id) id.value = saved?.id || 0;
                    const refresh = row.querySelector('input[name$="[refresh]"]');
                    if (refresh && sent.get(refresh.name) === '1') refresh.value = '0';
                });
                const url = new URL(window.location.href);url.searchParams.set('id', report.id);window.history.replaceState(null, '', url);
                if (!single.querySelector('a[href^="rapor_cetak.php"]')) {
                    const link = document.createElement('a');link.className = 'btn btn-outline-secondary';link.href = 'rapor_cetak.php?id=' + report.id;link.textContent = 'Pratinjau & cetak';single.querySelector('.rapor-save-actions')?.append(link);
                }
            }
        });
        if (response.reports.length) {
            document.querySelectorAll('[name="prepare_versions"]').forEach(input => {
                const existing = JSON.parse(input.value || '{}');input.value = JSON.stringify({...existing, ...versions});
            });
        }
        if (source.kind === 'notes') source.form.querySelector('[name="version"]').value = response.note_version;
        if (source.kind === 'prepare' && response.result.created > 0) {
            reloadNeeded = true;const root = document.getElementById('rapor-wizard');
            if (root) { root.dataset.hasReports = '1';root.dataset.needsPreparation = '0'; }
        }
    }
    async function post(data) {
        for (let attempt = 0; attempt < 2; attempt++) {
            const controller = new AbortController(), timeout = setTimeout(() => controller.abort(), 20000);
            try {
                const response = await fetch(config.endpoint, {method: 'POST', body: data, credentials: 'same-origin', cache: 'no-store', headers: {'Accept': 'application/json'}, signal: controller.signal});
                let result;
                try { result = await response.json(); } catch (_) { const error = new Error('Sesi login atau koneksi bermasalah. Isian tetap ada; coba kembali.');error.permanent = true;throw error; }
                if (!response.ok || !result.ok) { const error = new Error(result.message || 'Data belum tersimpan. Coba kembali.');error.permanent = true;throw error; }
                return result;
            } catch (error) {
                if (error.permanent || attempt === 1) throw error;
                await new Promise(resolve => setTimeout(resolve, 1000));
            } finally { clearTimeout(timeout); }
        }
    }
    function saveOnce(state, force = false) {
        clearTimeout(state.timer);
        if (state.promise) return state.promise;
        state.promise = queue.then(async () => {
            if (!state.dirty && !force) return true;
            if (!state.form.checkValidity()) { status(state, 'pending', 'Lengkapi isian yang belum valid agar dapat disimpan otomatis.');return false; }
            if (state.kind === 'prepare' && !state.form.querySelector('[name="pengajaran[]"]:checked')) { status(state, 'pending', 'Pilih sedikitnya satu mata pelajaran agar rapor dapat disimpan.');return false; }
            state.form.dispatchEvent(new Event('rapor:serialize'));
            const revision = state.revision, data = new FormData(state.form);
            data.set('autosave_kind', state.kind);data.set('request_id', requestId());
            status(state, 'saving', 'Menyimpan perubahan…');
            try {
                const response = await post(data);
                updateSnapshots(response, state, data);
                if (revision === state.revision) {
                    state.dirty = false;state.baseline = signature(state.form);
                    status(state, 'saved', 'Tersimpan otomatis · ' + response.saved_at);
                    state.form.dispatchEvent(new Event('rapor:saved'));
                } else { state.dirty = true;status(state, 'pending', 'Menyimpan perubahan berikutnya…');schedule(state); }
                return true;
            } catch (error) { state.dirty = true;status(state, 'error', error.permanent ? error.message : 'Koneksi terputus. Isian tetap ada; coba simpan kembali.');return false; }
        }).finally(() => { state.promise = null; });
        queue = state.promise.catch(() => false);
        return state.promise;
    }
    async function flush(form, force = false) {
        const state = states.get(form);if (!state) return true;
        do { if (!await saveOnce(state, force)) return false;force = false; } while (state.dirty);
        return true;
    }
    async function flushAll() {
        for (const state of states.values()) if ((state.dirty || state.promise) && !await flush(state.form)) return false;
        return true;
    }
    async function move(form, target, show) {
        if (navigating) return;navigating = true;
        const buttons = [...document.querySelectorAll('.rapor-wizard-footer button')];buttons.forEach(button => button.disabled = true);
        try {
            const root = document.getElementById('rapor-wizard');
            const prepare = states.get(form)?.kind === 'prepare' && (root?.dataset.hasReports !== '1' || root?.dataset.needsPreparation === '1');
            if (!await flush(form, prepare) || !await flushAll()) return;
            if (reloadNeeded) { const url = new URL('rapor.php', window.location.href);Object.entries(config.context).forEach(([key, value]) => url.searchParams.set(key, value));url.searchParams.set('step', target);window.location.assign(url);return; }
            show();
        } finally { navigating = false;buttons.forEach(button => button.disabled = false);const root = document.getElementById('rapor-wizard');if (root?.querySelector('.rapor-wizard-steps li:first-child.is-current')) buttons[0].disabled = true; }
    }
    forms.forEach(form => {
        const node = form.getAttribute('id') === 'rapor-form' ? document.getElementById('rapor-save-status') : document.createElement('p');
        node.classList.add('rapor-autosave-state');node.setAttribute('role', 'status');node.setAttribute('aria-live', 'polite');node.replaceChildren();
        const message = document.createElement('span'), retry = document.createElement('button');retry.type = 'button';retry.className = 'rapor-autosave-retry';retry.textContent = 'Coba simpan lagi';retry.hidden = true;node.append(message, retry);
        if (!node.isConnected) form.prepend(node);
        const state = {form, kind: kindOf(form), status: node, message, retry, revision: 0, dirty: false, baseline: signature(form), promise: null, timer: null};states.set(form, state);
        status(state, 'idle', 'Simpan otomatis aktif.');
        ['input', 'change', 'rapor:changed'].forEach(type => form.addEventListener(type, event => changed(state, event)));
        retry.addEventListener('click', () => saveOnce(state, true));
        form.addEventListener('submit', event => { event.preventDefault();flush(form, true); });
    });
    document.querySelectorAll('.rapor-content form[method="get"]').forEach(form => form.addEventListener('submit', event => {
        if (form.dataset.autosaveNavigation === '1' || ![...states.values()].some(state => state.dirty || state.promise)) return;
        event.preventDefault();flushAll().then(ok => { if (ok) { form.dataset.autosaveNavigation = '1';form.requestSubmit(); } });
    }));
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link?.closest('.rapor-content') || link.target === '_blank' || event.ctrlKey || event.metaKey || event.shiftKey || event.button !== 0) return;
        if (![...states.values()].some(state => state.dirty || state.promise)) return;
        event.preventDefault();flushAll().then(ok => { if (ok) window.location.assign(link.href); });
    });
    window.addEventListener('beforeunload', event => { if ([...states.values()].some(state => state.dirty || state.promise)) { event.preventDefault();event.returnValue = ''; } });
    window.addEventListener('online', () => states.forEach(state => { if (state.dirty) schedule(state); }));
    window.RaporAutosave = {flush, flushAll, move};
    document.getElementById('rapor-wizard')?.dispatchEvent(new Event('rapor:autosave-ready'));
})();
