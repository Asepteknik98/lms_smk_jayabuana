<?php
require_once __DIR__.'/rapor_administrasi.php';

function rapor_identity_fields(PDO $db,string $prefix,array $values,?array $posted=null): void {
    $teachers=$db->query('SELECT id,nama_lengkap FROM guru ORDER BY nama_lengkap,id')->fetchAll();
    if(rapor_is_teacher()){$q=$db->prepare('SELECT id,nama_lengkap FROM guru WHERE user_id=? ORDER BY id');$q->execute([(int)$_SESSION['user_id']]);$teachers=$q->fetchAll();$values['wali_guru_id']=$teachers[0]['id']??0;$posted=null;}
    $selected=$posted['wali_guru_id']??$values['wali_guru_id']??null;
    if(!is_scalar($selected))$selected=null;
    if($selected===null)foreach($teachers as $teacher)if($teacher['nama_lengkap']===($values['nama_wali_kelas']??'')){$selected=$teacher['id'];break;}
    ?>
    <div class="col-md-4"><label class="form-label" for="<?= $prefix ?>-wali">Nama wali kelas</label><select class="form-select form-select-lg" id="<?= $prefix ?>-wali" name="wali_guru_id"><option value="0">Pilih guru wali kelas</option><?php foreach($teachers as $teacher): ?><option value="<?= (int)$teacher['id'] ?>" <?= (int)$selected===(int)$teacher['id']?'selected':'' ?>><?= htmlspecialchars($teacher['nama_lengkap'],ENT_QUOTES,'UTF-8') ?></option><?php endforeach ?></select></div>
    <?php foreach(rapor_fixed_identity() as $key=>$value): ?>
    <div class="col-md-4"><label class="form-label" for="<?= $prefix.'-'.$key ?>"><?= $key==='nama_kepala_sekolah'?'Nama kepala sekolah':'Tempat penerbitan' ?></label><input class="form-control form-control-lg" id="<?= $prefix.'-'.$key ?>" name="<?= $key ?>" value="<?= htmlspecialchars($value,ENT_QUOTES,'UTF-8') ?>" readonly></div>
    <?php endforeach;
}
