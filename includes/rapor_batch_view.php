<?php
// Template context supplied by rapor_page.php before this file is included.
/** @var PDO $db */
/** @var int $kelas */
/** @var string $tahun */
/** @var string $semester */
/** @var string $jenis */
/** @var array|null $posted */
/** @var array $students */
/** @var array $savedByStudent */
require_once __DIR__.'/rapor_ekstrakurikuler.php';
require_once __DIR__.'/rapor_tools.php';
require_once __DIR__.'/rapor_identity_fields.php';
$q=$db->prepare('SELECT p.id,m.nama_mapel,g.nama_lengkap nama_guru FROM pengajaran p JOIN mapel m ON m.id=p.mapel_id JOIN guru g ON g.id=p.guru_id WHERE p.kelas_id=? AND p.tahun_ajaran=? AND p.semester=? ORDER BY m.nama_mapel,g.nama_lengkap');$q->execute([$kelas,$tahun,$semester]);$batchSubjects=$q->fetchAll();
$batchContext=['csrf_token'=>$_SESSION['csrf_token'],'kelas_id'=>$kelas,'tahun_ajaran'=>$tahun,'semester'=>$semester,'jenis'=>$jenis];
$adminDefaults=rapor_admin_load($db,$kelas,$tahun,$semester,$jenis)??[];
$prepareVersions=[];$prepareSubjects=[];
foreach($savedByStudent as $saved){$existing=rapor_load($db,(int)$saved['id']);if(!$existing)continue;$prepareVersions[(int)$existing['id']]=rapor_version($existing);foreach($existing['mapel'] as $m)if($m['pengajaran_id'])$prepareSubjects[]=(string)$m['pengajaran_id'];if(count($prepareVersions)===1)foreach(['nama_wali_kelas','tanggal_terbit'] as $key)if(empty($adminDefaults[$key]))$adminDefaults[$key]=$existing[$key]??'';}
$batchValue=static fn($key)=>is_string($posted[$key]??null)?$posted[$key]:(string)($adminDefaults[$key]??'');

$q=$db->prepare('SELECT DISTINCT e.nama_kegiatan FROM rapor_ekstrakurikuler e JOIN rapor r ON r.id=e.rapor_id WHERE r.kelas_id=? AND r.tahun_ajaran=? AND r.semester=? AND r.jenis=? ORDER BY e.nama_kegiatan');$q->execute([$kelas,$tahun,$semester,$jenis]);
$batchExtraNames=rapor_ekstra_names($q->fetchAll());
if(($posted['batch_action']??'')==='extras'&&is_string($posted['extras_payload']??null)){
    $retryRows=json_decode($posted['extras_payload'],true);
    if(is_array($retryRows))foreach($retryRows as $retryRow)if(is_array($retryRow)&&is_array($retryRow['grades']??null))foreach(array_keys($retryRow['grades']) as $retryName)if(is_string($retryName)&&mb_strlen($retryName)<=150&&!in_array($retryName,$batchExtraNames,true))$batchExtraNames[]=$retryName;
}
$batchExtraNames=rapor_ekstra_names(array_map(static fn($name)=>['nama_kegiatan'=>$name],$batchExtraNames));
?>

