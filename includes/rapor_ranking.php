<?php
require_once __DIR__.'/rapor.php';
require_once __DIR__.'/rapor_ekstrakurikuler.php';
require_once __DIR__.'/rapor_ranking_manual.php';

// Same attendance basis as the teacher recap: Hadir / closed sessions (PKL is saved as Hadir).
function rapor_ranking_enrich(PDO $db,array $reports): array {
    foreach($reports as &$report){
        $q=$db->prepare("SELECT COUNT(sa.id) total, COALESCE(SUM(CASE WHEN da.status='Hadir' THEN 1 ELSE 0 END),0) hadir FROM pengajaran p JOIN sesi_absensi sa ON sa.pengajaran_id=p.id AND sa.status='Ditutup' LEFT JOIN detail_absensi da ON da.sesi_absensi_id=sa.id AND da.siswa_id=? WHERE p.kelas_id=? AND p.tahun_ajaran=? AND p.semester=?");
        $q->execute([(int)$report['siswa_id'],(int)$report['kelas_id'],$report['tahun_ajaran'],$report['semester']]);$attendance=$q->fetch();
        $report['kehadiran_hadir']=(int)$attendance['hadir'];$report['kehadiran_total']=(int)$attendance['total'];
        $linked=array_filter($report['mapel'],static fn($row)=>!empty($row['pengajaran_id']));
        if($linked){
            $sources=rapor_sources($db,(int)$report['kelas_id'],(int)$report['siswa_id'],$report['tahun_ajaran'],$report['semester'],$report['jenis'],false);
            foreach($report['mapel'] as &$row)if(!empty($row['pengajaran_id']))$row['nilai_akhir']=$sources[(int)$row['pengajaran_id']]['nilai_akhir']??null;
            unset($row);
        }
    }unset($report);
    return $reports;
}
function rapor_ranking_compare(array $a,array $b): int {
    $total=$b['total_key']<=>$a['total_key'];if($total)return $total;
    $attendance=($b['kehadiran_hadir']*max(1,$a['kehadiran_total']))<=>($a['kehadiran_hadir']*max(1,$b['kehadiran_total']));
    return $attendance?:($b['jumlah_ekstra']<=>$a['jumlah_ekstra']);
}

