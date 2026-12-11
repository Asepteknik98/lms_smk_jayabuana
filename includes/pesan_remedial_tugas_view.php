<?php
function prm_render_instructions(string $text): void {
    $lines=array_values(array_filter(preg_split('/\R/u',trim($text)),static fn(string $line):bool=>trim($line)!==''));
    $numbered=$lines&&!array_filter($lines,static fn(string $line):bool=>!preg_match('/^\s*\d+[.)]\s+/', $line));
    if($numbered){echo '<ol class="remedial-question-list">';foreach($lines as $line)echo '<li>'.sanitize(preg_replace('/^\s*\d+[.)]\s+/','',$line)).'</li>';echo '</ol>';}
    else echo '<p class="remedial-instructions mt-3">'.nl2br(sanitize($text)).'</p>';
}
function prm_render_student_task(PDO $db,array $message,?array $task=null): void {
    $task??=prm_task($db,(int)$message['id']);if(!$task)return;
    $id=(int)$message['id'];$portfolio=$task['jenis']==='portofolio';
    ?>
    <section class="remedial-task-sheet <?= $task['dikumpulkan_pada']?'is-submitted':'' ?>" aria-labelledby="remedial-task-title-<?= $id ?>"><h3 id="remedial-task-title-<?= $id ?>"><i class="fa-solid <?= $portfolio?'fa-camera':'fa-pen-to-square' ?>" aria-hidden="true"></i> <span class="remedial-task-step">2</span> Kerjakan <?= $portfolio?'Portofolio':'Essai' ?></h3>
    <?php if($task['dikumpulkan_pada']): ?>
        <div class="remedial-task-status" role="status">Sudah dikumpulkan pada <?= sanitize(date('d/m/Y H:i',strtotime($task['dikumpulkan_pada']))) ?> WIB. <?= $task['nilai']===null?'Menunggu penilaian guru.':'Nilai tugas: '.number_format((float)$task['nilai'],2,',','.') ?></div>
        <details><summary>Lihat jawaban saya</summary><p class="remedial-answer"><?= nl2br(sanitize($task['jawaban']??'')) ?></p><?php if($task['file_jawaban']): ?><a class="btn btn-outline-primary" href="../pesan_remedial_file.php?id=<?= $id ?>"><i class="fa-solid fa-download me-2" aria-hidden="true"></i><?= sanitize($task['nama_file']) ?></a><?php endif ?></details>
        <?php if(trim($task['umpan_balik']??'')!==''): ?><div class="remedial-feedback"><strong>Umpan balik guru</strong><p class="remedial-answer"><?= nl2br(sanitize($task['umpan_balik'])) ?></p></div><?php endif ?>
    <?php elseif($message['batas_waktu']&&strtotime($message['batas_waktu'])<time()): ?><p class="text-danger">Batas pengumpulan sudah berakhir.</p>
    <?php else: ?>
        <form method="post" enctype="multipart/form-data" data-remedial-task data-type="<?= $task['jenis'] ?>" data-upload-limit="<?= prm_upload_limit() ?>"><input type="hidden" name="csrf_token" value="<?= sanitize($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="submit"><input type="hidden" name="id" value="<?= $id ?>">
        <?php if($portfolio): ?>
            <p>Ambil satu foto atau pilih satu file. Format JPG, PNG, WEBP, PDF, atau DOCX; maksimal <?= number_format(prm_upload_limit()/1048576,1,',','.') ?> MB. Foto akan diperkecil otomatis sebelum dikirim.</p>
            <div class="remedial-upload-actions"><button type="button" class="btn btn-outline-primary" data-camera-open><i class="fa-solid fa-camera me-2" aria-hidden="true"></i>Buka kamera</button><label class="btn btn-outline-secondary" for="portfolio-file-<?= $id ?>"><i class="fa-solid fa-folder-open me-2" aria-hidden="true"></i>Pilih file</label></div>
            <input type="file" id="portfolio-camera-<?= $id ?>" name="foto_kamera" accept="image/jpeg,image/png,image/webp" capture="environment" class="visually-hidden" aria-label="Ambil foto portofolio" data-camera-file>
            <input type="file" id="portfolio-file-<?= $id ?>" name="file_portofolio" accept=".jpg,.jpeg,.png,.webp,.pdf,.docx" class="form-control" data-portfolio-file aria-label="File portofolio">
            <div class="remedial-camera" data-camera-panel hidden><video playsinline autoplay muted aria-label="Pratinjau kamera"></video><div class="remedial-upload-actions"><button type="button" class="btn btn-primary" data-camera-capture>Ambil foto</button><button type="button" class="btn btn-outline-secondary" data-camera-close>Tutup kamera</button></div></div>
            <p class="remedial-file-status" role="status" aria-live="polite" data-file-status>Belum ada file dipilih.</p><img class="remedial-photo-preview" data-photo-preview alt="Foto portofolio yang akan dikirim" hidden>
        <?php endif ?>
        <label class="form-label" for="remedial-answer-<?= $id ?>"><?= $portfolio?'Keterangan karya (opsional)':'Jawaban esai' ?></label><textarea id="remedial-answer-<?= $id ?>" class="form-control" name="jawaban" rows="<?= $portfolio?3:9 ?>" maxlength="30000" <?= !$portfolio?'required':'' ?> placeholder="<?= $portfolio?'Jelaskan singkat karya yang Anda lampirkan.':'Tuliskan jawaban berdasarkan soal atau instruksi guru.' ?>"><?= sanitize((string)($_POST['id']??'')===(string)$id&&is_string($_POST['jawaban']??null)?$_POST['jawaban']:'') ?></textarea>
        <div class="remedial-send"><div class="remedial-submit-feedback" role="status" aria-live="polite" tabindex="-1" data-submit-feedback hidden></div><progress class="remedial-upload-progress" max="100" value="0" aria-label="Progres unggahan jawaban" data-upload-progress hidden></progress><small>Periksa jawaban sebelum dikirim. Pengumpulan hanya satu kali.</small><button type="submit" class="btn btn-primary" data-submit-answer><i class="fa-solid fa-paper-plane me-2" aria-hidden="true"></i>Kirim jawaban remedial</button></div></form>
    <?php endif ?></section><?php
}
