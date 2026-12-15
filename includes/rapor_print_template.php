<?php
// Print labels and ordering only. Saved scores, sources, and ranking stay unchanged.
function rapor_print_subject_key(string $name): string {
    return preg_replace('/[^\p{L}\p{N}]/u','',mb_strtolower(str_replace('&','dan',$name)));
}
function rapor_print_level(array $report): int {
    $name=mb_strtoupper(trim((string)($report['nama_kelas']??'')));
    if(preg_match('/^(?:KELAS\s+)?(XII|XI|X|12|11|10)(?=$|[^A-Z0-9])/u',$name,$m))return ['X'=>10,'XI'=>11,'XII'=>12,'10'=>10,'11'=>11,'12'=>12][$m[1]];
    $level=mb_strtoupper(trim((string)($report['tingkat_kelas']??$report['tingkat']??'')));
    return ['X'=>10,'XI'=>11,'XII'=>12,'10'=>10,'11'=>11,'12'=>12][$level]??0;
}
function rapor_print_curriculum(int $level): array {
    if(!in_array($level,[10,11,12],true))return [];
    $general=['Pendidikan Agama Islam dan Budi Pekerti','Pendidikan Pancasila','Bahasa Indonesia'];
    if($level<=11)$general=array_merge($general,['Pendidikan Jasmani, Olahraga & Kesehatan','Sejarah']);
    $vocational=['Matematika','Bahasa Inggris'];
    $vocational=array_merge($vocational,$level===10?['Informatika','Projek Ilmu Pengetahuan Alam & Sosial','Dasar-Dasar Program Keahlian']:['Konsentrasi Keahlian','Kreativitas, Inovasi & Kewirausahaan','Mata Pelajaran Pilihan']);
    return ['Umum'=>$general,'Kejuruan'=>$vocational,'Mulok'=>[[10=>'Pencak Silat',11=>'Membatik',12=>'Rampak Bedug'][$level]]];
}
function rapor_print_subject_title(string $name,int $level): ?string {
    $aliases=[
        'Pendidikan Agama Islam dan Budi Pekerti'=>['PAI','PAIBP','PABP','Pendidikan Agama Islam','Pendidikan Agama dan Budi Pekerti'],
        'Pendidikan Pancasila'=>['Pancasila','PPKn','PKN','PEND','Pendidikan Pancasila dan Kewarganegaraan','Pendidikan Kewarganegaraan'],
        'Bahasa Indonesia'=>['B Indonesia','B. Indonesia'],
        'Pendidikan Jasmani, Olahraga & Kesehatan'=>['PJOK','Penjas','Penjaskes','Pendidikan Jasmani Olahraga dan Kesehatan','Pendidikan Jasmani Olahraga Kesehatan'],
        'Sejarah'=>['Sejarah Indonesia'],
        'Seni & Budaya'=>['Seni Budaya','Seni dan Budaya'],
        'Matematika'=>[],
        'Bahasa Inggris'=>['B Inggris','B. Inggris'],
        'Informatika'=>[],
        'Koding dan Kecerdasan Artifisial'=>[],
        'Projek Ilmu Pengetahuan Alam & Sosial'=>['Ilmu Pengetahuan Sosial','IPS','Project Ilmu Pengetahuan Alam dan Sosial','IPAS','Projek IPAS','Proyek IPAS','Project IPAS','Projek Ilmu Pengetahuan Alam dan Sosial','Proyek Ilmu Pengetahuan Alam dan Sosial','Ilmu Pengetahuan Alam dan Sosial'],
        'Dasar-Dasar Program Keahlian'=>['Dasar Dasar Kejuruan','Dasar Program Keahlian'],
        'Konsentrasi Keahlian'=>['Kejuruan'],
        'Kreativitas, Inovasi & Kewirausahaan'=>['KIK','PKK','Produk Kreatif dan Kewirausahaan','Projek Kreatif dan Kewirausahaan','Proyek Kreatif dan Kewirausahaan','Kreativitas Inovasi dan Kewirausahaan','Kreatifitas Inovasi dan Kewirausahaan'],
        'Mata Pelajaran Pilihan'=>['Mapel Pilihan','Pelajaran Pilihan'],
        'Pencak Silat'=>[], 'Membatik'=>['Batik'], 'Rampak Bedug'=>[]
    ];
    $key=rapor_print_subject_key($name);
    if(in_array($level,[10,11,12],true)&&str_starts_with($key,'kejuruan'))return $level===10?'Dasar-Dasar Program Keahlian':'Konsentrasi Keahlian';
    foreach($aliases as $title=>$names)foreach(array_merge([$title],$names) as $alias)if($key===rapor_print_subject_key($alias))return $title;
    // Master subjects can include the program name (for example Dasar-Dasar DTF).
    if($level===10&&str_starts_with($key,'dasardasar'))return 'Dasar-Dasar Program Keahlian';
    if($level>=11&&(str_starts_with($key,'konsentrasikeahlian')||str_starts_with($key,'kejuruan')))return 'Konsentrasi Keahlian';
    return null;
}
function rapor_print_group_title(string $group): string {
    $key=rapor_print_subject_key($group);
    if(str_contains($key,'kejuruan'))return 'B. Muatan Mata Pelajaran Kejuruan';
    if(str_contains($key,'mulok')||str_contains($key,'lokal'))return 'C. Muatan Lokal';
    if(str_contains($key,'umum'))return 'A. Muatan Mata Pelajaran Umum';
    return $group;
}
// Keep saved subjects and show the complete class curriculum with empty missing grades.
function rapor_print_template_rows(array $saved,array $report=[]): array {
    $level=rapor_print_level($report);$curriculum=rapor_print_curriculum($level);
    // Hide this subject on printed reports while retaining its stored data.
    $saved=array_values(array_filter($saved,static fn(array $row):bool=>rapor_print_subject_title((string)($row['nama_mapel']??''),$level)!=='Seni & Budaya'));
    // A legacy spelling must use its real source row instead of an empty curriculum duplicate.
    $entrepreneurship='Kreativitas, Inovasi & Kewirausahaan';
    $hasEntrepreneurshipData=false;
    foreach($saved as $row)if(rapor_print_subject_title((string)($row['nama_mapel']??''),$level)===$entrepreneurship
        && (($row['nilai_akhir']??null)!==null||trim((string)($row['nama_guru']??''))!==''||trim((string)($row['deskripsi']??''))!==''))$hasEntrepreneurshipData=true;
    if($hasEntrepreneurshipData)$saved=array_values(array_filter($saved,static fn(array $row):bool=>
        rapor_print_subject_title((string)($row['nama_mapel']??''),$level)!==$entrepreneurship
        ||($row['nilai_akhir']??null)!==null||trim((string)($row['nama_guru']??''))!==''||trim((string)($row['deskripsi']??''))!==''));
    if(!$saved&&!$curriculum){
        $rows=[];for($i=0;$i<9;$i++)$rows[]=['nama_mapel'=>'','kelompok'=>$i<4?'Umum':'Kejuruan','nama_guru'=>'','nilai_akhir'=>null,'deskripsi'=>'','saran'=>''];return $rows;
    }
    if(!$curriculum)return array_values($saved);
    $positions=[];foreach($curriculum as $group=>$names)foreach($names as $i=>$name)$positions[$name]=[$group,$i];
    $rows=[];$present=[];
    foreach(array_values($saved) as $index=>$row){
        $title=rapor_print_subject_title((string)$row['nama_mapel'],$level);
        if(in_array($title,['Projek Ilmu Pengetahuan Alam & Sosial','Informatika','Koding dan Kecerdasan Artifisial'],true))$row['nama_mapel']=$title;
        if(isset($positions[$title])){[$group,$order]=$positions[$title];$row['nama_mapel']=$title;$present[$title]=true;}
        else{
            $key=rapor_print_subject_key((string)($row['kelompok']??''));
            $group=str_contains($key,'umum')?'Umum':((str_contains($key,'lokal')||str_contains($key,'mulok'))?'Mulok':'Kejuruan');
            $order=1000+$index;
        }
        $row['kelompok']=$group;$rows[]=['row'=>$row,'sort'=>[['Umum'=>0,'Kejuruan'=>1,'Mulok'=>2][$group],$order,$index]];
    }
    foreach($positions as $title=>[$group,$order])if(!isset($present[$title])){
        $row=['nama_mapel'=>$title,'kelompok'=>$group,'nama_guru'=>'','nilai_akhir'=>null,'deskripsi'=>'','saran'=>'','print_placeholder'=>true];
        $rows[]=['row'=>$row,'sort'=>[['Umum'=>0,'Kejuruan'=>1,'Mulok'=>2][$group],$order,count($rows)]];
    }
    usort($rows,static fn($a,$b)=>$a['sort']<=>$b['sort']);return array_column($rows,'row');
}

