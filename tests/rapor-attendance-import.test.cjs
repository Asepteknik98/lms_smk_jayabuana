const {test}=require('node:test');const assert=require('node:assert/strict');const {spawnSync}=require('node:child_process');
test('Attendance Excel roundtrip, per-student notes, isolation, stale versions, locks and rollback',()=>{
const php=String.raw`<?php
require 'config/database.php';require 'includes/rapor_attendance_import.php';require 'includes/rapor_attendance_pdf.php';$db=Database::getInstance();
$db->exec(str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',file_get_contents('database/2026_11_30_rapor_catatan.sql')));
$db->exec('CREATE TEMPORARY TABLE users(id INT,username VARCHAR(100),role_id INT,is_active INT)');$db->exec("INSERT INTO users VALUES(1,'Penguji',1,1)");
function ck($v,$m){if(!$v)throw new RuntimeException($m);}
function reject($f){try{$f();}catch(RuntimeException $e){return;}throw new LogicException('Invalid import accepted');}
$db->exec('CREATE TEMPORARY TABLE siswa(id INT PRIMARY KEY,kelas_id INT,nama_lengkap VARCHAR(100))');$db->exec("INSERT INTO siswa VALUES(1,1,'Satu'),(2,1,'Dua'),(3,2,'Lain')");
$db->exec('CREATE TEMPORARY TABLE kelas(id INT PRIMARY KEY)');$db->exec('INSERT INTO kelas VALUES(1),(2)');
foreach(['database/2026_10_28_rapor.sql','database/2026_11_03_rapor_administrasi.sql','database/2026_11_03_rapor_riwayat.sql'] as $file){$sql=file_get_contents($file);$sql=preg_replace('/^--.*$/m','',$sql);$sql=preg_replace('/^\s*CONSTRAINT fk_[^\n]+\n/m','',$sql);$sql=preg_replace('/,\s*\)/',"\n)",$sql);foreach(explode(';',str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql)) as $q)if(trim($q))$db->exec($q);}
$db->exec("INSERT INTO rapor(siswa_id,kelas_id,tahun_ajaran,semester,jenis,nama_siswa,nama_kelas,nis,sakit,catatan_wali_kelas) VALUES(1,1,'2026/2027','Ganjil','UTS','Satu','X A','001',3,'Lama satu'),(2,1,'2026/2027','Ganjil','UTS','Dua','X A','002',4,'Lama dua'),(3,2,'2026/2027','Ganjil','UTS','Lain','X B','003',5,'Tidak berubah')");
$c=rai_context(['kelas_id'=>1,'tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UTS']);$reports=rai_reports($db,$c);ck(count($reports)===2,'Class isolation');
$temp=tempnam(sys_get_temp_dir(),'rai');try{file_put_contents($temp,rai_template($reports));$rows=ni_read_excel($temp)['rows'];}finally{unlink($temp);}
ck($rows[0]===rai_headers(),'XLSX roundtrip');
$rows[1][7]='0';$rows[1][10]='Catatan Dua';$rows[2][7]='';$rows[2][10]='';
$preview=rai_preview($reports,$rows);ck($preview[2]['sakit']===0&&$preview[1]['sakit']===3,'Zero and empty attendance');ck($preview[1]['catatan_wali_kelas']==='Lama satu','Empty note preserves old');
$bad=$rows;$bad[]=$rows[1];reject(fn()=>rai_preview($reports,$bad));$bad=$rows;$bad[1][7]='-1';reject(fn()=>rai_preview($reports,$bad));$bad=$rows;$bad[1][8]='1.5';reject(fn()=>rai_preview($reports,$bad));$bad=$rows;$bad[1][5]='Genap';reject(fn()=>rai_preview($reports,$bad));$bad=$rows;$bad[1][0]=3;reject(fn()=>rai_preview($reports,$bad));
$result=rai_commit($db,$c,$preview,1);ck($result['updated']===2,'Commit count');ck(rcn_effective($db,rapor_load($db,2))==='Catatan Dua','Individual note saved');ck(rapor_load($db,3)['catatan_wali_kelas']==='Tidak berubah','Other class preserved');
reject(fn()=>rai_commit($db,$c,$preview,1));
$pdfText="Laporan Presensi Harian Setiap Kelas\nTahun Ajaran : 2026/2027\nSemester : 1\nKelas : X A\nPeriode Presensi : 1 Oktober 2026 s/d 31 Oktober 2026\nNo NIS Nama Hadir Ijin Sakit Alpa Cuti\n1 001 Satu 20 2 3 1 0\n2 002 Dua 20 1 2 0 0";
$pdf=rai_pdf_preview(rai_reports($db,$c),[['name'=>'Oktober.pdf','text'=>$pdfText]],$c);
$pdf['rows'][2]['catatan_wali_kelas']='Jangan timpa catatan';
ck(rai_pdf_commit($db,$c,$pdf['rows'],1)['updated']===2,'PDF commits through existing transaction');
ck((int)rapor_load($db,1)['sakit']===3&&(int)rapor_load($db,1)['izin']===2&&(int)rapor_load($db,1)['alfa']===1,'PDF column mapping saved');
ck(rcn_effective($db,rapor_load($db,2))==='Catatan Dua','PDF preserves existing personal note');
reject(fn()=>rai_pdf_commit($db,$c,$pdf['rows'],1));
$pdf=rai_pdf_preview(rai_reports($db,$c),[['name'=>'Oktober.pdf','text'=>$pdfText]],$c);
rai_pdf_commit($db,$c,$pdf['rows'],1);ck((int)rapor_load($db,1)['sakit']===3,'Reimport replaces totals and never doubles days');
ck((int)rapor_load($db,3)['sakit']===5,'PDF leaves other class unchanged');

$reports=rai_reports($db,$c);$fresh=[rai_headers()];foreach($reports as $r)$fresh[]=[(int)$r['id'],$r['nama_siswa'],$r['nis'],$r['nama_kelas'],$r['tahun_ajaran'],$r['semester'],$r['jenis'],9,0,0,'Baru',rapor_version($r)];
$p=rai_preview($reports,$fresh);$p[1]['version']='stale';$before=rapor_load($db,2);reject(fn()=>rai_commit($db,$c,$p,1));ck(rapor_load($db,2)===$before,'Whole import rolls back');
$db->exec("INSERT INTO rapor_administrasi(kelas_id,tahun_ajaran,semester,jenis,terkunci) VALUES(1,'2026/2027','Ganjil','UTS',1)");reject(fn()=>rai_commit($db,$c,rai_preview($reports,$fresh),1));
ck(!$db->inTransaction(),'Transactions closed');echo 'PASS';
?>`;
const r=spawnSync('C:/xampp/php/php.exe',[],{input:php,encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'PASS');
});
