<?php
require_once __DIR__.'/rapor_attendance_import.php';

function rai_pdf_binary(): string {
    $configured=getenv('RAPOR_PDFTOTEXT');
    if($configured){if(is_file($configured)&&is_executable($configured))return $configured;throw new RuntimeException('Konfigurasi pembaca PDF tidak tersedia. Hubungi admin.');}
    foreach(['C:/Program Files/Git/mingw64/bin/pdftotext.exe','/usr/bin/pdftotext','/usr/local/bin/pdftotext'] as $path)if(is_file($path)&&is_executable($path))return $path;
    throw new RuntimeException('Pembaca PDF belum tersedia di server. Hubungi admin atau gunakan Excel.');
}

function rai_pdf_text(string $path): string {
    if(!is_file($path)||filesize($path)>5*1024*1024||filesize($path)<5)throw new RuntimeException('Ukuran PDF harus di bawah 5 MB.');
    $handle=fopen($path,'rb');try{$signature=fread($handle,5);}finally{fclose($handle);}
    if($signature!=='%PDF-')throw new RuntimeException('Isi file bukan PDF yang valid.');
    if(!function_exists('proc_open'))throw new RuntimeException('Pembaca PDF tidak diaktifkan di server. Hubungi admin atau gunakan Excel.');
    $output=tempnam(sys_get_temp_dir(),'rai-pdf-');
    if($output===false)throw new RuntimeException('Penyimpanan sementara PDF tidak tersedia.');
    $process=null;$pipes=[];
    try{
        $binary=rai_pdf_binary();
        // Xpdf's table mode preserves table rows; Poppler uses physical layout.
        $mode=getenv('RAPOR_PDFTOTEXT_MODE')==='table'||str_contains(str_replace('\\','/',$binary),'/Git/')?'-table':'-layout';
        $process=proc_open([$binary,$mode,'-enc','UTF-8','-nopgbrk',$path,$output],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($process))throw new RuntimeException('Pembaca PDF gagal dijalankan.');
        fclose($pipes[0]);unset($pipes[0]);foreach($pipes as $pipe)stream_set_blocking($pipe,false);
        $deadline=microtime(true)+15;
        do{
            foreach($pipes as $pipe)stream_get_contents($pipe,8192);
            clearstatcache(true,$output);
            if(microtime(true)>$deadline||filesize($output)>2*1024*1024)throw new RuntimeException('PDF terlalu besar atau terlalu rumit. Gunakan laporan yang lebih kecil.');
            $status=proc_get_status($process);
            if(!$status['running'])break;
            usleep(20000);
        }while(true);
        if($status['exitcode']!==0)throw new RuntimeException('PDF tidak dapat dibaca. Gunakan PDF asli yang tidak terkunci.');
        $text=file_get_contents($output);
        if(!is_string($text)||trim($text)==='')throw new RuntimeException('PDF tidak memiliki teks yang dapat dibaca. Gunakan PDF asli, bukan scan/foto, atau impor Excel.');
        return $text;
    }finally{
        if(is_resource($process)){if(proc_get_status($process)['running'])proc_terminate($process);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($process);}
        if(is_file($output))unlink($output);
    }
}

function rai_pdf_key(string $value): string {return preg_replace('/[^\p{L}\p{N}]/u','',mb_strtolower($value));}
function rai_pdf_class(string $value): string {
    return rai_pdf_key(preg_replace('/^\s*\d+\s*-\s*(?=\d)/u','',trim($value)));
}
function rai_pdf_date(string $value): DateTimeImmutable {
    $months=['januari'=>1,'februari'=>2,'maret'=>3,'april'=>4,'mei'=>5,'juni'=>6,'juli'=>7,'agustus'=>8,'september'=>9,'oktober'=>10,'november'=>11,'desember'=>12];
    if(!preg_match('/^(\d{1,2})\s+([\p{L}]+)\s+(\d{4})$/u',trim($value),$m)||!isset($months[mb_strtolower($m[2])]))throw new RuntimeException('Tanggal periode PDF tidak dikenali.');
    $month=$months[mb_strtolower($m[2])];if(!checkdate($month,(int)$m[1],(int)$m[3]))throw new RuntimeException('Tanggal periode PDF tidak valid.');
    return new DateTimeImmutable(sprintf('%04d-%02d-%02d',$m[3],$month,$m[1]));
}

