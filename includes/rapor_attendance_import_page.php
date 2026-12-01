<?php
require_once __DIR__.'/../config/auth.php';check_access([1,2]);
require_once __DIR__.'/rapor_attendance_import.php';
require_once __DIR__.'/rapor_attendance_pdf.php';
$db=Database::getInstance();$error='';$preview=null;$context=[];$token='';$locked=false;$pdfPeriods=[];$previewFormat=($_POST['format']??'')==='pdf'?'pdf':'excel';
$_SESSION['rapor_attendance_previews']=$_SESSION['rapor_attendance_previews']??[];
foreach($_SESSION['rapor_attendance_previews'] as $key=>$item)if(($item['expires']??0)<time())unset($_SESSION['rapor_attendance_previews'][$key]);
try{
    $context=rai_context($_SERVER['REQUEST_METHOD']==='POST'?$_POST:$_GET);
    rapor_assignment_page($db,...array_values($context));
    if(!rapor_ready($db))throw new RuntimeException('Penyimpanan rapor belum tersedia.');
    $settings=rapor_admin_load($db,...array_values($context));$locked=!empty($settings['terkunci']);
    $reports=rai_reports($db,$context);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(!is_string($_POST['csrf_token']??null)||!verify_csrf($_POST['csrf_token'])){http_response_code(403);throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.');}
        $action=$_POST['action']??'';
        if($action==='template'){
            $content=rai_template($reports);header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename="Template_Kehadiran_Rapor.xlsx"');header('Cache-Control: no-store');echo $content;exit;
        }
        if($locked)throw new RuntimeException('Rapor kelas ini sudah dikunci admin.');
        if($action==='preview'){
            $previewFormat=($_POST['format']??'excel')==='pdf'?'pdf':'excel';
            if($previewFormat==='pdf'){
                $upload=$_FILES['pdf']??null;$documents=[];$bytes=0;
                if(!is_array($upload)||!is_array($upload['name']??null)||!count($upload['name'])||count($upload['name'])>12)throw new RuntimeException('Pilih 1 sampai 12 file PDF.');
                foreach($upload['name'] as $index=>$name){
                    $path=$upload['tmp_name'][$index]??null;
                    if(!is_string($name)||!is_string($path)||($upload['error'][$index]??null)!==UPLOAD_ERR_OK||!is_uploaded_file($path))throw new RuntimeException('Unggah PDF yang valid, maksimal 5 MB per file.');
                    if(strtolower(pathinfo($name,PATHINFO_EXTENSION))!=='pdf')throw new RuntimeException('Gunakan file .pdf pada pilihan impor PDF.');
                    $bytes+=filesize($path);if($bytes>20*1024*1024)throw new RuntimeException('Total ukuran PDF maksimal 20 MB.');
                    $documents[]=['name'=>mb_substr(basename($name),0,180),'text'=>rai_pdf_text($path)];
                }
                $parsed=rai_pdf_preview($reports,$documents,$context);$preview=$parsed['rows'];$pdfPeriods=$parsed['periods'];
            }else{
                $upload=$_FILES['excel']??null;
                if(!is_array($upload)||($upload['error']??null)!==UPLOAD_ERR_OK||!is_string($upload['tmp_name']??null)||!is_string($upload['name']??null)||!is_uploaded_file($upload['tmp_name'])||filesize($upload['tmp_name'])>5*1024*1024)throw new RuntimeException('Unggah file Excel yang valid, maksimal 5 MB.');
                if(!in_array(strtolower(pathinfo($upload['name'],PATHINFO_EXTENSION)),['xlsx','xls'],true))throw new RuntimeException('Gunakan file .xlsx atau .xls.');
                $book=ni_read_excel($upload['tmp_name']);$preview=rai_preview($reports,$book['rows']);
            }
            $token=bin2hex(random_bytes(24));
            if(count($_SESSION['rapor_attendance_previews'])>=5)array_shift($_SESSION['rapor_attendance_previews']);
            $_SESSION['rapor_attendance_previews'][$token]=['user'=>(int)$_SESSION['user_id'],'context'=>$context,'rows'=>$preview,'format'=>$previewFormat,'expires'=>time()+1800];
        }elseif($action==='confirm'){
            $token=is_string($_POST['preview_token']??null)?$_POST['preview_token']:'';$item=$_SESSION['rapor_attendance_previews'][$token]??null;
            if(!$item||$item['user']!==(int)$_SESSION['user_id']||$item['context']!==$context||$item['expires']<time())throw new RuntimeException('Pratinjau kedaluwarsa atau tidak sesuai. Unggah ulang file.');
            $result=($item['format']??'excel')==='pdf'?rai_pdf_commit($db,$context,$item['rows'],(int)$_SESSION['user_id']):rai_commit($db,$context,$item['rows'],(int)$_SESSION['user_id']);unset($_SESSION['rapor_attendance_previews'][$token]);
            $_SESSION['rapor_success']='Impor kehadiran dan catatan selesai: '.$result['updated'].' siswa diperbarui.';
            header('Location: rapor.php?'.http_build_query($context+['step'=>'attendance']));exit;
        }else throw new RuntimeException('Tindakan impor tidak valid.');
    }
}catch(Throwable $e){if($e instanceof PDOException){error_log('Impor kehadiran rapor: '.$e->getMessage());$error='Data impor belum dapat diproses. Silakan coba kembali.';}else $error=$e->getMessage();}
$back='rapor.php?'.http_build_query($context+['step'=>'attendance']);
require __DIR__.'/header.php';require __DIR__.'/sidebar.php';
$hidden=static function()use($context){foreach($context+['csrf_token'=>$_SESSION['csrf_token']] as $key=>$value)echo '<input type="hidden" name="'.sanitize($key).'" value="'.sanitize((string)$value).'">';};
?>
<link rel="stylesheet" href="../assets/css/rapor-form.css?v=15">
<link rel="stylesheet" href="../assets/css/rapor-workspace.css?v=13">
<link rel="stylesheet" href="../assets/css/rapor-import.css?v=1">
<div id="page-content-wrapper" class="rapor-workspace rapor-sheet-ui rapor-import-page">
<nav class="navbar top-navbar px-4 py-3"><h5 class="fw-bold mb-0">Rapor siswa</h5></nav>
<main class="container-fluid rapor-content">
<section class="rapor-header-panel"><div class="rapor-intro"><div><h1><i class="fa-solid fa-file-import rapor-title-icon" aria-hidden="true"></i> Impor kehadiran</h1><p>Pilih format file, unggah, lalu periksa sebelum menyimpan.</p></div></div><div class="rapor-quick-actions"><a class="btn btn-outline-secondary" href="<?= sanitize($back) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Kembali ke rapor</a></div></section>
<?php if($error): ?><div class="alert alert-danger" role="alert"><i class="fa-solid fa-circle-exclamation me-2" aria-hidden="true"></i><?= sanitize($error) ?></div><?php endif ?>
<?php if($context&&isset($reports)): ?>
<div class="rapor-import-context"><strong><i class="fa-solid fa-users" aria-hidden="true"></i> <?= sanitize(reset($reports)['nama_kelas']) ?></strong><span><?= sanitize($context['tahun_ajaran']) ?></span><span>Semester <?= sanitize($context['semester']) ?></span><span><?= sanitize($context['jenis']) ?></span><span class="import-roster-count"><?= count($reports) ?> siswa</span></div>
<?php if($locked): ?><div class="alert alert-warning" role="status"><i class="fa-solid fa-lock me-2" aria-hidden="true"></i>Rapor dikunci admin. Template dapat diunduh, tetapi hasil impor belum dapat disimpan.</div><?php endif ?>
<ol class="rapor-import-steps" aria-label="Tahapan impor"><li class="is-complete"><span>1</span><strong>Pilih format</strong></li><li class="<?= $preview?'is-complete':'is-active' ?>"><span>2</span><strong>Unggah file</strong></li><li class="<?= $preview?'is-active':'' ?>"><span>3</span><strong>Periksa &amp; simpan</strong></li></ol>
<div class="import-method-workspace">
<fieldset class="import-method-picker"><legend>Format file yang ingin diimpor</legend><div class="import-method-options">
<label><input type="radio" name="import_method" id="import-method-excel" value="excel" <?= $previewFormat==='excel'?'checked':'' ?>><span><i class="fa-solid fa-file-excel" aria-hidden="true"></i><span><strong>Excel</strong><small>Kehadiran dan catatan siswa</small></span></span></label>
<label><input type="radio" name="import_method" id="import-method-pdf" value="pdf" <?= $previewFormat==='pdf'?'checked':'' ?>><span><i class="fa-solid fa-file-pdf" aria-hidden="true"></i><span><strong>PDF presensi</strong><small>Kehadiran dari laporan bulanan</small></span></span></label>
</div></fieldset>
<div class="rapor-import-cards">
<section class="card import-template-card"><div class="import-card-heading"><span class="import-card-icon"><i class="fa-solid fa-file-excel" aria-hidden="true"></i></span><div><h2>1. Unduh template Excel</h2><p>Daftar siswa dan data terakhir sudah terisi.</p></div></div><div class="card-body"><p class="import-card-description">Gunakan template kelas ini agar data cocok dengan siswa dan periode rapor.</p><ul class="import-template-fields"><li><span>Sakit, Izin, Alfa</span><strong>Jumlah hari</strong></li><li><span>Catatan wali kelas</span><strong>Per siswa</strong></li><li><span>Daftar siswa</span><strong><?= count($reports) ?> draf rapor</strong></li></ul><form method="post" class="import-card-action"><?php $hidden(); ?><button class="btn btn-outline-primary" name="action" value="template"><i class="fa-solid fa-download" aria-hidden="true"></i> Unduh template Excel</button></form></div></section>
<section class="card import-upload-card"><div class="import-card-heading"><span class="import-card-icon"><i class="fa-solid fa-arrow-up-from-bracket" aria-hidden="true"></i></span><div><h2>2. Unggah Excel yang sudah diisi</h2><p>Periksa hasilnya sebelum memperbarui rapor.</p></div></div><div class="card-body"><form method="post" enctype="multipart/form-data" class="import-upload-form"><?php $hidden(); ?><div class="import-file-box"><i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i><label class="form-label" for="attendance-excel">Pilih file Excel dari perangkat Anda</label><p>Format .xlsx atau .xls · Maksimal 5 MB</p><input class="form-control" type="file" id="attendance-excel" name="excel" accept=".xlsx,.xls" required <?= $locked?'disabled':'' ?>></div><p class="import-upload-help"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Data belum disimpan pada langkah ini.</p><div class="import-card-action"><button class="btn btn-primary" name="action" value="preview" <?= $locked?'disabled':'' ?>><i class="fa-regular fa-eye" aria-hidden="true"></i> Pratinjau impor</button></div></form></div></section>
<section class="card import-upload-card import-pdf-card"><div class="import-card-heading"><span class="import-card-icon"><i class="fa-solid fa-file-pdf" aria-hidden="true"></i></span><div><h2>Unggah PDF presensi</h2><p>Laporan Presensi Harian Setiap Kelas.</p></div></div><div class="card-body"><form method="post" enctype="multipart/form-data" class="import-upload-form"><?php $hidden(); ?><input type="hidden" name="format" value="pdf"><div class="import-file-box"><label class="form-label" for="attendance-pdf">Pilih PDF presensi bulanan</label><p>PDF asli dengan teks, bukan scan/foto. Maksimal 12 file, 5 MB per file, total 20 MB.</p><input class="form-control" type="file" id="attendance-pdf" name="pdf[]" accept=".pdf,application/pdf" multiple required <?= $locked?'disabled':'' ?>></div><p class="import-upload-help">Pilih seluruh bulan yang ingin dihitung sekaligus. Total Sakit, Ijin, dan Alpa dari file terpilih akan <strong>mengganti total absensi rapor</strong>. Hadir dan Cuti diabaikan; catatan tetap dipertahankan.</p><div class="import-card-action"><button class="btn btn-primary" name="action" value="preview" <?= $locked?'disabled':'' ?>><i class="fa-regular fa-eye" aria-hidden="true"></i> Pratinjau PDF</button></div></form></div></section>
</div>
<details class="import-format-guide import-guide-excel"><summary>Petunjuk pengisian Excel <i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary><ul><li>Unduh template, isi Sakit, Izin, Alfa dan catatan, lalu unggah kembali.</li><li>Kolom kosong mempertahankan data lama; isi 0 untuk mengosongkan jumlah hari.</li><li>Jangan mengubah identitas siswa, periode, dan kolom Versi.</li><li>Hapus baris siswa dari Excel jika datanya tidak ingin diperbarui.</li></ul></details>
<details class="import-format-guide import-guide-pdf"><summary>Petunjuk laporan PDF <i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary><ul><li>Gunakan Laporan Presensi Harian Setiap Kelas dengan kolom No, NIS, Nama, Hadir, Ijin, Sakit, Alpa, Cuti.</li><li>Siswa dicocokkan berdasarkan NIS. Kelas, tahun ajaran, semester, dan tanggal harus sesuai.</li><li>Pilih semua bulan yang akan dihitung dalam satu unggahan. Total dari file terpilih mengganti total rapor.</li><li>Periode tidak boleh tumpang tindih dan daftar NIS antarfile harus sama. PDF scan/foto belum didukung.</li></ul></details>
</div>
<?php if($preview): ?>
<?php if($previewFormat==='pdf'): ?><div class="alert alert-info" role="status"><strong>Pratinjau PDF: <?= count($pdfPeriods) ?> periode.</strong> Angka ditampilkan sebagai <strong>lama &rarr; baru</strong>. Total rapor diganti dengan jumlah dari seluruh file terpilih. Catatan tidak diubah.<ul class="mb-0"><?php foreach($pdfPeriods as $period): ?><li><?= sanitize($period['file'].' - '.$period['label']) ?></li><?php endforeach ?></ul></div><?php endif ?>
<section class="card import-preview-card"><div class="import-card-heading"><span class="import-card-icon"><i class="fa-solid fa-list-check" aria-hidden="true"></i></span><div><h2>Hasil pratinjau <?= $previewFormat==='pdf'?'PDF':'Excel' ?></h2><p>Pastikan kehadiran dan catatan sudah sesuai sebelum menyimpan.</p></div><span class="import-preview-total"><?= count($preview) ?> siswa</span></div><div class="table-responsive import-preview-table" tabindex="0" role="region" aria-label="Pratinjau kehadiran dan catatan siswa"><table class="table"><thead><tr><th scope="col">Nama siswa</th><th scope="col">Sakit</th><th scope="col">Izin</th><th scope="col">Alfa</th><th scope="col">Catatan wali kelas</th></tr></thead><tbody><?php $previewIndex=0;foreach($preview as $row): $previewIndex++; ?><tr><th scope="row"><span class="import-row-number"><?= $previewIndex ?></span><?= sanitize($row['nama_siswa']) ?><?php if(isset($row['nis'])): ?><small class="d-block text-muted">NIS <?= sanitize($row['nis']) ?></small><?php endif ?></th><?php foreach(['sakit','izin','alfa'] as $field): ?><td class="import-days"><?php if(isset($row['before'])): ?><span class="text-muted"><?= (int)$row['before'][$field] ?> &rarr; </span><?php endif ?><strong><?= sanitize((string)$row[$field]) ?></strong></td><?php endforeach ?><td class="import-note-cell"><?= trim($row['catatan_wali_kelas'])!==''?nl2br(sanitize($row['catatan_wali_kelas'])):'—' ?></td></tr><?php endforeach ?></tbody></table></div><div class="import-preview-footer"><p><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <?= $previewFormat==='pdf'?'Menyimpan mengganti total absensi siswa sesuai file PDF terpilih. Catatan, nilai mapel, dan ekstrakurikuler tetap dipertahankan.':'Menyimpan akan memperbarui kehadiran dan catatan siswa pada pratinjau. Nilai mapel dan ekstrakurikuler tetap dipertahankan.' ?></p><form method="post"><?php $hidden(); ?><input type="hidden" name="preview_token" value="<?= sanitize($token) ?>"><button class="btn btn-primary" name="action" value="confirm" <?= $locked?'disabled':'' ?>><i class="fa-regular fa-floppy-disk" aria-hidden="true"></i> Simpan hasil impor</button></form></div></section>
<?php endif ?>
<?php endif ?></main>
<?php require __DIR__.'/footer.php'; ?>