<?php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helper.php';
check_access([2]);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf_token'] ?? '')) { http_response_code(403); exit('Permintaan tidak sah.'); }
$db=Database::getInstance();
$stmt=$db->prepare('SELECT id FROM guru WHERE user_id=?');$stmt->execute([$_SESSION['user_id']]);$guru_id=(int)$stmt->fetchColumn();
$pengajaran_id=(int)($_POST['pengajaran_id']??0);$action=$_POST['action']??'';
$stmt=$db->prepare('SELECT id FROM pengajaran WHERE id=? AND guru_id=?');$stmt->execute([$pengajaran_id,$guru_id]);
if(!$stmt->fetchColumn()){http_response_code(403);exit('Pengajaran bukan milik Anda.');}
$back='rekap_nilai_guru.php?pengajaran_id='.$pengajaran_id;
try {
 if($action==='save_period'){
   require_once __DIR__.'/../includes/rekap_akademik.php';
   $jenis=is_string($_POST['jenis']??null)?$_POST['jenis']:'';
   $back.='&jenis_capaian='.ra_jenis($jenis).'#capaianPenilaian';
   ra_save($db,$guru_id,$pengajaran_id,(int)($_POST['siswa_id']??0),$jenis,$_POST['nilai_periode']??'',$_POST['deskripsi']??'');
   $_SESSION['flash_success']='Nilai dan deskripsi capaian '.$jenis.' berhasil disimpan dan tersedia bagi admin.';
 } elseif(in_array($action,['add','update'],true)){
   require_once __DIR__.'/../includes/komponen_bobot_guru.php';
   $count=kbg_save($db,$guru_id,$pengajaran_id,$action,(int)($_POST['id']??0),is_string($_POST['nama_komponen']??null)?trim($_POST['nama_komponen']):'',(float)($_POST['bobot']??0));
   $_SESSION['flash_success']='Bobot komponen diterapkan ke '.$count.' pengajaran Anda pada tahun ajaran dan semester yang sama. Nilai siswa tetap dipertahankan.';
 } elseif($action==='delete'){
   require_once __DIR__.'/../includes/komponen_penilaian_tools.php';
   kp_delete_empty($db,$guru_id,$pengajaran_id,(int)($_POST['id']??0));
   $_SESSION['flash_success']='Komponen kosong berhasil dihapus. Sesuaikan kembali total bobot hingga 100%.';
 } elseif($action==='save_settings'){
   $kkm=(float)($_POST['kkm']??0);if($kkm<1||$kkm>100)throw new RuntimeException('KKM harus berada di antara 1 sampai 100.');
   $stmt=$db->prepare('UPDATE pengajaran SET kkm=? WHERE id=? AND guru_id=?');$stmt->execute([$kkm,$pengajaran_id,$guru_id]);
   $_SESSION['flash_success']='Pengaturan KKM berhasil disimpan.';
 } elseif($action==='save_note'){
   $siswa_id=(int)($_POST['siswa_id']??0);$catatan=trim($_POST['catatan']??'');
   $stmt=$db->prepare('SELECT COUNT(*) FROM siswa s JOIN pengajaran p ON p.kelas_id=s.kelas_id WHERE s.id=? AND p.id=? AND p.guru_id=?');$stmt->execute([$siswa_id,$pengajaran_id,$guru_id]);
   if(!$stmt->fetchColumn())throw new RuntimeException('Siswa tidak ditemukan pada kelas ini.');
   if($catatan===''){$db->prepare('DELETE FROM catatan_siswa_pengajaran WHERE pengajaran_id=? AND siswa_id=?')->execute([$pengajaran_id,$siswa_id]);}
   else{$stmt=$db->prepare('INSERT INTO catatan_siswa_pengajaran(pengajaran_id,siswa_id,catatan) VALUES(?,?,?) ON DUPLICATE KEY UPDATE catatan=VALUES(catatan)');$stmt->execute([$pengajaran_id,$siswa_id,$catatan]);}
   $_SESSION['flash_success']='Catatan siswa berhasil disimpan.';
 } elseif($action==='save_scores'){
   require_once __DIR__.'/../includes/penilaian_override.php';
   po_save($db,$guru_id,$pengajaran_id,$_POST['nilai']??[],$_POST['sumber']??[]);
   $_SESSION['flash_success']='Nilai dan pilihan otomatis/manual berhasil disimpan.';
 } else throw new RuntimeException('Aksi tidak valid.');
} catch(Throwable $e){if($db->inTransaction())$db->rollBack();$_SESSION['flash_error']=$e->getMessage();}
redirect($back);
