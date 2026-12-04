/* Presentation only: show the class concentration used by the default dropdown choice. */
(() => {
    'use strict';
    const classes=document.getElementById('pkl-class'),choice=document.getElementById('pkl-admin-konsentrasi'),hint=document.getElementById('pkl-concentration-hint');
    if(!classes||!choice||!hint)return;
    function update(){
        const name=classes.selectedOptions[0]?.dataset.concentration||'';
        choice.options[0].textContent=name?'Ikuti jurusan kelas: '+name:'Ikuti jurusan kelas';
        hint.textContent=choice.value?'Konsentrasi yang dipilih akan tampil pada rapor PKL.':(name?'Mengikuti jurusan kelas: '+name+'.':'Pilih kelas terlebih dahulu atau pilih konsentrasi dari daftar.');
    }
    classes.addEventListener('change',update);choice.addEventListener('change',update);update();
})();
