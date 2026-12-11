<?php
require_once __DIR__.'/rapor_pkl.php';
require_once __DIR__.'/rapor_pkl_import.php';
$importPreview=null;$importToken='';
$db=Database::getInstance();$user=(int)$_SESSION['user_id'];$actor=pkl_actor($db,$user);$admin=(int)$actor['role_id']===1;$ready=pkl_ready($db);$error='';$assignment=null;$report=null;$student=null;$roster=[];$reports=[];$list=[];$id=0;$sid=0;$bulkPreview=null;$bulkToken='';$classState=null;$reviewed=false;
foreach(['pkl_bulk_previews','pkl_review_previews','pkl_import_previews'] as $key){$_SESSION[$key]??=[];foreach($_SESSION[$key] as $token=>$entry)if(($entry['expires']??0)<time())unset($_SESSION[$key][$token]);}
header('Cache-Control: private, no-store');
try{
    if($ready&&$_SERVER['REQUEST_METHOD']==='GET'&&($_GET['download']??'')==='pkl_template'){
        $a=pkl_assignment($db,pkl_id($_GET['penugasan_id']??null),$user);$xlsx=pki_xlsx(pki_rows($db,$a));
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename="template-rapor-pkl-'.$a['id'].'.xlsx"');echo $xlsx;exit;
    }
    if($ready&&$_SERVER['REQUEST_METHOD']==='POST'){
        if(!is_string($_POST['csrf_token']??null)||!verify_csrf($_POST['csrf_token'])){http_response_code(403);throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.');}
        $action=pkl_text($_POST,'action',20,true);$stay=false;
        if(in_array($action,['assignment','lock','unlock'],true)){$id=pkl_admin_save($db,$user,$_POST);$_SESSION['pkl_success']='Pengaturan rapor PKL disimpan.';}
        elseif($action==='prepare'){$id=pkl_id($_POST['penugasan_id']??null);$count=pkl_prepare($db,$user,$id);$_SESSION['pkl_success']=$count.' draf PKL baru disiapkan. Draf lama tetap dipertahankan.';}
        elseif($action==='save'){$rid=pkl_save($db,$user,$_POST);$id=pkl_id($_POST['penugasan_id']);$sid=pkl_id($_POST['siswa_id']);$_SESSION['pkl_success']='Rapor PKL tersimpan. Periksa pratinjau sebelum mencetak.';}
        elseif($action==='import_preview'){
            $id=pkl_id($_POST['penugasan_id']??null);pkl_assignment($db,$id,$user,true);$upload=$_FILES['excel']??[];
            if(($upload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file($upload['tmp_name']??'')||strtolower(pathinfo($upload['name']??'',PATHINFO_EXTENSION))!=='xlsx')throw new RuntimeException('Unggah file template Excel .xlsx (maksimal 5 MB).');
            $path=$upload['tmp_name'];if(file_get_contents($path,false,null,0,4)!=="PK\x03\x04")throw new RuntimeException('Isi file harus berupa Excel .xlsx.');
            $book=ni_read_excel($path);$importPreview=pki_plan($db,$user,$id,$book['rows'],pkl_text($_POST,'mode',10,true));$importToken=bin2hex(random_bytes(24));
            if(count($_SESSION['pkl_import_previews'])>=5)array_shift($_SESSION['pkl_import_previews']);$_SESSION['pkl_import_previews'][$importToken]=['plan'=>$importPreview,'expires'=>time()+1800];$stay=true;
        }elseif($action==='import_apply'){
            $id=pkl_id($_POST['penugasan_id']??null);$token=pkl_text($_POST,'preview_token',48,true);$entry=$_SESSION['pkl_import_previews'][$token]??null;
            if(!$entry||$entry['expires']<time()||$entry['plan']['assignment']!==$id)throw new RuntimeException('Pratinjau impor kedaluwarsa atau tidak sesuai. Unggah ulang Excel.');
            $count=pkl_bulk_commit($db,$user,$entry['plan']);unset($_SESSION['pkl_import_previews'][$token]);$_SESSION['pkl_success']='Impor rapor PKL berhasil untuk '.$count.' siswa.';
        }
        elseif($action==='bulk_preview'){
            $bulkPreview=pkl_bulk_plan($db,$user,$_POST);$id=$bulkPreview['assignment'];$bulkToken=bin2hex(random_bytes(24));if(count($_SESSION['pkl_bulk_previews'])>=5)array_shift($_SESSION['pkl_bulk_previews']);$_SESSION['pkl_bulk_previews'][$bulkToken]=['plan'=>$bulkPreview,'expires'=>time()+1800];$stay=true;
        }elseif($action==='bulk_apply'){
            $token=pkl_text($_POST,'preview_token',48,true);$entry=$_SESSION['pkl_bulk_previews'][$token]??null;$id=pkl_id($_POST['penugasan_id']??null);
            if(!$entry||$entry['expires']<time()||$entry['plan']['assignment']!==$id)throw new RuntimeException('Pratinjau data bersama tidak sesuai atau kedaluwarsa. Buat pratinjau ulang.');
            $count=pkl_bulk_commit($db,$user,$entry['plan']);unset($_SESSION['pkl_bulk_previews'][$token]);$_SESSION['pkl_success']='Data bersama diterapkan ke '.$count.' siswa. Nilai siswa tetap dipertahankan.';
        }elseif($action==='review'){
            $token=pkl_text($_POST,'preview_token',48,true);$entry=$_SESSION['pkl_review_previews'][$token]??null;$id=pkl_id($_POST['penugasan_id']??null);
            if(!$entry||$entry['expires']<time()||$entry['user']!==$user||$entry['assignment']!==$id)throw new RuntimeException('Pratinjau pemeriksaan tidak sesuai atau kedaluwarsa. Buka ulang pratinjau kelas.');
            pkl_review_confirm($db,$user,$id,$entry['fingerprint']);unset($_SESSION['pkl_review_previews'][$token]);$_SESSION['pkl_success']='Pemeriksaan admin tersimpan. Rapor dapat dikunci selama data tidak berubah.';
        }
        else throw new RuntimeException('Aksi tidak valid.');
        if(!$stay)redirect('rapor_pkl.php?'.http_build_query(['penugasan_id'=>$id,'step'=>max(1,min(5,(int)($_POST['wizard_step']??2)))]+($sid?['siswa_id'=>$sid]:[])));
    }
}catch(PklAccessDenied $e){http_response_code(403);$error=$e->getMessage();}catch(Throwable $e){if($e instanceof PDOException){error_log('Rapor PKL: '.$e->getMessage());$error='Data belum dapat disimpan. Muat ulang halaman dan coba kembali.';}else $error=$e->getMessage();}
if($ready){
    $sql='SELECT a.*,k.nama_kelas,g.nama_lengkap nama_wali_kelas FROM rapor_pkl_penugasan a JOIN kelas k ON k.id=a.kelas_id JOIN guru g ON g.id=a.wali_guru_id';$args=[];
    if(!$admin){$sql.=' WHERE a.wali_guru_id=? AND a.aktif=1';$args[]=(int)$actor['guru_id'];}$sql.=' ORDER BY a.tahun_ajaran DESC,a.semester,k.nama_kelas';$q=$db->prepare($sql);$q->execute($args);$list=$q->fetchAll();
    try{
        $raw=$_SERVER['REQUEST_METHOD']==='POST'?($_POST['penugasan_id']??0):($_GET['penugasan_id']??(!$admin?($list[0]['id']??0):0));$id=pkl_id($raw,true);
        if($id){$assignment=pkl_assignment($db,$id,$user);$q=$db->prepare('SELECT id,nama_lengkap,nis FROM siswa WHERE kelas_id=? ORDER BY nama_lengkap,id');$q->execute([$assignment['kelas_id']]);$roster=$q->fetchAll();
            foreach($roster as $s){$r=pkl_load($db,$id,(int)$s['id']);if($r){$r['payload']=pkl_apply_fixed_teachers($r['payload'],$assignment);$reports[(int)$s['id']]=$r;}}
            $sid=pkl_id($_SERVER['REQUEST_METHOD']==='POST'?($_POST['siswa_id']??0):($_GET['siswa_id']??0),true);
            if($sid){foreach($roster as $s)if((int)$s['id']===$sid)$student=$s;if(!$student)throw new PklAccessDenied('Siswa bukan anggota kelas PKL yang dipilih.');$report=$reports[$sid]??null;}
        }
    }catch(PklAccessDenied $e){http_response_code(403);$error=$e->getMessage();$assignment=null;$student=null;}catch(Throwable $e){$error=$error?:'Kelas atau siswa tidak dapat dimuat.';}
}
$teachers=$db->query('SELECT id,nama_lengkap FROM guru ORDER BY nama_lengkap')->fetchAll();
$classes=$admin?array_values(array_filter($db->query('SELECT * FROM kelas ORDER BY nama_kelas')->fetchAll(),'pkl_is_eleven')):[];
$eligibleWali=$admin?$db->query('SELECT g.id,g.nama_lengkap FROM guru g JOIN users u ON u.id=g.user_id WHERE u.role_id=2 AND u.is_active=1 ORDER BY g.nama_lengkap')->fetchAll():[];
if($assignment){$classState=pkl_class_state($db,$assignment);$reviewed=pkl_has_review($db,$assignment,$classState);}
$wizardStep=(int)($_POST['wizard_step']??$_GET['step']??($student?3:($assignment?2:1)));
if($wizardStep<1||$wizardStep>5)$wizardStep=1;
$success=$_SESSION['pkl_success']??'';unset($_SESSION['pkl_success']);
require __DIR__.'/header.php';require __DIR__.'/sidebar.php';
$hidden=static function(array $fields=[]):void{foreach(['csrf_token'=>$_SESSION['csrf_token']]+$fields as $k=>$v)echo '<input type="hidden" name="'.sanitize($k).'" value="'.sanitize((string)$v).'">';};
?>
<link rel="stylesheet" href="../assets/css/rapor-pkl.css?v=7">
<?php if(!$admin): ?><link rel="stylesheet" href="../assets/css/rapor-pkl-teacher.css?v=2"><?php endif ?>
<div id="page-content-wrapper" class="pkl-workspace <?= !$admin?'pkl-teacher-workspace':'' ?>"><nav class="navbar top-navbar px-4 py-3"><h1 class="h5 mb-0"><i class="fa-solid fa-briefcase me-2" aria-hidden="true"></i>Rapor PKL</h1><span class="pkl-paper-label">F4 &middot; 1 lembar per siswa</span></nav><main class="container-fluid p-3 p-md-4" data-pkl-wizard data-step="<?= $wizardStep ?>" data-assignment="<?= $assignment?'1':'0' ?>">
<header class="pkl-intro"><h2><?= $admin?'Penugasan rapor PKL':'Pengisian rapor PKL' ?></h2><p><?= $admin?'Pilih kelas 11, periode, dan wali kelas yang bertugas.':'Isi rapor sesuai kelas dan periode yang ditugaskan admin.' ?></p></header>
<?php if($error): ?><div class="alert alert-danger" role="alert"><?= sanitize($error) ?></div><?php endif ?><?php if($success): ?><div class="alert alert-success" role="status"><?= sanitize($success) ?></div><?php endif ?>
<?php if(!$ready): ?><div class="alert alert-warning">Penyimpanan rapor PKL belum tersedia. Hubungi admin untuk mengaktifkan modul PKL.</div><?php else: ?>
<?php if($admin): require __DIR__.'/rapor_pkl_admin_view.php';endif ?>
<<?= $admin?'section':'details' ?> class="card mb-4 pkl-assignment-picker" <?= !$admin&&!$assignment?'open':'' ?>><?php if(!$admin): ?><summary><span><i class="fa-solid fa-sliders" aria-hidden="true"></i> Ganti kelas / periode PKL</span><?php if($assignment): ?><small><?= sanitize($assignment['nama_kelas'].' ? '.$assignment['semester'].' / '.$assignment['tahun_ajaran']) ?></small><?php endif ?></summary><?php endif ?><div class="card-body"><h2 class="h6">Daftar penugasan PKL</h2><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Kelas / periode</th><th>Wali kelas</th><th>Status</th><th>Aksi</th></tr></thead><tbody><?php foreach($list as $a): ?><tr><th scope="row"><?= sanitize($a['nama_kelas']) ?><small><?= sanitize($a['semester'].' / '.$a['tahun_ajaran']) ?></small></th><td><?= sanitize($a['nama_wali_kelas']) ?></td><td><?= $a['aktif']?($a['terkunci']?'Dikunci':'Terbuka'):'Tidak aktif' ?></td><td><a class="btn btn-outline-primary btn-sm" href="?penugasan_id=<?= (int)$a['id'] ?>"><?= $admin?'Atur / buka kelas':'Buka kelas' ?></a></td></tr><?php endforeach ?><?php if(!$list): ?><tr><td colspan="4">Belum ada penugasan PKL<?= !$admin?' untuk akun Anda':'' ?>.</td></tr><?php endif ?></tbody></table></div></div></<?= $admin?'section':'details' ?>>
<?php if($assignment): ?>
<section class="card mb-4 pkl-class-panel"><div class="card-body"><div class="pkl-section-heading"><div><h2 class="h5"><?= sanitize($assignment['nama_kelas']) ?></h2><p><?= sanitize($assignment['semester'].' / '.$assignment['tahun_ajaran'].' · '.$assignment['nama_wali_kelas']) ?></p></div><a class="btn btn-primary" href="rapor_pkl_cetak.php?penugasan_id=<?= $id ?>"><i class="fa-solid fa-print me-2" aria-hidden="true"></i>Cetak / PDF satu kelas</a></div>
<?php if($assignment['terkunci']): ?><p class="alert alert-info">Rapor PKL dikunci admin. Pengisian dihentikan; pratinjau dan cetak tetap tersedia.</p><?php endif ?>
<div class="pkl-publication">Tanggal penerbitan dari admin: <strong><?= $assignment['tanggal_terbit']?sanitize(date('d/m/Y',strtotime($assignment['tanggal_terbit']))):'Belum ditetapkan' ?></strong></div>
<div class="pkl-readiness" aria-label="Kesiapan rapor PKL"><div><strong><?= $classState['complete'] ?> / <?= $classState['total'] ?></strong><span>rapor lengkap</span></div><div><strong><?= $classState['saved'] ?></strong><span>draf tersimpan</span></div><div><strong><?= $assignment['terkunci']?'Dikunci':($reviewed?'Sudah diperiksa':'Belum diperiksa') ?></strong><span>pemeriksaan admin</span></div></div>
<?php if(!$assignment['tanggal_terbit']): ?><p class="pkl-readiness-note">Tanggal penerbitan belum ditetapkan admin.</p><?php endif ?>
<?php if($admin&&!$assignment['terkunci']): ?><p class="pkl-help">Sebelum mengunci, buka <a href="rapor_pkl_cetak.php?penugasan_id=<?= $id ?>">pratinjau satu kelas</a> lalu tandai pemeriksaan selesai. Perubahan data membatalkan hasil pemeriksaan sebelumnya.</p><?php endif ?>
<?php require __DIR__.'/rapor_pkl_import_view.php'; ?>
<form method="post" class="mb-3"><?php $hidden(['action'=>'prepare','penugasan_id'=>$id]); ?><button class="btn btn-outline-secondary" <?= $assignment['terkunci']||!$assignment['aktif']?'disabled':'' ?>>Siapkan draf satu kelas</button></form>
<div class="table-responsive pkl-roster-table" tabindex="0" role="region" aria-label="Daftar siswa dan kesiapan rapor PKL"><table class="table align-middle"><thead><tr><th>Siswa</th><th>Status rapor PKL</th><th>Aksi</th></tr></thead><tbody><?php foreach($roster as $s): $r=$reports[(int)$s['id']]??null; ?><tr><th scope="row"><?= sanitize($s['nama_lengkap']) ?><small>NIS <?= sanitize($s['nis']??'') ?></small></th><td><?= !$r?'Belum disimpan':(pkl_complete($r)?'Lengkap':'Draf belum lengkap') ?><?php if($classState['missing'][(int)$s['id']]): ?><details class="pkl-missing"><summary><?= count($classState['missing'][(int)$s['id']]) ?> isian perlu dilengkapi</summary><ul><?php foreach($classState['missing'][(int)$s['id']] as $issue): ?><li><?= sanitize($issue) ?></li><?php endforeach ?></ul></details><?php endif ?></td><td><div class="pkl-row-actions"><a class="btn btn-outline-primary btn-sm" href="?penugasan_id=<?= $id ?>&amp;siswa_id=<?= (int)$s['id'] ?>#pkl-editor"><?= $assignment['terkunci']?'Lihat':'Isi / edit' ?></a><?php if($r): ?><a class="btn btn-primary btn-sm" href="rapor_pkl_cetak.php?id=<?= (int)$r['id'] ?>"><i class="fa-solid fa-print me-1" aria-hidden="true"></i>Cetak siswa</a><?php endif ?></div></td></tr><?php endforeach ?><?php if(!$roster): ?><tr><td colspan="3">Belum ada siswa di kelas ini.</td></tr><?php endif ?></tbody></table></div></div></section>
<?php require __DIR__.'/rapor_pkl_bulk_view.php'; ?>
<?php if($student):require __DIR__.'/rapor_pkl_editor_view.php';endif ?>
<?php endif;endif ?><script src="../assets/js/rapor-pkl-wizard.js?v=3" defer></script></main></div><?php require __DIR__.'/footer.php'; ?>
