const {test}=require('node:test');const assert=require('node:assert/strict');
const {spawnSync}=require('node:child_process');const path=require('node:path');
function calculate(reports,students=[]){
    const payload=Buffer.from(JSON.stringify({reports,students})).toString('base64');
    const result=spawnSync(process.env.PHP_BINARY||'C:\\xampp\\php\\php.exe',[],{input:`<?php require 'includes/rapor_ranking.php';$data=json_decode(base64_decode('${payload}'),true);echo json_encode(rapor_ranking_calculate($data['reports'],$data['students']));`,encoding:'utf8',cwd:path.resolve(__dirname,'..')});
    assert.equal(result.status,0,result.stderr+result.stdout);return JSON.parse(result.stdout);
}
const report=(id,scores,names=['Matematika','Bahasa Indonesia'])=>({id,siswa_id:id,nama_siswa:`Siswa ${id}`,mapel:scores.map((score,i)=>({nama_mapel:names[i],nilai_akhir:score}))});
test('Ranking orders totals descending and exposes ranks 1 through 10',()=>{
    const result=calculate(Array.from({length:12},(_,i)=>report(i+1,[60+i,70+i])));
    assert.deepEqual(result.entries.slice(0,10).map(row=>row.peringkat),[1,2,3,4,5,6,7,8,9,10]);
    assert.equal(result.entries[0].siswa_id,12);assert.equal(result.entries[0].total,152);assert.equal(result.entries[0].rata_rata,76);assert.equal(result.sementara,false);
});
test('Equal averages share a rank and do not get broken by the student name',()=>{
    const result=calculate([report(1,[95,95]),report(2,[90,90]),report(3,[90,90]),report(4,[80,80])]);
    assert.deepEqual(result.entries.map(row=>row.peringkat),[1,2,2,4]);
});
test('Zero is valid, while incomplete and unsaved reports never become zero scores',()=>{
    const result=calculate([report(1,[0,0]),report(2,[10,10]),report(3,[100,null])],[{id:4,nama_lengkap:'Belum tersimpan'}]);
    assert.equal(result.layak,2);assert.equal(result.sementara,true);assert.equal(result.entries.find(row=>row.id===1).peringkat,2);
    assert.equal(result.entries.find(row=>row.id===3).rata_rata,null);assert.equal(result.entries.find(row=>row.siswa_id===4).peringkat,null);
});
test('Different subject lists and duplicate subjects block unfair rankings',()=>{
    for(const reports of [[report(1,[90,90]),report(2,[99,99],['Matematika','Fisika'])],[report(1,[90,90]),report(2,[99,99],['Matematika','Matematika'])]]){
        const result=calculate(reports);assert.equal(result.mapel_seragam,false);assert.equal(result.layak,0);assert.ok(result.entries.every(row=>row.peringkat===null));
    }
});
test('Totals distinguish students even when rounded averages match',()=>{
    const result=calculate([report(1,[90,90.01]),report(2,[90.01,90.01],[' BAHASA Indonesia ','matematika'])]);
    assert.equal(result.mapel_seragam,true);assert.deepEqual(result.entries.map(row=>row.rata_rata),[90.01,90.01]);assert.deepEqual(result.entries.map(row=>row.peringkat),[1,2]);
});