/** Parse only the presensi report layout shown in the import guide. Reject ambiguous rows. */
function rai_pdf_parse(string $text,array $context,string $class): array {
    $text=str_replace(["\r\n","\r","\xc2\xa0"],["\n","\n",' '],$text);
    if(!preg_match('//u',$text)||strlen($text)>2*1024*1024)throw new RuntimeException('Teks PDF tidak valid atau terlalu panjang.');
    if(!str_contains(rai_pdf_key($text),'laporanpresensihariansetiapkelas'))throw new RuntimeException('Gunakan PDF Laporan Presensi Harian Setiap Kelas sesuai contoh.');
    foreach(['Tahun\s+Ajaran'=>'year','Semester'=>'semester','Kelas'=>'class','Periode\s+Presensi'=>'period'] as $label=>$key){
        preg_match_all('/^\h*'.$label.'\h*:\h*(.+)$/mi',$text,$matches);
        $values=array_values(array_unique(array_map('trim',$matches[1])));
        if(count($values)!==1)throw new RuntimeException('Identitas '.$key.' pada PDF tidak lengkap atau berbeda antarhalaman.');
        $meta[$key]=$values[0];
    }
    if(preg_replace('/\s+/','',$meta['year'])!==$context['tahun_ajaran'])throw new RuntimeException('Tahun ajaran PDF tidak sesuai rapor tujuan.');
    $semester=match(mb_strtolower(trim($meta['semester']))){'1','ganjil'=>'Ganjil','2','genap'=>'Genap',default=>''};
    if($semester!==$context['semester']||rai_pdf_class($meta['class'])!==rai_pdf_class($class))throw new RuntimeException('Kelas atau semester PDF tidak sesuai rapor tujuan.');
    if(!preg_match('/^(.*?)\s+s\s*\/\s*d\s+(.*?)$/i',$meta['period'],$period))throw new RuntimeException('Periode presensi PDF harus memuat tanggal awal s/d tanggal akhir.');
    $start=rai_pdf_date($period[1]);$end=rai_pdf_date($period[2]);$year=(int)substr($context['tahun_ajaran'],0,4);
    $lower=new DateTimeImmutable(($semester==='Ganjil'?$year:($year+1)).($semester==='Ganjil'?'-07-01':'-01-01'));
    $upper=new DateTimeImmutable(($semester==='Ganjil'?$year:($year+1)).($semester==='Ganjil'?'-12-31':'-06-30'));
    if($start>$end||$start<$lower||$end>$upper)throw new RuntimeException('Tanggal presensi PDF berada di luar semester tujuan.');
    $days=(int)$start->diff($end)->days+1;
    $compact=rai_pdf_key($text);
    if(!preg_match('/nonisnamahadir(?:ijin|izin)sakit(?:alpa|alfa)cuti/',$compact))throw new RuntimeException('Kolom PDF harus berurutan: No, NIS, Nama, Hadir, Ijin, Sakit, Alpa, Cuti.');
    $rows=[];
    foreach(explode("\n",$text) as $line){
        if(preg_match('/^\s*\d+\s+([\w.\/-]+)\s+(.+?)\s+(\d+|-)\s+(\d+|-)\s+(\d+|-)\s+(\d+|-)\s+(\d+|-)\s*$/u',$line,$m)){
            $nis=trim($m[1]);if(isset($rows[$nis]))throw new RuntimeException('NIS '.$nis.' berulang di dalam PDF.');
            $counts=array_map(static fn($v)=>$v==='-'?0:(int)$v,array_slice($m,3,5));
            if(array_sum($counts)>$days)throw new RuntimeException('Jumlah hari NIS '.$nis.' melebihi rentang tanggal PDF.');
            $rows[$nis]=['nis'=>$nis,'nama'=>$m[2],'izin'=>$counts[1],'sakit'=>$counts[2],'alfa'=>$counts[3]];
            if(count($rows)>500)throw new RuntimeException('Maksimal 500 siswa per PDF.');
        }elseif(preg_match('/^\s*\d+\s+[\w.\/-]+\s+\p{L}/u',$line))throw new RuntimeException('Ada baris siswa PDF yang tidak terbaca lengkap. Gunakan PDF asli atau Excel.');
    }
    if(!$rows)throw new RuntimeException('Tidak ada baris siswa yang terbaca. Gunakan PDF asli dengan teks yang dapat diseleksi, bukan scan/foto.');
    return ['start'=>$start->format('Y-m-d'),'end'=>$end->format('Y-m-d'),'period'=>$meta['period'],'rows'=>$rows];
}

