const {test}=require('node:test');const assert=require('node:assert/strict');
const {spawnSync}=require('node:child_process');const fs=require('node:fs');const os=require('node:os');const path=require('node:path');const {pathToFileURL}=require('node:url');
const chrome=process.env.CHROME_BINARY||'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
test('Real Chrome fits rank-bearing 9- and 12-subject reports into two F4 sheets each',{skip:!fs.existsSync(chrome)},()=>{
    const php=String.raw`<?php
require 'includes/rapor_print_view.php';
foreach([9,12] as $count){
 $r=['nama_siswa'=>'Siswa Uji '.$count,'nis'=>'001','nisn'=>'0001','nama_kelas'=>'X A','jurusan'=>'TKJ','tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UTS','sakit'=>0,'izin'=>0,'alfa'=>0,'catatan_wali_kelas'=>'Terus tingkatkan semangat belajar.','nama_kepala_sekolah'=>'Kepala Sekolah','nama_wali_kelas'=>'Wali Kelas','tempat_terbit'=>'Tangerang','tanggal_terbit'=>'2026-11-03','mapel'=>[],'ekstra'=>[['nama_kegiatan'=>'Pramuka','grade'=>'A']],'peringkat'=>['peringkat'=>2,'peserta'=>30,'sementara'=>false]];
 $r['nip_kepala_sekolah']='001234567890';$level=$count===9?12:10;$r['nama_kelas']=$level.' A';$names=[];foreach(rapor_print_curriculum($level) as $subjects)$names=array_merge($names,$subjects);
 for($i=0;$i<$count;$i++)$r['mapel'][]=['nama_mapel'=>$names[$i],'nama_guru'=>'Guru Pengajar','kelompok'=>$i<4?'Umum':'Kejuruan','nilai_akhir'=>85,'deskripsi'=>'Memahami dan menerapkan materi pembelajaran dengan baik.','saran'=>'Pertahankan ketelitian dalam menyelesaikan tugas.'];
 rapor_print_render($r);
}
?>`;
    const rendered=spawnSync(process.env.PHP_BINARY||'C:\\xampp\\php\\php.exe',[],{input:php,encoding:'utf8',cwd:path.resolve(__dirname,'..')});assert.equal(rendered.status,0,rendered.stderr);
    const temp=fs.mkdtempSync(path.join(os.tmpdir(),'lms-rapor-rank-print-'));
    const html=`<!doctype html><html><head><meta charset="utf-8"><base href="${pathToFileURL(path.resolve('admin')+path.sep).href}"><style>${fs.readFileSync('assets/css/rapor-print.css','utf8')}</style></head><body><nav class="print-toolbar"><button id="print-button" disabled>Cetak</button></nav><p class="notice" id="layout-status"></p>${rendered.stdout}<script>${fs.readFileSync('assets/js/rapor-print.js','utf8')}</script></body></html>`;
    const footerCheck=`<script>window.addEventListener('load',()=>setTimeout(()=>{document.body.dataset.footerClear=String([...document.querySelectorAll('.sheet')].every(sheet=>{const content=sheet.querySelector('.sheet-content');const footer=sheet.querySelector('.page-footer');const bounds=footer.getBoundingClientRect();return content.lastElementChild.getBoundingClientRect().bottom<=bounds.top&&footer.scrollWidth<=footer.clientWidth&&parseFloat(getComputedStyle(footer.firstElementChild).fontSize)>=10;}));},250));</script>`;
    const alignmentCheck=`<script>window.addEventListener('load',()=>setTimeout(()=>{document.body.dataset.signaturesAligned=String([...document.querySelectorAll('.signatures')].every(group=>{const names=[...group.children].map(block=>block.querySelector('strong').getBoundingClientRect().top);return Math.max(...names)-Math.min(...names)<1;}));},250));</script>`;
    const file=path.join(temp,'fixture.html');fs.writeFileSync(file,html.replace('</body>',footerCheck+alignmentCheck+'</body>'));
    try{
        const result=spawnSync(chrome,['--headless','--no-sandbox','--in-process-gpu','--disable-gpu','--disable-software-rasterizer','--no-first-run','--disable-background-networking','--disable-extensions',`--user-data-dir=${path.join(temp,'profile')}`,'--virtual-time-budget=3000','--dump-dom',pathToFileURL(file).href],{encoding:'utf8',timeout:25000,maxBuffer:4000000});
        assert.equal(result.status,0,result.error?.message||result.stderr);
        assert.match(result.stdout,/<body class="print-ready"[^>]*>/,result.stdout.match(/id="layout-status"[^>]*>([^<]*)/)?.[1]);
        assert.match(result.stdout,/2 siswa, 4 halaman F4/);assert.equal((result.stdout.match(/class="ranking-total"/g)||[]).length,2);assert.match(result.stdout,/class="ranking-value">2<\/td><td>dari 30 siswa/);
        assert.match(result.stdout,/data-footer-clear="true"/,'Footer must fit, remain readable and stay below report contents');
        assert.match(result.stdout,/data-signatures-aligned="true"/,'Principal, homeroom teacher and parent signatures must share a name baseline');
        assert.equal((result.stdout.match(/<span>RAPORT SMK JAYA BUANA \| SEMESTER GANJIL 2026\/2027<\/span>/g)||[]).length,4);
        assert.equal((result.stdout.match(/class="head-signature"/g)||[]).length,2);
        assert.equal((result.stdout.match(/NIP: 001234567890/g)||[]).length,2);
        const pdf=path.join(temp,'signature.pdf');
        const printed=spawnSync(chrome,['--headless','--no-sandbox','--disable-gpu','--no-first-run','--disable-background-networking',`--user-data-dir=${path.join(temp,'profile-pdf')}`,'--virtual-time-budget=3000','--no-pdf-header-footer',`--print-to-pdf=${pdf}`,pathToFileURL(file).href],{encoding:'utf8',timeout:25000});
        assert.equal(printed.status,0,printed.error?.message||printed.stderr);
        const bytes=fs.readFileSync(pdf).toString('latin1');assert.ok(bytes.startsWith('%PDF-'));assert.equal((bytes.match(/\/Type\s*\/Page\b/g)||[]).length,4,'Two complete F4 pages per student with signature and NIP');
    }finally{
        const target=fs.realpathSync(temp);assert.equal(path.dirname(target),fs.realpathSync(os.tmpdir()));assert.ok(path.basename(target).startsWith('lms-rapor-rank-print-'));fs.rmSync(target,{recursive:true,force:true,maxRetries:5,retryDelay:100});
    }
});
