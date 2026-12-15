const {test}=require('node:test');const assert=require('node:assert/strict');const {spawnSync}=require('node:child_process');
test('Saved blank PJOK refreshes from the same live grade as Pencak Silat without changing stored scores',()=>{
const php=String.raw`<?php
require 'tests/fixtures/rapor-autosave-setup.php';require 'includes/rapor_print_data.php';require 'includes/rapor_print_view.php';$_SESSION=['user_id'=>900,'role_id'=>1];
$db->exec("UPDATE mapel SET nama_mapel='Pendidikan Jasmani Olahraga dan Kesehatan' WHERE id=1;UPDATE guru SET nama_lengkap='ABDUL MUTHOLIB, SM' WHERE id=1;UPDATE nilai_komponen SET nilai=88.73 WHERE komponen_id IN(1,2) AND siswa_id=1;UPDATE capaian_penilaian SET deskripsi='Capaian PJOK terbaru' WHERE komponen_id=1 AND siswa_id=1;
INSERT INTO pengajaran(id,guru_id,mapel_id,kelas_id,tahun_ajaran,semester,kkm) VALUES(4,2,1,1,'2026/2027','Genap',75);
INSERT INTO komponen_penilaian(id,pengajaran_id,nama_komponen,bobot,urutan) VALUES(4,4,'UTS',100,1);
INSERT INTO nilai_komponen(komponen_id,siswa_id,nilai) VALUES(4,1,100)");
$grades=$db->query('SELECT * FROM nilai_komponen ORDER BY id')->fetchAll();$stored=$db->query('SELECT * FROM rapor_mapel ORDER BY id')->fetchAll();
$r=rapor_load($db,1);$r['nama_kelas']='10 TKJ 1';$r['mapel'][0]['nama_mapel']='Pendidikan Jasmani, Olahraga & Kesehatan';$r['mapel'][0]['nilai_akhir']=null;$r['mulok']=rapor_mulok($db,$r);$before=$r;
$r['print_source_values']=rapor_print_source_values($db,$r,$teachers,$descriptions);$r['print_source_teachers']=$teachers;$r['print_source_descriptions']=$descriptions;
$title='Pendidikan Jasmani, Olahraga & Kesehatan';ck($r['print_source_values'][$title]===88.73&&$r['mulok']['nilai_akhir']===88.73,'PJOK and Pencak share raw final grade');ck($teachers[$title]==='ABDUL MUTHOLIB, SM','Correct source teacher');
$rows=rapor_print_apply_source_values($r['mapel'],$r);ck($rows[0]['nilai_akhir']===88.73&&$rows[0]['deskripsi']==='Capaian PJOK terbaru','Saved blank PJOK refreshes');
ob_start();rapor_print_render($r);$html=ob_get_clean();$doc=new DOMDocument;libxml_use_internal_errors(true);$doc->loadHTML($html);$xp=new DOMXPath($doc);
foreach([$title,'Pencak Silat'] as $name){$cells=$xp->query('//tr[@data-grade-row][td/div[@class="subject-name"]="'.$name.'"]/td[@class="score"]');ck($cells->length===1&&$cells[0]->textContent==='89','Both printed marks equal 89: '.$name);}
ck($db->query('SELECT * FROM nilai_komponen ORDER BY id')->fetchAll()===$grades,'All original component scores untouched');ck($db->query('SELECT * FROM rapor_mapel ORDER BY id')->fetchAll()===$stored,'All saved report rows untouched');
$other=$r;$other['siswa_id']=2;$v=rapor_print_source_values($db,$other,$teachers);ck($v[$title]===86.0,'Each student uses own grade');
$other=$r;$other['semester']='Genap';$v=rapor_print_source_values($db,$other,$teachers);ck($v[$title]===100.0&&$teachers[$title]==='Guru Dua','Period-specific teacher and grade');
$other=$r;$other['tahun_ajaran']='2025/2026';$v=rapor_print_source_values($db,$other,$teachers);ck(!array_key_exists($title,$v),'Other year does not borrow current mark');
foreach(['UTS','UAS'] as $period){$other=$r;$other['jenis']=$period;ck(rapor_print_source_values($db,$other)[$title]===88.73,'Final semester grade for '.$period);}
$db->exec('UPDATE nilai_komponen SET nilai=0 WHERE komponen_id IN(1,2) AND siswa_id=1');ck(rapor_print_source_values($db,$r)[$title]===0.0,'Zero remains a real mark');
$db->exec('DELETE FROM nilai_komponen WHERE komponen_id=1 AND siswa_id=1');ck(rapor_print_source_values($db,$r)[$title]===null,'Incomplete source remains empty');
echo 'OK';`;
const r=spawnSync('C:/xampp/php/php.exe',[],{input:php,encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'OK');
});
