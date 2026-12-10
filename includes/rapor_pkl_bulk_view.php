<?php
// View context supplied by rapor_pkl_page.php after assignment authorization.
/** @var Closure $hidden */
/** @var array<string, mixed>|null $assignment */
/** @var array<string, mixed>|null $bulkPreview */
/** @var string $bulkToken */
/** @var list<array<string, mixed>> $teachers */
/** @var list<array<string, mixed>> $roster */
/** @var int $id */
if (!is_array($assignment)) {
    return;
}
$bulkPosted=$_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='bulk_preview';
$bulkCommon=$bulkPosted&&is_array($_POST['common']??null)?$_POST['common']:[];$bulkApply=$bulkPosted&&is_array($_POST['apply']??null)?$_POST['apply']:[];
$bulkStudents=$bulkPosted&&is_array($_POST['students']??null)?array_filter($_POST['students'],'is_scalar'):[];
$bulkValue=static fn(string $key):string=>is_string($bulkCommon[$key]??null)?$bulkCommon[$key]:'';
?>
<details class="card mb-4 pkl-bulk-panel" id="pkl-bulk" <?= $bulkPosted||$bulkPreview?'open':'' ?>><summary><span><i class="fa-solid fa-table-cells" aria-hidden="true"></i> Isi data bersama</span><small>Untuk siswa yang dipilih</small></summary><div class="card-body">
<p class="pkl-help">Isi data yang sama satu kali. Pilih kolom dan siswa tujuan, lalu periksa pratinjau sebelum menerapkan. Nilai, deskripsi, ekstrakurikuler, dan kehadiran siswa tetap dipertahankan.</p>
<?php if($bulkPreview): ?><section class="pkl-bulk-preview" data-pkl-bulk-preview aria-labelledby="pkl-bulk-preview-title"><h3 id="pkl-bulk-preview-title">Periksa perubahan untuk <?= count($bulkPreview['targets']) ?> siswa</h3><p>Mode: <?= $bulkPreview['mode']==='empty'?'hanya mengisi kolom kosong':'mengganti kolom yang dipilih' ?>. Belum ada perubahan disimpan.</p><div class="table-responsive"><table class="table"><thead><tr><th>Siswa</th><th>Kolom</th><th>Sebelum</th><th>Sesudah</th></tr></thead><tbody><?php foreach($bulkPreview['targets'] as $target):foreach($target['changes'] as $diff): ?><tr><th scope="row"><?= sanitize($target['name']) ?></th><td><?= sanitize($diff['label']) ?></td><td><?= $diff['before']===null||$diff['before']===''?'—':sanitize((string)$diff['before']) ?></td><td><?= sanitize((string)$diff['after']) ?></td></tr><?php endforeach;endforeach ?></tbody></table></div><form method="post"><?php $hidden(['action'=>'bulk_apply','penugasan_id'=>$id,'preview_token'=>$bulkToken]); ?><button class="btn btn-primary mt-3">Terapkan perubahan yang ditampilkan</button></form></section><?php endif ?>
<form method="post" data-pkl-bulk-form><?php $hidden(['action'=>'bulk_preview','penugasan_id'=>$id]); ?><fieldset <?= $assignment['terkunci']||!$assignment['aktif']?'disabled':'' ?>>
<h3 class="pkl-panel-title">1. Pilih data bersama</h3><div class="pkl-form-grid"><?php foreach(array_slice(pkl_bulk_fields(),0,5,true) as $key=>$field): ?><div><label class="pkl-bulk-field-label"><input type="checkbox" name="apply[<?= $key ?>]" value="1" <?= isset($bulkApply[$key])?'checked':'' ?>> <?= $field['label'] ?></label><input class="form-control" type="<?= $field['type']==='date'?'date':'text' ?>" name="common[<?= $key ?>]" maxlength="<?= $field['max']??10 ?>" aria-label="<?= $field['label'] ?> bersama" value="<?= sanitize($bulkValue($key)) ?>"></div><?php endforeach ?></div>
<details class="pkl-bulk-teachers"><summary>Atur guru penilai bersama (opsional)</summary><div class="table-responsive"><table class="table"><thead><tr><th>Baris penilaian</th><th>Guru bersama</th><th>KKTP bersama</th></tr></thead><tbody><?php foreach(pkl_subjects() as $i=>$name): ?><tr><th scope="row"><?= $i+1 ?>. <?= sanitize($name) ?></th><td><label class="pkl-bulk-field-label"><input type="checkbox" name="apply[guru_<?= $i ?>]" value="1" <?= isset($bulkApply['guru_'.$i])?'checked':'' ?>> Terapkan guru</label><select class="form-select" name="common[guru_<?= $i ?>]" aria-label="Guru bersama baris <?= $i+1 ?>"><option value="">Pilih guru</option><?php foreach($teachers as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $bulkValue('guru_'.$i)===(string)$t['id']?'selected':'' ?>><?= sanitize($t['nama_lengkap']) ?></option><?php endforeach ?></select></td><td>75 <small class="d-block text-muted">Otomatis</small></td></tr><?php endforeach ?></tbody></table></div></details>
<h3 class="pkl-panel-title">2. Pilih siswa tujuan</h3><div class="pkl-bulk-selection"><button type="button" class="btn btn-outline-secondary btn-sm" data-pkl-select="all">Pilih semua</button><button type="button" class="btn btn-outline-secondary btn-sm" data-pkl-select="none">Kosongkan pilihan</button><span data-pkl-selected-count>0 siswa dipilih</span></div>
<div class="pkl-bulk-students"><?php foreach($roster as $s): ?><label><input type="checkbox" name="students[]" value="<?= (int)$s['id'] ?>" <?= in_array((string)$s['id'],array_map('strval',$bulkStudents),true)?'checked':'' ?>> <?= sanitize($s['nama_lengkap']) ?></label><?php endforeach ?></div>
<h3 class="pkl-panel-title">3. Pilih cara penerapan</h3><label for="pkl-bulk-mode">Cara menerapkan data</label><select id="pkl-bulk-mode" class="form-select" name="mode"><option value="empty">Hanya isi kolom yang masih kosong</option><option value="replace" <?= $bulkPosted&&($_POST['mode']??'')==='replace'?'selected':'' ?>>Ganti kolom yang saya pilih</option></select>
<div class="pkl-savebar"><span>Pratinjau akan memperlihatkan siswa dan kolom yang berubah.</span><button class="btn btn-primary" <?= !$roster?'disabled':'' ?>>Lihat pratinjau perubahan</button></div></fieldset></form></div></details>
<script src="../assets/js/rapor-pkl-bulk.js?v=1" defer></script>
