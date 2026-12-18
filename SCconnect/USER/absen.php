<?php
require_once __DIR__ . '/common.php';

$user = get_logged_user();
$userId = (int)($user['id_user'] ?? 1);
$title = 'Absen Kegiatan';

$msg = '';
$err = '';

// Ambil daftar club di mana user berstatus Approved
$myApprovedClubs = [];
$myClubIds = [];
try {
    $stMy = $conn->prepare("
        SELECT c.id_club, c.nama_club
        FROM club_members cm
        JOIN clubs c ON cm.id_club = c.id_club
        WHERE cm.id_user = ? AND cm.status = 'Approved'
        ORDER BY c.nama_club ASC
    ");
    $stMy->execute([$userId]);
    $myApprovedClubs = $stMy->fetchAll();
    $myClubIds = array_map(fn($r) => (int)$r['id_club'], $myApprovedClubs);
} catch (Exception $e) {}

// Handle Submit Absensi (via klik sesi terbuka atau input kode absen)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['submit_absen'])) {
    $sessionId = (int)($_POST['id_session'] ?? 0);
    $kodeInput = strtoupper(trim($_POST['kode_absen'] ?? ''));
    $statusHadir = $_POST['status_kehadiran'] ?? 'Hadir';
    $catatan = trim($_POST['catatan'] ?? '');
    if (!in_array($statusHadir, ['Hadir', 'Izin', 'Sakit'], true)) {
        $statusHadir = 'Hadir';
    }

    try {
        if ($sessionId > 0) {
            $stS = $conn->prepare("SELECT s.*, c.nama_club FROM attendance_sessions s JOIN clubs c ON s.id_club = c.id_club WHERE s.id_session = ? LIMIT 1");
            $stS->execute([$sessionId]);
        } else {
            $stS = $conn->prepare("SELECT s.*, c.nama_club FROM attendance_sessions s JOIN clubs c ON s.id_club = c.id_club WHERE UPPER(s.kode_absen) = ? ORDER BY s.id_session DESC LIMIT 1");
            $stS->execute([$kodeInput]);
        }
        $sess = $stS->fetch();

        if (!$sess) {
            $err = 'Sesi atau kode absen tidak ditemukan.';
        } elseif ($sess['status'] !== 'Dibuka') {
            $err = 'Sesi absensi tersebut sudah ditutup oleh Ketua Club.';
        } elseif (!in_array((int)$sess['id_club'], $myClubIds, true)) {
            $err = 'Anda belum menjadi Anggota Aktif (Approved) di ' . $sess['nama_club'] . '.';
        } elseif ($kodeInput !== '' && strtoupper($sess['kode_absen']) !== $kodeInput) {
            $err = 'Kode absen tidak cocok. Periksa kembali kode dari Ketua Club Anda.';
        } else {
            $conn->prepare("
                INSERT INTO attendance_records (id_session, id_user, id_club, status_kehadiran, catatan, waktu_absen)
                VALUES (?, ?, ?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE status_kehadiran = VALUES(status_kehadiran), catatan = VALUES(catatan), waktu_absen = NOW()
            ")->execute([(int)$sess['id_session'], $userId, (int)$sess['id_club'], $statusHadir, $catatan]);

            $conn->prepare("INSERT INTO notifications (id_user, judul, pesan, status, created_at) VALUES (?, ?, ?, 'Unread', NOW())")
                 ->execute([$userId, 'Absensi Tercatat: ' . $sess['nama_club'], "Kehadiran Anda pada '{$sess['judul_sesi']}' tercatat sebagai {$statusHadir}."]);

            $msg = "Absensi untuk '{$sess['judul_sesi']}' ({$sess['nama_club']}) berhasil dicatat sebagai {$statusHadir}!";
        }
    } catch (Exception $e) {
        $err = 'Gagal mencatat absensi: ' . $e->getMessage();
    }
}

// Ambil sesi absensi terbuka untuk club yang diikuti user
$openSessions = [];
if (!empty($myClubIds)) {
    $ph = implode(',', array_fill(0, count($myClubIds), '?'));
    $stOpen = $conn->prepare("
        SELECT s.*, c.nama_club,
               ar.status_kehadiran AS my_status, ar.waktu_absen AS my_time
        FROM attendance_sessions s
        JOIN clubs c ON s.id_club = c.id_club
        LEFT JOIN attendance_records ar ON ar.id_session = s.id_session AND ar.id_user = ?
        WHERE s.id_club IN ($ph) AND s.status = 'Dibuka'
        ORDER BY s.tanggal DESC, s.id_session DESC
    ");
    $stOpen->execute(array_merge([$userId], $myClubIds));
    $openSessions = $stOpen->fetchAll();
}

// Riwayat absensi user
$historyRecords = [];
try {
    $stHist = $conn->prepare("
        SELECT ar.*, s.judul_sesi, s.tanggal, s.lokasi, c.nama_club
        FROM attendance_records ar
        JOIN attendance_sessions s ON ar.id_session = s.id_session
        JOIN clubs c ON ar.id_club = c.id_club
        WHERE ar.id_user = ?
        ORDER BY ar.waktu_absen DESC
    ");
    $stHist->execute([$userId]);
    $historyRecords = $stHist->fetchAll();
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($title) ?> - SCconnect</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
<?php include 'style_explore.php'; ?>
<style>
.abs-grid { display: grid; grid-template-columns: 1.25fr 1fr; gap: 22px; align-items: start; }
.abs-card { background: var(--surface); border: 1px solid var(--border); border-radius: 16px; padding: 20px 22px; box-shadow: 0 3px 12px rgba(25,20,30,.03); }
.abs-sess-card { border: 1px solid var(--border); border-radius: 14px; padding: 16px; margin-bottom: 14px; background: var(--bg); }
.abs-pill { display: inline-flex; align-items: center; gap: 6px; padding: 4px 11px; border-radius: 999px; font-size: 11px; font-weight: 800; }
.abs-pill-open { background: #dcfce7; color: #15803d; }
.abs-pill-done { background: #dbeafe; color: #1d4ed8; }
.abs-pill-izin { background: #fef3c7; color: #b45309; }
.abs-pill-alpa { background: #fee2e2; color: #b91c1c; }
.abs-table { width: 100%; border-collapse: collapse; font-size: 13px; margin-top: 10px; }
.abs-table th, .abs-table td { padding: 11px 12px; border-bottom: 1px solid var(--border); text-align: left; }
.abs-table th { font-size: 12px; color: var(--muted); font-weight: 700; background: #f8f8fb; }
body.dark .abs-sess-card { background: #262630; }
body.dark .abs-table th { background: #25252e; }
.abs-inline-form { display: grid; grid-template-columns: 1fr 1fr 1.2fr auto; gap: 8px; align-items: center; }
@media (max-width: 900px) { .abs-grid { grid-template-columns: 1fr; } }
@media (max-width: 650px) {
    .abs-card { padding: 16px 14px; }
    .abs-inline-form { grid-template-columns: 1fr; }
    .abs-inline-form .primary-btn { width: 100%; }
}
</style>
</head>
<body>
<?php render_header('Absen'); ?>
<main class="main">
    <div class="content-inner">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:22px;">
            <div>
                <h1 class="page-title">Absensi Kegiatan Club</h1>
                <p class="page-subtitle" style="margin-bottom:0;">Isi daftar hadir sesi latihan atau kegiatan dari club yang kamu ikuti.</p>
            </div>
            <a href="club_saya.php" class="secondary-btn"><i class="bi bi-grid-3x3-gap-fill"></i> Club Saya</a>
        </div>

        <?php if ($msg): ?>
            <div style="background:#ecfdf5;border-left:4px solid #10b981;color:#065f46;padding:12px 18px;border-radius:10px;margin-bottom:18px;font-size:13.5px;font-weight:600;">
                <i class="bi bi-check-circle-fill" style="margin-right:6px;"></i><?= h($msg) ?>
            </div>
        <?php endif; ?>
        <?php if ($err): ?>
            <div style="background:#fee2e2;border-left:4px solid #ef4444;color:#991b1b;padding:12px 18px;border-radius:10px;margin-bottom:18px;font-size:13.5px;font-weight:600;">
                <i class="bi bi-exclamation-triangle-fill" style="margin-right:6px;"></i><?= h($err) ?>
            </div>
        <?php endif; ?>

        <div class="abs-grid">
            <!-- Sesi Absensi Aktif -->
            <section class="abs-card">
                <h2 style="margin:0 0 6px;font-size:18px;font-weight:800;">Sesi Absensi Dibuka</h2>
                <p style="margin:0 0 16px;font-size:13px;color:var(--muted);">Sesi absen dari club di mana kamu sudah berstatus Anggota Aktif.</p>

                <?php if (empty($myApprovedClubs)): ?>
                    <div style="padding:28px;text-align:center;border:1px dashed var(--border);border-radius:12px;color:var(--muted);font-size:13px;">
                        Kamu belum memiliki club berstatus Anggota Aktif. Daftar di <a href="explore_club.php" style="color:var(--primary);font-weight:700;">Explore Club</a> dan tunggu persetujuan Ketua Club.
                    </div>
                <?php elseif (empty($openSessions)): ?>
                    <div style="padding:28px;text-align:center;border:1px dashed var(--border);border-radius:12px;color:var(--muted);font-size:13px;">
                        Belum ada sesi absensi yang dibuka oleh Ketua Club saat ini.
                    </div>
                <?php else: ?>
                    <?php foreach ($openSessions as $s): ?>
                        <div class="abs-sess-card">
                            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
                                <div>
                                    <span class="abs-pill abs-pill-open" style="margin-bottom:6px;"><?= h($s['nama_club']) ?> &bull; Dibuka</span>
                                    <h3 style="margin:0 0 4px;font-size:15.5px;font-weight:800;"><?= h($s['judul_sesi']) ?></h3>
                                    <small style="color:var(--muted);display:block;">
                                        <i class="bi bi-calendar3"></i> <?= h($s['tanggal']) ?> &bull; <?= h(substr((string)$s['waktu_mulai'],0,5)) ?>-<?= h(substr((string)$s['waktu_selesai'],0,5)) ?> &bull;
                                        <i class="bi bi-geo-alt"></i> <?= h($s['lokasi']) ?>
                                    </small>
                                </div>
                                <?php if (!empty($s['my_status'])): ?>
                                    <span class="abs-pill abs-pill-done"><i class="bi bi-check-circle-fill"></i> Sudah: <?= h($s['my_status']) ?></span>
                                <?php endif; ?>
                            </div>

                            <form method="POST" action="absen.php" class="abs-inline-form">
                                <input type="hidden" name="submit_absen" value="1">
                                <input type="hidden" name="id_session" value="<?= (int)$s['id_session'] ?>">
                                <input type="text" name="kode_absen" placeholder="Kode: <?= h($s['kode_absen']) ?>" required style="padding:8px 10px;border:1px solid var(--border);border-radius:8px;font-size:12.5px;text-transform:uppercase;">
                                <select name="status_kehadiran" style="padding:8px 10px;border:1px solid var(--border);border-radius:8px;font-size:12.5px;">
                                    <option value="Hadir">Hadir</option>
                                    <option value="Izin">Izin</option>
                                    <option value="Sakit">Sakit</option>
                                </select>
                                <input type="text" name="catatan" placeholder="Catatan (opsional)" style="padding:8px 10px;border:1px solid var(--border);border-radius:8px;font-size:12.5px;">
                                <button type="submit" class="primary-btn" style="padding:8px 16px;font-size:12.5px;">Absen</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>

            <!-- Input Cepat Kode Absen -->
            <section class="abs-card">
                <h2 style="margin:0 0 6px;font-size:18px;font-weight:800;">Absen Cepat via Kode</h2>
                <p style="margin:0 0 14px;font-size:13px;color:var(--muted);">Masukkan kode sesi absensi yang dibagikan oleh Ketua Club saat pertemuan berlangsung.</p>
                <form method="POST" action="absen.php" style="display:grid;gap:12px;">
                    <input type="hidden" name="submit_absen" value="1">
                    <div class="field">
                        <label for="kode_absen_quick">Kode Absensi</label>
                        <input id="kode_absen_quick" name="kode_absen" required placeholder="Contoh: KEMPO12" style="text-transform:uppercase;padding:10px 12px;border:1px solid var(--border);border-radius:10px;">
                    </div>
                    <div class="field">
                        <label for="status_quick">Status Kehadiran</label>
                        <select id="status_quick" name="status_kehadiran" style="padding:10px 12px;border:1px solid var(--border);border-radius:10px;">
                            <option value="Hadir">Hadir</option>
                            <option value="Izin">Izin</option>
                            <option value="Sakit">Sakit</option>
                        </select>
                    </div>
                    <div class="field">
                        <label for="catatan_quick">Keterangan (Opsional)</label>
                        <input id="catatan_quick" name="catatan" placeholder="Contoh: Hadir tepat waktu" style="padding:10px 12px;border:1px solid var(--border);border-radius:10px;">
                    </div>
                    <button type="submit" class="primary-btn" style="width:100%;">
                        <i class="bi bi-check2-circle"></i> Kirim Absensi
                    </button>
                </form>
            </section>
        </div>

        <!-- Riwayat Absensi -->
        <section class="abs-card" style="margin-top:22px;">
            <h2 style="margin:0 0 12px;font-size:18px;font-weight:800;">Riwayat Absensi Saya (<?= count($historyRecords) ?>)</h2>
            <div style="overflow-x:auto;">
                <table class="abs-table">
                    <thead>
                        <tr>
                            <th>Club</th>
                            <th>Pertemuan / Sesi</th>
                            <th>Tanggal</th>
                            <th>Status</th>
                            <th>Catatan</th>
                            <th>Waktu Tercatat</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($historyRecords)): ?>
                            <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:24px;">Belum ada riwayat absensi.</td></tr>
                        <?php else: ?>
                            <?php foreach ($historyRecords as $hr):
                                $cls = $hr['status_kehadiran'] === 'Hadir' ? 'abs-pill-open' : ($hr['status_kehadiran'] === 'Alpa' ? 'abs-pill-alpa' : 'abs-pill-izin');
                            ?>
                                <tr>
                                    <td><strong style="color:var(--primary);"><?= h($hr['nama_club']) ?></strong></td>
                                    <td><?= h($hr['judul_sesi']) ?></td>
                                    <td><?= h($hr['tanggal']) ?></td>
                                    <td><span class="abs-pill <?= $cls ?>"><?= h($hr['status_kehadiran']) ?></span></td>
                                    <td><?= h($hr['catatan'] ?: '-') ?></td>
                                    <td><?= h(date('d M Y H:i', strtotime($hr['waktu_absen']))) ?> WIB</td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</main>
</body>
</html>
