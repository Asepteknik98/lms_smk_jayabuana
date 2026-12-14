<?php
require_once __DIR__.'/../config/auth.php';check_access([2]);
require_once __DIR__.'/../includes/rekap_deskripsi.php';
header('Cache-Control: private, no-store');
$db=Database::getInstance();$q=$db->prepare('SELECT id FROM guru WHERE user_id=?');$q->execute([$_SESSION['user_id']]);$guru=(int)$q->fetchColumn();
$input=$_SERVER['REQUEST_METHOD']==='POST'?$_POST:$_GET;
$pid=filter_var($input['pengajaran_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$sid=filter_var($input['siswa_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$jenis=$input['jenis']??'UAS';
if(!$pid||!$sid||!in_array($jenis,['UTS','UAS'],true)){http_response_code(400);exit('Pilihan siswa atau jenis rapor tidak valid.');}
try{$info=rd_context($db,$guru,$pid,$sid,$jenis);}catch(Throwable $e){http_response_code(403);exit('Siswa atau pengajaran tidak dapat diakses.');}
$error='';$description=$info['deskripsi'];$version=$info['versi'];
if($_SERVER['REQUEST_METHOD']==='POST'){
    $description=is_string($_POST['deskripsi']??null)?$_POST['deskripsi']:'';$version=is_string($_POST['versi']??null)?$_POST['versi']:'';
    try{
        if(!is_string($_POST['csrf_token']??null)||!verify_csrf($_POST['csrf_token'])){http_response_code(403);throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.');}
        rd_save($db,$guru,$pid,$sid,$jenis,$_POST['deskripsi']??null,$_POST['versi']??null);
        $_SESSION['description_success']='Deskripsi '.$jenis.' berhasil disimpan.';
        redirect('deskripsi_siswa.php?'.http_build_query(['pengajaran_id'=>$pid,'siswa_id'=>$sid,'jenis'=>$jenis]));
    }catch(Throwable $e){if($e instanceof PDOException){error_log('Deskripsi siswa: '.$e->getMessage());$error='Deskripsi belum dapat disimpan. Coba kembali.';}else $error=$e->getMessage();}
}
$success=$_SESSION['description_success']??'';unset($_SESSION['description_success']);
require __DIR__.'/../includes/header.php';require __DIR__.'/../includes/sidebar.php';
?>
<link rel="stylesheet" href="../assets/css/nilai-manual.css?v=1">
<link rel="stylesheet" href="../assets/css/deskripsi-siswa.css?v=1">
<div id="page-content-wrapper" class="nm-page description-page">
<nav class="navbar top-navbar description-header"><div class="description-header-title"><span class="description-header-icon"><i class="fa-solid fa-file-pen" aria-hidden="true"></i></span><div><h1>Deskripsi siswa</h1><p>Catat capaian belajar untuk rapor siswa.</p></div></div></nav>
<main class="description-content">
<div class="description-toolbar"><a class="description-back" href="rekap_nilai_guru.php?pengajaran_id=<?= $pid ?>#nilai-siswa-<?= $sid ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Kembali ke rekap nilai</a><span class="description-period-badge"><i class="fa-solid fa-book-open" aria-hidden="true"></i>Rapor <?= $jenis ?></span></div>
<?php if($success): ?><div class="alert alert-success" role="status"><?= sanitize($success) ?></div><?php endif ?><?php if($error): ?><div class="alert alert-danger" role="alert"><?= sanitize($error) ?></div><?php endif ?>
<section class="description-workspace">
<aside class="description-student" aria-label="Siswa dan periode rapor">
<div class="description-student-heading"><span class="description-student-icon"><i class="fa-solid fa-user-graduate" aria-hidden="true"></i></span><div><span class="description-eyebrow">Siswa yang dipilih</span><h2><?= sanitize($info['nama_lengkap']) ?></h2></div></div>
<dl class="description-identity"><div><dt>Kelas</dt><dd><?= sanitize($info['nama_kelas']) ?></dd></div><div><dt>Mata pelajaran</dt><dd><?= sanitize($info['nama_mapel']) ?></dd></div><div><dt>Periode</dt><dd><?= sanitize($info['semester'].' / '.$info['tahun_ajaran']) ?></dd></div></dl>
<form method="get" class="description-period-form"><input type="hidden" name="pengajaran_id" value="<?= $pid ?>"><input type="hidden" name="siswa_id" value="<?= $sid ?>"><label for="description-period">Jenis rapor</label><div class="description-period-controls"><select name="jenis" id="description-period" class="form-select"><?php foreach(['UTS','UAS'] as $period): ?><option <?= $jenis===$period?'selected':'' ?>><?= $period ?></option><?php endforeach ?></select><button class="btn btn-outline-primary">Tampilkan</button></div></form>
<p class="description-note"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Deskripsi UTS dan UAS disimpan terpisah untuk siswa ini.</span></p>
</aside>
<div class="description-editor">
<header class="description-editor-heading"><div><span class="description-eyebrow">Capaian pembelajaran</span><h2>Deskripsi rapor <?= $jenis ?></h2><p>Tuliskan kompetensi yang sudah dikuasai siswa.</p></div><span class="description-editor-icon"><i class="fa-solid fa-pen-nib" aria-hidden="true"></i></span></header>
<?php if($info['peringatan']): ?><div class="alert alert-warning"><?= sanitize($info['peringatan']) ?></div><?php endif ?>
<form method="post" class="description-editor-form"><input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>"><input type="hidden" name="pengajaran_id" value="<?= $pid ?>"><input type="hidden" name="siswa_id" value="<?= $sid ?>"><input type="hidden" name="jenis" value="<?= $jenis ?>"><input type="hidden" name="versi" value="<?= sanitize($version) ?>">
<div class="description-writing-label"><label for="student-description">Deskripsi capaian pembelajaran</label><span>Maks. 2000 karakter</span></div>
<textarea class="form-control description-writing" id="student-description" name="deskripsi" rows="9" maxlength="2000" placeholder="Contoh: Peserta didik mampu memahami konsep dasar dan menerapkannya dalam kegiatan praktik secara mandiri." aria-describedby="description-help description-count" <?= $info['peringatan']?'disabled':'' ?>><?= sanitize($description) ?></textarea>
<div class="description-writing-footer"><span id="description-help"><i class="fa-regular fa-file-lines" aria-hidden="true"></i>Ditampilkan pada rapor <?= $jenis ?> siswa ini.</span><span id="description-count"><?= mb_strlen($description) ?> / 2000</span></div>
<footer class="description-save-bar"><span><i class="fa-solid fa-shield-halved" aria-hidden="true"></i>Nilai siswa tetap dipertahankan.</span><button class="btn btn-primary description-save" <?= $info['peringatan']?'disabled':'' ?>><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>Simpan deskripsi</button></footer>
</form></div></section>
</main></div><script src="../assets/js/deskripsi-siswa.js?v=1" defer></script><?php require __DIR__.'/../includes/footer.php'; ?>
