<?php
/** School-approved PKL roster, Ganjil 2026/2027 only. No regular-report assignments. */
function pkl_fixed_teachers(array $assignment): ?array {
    if(($assignment['tahun_ajaran']??'')!=='2026/2027'||($assignment['semester']??'')!=='Ganjil')return null;
    $class=mb_strtoupper(trim((string)($assignment['nama_kelas']??'')));
    $class=preg_replace('/\s+/u',' ',$class);$class=preg_replace('/^(?:KELAS )?XI(?= )/','11',$class);$class=preg_replace('/^KELAS /','',$class);
    $class=preg_replace('/([A-Z])(?=\d)/','$1 ',$class);
    if(in_array($class,['11 DPB','11 TPTUP'],true))$class.=' 1';
    $groups=[
        '11 TKJ 1'=>['Ida, S.Pd','Mahdi, S.Si','Iqbal Kurnawan, S.Pd'],
        '11 TKJ 2'=>['Ida, S.Pd','Mahdi, S.Si','Iqbal Kurnawan, S.Pd'],
        '11 TP 1'=>['Ida, S.Pd','Mahdi, S.Si','Iqbal Kurnawan, S.Pd'],
        '11 TSM 1'=>['Annisa Alifya, S.Pd','Mahdi, S.Si','Iqbal Kurnawan, S.Pd'],
        '11 TSM 2'=>['Rani Lutiva, S.Pd','Mahdi, S.Si','Iqbal Kurnawan, S.Pd'],
        '11 TPM 1'=>['Ari Ramadhan, S.Pd','Mahdi, S.Si','Iqbal Kurnawan, S.Pd'],
        '11 TKJ 3'=>['Annisa Alifya, S.Pd','Agus Solihin, S.E','Suhendi, S.Pd'],
        '11 TKJ 4'=>['Annisa Alifya, S.Pd','Agus Solihin, S.E','Suhendi, S.Pd'],
        '11 TITL 1'=>['Rani Lutiva, S.Pd','Agus Solihin, S.E','Suhendi, S.Pd'],
        '11 TKMI 1'=>['Rani Lutiva, S.Pd','Agus Solihin, S.E','Suhendi, S.Pd'],
        '11 TPTUP 1'=>['Ari Ramadhan, S.Pd','Agus Solihin, S.E','Suhendi, S.Pd'],
        '11 DPB 1'=>['Ari Ramadhan, S.Pd','Agus Solihin, S.E','Suhendi, S.Pd'],
    ];
    if(!isset($groups[$class]))return null;[$soft,$norm,$business]=$groups[$class];
    return ['Iqbal Kurnawan, S.Pd','Imas Rahmawati, S.Pd','Widya Ningsih, S.Pd',$soft,$norm,'INDUSTRI',$business];
}
/** Printed names come from the approved roster; never invent a master teacher ID. */
function pkl_apply_fixed_teachers(array $data,array $assignment,array $teachers=[]): array {
    $names=pkl_fixed_teachers($assignment);if($names===null)return $data;
    $key=static fn($name)=>preg_replace('/[^\p{L}\p{N}]/u','',mb_strtolower((string)$name));
    foreach($data['nilai'] as $i=>&$row){if(!isset($names[$i]))continue;$name=$names[$i];$ids=[];
        if($name!=='INDUSTRI')foreach($teachers as $teacher)if($key($teacher['nama_lengkap'])===$key($name))$ids[]=(int)$teacher['id'];
        $row['nama_guru']=$name;$row['guru_id']=count($ids)===1?$ids[0]:null;
    }unset($row);return $data;
}
