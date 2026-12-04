const {test}=require('node:test'),assert=require('node:assert/strict'),{spawnSync}=require('node:child_process'),os=require('node:os');
test('PKL Excel roundtrip, preview, empty and replace modes, validation and permissions',()=>{
const php=String.raw`<?php
require 'tests/fixtures/rapor-autosave-setup.php';require 'includes/rapor_pkl_import.php';
$sql=file_get_contents('database/2026_12_04_rapor_pkl.sql');$sql=preg_replace('/^\s*CONSTRAINT [^\n]+\n/m','',$sql);$sql=preg_replace('/,\s*\)/',"\n)",$sql);foreach(explode(';',str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql)) as $q)if(trim($q))$db->exec($q);
$regular=[];foreach(['rapor','rapor_mapel','nilai_komponen','rapor_administrasi'] as $t)$regular[$t]=$db->query('SELECT * FROM '.$t.' ORDER BY id')->fetchAll();
$db->exec("UPDATE kelas SET tingkat='XI' WHERE id IN(1,2)");$settings=['action'=>'assignment','kelas_id'=>1,'tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','wali_guru_id'=>1,'konsentrasi'=>'TKJ','tanggal_terbit'=>'2026-12-18','aktif'=>'1'];$id=pkl_admin_save($db,900,$settings);$a=pkl_assignment($db,$id,101);$state=pkl_class_state($db,$a);ck($state['total']===2&&$state['saved']===0&&$state['complete']===0,'Readiness distinguishes missing drafts');

$rows=pki_rows($db,$a);$file=tempnam(sys_get_temp_dir(),'pki');try{file_put_contents($file,pki_xlsx($rows));$decoded=ni_read_excel($file)['rows'];}finally{unlink($file);}ck($decoded[0][0]===pki_scope($a),'Real XLSX roundtrip retains scope');
$fields=array_keys(pki_fields());$set=static function(&$r,$key,$value)use($fields){$r[array_search($key,$fields,true)+2]=$value;};
$set($decoded[3],'nilai.0.guru_id','1');$set($decoded[3],'nilai.0.nilai','0');$set($decoded[3],'nilai.0.deskripsi','Capaian impor');$set($decoded[3],'sakit','3');$set($decoded[3],'ekstra.0','a');
$legacy=$decoded;$legacy[2]=array_map(static fn($v)=>str_replace('KKTP','IKTP',$v),$legacy[2]);ck(pki_plan($db,101,$id,$legacy,'empty')['targets']!==[],'Old IKTP template stays compatible');
$plan=pki_plan($db,101,$id,$decoded,'empty');ck(!pkl_load($db,$id,1)&&!pkl_load($db,$id,2),'Preview writes nothing');pkl_bulk_commit($db,101,$plan);$sid=(int)array_key_first($plan['targets']);$r=pkl_load($db,$id,$sid);ck((float)$r['payload']['nilai'][0]['nilai']===0.0&&$r['payload']['sakit']===3&&$r['payload']['ekstra'][0]['grade']==='A','Excel values save to correct columns');reject(fn()=>pkl_bulk_commit($db,101,$plan));
$set($decoded[3],'nilai.0.nilai','90');reject(fn()=>pki_plan($db,101,$id,$decoded,'empty'));$replace=pki_plan($db,101,$id,$decoded,'replace');pkl_bulk_commit($db,101,$replace);ck((float)pkl_load($db,$id,$sid)['payload']['nilai'][0]['nilai']===90.0,'Explicit replacement updates grade');
$bad=$decoded;$bad[0][0]='wrong period';reject(fn()=>pki_plan($db,101,$id,$bad,'replace'));$bad=$decoded;$bad[2][2]='wrong column';reject(fn()=>pki_plan($db,101,$id,$bad,'replace'));$bad=$decoded;$bad[3][0]='unknown';reject(fn()=>pki_plan($db,101,$id,$bad,'replace'));$bad=$decoded;$set($bad[3],'nilai.0.nilai','101');reject(fn()=>pki_plan($db,101,$id,$bad,'replace'));reject(fn()=>pki_plan($db,102,$id,$decoded,'replace'));
$bad=$decoded;$set($bad[3],'tanggal_mulai','2026-12-01');$set($bad[3],'tanggal_selesai','2026-01-01');reject(fn()=>pki_plan($db,101,$id,$bad,'replace'));
foreach($regular as $t=>$rows)ck($db->query('SELECT * FROM '.$t.' ORDER BY id')->fetchAll()===$rows,'Regular unchanged: '.$t);echo 'PASS';
`;
const r=spawnSync('C:/xampp/php/php.exe',['-d','session.save_path='+os.tmpdir()],{input:php,encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'PASS');
});
