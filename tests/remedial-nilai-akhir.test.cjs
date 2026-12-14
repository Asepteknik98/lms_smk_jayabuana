const {test}=require('node:test');
const assert=require('node:assert/strict');
const {spawnSync}=require('node:child_process');
const path=require('node:path');
test('Graded remedial gives exactly 75 across grades 10/11/12 without rewriting components or saved reports',()=>{
 const php=String.raw`<?php
 require 'tests/fixtures/rapor-autosave-setup.php';require 'includes/pesan_remedial.php';require 'includes/rapor_print_data.php';require 'includes/rekap_akademik_matrix.php';
 $_SESSION=['user_id'=>900,'role_id'=>1];
 $db->exec("INSERT INTO kelas(id,nama_kelas,tingkat,jurusan) VALUES(3,'11 TKJ 1','XI','TKJ'),(4,'12 TKJ 1','XII','TKJ');
 INSERT INTO siswa(id,user_id,kelas_id,nis,nisn,nama_lengkap) VALUES(4,14,3,'004','0004','Sebelas'),(5,15,4,'005','0005','Duabelas');
 INSERT INTO pengajaran(id,guru_id,mapel_id,kelas_id,tahun_ajaran,semester,kkm) VALUES(4,1,1,3,'2026/2027','Ganjil',75),(5,1,1,4,'2026/2027','Ganjil',75),(6,1,1,1,'2026/2027','Genap',75);
 INSERT INTO komponen_penilaian(id,pengajaran_id,nama_komponen,bobot,urutan) VALUES(4,4,'UAS',100,1),(5,5,'UAS',100,1);
 INSERT INTO nilai_komponen(komponen_id,siswa_id,nilai) VALUES(4,4,40),(5,5,60)");
 $before=$db->query('SELECT * FROM nilai_komponen ORDER BY id')->fetchAll();$reports=$db->query('SELECT * FROM rapor_mapel ORDER BY id')->fetchAll();
 function task($pid,$sid,$score,$submitted=true,$graded=true,$semester=null){global $db;
  $q=$db->prepare("INSERT INTO pesan_remedial(pengajaran_id,siswa_id,guru_id,nama_mapel,nama_guru,nama_kelas,tahun_ajaran,semester,nilai_akhir,kkm,instruksi,fingerprint) SELECT p.id,?,p.guru_id,'Matematika','Guru','Kelas',p.tahun_ajaran,COALESCE(?,p.semester),40,75,'Latihan',? FROM pengajaran p WHERE p.id=?");$q->execute([$sid,$semester,hash('sha256',uniqid('',true)),$pid]);$id=(int)$db->lastInsertId();
  $q=$db->prepare('INSERT INTO pesan_remedial_tugas(pesan_id,jenis,jawaban,dikumpulkan_pada,nilai,dinilai_pada) VALUES(?,?,?,?,?,?)');$q->execute([$id,'esai','Jawaban',$submitted?'2026-12-01 10:00:00':null,$score,$graded?'2026-12-01 11:00:00':null]);return $id;
 }
 $pending=task(1,1,null,true,false);ck(!rna_completed($db,1),'Submitted without grade is not complete');
 task(1,1,100,false,true);ck(!rna_completed($db,1),'Unsubmitted is not complete');
 task(1,2,100,true,true,'Genap');ck(!rna_completed($db,1),'Wrong semester ignored');
 foreach([[1,1,1,0.0],[4,4,3,45.0],[5,5,4,99.0]] as [$pid,$sid,$class,$score]){
  task($pid,$sid,$score);$source=rapor_sources($db,$class,$sid,'2026/2027','Ganjil','UTS');ck($source[$pid]['nilai_akhir']===75.0,'Final exactly 75 for '.$class);
  ck(isset(rna_completed($db,$pid,$sid)[$sid]),'Scoped completion');
  $candidate=prm_candidates($db,prm_context($db,1,$pid));ck($candidate[$sid]['nilai_akhir']===75.0&&!$candidate[$sid]['remedial'],'No repeated remediation');
  $matrix=ram_data($db,$class,'2026/2027','Ganjil');$found=array_values(array_filter($matrix['students'],fn($s)=>(int)$s['id']===$sid));ck($found[0]['subjects'][$pid]['Nilai Akhir']===75.0,'Admin recap matches');
 }
 ck(!rna_completed($db,6,1),'Other teaching period unaffected');ck(!isset(rna_completed($db,1)[2]),'Other student unaffected');
 ck(rapor_sources($db,1,2,'2026/2027','Ganjil','UTS')[1]['nilai_akhir']===86.0,'Unrelated weighted grade retained');
 $report=rapor_load($db,1);$report['print_source_values']=rapor_print_source_values($db,$report,$teachers,$descriptions);$report['print_source_descriptions']=$descriptions;$report['print_source_teachers']=$teachers;
 $printed=rapor_print_apply_source_values($report['mapel'],$report);ck($printed[0]['nilai_akhir']===75.0,'Existing report preview/print uses 75');
 ck($db->query('SELECT * FROM nilai_komponen ORDER BY id')->fetchAll()===$before,'Component values and identifiers unchanged');ck($db->query('SELECT * FROM rapor_mapel ORDER BY id')->fetchAll()===$reports,'Saved report rows untouched');
 echo 'OK';`;
 const result=spawnSync('C:/xampp/php/php.exe',[],{input:php,encoding:'utf8',cwd:path.resolve(__dirname,'..')});
 assert.equal(result.status,0,result.stderr+result.stdout);assert.equal(result.stdout,'OK');
});
