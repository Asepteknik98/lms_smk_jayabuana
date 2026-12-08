const {test}=require('node:test'),assert=require('node:assert/strict'),{spawnSync}=require('node:child_process');
test('Teacher weights propagate atomically only within the same period and preserve scores and IDs',()=>{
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
$db->exec("INSERT INTO komponen_penilaian(pengajaran_id,nama_komponen,bobot,urutan) VALUES(2,'Kehadiran',1,4)");$before=$db->query('SELECT * FROM komponen_penilaian ORDER BY id')->fetchAll();reject(fn()=>kbg_save($db,1,1,'update',1,'UTS',30));ck($db->query('SELECT * FROM komponen_penilaian ORDER BY id')->fetchAll()===$before,'Conflicting target rolls back every class');
ck($db->query('SELECT * FROM nilai_komponen ORDER BY komponen_id')->fetchAll()===$scores,'No student grades changed');ck(!$db->inTransaction(),'Transactions closed');echo 'PASS';`;
const r=spawnSync('C:/xampp/php/php.exe',[],{input:php,encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'PASS');
});
