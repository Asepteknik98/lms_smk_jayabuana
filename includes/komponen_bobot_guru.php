<?php
/** Synchronize weights within one teacher/year/semester, preserving component IDs and scores. */
function kbg_save(PDO $db,int $guru,int $source,string $action,int $component,string $name,float $weight): int {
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
        $plans=[];
        foreach($sets as $id=>$existing){$byName=[];$total=0;$order=0;foreach($existing as $r){if(isset($byName[$r['nama_komponen']]))throw new RuntimeException('Komponen berulang pada pengajaran #'.$id.'. Tidak ada perubahan disimpan.');$byName[$r['nama_komponen']]=$r;$order=max($order,(int)$r['urutan']);$total+=$weights[$r['nama_komponen']]??(float)$r['bobot'];}
            foreach($weights as $label=>$value)if(!isset($byName[$label]))$total+=$value;
            if($total>100.0001)throw new RuntimeException('Total bobot pada pengajaran #'.$id.' melebihi 100% karena susunan komponen berbeda. Sesuaikan komponen terlebih dahulu; tidak ada perubahan disimpan.');
            $plans[$id]=[$byName,$order];
        }
        $update=$db->prepare('UPDATE komponen_penilaian SET bobot=? WHERE id=? AND pengajaran_id=?');$insert=$db->prepare('INSERT INTO komponen_penilaian(pengajaran_id,nama_komponen,bobot,urutan) VALUES(?,?,?,?)');
        foreach($plans as $id=>[$byName,$order])foreach($weights as $label=>$value){if(isset($byName[$label]))$update->execute([$value,$byName[$label]['id'],$id]);else $insert->execute([$id,$label,$value,++$order]);}
        $db->commit();return count($ids);
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
