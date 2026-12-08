<?php
require_once __DIR__.'/rapor.php';
require_once __DIR__.'/rapor_ranking.php';
require_once __DIR__.'/rapor_mulok.php';
require_once __DIR__.'/rapor_print_sources.php';

function rapor_print_identity(PDO $db,array $report): array {
    $settings=!empty($report['kelas_id'])?rapor_admin_load($db,(int)$report['kelas_id'],$report['tahun_ajaran'],$report['semester'],$report['jenis']):null;
    if(!empty($settings['wali_guru_id'])){
        $q=$db->prepare('SELECT nama_lengkap FROM guru WHERE id=?');$q->execute([(int)$settings['wali_guru_id']]);$name=$q->fetchColumn();
        if($name!==false)$report['nama_wali_kelas']=$name;
    }
    $report=array_merge($report,rapor_fixed_identity());
    $report['tanggal_terbit']=$settings['tanggal_terbit']??null;
    $normalize=static fn($name)=>preg_replace('/[^\p{L}\p{N}]/u','',mb_strtolower((string)$name));
    $matches=[];
    foreach($db->query('SELECT * FROM guru')->fetchAll() as $teacher)if($normalize($teacher['nama_lengkap']??'')===$normalize($report['nama_kepala_sekolah']))$matches[]=$teacher;
    // Use a unique matching master record only; never invent an employee identifier.
    $report['nip_kepala_sekolah']=count($matches)===1?trim((string)($matches[0]['nip']??'')):'';
    return $report;
}

function rapor_print_incomplete(array $report): bool {
    if(!$report['mapel'])return true;
    foreach(rapor_print_apply_source_values($report['mapel'],$report) as $m)if($m['nilai_akhir']===null||trim($m['deskripsi']??'')==='')return true;
    return false;
}

function rapor_print_batch(PDO $db,int $kelas,string $tahun,string $semester,string $jenis): array {
    rapor_assignment_assert($db,$kelas,$tahun,$semester,$jenis);
    if($kelas<1||!preg_match('/^\d{4}\/\d{4}$/',$tahun)||!in_array($semester,['Ganjil','Genap'],true)||!in_array($jenis,['UTS','UAS'],true))throw new InvalidArgumentException('Pilih kelas dan periode rapor yang valid.');
    // Read one snapshot, including details, while teachers may be saving changes.
    $db->beginTransaction();
    try {
        $q=$db->prepare('SELECT id FROM rapor WHERE kelas_id=? AND tahun_ajaran=? AND semester=? AND jenis=? ORDER BY nomor_absen IS NULL,nomor_absen,nama_siswa,id');
        $q->execute([$kelas,$tahun,$semester,$jenis]);$reports=[];$savedStudents=[];
        foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id){$r=rapor_load($db,(int)$id);if($r){$reports[]=$r;$savedStudents[(int)$r['siswa_id']]=true;}}
        $q=$db->prepare('SELECT id,nama_lengkap FROM siswa WHERE kelas_id=? ORDER BY nama_lengkap,id');$q->execute([$kelas]);$missing=[];
        $roster=$q->fetchAll();foreach($roster as $s)if(!isset($savedStudents[(int)$s['id']]))$missing[]=$s['nama_lengkap'];
        $ranking=rapor_ranking_calculate(rapor_ranking_enrich($db,$reports),$roster);
        $ranking=rapor_ranking_manual_resolve($db,$ranking,$kelas,$tahun,$semester,$jenis);
        foreach($reports as &$report){$report=rapor_print_identity($db,$report);$report['peringkat']=rapor_ranking_for_report($ranking,(int)$report['id']);$report['mulok']=rapor_mulok($db,$report);$teachers=[];$descriptions=[];$report['print_source_values']=rapor_print_source_values($db,$report,$teachers,$descriptions);$report['print_source_descriptions']=$descriptions;$report['print_source_teachers']=$teachers;$report['catatan_wali_kelas']=rcn_effective($db,$report);}unset($report);
        $db->commit();return ['reports'=>$reports,'missing'=>$missing];
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}

function rapor_print_single(PDO $db,int $id): ?array {
    $db->beginTransaction();
    try{
        $report=rapor_load($db,$id);
        if($report){
            $report=rapor_print_identity($db,$report);
            $report['catatan_wali_kelas']=rcn_effective($db,$report);
            $report['mulok']=rapor_mulok($db,$report);$teachers=[];$descriptions=[];$report['print_source_values']=rapor_print_source_values($db,$report,$teachers,$descriptions);$report['print_source_descriptions']=$descriptions;$report['print_source_teachers']=$teachers;
            $report['peringkat']=(int)$report['kelas_id']>0?rapor_ranking_for_report(rapor_ranking_load($db,(int)$report['kelas_id'],$report['tahun_ajaran'],$report['semester'],$report['jenis']),$id):['peringkat'=>null,'peserta'=>0,'sementara'=>false,'masalah'=>['Kelas arsip tidak tersedia untuk perbandingan.']];
        }
        $db->commit();return $report;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
