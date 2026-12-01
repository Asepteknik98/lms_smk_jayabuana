const {test}=require('node:test');const assert=require('node:assert/strict');const {spawnSync}=require('node:child_process');const os=require('node:os');
function run(code){const r=spawnSync('C:/xampp/php/php.exe',['-d','session.save_path='+os.tmpdir()],{input:"<?php require 'tests/fixtures/rapor-autosave-setup.php';\n"+code,encoding:'utf8',timeout:15000});assert.equal(r.status,0,r.stderr+r.stdout);return r.stdout;}
test('Autosave prepares subjects, rebases versions, preserves snapshots, saves attendance/extras/notes, rejects stale requests and deduplicates retries',()=>{
assert.equal(run(String.raw`
$versions=[];foreach($db->query('SELECT id FROM rapor WHERE kelas_id=1')->fetchAll(PDO::FETCH_COLUMN) as $id)$versions[$id]=rapor_version(rapor_load($db,$id));
$db->exec('UPDATE nilai_komponen SET nilai=100 WHERE komponen_id IN(1,2)');
$prepare=$ctx+['autosave_kind'=>'prepare','request_id'=>str_repeat('p',16),'batch_complete'=>'1','pengajaran'=>['1','2'],'prepare_versions'=>json_encode($versions)];
$out=rapor_autosave($db,$prepare,101);ck(count($out['reports'])===2&&count(rapor_load($db,1)['mapel'])===2,'Both subjects persist for existing class');ck((float)rapor_load($db,1)['mapel'][0]['nilai_akhir']===82.0,'Existing score snapshot preserved');
$r=rapor_load($db,1);$attendance=$ctx+['autosave_kind'=>'attendance','request_id'=>str_repeat('a',16),'batch_complete'=>'1','students'=>[1=>['id'=>1,'version'=>rapor_version($r),'sakit'=>'5','izin'=>'2','alfa'=>'0']]];
$saved=rapor_autosave($db,$attendance,101);ck((int)rapor_load($db,1)['sakit']===5,'Attendance saved');$history=(int)$db->query('SELECT COUNT(*) FROM rapor_riwayat')->fetchColumn();
ck(rapor_autosave($db,$attendance,101)===$saved,'Retry reuses receipt');ck((int)$db->query('SELECT COUNT(*) FROM rapor_riwayat')->fetchColumn()===$history,'No duplicate history on retry');
$bad=$attendance;$bad['students'][1]['sakit']='8';reject(fn()=>rapor_autosave($db,$bad,101));
$version=array_column($saved['reports'],'version','id')[1];
$extra=$ctx+['autosave_kind'=>'extras','request_id'=>str_repeat('e',16),'batch_complete'=>'1','extras_payload'=>json_encode([['id'=>1,'version'=>$version,'grades'=>['Pramuka'=>'A']]])];
$saved=rapor_autosave($db,$extra,101);ck(rapor_load($db,1)['ekstra'][0]['grade']==='A','Next stage uses fresh version');
$single=rapor_load($db,1);$single['id']=1;$single['version']=rapor_version($single);$single['details_ready']='1';$single['form_complete']='1';$single['autosave_kind']='single';$single['request_id']=str_repeat('s',16);$single['sakit']='6';unset($single['catatan_wali_kelas']);
$one=rapor_autosave($db,$single,101);ck((int)rapor_load($db,1)['sakit']===6&&count($one['reports'][0]['mapel'])===2,'Individual draft saves and returns new detail IDs');
$notes=$ctx+['autosave_kind'=>'notes','request_id'=>str_repeat('n',16),'siswa_id'=>0,'catatan'=>'Semangat belajar','version'=>rcn_version(null)];$note=rapor_autosave($db,$notes,101);ck($note['note_version']===rcn_version(rcn_load($db,1,'2026/2027','Ganjil',0)),'Notes return fresh version');
$db->exec("INSERT INTO siswa(id,user_id,kelas_id,nis,nisn,nama_lengkap) VALUES(4,14,1,'004','0004','Siswa Baru')");
$new=$ctx+['autosave_kind'=>'single','request_id'=>str_repeat('d',16),'siswa_id'=>4,'details_ready'=>'1','form_complete'=>'1','mapel'=>[]];$draft=rapor_autosave($db,$new,101);ck(rapor_autosave($db,$new,101)===$draft,'New draft retry is idempotent');ck((int)$db->query('SELECT COUNT(*) FROM rapor WHERE siswa_id=4')->fetchColumn()===1,'Retry never creates a second draft');
$before=rapor_version(rapor_load($db,1));$bad=$attendance;$bad['request_id']=str_repeat('b',16);$bad['students'][1]['version']=$before;$bad['students'][1]['sakit']='9';$bad['students'][2]=['id'=>2,'version'=>'stale','sakit'=>'1','izin'=>'0','alfa'=>'0'];reject(fn()=>rapor_autosave($db,$bad,101));ck(rapor_version(rapor_load($db,1))===$before&&!$db->inTransaction(),'Batch rollback is atomic');
$versions=[];foreach($db->query('SELECT id FROM rapor WHERE kelas_id=1')->fetchAll(PDO::FETCH_COLUMN) as $id)$versions[$id]=rapor_version(rapor_load($db,$id));$prepare['request_id']=str_repeat('x',16);$prepare['prepare_versions']=json_encode($versions);$prepare['pengajaran']=['1'];rapor_autosave($db,$prepare,101);ck(count(rapor_load($db,1)['mapel'])===1,'Unchecking a subject persists');
$db->exec('UPDATE rapor_administrasi SET terkunci=1 WHERE kelas_id=1');$bad=$attendance;$bad['request_id']=str_repeat('l',16);reject(fn()=>rapor_autosave($db,$bad,101));
$db->exec('UPDATE rapor_administrasi SET wali_guru_id=2 WHERE kelas_id=1');reject(fn()=>rapor_autosave($db,$attendance,101));ck(!$db->inTransaction(),'Permissions checked even before returning cached receipt');echo 'PASS';`),'PASS');
});
for(const scenario of ['csrf','foreign','stale','ok','method'])test(`Autosave JSON endpoint handles ${scenario}`,()=>{
const code=String.raw`
require 'config/auth.php';require 'tests/fixtures/auth-account.php';test_auth_accounts($db,[101=>2]);$_SESSION['user_id']=101;$_SESSION['role_id']=2;$_SERVER['REQUEST_METHOD']='POST';$_SERVER['SCRIPT_NAME']='/guru/rapor_autosave.php';$r=rapor_load($db,1);
$_POST=$ctx+['autosave_kind'=>'attendance','request_id'=>str_repeat('h',16),'batch_complete'=>'1','csrf_token'=>$_SESSION['csrf_token'],'students'=>[1=>['id'=>1,'version'=>rapor_version($r),'sakit'=>'3','izin'=>'0','alfa'=>'0']]];
`+({csrf:"$_POST['csrf_token']='bad';",foreign:"$_POST['kelas_id']='2';",stale:"$_POST['students'][1]['version']='stale';",method:"$_SERVER['REQUEST_METHOD']='GET';",ok:''}[scenario])+String.raw`
require 'guru/rapor_autosave.php';`;
const json=JSON.parse(run(code));assert.equal(json.ok,scenario==='ok');if(scenario==='ok')assert.equal(json.reports.length,2);else assert.ok(json.message);
});
