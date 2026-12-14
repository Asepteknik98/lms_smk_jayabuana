const {test}=require('node:test');const assert=require('node:assert/strict');const {spawnSync}=require('node:child_process');const path=require('node:path');
test('Individual UTS/UAS descriptions save, reopen, reach reports and preserve grades/advice',()=>{
const php=String.raw`<?php
require 'tests/fixtures/rapor-autosave-setup.php';require 'includes/rekap_deskripsi.php';require 'includes/rapor_print_data.php';$_SESSION=['user_id'=>900,'role_id'=>1];
$grades=$db->query('SELECT * FROM nilai_komponen ORDER BY id')->fetchAll();$components=$db->query('SELECT * FROM komponen_penilaian ORDER BY id')->fetchAll();$reports=$db->query('SELECT * FROM rapor_mapel ORDER BY id')->fetchAll();$history=$db->query('SELECT * FROM riwayat_nilai ORDER BY id')->fetchAll();
$info=rd_context($db,1,1,1,'UTS');ck($info['deskripsi']==='Capaian','Existing text loads');
rd_save($db,1,1,1,'UTS','Capaian khusus <siswa>', $info['versi']);$fresh=rd_context($db,1,1,1,'UTS');ck($fresh['deskripsi']==='Capaian khusus <siswa>','Saved text reopens');
ck(rd_context($db,1,1,2,'UTS')['deskripsi']==='Capaian','Other student unchanged');
reject(fn()=>rd_save($db,1,1,1,'UTS','stale',$info['versi']));
rd_save($db,1,1,1,'UTS','Deskripsi hasil edit',$fresh['versi']);ck(rd_context($db,1,1,1,'UTS')['deskripsi']==='Deskripsi hasil edit','Edit persists');
$uas=rd_context($db,1,1,1,'UAS');rd_save($db,1,1,1,'UAS','Capaian UAS tersendiri',$uas['versi']);ck(rd_context($db,1,1,1,'UTS')['deskripsi']==='Deskripsi hasil edit','UTS and UAS isolated');
ck(rapor_sources($db,1,1,'2026/2027','Ganjil','UTS')[1]['deskripsi']==='Deskripsi hasil edit','UTS report source');ck(rapor_sources($db,1,1,'2026/2027','Ganjil','UAS')[1]['deskripsi']==='Capaian UAS tersendiri','UAS report source');
$report=rapor_load($db,1);$report['print_source_values']=rapor_print_source_values($db,$report,$teachers,$descriptions);$report['print_source_descriptions']=$descriptions;$rows=rapor_print_apply_source_values($report['mapel'],$report);ck($rows[0]['deskripsi']==='Deskripsi hasil edit','Saved report print uses current description');
reject(fn()=>rd_context($db,2,1,1,'UTS'));reject(fn()=>rd_save($db,1,1,3,'UTS','Asing','invalid'));reject(fn()=>rd_context($db,1,1,1,'other'));reject(fn()=>rd_save($db,1,1,1,'UTS',str_repeat('a',2001),'invalid'));reject(fn()=>rd_save($db,1,1,1,'UTS',[],'invalid'));
$missing=rd_context($db,1,2,1,'UAS');ck($missing['komponen_id']===null,'Missing component shown');reject(fn()=>rd_save($db,1,2,1,'UAS','No component',$missing['versi']));
ck($db->query('SELECT * FROM nilai_komponen ORDER BY id')->fetchAll()===$grades,'All existing grades preserved');ck($db->query('SELECT * FROM komponen_penilaian ORDER BY id')->fetchAll()===$components,'No weight or component changes');ck($db->query('SELECT * FROM riwayat_nilai ORDER BY id')->fetchAll()===$history,'No grade history writes');ck($db->query('SELECT * FROM rapor_mapel ORDER BY id')->fetchAll()===$reports,'No report snapshot rewrite');ck($db->query('SELECT saran FROM capaian_penilaian WHERE komponen_id=1 AND siswa_id=1')->fetchColumn()==='Saran','Old advice preserved');echo 'OK';`;
const r=spawnSync('C:/xampp/php/php.exe',[],{input:php,encoding:'utf8',cwd:path.resolve(__dirname,'..')});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'OK');
});
