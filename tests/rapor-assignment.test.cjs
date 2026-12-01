const {test}=require('node:test');const assert=require('node:assert/strict');const {spawnSync}=require('node:child_process');const os=require('node:os');
// All mutations are limited to connection-local temporary tables.
const setup=String.raw`<?php
require 'config/database.php';require 'includes/rapor_print_data.php';require 'includes/rapor_batch.php';require 'includes/rapor_judul.php';require 'includes/rapor_attendance_import.php';$db=Database::getInstance();
foreach(['users'=>'id INT PRIMARY KEY,username VARCHAR(100),role_id INT,is_active INT,password VARCHAR(100)', 'guru'=>'id INT PRIMARY KEY,user_id INT,nama_lengkap VARCHAR(100)', 'kelas'=>'id INT PRIMARY KEY,nama_kelas VARCHAR(100),jurusan VARCHAR(100),tingkat VARCHAR(10)', 'siswa'=>'id INT PRIMARY KEY,kelas_id INT,nama_lengkap VARCHAR(100),nis VARCHAR(20),nisn VARCHAR(20)', 'pengajaran'=>'id INT,kelas_id INT,tahun_ajaran VARCHAR(10),semester VARCHAR(10),mapel_id INT,guru_id INT', 'sesi_absensi'=>'id INT,pengajaran_id INT,status VARCHAR(20)', 'detail_absensi'=>'sesi_absensi_id INT,siswa_id INT,status VARCHAR(20)'] as $table=>$schema)$db->exec("CREATE TEMPORARY TABLE $table($schema)");
$db->exec("INSERT INTO users VALUES(101,'Guru Satu',2,1,'hash'),(102,'Guru Dua',2,1,'hash'),(303,'Belum Ditugaskan',2,1,'hash'),(900,'Admin',1,1,'hash')");
$db->exec("INSERT INTO guru VALUES(1,101,'Guru Satu'),(2,102,'Guru Dua')");$db->exec("INSERT INTO kelas VALUES(1,'Kelas A','TKJ',''),(2,'Kelas B','TSM','')");$db->exec("INSERT INTO siswa VALUES(11,1,'Siswa Kelas A','001','0001'),(22,2,'Siswa Kelas B','002','0002')");
foreach(['database/2026_10_28_rapor.sql','database/2026_10_28_rapor_judul.sql','database/2026_11_03_rapor_administrasi.sql','database/2026_11_03_rapor_riwayat.sql','database/2026_11_30_rapor_catatan.sql'] as $file){$sql=preg_replace('/^--.*$/m','',file_get_contents($file));$sql=preg_replace('/^\s*CONSTRAINT fk_[^\n]+\n/m','',$sql);$sql=preg_replace('/,\s*\)/',"\n)",$sql);foreach(explode(';',str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$sql)) as $q)if(trim($q))$db->exec($q);}
$db->exec("INSERT INTO rapor_administrasi(kelas_id,tahun_ajaran,semester,jenis,wali_guru_id) VALUES(1,'2026/2027','Ganjil','UTS',1),(1,'2026/2027','Ganjil','UAS',2),(2,'2026/2027','Ganjil','UTS',2)");
$db->exec("INSERT INTO pengajaran VALUES(1,1,'2026/2027','Ganjil',1,1)");
$db->exec("INSERT INTO rapor(id,siswa_id,kelas_id,tahun_ajaran,semester,jenis,nama_siswa,nama_kelas) VALUES(1,11,1,'2026/2027','Ganjil','UTS','Siswa Kelas A','Kelas A'),(2,22,2,'2026/2027','Ganjil','UTS','Siswa Kelas B','Kelas B'),(3,11,1,'2026/2027','Ganjil','UAS','Siswa Kelas A','Kelas A')");
foreach([1,2,3] as $id)$db->prepare("INSERT INTO rapor_mapel(rapor_id,nama_mapel,nama_guru,urutan,nilai_akhir,deskripsi,saran,sumber_diambil_pada) VALUES(?,'Matematika','Guru',1,85,'Capaian','Saran',NOW())")->execute([$id]);
$_SESSION=['user_id'=>101,'role_id'=>2];
function ck($v,$m){if(!$v)throw new RuntimeException($m);}
function denied($f){try{$f();}catch(RaporAccessDenied $e){return;}throw new LogicException('Unauthorized access accepted');}
`;
function run(code){const r=spawnSync('C:/xampp/php/php.exe',['-d','session.save_path='+os.tmpdir()],{input:setup+code,encoding:'utf8',timeout:15000});assert.equal(r.status,0,r.stderr+r.stdout);return r.stdout;}
test('Assignments isolate classes, terms and UTS/UAS across all report services and revoke immediately',()=>{
assert.equal(run(String.raw`
$ctx=['kelas_id'=>1,'tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UTS'];
ck(count(rapor_teacher_assignments($db))===1,'Only assigned tuple visible');
ck(rapor_load($db,1)['id']===1,'Assigned report readable');denied(fn()=>rapor_load($db,2));denied(fn()=>rapor_load($db,3));
ck(rapor_print_single($db,1)['peringkat']['peringkat']===1,'Own print');denied(fn()=>rapor_print_single($db,3));
ck(count(rapor_print_batch($db,1,'2026/2027','Ganjil','UTS')['reports'])===1,'Own class print');
foreach([[2,'2026/2027','Ganjil','UTS'],[1,'2026/2027','Ganjil','UAS'],[1,'2026/2027','Genap','UTS'],[1,'2025/2026','Ganjil','UTS']] as $foreign){
    denied(fn()=>rapor_print_batch($db,...$foreign));denied(fn()=>rapor_ranking_load($db,...$foreign));denied(fn()=>rapor_judul_load($db,...$foreign));
    $bad=array_combine(array_keys($ctx),$foreign);
    foreach(['prepare','attendance','extras'] as $action)denied(fn()=>rapor_batch($db,$bad+['batch_action'=>$action,'batch_complete'=>'1'],101));
    denied(fn()=>rai_reports($db,$bad));denied(fn()=>rai_commit($db,$bad,[],101));
    denied(fn()=>rapor_judul_save($db,$bad+['judul'=>'Palsu'],101));
    denied(fn()=>rcn_save($db,$bad+['catatan'=>'Palsu'],101));
}
$foreign=rapor_assignment_identity($db,1,'2026/2027','Ganjil','UTS');ck($foreign['wali_guru_id']===1,'Assigned teacher identity');
denied(fn()=>rapor_save($db,['details_ready'=>'1','id'=>2],101));
$prepared=rapor_batch($db,$ctx+['batch_action'=>'prepare','batch_complete'=>'1','pengajaran'=>[1],'wali_guru_id'=>2],101);ck($prepared['updated']===1&&rapor_load($db,1)['nama_wali_kelas']==='Guru Satu','Forged teacher cannot replace assignment');
$r=rapor_load($db,1);rapor_batch($db,$ctx+['batch_action'=>'attendance','batch_complete'=>'1','students'=>[11=>['id'=>1,'version'=>rapor_version($r),'sakit'=>2,'izin'=>1,'alfa'=>0]]],101);ck((int)rapor_load($db,1)['sakit']===2,'Own attendance saves');
$r=rapor_load($db,1);rapor_batch($db,$ctx+['batch_action'=>'extras','batch_complete'=>'1','extras_payload'=>json_encode([['id'=>1,'version'=>rapor_version($r),'grades'=>['Pramuka'=>'A']]])],101);ck(rapor_load($db,1)['ekstra'][0]['grade']==='A','Own extras save');
rcn_save($db,$ctx+['catatan'=>'Catatan umum'],101);ck(rcn_effective($db,rapor_load($db,1))==='Catatan umum','UTS-only assignee can save notes');
$db->exec('UPDATE rapor_administrasi SET wali_guru_id=2 WHERE kelas_id=1');denied(fn()=>rapor_load($db,1));ck(!rapor_teacher_assignments($db),'Revocation immediately applies');
$_SESSION['user_id']=102;ck(count(rapor_teacher_assignments($db))===3,'Reassigned teacher gains appropriate scopes');ck(rapor_load($db,3)['id']===3,'UAS assignee can open UAS');
$_SESSION['user_id']=303;ck(!rapor_teacher_assignments($db),'Unassigned teacher has no choices');denied(fn()=>rapor_load($db,1));
$_SESSION=['user_id'=>900,'role_id'=>1];ck(rapor_load($db,2)['id']===2,'Admin retains full management');ck(!$db->inTransaction(),'No leaked transaction');echo 'PASS';
`),'PASS');
});
for(const [page,query] of [
['rapor.php',"['id'=>'2']"],['rapor.php',"['kelas_id'=>'1','tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UAS']"],
['rapor_cetak.php',"['id'=>'2']"],['rapor_cetak.php',"['mode'=>'kelas','kelas_id'=>'1','tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UAS']"],
['rapor_kehadiran_import.php',"['kelas_id'=>'2','tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UTS']"],
['rapor_pengaturan.php',"['kelas_id'=>'2','tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UTS']"],
['rapor_peringkat.php',"['kelas_id'=>'2','tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UTS']"],
['rapor_catatan.php',"['kelas_id'=>'1','tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UAS']"]
])test(`Direct URL denies unassigned scope: ${page} ${query}`,()=>{
const html=run(`
require 'config/auth.php';require 'tests/fixtures/auth-account.php';test_auth_accounts($db,[101=>2]);$_SESSION['user_id']=101;$_SESSION['role_id']=2;$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SCRIPT_NAME']=$_SERVER['PHP_SELF']='/guru/${page}';$_GET=${query};$_POST=[];
register_shutdown_function(function(){if(http_response_code()!==403)throw new RuntimeException('Expected HTTP 403');session_destroy();echo 'ACCESS_DENIED_OK';});
require 'guru/${page}';`);assert.ok(html.endsWith('ACCESS_DENIED_OK'));assert.doesNotMatch(html,/Fatal error|Warning:/);
});
test('Teacher picker only offers assigned class/type; unassigned teacher sees contact-admin notice',()=>{
const html=run(String.raw`
require 'config/auth.php';require 'tests/fixtures/auth-account.php';test_auth_accounts($db,[101=>2]);$_SESSION['user_id']=101;$_SESSION['role_id']=2;$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SCRIPT_NAME']=$_SERVER['PHP_SELF']='/guru/rapor.php';$_GET=[];$_POST=[];ob_start();require 'guru/rapor.php';$html=ob_get_clean();$doc=new DOMDocument();libxml_use_internal_errors(true);$doc->loadHTML($html);$xp=new DOMXPath($doc);ck($xp->query('//select[@id="kelas"]/option')->length===2,'Only placeholder and one assigned class');ck($xp->query('//select[@id="jenis"]/option')->length===1,'Only assigned UTS');ck($xp->query('//select[@id="kelas"]/option[@value="2"]')->length===0,'Other class absent');session_destroy();echo 'PASS';`);assert.equal(html,'PASS');
const empty=run(String.raw`
require 'config/auth.php';require 'tests/fixtures/auth-account.php';test_auth_accounts($db,[303=>2]);$_SESSION['user_id']=303;$_SESSION['role_id']=2;$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SCRIPT_NAME']=$_SERVER['PHP_SELF']='/guru/rapor.php';$_GET=[];$_POST=[];require 'guru/rapor.php';`);assert.match(empty,/Anda belum mendapat penugasan rapor/);assert.doesNotMatch(empty,/id="rapor-picker-form"/);
});
test('Admin assigns and removes UAS independently of the existing UTS assignment',()=>{
assert.equal(run(String.raw`
$_SESSION=['user_id'=>900,'role_id'=>1];$ctx=['kelas_id'=>1,'tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UAS'];
$old=rapor_admin_load($db,1,'2026/2027','Ganjil','UAS');rapor_admin_save($db,$ctx+['admin_action'=>'settings','wali_guru_id'=>1,'settings_version'=>rapor_admin_version($old)],900);
ck((int)rapor_admin_load($db,1,'2026/2027','Ganjil','UTS')['wali_guru_id']===1,'UTS unchanged');
$_SESSION=['user_id'=>101,'role_id'=>2];ck(count(rapor_teacher_assignments($db))===2&&rapor_load($db,3)['id']===3,'New UAS assignment effective');
$_SESSION=['user_id'=>900,'role_id'=>1];$old=rapor_admin_load($db,1,'2026/2027','Ganjil','UAS');rapor_admin_save($db,$ctx+['admin_action'=>'settings','wali_guru_id'=>0,'settings_version'=>rapor_admin_version($old)],900);
$_SESSION=['user_id'=>101,'role_id'=>2];denied(fn()=>rapor_load($db,3));ck(count(rapor_teacher_assignments($db))===1&&rapor_load($db,1)['id']===1,'Revoked UAS does not revoke UTS');echo 'PASS';`),'PASS');
});

