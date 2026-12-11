/* PKL presentation only: all editor controls stay mounted in their original form. */
(() => {
    const root = document.querySelector('[data-pkl-wizard]');
    if (!root) return;
    const titles = ['Pilih kelas', 'Siapkan rapor / impor', 'Isi nilai siswa', 'Kehadiran & pelengkap', 'Periksa & cetak'];
    const icons = ['fa-users', 'fa-file-import', 'fa-pen-to-square', 'fa-clipboard-check', 'fa-print'];
    const hasClass = root.dataset.assignment === '1';
    const intro = root.querySelector('.pkl-intro');
    const navigation = document.createElement('nav');
    navigation.className = 'pkl-wizard-nav';
    navigation.setAttribute('aria-label', 'Langkah rapor PKL');
    titles.forEach((title, index) => {
        const button = document.createElement('button');
        button.type = 'button'; button.dataset.step = index + 1;
        button.innerHTML = `<span>${index + 1}</span><i class="fa-solid ${icons[index]}" aria-hidden="true"></i><strong>${title}</strong>`;
        button.disabled = index > 0 && !hasClass;
        navigation.append(button);
    });
    intro.after(navigation);
    const panels = titles.map((title, index) => {
        const panel = document.createElement('section');
        panel.className = 'pkl-wizard-screen'; panel.dataset.screen = index + 1;
        panel.setAttribute('aria-label', title);
        root.append(panel); return panel;
    });
    const picker = root.querySelector('.pkl-assignment-picker');
    if (picker) { if (picker.tagName === 'DETAILS') picker.open = true; panels[0].append(picker); }
    const adminSettings = root.querySelector('.pkl-admin-panels')?.closest('.card');
    if (adminSettings) panels[0].prepend(adminSettings);
    const classPanel = root.querySelector('.pkl-class-panel');
    const editor = root.querySelector('#pkl-editor');
    const roster = classPanel?.querySelector('.pkl-roster-table');
    const makeCard = (title, panel) => {
        const card = document.createElement('section'); card.className = 'card mb-4';
        const body = document.createElement('div'); body.className = 'card-body';
        const heading = document.createElement('h2'); heading.className = 'h6'; heading.textContent = title;
        body.append(heading); card.append(body); panel.append(card); return body;
    };
    let prepareForm = null;
    if (classPanel) {
        const prepare = classPanel.querySelector('input[name="action"][value="prepare"]')?.closest('form');
        const importPanel = classPanel.querySelector('.pkl-import-panel');
        const prepareBody = makeCard('Impor Excel satu kelas', panels[1]);
        prepareBody.parentElement.classList.add('pkl-import-card');
        const heading = prepareBody.querySelector('h2');
        heading.classList.add('pkl-method-heading');
        const icon = document.createElement('i'); icon.className = 'fa-solid fa-file-excel'; icon.setAttribute('aria-hidden', 'true'); heading.prepend(icon);
        prepareForm = prepare;
        if (importPanel) {
            const contents = importPanel.querySelector(':scope > .card-body');
            if (contents) while (contents.firstChild) prepareBody.append(contents.firstChild);
            importPanel.remove();
        }
        if (roster) {
            const placeRoster = (panel, title, table) => {
                const body = makeCard(title, panel);
                if (editor) {
                    const chooser = document.createElement('details'); chooser.className = 'pkl-student-picker';
                    const summary = document.createElement('summary'); summary.textContent = 'Ganti siswa';
                    chooser.append(summary, table); body.append(chooser);
                } else body.append(table);
            };
            placeRoster(panels[2], 'Pilih siswa untuk mengisi nilai', roster);
            const copy = roster.cloneNode(true);
            copy.querySelectorAll('a[href*="siswa_id="]').forEach(link => {
                const url = new URL(link.href); url.searchParams.set('step', '4'); link.href = url.href;
            });
            placeRoster(panels[3], 'Pilih siswa untuk melengkapi rapor', copy);
        }
        panels[4].append(classPanel);
    }
    const bulk = root.querySelector('#pkl-bulk');
    panels[1].classList.add('pkl-prepare-columns');
    if (bulk) {
        bulk.open = true; bulk.classList.add('pkl-shared-card'); panels[1].append(bulk);
        if (prepareForm) {
            const option = document.createElement('details'); option.className = 'pkl-draft-option';
            const summary = document.createElement('summary'); summary.textContent = 'Siapkan draf tanpa Excel';
            const hint = document.createElement('p'); hint.className = 'pkl-help'; hint.textContent = 'Gunakan jika akan mengisi nilai siswa langsung pada langkah berikutnya.';
            option.append(summary, hint, prepareForm); bulk.querySelector(':scope > .card-body').append(option);
        }
    } else if (prepareForm) panels[1].firstElementChild?.querySelector('.card-body')?.append(prepareForm);
    if (editor) { editor.dataset.sharedEditor = 'true'; root.append(editor); }
    const footer = document.createElement('div'); footer.className = 'pkl-wizard-footer';
    const previous = document.createElement('button'); previous.type = 'button'; previous.className = 'btn btn-outline-secondary'; previous.textContent = 'Sebelumnya';
    const status = document.createElement('span'); status.setAttribute('aria-live', 'polite');
    const next = document.createElement('button'); next.type = 'button'; next.className = 'btn btn-primary'; next.textContent = 'Selanjutnya';
    footer.append(previous, status, next); root.append(footer);
    let step = Math.max(1, Math.min(5, Number(root.dataset.step) || 1));
    let dirty = false;
    editor?.addEventListener('input', () => { dirty = true; });
    editor?.addEventListener('change', () => { dirty = true; });
    editor?.querySelector('form')?.addEventListener('submit', event => {
        // Reveal a closed section if a native validation error targets its controls.
        if (!event.target.checkValidity()) return;
        dirty = false;
    });
    editor?.addEventListener('invalid', event => {
        const section = event.target.closest('[data-pkl-editor-step]');
        if (section) show(Number(section.dataset.pklEditorStep), false);
        event.target.closest('details')?.setAttribute('open', '');
    }, true);
    window.addEventListener('beforeunload', event => { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
    function show(value, scroll = true) {
        if (value === 5 && dirty) {
            status.textContent = 'Simpan perubahan siswa sebelum membuka langkah cetak.';
            const save = editor.querySelector('.pkl-savebar button');
            save?.focus(); save?.scrollIntoView({block: 'center', behavior: 'smooth'});
            return;
        }
        step = !hasClass ? 1 : value;
        panels.forEach((panel, index) => { panel.hidden = index + 1 !== step; });
        if (editor) {
            editor.hidden = step !== 3 && step !== 4;
            editor.querySelectorAll('[data-pkl-editor-step]').forEach(section => { section.hidden = Number(section.dataset.pklEditorStep) !== step; });
        }
        navigation.querySelectorAll('button').forEach(button => {
            const active = Number(button.dataset.step) === step;
            button.classList.toggle('active', active);
            if (active) button.setAttribute('aria-current', 'step'); else button.removeAttribute('aria-current');
        });
        root.querySelectorAll('form[method="post"]').forEach(form => {
            let field = form.querySelector('[name="wizard_step"]');
            if (!field) { field = document.createElement('input'); field.type = 'hidden'; field.name = 'wizard_step'; form.append(field); }
            field.value = step;
        });
        previous.disabled = step === 1; next.disabled = step === 5 || !hasClass;
        status.textContent = `Langkah ${step} dari 5 - ${titles[step - 1]}`;
        const url = new URL(location.href); url.searchParams.set('step', step); history.replaceState(null, '', url);
        if (scroll) navigation.scrollIntoView({block: 'start', behavior: 'smooth'});
    }
    navigation.addEventListener('click', event => { const button = event.target.closest('button[data-step]'); if (button && !button.disabled) show(Number(button.dataset.step)); });
    previous.addEventListener('click', () => show(step - 1)); next.addEventListener('click', () => show(step + 1));
    // Validation/preview responses always reopen the corresponding screen.
    if (root.querySelector('.pkl-import-card [aria-label="Pratinjau impor"]')) step = 2;
    if (root.querySelector('[data-pkl-bulk-preview]')) step = 2;
    show(step, false);
})();
