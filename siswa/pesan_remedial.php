<?php
require_once __DIR__.'/../config/auth.php';check_access([3]);
require_once __DIR__.'/../includes/pesan_remedial.php';
require_once __DIR__.'/../includes/pesan_remedial_tugas_view.php';
$db=Database::getInstance();$q=$db->prepare('SELECT id FROM siswa WHERE user_id=?');$q->execute([$_SESSION['user_id']]);$sid=(int)$q->fetchColumn();if(!$sid){http_response_code(404);exit('Data siswa tidak ditemukan.');}
header('Cache-Control: private, no-store');$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    try{if(!is_string($_POST['csrf_token']??null)||!verify_csrf($_POST['csrf_token'])){http_response_code(403);throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.');}
        if(($_POST['action']??'read')==='submit'){prm_submit($db,$sid,prm_id($_POST['id']??null),$_POST,$_FILES);$_SESSION['remedial_submit_success']='Jawaban remedial berhasil dikumpulkan. Menunggu penilaian guru.';}else{prm_mark_read($db,$sid,prm_id($_POST['id']??null));}redirect('pesan_remedial.php#pesan-'.prm_id($_POST['id']??null));
    }catch(Throwable $e){if($e instanceof PDOException){error_log('Baca pesan remedial: '.$e->getMessage());$error='Pesan belum dapat diperbarui.';}else $error=$e->getMessage();}
}
$messages=prm_student_messages($db,$sid);
require __DIR__.'/../includes/header.php';require __DIR__.'/../includes/sidebar.php';
?>
<link rel="stylesheet" href="../assets/css/pesan-remedial.css?v=2">
<div id="page-content-wrapper" class="remedial-page"><nav class="navbar top-navbar px-4 py-3"><h1 class="h5 mb-0"><i class="fa-solid fa-envelope me-2" aria-hidden="true"></i>Pesan remedial</h1></nav><main class="container-fluid p-3 p-md-4">
<p>Pesan dari guru mengenai nilai akhir dan arahan remedial. Daftar menampilkan 200 pesan terakhir.</p>
<?php if($error): ?><div class="alert alert-danger" role="alert"><?= sanitize($error) ?></div><?php endif ?>
<?php if(isset($_SESSION['remedial_submit_success'])): ?><div class="alert alert-success" role="status"><?= sanitize($_SESSION['remedial_submit_success']) ?></div><?php unset($_SESSION['remedial_submit_success']);endif ?><?php if(!$messages): ?><div class="card"><div class="card-body">Belum ada pesan remedial.</div></div><?php endif ?>
<?php foreach($messages as $message): ?><article class="card mb-3 remedial-message" id="pesan-<?= (int)$message['id'] ?>"><div class="card-body"><div class="remedial-message-heading"><h2 class="h5"><?= sanitize($message['nama_mapel']) ?></h2><span class="badge <?= $message['dibaca_pada']?'bg-secondary':'bg-warning text-dark' ?>"><?= $message['dibaca_pada']?'Sudah dibaca':'Pesan baru' ?></span></div><p class="text-muted">Guru: <?= sanitize($message['nama_guru']) ?><br><?= sanitize($message['nama_kelas'].' · '.$message['semester'].' / '.$message['tahun_ajaran']) ?><br>Dikirim <?= sanitize(date('d/m/Y H:i',strtotime($message['dikirim_pada']))) ?> WIB</p><div class="remedial-summary"><strong>Nilai akhir saat pesan dikirim: <?= number_format((float)$message['nilai_akhir'],2,',','.') ?></strong><span>KKM: <?= number_format((float)$message['kkm'],2,',','.') ?></span></div><p class="remedial-instructions mt-3"><?= nl2br(sanitize($message['instruksi'])) ?></p><?php if($message['batas_waktu']): ?><p><i class="fa-solid fa-calendar-day me-2" aria-hidden="true"></i>Batas waktu: <strong><?= sanitize(date('d/m/Y H:i',strtotime($message['batas_waktu']))) ?> WIB</strong></p><?php endif ?>
<?php prm_render_student_task($db,$message); ?><?php if(!$message['dibaca_pada']): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>"><input type="hidden" name="id" value="<?= (int)$message['id'] ?>"><button class="btn btn-outline-primary"><i class="fa-solid fa-check me-2" aria-hidden="true"></i>Tandai sudah dibaca</button></form><?php endif ?></div></article><?php endforeach ?></main></div><?php require __DIR__.'/../includes/footer.php'; ?>

<script src="../assets/js/pesan-remedial.js?v=1" defer></script>
