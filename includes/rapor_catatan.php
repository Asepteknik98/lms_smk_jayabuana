<?php
require_once __DIR__.'/rapor.php';

function rcn_ready(PDO $db): bool {
    try{$db->query('SELECT 1 FROM rapor_catatan LIMIT 0');return true;}
    catch(PDOException $e){if($e->getCode()==='42S02')return false;throw $e;}
}
function rcn_access(PDO $db,int $user,int $kelas,string $tahun,string $semester,?string $jenis=null): void {
    $q=$db->prepare('SELECT role_id,is_active FROM users WHERE id=?'.($db->inTransaction()?' LOCK IN SHARE MODE':''));$q->execute([$user]);$actor=$q->fetch();
    if(!$actor||!(int)$actor['is_active'])throw new RuntimeException('Akun tidak aktif.');
    if((int)$actor['role_id']===1)return;
    if((int)$actor['role_id']!==2)throw new RuntimeException('Akses catatan tidak diizinkan.');
    $sql='SELECT 1 FROM rapor_administrasi a JOIN guru g ON g.id=a.wali_guru_id WHERE g.user_id=? AND a.kelas_id=? AND a.tahun_ajaran=? AND a.semester=?';$args=[$user,$kelas,$tahun,$semester];if($jenis!==null){$sql.=' AND a.jenis=?';$args[]=$jenis;}$q=$db->prepare($sql.' LIMIT 1'.($db->inTransaction()?' FOR UPDATE':''));$q->execute($args);
    if(!$q->fetchColumn())throw new RuntimeException('Anda belum ditugaskan sebagai wali kelas pada kelas dan semester ini.');
}
function rcn_load(PDO $db,int $kelas,string $tahun,string $semester,int $siswa): ?array {
    $q=$db->prepare('SELECT * FROM rapor_catatan WHERE kelas_id=? AND tahun_ajaran=? AND semester=? AND siswa_id=?');$q->execute([$kelas,$tahun,$semester,$siswa]);return $q->fetch()?:null;
}
function rcn_version(?array $row): string {return hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));}
function rcn_effective(PDO $db,array $report): string {
    $legacy=(string)($report['catatan_wali_kelas']??'');
    if(empty($report['kelas_id'])||!rcn_ready($db))return $legacy;
    // A filled class note applies to every student in this exact period.
    $classNote=(string)(rcn_load($db,(int)$report['kelas_id'],$report['tahun_ajaran'],$report['semester'],0)['catatan']??'');
    if(trim($classNote)!=='')return $classNote;
    $personal=rcn_load($db,(int)$report['kelas_id'],$report['tahun_ajaran'],$report['semester'],(int)$report['siswa_id']);
    return $personal===null?$legacy:(string)$personal['catatan'];
}
function rcn_save(PDO $db,array $data,int $user,?string $version=null): void {
    if(!rcn_ready($db))throw new RuntimeException('Jalankan migrasi database/2026_11_30_rapor_catatan.sql terlebih dahulu.');
    $kelas=rapor_id($data['kelas_id']??0,'kelas');$siswa=rapor_id($data['siswa_id']??0,'siswa');
    $tahun=rapor_text($data,'tahun_ajaran',10);$semester=rapor_text($data,'semester',10);$note=rapor_text($data,'catatan',4000);
    if(!$kelas||!preg_match('/^\d{4}\/\d{4}$/',$tahun)||!in_array($semester,['Ganjil','Genap'],true))throw new RuntimeException('Kelas dan semester tidak valid.');
    $type=rapor_text($data,'jenis',3);
    if($type!==''&&!in_array($type,['UTS','UAS'],true))throw new RuntimeException('Jenis rapor tidak valid.');
    if(array_key_exists('target',$data)){
        if(!in_array($data['target'],['kelas','siswa'],true)||($data['target']==='siswa'&&!$siswa)||($data['target']==='kelas'&&$siswa))throw new RuntimeException('Pilih target kelas atau siswa yang sesuai.');
    }
    $owns=!$db->inTransaction();if($owns)$db->beginTransaction();
    try{
        // Serialize notes and assignment/locking changes through the same class row.
        $q=$db->prepare('SELECT id FROM kelas WHERE id=? FOR UPDATE');$q->execute([$kelas]);if(!$q->fetchColumn())throw new RuntimeException('Kelas tidak ditemukan.');
        rcn_access($db,$user,$kelas,$tahun,$semester,$type!==''?$type:null);
        foreach(['UTS','UAS'] as $jenis)rapor_admin_assert_open($db,$kelas,$tahun,$semester,$jenis,false);
        if($siswa){$q=$db->prepare('SELECT id FROM siswa WHERE id=? AND kelas_id=?');$q->execute([$siswa,$kelas]);if(!$q->fetchColumn())throw new RuntimeException('Siswa bukan anggota kelas yang diampu.');}
        $old=rcn_load($db,$kelas,$tahun,$semester,$siswa);
        if($version!==null&&!hash_equals(rcn_version($old),$version))throw new RuntimeException('Catatan sudah berubah. Muat ulang sebelum menyimpan.');
        $db->prepare('INSERT INTO rapor_catatan(kelas_id,tahun_ajaran,semester,siswa_id,catatan,updated_by) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE catatan=VALUES(catatan),updated_by=VALUES(updated_by),updated_at=CURRENT_TIMESTAMP')->execute([$kelas,$tahun,$semester,$siswa,$note,$user]);
        if(rapor_history_ready($db))foreach(['UTS','UAS'] as $jenis)rapor_history_record($db,['kelas_id'=>$kelas,'tahun_ajaran'=>$tahun,'semester'=>$semester,'jenis'=>$jenis,'nama_siswa'=>$siswa?'Siswa #'.$siswa:''], $user,'notes',$siswa?'Mengubah catatan pribadi siswa':'Mengubah catatan umum kelas',['catatan'=>$old['catatan']??''],['catatan'=>$note]);
        if($owns)$db->commit();
    }catch(Throwable $e){if($owns&&$db->inTransaction())$db->rollBack();throw $e;}
}
