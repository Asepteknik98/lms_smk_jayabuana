(() => {
    const field = document.getElementById('student-description');
    const counter = document.getElementById('description-count');
    if (!field || !counter) return;
    const update = () => { counter.textContent = `${Array.from(field.value).length} / 2000`; };
    field.addEventListener('input', update);
    update();
})();
