(() => {
    const search = document.querySelector('[data-student-search]');
    const body = document.getElementById('rekap-student-rows');
    if (!search || !body) return;
    const input = search.querySelector('input[type="search"]');
    const clear = search.querySelector('[data-search-clear]');
    const count = search.querySelector('[data-search-count]');
    const empty = body.querySelector('[data-search-empty]');
    const normalize = value => value.normalize('NFKD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('id').replace(/\s+/g, ' ').trim();
    const rows = [...body.querySelectorAll('[data-student-row]')].map(row => ({row, name: normalize(row.querySelector('.rekap-student').textContent)}));
    function filter() {
        const words = normalize(input.value).split(' ').filter(Boolean);
        let visible = 0;
        rows.forEach(({row, name}) => {
            row.hidden = !words.every(word => name.includes(word));
            if (!row.hidden) visible++;
        });
        count.textContent = `${visible} dari ${rows.length} siswa ditampilkan`;
        empty.hidden = visible > 0 || rows.length === 0;
        clear.disabled = input.value === '';
    }
    input.addEventListener('input', filter);
    input.addEventListener('keydown', event => { if (event.key === 'Enter') event.preventDefault(); });
    clear.addEventListener('click', () => { input.value = ''; filter(); input.focus(); });
    // Hidden rows keep their controls enabled so all edits are still submitted.
    body.closest('form')?.addEventListener('invalid', event => {
        if (event.target.closest('[data-student-row]')?.hidden) { input.value = ''; filter(); }
    }, true);
    filter();
})();