<section class="card mb-4 rapor-batch" id="rapor-prepare"><div class="card-body">
<div class="rapor-section-title"><span class="rapor-section-number"><i class="fa-solid fa-file-pen" aria-hidden="true"></i></span><div><h2>Siapkan rapor kelas</h2><p>Pilih mata pelajaran dan isi data yang berlaku untuk seluruh kelas.</p></div></div>
<p class="rapor-note"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> Nilai diambil dari rekap setiap siswa. Data penilaian pada rapor lama tetap dipertahankan.</p>
<form method="post">
<?php foreach($batchContext as $key=>$value): ?><input type="hidden" name="<?= $key ?>" value="<?= sanitize((string)$value) ?>"><?php endforeach ?>
<input type="hidden" name="batch_action" value="prepare">
<input type="hidden" name="sync_mapel" value="1"><input type="hidden" name="prepare_versions" value="<?= sanitize(json_encode($prepareVersions,JSON_THROW_ON_ERROR)) ?>">
<fieldset class="mb-3 rapor-prepare-subjects"><legend class="h5">Mata pelajaran dan guru <span class="rapor-subject-count"><?= count($batchSubjects) ?> pengajaran</span></legend>
<?php if(!$batchSubjects): ?><div class="rapor-subject-empty" role="status"><span class="rapor-empty-icon"><i class="fa-solid fa-book-open" aria-hidden="true"></i></span><div><strong>Belum ada pengajaran</strong><p>Pengajaran untuk kelas dan periode ini belum tersedia. Periksa pilihan kelas dan semester, atau minta admin melengkapi data pengajaran.</p></div></div><?php else: ?>
<div class="row g-2 rapor-subject-grid"><?php foreach($batchSubjects as $subject): ?><div class="col-md-6 col-xl-4"><label class="rapor-subject-option"><input class="form-check-input m-0 flex-shrink-0" type="checkbox" name="pengajaran[]" value="<?= (int)$subject['id'] ?>" <?= in_array((string)$subject['id'],is_array($posted['pengajaran']??null)?$posted['pengajaran']:$prepareSubjects,true)?'checked':'' ?>><span><strong><?= sanitize($subject['nama_mapel']) ?></strong><br><?= sanitize($subject['nama_guru']) ?></span></label></div><?php endforeach ?></div>
<p class="rapor-subject-help">Pilih pengajaran yang akan dicantumkan. Jika satu mapel memiliki beberapa guru, pilih guru yang sesuai.</p><?php endif ?></fieldset>
<section class="rapor-prepare-common"><div class="rapor-common-heading"><h3 class="rapor-subheading">Data bersama</h3><p>Identitas penanda tangan dan penerbitan untuk seluruh siswa di kelas ini.</p></div><div class="row g-3 rapor-common-grid">
<?php rapor_identity_fields($db,'batch',$adminDefaults,$posted); ?>
<?php foreach(['tanggal_terbit'=>'Tanggal penerbitan'] as $key=>$label): ?>
<div class="col-md-6 col-xl-3"><label class="form-label" for="batch-<?= $key ?>"><?= $label ?></label><input class="form-control form-control-lg" id="batch-<?= $key ?>" name="<?= $key ?>" type="<?= $key==='tanggal_terbit'?'date':'text' ?>" maxlength="100" value="<?= sanitize($batchValue($key)) ?>"></div><?php endforeach ?>
</div><p class="rapor-common-help"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Berlaku untuk rapor baru dan yang sudah ada. Tanggal kosong mempertahankan tanggal penerbitan sebelumnya.</span></p></section>
<input type="hidden" name="batch_complete" value="1"><button class="btn btn-primary btn-lg" <?= !$students||!$batchSubjects?'disabled':'' ?>>Siapkan rapor seluruh kelas</button>
</form></div></section>
<?php $editableStudents=array_filter($students,static fn($s)=>isset($savedByStudent[(int)$s['id']])); if($editableStudents): ?>
<section class="card mb-4 rapor-batch" id="rapor-review"><div class="card-body"><div class="rapor-attendance-heading"><div class="rapor-section-title"><span class="rapor-section-number"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i></span><div><h2>Kehadiran &amp; catatan siswa</h2><p>Periksa jumlah hari sakit, izin, dan alfa untuk kelas ini.</p></div></div><span class="rapor-attendance-total"><?= count($editableStudents) ?> siswa</span></div>
<div class="rapor-attendance-actions"><a class="btn btn-outline-secondary" href="rapor_catatan.php?<?= sanitize(http_build_query(['kelas_id'=>$kelas,'tahun_ajaran'=>$tahun,'semester'=>$semester,'jenis'=>$jenis])) ?>"><i class="fa-regular fa-pen-to-square" aria-hidden="true"></i> Catatan wali kelas</a>
<a class="btn btn-outline-primary" href="rapor_kehadiran_import.php?<?= sanitize(http_build_query(['kelas_id'=>$kelas,'tahun_ajaran'=>$tahun,'semester'=>$semester,'jenis'=>$jenis])) ?>"><i class="fa-solid fa-file-import" aria-hidden="true"></i> Impor Excel / PDF</a><span>Isi melalui Excel / PDF atau ubah langsung pada tabel.</span></div>
<form method="post" class="rapor-batch-edit" data-rapor-filter>
<?php rapor_filter_toolbar('rapor-attendance-search','Cari siswa pada tabel kehadiran',false); ?>
<?php foreach($batchContext as $key=>$value): ?><input type="hidden" name="<?= $key ?>" value="<?= sanitize((string)$value) ?>"><?php endforeach ?>
<input type="hidden" name="batch_action" value="attendance">
<div class="rapor-attendance-table-title"><strong>Daftar kehadiran siswa</strong><span>Satuan: hari</span></div><div class="table-responsive rapor-class-table" tabindex="0" role="region" aria-label="Tabel kehadiran siswa, gulir untuk melihat seluruh siswa"><table class="table align-middle"><thead><tr><th scope="col">Nama siswa</th><th scope="col">Sakit</th><th scope="col">Izin</th><th scope="col">Alfa</th></tr></thead><tbody>
<?php $attendanceReports=[];$attendanceIndex=0;foreach($editableStudents as $student): $attendanceIndex++;$loaded=rapor_load($db,(int)$savedByStudent[(int)$student['id']]['id']);$r=$loaded;$attendanceReports[(int)$student['id']]=$loaded;$prefix='students['.(int)$student['id'].']';$postedRow=is_array($posted['students'][$student['id']]??null)?$posted['students'][$student['id']]:[]; ?>
<tr data-filter-row data-filter-search-value="<?= sanitize($student['nama_lengkap']) ?>"><th scope="row"><div class="rapor-attendance-student"><span><?= $attendanceIndex ?></span><strong><?= sanitize($student['nama_lengkap']) ?></strong></div><input type="hidden" name="<?= $prefix ?>[id]" value="<?= (int)$r['id'] ?>"><input type="hidden" name="<?= $prefix ?>[version]" value="<?= sanitize(is_string($postedRow['version']??null)?$postedRow['version']:rapor_version($loaded)) ?>"></th>
<?php foreach(['sakit'=>'Sakit','izin'=>'Izin','alfa'=>'Alfa'] as $key=>$label): ?><td><input class="form-control"  type="number" min="0" max="65535" step="1" name="<?= $prefix ?>[<?= $key ?>]" aria-label="<?= sanitize($label.' '.$student['nama_lengkap']) ?>" value="<?= sanitize((is_string($postedRow[$key]??null)?$postedRow[$key]:(string)($r[$key]??''))) ?>" <?= $key!=='nomor_absen'?'required':'' ?>></td><?php endforeach ?>

