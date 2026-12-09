const {test}=require('node:test'),assert=require('node:assert/strict'),{spawnSync}=require('node:child_process');
test('Teacher weight edits save despite conflicting classes, synchronize compatible classes and preserve scores',()=>{
const php=String.raw`<?php
require 'config/database.php';require 'includes/komponen_bobot_guru.php';$db=Database::getInstance();
function ck($v,$m){if(!$v)throw new RuntimeException($m);}function reject($f){try{$f();}catch(RuntimeException $e){return;}throw new LogicException('Invalid write accepted');}
$db->exec('CREATE TEMPORARY TABLE pengajaran(id INT PRIMARY KEY,guru_id INT,tahun_ajaran VARCHAR(10),semester VARCHAR(10))');
$db->exec('CREATE TEMPORARY TABLE komponen_penilaian(id INT AUTO_INCREMENT PRIMARY KEY,pengajaran_id INT,nama_komponen VARCHAR(100),bobot DECIMAL(6,2),urutan INT)');
$db->exec('CREATE TEMPORARY TABLE nilai_komponen(komponen_id INT,siswa_id INT,nilai DECIMAL(6,2))');
$db->exec("INSERT INTO pengajaran VALUES(1,1,'2026/2027','Ganjil'),(2,1,'2026/2027','Ganjil'),(3,2,'2026/2027','Ganjil'),(4,1,'2026/2027','Genap'),(5,1,'2025/2026','Ganjil')");
foreach([1,2,3,4,5] as $id)$db->exec("INSERT INTO komponen_penilaian(pengajaran_id,nama_komponen,bobot,urutan) VALUES($id,'UTS',40,1),($id,'UAS',60,2)");
$db->exec('INSERT INTO nilai_komponen VALUES(1,1,80),(2,1,90),(3,2,75),(4,2,85)');$scores=$db->query('SELECT * FROM nilai_komponen ORDER BY komponen_id')->fetchAll();$ids=$db->query('SELECT id FROM komponen_penilaian ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
ck(kbg_save($db,1,1,'update',1,'UTS',30)===2,'All own classes updated');ck((float)$db->query('SELECT bobot FROM komponen_penilaian WHERE id=3')->fetchColumn()===30.0,'Other class gets weight');
ck($db->query('SELECT id FROM komponen_penilaian ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)===$ids,'Existing component IDs preserved');
foreach([3,4,5] as $id)ck((float)$db->query("SELECT bobot FROM komponen_penilaian WHERE pengajaran_id=$id AND nama_komponen='UTS'")->fetchColumn()===40.0,'Other teacher or period unchanged');
ck(kbg_save($db,1,1,'add',0,'Ujian Praktik',10)===2,'Missing components added for both classes');ck((int)$db->query("SELECT COUNT(*) FROM komponen_penilaian WHERE nama_komponen='Ujian Praktik'")->fetchColumn()===2,'New component scope');
$before=$db->query('SELECT * FROM komponen_penilaian ORDER BY id')->fetchAll();reject(fn()=>kbg_save($db,2,1,'update',1,'UTS',20));reject(fn()=>kbg_save($db,1,1,'update',1,'UAS',20));reject(fn()=>kbg_save($db,1,1,'update',1,'UTS',101));
$db->exec("INSERT INTO komponen_penilaian(pengajaran_id,nama_komponen,bobot,urutan) VALUES(2,'Kehadiran',10,4)");
$db->exec("INSERT INTO pengajaran VALUES(6,1,'2026/2027','Ganjil');INSERT INTO komponen_penilaian(pengajaran_id,nama_komponen,bobot,urutan) VALUES(6,'UTS',40,1),(6,'UAS',30,2),(6,'Kehadiran',30,3)");
$targetBefore=$db->query('SELECT * FROM komponen_penilaian WHERE pengajaran_id=2 ORDER BY id')->fetchAll();$skipped=[];
ck(kbg_save($db,1,1,'update',1,'UTS',29,$skipped)===2,'Selected and compatible classes save despite conflict');ck(array_keys($skipped)===[2],'Conflicting class reported');ck((float)$db->query('SELECT bobot FROM komponen_penilaian WHERE id=1')->fetchColumn()===29.0,'Actual edit saved');
ck($db->query('SELECT * FROM komponen_penilaian WHERE pengajaran_id=2 ORDER BY id')->fetchAll()===$targetBefore,'Conflicting class preserved without deleting or zeroing components');
ck((float)$db->query("SELECT bobot FROM komponen_penilaian WHERE pengajaran_id=6 AND nama_komponen='UTS'")->fetchColumn()===29.0,'Compatible class synchronized');ck((float)$db->query('SELECT SUM(bobot) FROM komponen_penilaian WHERE pengajaran_id=6')->fetchColumn()===89.0,'Changed component keeps target total valid');
ck((float)$db->query("SELECT bobot FROM komponen_penilaian WHERE pengajaran_id=6 AND nama_komponen='UAS'")->fetchColumn()===30.0,'Different UAS weight is never copied from source');ck((float)$db->query("SELECT bobot FROM komponen_penilaian WHERE pengajaran_id=6 AND nama_komponen='Kehadiran'")->fetchColumn()===30.0,'Extra target component is retained unchanged');ck((int)$db->query("SELECT COUNT(*) FROM komponen_penilaian WHERE pengajaran_id=6 AND nama_komponen='Ujian Praktik'")->fetchColumn()===0,'Updating UTS never inserts unrelated components');
$before=$db->query('SELECT * FROM komponen_penilaian ORDER BY id')->fetchAll();reject(fn()=>kbg_save($db,1,1,'update',1,'UTS',45));ck($db->query('SELECT * FROM komponen_penilaian ORDER BY id')->fetchAll()===$before,'Invalid selected total rolls back all classes');
// Fix the conflicting total manually and verify it can participate in the next synchronization.
$extra=(int)$db->query("SELECT id FROM komponen_penilaian WHERE pengajaran_id=2 AND nama_komponen='Kehadiran'")->fetchColumn();$db->prepare('DELETE FROM komponen_penilaian WHERE id=?')->execute([$extra]);$skipped=[];ck(kbg_save($db,1,1,'update',1,'UTS',30,$skipped)===3&&$skipped===[],'All classes synchronize once compatible');
$db->exec("INSERT INTO pengajaran VALUES(7,1,'2026/2027','Ganjil');INSERT INTO komponen_penilaian(pengajaran_id,nama_komponen,bobot,urutan) VALUES(7,'Kehadiran',100,1)");$missingBefore=$db->query('SELECT * FROM komponen_penilaian WHERE pengajaran_id=7')->fetchAll();$skipped=[];kbg_save($db,1,1,'update',1,'UTS',29,$skipped);ck(isset($skipped[7])&&$db->query('SELECT * FROM komponen_penilaian WHERE pengajaran_id=7')->fetchAll()===$missingBefore,'Missing edited component is reported without inserting or changing other components');
foreach([3,4,5] as $pid)ck((float)$db->query("SELECT bobot FROM komponen_penilaian WHERE pengajaran_id=$pid AND nama_komponen='UTS'")->fetchColumn()===40.0,'Other teacher and periods remain untouched');
ck($db->query('SELECT * FROM nilai_komponen ORDER BY komponen_id')->fetchAll()===$scores,'No student grades changed');ck(!$db->inTransaction(),'Transactions closed');echo 'PASS';`;
const r=spawnSync('C:/xampp/php/php.exe',[],{input:php,encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'PASS');
});
