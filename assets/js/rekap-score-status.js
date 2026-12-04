/* Display feedback only; saving and final-score calculation remain server-owned. */
(() => {
    const page = document.querySelector('.rekap-grade-page');
    if (!page) return;
    const kkm = Number(page.dataset.kkm || 75);
    function update(input) {
        const cell = input.closest('.rekap-score-cell');
        const status = cell?.querySelector('.rekap-remedial');
        if (!status) return;
        const manual = cell.querySelector('.score-source')?.value === 'manual';
        const label = cell.querySelector('.score-label');
        if (label) {
            label.title = manual ? 'Nilai manual' : 'Nilai otomatis';
            label.setAttribute('aria-label', label.title);
            label.setAttribute('role', 'img');
        }
        const toggle = cell.querySelector('.score-toggle');
        if (toggle) {
            toggle.title = manual ? 'Kembali ke Otomatis' : 'Isi Manual';
            toggle.setAttribute('aria-label', toggle.title);
        }
        const value = input.value.trim();
        const score = Number(value);
        status.hidden = value === '' || !Number.isFinite(score) || score < 0 || score >= kkm;
    }
    page.querySelectorAll('.score-input').forEach(update);
    page.addEventListener('input', event => {
        if (event.target.matches('.score-input')) update(event.target);
    });
    page.addEventListener('change', event => {
        if (event.target.matches('.score-input')) update(event.target);
    });
    page.addEventListener('click', event => {
        const toggle = event.target.closest('.score-toggle');
        const input = toggle?.closest('td')?.querySelector('.score-input');
        if (input) update(input);
    });
})();