</tr>
<?php endforeach ?></tbody></table></div>
<p class="rapor-attendance-table-help"><i class="fa-solid fa-arrows-up-down" aria-hidden="true"></i> Gulir tabel untuk melihat siswa lainnya. Gunakan pencarian untuk menemukan nama dengan cepat.</p>
<input type="hidden" name="batch_complete" value="1"><button class="btn btn-primary btn-lg">Simpan tabel kelas</button>
</form></div></section>
<?php require __DIR__.'/rapor_extra_matrix.php'; ?>
<section class="card mb-4 rapor-print-card" id="rapor-print-class"><div class="card-body"><div class="rapor-section-title"><span class="rapor-section-number"><i class="fa-solid fa-print" aria-hidden="true"></i></span><div><h2>Pratinjau dan cetak</h2><p>Periksa tampilan rapor sebelum mencetak satu kelas.</p></div></div><p>Simpan tabel kelas, lalu periksa kelengkapan rapor dan tampilan cetak.</p><a class="btn btn-outline-primary btn-lg" href="rapor_cetak.php?<?= sanitize(http_build_query(['mode'=>'kelas','kelas_id'=>$kelas,'tahun_ajaran'=>$tahun,'semester'=>$semester,'jenis'=>$jenis])) ?>"><i class="fa-solid fa-print" aria-hidden="true"></i> Pratinjau & cetak satu kelas</a><a class="btn btn-outline-secondary mt-2" href="rapor_peringkat.php?<?= sanitize(http_build_query(['kelas_id'=>$kelas,'tahun_ajaran'=>$tahun,'semester'=>$semester,'jenis'=>$jenis])) ?>"><i class="fa-solid fa-ranking-star" aria-hidden="true"></i> Laporan peringkat 1?10</a></div></section>
<?php endif ?>
