const {test}=require('node:test');
const assert=require('node:assert/strict');
const {spawnSync}=require('node:child_process');

test('Report preview prints only ranks 1–10, including tied tenth ranks and changes after scores',()=>{
    const php=String.raw`<?php
require 'includes/rapor_ranking.php';require 'includes/rapor_print_view.php';
function ck($v,$m){if(!$v)throw new RuntimeException($m);}
$reports=[];
for($id=1;$id<=12;$id++){
 $score=$id<=9?101-$id:($id<=11?80:79);
 $reports[]=['id'=>$id,'siswa_id'=>$id,'nama_siswa'=>'Siswa '.$id,'nis'=>'001','nisn'=>'0001','nama_kelas'=>'X A','jurusan'=>'TKJ','tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UTS','sakit'=>0,'izin'=>0,'alfa'=>0,'catatan_wali_kelas'=>'','nama_kepala_sekolah'=>'Kepala Sekolah','nama_wali_kelas'=>'Wali Kelas','tempat_terbit'=>'Kabupaten Tangerang','tanggal_terbit'=>null,'ekstra'=>[],'mapel'=>[['nama_mapel'=>'PJOK','nama_guru'=>'Guru','kelompok'=>'Umum','nilai_akhir'=>$score,'deskripsi'=>'Capaian','saran'=>'Saran']]];
}
function preview($report,$ranking){$report['peringkat']=rapor_ranking_for_report($ranking,$report['id']);ob_start();rapor_print_render($report);return ob_get_clean();}
$ranking=rapor_ranking_calculate($reports,[]);
foreach($reports as $report){
 $html=preview($report,$ranking);$rank=rapor_ranking_for_report($ranking,$report['id'])['peringkat'];
 ck(substr_count($html,'class="ranking-total"')===1,'Every report has one rank row');if($rank>10)ck(str_contains($html,'class="ranking-value">-</td><td></td></tr>'),'Outside top ten shows dash');
 if($rank<=10)ck(str_contains($html,'class="ranking-value">'.$rank.'</td><td>dari 12 siswa'),'Correct automatic rank');
}
ck(rapor_ranking_for_report($ranking,10)['peringkat']===10&&rapor_ranking_for_report($ranking,11)['peringkat']===10,'Both tied tenth students included');
$reports[11]['mapel'][0]['nilai_akhir']=100;
$updated=rapor_ranking_calculate($reports,[]);
ck(rapor_ranking_for_report($updated,12)['peringkat']===1,'Score update moves student into first place');
ck(str_contains(preview($reports[11],$updated),'class="ranking-value">1</td><td>dari 12 siswa'),'Reopened preview shows new first rank');
ck(str_contains(preview($reports[9],$updated),'class="ranking-value">-</td><td></td></tr>'),'Student leaving top ten shows dash');
$reports[0]['mapel'][0]['nilai_akhir']=null;
$incomplete=rapor_ranking_calculate($reports,[]);
ck(str_contains(preview($reports[0],$incomplete),'class="ranking-value">-</td><td></td></tr>'),'Incomplete scores show dash');unset($reports[0]['peringkat']);ob_start();rapor_print_render($reports[0]);$noRank=ob_get_clean();ck(str_contains($noRank,'class="ranking-value">-</td><td></td></tr>'),'Missing rank metadata shows dash');ck(strpos($noRank,'Rata-rata')<strpos($noRank,'class="ranking-total"'),'Rank is below average');
echo 'PASS';
?>`;
    const result=spawnSync(process.env.PHP_BINARY||'C:/xampp/php/php.exe',[],{input:php,encoding:'utf8'});
    assert.equal(result.status,0,result.stderr+result.stdout);
    assert.equal(result.stdout,'PASS');
});
