<?php
require_once __DIR__.'/rapor_batch.php';

function rapor_autosave(PDO $db,array $data,int $user): array {
    $kind=rapor_text($data,'autosave_kind',12);
    if(!in_array($kind,['prepare','attendance','extras','single','notes'],true))throw new RuntimeException('Jenis penyimpanan tidak valid.');
    $kelas=rapor_id($data['kelas_id']??0,'kelas');$tahun=rapor_text($data,'tahun_ajaran',10);$semester=rapor_text($data,'semester',10);$jenis=rapor_text($data,'jenis',3);
    rapor_assignment_assert($db,$kelas,$tahun,$semester,$jenis);
    $request=rapor_text($data,'request_id',64);if(!preg_match('/^[a-zA-Z0-9_-]{16,64}$/D',$request))throw new RuntimeException('Identitas simpan otomatis tidak valid.');
    $hash=hash('sha256',serialize($data));$key=$user.':'.$request;
    $receipts=$_SESSION['rapor_autosave_receipts']??[];
    if(isset($receipts[$key])){if(!hash_equals($receipts[$key]['hash'],$hash))throw new RuntimeException('Identitas permintaan sudah digunakan.');return $receipts[$key]['response'];}
    $db->beginTransaction();
    try{
        $reports=[];$result=[];$noteVersion=null;
        if($kind==='notes'){
            rcn_save($db,$data,$user,rapor_text($data,'version',64));
            $noteVersion=rcn_version(rcn_load($db,$kelas,$tahun,$semester,rapor_id($data['siswa_id']??0,'siswa')));
        }elseif($kind==='single'){
            if(($data['form_complete']??'')!=='1')throw new RuntimeException('Formulir belum lengkap. Muat ulang halaman.');
            $id=rapor_save($db,$data,$user);$reports[]=rapor_load($db,$id);
        }else{
            $data['batch_action']=$kind;
            if($kind==='prepare')$data['sync_mapel']='1';
            $result=rapor_batch($db,$data,$user);
            $q=$db->prepare('SELECT id FROM rapor WHERE kelas_id=? AND tahun_ajaran=? AND semester=? AND jenis=?');$q->execute([$kelas,$tahun,$semester,$jenis]);
            foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id)$reports[]=rapor_load($db,(int)$id);
        }
        $snapshots=[];
        foreach($reports as $r){$grades=[];foreach($r['ekstra'] as $extra)$grades[rapor_ekstra_key($extra['nama_kegiatan'])]=$extra['grade']??'';
            $snapshots[]=['id'=>(int)$r['id'],'siswa_id'=>(int)$r['siswa_id'],'version'=>rapor_version($r),'mapel'=>array_map(static fn($m)=>['id'=>(int)$m['id'],'pengajaran_id'=>(int)$m['pengajaran_id']],$r['mapel']),'grades'=>$grades];
        }
        $response=['ok'=>true,'reports'=>$snapshots,'result'=>$result,'note_version'=>$noteVersion,'saved_at'=>date('H:i:s')];
        $db->commit();
        while(count($receipts)>=20)array_shift($receipts);
        $receipts[$key]=['hash'=>$hash,'response'=>$response];$_SESSION['rapor_autosave_receipts']=$receipts;
        return $response;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
