/* Independent PKL print layout: exactly one F4 sheet per report, with no clipped content. */
(() => {
    'use strict';
    const button=document.getElementById('pkl-print-button'),status=document.getElementById('pkl-layout-status');
    const sheets=[...document.querySelectorAll('.pkl-sheet')];
    function fit(){
        let valid=sheets.length>0;
        for(const sheet of sheets){
            const content=sheet.querySelector('.pkl-content');let fits=false;
            for(const font of [8.7,8.4,8.1,7.8,7.5,7.2]){
                sheet.classList.toggle('pkl-compact',font<8.1);sheet.style.setProperty('--pkl-font',font+'pt');const style=getComputedStyle(sheet);
                const available=sheet.clientHeight-parseFloat(style.paddingTop)-parseFloat(style.paddingBottom);
                fits=content.scrollHeight<=available+1&&[...content.querySelectorAll('td,dd,strong')].every(e=>e.scrollWidth<=e.clientWidth+1);
                if(fits)break;
            }
            sheet.classList.toggle('pkl-fit-error',!fits);valid&&=fits;
        }
        document.body.classList.toggle('pkl-ready',valid);if(button)button.disabled=!valid;document.querySelectorAll('[data-pkl-review-button]').forEach(b=>b.disabled=!valid);
        if(status)status.textContent=valid?'Siap: '+sheets.length+' siswa, '+sheets.length+' halaman F4. Satu lembar per siswa.':'Ada isian terlalu panjang untuk satu lembar. Ringkas deskripsi/catatan pada rapor bertanda merah; teks tidak dipotong.';
        return valid;
    }
    // The load event already waits for image dimensions; do not block on decode promises.
    const ready=()=>{fit();document.fonts?.ready.then(fit);};
    if(document.readyState==='complete')ready();else window.addEventListener('load',ready,{once:true});
    button?.addEventListener('click',()=>{if(fit())window.print();});window.addEventListener('beforeprint',fit);
})();
