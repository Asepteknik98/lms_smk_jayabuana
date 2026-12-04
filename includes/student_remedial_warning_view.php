<?php if(($remedial_warning['count']??0)>0): ?>
<link rel="stylesheet" href="../assets/css/student-remedial-warning.css?v=1">
<section class="student-remedial-warning" role="status" aria-labelledby="student-remedial-warning-title">
    <span class="student-remedial-warning-icon"><i class="fa-solid fa-file-pen" aria-hidden="true"></i></span>
    <div class="student-remedial-warning-copy"><h2 id="student-remedial-warning-title">Ada tugas remedial untukmu</h2><p><strong><?= (int)$remedial_warning['count'] ?> tugas</strong> belum dikumpulkan.<?php if($remedial_warning['expired']): ?> <?= (int)$remedial_warning['expired'] ?> tugas sudah melewati batas waktu; hubungi guru.<?php else: ?> Selesaikan sebelum batas waktunya.<?php endif ?></p></div>
    <a href="pesan_remedial.php#pesan-<?= (int)$remedial_warning['first_id'] ?>" class="student-remedial-warning-action"><?= $remedial_warning['active']?'Kerjakan remedial':'Lihat remedial' ?> <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></a>
</section>
<?php endif ?>
