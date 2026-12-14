<?php
/** Read-only final-score adjustment; component scores and saved reports stay intact. */
function rna_completed(PDO $db,int $pid,?int $sid=null): array {
    try {
        $sql='SELECT DISTINCT m.siswa_id FROM pesan_remedial m
              JOIN pesan_remedial_tugas t ON t.pesan_id=m.id
              JOIN pengajaran p ON p.id=m.pengajaran_id AND p.guru_id=m.guru_id
              WHERE p.id=? AND m.tahun_ajaran=p.tahun_ajaran AND m.semester=p.semester
                AND t.dikumpulkan_pada IS NOT NULL AND t.dinilai_pada IS NOT NULL AND t.nilai IS NOT NULL';
        $args=[$pid];if($sid!==null){$sql.=' AND m.siswa_id=?';$args[]=$sid;}
        $q=$db->prepare($sql);$q->execute($args);
        return array_fill_keys(array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)),true);
    } catch(PDOException $e) {
        if(($e->errorInfo[1]??0)===1146)return [];
        throw $e;
    }
}
