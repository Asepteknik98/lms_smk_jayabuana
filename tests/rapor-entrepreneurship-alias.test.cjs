const {test}=require('node:test');const assert=require('node:assert/strict');const {spawnSync}=require('node:child_process');
test('Entrepreneurship spelling uses populated source once and preserves unrelated subjects',()=>{
const php=String.raw`<?php require 'includes/rapor_print_template.php';
function ck($v,$m){if(!$v)throw new RuntimeException($m);}
foreach([11,12] as $level){
$source=['pengajaran_id'=>12,'nama_mapel'=>'KREATIFITAS INOVASI DAN KEWIRAUSAHAAN','nama_guru'=>'HANNY HIDAYATI, S.M','nilai_akhir'=>null,'deskripsi'=>'Capaian sumber','kelompok'=>'Kejuruan'];
$mulok=['pengajaran_id'=>13,'nama_mapel'=>'MUATAN LOKAL','nama_guru'=>'DEDE SAFITRI, S.Pd','nilai_akhir'=>88,'deskripsi'=>'Capaian Mulok','kelompok'=>'Kejuruan'];
$blank=['nama_mapel'=>'Kreativitas, Inovasi & Kewirausahaan','nama_guru'=>'','nilai_akhir'=>null,'deskripsi'=>'','kelompok'=>'Kejuruan'];
foreach([[$source,$mulok],[$blank,$source,$mulok]] as $saved){$before=$saved;$rows=rapor_print_template_rows($saved,['nama_kelas'=>$level.' TKJ 1']);$matches=array_values(array_filter($rows,fn($r)=>$r['nama_mapel']==='Kreativitas, Inovasi & Kewirausahaan'));ck(count($matches)===1,'Exactly one entrepreneurship row');ck($matches[0]['pengajaran_id']===12&&$matches[0]['nama_guru']===$source['nama_guru']&&$matches[0]['deskripsi']===$source['deskripsi'],'Source remains linked');ck($saved===$before,'Input records untouched');ck(count(array_filter($rows,fn($r)=>$r['nama_mapel']==='MUATAN LOKAL'&&$r['nilai_akhir']===88))===1,'Muatan Lokal unchanged');}
$source['nilai_akhir']=0;$rows=rapor_print_template_rows([$blank,$source],['nama_kelas'=>$level.' TKJ 1']);$matches=array_values(array_filter($rows,fn($r)=>$r['nama_mapel']==='Kreativitas, Inovasi & Kewirausahaan'));ck(count($matches)===1&&$matches[0]['nilai_akhir']===0,'Zero score preserved');
}echo 'OK';`;
const r=spawnSync('C:/xampp/php/php.exe',[],{input:php,encoding:'utf8'});assert.equal(r.status,0,r.stderr+r.stdout);assert.equal(r.stdout,'OK');
});
