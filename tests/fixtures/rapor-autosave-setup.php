<?php
require 'config/database.php';require 'includes/rapor_autosave.php';
$db=Database::getInstance();
foreach(['pesan_remedial','pesan_remedial_tugas','siswa','kelas','guru','mapel','pengajaran','komponen_penilaian','nilai_komponen','capaian_penilaian','ujian','nilai_ujian','sesi_ujian','jawaban_siswa','soal_ujian','tugas','pengumpulan_tugas','nilai_tugas_manual','rekap_tugas_status','sesi_absensi','detail_absensi','ujian_harian_pengaturan','ujian_harian_penerima','ujian_harian_berkas','ujian_harian_remedial','remedial_ujian','remedial_ujian_batal'] as $table){$ddl=$db->query("SHOW CREATE TABLE $table")->fetch(PDO::FETCH_NUM)[1];$ddl=preg_replace('/^\s*CONSTRAINT .*FOREIGN KEY[^\n]+\n/m','',$ddl);$ddl=preg_replace('/,\s*\)/',"\n)",$ddl);$db->exec(str_replace('CREATE TABLE','CREATE TEMPORARY TABLE',$ddl));}
$db->exec('CREATE TEMPORARY TABLE users(id INT PRIMARY KEY,username VARCHAR(100),role_id INT,is_active INT,password VARCHAR(100))');$db->exec("INSERT INTO users VALUES(101,'Guru Satu',2,1,'hash'),(102,'Guru Dua',2,1,'hash'),(900,'Admin',1,1,'hash')");
foreach(['database/2026_10_28_rapor.sql','database/2026_11_03_rapor_administrasi.sql','database/2026_11_03_rapor_riwayat.sql','database/2026_11_30_rapor_catatan.sql'] as $file){$sql=preg_replace('/^--.*$/m','',file_get_contents($file));$sql=preg_replace('/^\s*CONSTRAINT fk_[^\n]+\n/m','',$sql);$sql=preg_replace('/,\s*\)/',"\n)",$sql);foreach(explode(';',str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql)) as $q)if(trim($q))$db->exec($q);}
$db->exec("INSERT INTO kelas(id,nama_kelas,tingkat,jurusan) VALUES(1,'X A','X','TKJ'),(2,'X B','X','TKJ')");
$db->exec("INSERT INTO siswa(id,user_id,kelas_id,nis,nisn,nama_lengkap) VALUES(1,11,1,'001','0001','Satu'),(2,12,1,'002','0002','Dua'),(3,13,2,'003','0003','Lain')");
$db->exec("INSERT INTO guru(id,user_id,nama_lengkap) VALUES(1,101,'Guru Satu'),(2,102,'Guru Dua')");
$db->exec("INSERT INTO mapel(id,kode_mapel,nama_mapel,kelompok) VALUES(1,'MTK','Matematika','Umum'),(2,'BIN','Bahasa Indonesia','Umum')");
$db->exec("INSERT INTO pengajaran(id,guru_id,mapel_id,kelas_id,tahun_ajaran,semester,kkm) VALUES(1,1,1,1,'2026/2027','Ganjil',75),(2,1,2,1,'2026/2027','Ganjil',75),(3,2,1,2,'2026/2027','Ganjil',75)");
$db->exec("INSERT INTO komponen_penilaian(id,pengajaran_id,nama_komponen,bobot,urutan) VALUES(1,1,'UTS',40,1),(2,1,'UAS',60,2),(3,2,'UTS',100,1)");
$db->exec("INSERT INTO nilai_komponen(komponen_id,siswa_id,nilai) VALUES(1,1,70),(2,1,90),(3,1,95),(1,2,80),(2,2,90),(3,2,96)");
foreach([1,2] as $sid)$db->prepare("INSERT INTO capaian_penilaian(komponen_id,siswa_id,deskripsi,saran) VALUES(1,?,'Capaian','Saran'),(3,?,'Capaian','Saran')")->execute([$sid,$sid]);
$db->exec("INSERT INTO rapor_administrasi(kelas_id,tahun_ajaran,semester,jenis,wali_guru_id) VALUES(1,'2026/2027','Ganjil','UTS',1),(2,'2026/2027','Ganjil','UTS',2)");
$_SESSION=['user_id'=>900,'role_id'=>1,'rapor_autosave_receipts'=>[]];
$ctx=['kelas_id'=>'1','tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UTS'];
foreach([1,2] as $sid)rapor_save($db,$ctx+['details_ready'=>'1','siswa_id'=>$sid,'mapel'=>[['pengajaran_id'=>1]]],900);
$_SESSION['user_id']=101;$_SESSION['role_id']=2;
function ck($v,$m){if(!$v)throw new RuntimeException($m);}
function reject($f){try{$f();}catch(RuntimeException $e){return;}throw new LogicException('Invalid autosave accepted');}
