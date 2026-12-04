<?php
require_once __DIR__.'/rapor.php';
require_once __DIR__.'/rapor_print_template.php';

function rapor_print_source_average(array $sources): ?float {
    if(!$sources)return null;
    $sum=0;
    foreach($sources as $source){
        $value=$source['nilai_akhir']??null;
        if($value===null||!is_numeric($value)||!is_finite((float)$value)||(float)$value<0||(float)$value>100)return null;
        $sum+=(float)$value;
    }
    return round($sum/count($sources),2);
}
/** Resolve print values and source teachers for the same student, class and semester. */
function rapor_print_source_values(PDO $db,array $report,?array &$teachers=null): array {
    $teachers=[];
    $level=rapor_print_level($report);
    if(!$level||empty($report['kelas_id'])||empty($report['siswa_id']))return [];
    $sources=rapor_sources($db,(int)$report['kelas_id'],(int)$report['siswa_id'],$report['tahun_ajaran'],$report['semester'],$report['jenis'],false);
    $vocationalTitle=$level===10?'Dasar-Dasar Program Keahlian':'Konsentrasi Keahlian';
    $ipasTitle='Projek Ilmu Pengetahuan Alam & Sosial';
    $pancasila=[];$vocational=[];$ipas=[];$coding=[];
    foreach($sources as $source){
        $title=rapor_print_subject_title($source['nama_mapel'],$level);
        if($title==='Pendidikan Pancasila')$pancasila[]=$source;
        if($title===$vocationalTitle)$vocational[]=$source;
        if($title===$ipasTitle)$ipas[]=$source;
        if(rapor_print_subject_key($source['nama_mapel'])===rapor_print_subject_key('Koding dan Kecerdasan Artifisial'))$coding[]=$source;
    }
    // A single source is required for Pancasila/IPAS; do not choose an arbitrary teacher.
    $pancasilaValue=count($pancasila)===1?rapor_print_source_average($pancasila):null;
    $values=['Pendidikan Pancasila'=>$pancasilaValue,$vocationalTitle=>rapor_print_source_average($vocational),$ipasTitle=>count($ipas)===1?rapor_print_source_average($ipas):null];
    if($level<=11){$values['Sejarah']=$pancasilaValue;$teachers['Sejarah']=count($pancasila)===1?(string)$pancasila[0]['nama_guru']:'';}
    $values['Informatika']=count($coding)===1?rapor_print_source_average($coding):null;
    $teachers['Informatika']=count($coding)===1?(string)$coding[0]['nama_guru']:'';
    if($level>=11)$values['Mata Pelajaran Pilihan']=$values[$vocationalTitle];
    return $values;
}
