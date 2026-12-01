const {test}=require('node:test');const assert=require('node:assert/strict');const {spawnSync}=require('node:child_process');
test('Existing class reports receive the selected teacher without replacing grades or attendance',()=>{
const php=String.raw`<?php
require 'config/database.php';require 'includes/rapor_batch.php';require 'includes/rapor_print_data.php';$db=Database::getInstance();
function ck($v,$m){if(!$v)throw new RuntimeException($m);}
foreach(['siswa'=>'id INT,kelas_id INT,nama_lengkap VARCHAR(100)','kelas'=>'id INT','guru'=>'id INT,nama_lengkap VARCHAR(100)','pengajaran'=>'id INT,kelas_id INT,tahun_ajaran VARCHAR(10),semester VARCHAR(10)','users'=>'id INT,username VARCHAR(100)'] as $name=>$schema)$db->exec("CREATE TEMPORARY TABLE $name($schema)");
foreach(['database/2026_10_28_rapor.sql','database/2026_11_03_rapor_administrasi.sql','database/2026_11_03_rapor_riwayat.sql'] as $file){$sql=preg_replace('/^--.*$/m','',file_get_contents($file));$sql=preg_replace('/^\s*CONSTRAINT fk_[^\n]+\n/m','',$sql);$sql=preg_replace('/,\s*\)/',"\n)",$sql);foreach(explode(';',str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql)) as $q)if(trim($q))$db->exec($q);}
$db->exec("INSERT INTO siswa VALUES(1,1,'Contoh')");$db->exec('INSERT INTO kelas VALUES(1)');$db->exec("INSERT INTO guru VALUES(1,'Guru Pilihan'),(2,'Guru Admin')");$db->exec("INSERT INTO pengajaran VALUES(1,1,'2026/2027','Ganjil')");
$db->exec("INSERT INTO rapor(siswa_id,kelas_id,tahun_ajaran,semester,jenis,nama_siswa,nama_kelas,nama_wali_kelas,nama_kepala_sekolah,tempat_terbit,tanggal_terbit,sakit) VALUES(1,1,'2026/2027','Ganjil','UTS','Contoh','X A','Nama lama','Kepala lama','Tempat lama','2026-11-01',3)");
$db->exec("INSERT INTO rapor_mapel(rapor_id,nama_mapel,nama_guru,urutan,nilai_akhir,sumber_diambil_pada) VALUES(1,'Matematika','Guru',1,85,NOW())");
$data=['kelas_id'=>1,'tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UTS','batch_action'=>'prepare','batch_complete'=>'1','pengajaran'=>['1'],'wali_guru_id'=>'1','tanggal_terbit'=>''];
$result=rapor_batch($db,$data,1);$r=rapor_load($db,1);ck($result['updated']===1&&$result['created']===0,'Existing report updated');ck($r['nama_wali_kelas']==='Guru Pilihan','Selected teacher saved');ck((int)$r['sakit']===3&&(float)$r['mapel'][0]['nilai_akhir']===85.0&&$r['tanggal_terbit']==='2026-11-01','Data retained');
$r=rapor_print_identity($db,$r);ck($r['nama_kepala_sekolah']==='AAN ANGSORI, M.Pd'&&$r['tempat_terbit']==='Kabupaten Tangerang','Fixed print identity');
$db->exec("INSERT INTO rapor_administrasi(kelas_id,tahun_ajaran,semester,jenis,wali_guru_id) VALUES(1,'2026/2027','Ganjil','UTS',2)");ck(rapor_print_identity($db,$r)['nama_wali_kelas']==='Guru Admin','Print honors configured teacher');
$db->exec('ALTER TABLE guru ADD nip VARCHAR(50) NULL');$db->exec("INSERT INTO guru VALUES(3,'Aan Angsori, M.Pd','001234567890')");
ck(rapor_print_identity($db,$r)['nip_kepala_sekolah']==='001234567890','NIP from unique matching master record retains leading zero');
$db->exec("INSERT INTO guru VALUES(4,'AAN ANGSORI M.Pd','999')");ck(rapor_print_identity($db,$r)['nip_kepala_sekolah']==='','Ambiguous NIP omitted');
echo 'PASS';
?>`;
const r=spawnSync('C:/xampp/php/php.exe',[],{input:php,encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'PASS');
});
