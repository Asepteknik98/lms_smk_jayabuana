(() => {
    'use strict';
    const form = document.getElementById('rapor-picker-form');
    if (!form) return;
    const student = document.getElementById('siswa');
    const open = document.getElementById('open-rapor');
    const filters = ['tahun', 'semester', 'jenis', 'kelas'].map(id => document.getElementById(id));
    const assignments = JSON.parse(form.dataset?.assignments || '[]');
    function assignedChoices(changed) {
        if (!assignments.length || changed === filters[3]) return;
        const replace = (select, choices, placeholder) => {
            const previous = select.value;
            select.replaceChildren(...(placeholder ? [new Option(placeholder, '')] : []), ...choices.map(([value, label]) => new Option(label, value)));
            if (choices.some(([value]) => String(value) === previous)) select.value = previous;
        };
        const forYear = assignments.filter(a => a.tahun_ajaran === filters[0].value);
        replace(filters[1], [...new Set(forYear.map(a => a.semester))].map(v => [v, v]));
        const forSemester = forYear.filter(a => a.semester === filters[1].value);
        replace(filters[2], [...new Set(forSemester.map(a => a.jenis))].map(v => [v, v]));
        const classes = new Map(forSemester.filter(a => a.jenis === filters[2].value).map(a => [String(a.kelas_id), a.nama_kelas]));
        replace(filters[3], [...classes], 'Pilih kelas');
    }
    student.addEventListener('change', () => { open.disabled = !student.value; });
    filters.forEach(filter => filter.addEventListener('change', () => {
        assignedChoices(filter);
        student.value = '';
        student.disabled = true;
        open.disabled = true;
        // Submit only the new period/class; never carry the previous student over.
        if (form.checkValidity()) form.requestSubmit();
    }));
    form.addEventListener('submit', event => {
        if (event.submitter !== open) student.disabled = true;
        else if (!student.value) event.preventDefault();
    });
})();
