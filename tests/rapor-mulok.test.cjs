const {test}=require('node:test');
const assert=require('node:assert/strict');
const {spawnSync}=require('node:child_process');
const path=require('node:path');

test('Mulok for X, XI, XII follows live weighted grades, student and period without writes',()=>{
const php=String.raw`<?php
require 'config/database.php';require 'includes/rapor_mulok.php';require 'includes/rapor_print_view.php';require 'includes/rapor_ranking.php';
$db=Database::getInstance();
function ck($v,$m){if(!$v)throw new RuntimeException($m);}
foreach(['siswa','kelas','guru','mapel','pengajaran','komponen_penilaian','nilai_komponen','capaian_penilaian','ujian','nilai_ujian','sesi_ujian','jawaban_siswa','soal_ujian','tugas','pengumpulan_tugas','nilai_tugas_manual','rekap_tugas_status','sesi_absensi','detail_absensi','ujian_harian_pengaturan','ujian_harian_penerima','ujian_harian_berkas','ujian_harian_remedial','remedial_ujian','remedial_ujian_batal'] as $table){
    $ddl=$db->query("SHOW CREATE TABLE $table")->fetch(PDO::FETCH_NUM)[1];
    $ddl=preg_replace('/^\s*CONSTRAINT .*FOREIGN KEY[^\n]+\n/m','',$ddl);
    $ddl=preg_replace('/,\s*\)/',"\n)",$ddl);
    $db->exec(str_replace('CREATE TABLE','CREATE TEMPORARY TABLE',$ddl));
}
$db->exec("INSERT INTO guru(id,user_id,nama_lengkap) VALUES(1,1,'Guru Contoh')");
foreach([1=>['X','PJOK','Pencak Silat'],2=>['XI','MUATAN LOKAL','Membatik'],3=>['XII','Produk Kreatif dan Kewirausahaan','Rampak Bedug']] as $id=>[$level,$subject,$title]){
    $db->prepare('INSERT INTO kelas(id,nama_kelas,tingkat,jurusan) VALUES(?,?,?,?)')->execute([$id,$level.' A',$level,'TKJ']);
    $db->prepare('INSERT INTO siswa(id,user_id,kelas_id,nis,nisn,nama_lengkap) VALUES(?,?,?,?,?,?)')->execute([$id,$id,$id,'00'.$id,'000'.$id,'Contoh '.$level]);
    $db->prepare("INSERT INTO mapel(id,kode_mapel,nama_mapel,kelompok) VALUES(?,?,?,'Umum')")->execute([$id,'UJI'.$id,$subject]);
    $db->prepare("INSERT INTO pengajaran(id,guru_id,mapel_id,kelas_id,tahun_ajaran,semester,kkm) VALUES(?,1,?,?,'2026/2027','Ganjil',75)")->execute([$id,$id,$id]);
    foreach([1=>40,2=>60] as $part=>$weight){
        $cid=$id*10+$part;
        $db->prepare('INSERT INTO komponen_penilaian(id,pengajaran_id,nama_komponen,bobot,urutan) VALUES(?,?,?,?,?)')->execute([$cid,$id,$part===1?'UTS':'UAS',$weight,$part]);
        $db->prepare('INSERT INTO nilai_komponen(komponen_id,siswa_id,nilai) VALUES(?,?,?)')->execute([$cid,$id,$part===1?70:90]);
    }
    $r=['siswa_id'=>$id,'kelas_id'=>$id,'nama_siswa'=>'Contoh '.$level,'nama_kelas'=>$level.' A','tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UTS','jurusan'=>'TKJ','nis'=>'001','nisn'=>'0001','sakit'=>0,'izin'=>0,'alfa'=>0,'ekstra'=>[],'catatan_wali_kelas'=>'','nama_kepala_sekolah'=>'','nama_wali_kelas'=>'','tempat_terbit'=>'','tanggal_terbit'=>null];
    $m=rapor_mulok($db,$r);ck($m['nama_mapel']===$title&&(float)$m['nilai_akhir']===82.0,$level.' weighted source');
    $before=serialize($r);
    $db->prepare('UPDATE nilai_komponen SET nilai=100 WHERE komponen_id=? AND siswa_id=?')->execute([$id*10+1,$id]);
    ck((float)rapor_mulok($db,$r)['nilai_akhir']===94.0,$level.' automatic refresh');
    $rankReport=$r+['id'=>$id,'mapel'=>[['pengajaran_id'=>$id,'nama_mapel'=>$subject,'nilai_akhir'=>10]]];
    $ranked=rapor_ranking_calculate(rapor_ranking_enrich($db,[$rankReport]),[]);
    ck((float)$ranked['entries'][0]['total']===94.0,'Ranking uses live source rather than stale report score');
    $competitor=$rankReport;$competitor['id']=100+$id;$competitor['siswa_id']=100+$id;$competitor['nama_siswa']='Pembanding';$competitor['mapel']=[['nama_mapel'=>$subject,'nilai_akhir'=>90]];
    $db->prepare('UPDATE nilai_komponen SET nilai=70 WHERE komponen_id=? AND siswa_id=?')->execute([$id*10+1,$id]);
    $beforeChange=rapor_ranking_calculate(rapor_ranking_enrich($db,[$rankReport,$competitor]),[]);
    ck(rapor_ranking_for_report($beforeChange,$id)['peringkat']===2,'Lower live source ranks second');
    $db->prepare('UPDATE nilai_komponen SET nilai=100 WHERE komponen_id=? AND siswa_id=?')->execute([$id*10+1,$id]);
    $afterChange=rapor_ranking_calculate(rapor_ranking_enrich($db,[$rankReport,$competitor]),[]);
    ck(rapor_ranking_for_report($afterChange,$id)['peringkat']===1,'Source score update automatically changes class rank for each grade level');

    $r['mulok']=rapor_mulok($db,$r);$r['mapel']=[['nama_mapel'=>$subject,'nama_guru'=>'Guru Contoh','kelompok'=>'Umum','nilai_akhir'=>80,'deskripsi'=>'Capaian','saran'=>'Saran']];
    ob_start();rapor_print_render($r);$filled=ob_get_clean();
    ck($level==='XII'?!str_contains($filled,$title):(str_contains($filled,$title)&&str_contains($filled,'class="score">94</td>')),'Mulok visible for X/XI and hidden for XII');
    unset($r['mulok'],$r['mapel']);
    ck(serialize($r)===$before,'Report snapshot untouched');
    $other=$r;$other['jenis']='UAS';ck((float)rapor_mulok($db,$other)['nilai_akhir']===94.0,'UAS uses same final semester score');
    $other=$r;$other['semester']='Genap';ck(rapor_mulok($db,$other)['nilai_akhir']===null,'Semester isolation');
    $other=$r;$other['tahun_ajaran']='2025/2026';ck(rapor_mulok($db,$other)['nilai_akhir']===null,'Year isolation');
    $other=$r;$other['siswa_id']=999;ck(rapor_mulok($db,$other)['nilai_akhir']===null,'Student isolation');
    $db->prepare('UPDATE nilai_komponen SET nilai=0 WHERE siswa_id=?')->execute([$id]);
    ck((float)rapor_mulok($db,$r)['nilai_akhir']===0.0,'Zero is valid');
    $db->prepare('DELETE FROM nilai_komponen WHERE komponen_id=?')->execute([$id*10+1]);
    $r['mulok']=rapor_mulok($db,$r);ck($r['mulok']['nilai_akhir']===null,'Missing source is null');
    $r['mapel']=[['nama_mapel'=>$subject,'nama_guru'=>'Guru Contoh','kelompok'=>'Umum','nilai_akhir'=>80,'deskripsi'=>'Capaian','saran'=>'Saran']];
    ob_start();rapor_print_render($r);$html=ob_get_clean();
    ck($level==='XII'?(!str_contains($html,$title)&&!str_contains($html,'C. Muatan Lokal')):(str_contains($html,$title)&&str_contains($html,'C. Muatan Lokal')&&str_contains($html,'class="score">&mdash;')),'Missing Mulok marker for X/XI and hidden section for XII');
    ck(str_contains($html,'<th>RATA-RATA</th><td>80</td>'),'Mulok not double counted');
    $db->prepare('DELETE FROM pengajaran WHERE id=?')->execute([$id]);
    ck(rapor_mulok($db,$r)['nilai_akhir']===null,'Missing source subject');
}
echo 'PASS';
?>`;
const r=spawnSync(process.env.PHP_BINARY||'C:\\xampp\\php\\php.exe',[],{input:php,encoding:'utf8',cwd:path.resolve(__dirname,'..')});
assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'PASS');
});
