const {test}=require('node:test');const assert=require('node:assert/strict');const {spawnSync}=require('node:child_process');
test('Regular vocational grades and descriptions follow the selected teacher among three, never their average',()=>{
const php=String.raw`<?php
require 'tests/fixtures/rapor-autosave-setup.php';require 'includes/rapor_print_data.php';require 'includes/rapor_print_view.php';$_SESSION=['user_id'=>900,'role_id'=>1];
$db->exec("UPDATE mapel SET nama_mapel='Kejuruan TKJ' WHERE id=1;UPDATE nilai_komponen SET nilai=80 WHERE siswa_id=1 AND komponen_id IN(1,2);UPDATE capaian_penilaian SET deskripsi='Capaian Guru A' WHERE komponen_id=1 AND siswa_id=1;
INSERT INTO guru(id,user_id,nama_lengkap) VALUES(3,103,'Guru Ketiga');
INSERT INTO pengajaran(id,guru_id,mapel_id,kelas_id,tahun_ajaran,semester,kkm) VALUES(4,2,1,1,'2026/2027','Ganjil',75),(5,3,1,1,'2026/2027','Ganjil',75),(6,2,1,1,'2026/2027','Genap',75);
INSERT INTO komponen_penilaian(id,pengajaran_id,nama_komponen,bobot,urutan) VALUES(4,4,'UTS',100,1),(5,5,'UTS',100,1),(6,6,'UTS',100,1);
INSERT INTO nilai_komponen(komponen_id,siswa_id,nilai) VALUES(4,1,90),(5,1,70),(6,1,100),(4,2,55);
INSERT INTO capaian_penilaian(komponen_id,siswa_id,deskripsi,saran) VALUES(4,1,'Capaian Guru B','Saran B'),(5,1,'Capaian Guru C',''),(6,1,'Semester berbeda','')");
$grades=$db->query('SELECT * FROM nilai_komponen ORDER BY id')->fetchAll();$stored=$db->query('SELECT * FROM rapor_mapel ORDER BY id')->fetchAll();
foreach([10,11,12] as $level){
 $title=$level===10?'Dasar-Dasar Program Keahlian':'Konsentrasi Keahlian';$r=rapor_load($db,1);$r['nama_kelas']=$level.' TKJ 1';$r['mapel'][0]=array_replace($r['mapel'][0],['pengajaran_id'=>4,'nama_mapel'=>$title,'nilai_akhir'=>12,'nama_guru'=>'Guru lama','deskripsi'=>'Deskripsi lama']);
 if($level>=11)$r['mapel'][]=['nama_mapel'=>'Mata Pelajaran Pilihan','nilai_akhir'=>12,'nama_guru'=>'Guru lama','deskripsi'=>'Teks lama','kelompok'=>'Kejuruan','saran'=>''];
 $source=rapor_sources($db,1,1,'2026/2027','Ganjil','UTS');$selection=rapor_selected_vocational_source($r['mapel'],$source,$level);ck($selection['pengajaran_id']==4,'Exact teaching ID selected');
 $values=rapor_print_source_values($db,$r,$teachers,$descriptions);ck($values[$title]===90.0&&$teachers[$title]==='Guru Dua'&&$descriptions['titles'][$title]==='Capaian Guru B','Grade90 and only teacher B description');
 $editor=rapor_vocational_live_rows($r['mapel'],$source,$level);$editor=rapor_apply_source_descriptions($editor,['nama_kelas'=>$r['nama_kelas'],'print_source_descriptions'=>rapor_description_sources($source,$level,$editor)]);ck($editor[0]['nilai_akhir']===90.0&&$editor[0]['nama_guru']==='Guru Dua'&&$editor[0]['deskripsi']==='Capaian Guru B','Editor agrees with print');
 $r['print_source_values']=$values;$r['print_source_teachers']=$teachers;$r['print_source_descriptions']=$descriptions;$rows=rapor_print_apply_source_values(rapor_print_template_rows($r['mapel'],$r),$r);$matches=array_values(array_filter($rows,fn($row)=>$row['nama_mapel']===$title));ck(count($matches)===1&&$matches[0]['nilai_akhir']===90.0&&$matches[0]['deskripsi']==='Capaian Guru B','One selected vocational print row');
 if($level>=11)ck($values['Mata Pelajaran Pilihan']===90.0&&$teachers['Mata Pelajaran Pilihan']==='Guru Dua'&&$descriptions['titles']['Mata Pelajaran Pilihan']==='Capaian Guru B','Elective mirrors same selected teacher');
 $r['mapel'][0]['pengajaran_id']=5;$values=rapor_print_source_values($db,$r,$teachers,$descriptions);ck($values[$title]===70.0&&$teachers[$title]==='Guru Ketiga'&&$descriptions['titles'][$title]==='Capaian Guru C','Switch to teacher C updates all fields');
 $r['mapel'][0]['pengajaran_id']=6;$values=rapor_print_source_values($db,$r);ck($values[$title]===null,'Selected other-semester assignment cannot fall back to an unrelated teacher');
 $r['mapel']=[];ck(rapor_print_source_values($db,$r)[$title]===null,'No arbitrary teacher or average when unselected');
}
ck($db->query('SELECT * FROM nilai_komponen ORDER BY id')->fetchAll()===$grades,'All scores remain unchanged');ck($db->query('SELECT * FROM rapor_mapel ORDER BY id')->fetchAll()===$stored,'Saved reports untouched');
$r=rapor_load($db,1);$r['nama_kelas']='10 TKJ 1';$r['mapel'][0]['nama_mapel']='Dasar-Dasar Program Keahlian';$r['mapel'][0]['pengajaran_id']=4;
$db->exec('DELETE FROM nilai_komponen WHERE komponen_id=5 AND siswa_id=1');ck(rapor_print_source_values($db,$r)['Dasar-Dasar Program Keahlian']===90.0,'Unselected teacher missing grade does not hide selected mark');
$db->exec('UPDATE nilai_komponen SET nilai=0 WHERE komponen_id=4 AND siswa_id=1');ck(rapor_print_source_values($db,$r)['Dasar-Dasar Program Keahlian']===0.0,'Selected zero preserved');
$db->exec('DELETE FROM nilai_komponen WHERE komponen_id=4 AND siswa_id=1');ck(rapor_print_source_values($db,$r)['Dasar-Dasar Program Keahlian']===null,'Selected missing mark stays blank rather than averaging others');echo 'OK';`;
const r=spawnSync('C:/xampp/php/php.exe',[],{input:php,encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'OK');
});
