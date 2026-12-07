const {test}=require('node:test');const assert=require('node:assert/strict');const {spawnSync}=require('node:child_process');
test('Personal/class notes are independent, semester scoped, authorized and preserve legacy reports',()=>{
const php=String.raw`<?php
require 'config/database.php';require 'includes/rapor_catatan.php';require 'includes/rapor_print_view.php';require 'includes/rapor_attendance_import.php';$db=Database::getInstance();
function ck($v,$m){if(!$v)throw new RuntimeException($m);}
function reject($f){try{$f();}catch(RuntimeException $e){return;}throw new LogicException('Forbidden write accepted');}
foreach(['users'=>'id INT PRIMARY KEY,role_id INT,is_active INT,username VARCHAR(100)','guru'=>'id INT PRIMARY KEY,user_id INT,nama_lengkap VARCHAR(100)','kelas'=>'id INT PRIMARY KEY','siswa'=>'id INT PRIMARY KEY,kelas_id INT,nama_lengkap VARCHAR(100)'] as $name=>$schema)$db->exec("CREATE TEMPORARY TABLE $name($schema)");
$db->exec("INSERT INTO users VALUES(1,1,1,'admin'),(2,2,1,'wali'),(3,2,1,'lain'),(4,3,1,'siswa')");$db->exec("INSERT INTO guru VALUES(20,2,'Wali Kelas'),(30,3,'Guru Lain')");$db->exec('INSERT INTO kelas VALUES(1),(2)');$db->exec("INSERT INTO siswa VALUES(11,1,'Satu'),(12,1,'Dua'),(13,2,'Lain')");
foreach(['database/2026_10_28_rapor.sql','database/2026_11_03_rapor_administrasi.sql','database/2026_11_03_rapor_riwayat.sql','database/2026_11_30_rapor_catatan.sql'] as $file){$sql=preg_replace('/^--.*$/m','',file_get_contents($file));$sql=preg_replace('/^\s*CONSTRAINT fk_[^\n]+\n/m','',$sql);$sql=preg_replace('/,\s*\)/',"\n)",$sql);foreach(explode(';',str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql)) as $q)if(trim($q))$db->exec($q);}
$db->exec("INSERT INTO rapor_administrasi(kelas_id,tahun_ajaran,semester,jenis,wali_guru_id) VALUES(1,'2026/2027','Ganjil','UTS',20),(2,'2026/2027','Ganjil','UTS',30)");
$db->exec("INSERT INTO rapor(siswa_id,kelas_id,tahun_ajaran,semester,jenis,nama_siswa,nama_kelas,nis) VALUES(11,1,'2026/2027','Ganjil','UTS','Satu','X A','001'),(12,1,'2026/2027','Ganjil','UTS','Dua','X A','002')");
$_SESSION=['user_id'=>2,'role_id'=>2];
$context=['kelas_id'=>1,'tahun_ajaran'=>'2026/2027','semester'=>'Ganjil'];
rcn_save($db,$context+['siswa_id'=>0,'catatan'=>'Semangat untuk seluruh kelas'],2,rcn_version(null));
rcn_save($db,$context+['siswa_id'=>11,'catatan'=>'Tingkatkan ketelitian pribadi'],2,rcn_version(null));
$one=rapor_load($db,1);$two=rapor_load($db,2);$before=rapor_version($one);
ck(rcn_effective($db,$one)==='Semangat untuk seluruh kelas','Class note overrides personal');ck(rcn_effective($db,$two)==='Semangat untuk seluruh kelas','Class fallback');
$defaults=['nis'=>'','nisn'=>'','jurusan'=>'TKJ','mapel'=>[],'ekstra'=>[],'sakit'=>0,'izin'=>0,'alfa'=>0,'nama_kepala_sekolah'=>'','nama_wali_kelas'=>'','tempat_terbit'=>'','tanggal_terbit'=>null];
foreach([$one,$two] as $report){$render=array_merge($defaults,$report);$render['catatan_wali_kelas']=rcn_effective($db,$report);ob_start();rapor_print_render($render);$html=ob_get_clean();ck(str_contains($html,$render['catatan_wali_kelas']),'Resolved note renders on report');}
ck(rapor_version(rapor_load($db,1))===$before,'Note writes do not alter legacy report');
$old=rcn_load($db,1,'2026/2027','Ganjil',0);rcn_save($db,$context+['catatan'=>'Catatan umum baru'],2,rcn_version($old));
ck(rcn_effective($db,$one)==='Catatan umum baru'&&rcn_effective($db,$two)==='Catatan umum baru','Class edit updates all displayed notes');
reject(fn()=>rcn_save($db,$context+['catatan'=>'Usang'],2,rcn_version($old)));
rcn_save($db,$context+['siswa_id'=>11,'catatan'=>''],2);ck(rcn_effective($db,$one)==='Catatan umum baru','Clearing personal uses class fallback');
$other=$two;$other['semester']='Genap';ck(rcn_effective($db,$other)==='','No semester leakage');$other=$two;$other['tahun_ajaran']='2025/2026';ck(rcn_effective($db,$other)==='','No year leakage');
reject(fn()=>rcn_save($db,$context+['catatan'=>'Tidak boleh'],3));reject(fn()=>rcn_save($db,$context+['catatan'=>'Tidak boleh'],4));reject(fn()=>rcn_save($db,$context+['siswa_id'=>13,'catatan'=>'Siswa asing'],2));
$foreign=$context;$foreign['semester']='Genap';reject(fn()=>rcn_save($db,$foreign+['catatan'=>'Semester asing'],2));
rcn_save($db,$context+['siswa_id'=>11,'catatan'=>'Pribadi baru'],2);
rcn_save($db,$context+['catatan'=>''],2);ck(rcn_effective($db,$one)==='Pribadi baru','Empty class note restores preserved personal note');
rcn_save($db,$context+['catatan'=>'Catatan umum baru'],2);
$reports=rai_reports($db,$context+['jenis'=>'UTS']);$rows=[rai_headers()];foreach($reports as $r)$rows[]=[(int)$r['id'],$r['nama_siswa'],$r['nis'],$r['nama_kelas'],$r['tahun_ajaran'],$r['semester'],$r['jenis'],0,0,0,$r['catatan_wali_kelas'],rapor_version($r)];
$rows[1][10]='Catatan impor';$p=rai_preview($reports,$rows);reject(fn()=>rai_commit($db,$context+['jenis'=>'UTS'],$p,3));
rai_commit($db,$context+['jenis'=>'UTS'],$p,2);ck(rcn_effective($db,$two)==='Catatan umum baru','Import does not override class display priority');ck(rcn_load($db,1,'2026/2027','Ganjil',0)['catatan']==='Catatan umum baru','Import preserves class note');
ck(rapor_load($db,1)['catatan_wali_kelas']===$one['catatan_wali_kelas'],'Legacy report note preserved');
$db->exec("UPDATE rapor_administrasi SET terkunci=1 WHERE kelas_id=1");reject(fn()=>rcn_save($db,$context+['catatan'=>'Terkunci'],2));ck(!$db->inTransaction(),'Rollback closes transaction');
echo 'PASS';
?>`;
const r=spawnSync('C:/xampp/php/php.exe',[],{input:php,encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'PASS');
});
