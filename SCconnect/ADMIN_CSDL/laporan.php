<?php
require_once __DIR__ . '/common_admin.php';
require_once dirname(__DIR__) . '/config/review_helper.php';

$admin = require_admin_auth();
$allClubs = get_admin_clubs();
$reviewPeriod = sync_review_period_cycle($conn);

// Export CSV sebelum output HTML
if (isset($_GET['export'])) {
    $type = $_GET['export'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="scconnect_' . $type . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');

    if ($type === 'members') {
        fputcsv($out, ['ID Member', 'Nama Mahasiswa', 'NIM', 'Email', 'Club', 'Status', 'Tanggal Gabung', 'Alasan']);
        $rows = $conn->query("
            SELECT cm.id_member, u.nama, u.nim, u.email, c.nama_club, cm.status, cm.tanggal_gabung, cm.alasan
            FROM club_members cm
            JOIN users u ON cm.id_user = u.id_user
            JOIN clubs c ON cm.id_club = c.id_club
            ORDER BY cm.id_member DESC
        ")->fetchAll(PDO::FETCH_NUM);
        foreach ($rows as $r) fputcsv($out, $r);
    } else {
        fputcsv($out, ['ID Event', 'Club', 'Nama Event', 'Kategori', 'Tanggal', 'Waktu', 'Lokasi', 'Total RSVP']);
        $rows = $conn->query("
            SELECT e.id_event, c.nama_club, e.nama_event, e.kategori_event, e.tanggal, e.waktu, e.lokasi,
                   (SELECT COUNT(*) FROM event_registrations WHERE id_event = e.id_event AND status IN ('Registered','Attended'))
            FROM events e
            JOIN clubs c ON e.id_club = c.id_club
            ORDER BY e.tanggal DESC
        ")->fetchAll(PDO::FETCH_NUM);
        foreach ($rows as $r) fputcsv($out, $r);
    }
    fclose($out);
    exit;
}

$msg = '';
$err = '';

// Publikasikan Pengumuman & Broadcast ke Notifikasi User
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['publish_announcement'])) {
    $judul = trim($_POST['judul'] ?? '');
    $isi = trim($_POST['isi'] ?? '');
    $idClubAnn = !empty($_POST['id_club']) ? (int)$_POST['id_club'] : null;
    $broadcastNotif = isset($_POST['broadcast_notif']);

    if ($judul === '' || $isi === '') {
        $err = "Judul dan isi pengumuman wajib diisi.";
    } else {
        try {
            $conn->prepare("INSERT INTO announcements (id_admin, id_club, judul, isi, tanggal) VALUES (?, ?, ?, ?, NOW())")
                 ->execute([$admin['id_admin'], $idClubAnn, $judul, $isi]);

            if ($broadcastNotif) {
                if ($idClubAnn) {
                    $stU = $conn->prepare("SELECT id_user FROM club_members WHERE id_club = ? AND status = 'Approved'");
                    $stU->execute([$idClubAnn]);
                    $uids = $stU->fetchAll(PDO::FETCH_COLUMN);
                } else {
                    $uids = $conn->query("SELECT id_user FROM users")->fetchAll(PDO::FETCH_COLUMN);
                }
                if (!empty($uids)) {
                    $stN = $conn->prepare("INSERT INTO notifications (id_user, judul, pesan, status, created_at) VALUES (?, ?, ?, 'Unread', NOW())");
                    foreach ($uids as $uid) {
                        $stN->execute([$uid, 'Pengumuman: ' . $judul, $isi]);
                    }
                }
            }
            $msg = "Pengumuman berhasil dipublikasikan dan langsung tampil di Home & Notifikasi User!";
        } catch (Exception $e) {
            $err = "Gagal menyimpan pengumuman: " . $e->getMessage();
        }
    }
}

// Hapus Pengumuman
if (isset($_GET['del_ann'])) {
    $conn->prepare("DELETE FROM announcements WHERE id_announcement = ?")->execute([(int)$_GET['del_ann']]);
    $msg = "Pengumuman berhasil dihapus.";
}

// Hapus Review
if (isset($_GET['del_rev'])) {
    $conn->prepare("DELETE FROM reviews WHERE id_review = ?")->execute([(int)$_GET['del_rev']]);
    $msg = "Ulasan mahasiswa berhasil dihapus.";
}

// Rekap laporan per club (rating dihitung untuk periode 4 bulan berjalan)
$stRep = $conn->prepare("
    SELECT c.id_club, c.nama_club, cat.nama_category, c.ketua_club, c.jumlah_anggota_base,
           (SELECT COUNT(*) FROM club_members WHERE id_club = c.id_club AND status = 'Approved') AS app_members,
           (SELECT COUNT(*) FROM club_members WHERE id_club = c.id_club AND status = 'Pending') AS pend_members,
           (SELECT COUNT(*) FROM events WHERE id_club = c.id_club) AS tot_events,
           (SELECT COUNT(*) FROM event_registrations er JOIN events e ON er.id_event = e.id_event WHERE e.id_club = c.id_club AND er.status IN ('Registered','Attended')) AS tot_rsvp,
           (SELECT ROUND(AVG(rating), 1) FROM reviews WHERE id_club = c.id_club AND review_period = ?) AS avg_rating
    FROM clubs c
    LEFT JOIN categories cat ON c.id_category = cat.id_category
    ORDER BY (c.jumlah_anggota_base + app_members) DESC
");
$stRep->execute([$reviewPeriod['key']]);
$clubReport = $stRep->fetchAll();

$announcements = $conn->query("
    SELECT a.*, c.nama_club, adm.nama_admin
    FROM announcements a
    LEFT JOIN clubs c ON a.id_club = c.id_club
    LEFT JOIN admins adm ON a.id_admin = adm.id_admin
    ORDER BY a.tanggal DESC, a.id_announcement DESC
")->fetchAll();

$stRevs = $conn->prepare("
    SELECT r.*, u.nama AS nama_user, c.nama_club
    FROM reviews r
    JOIN users u ON r.id_user = u.id_user
    JOIN clubs c ON r.id_club = c.id_club
    WHERE r.review_period = ?
    ORDER BY r.created_at DESC
    LIMIT 20
");
$stRevs->execute([$reviewPeriod['key']]);
$reviews = $stRevs->fetchAll();

render_admin_layout_start('laporan', $admin, [
    'title' => 'Laporan & Pengumuman',
    'search_placeholder' => 'Name Member',
    'search_action' => 'kelola_member.php'
]);
?>

<div style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:20px;">
    <div>
        <h1 style="margin:0 0 4px;font-size:24px;font-weight:800;">Laporan, Pengumuman &amp; Ulasan</h1>
        <p style="margin:0;font-size:13px;color:var(--muted);">Rekap partisipasi mahasiswa, ekspor laporan CSV, siarkan pengumuman ke User, dan moderasi ulasan.</p>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a href="laporan.php?export=members" class="adm-btn adm-btn-outline"><i class="bi bi-file-earmark-spreadsheet"></i> Export Member CSV</a>
        <a href="laporan.php?export=events" class="adm-btn adm-btn-primary"><i class="bi bi-file-earmark-spreadsheet"></i> Export Event CSV</a>
    </div>
</div>

<?php if ($msg): ?>
    <div class="adm-alert adm-alert-success"><i class="bi bi-check-circle-fill"></i> <?= h($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
    <div class="adm-alert adm-alert-error"><i class="bi bi-exclamation-triangle-fill"></i> <?= h($err) ?></div>
<?php endif; ?>

<!-- Rekap Statistik Per Club -->
<section class="adm-card" style="margin-bottom:22px;">
    <h2 style="margin:0 0 14px;font-size:17px;font-weight:800;">Rekap Partisipasi &amp; Aktivitas Per Club</h2>
    <div class="adm-table-wrap">
        <table class="adm-table">
            <thead>
                <tr>
                    <th>Nama Club</th>
                    <th>Kategori</th>
                    <th>Ketua</th>
                    <th>Total Anggota</th>
                    <th>Pending</th>
                    <th>Total Event</th>
                    <th>Total RSVP</th>
                    <th>Rating</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($clubReport as $cr): ?>
                    <tr>
                        <td><strong><?= h($cr['nama_club']) ?></strong></td>
                        <td><span class="adm-pill adm-pill-info"><?= h($cr['nama_category'] ?? 'Umum') ?></span></td>
                        <td><?= h($cr['ketua_club'] ?: '-') ?></td>
                        <td><strong><?= (int)$cr['jumlah_anggota_base'] + (int)$cr['app_members'] ?></strong></td>
                        <td>
                            <?php if ((int)$cr['pend_members'] > 0): ?>
                                <span class="adm-pill adm-pill-pending"><?= (int)$cr['pend_members'] ?> Menunggu</span>
                            <?php else: ?>
                                <span style="color:var(--muted);">0</span>
                            <?php endif; ?>
                        </td>
                        <td><?= (int)$cr['tot_events'] ?></td>
                        <td><?= (int)$cr['tot_rsvp'] ?></td>
                        <td><?= $cr['avg_rating'] ? '⭐ ' . h($cr['avg_rating']) : '-' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- Pengumuman & Broadcast ke User + Moderasi Review -->
<div class="adm-grid-equal">
    <section class="adm-card">
        <h2 style="margin:0 0 6px;font-size:17px;font-weight:800;">
            <i class="bi bi-megaphone-fill" style="color:var(--primary);margin-right:6px;"></i>Siarkan Pengumuman ke User
        </h2>
        <p style="margin:0 0 14px;font-size:12.5px;color:var(--muted);">Pengumuman tampil di bagian Home User dan otomatis mengirim notifikasi.</p>

        <form method="POST" action="laporan.php">
            <input type="hidden" name="publish_announcement" value="1">
            <div style="display:flex;flex-direction:column;gap:12px;">
                <div class="adm-field">
                    <label>Judul Pengumuman</label>
                    <input type="text" name="judul" required placeholder="Contoh: Jadwal Latihan Gabungan Akhir Tahun">
                </div>
                <div class="adm-field">
                    <label>Target Club (Opsional)</label>
                    <select name="id_club">
                        <option value="">-- Umum (Seluruh Mahasiswa) --</option>
                        <?php foreach ($allClubs as $ac): ?>
                            <option value="<?= (int)$ac['id_club'] ?>"><?= h($ac['nama_club']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-field">
                    <label>Isi Pengumuman</label>
                    <textarea name="isi" rows="3" required placeholder="Tulis pesan pengumuman..."></textarea>
                </div>
                <label style="display:flex;align-items:center;gap:8px;font-size:12.5px;font-weight:600;cursor:pointer;">
                    <input type="checkbox" name="broadcast_notif" value="1" checked>
                    Kirim juga sebagai Notifikasi ke lonceng User
                </label>
                <button type="submit" class="adm-btn adm-btn-primary">
                    <i class="bi bi-send-fill"></i> Publikasikan Pengumuman
                </button>
            </div>
        </form>

        <hr style="border:0;border-top:1px solid var(--border);margin:18px 0;">
        <h3 style="margin:0 0 10px;font-size:14px;font-weight:800;">Riwayat Pengumuman (<?= count($announcements) ?>)</h3>
        <div style="display:flex;flex-direction:column;gap:10px;">
            <?php foreach ($announcements as $ann): ?>
                <div style="padding:12px;border:1px solid var(--border);border-radius:10px;display:flex;justify-content:space-between;gap:10px;align-items:flex-start;">
                    <div>
                        <span class="adm-pill adm-pill-info" style="margin-bottom:4px;"><?= h($ann['nama_club'] ?: 'Umum Kampus') ?></span>
                        <strong style="display:block;font-size:13px;"><?= h($ann['judul']) ?></strong>
                        <p style="margin:4px 0;font-size:12px;color:var(--muted);"><?= h($ann['isi']) ?></p>
                        <small style="color:var(--muted);"><?= h(format_indo_date($ann['tanggal'])) ?></small>
                    </div>
                    <a href="laporan.php?del_ann=<?= (int)$ann['id_announcement'] ?>" class="adm-btn adm-btn-danger adm-btn-sm" onclick="return confirm('Hapus pengumuman ini?')"><i class="bi bi-trash"></i></a>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="adm-card">
        <h2 style="margin:0 0 6px;font-size:17px;font-weight:800;">
            <i class="bi bi-chat-square-quote-fill" style="color:var(--primary);margin-right:6px;"></i>Ulasan &amp; Review Mahasiswa (<?= h($reviewPeriod['label']) ?>)
        </h2>
        <p style="margin:0 0 14px;font-size:12.5px;color:var(--muted);">Penilaian 1x per user setiap 4 bulan. Reset otomatis ke 0 pada <strong><?= h($reviewPeriod['next_reset_label']) ?></strong>.</p>

        <?php if (empty($reviews)): ?>
            <p style="color:var(--muted);font-size:13px;">Belum ada ulasan masuk dari mahasiswa.</p>
        <?php else: ?>
            <div style="display:flex;flex-direction:column;gap:10px;">
                <?php foreach ($reviews as $rv): ?>
                    <div style="padding:12px;border:1px solid var(--border);border-radius:10px;display:flex;justify-content:space-between;gap:10px;align-items:flex-start;">
                        <div>
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:4px;">
                                <strong style="font-size:13px;"><?= h($rv['nama_user']) ?></strong>
                                <span class="adm-pill adm-pill-info"><?= h($rv['nama_club']) ?></span>
                                <span style="font-size:12px;color:#f59e0b;"><?= str_repeat('⭐', (int)$rv['rating']) ?></span>
                            </div>
                            <p style="margin:0 0 4px;font-size:12.5px;color:var(--text);"><?= h($rv['komentar']) ?></p>
                            <small style="color:var(--muted);"><?= h(date('d M Y H:i', strtotime($rv['created_at']))) ?></small>
                        </div>
                        <a href="laporan.php?del_rev=<?= (int)$rv['id_review'] ?>" class="adm-btn adm-btn-danger adm-btn-sm" onclick="return confirm('Hapus ulasan ini?')"><i class="bi bi-trash"></i></a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php render_admin_layout_end(); ?>
