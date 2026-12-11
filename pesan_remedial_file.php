<?php
require_once __DIR__.'/config/auth.php';check_access([2,3]);
require_once __DIR__.'/includes/pesan_remedial.php';
$db=Database::getInstance();
try{
    $id=prm_id($_GET['id']??null);
    if((int)$_SESSION['role_id']===2){$sql='SELECT t.file_jawaban,t.nama_file FROM pesan_remedial_tugas t JOIN pesan_remedial m ON m.id=t.pesan_id JOIN pengajaran p ON p.id=m.pengajaran_id JOIN guru g ON g.id=p.guru_id WHERE m.id=? AND g.user_id=? AND m.guru_id=g.id';}
    else{$sql='SELECT t.file_jawaban,t.nama_file FROM pesan_remedial_tugas t JOIN pesan_remedial m ON m.id=t.pesan_id JOIN siswa s ON s.id=m.siswa_id WHERE m.id=? AND s.user_id=?';}
    $q=$db->prepare($sql);$q->execute([$id,$_SESSION['user_id']]);$file=$q->fetch();
    if(!$file||!is_string($file['file_jawaban'])||!preg_match('/^[a-f0-9]{48}\.(pdf|docx|jpg|jpeg|png|webp)$/D',$file['file_jawaban']))throw new RuntimeException('Berkas tidak ditemukan.');
    $root=realpath(__DIR__.'/storage/remedial');$target=$root?realpath($root.DIRECTORY_SEPARATOR.$file['file_jawaban']):false;
    if(!$root||!$target||!is_file($target)||!str_starts_with($target,$root.DIRECTORY_SEPARATOR))throw new RuntimeException('Berkas tidak ditemukan.');
    $mimes=['pdf'=>'application/pdf','docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'];
    header('Content-Type: '.$mimes[pathinfo($target,PATHINFO_EXTENSION)]);header('Content-Length: '.filesize($target));
    header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');
    $disposition=(($_GET['lihat']??null)==='1'&&pathinfo($target,PATHINFO_EXTENSION)!=='docx')?'inline':'attachment';
    header('Content-Disposition: '.$disposition.'; filename="Portofolio.'.pathinfo($target,PATHINFO_EXTENSION).'"; filename*=UTF-8\'\''.rawurlencode($file['nama_file']));
    readfile($target);
}catch(Throwable $e){http_response_code(404);echo 'Berkas tidak ditemukan atau tidak dapat diakses.';}