// Mulok is a derived mirror and never contributes an additional academic score.
function rapor_ranking_calculate(array $reports,array $students): array {
    $entries=[];$saved=[];$subjectSets=[];$structuralIssue=false;
    foreach($reports as $report){
        $sid=(int)$report['siswa_id'];$saved[$sid]=true;$subjects=[];$problems=[];$sum=0;$filled=0;$rows=array_values(array_filter($report['mapel']??[],static fn($row)=>empty($row['mulok_otomatis'])));
        foreach($rows as $row){
            $name=trim((string)($row['nama_mapel']??''));$key=preg_replace('/[^\p{L}\p{N}]/u','',mb_strtolower($name));
            if($key==='')$problems[]='Nama mata pelajaran belum lengkap.';
            elseif(isset($subjects[$key])){$problems[]='Mata pelajaran '.$name.' tercantum lebih dari sekali.';$structuralIssue=true;}
            else $subjects[$key]=$name;
            $score=$row['nilai_akhir']??null;
            if($score!==null&&is_numeric($score)&&is_finite((float)$score)&&(float)$score>=0&&(float)$score<=100){$sum+=(int)round((float)$score*100);$filled++;}
        }
        if(!$rows)$problems[]='Belum ada mata pelajaran tersimpan.';
        elseif($filled!==count($rows))$problems[]='Nilai belum lengkap atau belum valid ('.$filled.'/'.count($rows).' mapel).';
        $keys=array_keys($subjects);sort($keys,SORT_STRING);if($keys)$subjectSets[]=implode('|',$keys);
        $complete=(bool)$rows&&$filled===count($rows);
        $activities=[];foreach($report['ekstra']??[] as $extra)if(in_array($extra['grade']??null,['A','B','C','D'],true)){$key=rapor_ekstra_key($extra['nama_kegiatan']??'');if($key!=='')$activities[$key]=true;}
        $attendanceTotal=(int)($report['kehadiran_total']??0);$attendancePresent=(int)($report['kehadiran_hadir']??0);
        $entries[]=['id'=>(int)$report['id'],'siswa_id'=>$sid,'nama_siswa'=>$report['nama_siswa'],'jumlah_mapel'=>count($rows),'nilai_lengkap'=>$filled,'total'=>$complete?$sum/100:null,'total_key'=>$complete?$sum:null,'rata_rata'=>$complete?round($sum/count($rows),0,PHP_ROUND_HALF_UP)/100:null,'kehadiran_hadir'=>$attendancePresent,'kehadiran_total'=>$attendanceTotal,'persentase_kehadiran'=>$attendanceTotal?$attendancePresent/$attendanceTotal*100:0.0,'jumlah_ekstra'=>count($activities),'peringkat'=>null,'masalah'=>array_values(array_unique($problems))];
    }
    foreach($students as $student)if(!isset($saved[(int)$student['id']]))$entries[]=['id'=>0,'siswa_id'=>(int)$student['id'],'nama_siswa'=>$student['nama_lengkap'],'jumlah_mapel'=>0,'nilai_lengkap'=>0,'total'=>null,'rata_rata'=>null,'total_key'=>null,'peringkat'=>null,'masalah'=>['Rapor siswa belum tersimpan pada kelas dan periode ini.']];
    $comparable=!$structuralIssue&&count(array_unique($subjectSets))<=1;
    if(!$comparable){foreach($entries as &$entry)if($entry['id'])$entry['masalah'][]='Susunan mata pelajaran antar siswa belum seragam; periksa sebelum menentukan peringkat.';unset($entry);}
    usort($entries,static function(array $a,array $b): int {
        $aEligible=!$a['masalah'];$bEligible=!$b['masalah'];if($aEligible!==$bEligible)return $aEligible?-1:1;
        if($aEligible&&($order=rapor_ranking_compare($a,$b)))return $order;
        return strnatcasecmp($a['nama_siswa'],$b['nama_siswa'])?:($a['siswa_id']<=>$b['siswa_id']);
    });
    $previous=null;$position=0;$rank=0;$eligible=0;
    foreach($entries as &$entry){
        if($entry['masalah'])continue;
        if($previous===null||rapor_ranking_compare($previous,$entry)!==0)$rank=$position+1;
        $entry['peringkat']=$rank;$previous=$entry;$position++;$eligible++;
    }unset($entry);
    return ['entries'=>$entries,'total_siswa'=>count($entries),'layak'=>$eligible,'sementara'=>$eligible<count($entries),'mapel_seragam'=>$comparable];
}
function rapor_ranking_load(PDO $db,int $kelas,string $tahun,string $semester,string $jenis): array {
    rapor_assignment_assert($db,$kelas,$tahun,$semester,$jenis);
    if($kelas<1||!preg_match('/^\d{4}\/\d{4}$/',$tahun)||!in_array($semester,['Ganjil','Genap'],true)||!in_array($jenis,['UTS','UAS'],true))throw new InvalidArgumentException('Pilih kelas dan periode yang valid untuk laporan peringkat.');
    $ownsTransaction=!$db->inTransaction();if($ownsTransaction)$db->beginTransaction();
    try{
        $q=$db->prepare('SELECT id FROM rapor WHERE kelas_id=? AND tahun_ajaran=? AND semester=? AND jenis=? ORDER BY id');$q->execute([$kelas,$tahun,$semester,$jenis]);$reports=[];
        foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id){$report=rapor_load($db,(int)$id);if($report)$reports[]=$report;}
        $q=$db->prepare('SELECT id,nama_lengkap FROM siswa WHERE kelas_id=? ORDER BY nama_lengkap,id');$q->execute([$kelas]);
        $result=rapor_ranking_calculate(rapor_ranking_enrich($db,$reports),$q->fetchAll());$result['nama_kelas']=$reports[0]['nama_kelas']??'';
        $result=rapor_ranking_manual_resolve($db,$result,$kelas,$tahun,$semester,$jenis);
        if($ownsTransaction)$db->commit();return $result;
    }catch(Throwable $e){if($ownsTransaction&&$db->inTransaction())$db->rollBack();throw $e;}
}
function rapor_ranking_for_report(array $ranking,int $id): array {
    foreach($ranking['entries'] as $entry)if($entry['id']===$id)return ['peringkat'=>$entry['peringkat'],'peserta'=>$ranking['total_siswa'],'sementara'=>isset($entry['peringkat_manual'])?false:$ranking['sementara'],'manual'=>isset($entry['peringkat_manual']),'peringkat_otomatis'=>array_key_exists('peringkat_otomatis',$entry)?$entry['peringkat_otomatis']:$entry['peringkat'],'masalah'=>$entry['masalah']];
    return ['peringkat'=>null,'peserta'=>$ranking['total_siswa'],'sementara'=>true,'masalah'=>['Rapor belum dapat dibandingkan pada kelas ini.']];
}
