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
/** Resolve the first retained vocational row by its exact teaching assignment, never by an average. */
function rapor_selected_vocational_source(array $rows,array $sources,int $level): ?array {
    $title=$level===10?'Dasar-Dasar Program Keahlian':'Konsentrasi Keahlian';$matches=[];
    foreach($sources as $source)if(rapor_print_subject_title((string)$source['nama_mapel'],$level)===$title)$matches[(int)$source['pengajaran_id']]=$source;
    foreach($rows as $row){
        if(rapor_print_subject_title((string)($row['nama_mapel']??''),$level)!==$title)continue;
        $pid=(int)($row['pengajaran_id']??0);
        if($pid)return $matches[$pid]??null;
    }
    return count($matches)===1?reset($matches):null;
}

/** Refresh the homeroom editor from each selected assignment; no stored scores are written. */
function rapor_vocational_live_rows(array $rows,array $sources,int $level): array {
    if(!in_array($level,[10,11,12],true))return $rows;
    $title=$level===10?'Dasar-Dasar Program Keahlian':'Konsentrasi Keahlian';
    $selected=rapor_selected_vocational_source($rows,$sources,$level);
    foreach($rows as &$row){
        $name=rapor_print_subject_title((string)($row['nama_mapel']??''),$level);
        if($name!==$title&&!($level>=11&&$name==='Mata Pelajaran Pilihan'))continue;
        $source=$name===$title?rapor_selected_vocational_source([$row],$sources,$level):$selected;
        $row['nilai_akhir']=$source['nilai_akhir']??null;$row['nama_guru']=$source['nama_guru']??'';
        $row['deskripsi']=$source['deskripsi']??'';$row['peringatan']=$source['peringatan']??'Pilih pengajaran Kejuruan yang sesuai untuk rapor ini.';
    }unset($row);return $rows;
}

/** PAI sources already belong to the requested student, class and period. */
function rapor_selected_pai_source(array $rows,array $pai,int $level): ?array {
    $title='Pendidikan Agama Islam dan Budi Pekerti';
    foreach($rows as $row){
        if(rapor_print_subject_title((string)($row['nama_mapel']??''),$level)!==$title)continue;
        $pid=(int)($row['pengajaran_id']??0);
        if($pid)return $pai[$pid]??null;
    }
    return count($pai)===1?reset($pai):null;
}

/** Read-time refresh only; component scores and saved report rows remain untouched. */
function rapor_pai_live_rows(array $rows,array $sources,int $level): array {
    if(!in_array($level,[10,11,12],true))return $rows;
    $title='Pendidikan Agama Islam dan Budi Pekerti';$pai=[];
    foreach($sources as $source)if(rapor_print_subject_title((string)$source['nama_mapel'],$level)===$title)$pai[(int)$source['pengajaran_id']]=$source;
    if(!$pai)return $rows;
    foreach($rows as &$row){
        if(rapor_print_subject_title((string)($row['nama_mapel']??''),$level)!==$title)continue;
        $source=rapor_selected_pai_source([$row],$pai,$level);
        $row['nilai_akhir']=$source['nilai_akhir']??null;$row['nama_guru']=$source['nama_guru']??'';
        $row['deskripsi']=$source['deskripsi']??'';$row['peringatan']=$source['peringatan']??'Sumber PAI belum tersedia atau pilihan pengajaran perlu diperiksa.';
    }unset($row);return $rows;
}

