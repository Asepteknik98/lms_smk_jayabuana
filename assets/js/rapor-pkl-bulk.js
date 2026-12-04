(() => {
    'use strict';
    const preview=document.querySelector('[data-pkl-bulk-preview]');
    if(preview){preview.scrollIntoView({block:'start'});const heading=preview.querySelector('h3');if(heading){heading.tabIndex=-1;heading.focus({preventScroll:true});}}
    document.querySelectorAll('[data-pkl-bulk-form]').forEach(form=>{
        const checks=[...form.querySelectorAll('input[name="students[]"]')],label=form.querySelector('[data-pkl-selected-count]');
        const update=()=>{if(label)label.textContent=checks.filter(c=>c.checked).length+' siswa dipilih';};
        checks.forEach(c=>c.addEventListener('change',update));
        form.querySelectorAll('[data-pkl-select]').forEach(b=>b.addEventListener('click',()=>{checks.forEach(c=>{if(!c.disabled)c.checked=b.dataset.pklSelect==='all';});update();}));update();
    });
})();
