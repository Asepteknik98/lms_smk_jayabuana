const {test}=require('node:test');const assert=require('node:assert/strict');const {spawnSync}=require('node:child_process');
test('PAI refreshes blank regular reports for 10/11/12 from the selected teacher without writing grades',()=>{
const php=String.raw`<?php
require 'tests/fixtures/rapor-autosave-setup.php';require 'includes/rapor_print_data.php';require 'includes/rapor_print_view.php';$_SESSION=['user_id'=>900,'role_id'=>1];
$db->exec("UPDATE mapel SET nama_mapel='PENDIDIKAN AGAMA ISLAM' WHERE id=1;UPDATE guru SET nama_lengkap='AHMAD MAEHI, S.Pd.I' WHERE id=1;UPDATE nilai_komponen SET nilai=81.85 WHERE komponen_id IN(1,2) AND siswa_id=1;UPDATE capaian_penilaian SET deskripsi='Capaian PAI terbaru' WHERE komponen_id=1 AND siswa_id=1;UPDATE rapor_mapel SET nama_mapel='Pendidikan Agama Islam dan Budi Pekerti',nilai_akhir=NULL WHERE rapor_id=1;
INSERT INTO pengajaran(id,guru_id,mapel_id,kelas_id,tahun_ajaran,semester,kkm) VALUES(4,2,1,1,'2026/2027','Ganjil',75),(5,2,1,1,'2026/2027','Genap',75),(6,2,1,1,'2025/2026','Ganjil',75);
INSERT INTO komponen_penilaian(id,pengajaran_id,nama_komponen,bobot,urutan) VALUES(4,4,'UTS',100,1),(5,5,'UTS',100,1),(6,6,'UTS',100,1);
INSERT INTO nilai_komponen(komponen_id,siswa_id,nilai) VALUES(4,1,99),(5,1,100),(6,1,55);
INSERT INTO capaian_penilaian(komponen_id,siswa_id,deskripsi,saran) VALUES(4,1,'Guru lainnya','')");
$grades=$db->query('SELECT * FROM nilai_komponen ORDER BY id')->fetchAll();$stored=$db->query('SELECT * FROM rapor_mapel ORDER BY id')->fetchAll();$title='Pendidikan Agama Islam dan Budi Pekerti';
foreach([10,11,12] as $level){
$r=rapor_load($db,1);$r['nama_kelas']=$level.' TKJ 3';$source=rapor_sources($db,1,1,'2026/2027','Ganjil','UTS');$editor=rapor_pai_live_rows($r['mapel'],$source,$level);ck($editor[0]['nilai_akhir']===81.85&&$editor[0]['nama_guru']==='AHMAD MAEHI, S.Pd.I'&&$editor[0]['deskripsi']==='Capaian PAI terbaru','Editor uses exact selected source for grade '.$level);
$r['print_source_values']=rapor_print_source_values($db,$r,$teachers,$descriptions);$r['print_source_teachers']=$teachers;$r['print_source_descriptions']=$descriptions;ck($r['print_source_values'][$title]===81.85,'Not averaged with other PAI teacher');ck($teachers[$title]==='AHMAD MAEHI, S.Pd.I','Selected teacher preserved');
ob_start();rapor_print_render($r);$html=ob_get_clean();$doc=new DOMDocument;libxml_use_internal_errors(true);$doc->loadHTML($html);$xp=new DOMXPath($doc);$cells=$xp->query('//tr[@data-grade-row][td/div[@class="subject-name"]="'.$title.'"]/td[@class="score"]');ck($cells->length===1&&$cells[0]->textContent==='82','Print rounds latest PAI to82 for grade '.$level);
$other=$r;$other['siswa_id']=2;ck(rapor_print_source_values($db,$other)[$title]===86.0,'Own student grade');
$other=$r;$other['mapel'][0]['pengajaran_id']=4;$v=rapor_print_source_values($db,$other,$teachers);ck($v[$title]===99.0&&$teachers[$title]==='Guru Dua','Teacher selection changes exact source');
$other=$r;$other['semester']='Genap';ck(rapor_print_source_values($db,$other)[$title]===null,'Out of period selected ID cannot borrow another teacher');$other['mapel'][0]['pengajaran_id']=5;ck(rapor_print_source_values($db,$other)[$title]===100.0,'Valid Genap assignment');
$other=$r;$other['tahun_ajaran']='2025/2026';ck(rapor_print_source_values($db,$other)[$title]===null,'Year-scoped selected assignment');
$other=$r;$other['mapel']=[];ck(rapor_print_source_values($db,$other)[$title]===null,'Multiple teachers without selection never guessed');
}
$single=rapor_print_single($db,1);$batch=rapor_print_batch($db,1,'2026/2027','Ganjil','UTS');$same=array_values(array_filter($batch['reports'],fn($report)=>(int)$report['id']===1))[0];ck($single['print_source_values'][$title]===81.85&&$same['print_source_values'][$title]===81.85,'Single and class print agree');
ck($db->query('SELECT * FROM nilai_komponen ORDER BY id')->fetchAll()===$grades,'No component grade writes');ck($db->query('SELECT * FROM rapor_mapel ORDER BY id')->fetchAll()===$stored,'No stored report changes');
$db->exec('UPDATE nilai_komponen SET nilai=0 WHERE siswa_id=1 AND komponen_id IN(1,2)');ck(rapor_print_source_values($db,$single)[$title]===0.0,'Zero is valid');
$db->exec('DELETE FROM nilai_komponen WHERE siswa_id=1 AND komponen_id=1');ck(rapor_print_source_values($db,$single)[$title]===null,'Incomplete score blank, never borrowed');echo 'OK';`;
const r=spawnSync('C:/xampp/php/php.exe',[],{input:php,encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'OK');
});
