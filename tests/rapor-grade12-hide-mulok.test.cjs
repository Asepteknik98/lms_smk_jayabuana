const {test}=require('node:test');const assert=require('node:assert/strict');const {spawnSync}=require('node:child_process');
test('Only regular grade 12 hides the Mulok section, preserving report data and other grades',()=>{
const php=String.raw`<?php require 'includes/rapor_print_view.php';
function ck($v,$m){if(!$v)throw new RuntimeException($m);}
foreach(['10 TKJ 1'=>10,'11 TKJ 1'=>11,'12 TSM 4'=>12,'XII TKJ 1'=>12] as $name=>$level){
$r=['nama_siswa'=>'Contoh','nis'=>'001','nisn'=>'0001','nama_kelas'=>$name,'jurusan'=>'TKJ','tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','jenis'=>'UAS','sakit'=>0,'izin'=>0,'alfa'=>0,'catatan_wali_kelas'=>'Catatan','nama_kepala_sekolah'=>'Kepala','nama_wali_kelas'=>'Wali','tempat_terbit'=>'Tangerang','tanggal_terbit'=>'2026-12-18','mapel'=>[],'ekstra'=>[],'peringkat'=>['peringkat'=>2,'peserta'=>30]];
$local=[10=>'Pencak Silat',11=>'Membatik',12=>'Rampak Bedug'][$level];
$r['mapel']=[['nama_mapel'=>'Matematika','kelompok'=>'Kejuruan','nama_guru'=>'Guru Matematika','nilai_akhir'=>89.73,'deskripsi'=>'Capaian','saran'=>''],['nama_mapel'=>$local,'kelompok'=>'Muatan Lokal (Mulok)','nama_guru'=>'Guru Mulok','nilai_akhir'=>88,'deskripsi'=>'Capaian lokal','saran'=>'']];
$r['mulok']=$r['mapel'][1]+['mulok_otomatis'=>true];$before=$r;
ob_start();rapor_print_render($r);$html=ob_get_clean();ck($r===$before,'Saved source data never mutated');
if($level===12){ck(!str_contains($html,'C. Muatan Lokal')&&!str_contains($html,'Rampak Bedug')&&!str_contains($html,'Guru Mulok'),'No local section or row in grade 12');}else{ck(str_contains($html,'C. Muatan Lokal')&&str_contains($html,$local)&&str_contains($html,'Guru Mulok'),'Grade 10 and 11 sections retained');}
ck(str_contains($html,'Matematika')&&str_contains($html,'>90</td>')&&str_contains($html,'class="ranking-value">2</td>'),'Other grades and rank retained');ck(substr_count($html,'class="sheet sheet-')===2,'Same two pages');
}echo 'OK';`;
const r=spawnSync('C:/xampp/php/php.exe',[],{input:php,encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'OK');
});
