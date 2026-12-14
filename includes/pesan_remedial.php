<?php
require_once __DIR__.'/penilaian_override.php';
require_once __DIR__.'/pesan_remedial_tugas.php';

function prm_ready(PDO $db): bool {
    try{$db->query('SELECT 1 FROM pesan_remedial LIMIT 0');return true;}
    catch(PDOException $e){if(($e->errorInfo[1]??0)===1146)return false;throw $e;}
}
function prm_id(mixed $value): int {
    if(!is_scalar($value)||!ctype_digit((string)$value)||(int)$value<1)throw new RuntimeException('Pilihan tidak valid.');
    return (int)$value;
}
function prm_context(PDO $db,int $guru,int $pid,bool $lock=false): array {
    $q=$db->prepare('SELECT p.*,m.nama_mapel,k.nama_kelas,g.nama_lengkap nama_guru FROM pengajaran p JOIN mapel m ON m.id=p.mapel_id JOIN kelas k ON k.id=p.kelas_id JOIN guru g ON g.id=p.guru_id WHERE p.id=? AND p.guru_id=?'.($lock?' FOR UPDATE':''));$q->execute([$pid,$guru]);$info=$q->fetch();
    if(!$info)throw new RuntimeException('Pengajaran bukan milik Anda.');
    return $info;
}
/** Uses saved overrides and the same automatic components and weighting as Rekap Nilai. */
function prm_candidates(PDO $db,array $info,bool $lock=false): array {
    $q=$db->prepare('SELECT * FROM komponen_penilaian WHERE pengajaran_id=? ORDER BY id'.($lock?' FOR UPDATE':''));$q->execute([$info['id']]);$components=$q->fetchAll();
    $ready=$components&&abs(array_sum(array_column($components,'bobot'))-100)<.001;
    $q=$db->prepare('SELECT id,nama_lengkap FROM siswa WHERE kelas_id=? ORDER BY nama_lengkap,id'.($lock?' FOR UPDATE':''));$q->execute([$info['kelas_id']]);$students=$q->fetchAll();
    $q=$db->prepare('SELECT n.* FROM nilai_komponen n JOIN komponen_penilaian k ON k.id=n.komponen_id WHERE k.pengajaran_id=?'.($lock?' FOR UPDATE':''));$q->execute([$info['id']]);$saved=[];foreach($q->fetchAll() as $r)$saved[$r['siswa_id']][$r['komponen_id']]=$r['nilai'];
    $completed=rna_completed($db,(int)$info['id']);
    $result=[];
    foreach($students as $s){$automatic=po_automatic($db,(int)$info['id'],(int)$s['id']);$complete=$ready;$sum=0;
        foreach($components as $c){$value=$saved[$s['id']][$c['id']]??$automatic[$c['nama_komponen']]??null;
            if($value===null||!is_numeric($value)||!is_finite((float)$value)||(float)$value<0||(float)$value>100){$complete=false;continue;}
            $sum+=(float)$value*(float)$c['bobot']/100;
        }
        $s['nilai_akhir']=isset($completed[(int)$s['id']])?75.0:($complete?round($sum,2):null);
        $s['remedial']=!isset($completed[(int)$s['id']])&&$s['nilai_akhir']!==null&&$s['nilai_akhir']<(float)$info['kkm'];$result[(int)$s['id']]=$s;
    }
    return $result;
}
function prm_send(PDO $db,int $guru,int $pid,array $input): array {
    if(!prm_ready($db))throw new RuntimeException('Penyimpanan pesan remedial belum tersedia. Hubungi admin.');
    $kind=$input['jenis']??null;
    if($kind!==null&&!in_array($kind,['portofolio','esai'],true))throw new RuntimeException('Pilih tugas Portofolio atau Essai.');
    if($kind!==null&&!prm_tasks_ready($db))throw new RuntimeException('Penyimpanan tugas remedial belum tersedia. Hubungi admin.');
    $message=$input['instruksi']??null;$deadline=$input['batas_waktu']??'';$selected=$input['siswa']??null;
    if(!is_string($message)||trim($message)===''||mb_strlen(trim($message))>2000)throw new RuntimeException('Isi instruksi remedial, maksimal 2000 karakter.');$message=trim($message);
    if(!is_string($deadline))throw new RuntimeException('Batas waktu tidak valid.');
    $due=null;if($deadline!==''){$date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$deadline);if(!$date||$date->format('Y-m-d\TH:i')!==$deadline||$date->getTimestamp()<=time())throw new RuntimeException('Batas waktu harus berupa tanggal dan jam yang akan datang.');$due=$date->format('Y-m-d H:i:s');}
    if(!is_array($selected)||!$selected||count($selected)>500)throw new RuntimeException('Pilih 1 sampai 500 siswa.');$ids=array_unique(array_map('prm_id',$selected));
    $db->beginTransaction();
    try{
        $info=prm_context($db,$guru,$pid,true);$candidates=prm_candidates($db,$info,true);
        foreach($ids as $sid)if(empty($candidates[$sid]['remedial']))throw new RuntimeException('Nilai atau daftar siswa berubah. Hanya siswa kelas ini dengan nilai akhir lengkap di bawah KKM yang dapat dikirimi pesan. Muat ulang halaman.');
        $q=$db->prepare('INSERT INTO pesan_remedial(pengajaran_id,siswa_id,guru_id,nama_mapel,nama_guru,nama_kelas,tahun_ajaran,semester,nilai_akhir,kkm,instruksi,batas_waktu,fingerprint) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');$sent=0;$duplicate=0;
        foreach($ids as $sid){$score=$candidates[$sid]['nilai_akhir'];
            $fingerprint=[$pid,$sid,$guru,$info['tahun_ajaran'],$info['semester'],number_format($score,2,'.',''),number_format((float)$info['kkm'],2,'.',''),$message,$due];if($kind!==null)$fingerprint[]=$kind;
            $hash=hash('sha256',json_encode($fingerprint,JSON_THROW_ON_ERROR));
            try{$q->execute([$pid,$sid,$guru,$info['nama_mapel'],$info['nama_guru'],$info['nama_kelas'],$info['tahun_ajaran'],$info['semester'],$score,$info['kkm'],$message,$due,$hash]);if($kind!==null)$db->prepare('INSERT INTO pesan_remedial_tugas(pesan_id,jenis) VALUES(?,?)')->execute([(int)$db->lastInsertId(),$kind]);$sent++;}
            catch(PDOException $e){if(($e->errorInfo[1]??0)!==1062)throw $e;$duplicate++;}
        }
        $db->commit();return ['sent'=>$sent,'duplicate'=>$duplicate];
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function prm_student_messages(PDO $db,int $sid,bool $unread=false): array {
    if(!prm_ready($db))return [];
    $q=$db->prepare('SELECT * FROM pesan_remedial WHERE siswa_id=?'.($unread?' AND dibaca_pada IS NULL':'').' ORDER BY id DESC LIMIT '.($unread?'20':'200'));$q->execute([$sid]);return $q->fetchAll();
}
function prm_mark_read(PDO $db,int $sid,int $id): void {
    $q=$db->prepare('SELECT id FROM pesan_remedial WHERE id=? AND siswa_id=?');$q->execute([$id,$sid]);if(!$q->fetchColumn())throw new RuntimeException('Pesan tidak ditemukan.');
    $q=$db->prepare('UPDATE pesan_remedial SET dibaca_pada=COALESCE(dibaca_pada,NOW()) WHERE id=? AND siswa_id=?');$q->execute([$id,$sid]);
}
/** Reading a notification does not clear the warning: a task must be submitted. */
function prm_pending_summary(PDO $db,int $sid): array {
    $summary=['count'=>0,'active'=>0,'expired'=>0,'first_id'=>null];
    if($sid<1||!prm_ready($db)||!prm_tasks_ready($db))return $summary;
    $q=$db->prepare('SELECT m.id,(m.batas_waktu IS NOT NULL AND m.batas_waktu<NOW()) expired FROM pesan_remedial m JOIN pesan_remedial_tugas t ON t.pesan_id=m.id JOIN siswa s ON s.id=m.siswa_id JOIN pengajaran p ON p.id=m.pengajaran_id AND p.kelas_id=s.kelas_id WHERE m.siswa_id=? AND t.dikumpulkan_pada IS NULL ORDER BY expired,m.batas_waktu IS NULL,m.batas_waktu,m.id DESC');$q->execute([$sid]);
    foreach($q->fetchAll() as $row){$summary['count']++;$summary[$row['expired']?'expired':'active']++;$summary['first_id']??=(int)$row['id'];}
    return $summary;
}
