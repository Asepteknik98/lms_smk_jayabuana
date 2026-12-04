<?php
require_once __DIR__.'/../config/auth.php';check_access([2]);
require_once __DIR__.'/../includes/pesan_remedial.php';
$db=Database::getInstance();$q=$db->prepare('SELECT id FROM guru WHERE user_id=?');$q->execute([$_SESSION['user_id']]);$guru=(int)$q->fetchColumn();
$error='';$info=null;$students=[];$history=[];$ready=pr_ready($db);
try{
    $pid=pr_id($_SERVER['REQUEST_METHOD']==='POST'?($_POST['pengajaran_id']??null):($_GET['pengajaran_id']??null));
    $info=pr_context($db,$guru,$pid);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!is_string($_POST['csrf_token']??null)||!verify_csrf($_POST['csrf_token'])){http_response_code(403);throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.');}
        $result=pr_send($db,$guru,$pid,$_POST);$_SESSION['flash_success']='Pesan remedial terkirim ke '.$result['sent'].' siswa.'.($result['duplicate']?' '.$result['duplicate'].' pesan yang sama sudah pernah dikirim dan tidak dikirim ulang.':'');
        redirect('pesan_remedial.php?pengajaran_id='.$pid);
    }
}catch(Throwable $e){if($e instanceof PDOException){error_log('Pesan remedial: '.$e->getMessage());$error='Pesan belum dapat dikirim. Silakan coba kembali.';}else $error=$e->getMessage();if(!$info)http_response_code(403);}
if($info){$students=pr_candidates($db,$info);if($ready){$q=$db->prepare('SELECT pr.*,s.nama_lengkap FROM pesan_remedial pr JOIN siswa s ON s.id=pr.siswa_id WHERE pr.pengajaran_id=? AND pr.guru_id=? ORDER BY pr.id DESC LIMIT 100');$q->execute([$pid,$guru]);$history=$q->fetchAll();}}
$success=$_SESSION['flash_success']??'';unset($_SESSION['flash_success']);
$single=is_string($_GET['siswa_id']??null)&&ctype_digit($_GET['siswa_id'])?(int)$_GET['siswa_id']:0;
$selected=$_SERVER['REQUEST_METHOD']==='POST'&&is_array($_POST['siswa']??null)?array_filter($_POST['siswa'],'is_scalar'):null;
require __DIR__.'/../includes/header.php';require __DIR__.'/../includes/sidebar.php';
?>
<link rel="stylesheet" href="../assets/css/pesan-remedial.css?v=1">
<div id="page-content-wrapper" class="remedial-page"><nav class="navbar top-navbar px-4 py-3"><h1 class="h5 mb-0"><i class="fa-solid fa-envelope me-2" aria-hidden="true"></i>Pesan remedial</h1></nav><main class="container-fluid p-3 p-md-4">
<?php if($success): ?><div class="alert alert-success" role="status"><?= sanitize($success) ?></div><?php endif ?>
<?php if($error): ?><div class="alert alert-danger" role="alert"><?= sanitize($error) ?></div><?php endif ?>
<?php if($info): ?>
<a class="btn btn-outline-secondary mb-3" href="rekap_nilai_guru.php?pengajaran_id=<?= $pid ?>">&larr; Kembali ke rekap nilai</a>
<section class="card mb-4"><div class="card-body"><h2 class="h5"><?= sanitize($info['nama_mapel'].' — '.$info['nama_kelas']) ?></h2><p class="text-muted"><?= sanitize($info['semester'].' / '.$info['tahun_ajaran']) ?> &middot; KKM <?= sanitize((string)$info['kkm']) ?></p>
<p>Pesan dikirim melalui notifikasi aplikasi. Hanya siswa dengan nilai akhir lengkap di bawah KKM yang dapat dipilih. Nilai mengikuti data yang sudah disimpan; simpan perubahan nilai di rekap sebelum mengirim.</p>
<?php if(!$ready): ?><div class="alert alert-warning">Penyimpanan pesan remedial belum tersedia. Hubungi admin.</div><?php endif ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>"><input type="hidden" name="pengajaran_id" value="<?= $pid ?>">
<div class="row g-3 mb-3"><div class="col-md-8"><label class="form-label" for="remedial-instructions">Instruksi remedial</label><textarea id="remedial-instructions" name="instruksi" class="form-control" rows="4" maxlength="2000" required placeholder="Tuliskan materi yang perlu diperbaiki dan cara mengikuti remedial."><?= sanitize(is_string($_POST['instruksi']??null)?$_POST['instruksi']:'') ?></textarea></div><div class="col-md-4"><label class="form-label" for="remedial-deadline">Batas waktu (opsional)</label><input type="datetime-local" id="remedial-deadline" name="batas_waktu" class="form-control" value="<?= sanitize(is_string($_POST['batas_waktu']??null)?$_POST['batas_waktu']:'') ?>"><small class="text-muted">Waktu sekolah (WIB).</small></div></div>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Pilih</th><th>Siswa</th><th>Nilai akhir</th><th>Status</th></tr></thead><tbody>
<?php $eligible=0;foreach($students as $s):if($s['remedial'])$eligible++;$checked=$selected!==null?in_array((string)$s['id'],array_map('strval',$selected),true):(!$single||$single===(int)$s['id']); ?>
<tr><td><input type="checkbox" name="siswa[]" value="<?= (int)$s['id'] ?>" aria-label="Kirim pesan kepada <?= sanitize($s['nama_lengkap']) ?>" <?= !$s['remedial']||!$ready?'disabled':($checked?'checked':'') ?>></td><th scope="row"><?= sanitize($s['nama_lengkap']) ?></th><td><?= $s['nilai_akhir']===null?'Belum lengkap':number_format($s['nilai_akhir'],2,',','.') ?></td><td><?= $s['remedial']?'Perlu remedial':($s['nilai_akhir']===null?'Nilai/bobot belum lengkap':'Tuntas') ?></td></tr>
<?php endforeach ?></tbody></table></div>
<div class="remedial-send"><span><?= $eligible ?> siswa dapat menerima pesan. Pesan yang sama tidak dikirim ulang.</span><button class="btn btn-primary" <?= !$ready||!$eligible?'disabled':'' ?>><i class="fa-solid fa-paper-plane me-2" aria-hidden="true"></i>Kirim ke siswa terpilih</button></div></form></div></section>
<section class="card"><div class="card-body"><h2 class="h5">Riwayat pesan terkirim</h2><p class="text-muted">100 pesan terakhir pada pengajaran ini. Status dibaca diperbarui ketika siswa menandai pesan telah dibaca.</p><div class="table-responsive"><table class="table"><thead><tr><th>Siswa</th><th>Pesan</th><th>Dikirim</th><th>Status</th></tr></thead><tbody><?php foreach($history as $message): ?><tr><th scope="row"><?= sanitize($message['nama_lengkap']) ?></th><td class="remedial-instructions"><?= nl2br(sanitize($message['instruksi'])) ?><?php if($message['batas_waktu']): ?><small class="d-block">Batas: <?= sanitize(date('d/m/Y H:i',strtotime($message['batas_waktu']))) ?> WIB</small><?php endif ?></td><td><?= sanitize(date('d/m/Y H:i',strtotime($message['dikirim_pada']))) ?></td><td><?= $message['dibaca_pada']?'Sudah dibaca':'Belum dibaca' ?></td></tr><?php endforeach ?><?php if(!$history): ?><tr><td colspan="4">Belum ada pesan terkirim.</td></tr><?php endif ?></tbody></table></div></div></section>
<?php endif ?></main></div><?php require __DIR__.'/../includes/footer.php'; ?>