/** Resolve print values and source teachers for the same student, class and semester. */
function rapor_print_source_values(PDO $db,array $report,?array &$teachers=null,?array &$descriptions=null): array {
    $teachers=[];$descriptions=[];
    $level=rapor_print_level($report);
    if(!$level||empty($report['kelas_id'])||empty($report['siswa_id']))return [];
    $sources=rapor_sources($db,(int)$report['kelas_id'],(int)$report['siswa_id'],$report['tahun_ajaran'],$report['semester'],$report['jenis'],false);
    $descriptions=rapor_description_sources($sources,$level,$report['mapel']??[]);
    $vocationalTitle=$level===10?'Dasar-Dasar Program Keahlian':'Konsentrasi Keahlian';
    $ipasTitle='Projek Ilmu Pengetahuan Alam & Sosial';
    $paiTitle='Pendidikan Agama Islam dan Budi Pekerti';
    $pjokTitle='Pendidikan Jasmani, Olahraga & Kesehatan';
    $pai=[];$pjok=[];$pancasila=[];$ipas=[];$coding=[];
    foreach($sources as $source){
        $title=rapor_print_subject_title($source['nama_mapel'],$level);
        if($title===$paiTitle)$pai[(int)$source['pengajaran_id']]=$source;
        if($title===$pjokTitle)$pjok[(int)$source['pengajaran_id']]=$source;
        if($title==='Pendidikan Pancasila')$pancasila[]=$source;
        if($title===$ipasTitle)$ipas[]=$source;
        if(rapor_print_subject_key($source['nama_mapel'])===rapor_print_subject_key('Koding dan Kecerdasan Artifisial'))$coding[]=$source;
    }
    // Prefer the exact teaching assignment selected for Pancasila in this report.
    $selected=[];foreach($report['mapel']??[] as $saved){
        if(rapor_print_subject_title((string)$saved['nama_mapel'],$level)!=='Pendidikan Pancasila')continue;
        $pid=(int)($saved['pengajaran_id']??0);if($pid&&isset($sources[$pid]))$selected[$pid]=$sources[$pid];
    }
    if(count($selected)===1)$pancasila=array_values($selected);
    // Without a selected assignment require a unique source; never choose arbitrarily.

    $selectedVocational=rapor_selected_vocational_source($report['mapel']??[],$sources,$level);
    $teachers[$vocationalTitle]=$selectedVocational['nama_guru']??'';
    $pancasilaValue=count($pancasila)===1?rapor_print_source_average($pancasila):null;
    $values=['Pendidikan Pancasila'=>$pancasilaValue,$vocationalTitle=>($selectedVocational['nilai_akhir']??null),$ipasTitle=>count($ipas)===1?rapor_print_source_average($ipas):null];
    if(count($pancasila)===1){$teachers['Pendidikan Pancasila']=(string)$pancasila[0]['nama_guru'];$descriptions['titles']['Pendidikan Pancasila']=(string)$pancasila[0]['deskripsi'];if($level<=11)$descriptions['titles']['Sejarah']=(string)$pancasila[0]['deskripsi'];}
    if($pai){
        $paiSource=rapor_selected_pai_source($report['mapel']??[],$pai,$level);
        $values[$paiTitle]=$paiSource['nilai_akhir']??null;
        $teachers[$paiTitle]=$paiSource['nama_guru']??'';
        $descriptions['titles'][$paiTitle]=$paiSource['deskripsi']??'';
    }
    if(($level===10||$level===11)&&$pjok){
        // Refresh PJOK from its selected assignment, never from an unrelated teacher or period.
        $selectedPjok=[];
        foreach($report['mapel']??[] as $saved){
            if(rapor_print_subject_title((string)$saved['nama_mapel'],$level)!==$pjokTitle)continue;
            $selectedPid=(int)($saved['pengajaran_id']??0);
            if(isset($pjok[$selectedPid]))$selectedPjok[$selectedPid]=$pjok[$selectedPid];
        }
        $pjokSource=count($selectedPjok)===1?reset($selectedPjok):(count($pjok)===1?reset($pjok):null);
        $values[$pjokTitle]=$pjokSource['nilai_akhir']??null;
        $teachers[$pjokTitle]=$pjokSource['nama_guru']??'';
        $descriptions['titles'][$pjokTitle]=$pjokSource['deskripsi']??'';
    }
    if($level<=11){$values['Sejarah']=$pancasilaValue;$teachers['Sejarah']=count($pancasila)===1?(string)$pancasila[0]['nama_guru']:'';}
    $values['Informatika']=count($coding)===1?rapor_print_source_average($coding):null;
    $teachers['Informatika']=count($coding)===1?(string)$coding[0]['nama_guru']:'';
    $values['Koding dan Kecerdasan Artifisial']=$values['Informatika'];
    $teachers['Koding dan Kecerdasan Artifisial']=$teachers['Informatika'];
    if($level>=11){
        $values['Mata Pelajaran Pilihan']=$values[$vocationalTitle];
        $teachers['Mata Pelajaran Pilihan']=$teachers[$vocationalTitle];
    }
    if($level===11){
        $mulokSources=array_values(array_filter($sources,static fn(array $source):bool=>rapor_print_subject_key((string)$source['nama_mapel'])==='muatanlokal'));
        $mulokSource=count($mulokSources)===1?$mulokSources[0]:null;
        $values['Membatik']=$mulokSource['nilai_akhir']??null;
        $teachers['Membatik']=$mulokSource['nama_guru']??'';
        $descriptions['titles']['Membatik']=$mulokSource['deskripsi']??'';
    }
    return $values;
}

