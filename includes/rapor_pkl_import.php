<?php
require_once __DIR__.'/rapor_pkl.php';
require_once __DIR__.'/nilai_template.php';
require_once __DIR__.'/nilai_excel_reader.php';
function pki_fields(?array $assignment=null): array {
    $f=[];foreach(['tempat_pkl'=>'Tempat PKL','tanggal_mulai'=>'Mulai PKL (YYYY-MM-DD)','tanggal_selesai'=>'Selesai PKL (YYYY-MM-DD)','pembimbing_industri'=>'Pembimbing dunia kerja','pembimbing_sekolah'=>'Pembimbing sekolah','sakit'=>'Sakit','izin'=>'Izin','alfa'=>'Tanpa keterangan','catatan'=>'Catatan wali kelas'] as $k=>$v)$f[$k]=$v;
    $teacherLabel=$assignment!==null&&pkl_fixed_teachers($assignment)!==null?'Guru pengampu':'ID guru';
    foreach(pkl_subjects() as $i=>$name)foreach(['guru_id'=>$teacherLabel,'iktp'=>'KKTP','nilai'=>'Nilai','deskripsi'=>'Deskripsi'] as $k=>$label)$f['nilai.'.$i.'.'.$k]=($i+1).'. '.$name.' - '.$label;
    foreach(pkl_blank()['ekstra'] as $i=>$v)$f['ekstra.'.$i]=$v['nama_kegiatan'].' (A-D)';return $f;
}
function pki_input(array $d): array {
    $p=$d;foreach($d['nilai'] as $i=>$v)$p['nilai'][$i]=['guru_id'=>(string)($v['guru_id']??0),'iktp'=>'75','nilai'=>(string)($v['nilai']??''),'deskripsi'=>$v['deskripsi']];$p['ekstra']=array_column($d['ekstra'],'grade');return $p;
}
function pki_get(array $p,string $key): mixed {foreach(explode('.',$key) as $k)$p=$p[$k];return $p;}
function pki_set(array &$p,string $key,string $value): void {$ref=&$p;foreach(explode('.',$key) as $k)$ref=&$ref[$k];$ref=$value;}
function pki_scope(array $a): string {return 'PKL-1|'.$a['id'].'|'.$a['kelas_id'].'|'.$a['tahun_ajaran'].'|'.$a['semester'];}
function pki_rows(PDO $db,array $a): array {
    $fixed=pkl_fixed_teachers($a);$fields=pki_fields($a);
    $rows=[[pki_scope($a)],['KKTP otomatis 75, tidak perlu diubah. Isi sel yang diperlukan; sel kosong diabaikan. ID guru lihat daftar di bawah siswa. Tanggal: YYYY-MM-DD. Jangan ubah NIS atau konteks.'],array_merge(['NIS','Nama siswa'],array_values($fields))];
    $defaults=array_map(static function(string $key)use($fixed):string{
        if(str_ends_with($key,'.iktp'))return '75';
        if($fixed!==null&&preg_match('/^nilai\.(\d+)\.guru_id$/',$key,$match))return $fixed[(int)$match[1]];
        return '';
    },array_keys($fields));
    $q=$db->prepare('SELECT nis,nama_lengkap FROM siswa WHERE kelas_id=? ORDER BY nama_lengkap,id');$q->execute([$a['kelas_id']]);foreach($q as $s)$rows[]=array_merge([(string)$s['nis'],$s['nama_lengkap']],$defaults);
    if($fixed!==null){$rows[1]=['Guru pengampu dan KKTP 75 otomatis terisi sesuai kelas; jangan diubah. Isi nilai, deskripsi dan pelengkap. Saat impor guru tetap mengikuti penugasan kelas. Tanggal YYYY-MM-DD.'];$rows[]=[];$rows[]=['DAFTAR GURU','Pengampu tetap'];foreach(pkl_subjects() as $i=>$subject)$rows[]=[$subject,$fixed[$i]];return $rows;}
    $rows[]=[];$rows[]=['DAFTAR GURU','Nama guru'];foreach($db->query('SELECT id,nama_lengkap FROM guru ORDER BY nama_lengkap') as $g)$rows[]=[(string)$g['id'],$g['nama_lengkap']];return $rows;
}
function pki_xlsx(array $rows): string {
    $col=static function(int $columnIndex):string{$s='';for($position=$columnIndex+1;$position>0;$position=intdiv($position-1,26))$s=chr(65+($position-1)%26).$s;return $s;};$xml='';
    foreach($rows as $i=>$row){$xml.='<row r="'.($i+1).'">';foreach($row as $j=>$v)$xml.='<c r="'.$col($j).($i+1).'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars((string)$v,ENT_XML1|ENT_QUOTES,'UTF-8').'</t></is></c>';$xml.='</row>';}
    $ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main';return ni_template_zip([
    '[Content_Types].xml'=>'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
    '_rels/.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="r1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
    'xl/workbook.xml'=>'<workbook xmlns="'.$ns.'" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Rapor PKL" sheetId="1" r:id="r1"/></sheets></workbook>',
    'xl/_rels/workbook.xml.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="r1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
    'xl/worksheets/sheet1.xml'=>'<worksheet xmlns="'.$ns.'"><sheetViews><sheetView workbookViewId="0"><pane xSplit="2" ySplit="3" topLeftCell="C4" activePane="bottomRight" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="19" customWidth="1"/><col min="2" max="'.(count(pki_fields())+2).'" width="32" customWidth="1"/></cols><sheetData>'.$xml.'</sheetData></worksheet>']);
}
function pki_plan(PDO $db,int $user,int $id,array $rows,string $mode): array {
    if(!in_array($mode,['empty','replace'],true))throw new RuntimeException('Pilihan impor tidak valid.');$a=pkl_assignment($db,$id,$user,true);$fields=pki_fields($a);
    // Accept older downloaded templates with the former label.
    if(isset($rows[2]))$rows[2]=array_map(static fn($v)=>is_string($v)?str_replace('IKTP','KKTP',$v):$v,$rows[2]);
    $headers=array_slice($rows[2]??[],0,count($fields)+2);$expected=array_merge(['NIS','Nama siswa'],array_values($fields));
    // Legacy templates used the same teacher-column positions under the ID guru label.
    $legacy=array_merge(['NIS','Nama siswa'],array_values(pki_fields()));
    if(($rows[0][0]??null)!==pki_scope($a)||($headers!==$expected&&$headers!==$legacy))throw new RuntimeException('Template tidak sesuai kelas/periode atau kolom berubah. Unduh template dari kelas ini.');
    $q=$db->prepare('SELECT id,nis,nama_lengkap FROM siswa WHERE kelas_id=?');$q->execute([$a['kelas_id']]);$students=[];foreach($q as $s){$nis=trim((string)$s['nis']);if($nis===''||isset($students[$nis]))throw new RuntimeException('NIS kelas harus terisi dan unik sebelum impor.');$students[$nis]=$s;}$seen=[];$targets=[];
    foreach(array_slice($rows,3) as $offset=>$row){$line=$offset+4;if(($row[0]??'')==='DAFTAR GURU')break;if(!array_filter($row,static fn($v)=>trim((string)$v)!==''))continue;
        try{$nis=trim((string)($row[0]??''));if(!isset($students[$nis])||isset($seen[$nis]))throw new RuntimeException('NIS tidak ditemukan atau berulang.');$seen[$nis]=true;if(count($seen)>500)throw new RuntimeException('Maksimal 500 siswa per impor.');$s=$students[$nis];if(trim((string)($row[1]??''))!==$s['nama_lengkap'])throw new RuntimeException('Nama siswa tidak sesuai NIS.');
            $old=pkl_load($db,$id,(int)$s['id']);$input=pki_input(pkl_apply_fixed_teachers($old['payload']??pkl_blank(),$a));$diff=[];$j=2;
            foreach($fields as $key=>$label){$raw=trim((string)($row[$j++]??''));if(str_ends_with($key,'.iktp')||(pkl_fixed_teachers($a)!==null&&str_ends_with($key,'.guru_id')))continue;if($raw==='')continue;$prev=pki_get($input,$key);$filled=$prev!==null&&$prev!==''&&!(str_ends_with($key,'.guru_id')&&(string)$prev==='0');if($mode==='empty'&&$filled&&!(!$old&&in_array($key,['sakit','izin','alfa'],true)))continue;if(in_array($key,['tanggal_mulai','tanggal_selesai'],true)){if(preg_match('/^\d{4}-\d{2}-\d{2} 00:00:00$/',$raw))$raw=substr($raw,0,10);elseif(ctype_digit($raw)&&(int)$raw>0&&(int)$raw<100000)$raw=(new DateTimeImmutable('1899-12-30'))->modify('+'.(int)$raw.' days')->format('Y-m-d');}if(preg_match('/^nilai\.\d+\.(nilai|iktp)$/',$key))$raw=str_replace(',','.',$raw);if(str_starts_with($key,'ekstra.'))$raw=strtoupper($raw);if((string)$prev===$raw)continue;pki_set($input,$key,$raw);$diff[]=['label'=>$label,'before'=>$prev,'after'=>$raw];}
            // Validate the entire merged report, including date pairs and preserved data.
            $payload=pkl_payload($db,$input,$a);if($diff)$targets[(int)$s['id']]=['version'=>$old?(int)$old['versi']:0,'name'=>$s['nama_lengkap'],'payload'=>$payload,'changes'=>$diff];
        }catch(Throwable $e){throw new RuntimeException('Baris '.$line.': '.$e->getMessage(),0,$e);}
    }
    if(!$targets)throw new RuntimeException('Tidak ada perubahan. Isi template atau pilih ganti data lama jika diperlukan.');return ['user'=>$user,'assignment'=>$id,'assignment_version'=>(int)$a['versi'],'mode'=>$mode,'targets'=>$targets];
}
