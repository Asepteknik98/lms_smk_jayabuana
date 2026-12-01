<?php
function rapor_ranking_manual_ready(PDO $db): bool {
    try{$db->query('SELECT rapor_id,peringkat,revisi,updated_by,updated_at FROM rapor_peringkat_manual LIMIT 0');return true;}
    catch(PDOException $e){if($e->getCode()==='42S02')return false;throw $e;}
}
function rapor_ranking_manual_version(?array $row): string {
    return hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));
}
function rapor_ranking_manual_resolve(PDO $db,array $ranking,int $kelas,string $tahun,string $semester,string $jenis): array {
    $manual=[];$ranking['manual_ready']=rapor_ranking_manual_ready($db);
    if($ranking['manual_ready']){
        $q=$db->prepare('SELECT m.* FROM rapor_peringkat_manual m JOIN rapor r ON r.id=m.rapor_id WHERE r.kelas_id=? AND r.tahun_ajaran=? AND r.semester=? AND r.jenis=?');$q->execute([$kelas,$tahun,$semester,$jenis]);
        foreach($q->fetchAll() as $row)$manual[(int)$row['rapor_id']]=$row;
    }
    return rapor_ranking_manual_apply($ranking,$manual);
}
function rapor_ranking_manual_apply(array $ranking,array $manual): array {
    foreach($ranking['entries'] as &$entry){
        $row=$manual[$entry['id']]??null;
        $entry['peringkat_otomatis']=$entry['peringkat'];
        $entry['peringkat_manual']=$row&&$row['peringkat']!==null?(int)$row['peringkat']:null;
        $entry['peringkat_version']=rapor_ranking_manual_version($row);
        if($entry['peringkat_manual']!==null)$entry['peringkat']=$entry['peringkat_manual'];
    }unset($entry);
    usort($ranking['entries'],static function($a,$b){
        $order=($a['peringkat']??PHP_INT_MAX)<=>($b['peringkat']??PHP_INT_MAX);
        return $order?:strnatcasecmp($a['nama_siswa'],$b['nama_siswa'])?:($a['siswa_id']<=>$b['siswa_id']);
    });
    return $ranking;
}
/** Atomic class edit, authorized against the active actor and exact homeroom assignment. */
function rapor_ranking_manual_save(PDO $db,array $context,array $values,array $versions,int $user): int {
    if(!rapor_ranking_manual_ready($db))throw new RuntimeException('Peringkat manual belum aktif. Terapkan migrasi 2026_12_01_rapor_peringkat_manual.sql.');
    $kelas=rapor_id($context['kelas_id']??0,'kelas');
    $tahun=rapor_text($context,'tahun_ajaran',10);$semester=rapor_text($context,'semester',10);$jenis=rapor_text($context,'jenis',3);
    if(!$kelas||!preg_match('/^\d{4}\/\d{4}$/D',$tahun)||!in_array($semester,['Ganjil','Genap'],true)||!in_array($jenis,['UTS','UAS'],true))throw new RuntimeException('Kelas dan periode peringkat tidak valid.');
    if(!$values||count($values)>1000)throw new RuntimeException('Pilih rapor siswa yang akan diubah.');
    $owns=!$db->inTransaction();if($owns)$db->beginTransaction();
    try{
        $q=$db->prepare('SELECT id FROM kelas WHERE id=? FOR UPDATE');$q->execute([$kelas]);if(!$q->fetchColumn())throw new RuntimeException('Kelas tidak ditemukan.');
        $q=$db->prepare('SELECT role_id,is_active FROM users WHERE id=? LOCK IN SHARE MODE');$q->execute([$user]);$actor=$q->fetch();
        if(!$actor||(int)$actor['is_active']!==1||!in_array((int)$actor['role_id'],[1,2],true))throw new RuntimeException('Akun tidak diizinkan mengubah peringkat.');
        if((int)$actor['role_id']===2){
            $q=$db->prepare('SELECT a.id FROM rapor_administrasi a JOIN guru g ON g.id=a.wali_guru_id WHERE a.kelas_id=? AND a.tahun_ajaran=? AND a.semester=? AND a.jenis=? AND g.user_id=? FOR UPDATE');$q->execute([$kelas,$tahun,$semester,$jenis,$user]);
            if(!$q->fetchColumn())throw new RuntimeException('Anda bukan wali kelas yang ditugaskan untuk kelas dan periode ini.');
        }
        rapor_admin_assert_open($db,$kelas,$tahun,$semester,$jenis,false);
        $q=$db->prepare('SELECT COUNT(*) FROM (SELECT id FROM siswa WHERE kelas_id=? UNION SELECT siswa_id FROM rapor WHERE kelas_id=? AND tahun_ajaran=? AND semester=? AND jenis=?) peserta');$q->execute([$kelas,$kelas,$tahun,$semester,$jenis]);$max=(int)$q->fetchColumn();
        $changed=0;ksort($values,SORT_NUMERIC);
        foreach($values as $id=>$value){
            if(!preg_match('/^[1-9][0-9]*$/D',(string)$id)||!is_string($value)||($value!==''&&(!preg_match('/^[1-9][0-9]*$/D',$value)||(int)$value>$max)))throw new RuntimeException('Peringkat harus bilangan bulat 1 sampai '.$max.'; kosongkan untuk otomatis.');
            $q=$db->prepare('SELECT id,kelas_id,tahun_ajaran,semester,jenis,nama_siswa FROM rapor WHERE id=? AND kelas_id=? AND tahun_ajaran=? AND semester=? AND jenis=? FOR UPDATE');$q->execute([$id,$kelas,$tahun,$semester,$jenis]);$report=$q->fetch();if(!$report)throw new RuntimeException('Rapor siswa bukan bagian kelas dan periode ini.');
            $q=$db->prepare('SELECT * FROM rapor_peringkat_manual WHERE rapor_id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch()?:null;
            $version=$versions[$id]??null;if(!is_string($version)||!hash_equals(rapor_ranking_manual_version($old),$version))throw new RuntimeException('Peringkat sudah diubah pengguna lain. Muat ulang halaman sebelum menyimpan.');
            $rank=$value===''?null:(int)$value;$previous=$old&&$old['peringkat']!==null?(int)$old['peringkat']:null;if($rank===$previous)continue;
            $db->prepare('INSERT INTO rapor_peringkat_manual(rapor_id,peringkat,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE peringkat=VALUES(peringkat),revisi=revisi+1,updated_by=VALUES(updated_by),updated_at=CURRENT_TIMESTAMP')->execute([$id,$rank,$user]);
            rapor_history_record($db,$report,$user,'ranking',$rank===null?'Mengembalikan peringkat otomatis':'Mengubah peringkat manual',['peringkat_manual'=>$previous],['peringkat_manual'=>$rank]);$changed++;
        }
        if($owns)$db->commit();return $changed;
    }catch(Throwable $e){if($owns&&$db->inTransaction())$db->rollBack();throw $e;}
}