test('Tied totals use exact attendance ratios then distinct graded activities and competition ranks',()=>{
    const make=(id,present,total,activities)=>({...report(id,[90,90]),kehadiran_hadir:present,kehadiran_total:total,ekstra:activities.map(nama_kegiatan=>({nama_kegiatan,grade:'A'}))});
    const a=make(1,9,10,['Futsal']);
    const b=make(2,8,10,['Futsal','OSIS','Osis','Tidak diisi']);b.ekstra.at(-1).grade=null;
    const c=make(3,16,20,['Futsal','Osis']);const d=make(4,8,10,['Futsal']);
    const e=make(5,10,10,[]);e.mapel[0].nilai_akhir=89;
    a.mapel.push({nama_mapel:'Pencak Silat',nilai_akhir:90,mulok_otomatis:true});
    const r=calculate([d,c,e,b,a]);
    assert.deepEqual(r.entries.map(x=>x.siswa_id),[1,2,3,4,5]);assert.deepEqual(r.entries.map(x=>x.peringkat),[1,2,2,4,5]);
    assert.equal(r.entries[1].jumlah_ekstra,2);assert.equal(r.entries[0].total,180);
    const close=calculate([make(1,99998,99999,[]),make(2,99997,99998,['Futsal'])]);
    assert.equal(close.entries[0].siswa_id,1);assert.deepEqual(close.entries.map(x=>x.peringkat),[1,2]);
});
test('A tie at rank ten includes every student with that rank',()=>{
    const reports=Array.from({length:9},(_,i)=>report(i+1,[100-i,100-i]));reports.push(report(10,[80,80]),report(11,[80,80]),report(12,[79,79]));
    const result=calculate(reports);assert.equal(result.entries.filter(row=>row.peringkat<=10).length,11);assert.equal(result.entries.at(-1).peringkat,12);
});
test('Database ranking and single/class printing agree, isolate periods and do not change stored reports',()=>{
const php=String.raw`<?php
require 'config/database.php';require 'includes/rapor_print_data.php';$db=Database::getInstance();
function ck($v,$m){if(!$v)throw new RuntimeException($m);}
foreach(explode(';',preg_replace('/,\s*\)/',"\n)",preg_replace('/^\s*CONSTRAINT fk_[^\n]+\n/m','',preg_replace('/^--.*$/m','',str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',file_get_contents('database/2026_10_28_rapor.sql')))))) as $q)if(trim($q))$db->exec($q);
$db->exec('CREATE TEMPORARY TABLE kelas(id INT PRIMARY KEY,nama_kelas VARCHAR(100))');$db->exec("INSERT INTO kelas VALUES(1,'X A'),(2,'X B')");
$db->exec('CREATE TEMPORARY TABLE siswa(id INT PRIMARY KEY,kelas_id INT,nama_lengkap VARCHAR(100))');$db->exec("INSERT INTO siswa VALUES(1,1,'Satu'),(2,1,'Dua'),(3,1,'Tiga'),(4,2,'Empat')");
$db->exec('CREATE TEMPORARY TABLE pengajaran(id INT,tahun_ajaran VARCHAR(10),kelas_id INT,semester VARCHAR(10),mapel_id INT,guru_id INT)');$db->exec("INSERT INTO pengajaran(id,tahun_ajaran,kelas_id,semester) VALUES(1,'2026/2027',1,'Ganjil'),(2,'2026/2027',1,'Genap'),(3,'2026/2027',2,'Ganjil')");
$db->exec('CREATE TEMPORARY TABLE sesi_absensi(id INT,pengajaran_id INT,status VARCHAR(20))');$db->exec("INSERT INTO sesi_absensi VALUES(1,1,'Ditutup'),(2,1,'Ditutup'),(3,1,'Dibuka'),(4,2,'Ditutup'),(5,3,'Ditutup')");
$db->exec('CREATE TEMPORARY TABLE detail_absensi(sesi_absensi_id INT,siswa_id INT,status VARCHAR(20))');$db->exec("INSERT INTO detail_absensi VALUES(1,1,'Hadir'),(2,1,'Sakit'),(1,2,'Izin'),(2,2,'Alpa'),(3,1,'Hadir'),(4,1,'Hadir'),(5,1,'Hadir')");
$db->exec("INSERT INTO rapor(id,siswa_id,kelas_id,tahun_ajaran,semester,jenis,nama_siswa,nama_kelas) VALUES(1,1,1,'2026/2027','Ganjil','UTS','Satu','X A'),(2,2,1,'2026/2027','Ganjil','UTS','Dua','X A'),(3,4,2,'2026/2027','Ganjil','UTS','Empat','X B'),(4,1,1,'2026/2027','Ganjil','UAS','Satu','X A')");
foreach([1=>90,2=>80,3=>100,4=>50] as $id=>$grade)foreach(['Matematika','Bahasa Indonesia'] as $i=>$subject)$db->prepare('INSERT INTO rapor_mapel(rapor_id,nama_mapel,nama_guru,kelompok,urutan,nilai_akhir,deskripsi,saran,sumber_diambil_pada) VALUES(?,?,?,?,?,?,?,?,NOW())')->execute([$id,$subject,'Guru','Umum',$i+1,$grade,'Capaian','Saran']);
$before=rapor_version(rapor_load($db,1));$ranking=rapor_ranking_load($db,1,'2026/2027','Ganjil','UTS');ck($ranking['total_siswa']===3&&$ranking['layak']===2&&$ranking['sementara'],'Partial cohort flagged');ck(rapor_ranking_for_report($ranking,1)['peringkat']===1&&rapor_ranking_for_report($ranking,2)['peringkat']===2,'Correct class order');
ck(rapor_ranking_for_report(rapor_ranking_load($db,2,'2026/2027','Ganjil','UTS'),3)['peringkat']===1,'Separate class');ck(rapor_ranking_load($db,1,'2026/2027','Ganjil','UAS')['entries'][0]['rata_rata']===50.0,'Separate exam');
$batch=rapor_print_batch($db,1,'2026/2027','Ganjil','UTS');$single=rapor_print_single($db,2);$match=array_values(array_filter($batch['reports'],static fn($r)=>(int)$r['id']===2))[0];ck($single['peringkat']===$match['peringkat'],'Single print compares whole class, not just one student');ck($single['peringkat']['peringkat']===2,'Second student is not wrongly first');
ck(rapor_print_single($db,99999)===null&&!$db->inTransaction(),'Missing record leaves no transaction');ck(rapor_version(rapor_load($db,1))===$before,'Ranking is read only');
$entries=array_column($ranking['entries'],null,'id');ck((float)$entries[1]['persentase_kehadiran']===50.0&&(float)$entries[2]['persentase_kehadiran']===0.0,'Closed sessions only; Sakit and Izin excluded');
$db->exec('UPDATE rapor_mapel SET nilai_akhir=95 WHERE rapor_id=2');
$updatedSingle=rapor_print_single($db,2);$updatedBatch=rapor_print_batch($db,1,'2026/2027','Ganjil','UTS');
$updatedMatch=array_values(array_filter($updatedBatch['reports'],static fn($r)=>(int)$r['id']===2))[0];
ck($updatedSingle['peringkat']['peringkat']===1&&$updatedSingle['peringkat']===$updatedMatch['peringkat'],'Updated totals immediately change single and class preview rank');
ck(rapor_print_single($db,1)['peringkat']['peringkat']===2,'Previous winner automatically moves to second');
$db->exec('UPDATE rapor_mapel SET nilai_akhir=90 WHERE rapor_id=2');
ck(rapor_ranking_load($db,1,'2026/2027','Ganjil','UTS')['entries'][0]['id']===1,'Attendance breaks score tie');
$db->exec("UPDATE detail_absensi SET status='Hadir' WHERE siswa_id=2 AND sesi_absensi_id=1");
$db->exec("INSERT INTO rapor_ekstrakurikuler(rapor_id,nama_kegiatan,grade,urutan) VALUES(2,'Osis','A',1),(2,'OSIS','B',2),(2,'Futsal',NULL,3)");
$changed=rapor_ranking_load($db,1,'2026/2027','Ganjil','UTS');ck($changed['entries'][0]['id']===2&&$changed['entries'][0]['jumlah_ekstra']===1,'Live attendance and distinct extras break tie');
$db->exec("UPDATE rapor_ekstrakurikuler SET grade=NULL WHERE rapor_id=2");
$changed=rapor_ranking_load($db,1,'2026/2027','Ganjil','UTS');ck($changed['entries'][0]['peringkat']===1&&$changed['entries'][1]['peringkat']===1,'Live extras update returns shared rank');
require 'config/auth.php';$db->exec('CREATE TEMPORARY TABLE roles(id INT,nama_role VARCHAR(50))');$db->exec("INSERT INTO roles VALUES(1,'Admin'),(2,'Guru')");$db->exec('CREATE TEMPORARY TABLE users(id INT,username VARCHAR(50),role_id INT,is_active INT,password VARCHAR(100))');$db->exec("INSERT INTO users VALUES(777,'uji',1,1,'hash')");
$_SESSION['user_id']=777;$_SESSION['role_id']=1;$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SCRIPT_NAME']='/admin/rapor_peringkat.php';$_GET=['kelas_id'=>'1','tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UTS'];ob_start();require 'admin/rapor_peringkat.php';$html=ob_get_clean();ck(str_contains($html,'Peringkat sementara.')&&str_contains($html,'rapor-ranking-print')&&str_contains($html,'Satu'),'Admin report page renders');
$db->exec(str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',file_get_contents('database/2026_11_03_rapor_administrasi.sql')));$db->exec('CREATE TEMPORARY TABLE guru(id INT,user_id INT,nama_lengkap VARCHAR(100))');$db->exec("INSERT INTO guru VALUES(1,777,'Guru Uji')");$db->exec("INSERT INTO rapor_administrasi(kelas_id,tahun_ajaran,semester,jenis,wali_guru_id) VALUES(1,'2026/2027','Ganjil','UTS',1)");$db->exec('UPDATE users SET role_id=2 WHERE id=777');$_SESSION['role_id']=2;$_SERVER['SCRIPT_NAME']='/guru/rapor_peringkat.php';$_GET['tampilan']='semua';ob_start();require 'guru/rapor_peringkat.php';$html=ob_get_clean();ck(str_contains($html,'Seluruh siswa')&&str_contains($html,'Tiga'),'Teacher full list includes unranked students');session_destroy();echo 'PASS';
?>`;
const result=spawnSync(process.env.PHP_BINARY||'C:\\xampp\\php\\php.exe',['-d','session.save_path='+require('node:os').tmpdir()],{input:php,encoding:'utf8',cwd:path.resolve(__dirname,'..')});assert.equal(result.status,0,result.stderr+result.stdout);assert.equal(result.stdout,'PASS');
});
