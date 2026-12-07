<?php
require_once __DIR__.'/../config/auth.php';check_access([1,2]);
require_once __DIR__.'/rapor_catatan.php';
header('Cache-Control: no-store, private');
$db=Database::getInstance();$error='';$success='';$students=[];$classes=[];$row=null;$note='';$allowed=false;
$input=$_SERVER['REQUEST_METHOD']==='POST'?$_POST:$_GET;
// A direct visit uses an assigned period; explicit targets still undergo authorization.
$assignments=rapor_is_teacher()?rapor_teacher_assignments($db):(rapor_admin_ready($db)?$db->query('SELECT kelas_id,tahun_ajaran,semester,jenis FROM rapor_administrasi ORDER BY tahun_ajaran DESC,semester,jenis,kelas_id')->fetchAll():[]);
$candidates=$assignments;foreach(['tahun_ajaran','semester','jenis','kelas_id'] as $field)if(isset($input[$field])&&is_scalar($input[$field]))$candidates=array_values(array_filter($candidates,static fn($a)=>(string)$a[$field]===(string)$input[$field]));
$initial=$candidates[0]??$assignments[0]??[];
$kelas=is_scalar($input['kelas_id']??null)?(int)$input['kelas_id']:(int)($initial['kelas_id']??0);
$tahun=is_string($input['tahun_ajaran']??null)?$input['tahun_ajaran']:($initial['tahun_ajaran']??'');
$semester=is_string($input['semester']??null)?$input['semester']:($initial['semester']??'Ganjil');
$jenis=is_string($input['jenis']??null)?$input['jenis']:($initial['jenis']??'UTS');
$years=array_values(array_unique(array_column($assignments,'tahun_ajaran')));rsort($years);
$semesters=rapor_is_teacher()?array_values(array_unique(array_column(array_filter($assignments,static fn($a)=>$a['tahun_ajaran']===$tahun),'semester'))):['Ganjil','Genap'];
$types=rapor_is_teacher()?array_values(array_unique(array_column(array_filter($assignments,static fn($a)=>$a['tahun_ajaran']===$tahun&&$a['semester']===$semester),'jenis'))):['UTS','UAS'];
$noteLocked=false;$editVersion=rcn_version(null);
$target=($input['target']??'')==='siswa'?'siswa':'kelas';$sid=$target==='siswa'&&is_scalar($input['siswa_id']??null)?(int)$input['siswa_id']:0;
try{
    if($_SERVER['REQUEST_METHOD']==='POST')foreach(['kelas_id','tahun_ajaran','semester','jenis'] as $field)if(!isset($input[$field])||!is_scalar($input[$field])||(string)$input[$field]==='')throw new RuntimeException('Kelas dan periode catatan wajib dipilih.');
    if(isset($input['target'])&&(!is_string($input['target'])||!in_array($input['target'],['siswa','kelas'],true)))throw new RuntimeException('Target catatan tidak valid.');
    if(!rcn_ready($db))throw new RuntimeException('Fitur memerlukan migrasi database/2026_11_30_rapor_catatan.sql. Data catatan lama tetap tersimpan.');
    if(!in_array($semester,['Ganjil','Genap'],true)||!in_array($jenis,['UTS','UAS'],true))throw new RuntimeException('Semester atau jenis rapor tidak valid.');
    if(!preg_match('/^\d{4}\/\d{4}$/',$tahun))throw new RuntimeException('Buka Catatan Wali Kelas dari kelas dan semester yang dipilih pada rapor.');
    if((int)$_SESSION['role_id']===1)$classes=$db->query('SELECT id,nama_kelas FROM kelas ORDER BY nama_kelas')->fetchAll();
    else{$q=$db->prepare('SELECT DISTINCT k.id,k.nama_kelas FROM kelas k JOIN rapor_administrasi a ON a.kelas_id=k.id JOIN guru g ON g.id=a.wali_guru_id WHERE g.user_id=? AND a.tahun_ajaran=? AND a.semester=? ORDER BY k.nama_kelas');$q->execute([$_SESSION['user_id'],$tahun,$semester]);$classes=$q->fetchAll();}
    rapor_assignment_assert($db,$kelas,$tahun,$semester,$jenis);
    rcn_access($db,(int)$_SESSION['user_id'],$kelas,$tahun,$semester,$jenis);
    if(rapor_is_teacher()){$ids=array_column(rapor_assignment_choices(rapor_teacher_assignments($db),$tahun,$semester,$jenis),'id');$classes=array_values(array_filter($classes,static fn($c)=>in_array((int)$c['id'],$ids,true)));}
    $q=$db->prepare('SELECT id,nama_lengkap FROM siswa WHERE kelas_id=? ORDER BY nama_lengkap,id');$q->execute([$kelas]);$students=$q->fetchAll();
    if($target==='siswa'&&$sid&&!in_array($sid,array_map('intval',array_column($students,'id')),true))throw new RuntimeException('Siswa bukan anggota kelas yang diampu.');
    $allowed=true;
    $row=rcn_load($db,$kelas,$tahun,$semester,$sid);$note=$row['catatan']??'';$editVersion=rcn_version($row);
    if($target==='siswa'&&$sid&&$row===null){$q=$db->prepare('SELECT catatan_wali_kelas FROM rapor WHERE kelas_id=? AND tahun_ajaran=? AND semester=? AND jenis=? AND siswa_id=? ORDER BY updated_at DESC,id DESC LIMIT 1');$q->execute([$kelas,$tahun,$semester,$jenis,$sid]);$note=$q->fetchColumn()?:'';}
    foreach(['UTS','UAS'] as $lockType)if(!empty(rapor_admin_load($db,$kelas,$tahun,$semester,$lockType)['terkunci']))$noteLocked=true;
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if(is_string($input['catatan']??null))$note=$input['catatan'];
        $editVersion=is_string($input['version']??null)?$input['version']:'';
        if(!is_string($_POST['csrf_token']??null)||!verify_csrf($_POST['csrf_token'])){http_response_code(403);throw new RuntimeException('Sesi formulir tidak valid.');}
        if($target==='siswa'&&!$sid)throw new RuntimeException('Pilih siswa terlebih dahulu.');
        rcn_save($db,['kelas_id'=>$kelas,'tahun_ajaran'=>$tahun,'semester'=>$semester,'jenis'=>$jenis,'target'=>$target,'siswa_id'=>$sid,'catatan'=>$input['catatan']??''],(int)$_SESSION['user_id'],$editVersion);
        $success='Catatan berhasil disimpan.';$row=rcn_load($db,$kelas,$tahun,$semester,$sid);$note=$row['catatan'];$editVersion=rcn_version($row);
    }
}catch(Throwable $e){if(!$allowed)http_response_code(403);elseif(str_contains($e->getMessage(),'sudah berubah'))http_response_code(409);if($e instanceof PDOException){error_log('Catatan rapor: '.$e->getMessage());$error='Catatan belum dapat dimuat.';}else $error=$e->getMessage();}
$context=['kelas_id'=>$kelas,'tahun_ajaran'=>$tahun,'semester'=>$semester,'jenis'=>$jenis];
require __DIR__.'/header.php';require __DIR__.'/sidebar.php';
?>
<link rel="stylesheet" href="../assets/css/rapor-form.css?v=15">
<link rel="stylesheet" href="../assets/css/rapor-workspace.css?v=12">
<div id="page-content-wrapper" class="rapor-workspace rapor-sheet-ui rapor-notes-page">
<nav class="navbar top-navbar px-4 py-3"><h5 class="fw-bold mb-0">Catatan Wali Kelas</h5></nav>
<main class="container-fluid rapor-content">
<section class="rapor-header-panel"><div class="rapor-intro"><div><h1><i class="fa-regular fa-pen-to-square rapor-title-icon" aria-hidden="true"></i> Catatan wali kelas</h1><p>Kelola catatan pribadi siswa dan catatan umum kelas.</p></div><span class="rapor-paper"><i class="fa-regular fa-calendar" aria-hidden="true"></i> <?= sanitize($tahun.' · '.$semester) ?></span></div><div class="rapor-quick-actions"><a class="btn btn-outline-secondary" href="rapor.php?<?= sanitize(http_build_query($context+['step'=>'attendance'])) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Kembali ke rapor</a></div></section>
<?php if(!$allowed): ?>
<section class="rapor-notes-access" aria-labelledby="notes-access-title"><span class="notes-access-icon"><i class="fa-solid fa-lock" aria-hidden="true"></i></span><h2 id="notes-access-title">Catatan belum dapat dibuka</h2><p role="alert"><?= sanitize($error) ?></p>
<?php if(str_contains($error,'belum ditugaskan')): ?><div class="notes-access-steps"><strong>Aktifkan penugasan wali kelas</strong><ol><li>Hubungi admin untuk membuka pengaturan kelas pada menu Rapor Siswa.</li><li>Minta admin memilih nama Anda sebagai wali kelas untuk kelas dan semester ini.</li><li>Setelah disimpan, buka kembali halaman catatan.</li></ol></div><?php endif ?>
<a class="btn btn-primary" href="rapor.php?<?= sanitize(http_build_query($context+['step'=>'attendance'])) ?>">Kembali ke kehadiran &amp; catatan <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></section>
<?php else: ?>
<?php if($error): ?><div class="alert alert-danger" role="alert"><?= sanitize($error) ?></div><?php endif ?>
<?php if($noteLocked): ?><div class="alert alert-info" id="rapor-locked-notice">Catatan semester ini terkunci karena rapor UTS atau UAS dikunci admin. Buka kunci rapor sebelum mengedit catatan yang dipakai bersama.</div><?php endif ?>
<?php if($success): ?><div class="alert alert-success" role="status"><i class="fa-solid fa-circle-check me-2" aria-hidden="true"></i><?= sanitize($success) ?></div><?php endif ?>
<div class="rapor-notes-layout"><div class="rapor-notes-main">
<section class="card notes-target-card"><div class="notes-card-title"><span>1</span><div><h2>Pilih penerima catatan</h2><p>Tentukan kelas dan target sebelum menulis.</p></div></div><div class="card-body"><form method="get" class="row g-3" id="notes-target-form">
<div class="col-md-4"><label class="form-label" for="note-year">Tahun ajaran</label><select id="note-year" name="tahun_ajaran" class="form-select"><?php foreach($years as $year): ?><option <?= $year===$tahun?'selected':'' ?>><?= sanitize($year) ?></option><?php endforeach ?></select></div>
<div class="col-md-4"><label class="form-label" for="note-semester">Semester</label><select id="note-semester" name="semester" class="form-select"><?php foreach($semesters as $value): ?><option <?= $value===$semester?'selected':'' ?>><?= $value ?></option><?php endforeach ?></select></div>
<div class="col-md-4"><label class="form-label" for="note-type">Jenis rapor yang dibuka</label><select id="note-type" name="jenis" class="form-select"><?php foreach($types as $value): ?><option <?= $value===$jenis?'selected':'' ?>><?= $value ?></option><?php endforeach ?></select></div>
<div class="col-md-6"><label class="form-label" for="note-class">Kelas yang diampu</label><select id="note-class" name="kelas_id" class="form-select"><?php foreach($classes as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$c['id']===$kelas?'selected':'' ?>><?= sanitize($c['nama_kelas']) ?></option><?php endforeach ?></select></div>
<div class="col-md-6"><label class="form-label" for="note-target">Target catatan</label><select id="note-target" name="target" class="form-select"><option value="kelas" <?= $target==='kelas'?'selected':'' ?>>Seluruh Kelas</option><option value="siswa" <?= $target==='siswa'?'selected':'' ?>>Satu Siswa</option></select></div>
<div class="col-12" id="note-student-field" <?= $target==='kelas'?'hidden':'' ?>><label class="form-label" for="note-student">Nama siswa</label><select id="note-student" name="siswa_id" class="form-select" <?= $target==='kelas'?'disabled':'' ?>><option value="0">Pilih siswa</option><?php foreach($students as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)$s['id']===$sid?'selected':'' ?>><?= sanitize($s['nama_lengkap']) ?></option><?php endforeach ?></select></div>
<div class="col-12 notes-target-action"><button class="btn btn-outline-primary"><i class="fa-regular fa-folder-open" aria-hidden="true"></i> Buka catatan</button></div></form></div></section>
<section class="card notes-editor-card"><div class="notes-card-title"><span>2</span><div><h2><?= $target==='kelas'?'Catatan umum kelas':'Catatan pribadi siswa' ?></h2><p><?= $target==='kelas'?'Ditampilkan untuk seluruh siswa, menggantikan tampilan catatan pribadi selama catatan umum terisi.':'Digunakan untuk siswa ini ketika catatan umum kelas kosong.' ?></p></div></div><div class="card-body">
<?php if($target==='kelas'||$sid): ?><form method="post"><?php foreach($context+['target'=>$target,'siswa_id'=>$sid,'csrf_token'=>$_SESSION['csrf_token'],'version'=>$editVersion] as $key=>$value): ?><input type="hidden" name="<?= $key ?>" value="<?= sanitize((string)$value) ?>"><?php endforeach ?>
<?php $recipient='Seluruh kelas';if($target==='siswa')foreach($students as $s)if((int)$s['id']===$sid)$recipient=$s['nama_lengkap']; ?>
<div class="notes-recipient"><i class="fa-solid <?= $target==='kelas'?'fa-users':'fa-user-graduate' ?>" aria-hidden="true"></i><strong><?= sanitize($recipient) ?></strong><span><?= sanitize($tahun.' / '.$semester) ?></span></div>
<label class="form-label" for="note-text">Isi catatan</label><textarea <?= $noteLocked?'disabled':'' ?> class="form-control" id="note-text" name="catatan" maxlength="4000" rows="7" placeholder="Tuliskan perkembangan, apresiasi, atau saran untuk siswa..." aria-describedby="note-counter"><?= sanitize($note) ?></textarea><div class="notes-editor-meta"><span>Ditampilkan pada rapor UTS dan UAS semester ini.</span><span id="note-counter" aria-live="polite"><?= mb_strlen($note) ?> / 4000</span></div>
<div class="notes-savebar"><p><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Catatan untuk target lain tetap dipertahankan.</p><button class="btn btn-primary" <?= $noteLocked?'disabled':'' ?>><i class="fa-regular fa-floppy-disk" aria-hidden="true"></i> Simpan catatan</button></div></form>
<?php else: ?><div class="notes-editor-empty"><i class="fa-solid fa-user-graduate" aria-hidden="true"></i><strong>Pilih siswa terlebih dahulu</strong><p>Pilih nama siswa pada bagian penerima, lalu klik Buka catatan.</p></div><?php endif ?></div></section>
</div><aside class="notes-guide"><span class="notes-guide-icon"><i class="fa-regular fa-lightbulb" aria-hidden="true"></i></span><h2>Catatan mana yang tampil?</h2><div><strong>Catatan umum kelas</strong><p>Didahulukan untuk seluruh siswa jika terisi.</p></div><div><strong>Catatan pribadi siswa</strong><p>Dipakai ketika catatan umum kelas kosong.</p></div><p class="notes-guide-tip">Kosongkan catatan umum kelas untuk kembali menampilkan catatan pribadi. Catatan pribadi tetap tersimpan.</p><div class="notes-guide-period"><i class="fa-regular fa-calendar" aria-hidden="true"></i> <?= sanitize($tahun.' · Semester '.$semester) ?><small>Catatan tidak terbawa ke semester lain.</small></div></aside></div>
<?php endif ?></main>
<script>
(()=>{const form=document.getElementById('notes-target-form');if(!form)return;const target=document.getElementById('note-target'),field=document.getElementById('note-student-field'),student=document.getElementById('note-student');
const open=()=>form.requestSubmit();
target.addEventListener('change',()=>{const personal=target.value==='siswa';field.hidden=!personal;student.disabled=!personal;if(!personal)student.value='0';open();});
student.addEventListener('change',open);document.getElementById('note-class').addEventListener('change',()=>{student.value='0';open();});
for(const [id,reset] of [['note-year',['note-semester','note-type','note-class','note-student']],['note-semester',['note-type','note-class','note-student']],['note-type',['note-class','note-student']]])document.getElementById(id).addEventListener('change',()=>{reset.forEach(name=>document.getElementById(name).disabled=true);open();});
const text=document.getElementById('note-text'),counter=document.getElementById('note-counter');text?.addEventListener('input',()=>{counter.textContent=Array.from(text.value).length+' / 4000';});})();
</script>
<?php if($allowed&&!$noteLocked): ?><script type="application/json" id="rapor-autosave-config"><?= json_encode(['endpoint'=>'rapor_autosave.php','context'=>$context],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script><script src="../assets/js/rapor-autosave.js?v=1" defer></script><?php endif ?>
<?php require __DIR__.'/footer.php'; ?>
