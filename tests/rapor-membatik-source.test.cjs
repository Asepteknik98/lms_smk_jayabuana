const {test}=require('node:test');const assert=require('node:assert/strict');const {spawnSync}=require('node:child_process');
test('Membatik mirrors Muatan Lokal while both rows remain and stored grades stay intact',()=>{
const php=String.raw`<?php
require 'tests/fixtures/rapor-autosave-setup.php';require 'includes/rapor_print_data.php';require 'includes/rapor_print_view.php';$_SESSION=['user_id'=>900,'role_id'=>1];
$db->exec("UPDATE kelas SET nama_kelas='11 TKJ 1',tingkat='XI' WHERE id=1;UPDATE mapel SET nama_mapel='MUATAN LOKAL' WHERE id=1;UPDATE guru SET nama_lengkap='DEDE SAFITRI, S.Pd' WHERE id=1;UPDATE nilai_komponen SET nilai=88 WHERE siswa_id=1 AND komponen_id IN(1,2);UPDATE capaian_penilaian SET deskripsi='Capaian membatik sumber' WHERE komponen_id=1 AND siswa_id=1");
$grades=$db->query('SELECT * FROM nilai_komponen ORDER BY id')->fetchAll();$stored=$db->query('SELECT * FROM rapor_mapel ORDER BY id')->fetchAll();
$r=rapor_load($db,1);$r['nama_kelas']='11 TKJ 1';$r['mapel'][0]['nama_mapel']='MUATAN LOKAL';$r['mapel'][]=['pengajaran_id'=>2,'nama_mapel'=>'Membatik','nama_guru'=>'Guru lama','nilai_akhir'=>12,'deskripsi'=>'Teks lama','kelompok'=>'Mulok','saran'=>''];
$r['mulok']=rapor_mulok($db,$r);ck($r['mulok']['nilai_akhir']===88.0&&$r['mulok']['nama_guru']==='DEDE SAFITRI, S.Pd','Live homeroom Mulok');
$r['print_source_values']=rapor_print_source_values($db,$r,$teachers,$descriptions);$r['print_source_teachers']=$teachers;$r['print_source_descriptions']=$descriptions;
$rows=rapor_print_apply_source_values(rapor_print_template_rows($r['mapel'],$r),$r);$batik=array_values(array_filter($rows,fn($v)=>$v['nama_mapel']==='Membatik'));ck(count($batik)===1&&$batik[0]['nilai_akhir']===88.0&&$batik[0]['nama_guru']==='DEDE SAFITRI, S.Pd'&&$batik[0]['deskripsi']==='Capaian membatik sumber','Old saved Membatik reads the current source');ck(count(array_filter($rows,fn($v)=>$v['nama_mapel']==='MUATAN LOKAL'))===1,'Original Muatan Lokal remains');
ob_start();rapor_print_render($r);$html=ob_get_clean();$doc=new DOMDocument;libxml_use_internal_errors(true);$doc->loadHTML($html);$xp=new DOMXPath($doc);ck($xp->query('//tr[@data-grade-row][td/div[@class="subject-name"]="Membatik"]/td[@class="score" and normalize-space(.)="88"]')->length===1,'Rendered Membatik is 88');ck(str_contains($html,'DEDE SAFITRI')&&str_contains($html,'MUATAN LOKAL'),'Name and source row remain visible');
$other=$r;$other['semester']='Genap';$values=rapor_print_source_values($db,$other,$teachers,$descriptions);ck($values['Membatik']===null&&$teachers['Membatik']===''&&$descriptions['titles']['Membatik']==='','Other semester never borrows source');
$other=$r;$other['siswa_id']=2;$values=rapor_print_source_values($db,$other,$teachers,$descriptions);ck($values['Membatik']===86.0,'Other student uses own marks');
$db->exec('DELETE FROM nilai_komponen WHERE siswa_id=1 AND komponen_id=1');$values=rapor_print_source_values($db,$r,$teachers,$descriptions);ck($values['Membatik']===null&&$teachers['Membatik']==='DEDE SAFITRI, S.Pd','Missing grade remains blank with source teacher');
$db->prepare('INSERT INTO nilai_komponen(komponen_id,siswa_id,nilai) VALUES(1,1,88)')->execute();
ck($db->query('SELECT nilai FROM nilai_komponen WHERE komponen_id=2 AND siswa_id=1')->fetchColumn()==88,'UAS source retained');ck($db->query('SELECT * FROM rapor_mapel ORDER BY id')->fetchAll()===$stored,'No saved report changes');echo 'OK';`;
const r=spawnSync('C:/xampp/php/php.exe',[],{input:php,encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'OK');
});