/** Read current values by the saved teaching ID; never update the stored report. */
function rapor_apply_live_assignments(array $rows,array $sources): array {
    foreach($rows as &$row){
        $pid=(int)($row['pengajaran_id']??0);
        if(!$pid)continue; // Legacy/manual rows without a source retain their saved data.
        $source=$sources[$pid]??null;
        $row['nilai_akhir']=$source['nilai_akhir']??null;
        if($source!==null){
            $row['nama_guru']=$source['nama_guru']??($row['nama_guru']??'');
            $row['deskripsi']=$source['deskripsi']??'';
            $row['peringatan']=$source['peringatan']??'';
        }else $row['peringatan']='Pengajaran sumber tidak tersedia untuk siswa, kelas, atau periode rapor ini.';
    }unset($row);return $rows;
}

/** Apply print values and explicitly mapped teachers without rewriting saved records. */
function rapor_print_apply_source_values(array $rows,array $report): array {
    if(empty($report['print_source_values'])&&empty($report['print_source_descriptions']))return $rows;
    if(array_key_exists('assignments',$report['print_source_descriptions']??[]))$rows=rapor_apply_live_assignments($rows,$report['print_source_descriptions']['assignments']);
    $values=$report['print_source_values']??[];$level=rapor_print_level($report);
    $vocational=$level===10?'Dasar-Dasar Program Keahlian':'Konsentrasi Keahlian';$seenVocational=false;$result=[];
    foreach($rows as $row){
        $remedial=$report['print_source_descriptions']['remedial']??[];$pid=(int)($row['pengajaran_id']??0);if(isset($remedial[$pid]))$row['nilai_akhir']=75.0;
        $title=rapor_print_subject_title((string)$row['nama_mapel'],$level);
        if($title!==null&&array_key_exists($title,$values)){
            if($title===$vocational){if($seenVocational)continue;$seenVocational=true;}
            $row['nilai_akhir']=$values[$title];
            if(array_key_exists($title,$report['print_source_teachers']??[]))$row['nama_guru']=$report['print_source_teachers'][$title];
        }
        $result[]=$row;
    }
    $result=rapor_apply_source_descriptions($result,$report);
    // Mirror the displayed Pancasila row, including its saved teacher when live data is absent.
    if($level<=11){
        $pancasila=array_values(array_filter($result,static fn($row)=>rapor_print_subject_title((string)$row['nama_mapel'],$level)==='Pendidikan Pancasila'));
        if(count($pancasila)===1)foreach($result as &$row)if(rapor_print_subject_title((string)$row['nama_mapel'],$level)==='Sejarah'){
            foreach(['nilai_akhir','nama_guru','deskripsi'] as $field)$row[$field]=$pancasila[0][$field]??($field==='nilai_akhir'?null:'');
        }unset($row);
    }
    return $result;
}