const fs=require('node:fs'),path=require('node:path');
const chrome=process.env.CHROME_BINARY||'C:/Program Files/Google/Chrome/Application/chrome.exe';
test('Real browser cascades semester, exam type and class using only admin assignments',{skip:!fs.existsSync(chrome)},()=>{
const assignments=[{kelas_id:1,nama_kelas:'Kelas A',tahun_ajaran:'2026/2027',semester:'Ganjil',jenis:'UTS'},{kelas_id:2,nama_kelas:'Kelas B',tahun_ajaran:'2026/2027',semester:'Genap',jenis:'UAS'},{kelas_id:3,nama_kelas:'Kelas C',tahun_ajaran:'2025/2026',semester:'Ganjil',jenis:'UTS'}];
const data=JSON.stringify(assignments).replaceAll('"','&quot;');
const html=`<!doctype html><form id="rapor-picker-form" data-assignments="${data}"><select id="tahun"><option>2026/2027</option><option>2025/2026</option></select><select id="semester"><option>Ganjil</option><option>Genap</option></select><select id="jenis"><option>UTS</option></select><select id="kelas" required><option value="1">Kelas A</option></select><select id="siswa"><option value="11">Siswa</option></select><button id="open-rapor"></button></form><pre id="result">PENDING</pre><script>${fs.readFileSync('assets/js/rapor-picker.js','utf8')}</script><script>
try{const el=id=>document.getElementById(id);const form=el('rapor-picker-form');let saves=0;form.requestSubmit=()=>saves++;const change=(id,value)=>{el(id).value=value;el(id).dispatchEvent(new Event('change'));};
change('semester','Genap');if(el('jenis').value!=='UAS'||el('jenis').options.length!==1||el('kelas').options.length!==2||el('kelas').options[1].value!=='2')throw Error('Wrong Genap assignment options');
if(saves!==0||!el('siswa').disabled||el('siswa').value!=='')throw Error('Previous student carried over or invalid class submitted');
change('kelas','2');if(saves!==1)throw Error('Assigned class did not submit');
change('tahun','2025/2026');if(el('semester').value!=='Ganjil'||el('jenis').value!=='UTS'||el('kelas').options[1].value!=='3')throw Error('Wrong year assignment options');
el('result').textContent='PASS';}catch(e){el('result').textContent='FAIL: '+e.message;}
</script>`;
const temp=fs.mkdtempSync(path.join(os.tmpdir(),'lms-assignment-picker-'));const file=path.join(temp,'fixture.html');fs.writeFileSync(file,html);
try{const r=spawnSync(chrome,['--headless','--no-sandbox','--in-process-gpu','--disable-gpu','--disable-software-rasterizer','--no-first-run',`--user-data-dir=${path.join(temp,'profile')}`,'--virtual-time-budget=1000','--dump-dom',require('node:url').pathToFileURL(file).href],{encoding:'utf8',timeout:25000,maxBuffer:1000000});assert.equal(r.status,0,r.error?.message||r.stderr);assert.match(r.stdout,/<pre id="result">PASS<\/pre>/);}finally{const resolved=fs.realpathSync(temp);assert.equal(path.dirname(resolved),fs.realpathSync(os.tmpdir()));assert.ok(path.basename(resolved).startsWith('lms-assignment-picker-'));fs.rmSync(resolved,{recursive:true,force:true,maxRetries:5,retryDelay:100});}
});
