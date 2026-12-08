const {test}=require('node:test'),assert=require('node:assert/strict'),{spawnSync}=require('node:child_process');
test('History mirrors the displayed Pancasila teacher even when its final score is empty',()=>{
const php=String.raw`<?php
require 'includes/rapor_print_template.php';
foreach(['10 DPB 1','11 TKJ 1'] as $class)foreach([null,0,84.25] as $grade){
$r=['nama_kelas'=>$class,'print_source_values'=>['Pendidikan Pancasila'=>$grade,'Sejarah'=>$grade],'print_source_teachers'=>['Sejarah'=>'']];
$rows=[['nama_mapel'=>'PEND','kelompok'=>'Umum','nama_guru'=>'SURNIAH, S.Pd','nilai_akhir'=>12,'deskripsi'=>'Capaian Pancasila'],['nama_mapel'=>'Sejarah','kelompok'=>'Umum','nama_guru'=>'','nilai_akhir'=>99,'deskripsi'=>'']];
$out=rapor_print_apply_source_values($rows,$r);if($out[1]['nama_guru']!=='SURNIAH, S.Pd'||$out[1]['nilai_akhir']!==$grade||$out[1]['deskripsi']!=='Capaian Pancasila')throw new RuntimeException('History mirror failed');
}echo 'PASS';`;
const r=spawnSync('C:/xampp/php/php.exe',[],{input:php,encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'PASS');
});
