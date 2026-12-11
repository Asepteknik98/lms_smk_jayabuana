<?php
// PKL-only readiness, shared-data previews and administrator review.
function pkl_missing(?array $report): array {
    if(!$report)return ['Draf belum dibuat'];$d=$report['payload'];$missing=[];
    if(count($d['nilai'])!==7)$missing[]='Tujuh baris penilaian belum lengkap';
    foreach($d['nilai'] as $i=>$row){$prefix='Baris '.($i+1).': ';if($row['nilai']===null)$missing[]=$prefix.'nilai';if($row['nama_guru']==='')$missing[]=$prefix.'guru';if($row['deskripsi']==='')$missing[]=$prefix.'deskripsi';}
    return $missing;
}
function pkl_class_state(PDO $db,array $a,?array $documents=null): array {
    $q=$db->prepare('SELECT id,nama_lengkap,nis FROM siswa WHERE kelas_id=? ORDER BY id');$q->execute([$a['kelas_id']]);$students=$q->fetchAll();
    if($documents===null){$q=$db->prepare('SELECT * FROM rapor_pkl WHERE penugasan_id=? ORDER BY id');$q->execute([$a['id']]);$documents=$q->fetchAll();foreach($documents as &$r)$r['payload']=json_decode($r['data'],true,32,JSON_THROW_ON_ERROR);unset($r);}
    $byStudent=[];$versions=[];foreach($documents as $r){$r['payload']=pkl_apply_fixed_teachers($r['payload'],$a);$byStudent[(int)$r['siswa_id']]=$r;$versions[(int)$r['id']]=[(int)$r['siswa_id'],(int)$r['versi'],hash('sha256',$r['data'])];}ksort($versions);if(($fixedRoster=pkl_fixed_teachers($a))!==null)$versions['fixed_pengampu']=$fixedRoster;
    $complete=0;$saved=0;$missing=[];foreach($students as $s){$r=$byStudent[(int)$s['id']]??null;if($r)$saved++;$issues=pkl_missing($r);$missing[(int)$s['id']]=$issues;if(!$issues)$complete++;}
    $total=count($students);$fingerprint=hash('sha256',json_encode([(int)$a['id'],(int)$a['versi'],$a['tanggal_terbit'],$a['konsentrasi'],$a['nama_kepala_sekolah'],$a['tempat_terbit'],$a['nama_wali_kelas'],$students,$versions],JSON_THROW_ON_ERROR));
    return ['total'=>$total,'saved'=>$saved,'complete'=>$complete,'missing'=>$missing,'ready'=>$total>0&&$complete===$total&&$a['aktif']&&!empty($a['tanggal_terbit']),'fingerprint'=>$fingerprint];
}
function pkl_has_review(PDO $db,array $a,?array $state=null): bool {
    $state??=pkl_class_state($db,$a);$q=$db->prepare("SELECT sesudah FROM rapor_pkl_log WHERE penugasan_id=? AND aksi='review' ORDER BY id DESC LIMIT 1");$q->execute([$a['id']]);$json=$q->fetchColumn();if(!$json)return false;$review=json_decode($json,true,8,JSON_THROW_ON_ERROR);return is_string($review['fingerprint']??null)&&hash_equals($state['fingerprint'],$review['fingerprint']);
}
function pkl_review_confirm(PDO $db,int $user,int $id,string $expected): void {
    if((int)pkl_actor($db,$user)['role_id']!==1)throw new PklAccessDenied('Hanya admin yang dapat memeriksa penerbitan PKL.');
    $db->beginTransaction();try{
        $a=pkl_assignment($db,$id,$user,true,true);$state=pkl_class_state($db,$a);
        if(!$state['ready'])throw new RuntimeException('Lengkapi seluruh rapor dan tanggal penerbitan sebelum menyelesaikan pemeriksaan.');
        if(!hash_equals($state['fingerprint'],$expected))throw new RuntimeException('Data berubah sejak pratinjau dibuka. Periksa ulang pratinjau terbaru.');
        pkl_log($db,$id,$user,'review',null,['fingerprint'=>$state['fingerprint'],'jumlah_siswa'=>$state['total']]);$db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function pkl_store(PDO $db,int $user,array $a,array $s,?array $old,array $data,string $action='save'): int {
    if(!$db->inTransaction())throw new LogicException('Penyimpanan PKL membutuhkan transaksi.');
    if(pkl_fixed_teachers($a)!==null)$data=pkl_apply_fixed_teachers($data,$a,$db->query('SELECT id,nama_lengkap FROM guru')->fetchAll());
    $args=[$s['nama_lengkap'],$s['nis']??'',$s['nisn']??'',$a['nama_kelas'],json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$user];
    if($old){$id=(int)$old['id'];$db->prepare('UPDATE rapor_pkl SET nama_siswa=?,nis=?,nisn=?,nama_kelas=?,data=?,updated_by=?,versi=versi+1 WHERE id=?')->execute([...$args,$id]);}
    else{$db->prepare('INSERT INTO rapor_pkl(nama_siswa,nis,nisn,nama_kelas,data,updated_by,penugasan_id,siswa_id) VALUES(?,?,?,?,?,?,?,?)')->execute([...$args,$a['id'],$s['id']]);$id=(int)$db->lastInsertId();}
    pkl_log($db,(int)$a['id'],$user,$action,$old,pkl_load($db,(int)$a['id'],(int)$s['id']),$id);return $id;
}
function pkl_bulk_fields(): array {
    $fields=['tempat_pkl'=>['label'=>'Tempat PKL','type'=>'text','max'=>120],'tanggal_mulai'=>['label'=>'Tanggal mulai PKL','type'=>'date'],'tanggal_selesai'=>['label'=>'Tanggal selesai PKL','type'=>'date'],'pembimbing_industri'=>['label'=>'Pembimbing dunia kerja','type'=>'text','max'=>100],'pembimbing_sekolah'=>['label'=>'Pembimbing sekolah','type'=>'text','max'=>100]];
    foreach(pkl_subjects() as $i=>$subject){$fields['guru_'.$i]=['label'=>'Guru baris '.($i+1),'type'=>'teacher','index'=>$i];$fields['iktp_'.$i]=['label'=>'KKTP baris '.($i+1),'type'=>'number','index'=>$i];}return $fields;
}
function pkl_bulk_plan(PDO $db,int $user,array $input): array {
    $id=pkl_id($input['penugasan_id']??null);$ids=$input['students']??null;$apply=$input['apply']??null;$common=$input['common']??null;$mode=$input['mode']??'empty';
    if(!is_array($ids)||!$ids||count($ids)>500||!is_array($apply)||!$apply||!is_array($common)||!in_array($mode,['empty','replace'],true))throw new RuntimeException('Pilih siswa, kolom data bersama, dan cara penerapannya.');
    $ids=array_unique(array_map('pkl_id',$ids));sort($ids);$definitions=pkl_bulk_fields();$changes=[];
    $teachers=array_column($db->query('SELECT id,nama_lengkap FROM guru')->fetchAll(),'nama_lengkap','id');
    foreach($apply as $key=>$enabled){if(!isset($definitions[$key])||$enabled!=='1')throw new RuntimeException('Kolom bersama tidak valid. Nilai dan deskripsi tidak dapat disalin melalui form ini.');$f=$definitions[$key];$raw=$common[$key]??null;
        if(!is_string($raw)||trim($raw)==='')throw new RuntimeException('Isi '.$f['label'].' yang dipilih.');
        if($f['type']==='teacher'){$v=pkl_id($raw);if(!isset($teachers[$v]))throw new RuntimeException('Guru tidak ditemukan.');$f['value']=$v;$f['name']=$teachers[$v];}
        elseif($f['type']==='number'){if(pkl_number($raw)!==75.0)throw new RuntimeException('KKTP otomatis 75 dan tidak perlu diubah.');$f['value']=75;}
        elseif($f['type']==='date')$f['value']=pkl_date(trim($raw));
        else $f['value']=pkl_text($common,$key,$f['max'],true);
        $changes[$key]=$f;
    }
    $db->beginTransaction();try{
        $a=pkl_assignment($db,$id,$user,true,true);if(pkl_fixed_teachers($a)!==null)foreach($changes as $change)if($change['type']==='teacher')throw new RuntimeException('Guru pengampu PKL sudah ditentukan otomatis sesuai kelas.');$targets=[];
        $q=$db->prepare('SELECT * FROM siswa WHERE id=? AND kelas_id=? FOR UPDATE');
        foreach($ids as $sid){$q->execute([$sid,$a['kelas_id']]);$s=$q->fetch();if(!$s)throw new PklAccessDenied('Ada siswa yang bukan anggota kelas PKL ini.');$old=pkl_load($db,$id,$sid);$d=$old['payload']??pkl_blank();$diff=[];
            foreach($changes as $key=>$f){$type=$f['type'];$previous=$type==='teacher'?($d['nilai'][$f['index']]['guru_id']??null):($type==='number'?$d['nilai'][$f['index']]['iktp']:$d[$key]);
                if($mode==='empty'&&$previous!==null&&$previous!==''&& !($type==='teacher'&&$previous===0))continue;
                if($type==='number'?($previous!==null&&(float)$previous===(float)$f['value']):$previous===$f['value'])continue;
                $before=$type==='teacher'?($d['nilai'][$f['index']]['nama_guru']??''):$previous;
                if($type==='teacher'){$d['nilai'][$f['index']]['guru_id']=$f['value'];$d['nilai'][$f['index']]['nama_guru']=$f['name'];}
                elseif($type==='number')$d['nilai'][$f['index']]['iktp']=$f['value'];else $d[$key]=$f['value'];
                $diff[]=['label'=>$f['label'],'before'=>$before,'after'=>$type==='teacher'?$f['name']:$f['value']];
            }
            if($d['tanggal_mulai']&&$d['tanggal_selesai']&&$d['tanggal_mulai']>$d['tanggal_selesai'])throw new RuntimeException('Tanggal bersama tidak cocok dengan tanggal PKL siswa '.$s['nama_lengkap'].'. Tidak ada data disimpan.');
            if($diff)$targets[$sid]=['version'=>$old?(int)$old['versi']:0,'name'=>$s['nama_lengkap'],'payload'=>$d,'changes'=>$diff];
        }
        if(!$targets)throw new RuntimeException('Tidak ada perubahan yang diperlukan. Isian terpilih sudah terisi atau nilainya sama.');
        $db->commit();return ['user'=>$user,'assignment'=>$id,'assignment_version'=>(int)$a['versi'],'mode'=>$mode,'targets'=>$targets];
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function pkl_bulk_commit(PDO $db,int $user,array $plan): int {
    if(($plan['user']??null)!==$user||empty($plan['targets']))throw new PklAccessDenied('Pratinjau tidak sesuai akun Anda.');
    $db->beginTransaction();try{
        $a=pkl_assignment($db,(int)$plan['assignment'],$user,true,true);if((int)$a['versi']!==$plan['assignment_version'])throw new RuntimeException('Penugasan berubah. Buat pratinjau ulang.');
        $q=$db->prepare('SELECT * FROM siswa WHERE id=? AND kelas_id=? FOR UPDATE');$ready=[];
        foreach($plan['targets'] as $sid=>$target){$q->execute([$sid,$a['kelas_id']]);$s=$q->fetch();if(!$s)throw new PklAccessDenied('Siswa telah berpindah kelas. Buat pratinjau ulang.');$old=pkl_load($db,(int)$a['id'],(int)$sid);
            if(($old?(int)$old['versi']:0)!==$target['version'])throw new RuntimeException('Rapor siswa berubah sejak pratinjau. Tidak ada perubahan diterapkan; buat pratinjau ulang.');$ready[]=['student'=>$s,'old'=>$old,'target'=>$target];
        }
        foreach($ready as $r)pkl_store($db,$user,$a,$r['student'],$r['old'],$r['target']['payload'],'bulk');$db->commit();return count($ready);
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
