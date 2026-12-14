<?php
/** Existing UTS/UAS descriptions, scoped to the teacher and the student's current class. */
function rd_context(PDO $db,int $guru,int $pid,int $sid,string $jenis,bool $lock=false): array {
    if(!in_array($jenis,['UTS','UAS'],true))throw new RuntimeException('Pilih UTS atau UAS.');
    $q=$db->prepare('SELECT p.id,p.tahun_ajaran,p.semester,m.nama_mapel,k.nama_kelas,s.nama_lengkap FROM pengajaran p JOIN siswa s ON s.kelas_id=p.kelas_id JOIN kelas k ON k.id=p.kelas_id JOIN mapel m ON m.id=p.mapel_id WHERE p.id=? AND p.guru_id=? AND s.id=?'.($lock?' FOR UPDATE':''));
    $q->execute([$pid,$guru,$sid]);$info=$q->fetch();
    if(!$info)throw new RuntimeException('Siswa atau pengajaran bukan milik Anda.');
    $q=$db->prepare('SELECT id FROM komponen_penilaian WHERE pengajaran_id=? AND nama_komponen=?'.($lock?' FOR UPDATE':''));$q->execute([$pid,$jenis]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
    $info['komponen_id']=count($ids)===1?(int)$ids[0]:null;
    $info['peringatan']=count($ids)===1?'':'Pastikan tepat satu komponen '.$jenis.' tersedia di pengaturan bobot kelas ini.';
    $info['deskripsi']='';
    if($info['komponen_id']){
        $q=$db->prepare('SELECT deskripsi FROM capaian_penilaian WHERE komponen_id=? AND siswa_id=?'.($lock?' FOR UPDATE':''));$q->execute([$info['komponen_id'],$sid]);$stored=$q->fetchColumn();$info['deskripsi']=$stored===false?'':(string)$stored;
    }
    $info['versi']=hash('sha256',$info['deskripsi']);return $info;
}
/** Update only the description; never write component scores, advice, weights or report rows. */
function rd_save(PDO $db,int $guru,int $pid,int $sid,string $jenis,mixed $description,mixed $version): void {
    if(!is_string($description)||mb_strlen(trim($description))>2000)throw new RuntimeException('Deskripsi maksimal 2000 karakter.');
    if(!is_string($version))throw new RuntimeException('Versi deskripsi tidak valid. Muat ulang halaman.');
    $db->beginTransaction();
    try{
        $info=rd_context($db,$guru,$pid,$sid,$jenis,true);
        if($info['peringatan'])throw new RuntimeException($info['peringatan']);
        if(!hash_equals($info['versi'],$version))throw new RuntimeException('Deskripsi sudah berubah. Muat ulang halaman sebelum menyimpan kembali.');
        $q=$db->prepare("INSERT INTO capaian_penilaian(komponen_id,siswa_id,deskripsi,saran) VALUES(?,?,?,'') ON DUPLICATE KEY UPDATE deskripsi=VALUES(deskripsi)");$q->execute([$info['komponen_id'],$sid,trim($description)]);
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
