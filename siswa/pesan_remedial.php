<?php
require_once __DIR__.'/../config/auth.php';check_access([3]);
require_once __DIR__.'/../includes/pesan_remedial.php';
require_once __DIR__.'/../includes/pesan_remedial_tugas_view.php';
$db=Database::getInstance();$q=$db->prepare('SELECT s.id,s.nama_lengkap,k.nama_kelas FROM siswa s LEFT JOIN kelas k ON k.id=s.kelas_id WHERE s.user_id=?');$q->execute([$_SESSION['user_id']]);$studentProfile=$q->fetch();$sid=(int)($studentProfile['id']??0);if(!$sid){http_response_code(404);exit('Data siswa tidak ditemukan.');}
header('Cache-Control: private, no-store');$error='';
$ajaxSubmit=$_SERVER['REQUEST_METHOD']==='POST'&&($_SERVER['HTTP_X_REMEDIAL_SUBMIT']??'')==='1';
$reply=static function(array $body,int $status=200):void{http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($body,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);exit;};
if($_SERVER['REQUEST_METHOD']==='GET'&&isset($_GET['remedial_status'])){
    try{$state=prm_submission_status($db,$sid,prm_id($_GET['remedial_status']));$reply(['ok'=>true,'api_version'=>1]+$state);}
    catch(Throwable $e){if($e instanceof PDOException){error_log('Status remedial: '.$e->getMessage());$reply(['ok'=>false,'message'=>'Status tugas belum dapat diperiksa. Coba buka kembali tugas Anda.'],500);}$reply(['ok'=>false,'message'=>$e->getMessage()],404);}
}
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{
        if(!$_POST&&!$_FILES&&(int)($_SERVER['CONTENT_LENGTH']??0)>0){http_response_code(413);throw new RuntimeException('Kiriman tidak dapat dibaca atau melebihi batas server. Pilih file yang lebih kecil lalu coba lagi.');}
        if(!is_string($_POST['csrf_token']??null)||!verify_csrf($_POST['csrf_token'])){http_response_code(403);throw new RuntimeException('Sesi formulir tidak valid. Salin jawaban Anda sebelum memuat ulang halaman.');}
        if($ajaxSubmit&&($_POST['action']??'')!=='submit')throw new RuntimeException('Permintaan pengumpulan tidak valid.');
        $messageId=prm_id($_POST['id']??null);
        if(($_POST['action']??'read')==='submit'){
            prm_submit($db,$sid,$messageId,$_POST,$_FILES);
            $_SESSION['remedial_submit_success']='Jawaban remedial berhasil dikumpulkan. Menunggu penilaian guru.';
            if($ajaxSubmit)$reply(['ok'=>true,'message'=>$_SESSION['remedial_submit_success'],'redirect'=>'pesan_remedial.php#pesan-'.$messageId]);
        }else prm_mark_read($db,$sid,$messageId);
        redirect('pesan_remedial.php#pesan-'.$messageId);
    }catch(Throwable $e){
        if($e instanceof PDOException){error_log('Kirim pesan remedial: '.$e->getMessage());$error='Jawaban belum dapat disimpan oleh server. Coba lagi atau hubungi admin.';}else $error=$e->getMessage();
        if($ajaxSubmit){
            if($e instanceof PrmAlreadySubmitted)$reply(['ok'=>true,'message'=>$error,'redirect'=>'pesan_remedial.php#pesan-'.prm_id($_POST['id']??null)]);
            $status=http_response_code();$reply(['ok'=>false,'message'=>$error],$status>=400?$status:($e instanceof PDOException?500:422));
        }
    }
}
$messages=prm_student_messages($db,$sid);
require __DIR__.'/../includes/header.php';require __DIR__.'/../includes/sidebar.php';
?>
<link rel="stylesheet" href="../assets/css/pesan-remedial.css?v=4">
<link rel="stylesheet" href="../assets/css/pesan-remedial-student.css?v=3">
<div id="page-content-wrapper" class="remedial-page remedial-student-page"><nav class="navbar top-navbar student-topbar"><section class="remedial-student-intro" aria-label="Identitas siswa"><span class="remedial-student-avatar"><i class="fa-solid fa-user" aria-hidden="true"></i></span><div><small>Akun siswa</small><h1><?= sanitize($studentProfile['nama_lengkap']) ?></h1><p><?= sanitize($studentProfile['nama_kelas']??'') ?></p></div></section></nav><main class="container-fluid p-3 p-md-4">
<header class="remedial-hero"><div><h2>Tugas Remedial</h2><p>Baca soal, kerjakan, lalu kirim jawaban.</p></div></header>
<div class="remedial-student-guide"><ol aria-label="Langkah pengerjaan"><li><span><i class="fa-solid fa-book-open" aria-hidden="true"></i></span>Baca soal</li><li><span><i class="fa-solid fa-pen" aria-hidden="true"></i></span>Kerjakan</li><li><span><i class="fa-solid fa-paper-plane" aria-hidden="true"></i></span>Kirim jawaban</li></ol></div>
<?php if(count($messages)>1): ?><details class="remedial-student-jump"><summary><i class="fa-solid fa-layer-group" aria-hidden="true"></i>Pilih tugas / mata pelajaran <span><?= count($messages) ?></span></summary><nav aria-label="Daftar tugas remedial"><?php foreach($messages as $item): ?><a href="#pesan-<?= (int)$item['id'] ?>"><?= sanitize($item['nama_mapel']) ?><small><?= sanitize(date('d/m/Y',strtotime($item['dikirim_pada']))) ?></small></a><?php endforeach ?></nav></details><?php endif ?>
<?php if($error): ?><div class="alert alert-danger" role="alert"><?= sanitize($error) ?></div><?php endif ?>
<?php if(isset($_SESSION['remedial_submit_success'])): ?><div class="alert alert-success" role="status"><?= sanitize($_SESSION['remedial_submit_success']) ?></div><?php unset($_SESSION['remedial_submit_success']);endif ?><?php if(!$messages): ?><div class="card"><div class="card-body">Belum ada pesan remedial.</div></div><?php endif ?>
<?php foreach($messages as $message): $task=prm_task($db,(int)$message['id']);$expired=$message['batas_waktu']&&strtotime($message['batas_waktu'])<time();$taskStatus=!$task?'Pesan guru':($task['dikumpulkan_pada']?($task['nilai']!==null?'Sudah dinilai':'Sudah dikumpulkan'):($expired?'Waktu habis':'Belum dikerjakan')); ?><article class="card mb-3 remedial-message" id="pesan-<?= (int)$message['id'] ?>"><div class="card-body"><div class="remedial-message-heading"><span class="remedial-subject-icon"><i class="fa-solid fa-book-open" aria-hidden="true"></i></span><h2 class="h5"><?= sanitize($message['nama_mapel']) ?></h2><span class="remedial-student-status <?= $task&&$task['dikumpulkan_pada']?'is-complete':($expired?'is-expired':'is-pending') ?>"><?= $taskStatus ?></span></div><p class="text-muted remedial-student-meta"><i class="fa-regular fa-user" aria-hidden="true"></i> Guru: <?= sanitize($message['nama_guru']) ?><br><?= sanitize($message['nama_kelas'].' · '.$message['semester'].' / '.$message['tahun_ajaran']) ?><br>Dikirim <?= sanitize(date('d/m/Y H:i',strtotime($message['dikirim_pada']))) ?> WIB <span class="remedial-read-state"><?= $message['dibaca_pada']?'Sudah dibaca':'Pesan baru' ?></span></p><details class="remedial-grade-context"><summary>Lihat nilai dan KKM</summary><div class="remedial-summary"><strong>Nilai akhir saat pesan dikirim: <?= number_format((float)$message['nilai_akhir'],2,',','.') ?></strong><span>KKM: <?= number_format((float)$message['kkm'],2,',','.') ?></span></div></details><?php if($message['batas_waktu']): ?><p class="remedial-student-deadline"><i class="fa-solid fa-calendar-day me-2" aria-hidden="true"></i>Batas waktu: <strong><?= sanitize(date('d/m/Y H:i',strtotime($message['batas_waktu']))) ?> WIB</strong></p><?php endif ?>

<section class="remedial-student-question"><h3><i class="fa-regular fa-file-lines" aria-hidden="true"></i> Soal / instruksi guru</h3><?php prm_render_instructions($message['instruksi']); ?></section>
<?php prm_render_student_task($db,$message,$task); ?><?php if(!$message['dibaca_pada']): ?><form method="post" class="remedial-read-form"><input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>"><input type="hidden" name="id" value="<?= (int)$message['id'] ?>"><button class="btn btn-outline-primary"><i class="fa-solid fa-check me-2" aria-hidden="true"></i>Tandai sudah dibaca</button><?php if($task&&!$task['dikumpulkan_pada']): ?><small>Menandai dibaca tidak mengumpulkan jawaban tugas.</small><?php endif ?></form><?php endif ?></div></article><?php endforeach ?></main></div><?php require __DIR__.'/../includes/footer.php'; ?>

<script src="../assets/js/pesan-remedial.js?v=4" defer></script>
