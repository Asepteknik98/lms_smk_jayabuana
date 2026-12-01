<?php
require_once __DIR__.'/rapor_batch.php';
require_once __DIR__.'/nilai_excel_reader.php';
require_once __DIR__.'/excel_workbook.php';

function rai_excel_only(array $input,array $files,?array $preview=null): void {
    if(($input['format']??'excel')!=='excel'||array_key_exists('pdf',$files)||($preview!==null&&($preview['format']??'excel')!=='excel'))throw new RuntimeException('Impor kehadiran hanya menerima file Excel .xlsx atau .xls. Unduh template Excel lalu unggah kembali.');
}
function rai_read_excel(string $path,string $name): array {
    if(!in_array(strtolower(pathinfo($name,PATHINFO_EXTENSION)),['xlsx','xls'],true))throw new RuntimeException('Gunakan file Excel .xlsx atau .xls.');
    // Reject PDF content even when renamed to an Excel extension.
    $stream=fopen($path,'rb');if(!$stream)throw new RuntimeException('File Excel tidak dapat dibaca.');
    try{$prefix=fread($stream,1024);}finally{fclose($stream);}
    if(str_contains($prefix,'%PDF-'))throw new RuntimeException('File PDF tidak didukung. Gunakan template Excel .xlsx atau .xls.');
    return ni_read_excel($path);
}

function rai_headers(): array {return ['ID Rapor','Nama Siswa','NIS','Kelas','Tahun Ajaran','Semester','Jenis','Sakit','Izin','Alfa','Catatan','Versi'];}
function rai_context(array $input): array {
    $c=['kelas_id'=>rapor_id($input['kelas_id']??0,'kelas'),'tahun_ajaran'=>rapor_text($input,'tahun_ajaran',10),'semester'=>rapor_text($input,'semester',10),'jenis'=>rapor_text($input,'jenis',3)];
    if(!$c['kelas_id']||!preg_match('/^\d{4}\/\d{4}$/',$c['tahun_ajaran'])||!in_array($c['semester'],['Ganjil','Genap'],true)||!in_array($c['jenis'],['UTS','UAS'],true))throw new RuntimeException('Pilih kelas dan periode yang valid.');
    return $c;
}
function rai_reports(PDO $db,array $c): array {
    rapor_assignment_assert($db,(int)$c['kelas_id'],$c['tahun_ajaran'],$c['semester'],$c['jenis']);
    $q=$db->prepare('SELECT r.id FROM rapor r JOIN siswa s ON s.id=r.siswa_id AND s.kelas_id=r.kelas_id WHERE r.kelas_id=? AND r.tahun_ajaran=? AND r.semester=? AND r.jenis=? ORDER BY r.nama_siswa,r.id');$q->execute(array_values($c));$reports=[];
    foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id){$r=rapor_load($db,(int)$id);
        if(rcn_ready($db)){
            $r['_base_version']=rapor_version($r);$personal=rcn_load($db,(int)$r['kelas_id'],$r['tahun_ajaran'],$r['semester'],(int)$r['siswa_id']);
            $r['_note_version']=rcn_version($personal);$r['catatan_wali_kelas']=$personal['catatan']??$r['catatan_wali_kelas'];
        }
        $reports[(int)$id]=$r;
    }
    if(!$reports)throw new RuntimeException('Siapkan draf rapor kelas terlebih dahulu.');
    return $reports;
}
function rai_template(array $reports): string {
    $rows=[rai_headers()];
    foreach($reports as $r)$rows[]=[(int)$r['id'],$r['nama_siswa'],$r['nis'],$r['nama_kelas'],$r['tahun_ajaran'],$r['semester'],$r['jenis'],(int)$r['sakit'],(int)$r['izin'],(int)$r['alfa'],$r['catatan_wali_kelas']??'',rapor_version($r)];
    return ew_workbook([['name'=>'Kehadiran','rows'=>$rows,'widths'=>[12,32,18,18,18,14,12,12,12,12,65,24],'filter'=>true]]);
}
function rai_preview(array $reports,array $rows): array {
    if(array_values($rows[0]??[])!==rai_headers())throw new RuntimeException('Kolom tidak sesuai. Gunakan template kehadiran yang diunduh dari halaman ini.');
    $result=[];$seen=[];
    foreach(array_slice($rows,1) as $i=>$row){
        if(!array_filter($row,static fn($v)=>trim((string)$v)!==''))continue;
        if(count($result)>=500)throw new RuntimeException('Maksimal 500 siswa per impor.');
        $id=rapor_id($row[0]??0,'rapor');$r=$reports[$id]??null;
        if(!$r||isset($seen[$id]))throw new RuntimeException('Baris '.($i+2).': rapor tidak sesuai kelas/periode atau siswa berulang.');$seen[$id]=true;
        foreach([1=>'nama_siswa',2=>'nis',3=>'nama_kelas',4=>'tahun_ajaran',5=>'semester',6=>'jenis'] as $col=>$field)if(trim((string)($row[$col]??''))!==trim((string)$r[$field]))throw new RuntimeException('Baris '.($i+2).': identitas siswa atau periode berubah. Unduh ulang template.');
        if(!hash_equals(rapor_version($r),(string)($row[11]??'')))throw new RuntimeException('Data rapor berubah sejak template diunduh. Unduh ulang template.');
        $data=['id'=>$id,'version'=>$r['_base_version']??rapor_version($r),'nama_siswa'=>$r['nama_siswa']];
        if(isset($r['_note_version']))$data['note_version']=$r['_note_version'];
        foreach([7=>'sakit',8=>'izin',9=>'alfa'] as $col=>$field){$raw=trim((string)($row[$col]??''));$data[$field]=$raw===''?(int)$r[$field]:rapor_number($raw,$field);}
        $note=rapor_text(['note'=>(string)($row[10]??'')],'note',4000);
        $data['catatan_wali_kelas']=$note===''?(string)($r['catatan_wali_kelas']??''):$note;
        $result[(int)$r['siswa_id']]=$data;
    }
    if(!$result)throw new RuntimeException('Tidak ada baris siswa untuk diimpor.');
    return $result;
}
function rai_commit(PDO $db,array $context,array $rows,int $user): array {
    return rapor_batch($db,$context+['batch_action'=>'attendance','batch_complete'=>'1','students'=>$rows],$user);
}