/** Live descriptions are scoped by rapor_sources to student/class/year/semester/type. */
function rapor_description_sources(array $sources,int $level,array $rows=[]): array {
    $ids=[];$titles=[];$vocational=$level===10?'Dasar-Dasar Program Keahlian':'Konsentrasi Keahlian';
    foreach($sources as $source){$text=(string)($source['deskripsi']??'');$ids[(int)$source['pengajaran_id']]=$text;$title=rapor_print_subject_title($source['nama_mapel'],$level);$titles[$title][]=$text;}
    $mapped=[];
    foreach($titles as $title=>$texts){
        if($title===$vocational)continue;
        if(count($texts)===1)$mapped[$title]=$texts[0];
    }
    $selected=rapor_selected_vocational_source($rows,$sources,$level);
    $mapped[$vocational]=$selected['deskripsi']??'';
    if($level<=11)$mapped['Sejarah']=count($titles['Pendidikan Pancasila']??[])===1?$titles['Pendidikan Pancasila'][0]:'';
    $coding=[];foreach($sources as $source)if(rapor_print_subject_key($source['nama_mapel'])===rapor_print_subject_key('Koding dan Kecerdasan Artifisial'))$coding[]=(string)($source['deskripsi']??'');
    $mapped['Informatika']=count($coding)===1?$coding[0]:'';
    if($level>=11)$mapped['Mata Pelajaran Pilihan']=$mapped[$vocational]??'';
    if($level===11){
        $mulokSources=array_values(array_filter($sources,static fn(array $source):bool=>rapor_print_subject_key((string)$source['nama_mapel'])==='muatanlokal'));
        $mapped['Membatik']=count($mulokSources)===1?(string)$mulokSources[0]['deskripsi']:'';
    }
    $remedial=[];foreach($sources as $source)if(!empty($source['remedial_selesai']))$remedial[(int)$source['pengajaran_id']]=75.0;
    $assignments=[];foreach($sources as $source)$assignments[(int)$source['pengajaran_id']]=array_intersect_key($source,array_flip(['nilai_akhir','nama_guru','deskripsi','peringatan']));
    return ['ids'=>$ids,'titles'=>$mapped,'remedial'=>$remedial,'assignments'=>$assignments];
}

/** Keep the homeroom editor aligned with the same final Coding source used for print. */
function rapor_informatika_live_rows(array $rows,array $sources): array {
    $coding=array_values(array_filter($sources,static fn(array $s):bool=>rapor_print_subject_key($s['nama_mapel'])===rapor_print_subject_key('Koding dan Kecerdasan Artifisial')));
    $source=count($coding)===1?$coding[0]:null;
    foreach($rows as &$row){
        if(!in_array(rapor_print_subject_title((string)$row['nama_mapel'],10),['Informatika','Koding dan Kecerdasan Artifisial'],true))continue;
        $row['nilai_akhir']=$source['nilai_akhir']??null;
        $row['nama_guru']=$source['nama_guru']??'';
        $row['deskripsi']=$source['deskripsi']??'';
        $row['peringatan']=$source['peringatan']??'Sumber Koding belum tersedia atau lebih dari satu.';
    }unset($row);return $rows;
}
