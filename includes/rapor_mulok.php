<?php
require_once __DIR__.'/rapor.php';

// Derived at read time, never persisted into the report snapshot or edit version.
function rapor_mulok(PDO $db,array $report): ?array {
    $name=strtoupper(trim($report['nama_kelas']??''));
    preg_match('/^(XII|XI|X|12|11|10)(?=$|[^A-Z0-9])/',$name,$match);
    $level=$match[1]??'';
    if($level===''&&!empty($report['kelas_id'])){
        $q=$db->prepare('SELECT tingkat FROM kelas WHERE id=?');$q->execute([(int)$report['kelas_id']]);$level=strtoupper((string)$q->fetchColumn());
    }
    $rules=[
        'X'=>['Pencak Silat',['pjok','pendidikanjasmaniolahragadankesehatan']],
        'XI'=>['Membatik',['muatanlokal']],
        'XII'=>['Rampak Bedug',['pkk','produkkreatifdankewirausahaan']]
    ];
    $level=['10'=>'X','11'=>'XI','12'=>'XII'][$level]??$level;
    if(!isset($rules[$level]))return null;
    [$title,$aliases]=$rules[$level];
    $row=['nama_mapel'=>$title,'kelompok'=>'Muatan Lokal (Mulok)','nama_guru'=>'','nilai_akhir'=>null,'deskripsi'=>'','saran'=>'','mulok_otomatis'=>true];
    if(empty($report['kelas_id']))return $row;
    $sources=rapor_sources($db,(int)$report['kelas_id'],(int)$report['siswa_id'],$report['tahun_ajaran'],$report['semester'],$report['jenis'],false);
    $matches=[];
    foreach($sources as $source){
        $key=preg_replace('/[^\p{L}\p{N}]/u','',mb_strtolower($source['nama_mapel']));
        if(in_array($key,$aliases,true))$matches[]=$source;
    }
    // Ambiguous teaching assignments must not silently choose a teacher's grade.
    if(count($matches)===1){
        foreach(['nilai_akhir','nama_guru','deskripsi','saran'] as $field)$row[$field]=$matches[0][$field];
    }
    return $row;
}
