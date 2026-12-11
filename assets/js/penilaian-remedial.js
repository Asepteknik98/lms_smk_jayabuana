/* Limit the list to ten collapsed rows; opening an answer keeps the list scrollable. */
(() => {
    const viewport = document.querySelector('.remedial-grade-scroll');
    const table = viewport?.querySelector('table');
    if (!table) return;
    let frame;
    function fitRows() {
        const rows = Array.from(table.tBodies[0]?.rows || []);
        if (rows.length <= 10) {
            viewport.style.maxHeight = 'none';
            return;
        }
        const height = rows.slice(0, 10).reduce((sum, row) => {
            const body = row.querySelector('.remedial-grade-answer[open] > .remedial-grade-answer-body');
            return sum + row.getBoundingClientRect().height - (body?.getBoundingClientRect().height || 0);
        }, table.tHead.getBoundingClientRect().height);
        viewport.style.maxHeight = `${Math.ceil(height + 2)}px`;
    }
    function schedule() {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(fitRows);
    }
    if ('ResizeObserver' in window) new ResizeObserver(schedule).observe(table);
    window.addEventListener('resize', schedule);
    document.fonts?.ready.then(schedule);
    schedule();
})();
