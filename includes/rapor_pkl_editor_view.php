<?php
// Context supplied by rapor_pkl_page.php; this partial requires a selected student.
/** @var PDO $db */
/** @var array|null $assignment */
/** @var array|null $student */
/** @var array|null $report */
/** @var string $error */
/** @var int $id */
/** @var int $sid */
/** @var array $teachers */
/** @var Closure $hidden */
if (!is_array($assignment) || !is_array($student)) {
    return;
}
$data=$report['payload']??pkl_blank();
if($_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='save'&&$error){try{$data=pkl_payload($db,$_POST);}catch(Throwable $e){foreach(['tempat_pkl','pembimbing_industri','pembimbing_sekolah','catatan'] as $k)if(is_string($_POST[$k]??null))$data[$k]=mb_substr($_POST[$k],0,500);}}
$editorVersion=$_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='save'&&is_string($_POST['versi']??null)?$_POST['versi']:($report['versi']??0);
?>
<section class="card mb-4" id="pkl-editor"><div class="card-body"><div class="pkl-section-heading"><div><h2 class="h5"><?= sanitize($student['nama_lengkap']) ?></h2><p>Rapor PKL &middot; <?= sanitize($assignment['nama_kelas'].' · '.$assignment['semester'].' / '.$assignment['tahun_ajaran']) ?></p></div><?php if($report): ?><a class="btn btn-outline-primary" href="rapor_pkl_cetak.php?id=<?= (int)$report['id'] ?>">Pratinjau 1 lembar F4</a><?php endif ?></div>
<form method="post"><?php $hidden(['action'=>'save','penugasan_id'=>$id,'siswa_id'=>$sid,'versi'=>$editorVersion]); ?><fieldset <?= $assignment['terkunci']||!$assignment['aktif']?'disabled':'' ?>>
<details class="pkl-editor-section" data-pkl-editor-step="3"><summary>Data pelaksanaan PKL <small>Opsional</small></summary><div class="pkl-editor-section-body"><p class="pkl-help">Boleh dikosongkan dan tidak memengaruhi kelengkapan rapor. Jika diisi, tanggal harus valid dan tanggal selesai tidak boleh sebelum tanggal mulai.</p><div class="pkl-form-grid">
<?php foreach(['tempat_pkl'=>'Tempat PKL','tanggal_mulai'=>'Tanggal mulai PKL','tanggal_selesai'=>'Tanggal selesai PKL','pembimbing_industri'=>'Nama pembimbing dunia kerja','pembimbing_sekolah'=>'Nama pembimbing sekolah'] as $key=>$label): ?><div><label for="pkl-<?= $key ?>"><?= $label ?></label><input class="form-control" id="pkl-<?= $key ?>" name="<?= $key ?>" type="<?= str_starts_with($key,'tanggal_')?'date':'text' ?>" maxlength="<?= $key==='tempat_pkl'?120:100 ?>" value="<?= sanitize((string)($data[$key]??'')) ?>"></div><?php endforeach ?>
</div></div></details><div data-pkl-editor-step="3"><h3 class="pkl-panel-title">Penilaian PKL</h3><p class="pkl-help">Isi nilai dan KKTP 0–100; nilai kosong tetap kosong. Deskripsi maksimal 300 karakter per baris agar rapor muat satu lembar.</p>
<details class="pkl-calculation"><summary>Aturan perhitungan</summary><p class="pkl-help">Perhitungan saat ini: JUMLAH menjumlahkan tujuh nilai, RATA-RATA membaginya dengan tujuh. KKTP ditampilkan terpisah dan tidak masuk perhitungan. Pastikan sumber nilai mengikuti ketentuan sekolah.</p></details>
<div class="table-responsive"><table class="table pkl-grades"><thead><tr><th>No / mata pelajaran</th><th>Guru</th><th>KKTP</th><th>Nilai</th><th>Deskripsi capaian</th></tr></thead><tbody><?php foreach($data['nilai'] as $i=>$v): ?><tr><th scope="row"><?= $i+1 ?>. <?= sanitize($v['nama_mapel']) ?></th><td><select class="form-select" name="nilai[<?= $i ?>][guru_id]" aria-label="Guru baris <?= $i+1 ?>"><option value="0">Pilih guru</option><?php foreach($teachers as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (int)$v['guru_id']===(int)$t['id']?'selected':'' ?>><?= sanitize($t['nama_lengkap']) ?></option><?php endforeach ?></select></td><?php foreach(['iktp','nilai'] as $k): ?><td><input type="number" class="form-control" min="0" max="100" step="0.01" name="nilai[<?= $i ?>][<?= $k ?>]" aria-label="<?= ($k==='iktp'?'KKTP':'Nilai').' baris '.($i+1) ?>" value="<?= sanitize((string)($v[$k]??'')) ?>"></td><?php endforeach ?><td><textarea class="form-control" name="nilai[<?= $i ?>][deskripsi]" rows="3" maxlength="300" aria-label="Deskripsi baris <?= $i+1 ?>"><?= sanitize($v['deskripsi']) ?></textarea></td></tr><?php endforeach ?></tbody></table></div>
</div><details class="pkl-editor-section" data-pkl-editor-step="4"><summary>Ekstrakurikuler</summary><div class="pkl-editor-section-body"><div class="pkl-extra-grid"><?php foreach($data['ekstra'] as $i=>$v): ?><div><label for="pkl-extra-<?= $i ?>"><?= sanitize($v['nama_kegiatan']) ?></label><select class="form-select" id="pkl-extra-<?= $i ?>" name="ekstra[<?= $i ?>]"><?php foreach([''=>'—','A'=>'A','B'=>'B','C'=>'C','D'=>'D'] as $key=>$label): ?><option value="<?= $key ?>" <?= $v['grade']===$key?'selected':'' ?>><?= $label ?></option><?php endforeach ?></select></div><?php endforeach ?></div>
</div></details><details class="pkl-editor-section" data-pkl-editor-step="4" open><summary>Kehadiran dan catatan</summary><div class="pkl-editor-section-body"><div class="pkl-form-grid"><?php foreach(['sakit'=>'Sakit','izin'=>'Izin','alfa'=>'Tanpa keterangan'] as $key=>$label): ?><div><label for="pkl-<?= $key ?>"><?= $label ?> (hari)</label><input type="number" class="form-control" min="0" max="366" step="1" name="<?= $key ?>" id="pkl-<?= $key ?>" value="<?= (int)$data[$key] ?>" required></div><?php endforeach ?></div><label for="pkl-note">Catatan wali kelas</label><textarea class="form-control" id="pkl-note" name="catatan" rows="3" maxlength="500"><?= sanitize($data['catatan']) ?></textarea>
</div></details><div class="pkl-savebar"><span>Tanggal, kepala sekolah, dan wali kelas mengikuti penugasan admin.</span><button class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-2" aria-hidden="true"></i>Simpan rapor PKL</button></div>
</fieldset></form></div></section>
