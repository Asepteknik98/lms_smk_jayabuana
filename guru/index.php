<?php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helper.php';
require_once __DIR__ . '/../config/auth.php'; // Memuat file auth.php

check_access([2]); // Dashboard ini hanya untuk Guru.

$db = Database::getInstance();
$user_id = $_SESSION['user_id'];

// 1. Ambil Data Detail Guru
$stmt_guru = $db->prepare("SELECT * FROM guru WHERE user_id = ?");
$stmt_guru->execute([$user_id]);
$guru = $stmt_guru->fetch();

$guru_id = $guru['id'] ?? 0;

// 2. Ambil Ringkasan Statistik Pengajaran Guru
// Total Kelas / Mapel yang Diampu
$stmt_p = $db->prepare("SELECT COUNT(*) FROM pengajaran WHERE guru_id = ?");
$stmt_p->execute([$guru_id]);
$total_pengajaran = $stmt_p->fetchColumn();

// Total pertemuan unik yang memiliki materi, dipisahkan per mapel dan kelas.
$stmt_pertemuan = $db->prepare(
    "SELECT mat.pengajaran_id,COUNT(DISTINCT mat.pertemuan_ke) total_pertemuan
     FROM materi mat
     JOIN pengajaran p ON p.id=mat.pengajaran_id
     WHERE p.guru_id=?
     GROUP BY mat.pengajaran_id"
);
$stmt_pertemuan->execute([$guru_id]);
$pertemuan_per_pengajaran = [];
foreach ($stmt_pertemuan->fetchAll() as $row) {
    $pertemuan_per_pengajaran[(int)$row['pengajaran_id']] = (int)$row['total_pertemuan'];
}

