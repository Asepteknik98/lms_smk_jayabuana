const {test}=require('node:test'),assert=require('node:assert/strict'),{spawnSync}=require('node:child_process'),os=require('node:os');
for(const actor of ['admin','guru'])for(const selectedClass of [false,true])test(`Rapor ${actor} list opens without a student (class selected: ${selectedClass})`,()=>{
const code=String.raw`<?php
require 'tests/fixtures/rapor-autosave-setup.php';require 'config/auth.php';
$_SESSION['user_id']=${actor==='admin'?900:101};$_SESSION['role_id']=${actor==='admin'?1:2};unset($_SESSION['auth_password_version']);
$_SERVER['REQUEST_METHOD']='GET';$_SERVER['PHP_SELF']='/${actor}/rapor.php';$_SERVER['SCRIPT_NAME']=$_SERVER['PHP_SELF'];$_GET=${selectedClass?"['kelas_id'=>'1','tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UTS']":"[]"};$_POST=[];
ob_start();require '${actor}/rapor.php';$html=ob_get_clean();if(http_response_code()>=400)throw new RuntimeException('List failed');if(!str_contains($html,'rapor-workspace'))throw new RuntimeException('List missing');echo 'PASS';`;
const r=spawnSync('C:/xampp/php/php.exe',['-d','session.save_path='+os.tmpdir()],{input:code,encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'PASS');assert.equal(r.stderr,'');
});
