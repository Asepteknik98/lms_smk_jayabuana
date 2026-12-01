/* Keep the existing forms intact while showing one administration panel at a time. */
(() => {
    const root = document.querySelector('.rapor-admin-page');
    const anchor = root?.querySelector('.admin-summary-info');
    if (!anchor) return;
    const items = [
        ['assignment', 'Penugasan', root.querySelector('#admin-class-detail')],
        ['progress', 'Progres kelas', root.querySelector('.admin-progress-card')],
        ['students', 'Detail rapor', root.querySelector('.admin-student-card')]
    ].filter(item => item[2]);
    if (!items.length) return;
    const workspace = document.createElement('div');
    workspace.className = 'admin-panel-workspace';
    const navigation = document.createElement('div');
    navigation.className = 'admin-panel-tabs';
    navigation.setAttribute('role', 'tablist');
    navigation.setAttribute('aria-label', 'Kelola administrasi rapor');
    workspace.append(navigation);
    anchor.after(workspace);
    const history = root.querySelector('.rapor-audit-history');
    const buttons = [];
    const panels = [];
    items.forEach(([key, label, content], index) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.id = `admin-tab-${key}`;
        button.setAttribute('role', 'tab');
        button.setAttribute('aria-controls', `admin-pane-${key}`);
        button.textContent = label;
        const panel = document.createElement('div');
        panel.id = `admin-pane-${key}`;
        panel.className = 'admin-panel-content';
        panel.setAttribute('role', 'tabpanel');
        panel.setAttribute('aria-labelledby', button.id);
        panel.tabIndex = 0;
        panel.append(content);
        if (key === 'students' && history) panel.append(history);
        navigation.append(button);
        workspace.append(panel);
        buttons.push(button);
        panels.push(panel);
        button.addEventListener('click', () => activate(index, true));
        button.addEventListener('keydown', event => {
            let next;
            if (event.key === 'ArrowRight') next = (index + 1) % items.length;
            if (event.key === 'ArrowLeft') next = (index + items.length - 1) % items.length;
            if (event.key === 'Home') next = 0;
            if (event.key === 'End') next = items.length - 1;
            if (next === undefined) return;
            event.preventDefault();
            activate(next, true);
            buttons[next].focus();
        });
    });
    function activate(index, updateHash) {
        const assignmentOpen = items[index][0] === 'assignment';
        root.querySelectorAll('.admin-period-card, .admin-report-metrics, .admin-summary-info').forEach(element => {
            element.hidden = assignmentOpen;
        });
        buttons.forEach((button, i) => {
            button.setAttribute('aria-selected', String(i === index));
            button.tabIndex = i === index ? 0 : -1;
            panels[i].hidden = i !== index;
        });
        if (updateHash) window.history.replaceState(null, '', `#${panels[index].id}`);
    }
    function fromHash() {
        const hash = window.location.hash;
        const match = items.findIndex(([key, , content]) =>
            hash === `#admin-pane-${key}` || hash === `#${content.id}`);
        activate(match >= 0 ? match : 0, false);
    }
    window.addEventListener('hashchange', fromHash);
    fromHash();
})();