// Total Tugas yang Pernah Dibuat
$stmt_tugas = $db->prepare("
    SELECT COUNT(*) 
    FROM tugas t
    JOIN pengajaran p ON t.pengajaran_id = p.id
    WHERE p.guru_id = ?
");
$stmt_tugas->execute([$guru_id]);
$total_tugas = $stmt_tugas->fetchColumn();

// Total Ulangan Harian yang Dibuat
$stmt_ujian = $db->prepare("
    SELECT COUNT(*) 
    FROM ujian u
    JOIN pengajaran p ON u.pengajaran_id = p.id
    WHERE p.guru_id = ?
");
$stmt_ujian->execute([$guru_id]);
$total_ujian = $stmt_ujian->fetchColumn();

// Total Tugas Siswa yang Belum Dinilai
$stmt_pending = $db->prepare("
    SELECT COUNT(*) 
    FROM pengumpulan_tugas pt
    JOIN tugas t ON pt.tugas_id = t.id
    JOIN pengajaran p ON t.pengajaran_id = p.id
    WHERE p.guru_id = ? AND pt.nilai IS NULL
");
$stmt_pending->execute([$guru_id]);
$tugas_belum_dinilai = $stmt_pending->fetchColumn();

// 3. Ambil Daftar Kelas & Mata Pelajaran yang Diampu
$stmt_mapel_kelas = $db->prepare("
    SELECT p.id as pengajaran_id, m.nama_mapel, k.nama_kelas, k.tingkat,
           (SELECT COUNT(*) FROM siswa s WHERE s.kelas_id = k.id) as total_siswa
    FROM pengajaran p
    JOIN mapel m ON p.mapel_id = m.id
    JOIN kelas k ON p.kelas_id = k.id
    WHERE p.guru_id = ?
    ORDER BY k.nama_kelas ASC, m.nama_mapel ASC
");
$stmt_mapel_kelas->execute([$guru_id]);
$daftar_pengajaran = $stmt_mapel_kelas->fetchAll();
$pengajaran_per_mapel = [];
foreach ($daftar_pengajaran as $pengajaran_item) {
    $pengajaran_per_mapel[$pengajaran_item['nama_mapel']][] = $pengajaran_item;
}

// 4. Ambil 5 Pengumpulan Tugas Terbaru yang Membutuhkan Penilaian
$stmt_recent_sub = $db->prepare("
    SELECT pt.id as pengumpulan_id, pt.dikumpulkan_pada, s.nama_lengkap as nama_siswa, 
           t.judul as judul_tugas, k.nama_kelas, m.nama_mapel
    FROM pengumpulan_tugas pt
    JOIN siswa s ON pt.siswa_id = s.id
    JOIN tugas t ON pt.tugas_id = t.id
    JOIN pengajaran p ON t.pengajaran_id = p.id
    JOIN kelas k ON p.kelas_id = k.id
    JOIN mapel m ON p.mapel_id = m.id
    WHERE p.guru_id = ? AND pt.nilai IS NULL
    ORDER BY pt.dikumpulkan_pada DESC
    LIMIT 5
");
$stmt_recent_sub->execute([$guru_id]);
$recent_submissions = $stmt_recent_sub->fetchAll();

?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>
<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
<link rel="stylesheet" href="../assets/css/teacher-dashboard.css?v=7">
<div id="page-content-wrapper" class="teacher-dashboard">
    <nav class="navbar teacher-dashboard-nav bg-white border-bottom px-3 px-md-4 py-3"><div class="d-flex justify-content-between align-items-center gap-2 w-100"><div><h5 class="fw-bold mb-0">Dashboard Guru</h5><small class="text-muted">Pusat kegiatan mengajar</small></div><span class="teacher-nip badge bg-success-subtle text-success px-3 py-2">NIP <?= sanitize($guru['nip'] ?? '-') ?></span></div></nav>
    <main class="teacher-main p-3 p-md-4">
        <section class="teacher-welcome p-4 p-xl-5 mb-4"><div class="teacher-welcome-copy"><small class="opacity-75"><i class="fa-solid fa-hand-sparkles me-1"></i>Selamat datang</small><h1 class="h4 fw-bold mt-1 mb-2"><?= sanitize($guru['nama_lengkap'] ?? $_SESSION['username']) ?></h1><p class="mb-0 opacity-75">Kelola kegiatan mengajar dengan cepat dari perangkat apa pun.</p></div></section>

        <section class="mb-4" aria-labelledby="aksiMengajar"><div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h6 fw-bold mb-0" id="aksiMengajar">Aksi Cepat</h2><small class="text-muted d-none d-sm-inline">Pilih kegiatan</small></div><div class="row g-2 teacher-quick-grid">
            <div class="col-6 col-sm-3"><a class="teacher-quick" href="materi.php"><span class="teacher-quick-icon bg-primary-subtle text-primary"><i class="fa-solid fa-book-open"></i></span><span>Materi</span></a></div>
            <div class="col-6 col-sm-3"><a class="teacher-quick" href="tugas.php"><span class="teacher-quick-icon bg-warning-subtle text-warning"><i class="fa-solid fa-list-check"></i></span><span>Tugas</span></a></div>
            <div class="col-6 col-sm-3"><a class="teacher-quick" href="absensi.php"><span class="teacher-quick-icon bg-success-subtle text-success"><i class="fa-solid fa-clipboard-user"></i></span><span>Absensi</span></a></div>
            <div class="col-6 col-sm-3"><a class="teacher-quick" href="ujian.php"><span class="teacher-quick-icon bg-danger-subtle text-danger"><i class="fa-solid fa-file-circle-question"></i></span><span>Ulangan Harian</span></a></div>
        </div></section>

        <div class="row g-2 mb-4 teacher-metrics">
            <div class="col-6 col-lg-3"><a href="#pengajaran-saya" class="card teacher-stat h-100"><div class="card-body d-flex align-items-center gap-2"><span class="stat-icon bg-primary-subtle text-primary"><i class="fa-solid fa-chalkboard"></i></span><div><h3 class="fw-bold mb-0"><?= (int)$total_pengajaran ?></h3><small class="text-muted">Kelas & Mapel</small></div></div></a></div>
            <div class="col-6 col-lg-3"><a href="tugas.php" class="card teacher-stat h-100"><div class="card-body d-flex align-items-center gap-2"><span class="stat-icon bg-info-subtle text-info"><i class="fa-solid fa-file-lines"></i></span><div><h3 class="fw-bold mb-0"><?= (int)$total_tugas ?></h3><small class="text-muted">Total Tugas</small></div></div></a></div>
            <div class="col-6 col-lg-3"><a href="ujian.php" class="card teacher-stat h-100"><div class="card-body d-flex align-items-center gap-2"><span class="stat-icon bg-danger-subtle text-danger"><i class="fa-solid fa-laptop-code"></i></span><div><h3 class="fw-bold mb-0"><?= (int)$total_ujian ?></h3><small class="text-muted">Ulangan Harian</small></div></div></a></div>
            <div class="col-6 col-lg-3"><a href="#antrean-penilaian" class="card teacher-stat h-100"><div class="card-body d-flex align-items-center gap-2"><span class="stat-icon bg-warning-subtle text-warning"><i class="fa-solid fa-pen-ruler"></i></span><div><h3 class="fw-bold mb-0"><?= (int)$tugas_belum_dinilai ?></h3><small class="text-muted">Perlu Dinilai</small></div></div></a></div>
        </div>



        <div class="row g-3 teacher-overview-grid">
            <div class="col-lg-7 teacher-content-primary" id="pengajaran-saya"><section class="card teacher-panel h-100"><div class="card-body p-4"><div class="dashboard-section-head d-flex align-items-center gap-2 mb-3"><span class="dashboard-section-icon bg-primary-subtle text-primary"><i class="fa-solid fa-book-open"></i></span><div><h2 class="h6 fw-bold mb-0">Pengajaran Saya</h2><small class="text-muted"><?= count($daftar_pengajaran) ?> kelas yang diampu</small></div></div><?php if(!$pengajaran_per_mapel): ?><div class="text-center py-4 text-muted small">Belum ada kelas atau mata pelajaran dari admin.</div><?php else: ?><div class="teaching-groups"><?php foreach($pengajaran_per_mapel as $nama_mapel=>$daftar_kelas): ?><details class="teaching-group"><summary><span class="teaching-group-title"><strong><?= sanitize($nama_mapel) ?></strong><small><?= count($daftar_kelas) ?> kelas</small></span></summary><div class="teaching-list"><?php foreach($daftar_kelas as $p): ?><div class="teaching-row"><span class="teaching-row-class"><strong><?= sanitize($p['nama_kelas']) ?></strong></span><span class="teaching-student-count"><?= (int)$p['total_siswa'] ?> siswa</span><div class="dropdown"><button class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">Kelola</button><ul class="dropdown-menu dropdown-menu-end"><li><a class="dropdown-item" href="materi.php?pengajaran_id=<?= (int)$p['pengajaran_id'] ?>"><i class="fa-solid fa-book-open me-2 text-primary"></i>Materi</a></li><li><a class="dropdown-item" href="tugas.php?pengajaran_id=<?= (int)$p['pengajaran_id'] ?>"><i class="fa-solid fa-list-check me-2 text-warning"></i>Tugas</a></li><li><a class="dropdown-item" href="ujian.php?pengajaran_id=<?= (int)$p['pengajaran_id'] ?>"><i class="fa-solid fa-file-pen me-2 text-danger"></i>Ulangan Harian</a></li><li><a class="dropdown-item" href="rekap_nilai_guru.php?pengajaran_id=<?= (int)$p['pengajaran_id'] ?>"><i class="fa-solid fa-chart-column me-2 text-success"></i>Rekap Nilai</a></li></ul></div></div><?php endforeach ?></div></details><?php endforeach ?></div><?php endif ?></div></section></div>

            <div class="col-lg-5 teacher-content-secondary" id="antrean-penilaian"><section class="card teacher-panel h-100"><div class="card-body p-4"><div class="dashboard-section-head d-flex justify-content-between align-items-center gap-2 mb-3"><div class="d-flex align-items-center gap-2"><span class="dashboard-section-icon bg-warning-subtle text-warning"><i class="fa-solid fa-clock-rotate-left"></i></span><div><h2 class="h6 fw-bold mb-0">Perlu Dinilai</h2><small class="text-muted"><?= count($recent_submissions) ?> terbaru</small></div></div><a href="tugas_penilaian.php" class="small text-decoration-none">Lihat semua</a></div>
                <?php if(!$recent_submissions): ?><div class="grading-empty"><div><span class="grading-empty-icon bg-success-subtle text-success"><i class="fa-solid fa-check"></i></span><p class="small mb-0">Semua tugas sudah dinilai.</p></div></div><?php else: ?><div class="grading-list"><?php foreach($recent_submissions as $sub): ?><article class="grading-compact"><span class="grading-compact-icon bg-warning-subtle text-warning"><i class="fa-solid fa-file-circle-check"></i></span><div class="item-copy flex-grow-1"><strong class="d-block small"><?= sanitize($sub['nama_siswa']) ?></strong><small class="text-muted d-block"><?= sanitize($sub['judul_tugas']) ?> &middot; <?= sanitize($sub['nama_kelas']) ?></small><small class="text-primary"><?= date('d M, H:i',strtotime($sub['dikumpulkan_pada'])) ?></small></div><a href="tugas_penilaian.php?id=<?= (int)$sub['pengumpulan_id'] ?>" class="btn btn-sm btn-outline-warning">Nilai</a></article><?php endforeach ?></div><?php endif; ?>
            </div></section></div>
        <section class="card teacher-panel meeting-summary mb-4" aria-labelledby="totalPertemuanGuru"><div class="card-body"><div class="meeting-summary-head d-flex align-items-center gap-2 mb-3"><span class="meeting-summary-icon bg-success-subtle text-success"><i class="fa-solid fa-calendar-check"></i></span><div><small class="meeting-summary-eyebrow text-success fw-semibold">REKAP PEMBELAJARAN</small><h2 class="h6 fw-bold mb-0" id="totalPertemuanGuru">Pertemuan per Mapel &amp; Kelas</h2><small class="meeting-panel-subtitle"><?= count($daftar_pengajaran) ?> kelas pembelajaran</small></div></div><?php if(!$pengajaran_per_mapel): ?><p class="small text-muted mb-0">Belum ada pengajaran dari admin.</p><?php else: ?><div class="meeting-groups"><?php foreach($pengajaran_per_mapel as $nama_mapel=>$daftar_kelas): ?><details class="meeting-group"><summary><span class="meeting-group-title"><strong><?= sanitize($nama_mapel) ?></strong><small><?= count($daftar_kelas) ?> kelas · ketuk untuk melihat rincian</small></span></summary><div class="meeting-group-list"><?php foreach($daftar_kelas as $p): $jumlah_pertemuan=$pertemuan_per_pengajaran[(int)$p['pengajaran_id']]??0; ?><a href="materi.php?pengajaran_id=<?= (int)$p['pengajaran_id'] ?>" class="meeting-item"><span class="meeting-item-copy"><span class="meeting-item-class"><?= sanitize($p['nama_kelas']) ?></span></span><span class="meeting-item-count"><strong><?= $jumlah_pertemuan ?></strong><small>Pertemuan</small></span></a><?php endforeach ?></div></details><?php endforeach ?></div><?php endif ?></div></section>
        </div>
    </main>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