/** Uploaded periods form one replacement snapshot; never add onto old report totals. */
function rai_pdf_preview(array $reports,array $documents,array $context): array {
    if(!$documents||count($documents)>12)throw new RuntimeException('Pilih 1 sampai 12 file PDF.');
    $byNis=[];
    foreach($reports as $r){$nis=trim((string)$r['nis']);if($nis==='')continue;if(isset($byNis[$nis]))throw new RuntimeException('NIS siswa pada kelas tidak unik. Periksa master siswa.');$byNis[$nis]=$r;}
    $periods=[];$totals=[];$expected=null;
    foreach($documents as $document){
        $parsed=rai_pdf_parse($document['text'],$context,(string)reset($reports)['nama_kelas']);
        foreach($periods as $old)if($parsed['start']<=$old['end']&&$parsed['end']>=$old['start'])throw new RuntimeException('Periode PDF tumpang tindih atau file yang sama dipilih dua kali.');
        $periods[]=['start'=>$parsed['start'],'end'=>$parsed['end'],'label'=>$parsed['period'],'file'=>$document['name']];
        $roster=array_keys($parsed['rows']);sort($roster,SORT_STRING);
        if($expected!==null&&$expected!==$roster)throw new RuntimeException('Daftar NIS antar-PDF berbeda. Lengkapi daftar siswa pada setiap periode agar jumlah hari tidak kurang.');$expected=$roster;
        foreach($parsed['rows'] as $nis=>$row){
            if(!isset($byNis[$nis]))throw new RuntimeException('NIS '.$nis.' tidak cocok dengan draf rapor kelas ini. Periksa kelas dan data siswa.');
            if(!isset($totals[$nis]))$totals[$nis]=['sakit'=>0,'izin'=>0,'alfa'=>0];
            foreach(['sakit','izin','alfa'] as $key)$totals[$nis][$key]+=$row[$key];
        }
    }
    $rows=[];
    foreach($totals as $nis=>$counts){
        $r=$byNis[$nis];$sid=(int)$r['siswa_id'];
        $rows[$sid]=['id'=>(int)$r['id'],'version'=>$r['_base_version']??rapor_version($r),'nama_siswa'=>$r['nama_siswa'],'catatan_wali_kelas'=>(string)($r['catatan_wali_kelas']??''),'nis'=>(string)$r['nis'],'before'=>array_intersect_key($r,array_flip(['sakit','izin','alfa']))]+$counts;
        if(isset($r['_note_version']))$rows[$sid]['note_version']=$r['_note_version'];
        foreach($counts as $key=>$value)rapor_number($value,$key);
    }
    return ['rows'=>$rows,'periods'=>$periods];
}

function rai_pdf_commit(PDO $db,array $context,array $rows,int $user): array {
    foreach($rows as &$row)unset($row['catatan_wali_kelas'],$row['note_version']);unset($row);
    return rai_commit($db,$context,$rows,$user);
}
