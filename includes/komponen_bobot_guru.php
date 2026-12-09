<?php
/** Synchronize only the edited component; preserve every other component and student score. */
function kbg_save(PDO $db,int $guru,int $source,string $action,int $component,string $name,float $weight,?array &$skipped=null): int {
    $skipped=[];
    $allowed=['Ulangan Harian','Tugas Harian','Kehadiran','UTS','UAS','Ujian Praktik'];
    if(!in_array($action,['add','update'],true)||!in_array($name,$allowed,true)||!is_finite($weight)||$weight<=0||$weight>100)throw new RuntimeException('Nama dan bobot komponen tidak valid.');
    $db->beginTransaction();try{
        $q=$db->prepare('SELECT tahun_ajaran,semester FROM pengajaran WHERE id=? AND guru_id=?');$q->execute([$source,$guru]);$period=$q->fetch();if(!$period)throw new RuntimeException('Pengajaran bukan milik Anda.');
        $q=$db->prepare('SELECT id FROM pengajaran WHERE guru_id=? AND tahun_ajaran=? AND semester=? ORDER BY id FOR UPDATE');$q->execute([$guru,$period['tahun_ajaran'],$period['semester']]);$ids=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
        $q=$db->prepare('SELECT * FROM komponen_penilaian WHERE pengajaran_id=? ORDER BY id FOR UPDATE');$sets=[];
        foreach($ids as $id){$q->execute([$id]);$sets[$id]=$q->fetchAll();}
        $rows=$sets[$source]??null;if($rows===null)throw new RuntimeException('Penugasan guru berubah. Muat ulang halaman.');$found=false;$weights=[];
        foreach($rows as $r){if(isset($weights[$r['nama_komponen']]))throw new RuntimeException('Nama komponen berulang. Periksa susunan komponen.');
            if($action==='update'&&(int)$r['id']===$component){if($r['nama_komponen']!==$name)throw new RuntimeException('Nama komponen tidak sesuai. Muat ulang halaman.');$found=true;$r['bobot']=$weight;}
            $weights[$r['nama_komponen']]=(float)$r['bobot'];
        }
        if($action==='update'&&!$found)throw new RuntimeException('Komponen tidak ditemukan.');
        if($action==='add'){if(isset($weights[$name]))throw new RuntimeException('Komponen '.$name.' sudah ditambahkan.');$weights[$name]=$weight;}
        // Reject invalid edits in the selected class before considering synchronization.
        if(array_sum($weights)>100.0001)throw new RuntimeException('Total bobot kelas yang sedang dibuka tidak boleh melebihi 100%. Kurangi bobot komponen lain terlebih dahulu, lalu simpan kembali.');
        $plans=[];$pendingSkipped=[];
        foreach($sets as $id=>$existing){$matches=[];$total=0;$order=0;
            foreach($existing as $r){$total+=(float)$r['bobot'];$order=max($order,(int)$r['urutan']);if($r['nama_komponen']===$name)$matches[]=$r;}
            if(count($matches)>1){$pendingSkipped[$id]='nama komponen '.$name.' berulang';continue;}
            if($action==='update'&&!$matches){$pendingSkipped[$id]='komponen '.$name.' belum tersedia';continue;}
            $newTotal=$total-($matches?(float)$matches[0]['bobot']:0)+$weight;
            if($newTotal>100.0001){$pendingSkipped[$id]='total bobot akan melebihi 100%';continue;}
            $plans[$id]=['id'=>$matches?(int)$matches[0]['id']:null,'order'=>$order+1];
        }
        if(!isset($plans[$source]))throw new RuntimeException('Komponen kelas yang sedang dibuka belum dapat disimpan. Periksa total bobot dan nama komponennya.');
        $update=$db->prepare('UPDATE komponen_penilaian SET bobot=? WHERE id=? AND pengajaran_id=?');$insert=$db->prepare('INSERT INTO komponen_penilaian(pengajaran_id,nama_komponen,bobot,urutan) VALUES(?,?,?,?)');
        foreach($plans as $id=>$plan){if($plan['id']!==null)$update->execute([$weight,$plan['id'],$id]);else $insert->execute([$id,$name,$weight,$plan['order']]);}
        $db->commit();$skipped=$pendingSkipped;return count($plans);
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
