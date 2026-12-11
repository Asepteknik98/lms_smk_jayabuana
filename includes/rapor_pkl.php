<?php
require_once __DIR__.'/rapor_ekstrakurikuler.php';
require_once __DIR__.'/rapor_pkl_pengampu.php';
require_once __DIR__.'/../config/jurusan.php';
require_once __DIR__.'/rapor_pkl_workflow.php';

class PklAccessDenied extends RuntimeException {}
function pkl_fixed_identity(): array {
    return ['nama_kepala_sekolah'=>'AAN ANGSORI, M.Pd','tempat_terbit'=>'Kabupaten Tangerang'];
}
function pkl_ready(PDO $db): bool {
    try{foreach(['rapor_pkl_penugasan','rapor_pkl','rapor_pkl_log'] as $t)$db->query('SELECT 1 FROM '.$t.' LIMIT 0');return true;}
    catch(PDOException $e){if($e->getCode()==='42S02')return false;throw $e;}
}
function pkl_text(array $input,string $key,int $max,bool $required=false): string {
    $v=$input[$key]??'';if(!is_string($v)||mb_strlen(trim($v))>$max||($required&&trim($v)===''))throw new RuntimeException('Isian '.$key.' tidak valid (maksimal '.$max.' karakter).');return trim($v);
}
function pkl_id(mixed $v,bool $zero=false): int {
    if(!is_scalar($v)||!ctype_digit((string)$v)||(int)$v<($zero?0:1))throw new RuntimeException('Pilihan atau versi tidak valid.');return (int)$v;
}
function pkl_date(string $date): ?string {
    if($date==='')return null;$d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);if(!$d||$d->format('Y-m-d')!==$date)throw new RuntimeException('Tanggal tidak valid.');return $date;
}
function pkl_actor(PDO $db,int $user): array {
    $q=$db->prepare('SELECT u.id,u.role_id,g.id guru_id FROM users u LEFT JOIN guru g ON g.user_id=u.id WHERE u.id=? AND u.is_active=1');$q->execute([$user]);$a=$q->fetch();
    if(!$a||!in_array((int)$a['role_id'],[1,2],true))throw new PklAccessDenied('Akun tidak dapat mengakses rapor PKL.');return $a;
}
function pkl_is_eleven(array $kelas): bool {
    $level=mb_strtoupper(trim((string)($kelas['tingkat']??'')));return in_array($level,['XI','11'],true);
}
function pkl_assignment(PDO $db,int $id,int $user,bool $write=false,bool $lock=false): array {
    $actor=pkl_actor($db,$user);
    if($lock){$q=$db->prepare('SELECT kelas_id FROM rapor_pkl_penugasan WHERE id=?');$q->execute([$id]);$class=$q->fetchColumn();if($class){$q=$db->prepare('SELECT id FROM kelas WHERE id=? FOR UPDATE');$q->execute([$class]);$q->fetchColumn();}}
    $q=$db->prepare('SELECT a.*,k.nama_kelas,k.tingkat,k.jurusan,g.nama_lengkap nama_wali_kelas FROM rapor_pkl_penugasan a JOIN kelas k ON k.id=a.kelas_id JOIN guru g ON g.id=a.wali_guru_id WHERE a.id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);$a=$q->fetch();
    if(!$a||((int)$actor['role_id']!==1&&((int)$a['wali_guru_id']!==(int)$actor['guru_id']||!$a['aktif'])))throw new PklAccessDenied('Rapor PKL bukan penugasan Anda atau penugasan sudah tidak aktif.');
    if($write&&(!$a['aktif']||$a['terkunci']))throw new RuntimeException('Rapor PKL tidak aktif atau sudah dikunci admin.');return array_merge($a,pkl_fixed_identity());
}
function pkl_subjects(): array {
    return ['Bahasa Indonesia','English For Workplace','Matematika','Menerapkan Soft Skills Yang Dibutuhkan Dalam Dunia Kerja (Tempat PKL)','Menerapkan Norma, POS dan K3LH Yang Ada Pada Dunia Kerja (Tempat PKL)','Menerapkan Kompetensi Teknis Yang Sudah Dipelajari Di Sekolah dan/atau Baru Dipelajari Pada Dunia Kerja (Tempat PKL)','Memahami Alur Bisnis Dunia Kerja Tempat PKL dan Wawasan Wirausaha'];
}
function pkl_blank(): array {
    return ['tempat_pkl'=>'','tanggal_mulai'=>null,'tanggal_selesai'=>null,'pembimbing_industri'=>'','pembimbing_sekolah'=>'','sakit'=>0,'izin'=>0,'alfa'=>0,'catatan'=>'','nilai'=>array_map(static fn($name)=>['nama_mapel'=>$name,'guru_id'=>null,'nama_guru'=>'','iktp'=>75,'nilai'=>null,'deskripsi'=>''],pkl_subjects()),'ekstra'=>array_map(static fn($name)=>['nama_kegiatan'=>$name,'grade'=>''],rapor_ekstra_names([]))];
}
function pkl_log(PDO $db,int $assignment,int $user,string $action,?array $before,?array $after,?int $report=null): void {
    $db->prepare('INSERT INTO rapor_pkl_log(penugasan_id,rapor_id,user_id,aksi,sebelum,sesudah) VALUES(?,?,?,?,?,?)')->execute([$assignment,$report,$user,$action,$before===null?null:json_encode($before,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$after===null?null:json_encode($after,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
}
function pkl_load(PDO $db,int $assignment,int $sid): ?array {
    $q=$db->prepare('SELECT * FROM rapor_pkl WHERE penugasan_id=? AND siswa_id=?');$q->execute([$assignment,$sid]);$r=$q->fetch();if(!$r)return null;$r['payload']=json_decode($r['data'],true,32,JSON_THROW_ON_ERROR);return $r;
}
function pkl_complete(array $r): bool {
    return pkl_missing($r)===[];
}
function pkl_admin_save(PDO $db,int $user,array $input): int {
    if((int)pkl_actor($db,$user)['role_id']!==1)throw new PklAccessDenied('Hanya admin yang dapat mengatur penugasan PKL.');
    $id=pkl_id($input['penugasan_id']??0,true);$version=pkl_id($input['versi']??0,true);$action=pkl_text($input,'action',20,true);
    $db->beginTransaction();try{
        if(in_array($action,['lock','unlock'],true)){
            $a=pkl_assignment($db,$id,$user,false,true);if((int)$a['versi']!==$version)throw new RuntimeException('Pengaturan berubah. Muat ulang halaman.');
            if($action==='lock'){
                if(!$a['aktif']||!$a['tanggal_terbit'])throw new RuntimeException('Aktifkan penugasan dan isi tanggal penerbitan dahulu.');
                $q=$db->prepare('SELECT id FROM siswa WHERE kelas_id=?');$q->execute([$a['kelas_id']]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);if(!$ids)throw new RuntimeException('Kelas belum memiliki siswa.');
                foreach($ids as $sid){$r=pkl_load($db,$id,(int)$sid);if($r)$r['payload']=pkl_apply_fixed_teachers($r['payload'],$a);if(!$r||!pkl_complete($r))throw new RuntimeException('Lengkapi data PKL, tujuh nilai, nama guru dan deskripsi seluruh siswa sebelum mengunci.');}
            }
            if($action==='lock'&&!pkl_has_review($db,$a))throw new RuntimeException('Admin perlu memeriksa pratinjau satu kelas terbaru sebelum mengunci rapor PKL.');
            $db->prepare('UPDATE rapor_pkl_penugasan SET terkunci=?,versi=versi+1,updated_by=? WHERE id=?')->execute([$action==='lock'?1:0,$user,$id]);pkl_log($db,$id,$user,$action,$a,pkl_assignment($db,$id,$user));$db->commit();return $id;
        }
        if($action!=='assignment')throw new RuntimeException('Aksi tidak valid.');
        $kelas=pkl_id($input['kelas_id']??null);$q=$db->prepare('SELECT * FROM kelas WHERE id=? FOR UPDATE');$q->execute([$kelas]);$k=$q->fetch();if(!$k||!pkl_is_eleven($k))throw new RuntimeException('Rapor PKL hanya tersedia untuk kelas 11.');
        $year=pkl_text($input,'tahun_ajaran',10,true);if(!preg_match('/^(\d{4})\/(\d{4})$/D',$year,$m)||(int)$m[2]!==(int)$m[1]+1)throw new RuntimeException('Tahun ajaran harus berurutan, contoh 2026/2027.');
        $semester=pkl_text($input,'semester',10,true);if(!in_array($semester,['Ganjil','Genap'],true))throw new RuntimeException('Semester tidak valid.');
        $q=$db->prepare('SELECT * FROM rapor_pkl_penugasan WHERE kelas_id=? AND tahun_ajaran=? AND semester=? FOR UPDATE');$q->execute([$kelas,$year,$semester]);$old=$q->fetch()?:null;
        if(($old&&(int)$old['id']!==$id)||(!$old&&$id)||($old?(int)$old['versi']:0)!==$version)throw new RuntimeException('Penugasan telah berubah atau konteks berbeda. Muat ulang halaman.');
        if(!empty($old['terkunci']))throw new RuntimeException('Buka kunci PKL sebelum mengubah pengaturan.');
        $wali=pkl_id($input['wali_guru_id']??null);$q=$db->prepare('SELECT g.id FROM guru g JOIN users u ON u.id=g.user_id WHERE g.id=? AND u.role_id=2 AND u.is_active=1');$q->execute([$wali]);if(!$q->fetchColumn())throw new RuntimeException('Pilih akun wali kelas yang aktif.');
        $classConcentration=school_jurusan_name((string)$k['jurusan']);$choice=school_jurusan_name(pkl_text($input,'konsentrasi',150));if($choice==='')$choice=$classConcentration;
        if($choice===''||(!in_array($choice,school_jurusan(),true)&&$choice!==school_jurusan_name($old['konsentrasi']??'')&&$choice!==$classConcentration))throw new RuntimeException('Pilih konsentrasi keahlian dari master jurusan.');
        $fixed=pkl_fixed_identity();
        $values=[$wali,$choice,$fixed['nama_kepala_sekolah'],$fixed['tempat_terbit'],pkl_date(pkl_text($input,'tanggal_terbit',10)),($input['aktif']??'')==='1'?1:0,$user];
        if($old){$db->prepare('UPDATE rapor_pkl_penugasan SET wali_guru_id=?,konsentrasi=?,nama_kepala_sekolah=?,tempat_terbit=?,tanggal_terbit=?,aktif=?,updated_by=?,versi=versi+1 WHERE id=?')->execute([...$values,$id]);}
        else{$db->prepare('INSERT INTO rapor_pkl_penugasan(wali_guru_id,konsentrasi,nama_kepala_sekolah,tempat_terbit,tanggal_terbit,aktif,updated_by,kelas_id,tahun_ajaran,semester) VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([...$values,$kelas,$year,$semester]);$id=(int)$db->lastInsertId();}
        pkl_log($db,$id,$user,'assignment',$old,pkl_assignment($db,$id,$user));$db->commit();return $id;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function pkl_number(mixed $v): ?float {
    if($v==='')return null;if(!is_string($v)||!is_numeric($v)||!is_finite((float)$v)||(float)$v<0||(float)$v>100)throw new RuntimeException('Nilai dan KKTP harus 0 sampai 100, atau kosong.');return round((float)$v,2);
}
function pkl_payload(PDO $db,array $input,?array $assignment=null): array {
    $d=pkl_blank();$d['tempat_pkl']=pkl_text($input,'tempat_pkl',120);$d['pembimbing_industri']=pkl_text($input,'pembimbing_industri',100);$d['pembimbing_sekolah']=pkl_text($input,'pembimbing_sekolah',100);$d['catatan']=pkl_text($input,'catatan',500);
    foreach(['tanggal_mulai','tanggal_selesai'] as $k)$d[$k]=pkl_date(pkl_text($input,$k,10));
    if($d['tanggal_mulai']&&$d['tanggal_selesai']&&$d['tanggal_mulai']>$d['tanggal_selesai'])throw new RuntimeException('Tanggal selesai PKL tidak boleh sebelum tanggal mulai.');
    foreach(['sakit','izin','alfa'] as $k){$v=$input[$k]??'0';if(!is_scalar($v)||!ctype_digit((string)$v)||(int)$v>366)throw new RuntimeException('Ketidakhadiran harus 0 sampai 366 hari.');$d[$k]=(int)$v;}
    $grades=$input['nilai']??null;$extras=$input['ekstra']??null;if(!is_array($grades)||count($grades)!==7||!is_array($extras)||count($extras)!==count($d['ekstra']))throw new RuntimeException('Form rapor tidak lengkap. Muat ulang halaman.');
    $q=$db->query('SELECT id,nama_lengkap FROM guru');$teacherRows=$q->fetchAll();$teachers=array_column($teacherRows,'nama_lengkap','id');$fixed=$assignment!==null&&pkl_fixed_teachers($assignment)!==null;
    foreach($d['nilai'] as $i=>&$v){$r=$grades[$i]??null;if(!is_array($r))throw new RuntimeException('Baris penilaian tidak valid.');$tid=$fixed?0:pkl_id($r['guru_id']??0,true);if($tid&&!isset($teachers[$tid]))throw new RuntimeException('Guru mata pelajaran tidak ditemukan.');$v['guru_id']=$tid?:null;$v['nama_guru']=$tid?$teachers[$tid]:'';$v['nilai']=pkl_number($r['nilai']??null);$v['iktp']=75;$v['deskripsi']=pkl_text($r,'deskripsi',300);}unset($v);
    foreach($d['ekstra'] as $i=>&$v){$g=$extras[$i]??null;if(!is_string($g)||!in_array($g,['','A','B','C','D'],true))throw new RuntimeException('Nilai ekstrakurikuler harus A, B, C, D, atau kosong.');$v['grade']=$g;}unset($v);return $fixed?pkl_apply_fixed_teachers($d,$assignment,$teacherRows):$d;
}
function pkl_save(PDO $db,int $user,array $input): int {
    $assignment=pkl_id($input['penugasan_id']??null);$sid=pkl_id($input['siswa_id']??null);$version=pkl_id($input['versi']??0,true);
    $db->beginTransaction();try{
        $a=pkl_assignment($db,$assignment,$user,true,true);
        // Administration fields cannot be forged through the teacher form.
        foreach(['tanggal_terbit','wali_guru_id','nama_kepala_sekolah','konsentrasi','tempat_terbit','aktif','terkunci'] as $k)if(array_key_exists($k,$input))throw new RuntimeException('Data penugasan dan penerbitan hanya dapat diubah melalui pengaturan admin.');
        $q=$db->prepare('SELECT s.*,k.nama_kelas FROM siswa s JOIN kelas k ON k.id=s.kelas_id WHERE s.id=? AND s.kelas_id=? FOR UPDATE');$q->execute([$sid,$a['kelas_id']]);$s=$q->fetch();if(!$s)throw new PklAccessDenied('Siswa bukan anggota kelas PKL ini.');
        $old=pkl_load($db,$assignment,$sid);if(($old?(int)$old['versi']:0)!==$version)throw new RuntimeException('Rapor telah diubah. Muat ulang sebelum menyimpan.');
        $d=pkl_payload($db,$input,$a);$id=pkl_store($db,$user,$a,$s,$old,$d);$db->commit();return $id;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function pkl_prepare(PDO $db,int $user,int $assignment): int {
    $db->beginTransaction();try{
        $a=pkl_assignment($db,$assignment,$user,true,true);$q=$db->prepare('SELECT id,nama_lengkap,nis,nisn FROM siswa WHERE kelas_id=? ORDER BY id');$q->execute([$a['kelas_id']]);$count=0;
        foreach($q->fetchAll() as $s){if(pkl_load($db,$assignment,(int)$s['id']))continue;$db->prepare('INSERT INTO rapor_pkl(penugasan_id,siswa_id,nama_siswa,nis,nisn,nama_kelas,data,updated_by) VALUES(?,?,?,?,?,?,?,?)')->execute([$assignment,$s['id'],$s['nama_lengkap'],$s['nis']??'',$s['nisn']??'',$a['nama_kelas'],json_encode(pkl_blank(),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$user]);$count++;}
        pkl_log($db,$assignment,$user,'prepare',null,['dibuat'=>$count]);$db->commit();return $count;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
