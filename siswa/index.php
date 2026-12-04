<?php
require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/helper.php';
require_once __DIR__ . '/../config/auth.php';

// Dashboard ini hanya dapat diakses oleh Siswa (role_id = 3).
check_access([3]);

$db = Database::getInstance();
$user_id = $_SESSION['user_id'];

// 1. Ambil Data Detail Siswa & Kelas
$stmt_siswa = $db->prepare("
    SELECT s.*, k.nama_kelas, k.tingkat 
    FROM siswa s 
    JOIN kelas k ON s.kelas_id = k.id 
    WHERE s.user_id = ?
");
$stmt_siswa->execute([$user_id]);
$siswa = $stmt_siswa->fetch();
if (!$siswa) {
    http_response_code(404);
    exit('Data siswa atau kelas tidak ditemukan.');
}

$siswa_id = $siswa['id'] ?? 0;
$kelas_id = $siswa['kelas_id'] ?? 0;

// Endpoint read-only lonceng, tetap melalui validasi session dan profil siswa di atas.
if (($_GET['dashboard_notifications'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    $notifications = [];
    $fetch_notice = static function(string $sql, array $params) use ($db): array {
        $stmt = $db->prepare($sql); $stmt->execute($params); return $stmt->fetchAll();
    };
    $now_notice = time();
    $attendance_notices = $fetch_notice("SELECT sa.id,m.nama_mapel,sa.waktu_tutup FROM sesi_absensi sa
        JOIN pengajaran p ON p.id=sa.pengajaran_id JOIN mapel m ON m.id=p.mapel_id
        WHERE p.kelas_id=? AND sa.status='Dibuka' AND NOW() BETWEEN sa.waktu_buka AND sa.waktu_tutup
        AND NOT EXISTS(SELECT 1 FROM detail_absensi da WHERE da.sesi_absensi_id=sa.id AND da.siswa_id=?)
        ORDER BY sa.waktu_tutup LIMIT 10", [$kelas_id,$siswa_id]);
    foreach ($attendance_notices as $row) {
        $end = strtotime($row['waktu_tutup']); $urgent = $end-$now_notice<=900;
        $notifications[] = ['key'=>'absensi-'.$row['id'],'title'=>$urgent?'Absensi segera ditutup':'Absensi dibuka',
            'detail'=>$row['nama_mapel'],'url'=>'absensi.php','expires'=>$end,'priority'=>$urgent?0:1,'icon'=>'fa-user-check'];
    }
    $task_notices = $fetch_notice("SELECT t.id,t.judul,m.nama_mapel,t.deadline FROM tugas t
        JOIN pengajaran p ON p.id=t.pengajaran_id JOIN mapel m ON m.id=p.mapel_id
        JOIN akses_pertemuan ap ON ap.pengajaran_id=t.pengajaran_id AND ap.pertemuan_ke=t.pertemuan_ke AND ap.status='Dibuka'
        WHERE p.kelas_id=? AND t.deadline BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 15 MINUTE)
        AND NOT EXISTS(SELECT 1 FROM pengumpulan_tugas pt WHERE pt.tugas_id=t.id AND pt.siswa_id=?)
        AND (NOT EXISTS(SELECT 1 FROM materi mat WHERE mat.pengajaran_id=t.pengajaran_id AND mat.pertemuan_ke=t.pertemuan_ke)
        OR EXISTS(SELECT 1 FROM materi mat JOIN materi_siswa_dibaca md ON md.materi_id=mat.id AND md.siswa_id=? WHERE mat.pengajaran_id=t.pengajaran_id AND mat.pertemuan_ke=t.pertemuan_ke))
        ORDER BY t.deadline LIMIT 10", [$kelas_id,$siswa_id,$siswa_id]);
    foreach ($task_notices as $row) $notifications[] = ['key'=>'tugas-'.$row['id'],'title'=>'Deadline tugas hampir habis',
        'detail'=>$row['nama_mapel'].' ? '.$row['judul'],'url'=>'tugas.php#tugas-'.(int)$row['id'],'expires'=>strtotime($row['deadline']),'priority'=>0,'icon'=>'fa-list-check'];
    $exam_notices = $fetch_notice("SELECT u.id,u.nama_ujian,m.nama_mapel,u.waktu_mulai,
        CASE WHEN su.status='Berlangsung' THEN LEAST(u.waktu_selesai,DATE_ADD(su.waktu_mulai, INTERVAL u.durasi_menit MINUTE)) ELSE u.waktu_selesai END AS batas
        FROM ujian u JOIN pengajaran p ON p.id=u.pengajaran_id JOIN mapel m ON m.id=p.mapel_id
        LEFT JOIN sesi_ujian su ON su.ujian_id=u.id AND su.siswa_id=?
        WHERE p.kelas_id=? AND (su.id IS NULL OR su.status<>'Selesai') AND u.waktu_selesai>=NOW()
        HAVING batas>NOW() AND (waktu_mulai BETWEEN NOW() AND DATE_ADD(NOW(),INTERVAL 15 MINUTE) OR batas<=DATE_ADD(NOW(),INTERVAL 15 MINUTE))
        ORDER BY batas LIMIT 10", [$siswa_id,$kelas_id]);
    foreach ($exam_notices as $row) {
        $starts = strtotime($row['waktu_mulai']); $soon = $starts>$now_notice;
        $notifications[] = ['key'=>'ujian-'.$row['id'],'title'=>$soon?'Ulangan segera dimulai':'Waktu ulangan hampir habis',
            'detail'=>$row['nama_mapel'].' ? '.$row['nama_ujian'],'url'=>$soon?'ujian.php':'ujian_kerjakan.php?id='.(int)$row['id'],
            'expires'=>$soon?$starts:strtotime($row['batas']),'priority'=>$soon?1:0,'icon'=>'fa-file-pen'];
    }
    // Tidak ada waktu penilaian tugas: sebut nilai tersedia, bukan baru dinilai.
    $grade_notices = $fetch_notice("SELECT * FROM (
        SELECT pt.id,'tugas' AS jenis,t.judul AS nama,m.nama_mapel,pt.dikumpulkan_pada AS tanggal,t.id AS target
        FROM pengumpulan_tugas pt JOIN tugas t ON t.id=pt.tugas_id JOIN pengajaran p ON p.id=t.pengajaran_id JOIN mapel m ON m.id=p.mapel_id
        WHERE pt.siswa_id=? AND p.kelas_id=? AND pt.nilai IS NOT NULL
        UNION ALL
        SELECT nu.id,'ujian' AS jenis,u.nama_ujian AS nama,m.nama_mapel,nu.selesai_pada AS tanggal,u.id AS target
        FROM nilai_ujian nu JOIN ujian u ON u.id=nu.ujian_id JOIN pengajaran p ON p.id=u.pengajaran_id JOIN mapel m ON m.id=p.mapel_id
        WHERE nu.siswa_id=? AND p.kelas_id=? AND nu.nilai_total IS NOT NULL
        AND EXISTS(SELECT 1 FROM sesi_ujian su WHERE su.ujian_id=nu.ujian_id AND su.siswa_id=nu.siswa_id AND su.status='Selesai')
        ) grades ORDER BY tanggal DESC,jenis,id DESC LIMIT 5",[$siswa_id,$kelas_id,$siswa_id,$kelas_id]);
    foreach ($grade_notices as $row) $notifications[] = ['key'=>'nilai-'.$row['jenis'].'-'.$row['id'],'title'=>'Nilai tersedia',
        'detail'=>$row['nama_mapel'].' ? '.$row['nama'],'url'=>$row['jenis']==='tugas'?'tugas.php#tugas-'.(int)$row['target']:'ujian.php?status=selesai',
        'expires'=>null,'priority'=>2,'icon'=>'fa-graduation-cap'];
    require_once __DIR__.'/../includes/pesan_remedial.php';
    foreach(prm_student_messages($db,(int)$siswa_id,true) as $message)$notifications[]=['key'=>'remedial-'.$message['id'],'title'=>prm_task($db,(int)$message['id'])?'Tugas remedial dari guru':'Pesan remedial dari guru','detail'=>$message['nama_mapel'].' - Nilai '.number_format((float)$message['nilai_akhir'],2,',','.').' / KKM '.number_format((float)$message['kkm'],2,',','.'),'url'=>'pesan_remedial.php#pesan-'.(int)$message['id'],'expires'=>null,'priority'=>0,'icon'=>'fa-envelope'];
    usort($notifications,static fn($a,$b)=>($a['priority']<=>$b['priority']) ?: (($a['expires']??PHP_INT_MAX)<=>($b['expires']??PHP_INT_MAX)));
    echo json_encode(['items'=>array_slice($notifications,0,20),'serverTime'=>$now_notice], JSON_THROW_ON_ERROR);
    exit;
}

require_once __DIR__.'/../includes/student_attendance_warning.php';
$attendance_warnings=student_attendance_warnings($db,(int)$siswa_id);
require_once __DIR__.'/../includes/pesan_remedial.php';
$remedial_warning=prm_pending_summary($db,(int)$siswa_id);
// Kredit aktivitas dan target hanya untuk tingkat kelas saat ini.
require_once __DIR__.'/../includes/kak_klaim.php';
$tingkat_kredit=$siswa['tingkat']??'';
$tingkat_kredit_label=['X'=>'10 (X)','XI'=>'11 (XI)','XII'=>'12 (XII)'][$tingkat_kredit]??'belum ditentukan';
$aktivitas_ringkasan=kak_status_summary($db,(int)$_SESSION['user_id']);
$total_poin_kredit=$aktivitas_ringkasan['approved'];
$target_kredit_kumulatif=$aktivitas_ringkasan['total'];
$persentase_kredit=$target_kredit_kumulatif>0?(int)round($total_poin_kredit/$target_kredit_kumulatif*100):0;

require_once __DIR__.'/../includes/kredit_poin.php';
$kps_aktif = kps_ready($db);
$saldo_kredit_poin = $kps_aktif ? kps_summary($db, (int)$siswa_id)['saldo'] : null;
$credit_palette=static function(?int $percent):array{
    if($percent===null)return ['#e2e8f0','#f1f5f9','#475569'];
    if($percent>=100)return ['#6ee7b7','#d1fae5','#065f46'];
    if($percent>=75)return ['#bef264','#ecfccb','#365314'];
    if($percent>=50)return ['#fde047','#fef9c3','#713f12'];
    if($percent>=25)return ['#fdba74','#ffedd5','#9a3412'];
    return ['#fda4af','#ffe4e6','#9f1239'];
};
$activity_palette=$credit_palette($persentase_kredit);
$discipline_palette=$credit_palette($kps_aktif?(int)round($saldo_kredit_poin/max(1,KPS_SALDO_AWAL)*100):null);

// Materi yang belum pernah dibuka siswa.
$stmt_materi_baru=$db->prepare("SELECT COUNT(*) AS total, COUNT(md.materi_id) AS selesai FROM materi mat JOIN pengajaran p ON p.id=mat.pengajaran_id JOIN akses_pertemuan ap ON ap.pengajaran_id=mat.pengajaran_id AND ap.pertemuan_ke=mat.pertemuan_ke AND ap.status='Dibuka' LEFT JOIN materi_siswa_dibaca md ON md.materi_id=mat.id AND md.siswa_id=? WHERE p.kelas_id=?");
$stmt_materi_baru->execute([$siswa_id,$kelas_id]);$progress_materi=$stmt_materi_baru->fetch();
$materi_baru=(int)$progress_materi['total']-(int)$progress_materi['selesai'];

// Sesi absensi yang sedang berlangsung dan belum di-check-in siswa.
$stmt_absensi_menunggu=$db->prepare("SELECT COUNT(*) FROM sesi_absensi sa JOIN pengajaran p ON p.id=sa.pengajaran_id LEFT JOIN detail_absensi da ON da.sesi_absensi_id=sa.id AND da.siswa_id=? WHERE p.kelas_id=? AND sa.status='Dibuka' AND NOW() BETWEEN sa.waktu_buka AND sa.waktu_tutup AND da.id IS NULL");
$stmt_absensi_menunggu->execute([$siswa_id,$kelas_id]);$absensi_menunggu=(int)$stmt_absensi_menunggu->fetchColumn();

// Kehadiran hari ini mengikuti sesi dan status existing; dashboard hanya membaca.
$tanggal_kehadiran = date('Y-m-d');
$stmt_kehadiran_hari_ini = $db->prepare("
    SELECT sa.id, sa.pertemuan_ke, sa.waktu_buka, m.nama_mapel, g.nama_lengkap AS nama_guru, da.status
    FROM sesi_absensi sa
    JOIN pengajaran p ON p.id = sa.pengajaran_id
    JOIN mapel m ON m.id = p.mapel_id
    JOIN guru g ON g.id = p.guru_id
    LEFT JOIN detail_absensi da ON da.sesi_absensi_id = sa.id AND da.siswa_id = ?
    WHERE p.kelas_id = ? AND sa.tanggal = ?
    ORDER BY sa.waktu_buka ASC, sa.id ASC
");
$stmt_kehadiran_hari_ini->execute([$siswa_id, $kelas_id, $tanggal_kehadiran]);
$kehadiran_hari_ini = $stmt_kehadiran_hari_ini->fetchAll();
$ringkasan_kehadiran = [];
foreach ($kehadiran_hari_ini as $sesi_kehadiran) {
    $status_ringkas = $sesi_kehadiran['status'] ?: 'Belum Absen';
    $ringkasan_kehadiran[$status_ringkas] = ($ringkasan_kehadiran[$status_ringkas] ?? 0) + 1;
}

$tampilan_kehadiran = [
    'Hadir' => ['success', 'fa-circle-check'],
    'Izin' => ['primary', 'fa-circle-info'],
    'Sakit' => ['warning', 'fa-notes-medical'],
    'Alpa' => ['danger', 'fa-circle-xmark'],
    'Belum Absen' => ['secondary', 'fa-clock'],
];

// 3. Ambil Daftar Ulangan Harian Online Mendatang / Berlangsung
$stmt_cbt = $db->prepare("
    SELECT u.*, m.nama_mapel, g.nama_lengkap as nama_guru, su.status AS status_sesi
    FROM ujian u
    JOIN pengajaran p ON u.pengajaran_id = p.id
    JOIN mapel m ON p.mapel_id = m.id
    JOIN guru g ON p.guru_id = g.id
    LEFT JOIN sesi_ujian su ON su.ujian_id=u.id AND su.siswa_id=?
    WHERE p.kelas_id = ? AND u.waktu_selesai >= NOW() AND (su.id IS NULL OR su.status<>'Selesai')
    ORDER BY u.waktu_mulai ASC
    LIMIT 3
");
$stmt_cbt->execute([$siswa_id,$kelas_id]);
$daftar_ujian = $stmt_cbt->fetchAll();

// Prioritaskan tugas aktif, lalu terlambat, dan terakhir yang sudah dikumpulkan.
$stmt_tugas_dekat = $db->prepare("
    SELECT t.id, t.judul, t.deadline, t.pertemuan_ke, m.nama_mapel,
           pt.id AS pengumpulan_id, (t.deadline < NOW()) AS lewat_deadline
    FROM tugas t
    JOIN pengajaran p ON p.id = t.pengajaran_id
    JOIN mapel m ON m.id = p.mapel_id
    JOIN akses_pertemuan ap ON ap.pengajaran_id=t.pengajaran_id
                           AND ap.pertemuan_ke=t.pertemuan_ke AND ap.status='Dibuka'
    LEFT JOIN pengumpulan_tugas pt ON pt.tugas_id = t.id AND pt.siswa_id = ?
    WHERE p.kelas_id = ?
    AND (NOT EXISTS(
        SELECT 1 FROM materi mat
        WHERE mat.pengajaran_id=t.pengajaran_id AND mat.pertemuan_ke=t.pertemuan_ke
    ) OR (
        EXISTS(
            SELECT 1 FROM materi mat JOIN materi_siswa_dibaca msb
            ON msb.materi_id=mat.id AND msb.siswa_id=?
            WHERE mat.pengajaran_id=t.pengajaran_id AND mat.pertemuan_ke=t.pertemuan_ke
        )
    ))
    ORDER BY CASE WHEN pt.id IS NOT NULL THEN 2 WHEN t.deadline < NOW() THEN 1 ELSE 0 END,
             CASE WHEN pt.id IS NULL AND t.deadline >= NOW() THEN t.deadline END ASC,
             t.deadline DESC, t.id DESC
    LIMIT 3
");
$stmt_tugas_dekat->execute([$siswa_id, $kelas_id, $siswa_id]);
$tugas_terdekat = $stmt_tugas_dekat->fetchAll();

// Filter progres hanya untuk pengajaran kelas siswa yang sedang login.
$stmt_progress_mapel = $db->prepare("SELECT p.id, m.nama_mapel, g.nama_lengkap AS nama_guru, p.semester, p.tahun_ajaran FROM pengajaran p JOIN mapel m ON m.id=p.mapel_id JOIN guru g ON g.id=p.guru_id WHERE p.kelas_id=? ORDER BY m.nama_mapel, g.nama_lengkap, p.tahun_ajaran DESC, p.semester");
$stmt_progress_mapel->execute([$kelas_id]);
$progress_mapel_list = $stmt_progress_mapel->fetchAll();
$progress_pengajaran_id = (int)($_GET['progress_pengajaran_id'] ?? 0);
if (!in_array($progress_pengajaran_id, array_map('intval', array_column($progress_mapel_list, 'id')), true)) $progress_pengajaran_id = 0;
$filter_progress = $progress_pengajaran_id > 0 ? ' AND p.id=' . $progress_pengajaran_id : '';
if ($progress_pengajaran_id > 0) {
    $stmt_progress_materi = $db->prepare("SELECT COUNT(*) AS total, COUNT(md.materi_id) AS selesai FROM materi mat JOIN pengajaran p ON p.id=mat.pengajaran_id JOIN akses_pertemuan ap ON ap.pengajaran_id=mat.pengajaran_id AND ap.pertemuan_ke=mat.pertemuan_ke AND ap.status='Dibuka' LEFT JOIN materi_siswa_dibaca md ON md.materi_id=mat.id AND md.siswa_id=? WHERE p.kelas_id=? AND p.id=?");
    $stmt_progress_materi->execute([$siswa_id, $kelas_id, $progress_pengajaran_id]);
    $progress_materi = $stmt_progress_materi->fetch();
}

// Agregasi progres sekali per kategori, tanpa menyimpan hasil atau query di loop.
$stmt_progress_tugas = $db->prepare("
    SELECT COUNT(*) AS total, COUNT(pt.id) AS selesai
    FROM tugas t
    JOIN pengajaran p ON p.id=t.pengajaran_id
    JOIN akses_pertemuan ap ON ap.pengajaran_id=t.pengajaran_id
        AND ap.pertemuan_ke=t.pertemuan_ke AND ap.status='Dibuka'
    LEFT JOIN pengumpulan_tugas pt ON pt.tugas_id=t.id AND pt.siswa_id=?
    WHERE p.kelas_id=? $filter_progress
    AND (NOT EXISTS(
        SELECT 1 FROM materi mat WHERE mat.pengajaran_id=t.pengajaran_id AND mat.pertemuan_ke=t.pertemuan_ke
    ) OR EXISTS(
        SELECT 1 FROM materi mat JOIN materi_siswa_dibaca md ON md.materi_id=mat.id AND md.siswa_id=?
        WHERE mat.pengajaran_id=t.pengajaran_id AND mat.pertemuan_ke=t.pertemuan_ke
    ))
");
$stmt_progress_tugas->execute([$siswa_id, $kelas_id, $siswa_id]);
$progress_tugas = $stmt_progress_tugas->fetch();

$progress_belajar = [
    ['label'=>'Tugas', 'data'=>$progress_tugas, 'aksi'=>'dikumpulkan', 'catatan'=>'Tugas yang sudah dapat diakses', 'warna'=>'primary', 'ikon'=>'fa-list-check'],
    ['label'=>'Materi', 'data'=>$progress_materi, 'aksi'=>'dibuka', 'catatan'=>'Materi pada pertemuan terbuka', 'warna'=>'info', 'ikon'=>'fa-book-open-reader'],
];
$progress_belajar = array_values(array_filter($progress_belajar, static fn($item) => (int)$item['data']['total'] > 0));


// Nilai milik siswa dari session tervalidasi; tanggal aktivitas existing, bukan tanggal penilaian.
$stmt_nilai_terbaru = $db->prepare("
    SELECT jenis, nama_mapel, nama_aktivitas, nilai, tanggal
    FROM (
        SELECT 'Tugas' AS jenis, pt.id AS sumber_id, m.nama_mapel,
               t.judul AS nama_aktivitas, pt.nilai, pt.dikumpulkan_pada AS tanggal
        FROM pengumpulan_tugas pt
        JOIN tugas t ON t.id=pt.tugas_id
        JOIN pengajaran p ON p.id=t.pengajaran_id
        JOIN mapel m ON m.id=p.mapel_id
        WHERE pt.siswa_id=? AND p.kelas_id=? AND pt.nilai IS NOT NULL
        UNION ALL
        SELECT 'Ulangan' AS jenis, nu.id AS sumber_id, m.nama_mapel,
               u.nama_ujian AS nama_aktivitas, nu.nilai_total AS nilai, nu.selesai_pada AS tanggal
        FROM nilai_ujian nu
        JOIN ujian u ON u.id=nu.ujian_id
        JOIN pengajaran p ON p.id=u.pengajaran_id
        JOIN mapel m ON m.id=p.mapel_id
        WHERE nu.siswa_id=? AND p.kelas_id=? AND nu.nilai_total IS NOT NULL
          AND EXISTS (SELECT 1 FROM sesi_ujian su WHERE su.ujian_id=nu.ujian_id
                      AND su.siswa_id=nu.siswa_id AND su.status='Selesai')
    ) nilai_siswa
    ORDER BY tanggal DESC, jenis ASC, sumber_id DESC
    LIMIT 5
");
$stmt_nilai_terbaru->execute([$siswa_id, $kelas_id, $siswa_id, $kelas_id]);
$nilai_terbaru = $stmt_nilai_terbaru->fetchAll();





?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>
<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
<style>
    .student-dashboard {
        --student-blue:#2563eb; --student-bg:#f5f7fb; --student-radius:16px;
        --student-shadow:0 3px 12px rgba(15,23,42,.045);
        background:var(--student-bg); min-width:0; line-height:1.5;
    }
    .student-dashboard .student-topbar { position:sticky; top:0; z-index:20; background:rgba(255,255,255,.96); backdrop-filter:blur(10px); border-bottom:1px solid #e9edf5; }
    .student-dashboard .min-w-0 { min-width:0; }
    .student-dashboard .student-main { width:100%; max-width:1180px; margin:0 auto; }
    .student-dashboard .welcome-card {
        min-height:156px; border-radius:var(--student-radius); color:#fff; overflow:hidden; position:relative;
        background-image:linear-gradient(110deg,rgba(23,37,84,.94) 0%,rgba(29,78,216,.82) 58%,rgba(37,99,235,.64) 100%),url('../assets/img/batikjb.webp');
        background-size:cover; background-position:center; background-repeat:no-repeat;
        display:flex; flex-direction:column; justify-content:center; box-shadow:var(--student-shadow);
    }
    .student-dashboard .welcome-card::after { content:""; position:absolute; inset:0; background:linear-gradient(90deg,rgba(15,23,42,.18),transparent 70%); pointer-events:none; }
    .student-dashboard .welcome-card > * { position:relative; z-index:1; }
    .student-dashboard .welcome-layout { display:flex; flex-wrap:wrap; align-items:center; gap:24px; }
    .student-dashboard .welcome-profile { flex:1 1 240px; min-width:0; overflow-wrap:anywhere; }
    .student-dashboard .welcome-card h1 { margin-top:6px; line-height:1.35; }
    .student-dashboard .welcome-meta { font-size:.85rem; }
    .student-dashboard .student-credit-link { flex:1 1 310px; max-width:410px; min-width:0; min-height:84px; padding:14px 16px; border:1px solid rgba(255,255,255,.85); border-radius:var(--student-radius); background:rgba(255,255,255,.97); color:#1d4ed8; text-decoration:none; display:flex; align-items:center; gap:14px; box-shadow:var(--student-shadow); transition:background .18s ease,box-shadow .18s ease; }
    .student-dashboard .student-credit-link:hover { color:#1d4ed8; background:#fff; box-shadow:0 4px 14px rgba(15,23,42,.08); }
    .student-dashboard .student-credit-score { width:54px; height:54px; flex:0 0 54px; padding:4px; border-radius:12px; display:grid; place-items:center; color:#fff; background:linear-gradient(135deg,#2563eb,#1d4ed8); font-size:1.6rem; line-height:1; font-weight:800; font-variant-numeric:tabular-nums; letter-spacing:-.04em; }
    .student-dashboard .student-credit-score.is-long { font-size:1.05rem; }
    .student-dashboard .student-credit-copy { min-width:0; overflow-wrap:anywhere; }
    .student-dashboard .student-credit-copy strong { display:block; font-size:1rem; line-height:1.4; }
    .student-dashboard .student-credit-copy small { display:block; margin-top:4px; color:#64748b; font-size:.8rem; }
    .student-dashboard .student-credit-copy small b { color:#1e40af; }
    .student-dashboard .quick-link { height:100%; min-height:112px; padding:16px 12px; border:1px solid #e8edf5; border-radius:var(--student-radius); background:#fff; color:#172033; text-decoration:none; text-align:center; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:12px; font-size:.95rem; font-weight:600; box-shadow:var(--student-shadow); transition:border-color .18s ease,background .18s ease; }
    .student-dashboard .quick-link:hover { border-color:#b6ccf5; background:#f8faff; }
    .student-dashboard .quick-icon { width:44px; height:44px; flex:0 0 44px; border-radius:12px; display:grid; place-items:center; font-size:1.1rem; }
    .student-dashboard .quick-icon > i { width:1.25em; text-align:center; }
    .student-dashboard .section-card { border:1px solid #e8edf5; border-radius:var(--student-radius); box-shadow:var(--student-shadow); }
    .student-dashboard .section-heading { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:4px 12px; margin-bottom:8px; }
    .student-dashboard .section-heading h2 { flex:1 1 160px; line-height:1.5; }
    .student-dashboard .section-heading h2 i { display:inline-block; width:1.25em; text-align:center; }
    .student-dashboard .section-heading > a { display:inline-flex; align-items:center; min-height:44px; padding:8px 0; flex-shrink:0; font-weight:600; }
    .student-dashboard .item-row { text-decoration:none; color:inherit; display:flex; align-items:center; gap:12px; padding:16px 0; border-bottom:1px solid #edf0f5; min-width:0; }
    .student-dashboard .item-row:last-child { border-bottom:0; padding-bottom:0; }
    .student-dashboard a.item-row:hover .item-copy strong { color:var(--student-blue); }
    .student-dashboard .item-copy { min-width:0; flex:1; }
    .student-dashboard .item-copy strong { font-size:.93rem; line-height:1.45; }
    .student-dashboard .item-copy small { display:block; margin-top:3px; font-size:.8rem; }
    .student-dashboard .item-copy strong,.student-dashboard .item-copy small { overflow-wrap:anywhere; }
    .student-dashboard .btn { min-height:44px; padding:10px 14px; border-radius:10px; display:inline-flex; align-items:center; justify-content:center; }
    .student-dashboard .item-row > .btn { flex-shrink:0; min-width:66px; }
    .student-dashboard a:focus-visible,.student-dashboard button:focus-visible { outline:3px solid var(--student-blue); outline-offset:3px; }
    .student-dashboard .welcome-card a:focus-visible { outline-color:#facc15; }
    .student-dashboard .attendance-alert { padding:16px; border-radius:var(--student-radius); margin-bottom:24px; box-shadow:var(--student-shadow)!important; }
    .student-dashboard .progress-subject-select { flex:1 1 240px; width:0; min-width:0; max-width:100%; }
    .student-dashboard #progressBelajar { scroll-margin-top:100px; }
    .student-dashboard .student-grade-strip { display:flex; gap:12px; overflow-x:auto; min-width:0; padding:4px 3px 12px; scroll-snap-type:x proximity; }
    .student-dashboard .student-grade-strip:focus-visible { outline:3px solid var(--student-blue); outline-offset:3px; border-radius:10px; }
    .student-dashboard .student-grade-card { flex:0 0 min(280px,85%); min-width:0; padding:16px; border:1px solid #e8edf5; border-radius:14px; background:#f8faff; display:grid; grid-template-columns:1fr auto; align-content:start; align-items:center; gap:12px; scroll-snap-align:start; }
    .student-dashboard .student-grade-card .item-copy { grid-column:1 / -1; grid-row:2; }
    .student-dashboard .student-grade-card > .badge { grid-column:2; grid-row:1; }
    .student-dashboard .student-learning-progress { height:8px; border-radius:8px; }
    .student-dashboard .attendance-today-details summary { cursor:pointer; min-height:44px; padding:12px 0; width:fit-content; }
    .student-dashboard .attendance-today-details summary:focus-visible { outline:3px solid var(--student-blue); outline-offset:3px; }
    .student-dashboard .attendance-today-scroll { max-height:260px; overflow-y:auto; padding-right:8px; scrollbar-gutter:stable; }
    .student-dashboard .attendance-today-list > li + li { border-top:1px solid #edf0f5; }
    .student-dashboard .attendance-today-copy { min-width:0; flex:1 1 160px; overflow-wrap:anywhere; }
    .student-dashboard .attendance-today-list .badge { flex-shrink:0; }
    @media (max-width:1199.98px) {
        .student-dashboard .student-credit-link { max-width:none; }
    }
    @media (max-width:575.98px) {
        .student-dashboard { --student-radius:14px; }
        .student-dashboard .student-topbar { padding:12px 16px!important; }
        .student-dashboard .student-main { padding:16px!important; }
        .student-dashboard .welcome-card { padding:20px!important; }
        .student-dashboard .welcome-layout { gap:20px; }
        .student-dashboard .welcome-profile { flex-basis:100%; }
        .student-dashboard .welcome-card h1 { font-size:1.2rem; }
        .student-dashboard .welcome-meta { font-size:.8rem; }
        .student-dashboard .student-credit-link { flex-basis:100%; padding:12px; gap:10px; }
        .student-dashboard .student-credit-score { width:48px; height:48px; flex-basis:48px; font-size:1.45rem; }
        .student-dashboard .student-credit-score.is-long { font-size:1rem; }
        .student-dashboard .student-credit-copy strong { font-size:.93rem; }
        .student-dashboard .quick-link { min-height:108px; font-size:.88rem; }
        .student-dashboard .section-card .card-body { padding:16px!important; }
        .student-dashboard .item-row { gap:10px; }
        .student-dashboard .exam-item { flex-wrap:wrap; }
        .student-dashboard .exam-item .item-copy { flex-basis:calc(100% - 54px); }
        .student-dashboard .exam-item > .btn { margin-left:54px; }
    }
    @media (prefers-reduced-motion:reduce) {
        .student-dashboard .quick-link,.student-dashboard .student-credit-link { transition:none; }
    }
    .student-dashboard .student-tab-nav { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:4px; padding:8px; border-bottom:1px solid #e8edf5; }
    .student-dashboard .student-tab-nav .nav-link { min-height:44px; padding:10px 4px; font-size:.88rem; font-weight:600; color:#64748b; border-radius:10px; }
    .student-dashboard .student-tab-nav .nav-link.active { color:#fff; background:var(--student-blue); }
    .student-dashboard .student-tab-nav .nav-link:hover:not(.active) { color:#1d4ed8; background:#eff6ff; }
    .student-dashboard .student-learning-tabs,.student-dashboard .student-tab-section { min-width:0; }
    .student-dashboard .student-empty-state { display:flex; align-items:center; gap:10px; padding:8px 0; }
    .student-dashboard .student-empty-state > i { flex-shrink:0; }
    @media (max-width:575.98px) {
        .student-dashboard .welcome-card { min-height:0; padding:16px!important; }
        .student-dashboard .welcome-layout { gap:12px; }
        .student-dashboard .welcome-card h1 { margin-top:3px; margin-bottom:4px!important; font-size:1.1rem; }
        .student-dashboard .student-credit-link { min-height:60px; padding:10px; gap:10px; }
        .student-dashboard .student-credit-score { width:40px; height:40px; flex-basis:40px; font-size:1.25rem; }
        .student-dashboard .student-credit-copy strong { font-size:.85rem; }
        .student-dashboard .student-credit-copy small { font-size:.72rem; margin-top:2px; }
        .student-dashboard .quick-link { min-height:74px; padding:10px 8px; gap:6px; font-size:.8rem; }
        .student-dashboard .quick-link .quick-icon { width:32px; height:32px; flex-basis:32px; font-size:.95rem; border-radius:10px; }
        .student-dashboard .student-main > .mb-4 { margin-bottom:16px!important; }
        .student-dashboard .student-tab-section > .card-body { padding:16px!important; }
        .student-dashboard .student-tab-section .row.g-4 { --bs-gutter-y:16px; }
        .student-dashboard .student-tab-nav .nav-link { font-size:.8rem; }
    }
    /* Penyelarasan visual dashboard: biru sekolah, permukaan ringan, dan ruang lega. */
    .student-dashboard { --student-blue:#2459c4; --student-bg:#f5f7fb; --student-radius:20px; --student-shadow:0 6px 24px rgba(24,45,86,.035); color:#24324b; }
    .student-dashboard .student-main { max-width:1120px; }
    .student-dashboard .student-topbar { background:rgba(255,255,255,.92); border-color:#edf1f7; }
    .student-dashboard .welcome-card { min-height:170px; padding:28px!important; border:1px solid rgba(255,255,255,.12); background-image:linear-gradient(110deg,rgba(16,34,70,.98),rgba(28,65,131,.94) 60%,rgba(36,89,196,.88)),url('../assets/img/batikjb.webp'); box-shadow:0 10px 26px rgba(29,61,121,.12); }
    .student-dashboard .welcome-card::after { background:radial-gradient(ellipse at top right,rgba(161,193,255,.18),transparent 65%); }
    .student-dashboard .welcome-card h1 { font-size:1.65rem; font-weight:700!important; letter-spacing:-.035em; }
    .student-dashboard .welcome-meta { font-size:.8rem; }
    .student-dashboard .student-credit-link { flex:0 1 340px; min-height:76px; padding:14px; background:rgba(255,255,255,.09); border-color:rgba(255,255,255,.22); color:#fff; box-shadow:none; border-radius:16px; }
    .student-dashboard .student-credit-link:hover { color:#fff; background:rgba(255,255,255,.15); box-shadow:none; }
    .student-dashboard .student-credit-score { background:#fff; color:#2459c4; border-radius:12px; width:46px; height:46px; flex-basis:46px; }
    .student-dashboard .student-credit-copy strong { font-size:.9rem; }
    .student-dashboard .student-credit-copy small,.student-dashboard .student-credit-copy small b { color:#dbe7ff; }
    .student-dashboard .quick-link { flex-direction:row; justify-content:flex-start; min-height:86px; padding:18px; gap:14px; text-align:left; border-color:#e9edf5; border-radius:16px; box-shadow:0 2px 6px rgba(24,45,86,.02); }
    .student-dashboard .quick-link:hover { background:#fff; border-color:#b5c8ed; box-shadow:0 6px 16px rgba(24,45,86,.055); }
    .student-dashboard .quick-link > span:last-child { min-width:0; line-height:1.4; }
    .student-dashboard .quick-link > span:last-child small { display:block; font-size:.72rem; margin-top:2px; }
    .student-dashboard #menuCepat { font-size:.82rem; color:#627189; font-weight:600!important; }
    .student-dashboard .section-card { border-color:#e9edf5; }
    .student-dashboard .attendance-summary { background:#fbfcff; border-radius:16px; box-shadow:none; }
    .student-dashboard .attendance-summary h2 { font-size:.9rem; }
    .student-dashboard .attendance-summary .badge { font-weight:600; border-radius:8px; }
    .student-dashboard .student-learning-tabs { padding:8px; border-radius:22px; }
    .student-dashboard .student-tab-nav { border:0; border-radius:14px; background:#f2f5fa; margin:4px; padding:5px; gap:4px; }
    .student-dashboard .student-tab-nav .nav-link { color:#627189; border-radius:10px; min-height:44px; font-size:.85rem; }
    .student-dashboard .student-tab-nav .nav-link.active { background:#fff; color:#2459c4; box-shadow:0 2px 7px rgba(24,45,86,.08); }
    .student-dashboard .student-tab-section > .card-body { padding:24px!important; }
    .student-dashboard .student-tab-section h2 { font-size:1rem; letter-spacing:-.015em; }
    .student-dashboard .student-tab-section .form-select { border-color:#e1e7f0; background-color:#fbfcff; border-radius:10px; min-height:44px; font-size:.85rem; }
    .student-dashboard .student-tab-section .progress { background:#edf1f7; height:6px; }
    .student-dashboard .student-tab-section .progress-bar { border-radius:6px; }
    .student-dashboard .student-empty-state { padding:12px 0; color:#64748b; }
    .student-dashboard .student-grade-card { background:#fbfcff; border-radius:16px; border-color:#e9edf5; }
    @media (max-width:767.98px) {
        .student-dashboard .student-credit-link { flex-basis:100%; max-width:none; }
        .student-dashboard .welcome-layout { gap:18px; }
    }
    @media (max-width:575.98px) {
        .student-dashboard .student-main { padding:18px 16px 24px!important; }
        .student-dashboard .welcome-card { min-height:0; padding:20px!important; border-radius:20px; }
        .student-dashboard .welcome-card h1 { font-size:1.35rem; margin-top:5px; }
        .student-dashboard .welcome-profile > small { font-size:.75rem; }
        .student-dashboard .student-credit-link { min-height:64px; padding:10px 12px; gap:12px; }
        .student-dashboard .student-credit-score { width:40px; height:40px; flex-basis:40px; }
        .student-dashboard .student-credit-copy strong { font-size:.82rem; }
        .student-dashboard .student-credit-copy small { font-size:.72rem; line-height:1.45; }
        .student-dashboard .quick-link { min-height:72px; padding:12px 10px; gap:10px; font-size:.78rem; border-radius:14px; }
        .student-dashboard .quick-link .quick-icon { width:34px; height:34px; flex-basis:34px; font-size:.95rem; }
        .student-dashboard .student-main > .mb-4 { margin-bottom:20px!important; }
        .student-dashboard .student-learning-tabs { padding:5px; border-radius:18px; }
        .student-dashboard .student-tab-section > .card-body { padding:18px 14px!important; }
        .student-dashboard .student-tab-nav .nav-link { font-size:.78rem; }
    }
    .student-dashboard .progress-eyebrow { display:block; font-size:.62rem; letter-spacing:.14em; color:#71819d; font-weight:700; margin-bottom:8px; }
    .student-dashboard .progress-identity { display:flex; align-items:center; gap:12px; padding:12px; background:#f4f7fc; border-radius:12px; }
    .student-dashboard .progress-identity > div { min-width:0; overflow-wrap:anywhere; }
    .student-dashboard .progress-identity strong { display:block; font-size:.85rem; }
    .student-dashboard .progress-identity small { display:block; color:#64748b; font-size:.73rem; margin-top:3px; }
    .student-dashboard .progress-orbit-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; align-items:start; }
    .student-dashboard .progress-orbit-card { min-width:0; border:1px solid #e6edf6; border-radius:18px; background:linear-gradient(155deg,#fff,#f8fafd); overflow:hidden; }
    .student-dashboard .progress-orbit-card summary { list-style:none; cursor:pointer; display:flex; flex-direction:column; align-items:center; padding:16px 8px 12px; gap:10px; text-align:center; }
    .student-dashboard .progress-orbit-card summary::-webkit-details-marker { display:none; }
    .student-dashboard .progress-orbit-card summary:focus-visible { outline:3px solid var(--student-blue); outline-offset:-4px; border-radius:18px; }
    .student-dashboard .orbit-label { font-size:.8rem; font-weight:650; display:flex; align-items:center; gap:6px; }
    .student-dashboard .orbit-label i { color:var(--orbit-color); }
    .student-dashboard .progress-orbit { width:94px; height:94px; border-radius:50%; background:conic-gradient(var(--orbit-color) var(--orbit-value),#eaf0f7 0); display:grid; place-items:center; position:relative; }
    .student-dashboard .progress-orbit::before { content:""; position:absolute; inset:7px; border-radius:50%; background:#fff; box-shadow:0 2px 12px rgba(30,57,105,.04); }
    .student-dashboard .progress-orbit strong { position:relative; color:#253b61; font-size:1.6rem; letter-spacing:-.04em; font-variant-numeric:tabular-nums; }
    .student-dashboard .progress-orbit strong small { font-size:.75rem; margin-left:2px; color:#71819d; }
    .student-dashboard .orbit-count { font-size:.72rem; color:#61708a; overflow-wrap:anywhere; }
    .student-dashboard .orbit-hint { font-size:.65rem; color:#657694; }
    .student-dashboard .orbit-hint i { margin-left:3px; transition:transform .2s ease; }
    .student-dashboard .progress-orbit-card[open] .orbit-hint i { transform:rotate(180deg); }
    .student-dashboard .orbit-detail { border-top:1px solid #e6edf6; padding:12px; font-size:.73rem; color:#61708a; }
    .student-dashboard .orbit-detail p { margin-bottom:6px; }
    .student-dashboard #progressFeedback:empty { display:none; }
    .student-dashboard #interactiveProgress[aria-busy="true"] .progress-orbit-grid { opacity:.5; }
    .student-dashboard .tab-pane.active { animation:student-panel-in .2s ease-out; }
    @keyframes student-panel-in { from { opacity:.5; transform:translateY(3px); } to { opacity:1; transform:translateY(0); } }
    @media(min-width:992px) { .student-dashboard .progress-orbit-grid { grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); } }
    @media(prefers-reduced-motion:reduce) { .student-dashboard .tab-pane.active { animation:none; } .student-dashboard .orbit-hint i { transition:none; } }
    .student-dashboard .student-notification { position:relative; }
    .student-dashboard .notification-bell { position:relative; width:44px; height:44px; padding:10px; color:#334f7d; background:#f2f5fa; border:1px solid #e6edf7; border-radius:13px; font-size:1.15rem; }
    .student-dashboard .notification-count { position:absolute; top:-4px; right:-4px; padding:2px 5px; border-radius:20px; background:#c7384b; color:white; border:2px solid white; font-size:.62rem; line-height:1.3; }
    .student-dashboard .notification-panel { position:absolute; right:0; top:52px; width:360px; max-width:calc(100vw - 32px); border:1px solid #e3eaf5; border-radius:18px; background:#fff; box-shadow:0 16px 48px rgba(23,43,81,.18); overflow:hidden; z-index:100; }
    .student-dashboard .notification-heading { display:flex; justify-content:space-between; align-items:center; padding:12px 16px 4px; }
    .student-dashboard .notification-heading small { display:block; font-size:.72rem; color:#71819d; }
    .student-dashboard .notification-list { max-height:min(420px,60vh); overflow-y:auto; overscroll-behavior:contain; }
    .student-dashboard .notification-entry { display:flex; gap:10px; padding:13px 16px; color:#273b5b; text-decoration:none; border-top:1px solid #eef2f7; }
    .student-dashboard .notification-entry:hover { background:#f6f9ff; }
    .student-dashboard .notification-entry > i { padding-top:3px; color:#3868d9; }
    .student-dashboard .notification-entry.is-urgent > i { color:#c7384b; }
    .student-dashboard .notification-entry strong { display:block; font-size:.82rem; }
    .student-dashboard .notification-entry small { display:block; font-size:.73rem; color:#66758d; margin-top:3px; overflow-wrap:anywhere; }
    @media(max-width:575.98px) { .student-dashboard .notification-panel { position:fixed; top:78px; right:16px; left:16px; width:auto; max-width:none; } }
    .student-dashboard .welcome-card { min-height:0; padding:24px!important; border-radius:20px; }
    .student-dashboard .welcome-layout { display:grid; grid-template-columns:minmax(0,1fr) minmax(280px,360px); align-items:center; gap:24px; }
    .student-dashboard .welcome-profile { min-width:0; }
    .student-dashboard .welcome-card h1 { font-size:1.5rem; margin-top:6px; }
    .student-dashboard .student-credit-stack { min-width:0; width:100%; display:grid; gap:8px; }
    .student-dashboard .student-credit-stack .student-credit-link { display:grid; grid-template-columns:minmax(48px,max-content) minmax(0,1fr) 12px; align-items:center; gap:12px; width:100%; max-width:none; min-height:68px; padding:11px 12px; border-radius:12px; border-color:rgba(255,255,255,.18); background:rgba(255,255,255,.08); }
    .student-dashboard .student-credit-stack .student-credit-link:hover { background:rgba(255,255,255,.14); }
    .student-dashboard .student-credit-stack .student-credit-score { display:flex; align-items:center; justify-content:center; width:auto; min-width:48px; height:44px; padding:0 6px; border-radius:9px; font-size:1.25rem; line-height:1; letter-spacing:-.025em; white-space:nowrap; overflow-wrap:normal; word-break:normal; }
    .student-dashboard .student-credit-stack .student-credit-score.is-long { font-size:.85rem; }
    .student-dashboard .student-credit-copy strong { font-size:.85rem; font-weight:600; line-height:1.4; }
    .student-dashboard .student-credit-copy small { font-size:.73rem; line-height:1.5; margin-top:3px; }
    .student-dashboard .student-credit-link > i { font-size:.7rem; opacity:.8; }
    @media(max-width:767.98px) {
        .student-dashboard .welcome-layout { grid-template-columns:minmax(0,1fr); gap:20px; }
        .student-dashboard .student-credit-stack { max-width:none; }
    }
    @media(max-width:575.98px) {
        .student-dashboard .welcome-card { padding:18px!important; border-radius:18px; }
        .student-dashboard .welcome-card h1 { font-size:1.25rem; }
        .student-dashboard .welcome-meta { font-size:.75rem; line-height:1.5; }
        .student-dashboard .student-credit-stack .student-credit-link { grid-template-columns:minmax(44px,max-content) minmax(0,1fr) 10px; gap:10px; min-height:64px; padding:10px; }
        .student-dashboard .student-credit-stack .student-credit-score { min-width:44px; height:40px; font-size:1.15rem; }
        .student-dashboard .student-credit-stack .student-credit-score.is-long { font-size:.8rem; }
        .student-dashboard .student-credit-copy strong { font-size:.8rem; }
        .student-dashboard .student-credit-copy small { font-size:.7rem; }
    }
    .student-dashboard .student-credit-stack a[href="kak.php"] .student-credit-score { background:linear-gradient(135deg,<?=$activity_palette[0]?>,<?=$activity_palette[1]?>);color:<?=$activity_palette[2]?>;border:1px solid rgba(255,255,255,.65);box-shadow:0 3px 10px rgba(15,23,42,.12),inset 0 1px 0 rgba(255,255,255,.45);text-shadow:0 1px 0 rgba(255,255,255,.25); }
    .student-dashboard .student-credit-stack .student-credit-points .student-credit-score { background:linear-gradient(135deg,<?=$discipline_palette[0]?>,<?=$discipline_palette[1]?>);color:<?=$discipline_palette[2]?>;border:1px solid rgba(255,255,255,.65);box-shadow:0 3px 10px rgba(15,23,42,.12),inset 0 1px 0 rgba(255,255,255,.45);text-shadow:0 1px 0 rgba(255,255,255,.25); }
    @media(max-width:575.98px) {
        .student-dashboard .welcome-card { width:calc(100% - 12px); margin-left:6px; margin-right:6px; padding:14px 12px!important; border-radius:16px; }
        .student-dashboard .welcome-layout { gap:10px; grid-template-rows:auto auto; }
        .student-dashboard .welcome-profile { min-height:0; padding:0; margin:0; }
        .student-dashboard .welcome-profile h1 { margin:5px 0 7px!important; font-size:1.15rem; line-height:1.4; overflow-wrap:anywhere; }
        .student-dashboard .welcome-meta { font-size:.7rem; line-height:1.6; }
        .student-dashboard .student-credit-stack { gap:7px; padding-top:8px; border-top:1px solid rgba(255,255,255,.15); }
        .student-dashboard .student-credit-stack .student-credit-link { grid-template-columns:minmax(38px,max-content) minmax(0,1fr) 10px; gap:8px; min-height:56px; padding:8px; border-radius:11px; background:rgba(17,39,88,.28); }
        .student-dashboard .student-credit-stack .student-credit-score { min-width:40px; height:38px; padding:0 5px; font-size:1.1rem; flex-basis:auto; }
        .student-dashboard .student-credit-stack .student-credit-copy { min-width:0; }
        .student-dashboard .student-credit-stack .student-credit-copy strong { font-size:.78rem; line-height:1.5; overflow-wrap:anywhere; }
        .student-dashboard .student-credit-stack .student-credit-copy small { font-size:.67rem; line-height:1.6; margin-top:2px; overflow-wrap:anywhere; }
        .student-dashboard .student-credit-link>i { margin-left:0!important; }
    }
    .student-dashboard .student-credit-stack.credit-cards { display:grid;grid-template-columns:minmax(0,1fr);gap:0;padding:0 18px;border:1px solid #e0e7f2;border-radius:15px;background:#fff;box-shadow:0 3px 12px rgba(29,61,121,.035); }
    .student-dashboard .student-credit-stack.credit-cards .student-credit-link { grid-template-columns:30px minmax(0,1fr) minmax(44px,max-content) 12px;grid-template-areas:"symbol copy score arrow";align-items:center;gap:14px;background:transparent;color:#263d5e;border:0;border-radius:0;box-shadow:none;padding:16px 0;min-height:76px; }
    .student-dashboard .student-credit-stack.credit-cards .student-credit-link+.student-credit-link { border-top:1px solid #edf1f7; }
    .student-dashboard .student-credit-stack.credit-cards .student-credit-link:hover { background:#f8faff; }
    .student-dashboard .credit-cards .student-credit-link::before { content:"\f5a2";font-family:"Font Awesome 6 Free";font-weight:900;grid-area:symbol;text-align:center;color:#3970d2;font-size:1.25rem; }
    .student-dashboard .credit-cards .student-credit-points::before { content:"\f3ed";color:#269471; }
    .student-dashboard .credit-cards .student-credit-score { grid-area:score;justify-self:end; }
    .student-dashboard .credit-cards .student-credit-copy { grid-area:copy; }
    .student-dashboard .credit-cards .student-credit-copy strong { color:#294567; }
    .student-dashboard .credit-cards .student-credit-copy small { color:#7486a1; }
    .student-dashboard .credit-cards .student-credit-link>i { grid-area:arrow;color:#6d87af;opacity:1; }
    @media(max-width:575.98px) {
        .student-dashboard .welcome-card { width:100%;margin-left:0;margin-right:0;padding:16px!important; }
        .student-dashboard .student-credit-stack.credit-cards { padding:0 12px; }
        .student-dashboard .student-credit-stack.credit-cards .student-credit-link { grid-template-columns:22px minmax(0,1fr) minmax(38px,max-content) 8px;grid-template-areas:"symbol copy score arrow";gap:9px;padding:13px 0;min-height:68px;align-items:center; }
        .student-dashboard .credit-cards .student-credit-link::before { font-size:1.05rem; }
        .student-dashboard .credit-cards .student-credit-score { grid-area:score;justify-self:end;min-width:38px;height:38px; }
        .student-dashboard .credit-cards .student-credit-copy { grid-area:copy; }
        .student-dashboard .credit-cards .student-credit-copy strong { font-size:.78rem;line-height:1.5; }
        .student-dashboard .credit-cards .student-credit-copy small { font-size:.66rem;line-height:1.6; }
        .student-dashboard .credit-cards .student-credit-link>i { grid-area:arrow;align-self:center; }
    }
</style>
<link rel="stylesheet" href="../assets/css/student-credit-banner.css?v=<?=filemtime(__DIR__.'/../assets/css/student-credit-banner.css')?>">
<link rel="stylesheet" href="../assets/css/student-dashboard-layout.css?v=1">
<div id="page-content-wrapper" class="student-dashboard">
    <nav class="student-topbar px-4 py-3">
        <div class="d-flex align-items-center justify-content-between gap-2 dashboard-topbar-inner">
            <div class="d-flex align-items-center gap-2 min-w-0 dashboard-topbar-title">
                <div class="min-w-0"><strong class="d-block text-truncate">Dashboard Siswa</strong><small class="text-muted d-block text-truncate"><?= sanitize($siswa['nama_kelas'] ?? 'Kelas belum ditentukan') ?></small></div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <div class="student-notification">
                    <button type="button" class="btn notification-bell" id="notificationBell" aria-label="Notifikasi siswa" aria-expanded="false" aria-controls="notificationPanel"><i class="fa-solid fa-bell" aria-hidden="true"></i><span class="notification-count" id="notificationCount" hidden></span></button>
                    <section class="notification-panel" id="notificationPanel" aria-labelledby="notificationHeading" hidden>
                        <div class="notification-heading"><div><strong id="notificationHeading">Notifikasi</strong><small>Pengingat belajar kamu</small></div><button type="button" class="btn" id="notificationClose" aria-label="Tutup notifikasi">&times;</button></div>
                        <p class="small text-muted px-3 mb-2" id="notificationStatus" role="status">Memuat notifikasi?</p>
                        <div class="notification-list" id="notificationList"></div>
                    </section>
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary d-none" data-install-pwa aria-label="Pasang aplikasi"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i><span class="dashboard-install-label">Pasang</span></button><img src="../assets/img/jb-mobile.png" width="38" height="38" class="object-fit-contain flex-shrink-0" alt="Logo sekolah"></div>
        </div>
    </nav>

    <main class="student-main p-3 p-md-4">
        <section class="welcome-card welcome-reference p-4 mb-4">
            <div class="welcome-layout">
                <div class="welcome-profile"><div><small class="opacity-75">Selamat datang 👋</small>
                <h1 class="h4 fw-bold mb-2 position-relative"><?= sanitize($siswa['nama_lengkap'] ?? $_SESSION['username']) ?></h1>
                <div class="welcome-meta opacity-75 position-relative">NIS <?= sanitize($siswa['nis'] ?? '-') ?> &middot; NISN <?= sanitize($siswa['nisn'] ?? '-') ?></div></div></div>
                <div class="student-credit-stack" role="group" aria-label="Ringkasan kredit siswa">
                <a href="kak.php" class="student-credit-link"><span class="credit-banner-heading"><i class="fa-solid fa-chart-line" aria-hidden="true"></i><strong>Kredit Aktivitas Siswa</strong><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></span><span class="credit-banner-value"><span class="student-credit-score <?=strlen((string)$total_poin_kredit)>3?'is-long':''?>"><?=$total_poin_kredit?></span><small>aktivitas disetujui</small></span><span class="credit-banner-progress"><span class="credit-banner-track" role="progressbar" aria-label="Pencapaian aktivitas" aria-valuenow="<?=$persentase_kredit?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?=$persentase_kredit?>%"></span></span><b><?=$persentase_kredit?>%</b></span><small class="credit-banner-caption"><?=$target_kredit_kumulatif>0?$total_poin_kredit.' dari '.$target_kredit_kumulatif.' aktivitas disetujui':'Belum ada aktivitas'?></small></a>
                <a href="kredit_poin.php" class="student-credit-link student-credit-points"><span class="credit-banner-heading"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><strong>Kredit Poin Siswa</strong><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></span><span class="credit-banner-value"><span class="student-credit-score <?=strlen((string)$saldo_kredit_poin)>3?'is-long':''?>"><?=$kps_aktif?$saldo_kredit_poin:'—'?></span><small>poin</small></span><?php $sisa_persen=$kps_aktif?max(0,min(100,(int)round($saldo_kredit_poin/max(1,KPS_SALDO_AWAL)*100))):0;?><span class="credit-banner-progress"><span class="credit-banner-track" role="progressbar" aria-label="Sisa poin kedisiplinan" aria-valuenow="<?=$sisa_persen?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?=$sisa_persen?>%"></span></span><b><?=$sisa_persen?>%</b></span><small class="credit-banner-caption"><?=$kps_aktif?'Sisa '.$saldo_kredit_poin.' dari '.KPS_SALDO_AWAL.' poin':'Belum diaktifkan'?></small></a>
                </div>
            </div>
        </section>

        <?php if($attendance_warnings||($remedial_warning['count']??0)||$absensi_menunggu): ?><div class="student-dashboard-alerts" aria-label="Pengingat penting">
        <?php $attendance_warning_compact=true; require __DIR__.'/../includes/student_attendance_warning_view.php'; unset($attendance_warning_compact); ?>
        <?php require __DIR__.'/../includes/student_remedial_warning_view.php'; ?>
        <?php if($absensi_menunggu): ?><a href="absensi.php" class="attendance-alert alert alert-warning border-warning d-flex align-items-center gap-3 text-decoration-none text-dark shadow-sm"><span class="quick-icon bg-warning text-dark flex-shrink-0"><i class="fa-solid fa-bell"></i></span><span class="flex-grow-1"><strong class="d-block">Absensi sedang dibuka!</strong><small>Anda memiliki <?= $absensi_menunggu ?> sesi yang belum di-check-in. Ketuk di sini sebelum waktunya berakhir.</small></span><i class="fa-solid fa-chevron-right"></i></a><?php endif; ?>
        </div><?php endif ?>
        <section class="mb-4" aria-labelledby="menuCepat"><h2 class="h6 fw-bold mb-3" id="menuCepat">Mau belajar apa hari ini?</h2><div class="row g-3">
            <div class="col-6 col-md-3"><a href="materi.php" class="quick-link"><span class="quick-icon bg-primary-subtle text-primary position-relative"><i class="fa-solid fa-book-open-reader"></i><?php if($materi_baru): ?><span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"><?= $materi_baru>99?'99+':$materi_baru ?><span class="visually-hidden">materi baru</span></span><?php endif ?></span><span>Materi<?php if($materi_baru): ?> <small class="text-danger fw-bold"><?= $materi_baru ?> baru</small><?php endif ?></span></a></div>
            <div class="col-6 col-md-3"><a href="tugas.php" class="quick-link"><span class="quick-icon bg-warning-subtle text-warning"><i class="fa-solid fa-list-check"></i></span><span>Tugas</span></a></div>
            <div class="col-6 col-md-3"><a href="absensi.php" class="quick-link"><span class="quick-icon bg-success-subtle text-success position-relative"><i class="fa-solid fa-user-check"></i><?php if($absensi_menunggu): ?><span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"><?= $absensi_menunggu ?><span class="visually-hidden">absensi menunggu check-in</span></span><?php endif ?></span><span>Absensi<?php if($absensi_menunggu): ?> <small class="text-danger fw-bold">Check-in!</small><?php endif ?></span></a></div>
            <div class="col-6 col-md-3"><a href="ujian.php" class="quick-link"><span class="quick-icon bg-danger-subtle text-danger"><i class="fa-solid fa-file-pen"></i></span><span>Ulangan Harian</span></a></div>
        </div></section>

        <section class="card section-card attendance-summary mb-4" aria-labelledby="kehadiranHariIni">
            <div class="card-body p-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <h2 class="h6 fw-bold mb-0" id="kehadiranHariIni"><i class="fa-solid fa-user-check text-success me-2" aria-hidden="true"></i>Status Kehadiran Hari Ini</h2>
                    <small class="text-muted"><?= date('d/m/Y', strtotime($tanggal_kehadiran)) ?></small>
                </div>
                <?php if (!$kehadiran_hari_ini): ?>
                    <p class="small text-muted mb-0">Belum ada data kehadiran hari ini.</p>
                <?php else: ?>
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <?php foreach ($ringkasan_kehadiran as $status_ringkas => $jumlah_sesi):
                            [$warna_ringkas, $ikon_ringkas] = $tampilan_kehadiran[$status_ringkas] ?? ['secondary', 'fa-circle-info'];
                        ?>
                            <span class="badge bg-<?= $warna_ringkas ?>-subtle text-<?= $warna_ringkas ?>-emphasis px-3 py-2"><i class="fa-solid <?= $ikon_ringkas ?> me-1" aria-hidden="true"></i><?= sanitize($status_ringkas) ?> &middot; <?= $jumlah_sesi ?> sesi</span>
                        <?php endforeach; ?>
                    </div>
                    <details class="attendance-today-details mt-2">
                        <summary class="small text-primary fw-semibold">Lihat detail <?= count($kehadiran_hari_ini) ?> sesi</summary>
                        <div class="attendance-today-scroll" tabindex="0" role="region" aria-label="Detail kehadiran per sesi hari ini">
                    <ul class="list-unstyled mb-0 attendance-today-list">
                        <?php foreach ($kehadiran_hari_ini as $kehadiran):
                            $label_kehadiran = $kehadiran['status'] ?: 'Belum Absen';
                            [$warna_kehadiran, $ikon_kehadiran] = $tampilan_kehadiran[$label_kehadiran] ?? ['secondary', 'fa-circle-info'];
                        ?>
                            <li class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2">
                                <div class="attendance-today-copy">
                                    <strong class="small d-block"><?= sanitize($kehadiran['nama_mapel']) ?></strong>
                                    <small class="text-muted d-block"><?= sanitize($kehadiran['nama_guru']) ?></small>
                                    <small class="text-muted">Pertemuan <?= (int)$kehadiran['pertemuan_ke'] ?> &middot; <?= date('H:i', strtotime($kehadiran['waktu_buka'])) ?></small>
                                </div>
                                <span class="badge bg-<?= $warna_kehadiran ?>-subtle text-<?= $warna_kehadiran ?>-emphasis px-3 py-2"><i class="fa-solid <?= $ikon_kehadiran ?> me-1" aria-hidden="true"></i><?= sanitize($label_kehadiran) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                        </div>
                    </details>
                <?php endif; ?>
            </div>
        </section>

        <div class="card section-card student-learning-tabs">
            <div class="nav nav-pills student-tab-nav" role="tablist" aria-label="Ringkasan belajar siswa">
                <button class="nav-link active" id="tab-progress" data-bs-toggle="pill" data-bs-target="#panel-progress" type="button" role="tab" aria-controls="panel-progress" aria-selected="true"><i class="fa-solid fa-chart-simple me-1" aria-hidden="true"></i>Progress</button>
                <button class="nav-link" id="tab-tugas" data-bs-toggle="pill" data-bs-target="#panel-tugas" type="button" role="tab" aria-controls="panel-tugas" aria-selected="false" tabindex="-1"><i class="fa-solid fa-list-check me-1" aria-hidden="true"></i>Tugas</button>
                <button class="nav-link" id="tab-ulangan" data-bs-toggle="pill" data-bs-target="#panel-ulangan" type="button" role="tab" aria-controls="panel-ulangan" aria-selected="false" tabindex="-1"><i class="fa-solid fa-file-pen me-1" aria-hidden="true"></i>Ulangan</button>
                <button class="nav-link" id="tab-nilai" data-bs-toggle="pill" data-bs-target="#panel-nilai" type="button" role="tab" aria-controls="panel-nilai" aria-selected="false" tabindex="-1"><i class="fa-solid fa-graduation-cap me-1" aria-hidden="true"></i>Nilai</button>
            </div>
            <div class="tab-content">
                <div class="tab-pane show active" id="panel-progress" role="tabpanel" aria-labelledby="tab-progress" tabindex="0">
<section class="student-tab-section" aria-labelledby="progressBelajar" id="interactiveProgress">
    <div class="card-body p-3 p-md-4">
        <div class="progress-intro"><span class="progress-eyebrow">RUANG BELAJARMU</span><h2 class="h6 fw-bold mb-1" id="progressBelajar">Setiap langkah berarti</h2><p class="small text-muted mb-3">Lihat perjalanan belajarmu, satu pelajaran setiap waktu.</p></div>
        <?php if ($progress_mapel_list): ?>
        <form method="get" action="index.php#progressBelajar" class="mb-3" id="progressFilter">
            <label for="progressMapel" class="form-label small text-muted">Mata pelajaran / guru</label>
            <select id="progressMapel" name="progress_pengajaran_id" class="form-select w-100">
                <option value="0">Semua mata pelajaran (gabungan)</option>
                <?php foreach ($progress_mapel_list as $pilihan): ?>
                <option value="<?= (int)$pilihan['id'] ?>" <?= $progress_pengajaran_id === (int)$pilihan['id'] ? 'selected' : '' ?>><?= sanitize($pilihan['nama_mapel'].' / '.$pilihan['nama_guru'].' / '.$pilihan['semester'].' '.$pilihan['tahun_ajaran']) ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button type="submit" class="btn btn-sm btn-outline-primary mt-2">Tampilkan</button></noscript>
        </form>
        <?php endif; ?>
        <div class="progress-identity mb-3">
            <i class="fa-solid fa-book-open text-primary" aria-hidden="true"></i>
            <div>
                <?php if ($progress_pengajaran_id > 0): foreach ($progress_mapel_list as $identitas): if ((int)$identitas['id'] !== $progress_pengajaran_id) continue; ?>
                    <strong><?= sanitize($identitas['nama_mapel']) ?></strong><small><?= sanitize($identitas['nama_guru'].' ? '.$identitas['semester'].' '.$identitas['tahun_ajaran']) ?></small>
                <?php endforeach; else: ?>
                    <strong>Semua mata pelajaran</strong><small>Ringkasan gabungan dari guru di kelasmu</small>
                <?php endif; ?>
            </div>
        </div>
        <p id="progressFeedback" class="small text-muted mb-2" role="status" aria-live="polite"></p>
        <?php if (!$progress_belajar): ?><p class="small text-muted mb-0">Belum ada data progress belajar.</p><?php endif; ?>
        <div class="progress-orbit-grid">
            <?php foreach ($progress_belajar as $progress):
                $total_progress = (int)$progress['data']['total'];
                $selesai_progress = (int)$progress['data']['selesai'];
                $persen_progress = min(100, max(0, (int)round($selesai_progress / $total_progress * 100)));
                $warna_ring = ['primary'=>'#3868d9','info'=>'#089bb5','danger'=>'#ad5cb5','success'=>'#19876d'][$progress['warna']];
            ?>
            <details class="progress-orbit-card" style="--orbit-color:<?= $warna_ring ?>">
                <summary>
                    <span class="orbit-label"><i class="fa-solid <?= $progress['ikon'] ?>" aria-hidden="true"></i><?= $progress['label'] ?></span>
                    <span class="progress-orbit" style="--orbit-value:<?= $persen_progress ?>%" role="progressbar" aria-label="<?= $progress['label'] ?>" aria-valuenow="<?= $persen_progress ?>" aria-valuemin="0" aria-valuemax="100"><strong><?= $persen_progress ?><small>%</small></strong></span>
                    <span class="orbit-count"><?= $selesai_progress ?> / <?= $total_progress ?> <?= $progress['aksi'] ?></span>
                    <span class="orbit-hint">Detail <i class="fa-solid fa-chevron-down" aria-hidden="true"></i></span>
                </summary>
                <div class="orbit-detail"><p><?= $progress['catatan'] ?>.</p><span><?= $selesai_progress ?> dari <?= $total_progress ?> <?= $progress['aksi'] ?>.</span></div>
            </details>
            <?php endforeach; ?>

        </div>
    </div>
</section>
                </div>
                <div class="tab-pane" id="panel-tugas" role="tabpanel" aria-labelledby="tab-tugas" tabindex="0">
<section class="student-tab-section" aria-labelledby="tugasTerdekat">
                    <div class="card-body p-4">
                        <div class="section-heading">
                            <h2 class="h6 fw-bold mb-0" id="tugasTerdekat"><i class="fa-solid fa-list-check text-warning me-2"></i>Tugas Terdekat</h2>
                            <a href="tugas.php" class="small text-decoration-none">Lihat semua</a>
                        </div>
                        <?php if (!$tugas_terdekat): ?>
                            <div class="student-empty-state"><i class="fa-solid fa-circle-check text-success" aria-hidden="true"></i><p class="small text-muted mb-0">Tidak ada tugas yang menunggu.</p></div>
                        <?php else: foreach ($tugas_terdekat as $t):
                            $selesai = $t['pengumpulan_id'] !== null;
                            $terlambat = !$selesai && (bool)$t['lewat_deadline'];
                            $status_tugas = $selesai ? 'Selesai' : ($terlambat ? 'Terlambat' : 'Belum dikerjakan');
                            $warna_status = $selesai ? 'success' : ($terlambat ? 'danger' : 'warning');
                        ?>
                            <article class="item-row exam-item">
                                <span class="quick-icon bg-warning-subtle text-warning"><i class="fa-solid fa-file-lines"></i></span>
                                <div class="item-copy">
                                    <strong class="d-block"><?= sanitize($t['judul']) ?></strong>
                                    <small class="text-muted"><?= sanitize($t['nama_mapel']) ?></small>
                                    <small class="text-muted">Deadline <?= date('d M Y, H:i', strtotime($t['deadline'])) ?></small>
                                    <span class="badge bg-<?= $warna_status ?>-subtle text-<?= $warna_status ?>-emphasis mt-2"><?= $status_tugas ?></span>
                                </div>
                                <?php if (!$selesai && !$terlambat): ?>
                                    <a href="tugas.php#tugas-<?= (int)$t['id'] ?>" class="btn btn-sm btn-outline-primary">Kerjakan<span class="visually-hidden">: <?= sanitize($t['judul']) ?></span></a>
                                <?php else: ?>
                                    <a href="tugas.php#tugas-<?= (int)$t['id'] ?>" class="btn btn-sm btn-light">Lihat<span class="visually-hidden">: <?= sanitize($t['judul']) ?></span></a>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; endif; ?>
                    </div>
                </section>
                </div>
                <div class="tab-pane" id="panel-ulangan" role="tabpanel" aria-labelledby="tab-ulangan" tabindex="0">
                    <div id="jadwal-ujian">
<section class="student-tab-section" aria-labelledby="ulanganTerdekat">
                    <div class="card-body p-4">
                        <div class="section-heading">
                            <h2 class="h6 fw-bold mb-0" id="ulanganTerdekat"><i class="fa-solid fa-file-pen text-danger me-2"></i>Ulangan Terdekat</h2>
                            <a href="ujian.php" class="small text-decoration-none">Lihat semua</a>
                        </div>
                        <?php if (!$daftar_ujian): ?>
                            <div class="student-empty-state"><i class="fa-solid fa-calendar-check text-success" aria-hidden="true"></i><p class="small text-muted mb-0">Belum ada ulangan yang dijadwalkan.</p></div>
                        <?php else: foreach ($daftar_ujian as $u):
                            $sekarang = time();
                            $bisa_mulai = $sekarang >= strtotime($u['waktu_mulai']) && $sekarang <= strtotime($u['waktu_selesai']);
                        ?>
                            <article class="item-row exam-item">
                                <span class="quick-icon bg-danger-subtle text-danger"><i class="fa-solid fa-file-pen"></i></span>
                                <div class="item-copy">
                                    <strong class="d-block"><?= sanitize($u['nama_ujian']) ?></strong>
                                    <small class="text-muted"><?= sanitize($u['nama_mapel']) ?> &middot; <?= (int)$u['durasi_menit'] ?> menit</small>
                                    <small class="text-muted">Mulai <?= date('d M Y, H:i', strtotime($u['waktu_mulai'])) ?></small>
                                    <small class="text-muted">Selesai <?= date('d M Y, H:i', strtotime($u['waktu_selesai'])) ?></small>
                                    <span class="badge bg-<?= $bisa_mulai ? 'success' : 'secondary' ?>-subtle text-<?= $bisa_mulai ? 'success' : 'secondary' ?>-emphasis mt-2"><?= $bisa_mulai ? 'Sedang berlangsung' : ($sekarang < strtotime($u['waktu_mulai']) ? 'Belum dimulai' : 'Berakhir') ?></span>
                                </div>
                                <?php if ($bisa_mulai): ?>
                                    <a href="ujian_kerjakan.php?id=<?= (int)$u['id'] ?>" class="btn btn-sm btn-danger"><?= $u['status_sesi'] === 'Berlangsung' ? 'Lanjutkan' : 'Mulai' ?><span class="visually-hidden">: <?= sanitize($u['nama_ujian']) ?></span></a>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; endif; ?>
                    </div>
                </section>
                    </div>
                </div>
                <div class="tab-pane" id="panel-nilai" role="tabpanel" aria-labelledby="tab-nilai" tabindex="0">
<section class="student-tab-section" aria-labelledby="nilaiTerbaru">
            <div class="card-body p-3 p-md-4">
                <h2 class="h6 fw-bold mb-2" id="nilaiTerbaru"><i class="fa-solid fa-graduation-cap text-primary me-2" aria-hidden="true"></i>Nilai Terbaru</h2>
                <?php if (!$nilai_terbaru): ?>
                    <p class="small text-muted mb-0">Belum ada nilai terbaru.</p>
                <?php else: ?>
                    <p class="small text-muted mb-2">Berdasarkan tanggal pengumpulan tugas atau selesai ulangan.</p>
                    <div class="student-grade-strip" tabindex="0" role="region" aria-label="Daftar nilai terbaru, geser ke samping untuk melihat nilai lainnya">
                    <?php foreach ($nilai_terbaru as $hasil_nilai): ?>
                        <article class="student-grade-card">
                            <span class="quick-icon bg-primary-subtle text-primary"><i class="fa-solid <?= $hasil_nilai['jenis'] === 'Tugas' ? 'fa-list-check' : 'fa-file-pen' ?>" aria-hidden="true"></i></span>
                            <div class="item-copy">
                                <strong class="d-block"><?= sanitize($hasil_nilai['nama_aktivitas']) ?></strong>
                                <small class="text-muted"><?= sanitize($hasil_nilai['nama_mapel']) ?> &middot; <?= $hasil_nilai['jenis'] ?></small>
                                <?php if ($hasil_nilai['tanggal']): ?>
                                    <small class="text-muted"><?= $hasil_nilai['jenis'] === 'Tugas' ? 'Dikumpulkan' : 'Selesai' ?> <?= date('d M Y, H:i', strtotime($hasil_nilai['tanggal'])) ?></small>
                                <?php endif; ?>
                            </div>
                            <span class="badge bg-primary-subtle text-primary-emphasis fs-6 flex-shrink-0"><span class="visually-hidden">Nilai </span><?= sanitize($hasil_nilai['nilai']) ?></span>
                        </article>
                    <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
                </div>
            </div>
        </div>
    </main>
</div>


<script>
(() => {
    let pendingProgress = null;
    document.addEventListener('change', async (event) => {
        if (event.target.id !== 'progressMapel') return;
        const section = document.getElementById('interactiveProgress');
        const feedback = section.querySelector('#progressFeedback');
        if (pendingProgress) pendingProgress.abort();
        const controller = new AbortController();
        pendingProgress = controller;
        const url = new URL('index.php', window.location.href);
        url.searchParams.set('progress_pengajaran_id', event.target.value);
        section.setAttribute('aria-busy', 'true');
        feedback.textContent = 'Memuat progress pelajaran?';
        try {
            const response = await fetch(url, { signal:controller.signal, credentials:'same-origin', cache:'no-store' });
            if (!response.ok || response.redirected) throw new Error('Progress unavailable');
            const html = new DOMParser().parseFromString(await response.text(), 'text/html');
            const replacement = html.getElementById('interactiveProgress');
            if (!replacement || !replacement.querySelector('#progressMapel')) throw new Error('Progress unavailable');
            if (controller.signal.aborted) return;
            section.replaceWith(replacement);
            replacement.querySelector('#progressMapel').focus({preventScroll:true});
            replacement.querySelector('#progressFeedback').textContent = 'Progress diperbarui.';
            history.replaceState(null, '', url.pathname + url.search + '#progressBelajar');
        } catch (error) {
            if (error.name !== 'AbortError') feedback.textContent = 'Progress belum diperbarui. Pilih kembali pelajaran untuk mencoba lagi, atau muat ulang halaman.';
        } finally {
            if (pendingProgress === controller) {
                pendingProgress = null;
                document.getElementById('interactiveProgress')?.removeAttribute('aria-busy');
            }
        }
    });
})();
</script>
<script>
(() => {
    const bell = document.getElementById('notificationBell');
    const panel = document.getElementById('notificationPanel');
    const list = document.getElementById('notificationList');
    const status = document.getElementById('notificationStatus');
    const badge = document.getElementById('notificationCount');
    let loading = false, items = [], clockOffset = 0;
    const dismissedStorageKey = 'lms_student_notifications_clicked_<?= (int)$siswa_id ?>';
    const notificationIdentity = item => JSON.stringify([item.key, item.title, item.expires]);
    function readDismissed() {
        try {
            const saved = JSON.parse(localStorage.getItem(dismissedStorageKey) || '[]');
            return new Set(Array.isArray(saved) ? saved.filter(value => typeof value === 'string') : []);
        } catch (error) { return new Set(); }
    }
    let dismissed = readDismissed();
    function dismiss(item) {
        dismissed.add(notificationIdentity(item));
        try { localStorage.setItem(dismissedStorageKey, JSON.stringify([...dismissed])); } catch (error) {}
        render();
    }
    window.addEventListener('storage', event => {
        if (event.key === dismissedStorageKey || event.key === null) { dismissed = readDismissed(); render(); }
    });
    function close() { panel.hidden = true; bell.setAttribute('aria-expanded','false'); }
    function render() {
        const now = Date.now()/1000 + clockOffset;
        const active = items.filter(item => !dismissed.has(notificationIdentity(item)) && (item.expires === null || item.expires > now));
        badge.hidden = active.length === 0;
        badge.textContent = active.length;
        bell.setAttribute('aria-label', 'Notifikasi siswa, ' + active.length + ' informasi tersedia');
        list.replaceChildren();
        active.forEach(item => {
            const link = document.createElement('a');
            link.className = 'notification-entry' + (item.priority === 0 ? ' is-urgent' : '');
            link.href = item.url;
            const icon = document.createElement('i'); icon.className = 'fa-solid ' + item.icon; icon.setAttribute('aria-hidden','true');
            const copy = document.createElement('div');
            const title = document.createElement('strong'); title.textContent = item.title;
            const detail = document.createElement('small'); detail.textContent = item.detail;
            copy.append(title,detail);
            if (item.expires !== null) {
                const time = document.createElement('small'); time.textContent = 'Sekitar ' + Math.max(1, Math.ceil((item.expires-now)/60)) + ' menit lagi'; copy.append(time);
            }
            link.addEventListener('click', () => dismiss(item));
            link.addEventListener('auxclick', event => { if (event.button === 1) dismiss(item); });
            link.append(icon,copy);list.append(link);
        });
        status.textContent = active.length ? 'Pesan guru dan pengingat belajar' : 'Belum ada notifikasi.';
    }
    async function refresh() {
        if (loading || document.hidden) return;
        loading = true;
        const controller = new AbortController();
        const timeout = setTimeout(()=>controller.abort(),15000);
        try {
            const url = new URL('index.php',location.href);url.searchParams.set('dashboard_notifications','1');
            const response = await fetch(url,{credentials:'same-origin',cache:'no-store',signal:controller.signal});
            if (!response.ok || response.redirected) throw new Error('Unavailable');
            const data = await response.json();
            if (!Array.isArray(data.items)) throw new Error('Invalid response');
            items = data.items; clockOffset = data.serverTime-Date.now()/1000;render();
        } catch(error) { render();status.textContent = 'Belum bisa memperbarui notifikasi. Akan dicoba kembali otomatis.'; }
        finally { clearTimeout(timeout);loading=false; }
    }
    bell.addEventListener('click',()=>{panel.hidden=!panel.hidden;bell.setAttribute('aria-expanded',String(!panel.hidden));if(!panel.hidden)refresh();});
    document.getElementById('notificationClose').addEventListener('click',()=>{close();bell.focus();});
    document.addEventListener('click',event=>{if(!event.target.closest('.student-notification'))close();});
    document.addEventListener('keydown',event=>{if(event.key==='Escape'&&!panel.hidden){close();bell.focus();}});
    document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh();});
    refresh();setInterval(refresh,60000);
})();
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
