<?php
require_once __DIR__.'/jenis_tugas_remedial.php';

class PrmAlreadySubmitted extends RuntimeException {}
function prm_upload_limit(): int {
    $bytes=static function(string $setting): int { $value=trim((string)ini_get($setting)); if($value===''||(float)$value<=0)return PHP_INT_MAX; $units=['k'=>1024,'m'=>1048576,'g'=>1073741824];return (int)((float)$value*($units[strtolower(substr($value,-1))]??1)); };
    return max(1,min(10*1024*1024,$bytes('upload_max_filesize'),$bytes('post_max_size')-65536));
}


function prm_tasks_ready(PDO $db): bool {
    try{$db->query('SELECT pesan_id,jenis,jawaban,file_jawaban,dikumpulkan_pada,nilai,versi FROM pesan_remedial_tugas LIMIT 0');return true;}
    catch(PDOException $e){if(in_array($e->getCode(),['42S02','42S22'],true))return false;throw $e;}
}
function prm_task(PDO $db,int $id): ?array {
    if(!prm_tasks_ready($db))return null;
    $q=$db->prepare('SELECT * FROM pesan_remedial_tugas WHERE pesan_id=?');$q->execute([$id]);return $q->fetch()?:null;
}
/** Read-only receipt check, restricted to the authenticated recipient. */
function prm_submission_status(PDO $db,int $sid,int $id): array {
    if(!prm_tasks_ready($db))throw new RuntimeException('Pemeriksaan tugas belum tersedia. Hubungi admin.');
    $q=$db->prepare('SELECT t.jenis,t.dikumpulkan_pada,t.file_jawaban FROM pesan_remedial_tugas t JOIN pesan_remedial m ON m.id=t.pesan_id WHERE m.id=? AND m.siswa_id=?');$q->execute([$id,$sid]);$task=$q->fetch();
    if(!$task)throw new RuntimeException('Tugas tidak ditemukan untuk akun siswa ini.');
    $submitted=!empty($task['dikumpulkan_pada']);$available=null;
    if($submitted&&$task['jenis']==='portofolio')$available=is_string($task['file_jawaban'])&&preg_match('/^[a-f0-9]{48}\.(pdf|docx|jpg|jpeg|png|webp)$/D',$task['file_jawaban'])&&is_file(__DIR__.'/../storage/remedial/'.$task['file_jawaban']);
    return ['id'=>$id,'submitted'=>$submitted,'submitted_at'=>$task['dikumpulkan_pada'],'file_available'=>$available];
}

/** Recipient, deadline and one-time submission are checked again inside the transaction. */
function prm_submit(PDO $db,int $sid,int $id,array $input,array $files): void {
    if(!prm_tasks_ready($db))throw new RuntimeException('Pengumpulan tugas belum tersedia. Hubungi guru.');
    $stored=[];$db->beginTransaction();
    try{
        $q=$db->prepare('SELECT m.*,t.jenis,t.dikumpulkan_pada FROM pesan_remedial m JOIN pesan_remedial_tugas t ON t.pesan_id=m.id JOIN siswa s ON s.id=m.siswa_id JOIN pengajaran p ON p.id=m.pengajaran_id AND p.kelas_id=s.kelas_id WHERE m.id=? AND m.siswa_id=? FOR UPDATE');$q->execute([$id,$sid]);$task=$q->fetch();
        if(!$task)throw new RuntimeException('Tugas bukan untuk Anda atau data kelas telah berubah.');
        if($task['dikumpulkan_pada'])throw new PrmAlreadySubmitted('Jawaban remedial sudah dikumpulkan. Periksa status tugas Anda.');
        if($task['batas_waktu']&&strtotime($task['batas_waktu'])<time())throw new RuntimeException('Pengumpulan ditolak karena batas waktunya berakhir.');
        $answer=$input['jawaban']??'';
        if(!is_string($answer)||mb_strlen(trim($answer))>30000)throw new RuntimeException('Jawaban maksimal 30.000 karakter.');$answer=trim($answer);
        $uploads=[];foreach(['foto_kamera','file_portofolio'] as $key)if(isset($files[$key])&&($files[$key]['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)$uploads[]=$files[$key];
        if($task['jenis']==='esai'){
            if($answer===''||$uploads)throw new RuntimeException('Isi jawaban esai langsung pada kolom yang tersedia, tanpa lampiran.');
        }else{
            if(count($uploads)!==1)throw new RuntimeException('Ambil satu foto atau pilih satu file portofolio.');
            $stored=pr_upload($uploads[0]);
        }
        $q=$db->prepare('UPDATE pesan_remedial_tugas SET jawaban=?,file_jawaban=?,nama_file=?,dikumpulkan_pada=NOW(),versi=versi+1 WHERE pesan_id=? AND dikumpulkan_pada IS NULL');$q->execute([$answer,$stored['file_jawaban']??null,$stored['nama_file']??null,$id]);
        if($q->rowCount()!==1)throw new RuntimeException('Jawaban sudah dikumpulkan. Muat ulang halaman.');
        $db->prepare('UPDATE pesan_remedial SET dibaca_pada=COALESCE(dibaca_pada,NOW()) WHERE id=? AND siswa_id=?')->execute([$id,$sid]);
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($stored)@unlink(__DIR__.'/../storage/remedial/'.$stored['file_jawaban']);throw $e;}
}
/** Task assessment is stored separately; it does not silently replace the final course grade. */
function prm_grade(PDO $db,int $guru,int $pid,int $id,array $input): void {
    $score=$input['nilai']??null;$feedback=$input['umpan_balik']??'';$version=$input['versi']??null;
    if(!is_string($score)||!is_numeric($score)||!is_finite((float)$score)||(float)$score<0||(float)$score>100)throw new RuntimeException('Nilai tugas harus angka 0 sampai 100.');
    if(!is_string($feedback)||mb_strlen(trim($feedback))>2000||!is_scalar($version)||!ctype_digit((string)$version))throw new RuntimeException('Umpan balik atau versi penilaian tidak valid.');
    $db->beginTransaction();try{
        $q=$db->prepare('SELECT t.* FROM pesan_remedial_tugas t JOIN pesan_remedial m ON m.id=t.pesan_id JOIN pengajaran p ON p.id=m.pengajaran_id WHERE m.id=? AND p.id=? AND p.guru_id=? AND m.guru_id=? FOR UPDATE');$q->execute([$id,$pid,$guru,$guru]);$task=$q->fetch();
        if(!$task||!$task['dikumpulkan_pada'])throw new RuntimeException('Jawaban belum dikumpulkan atau tugas bukan milik Anda.');
        if((int)$task['versi']!==(int)$version)throw new RuntimeException('Penilaian telah berubah. Muat ulang halaman sebelum menyimpan.');
        $q=$db->prepare('UPDATE pesan_remedial_tugas SET nilai=?,umpan_balik=?,dinilai_pada=NOW(),versi=versi+1 WHERE pesan_id=?');$q->execute([round((float)$score,2),trim($feedback),$id]);$db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