/** Apply text without changing stored report rows or their grade calculations. */
function rapor_apply_source_descriptions(array $rows,array $report): array {
    $map=$report['print_source_descriptions']??[];$level=rapor_print_level($report);
    $mappedTitles=['Sejarah','Informatika','Mata Pelajaran Pilihan',$level===10?'Dasar-Dasar Program Keahlian':'Konsentrasi Keahlian'];
    if($level===11)$mappedTitles[]='Membatik';
    foreach($rows as &$row){$title=rapor_print_subject_title((string)$row['nama_mapel'],$level);$id=(int)($row['pengajaran_id']??0);
        if($title===($level===10?'Dasar-Dasar Program Keahlian':'Konsentrasi Keahlian')&&$id&&array_key_exists($id,$map['ids']??[]))$row['deskripsi']=$map['ids'][$id];
        elseif(in_array($title,$mappedTitles,true)&&array_key_exists($title,$map['titles']??[]))$row['deskripsi']=$map['titles'][$title];
        elseif($id&&array_key_exists($id,$map['ids']??[]))$row['deskripsi']=$map['ids'][$id];
        elseif(!empty($row['print_placeholder'])&&array_key_exists($title,$map['titles']??[]))$row['deskripsi']=$map['titles'][$title];
    }unset($row);return $rows;
}
