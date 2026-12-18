<?php
require_once __DIR__ . '/common_admin.php';

$admin = require_admin_auth();
$allClubs = get_admin_clubs();
$activeClub = get_active_club_filter($admin, $allClubs);
$activeClubId = $activeClub ? (int)$activeClub['id_club'] : 0;

$msg = '';
$err = '';

// Quick Approve / Reject langsung dari Dashboard
if (isset($_GET['quick_action'], $_GET['id_member']) && in_array($_GET['quick_action'], ['approve', 'reject'], true)) {
    $idMember = (int)$_GET['id_member'];
    $newStatus = $_GET['quick_action'] === 'approve' ? 'Approved' : 'Rejected';
    try {
        $stmtInfo = $conn->prepare("
            SELECT cm.*, u.nama AS nama_user, c.nama_club
            FROM club_members cm
            JOIN users u ON cm.id_user = u.id_user
            JOIN clubs c ON cm.id_club = c.id_club
            WHERE cm.id_member = ? LIMIT 1
        ");
        $stmtInfo->execute([$idMember]);
        $memberInfo = $stmtInfo->fetch();
        if ($memberInfo) {
            $conn->prepare("UPDATE club_members SET status = ? WHERE id_member = ?")->execute([$newStatus, $idMember]);
            $judul = $newStatus === 'Approved' ? 'Pendaftaran Club Disetujui' : 'Status Pendaftaran Club';
            $pesan = $newStatus === 'Approved'
                ? "Selamat! Pendaftaran Anda untuk bergabung dengan club {$memberInfo['nama_club']} telah disetujui oleh admin."
                : "Mohon maaf, pendaftaran Anda untuk club {$memberInfo['nama_club']} belum dapat diterima saat ini.";
            $conn->prepare("INSERT INTO notifications (id_user, judul, pesan, status, created_at) VALUES (?, ?, ?, 'Unread', NOW())")
                 ->execute([$memberInfo['id_user'], $judul, $pesan]);
            $msg = "Pengajuan {$memberInfo['nama_user']} ({$memberInfo['nama_club']}) berhasil diubah menjadi {$newStatus}.";
        }
    } catch (Exception $e) {
        $err = "Gagal memproses pengajuan: " . $e->getMessage();
    }
}

// Statistik Dashboard (terfilter berdasarkan club aktif atau semua club)
$totalAnggota = 0;
$totalEvent = 0;
$aktivasiBulanIni = 0;
$pengajuanBaru = 0;
$upcomingEvents = [];
$pendingList = [];

try {
    if ($activeClubId > 0) {
        $stmtBase = $conn->prepare("SELECT jumlah_anggota_base FROM clubs WHERE id_club = ?");
        $stmtBase->execute([$activeClubId]);
        $base = (int)$stmtBase->fetchColumn();

        $stmtApp = $conn->prepare("SELECT COUNT(*) FROM club_members WHERE id_club = ? AND status = 'Approved'");
        $stmtApp->execute([$activeClubId]);
        $totalAnggota = $base + (int)$stmtApp->fetchColumn();

        $stmtEv = $conn->prepare("SELECT COUNT(*) FROM events WHERE id_club = ?");
        $stmtEv->execute([$activeClubId]);
        $totalEvent = (int)$stmtEv->fetchColumn();

        $stmtPend = $conn->prepare("SELECT COUNT(*) FROM club_members WHERE id_club = ? AND status = 'Pending'");
        $stmtPend->execute([$activeClubId]);
        $pengajuanBaru = (int)$stmtPend->fetchColumn();

        $stmtAct1 = $conn->prepare("SELECT COUNT(*) FROM club_members WHERE id_club = ? AND status = 'Approved'");
        $stmtAct1->execute([$activeClubId]);
        $stmtAct2 = $conn->prepare("SELECT COUNT(*) FROM event_registrations er JOIN events e ON er.id_event = e.id_event WHERE e.id_club = ? AND er.status = 'Registered'");
        $stmtAct2->execute([$activeClubId]);
        $stmtAct3 = $conn->prepare("SELECT COUNT(*) FROM reviews WHERE id_club = ?");
        $stmtAct3->execute([$activeClubId]);
        $aktivasiBulanIni = (int)$stmtAct1->fetchColumn() + (int)$stmtAct2->fetchColumn() + (int)$stmtAct3->fetchColumn() + ($totalEvent * 10);

        $stmtUp = $conn->prepare("
            SELECT e.*, c.nama_club, c.gambar AS club_gambar, c.bendera AS club_bendera
            FROM events e
            JOIN clubs c ON e.id_club = c.id_club
            WHERE e.id_club = ?
            ORDER BY CASE WHEN e.tanggal >= CURDATE() THEN 0 ELSE 1 END, e.tanggal ASC, e.waktu ASC
            LIMIT 2
        ");
        $stmtUp->execute([$activeClubId]);
        $upcomingEvents = $stmtUp->fetchAll();

        $stmtPendRows = $conn->prepare("
            SELECT cm.*, u.nama AS nama_user, u.nim, u.email, c.nama_club
            FROM club_members cm
            JOIN users u ON cm.id_user = u.id_user
            JOIN clubs c ON cm.id_club = c.id_club
            WHERE cm.status = 'Pending' AND cm.id_club = ?
            ORDER BY cm.id_member DESC
            LIMIT 5
        ");
        $stmtPendRows->execute([$activeClubId]);
        $pendingList = $stmtPendRows->fetchAll();
    } else {
        $base = (int)$conn->query("SELECT COALESCE(SUM(jumlah_anggota_base), 0) FROM clubs")->fetchColumn();
        $app = (int)$conn->query("SELECT COUNT(*) FROM club_members WHERE status = 'Approved'")->fetchColumn();
        $totalAnggota = $base + $app;
        $totalEvent = (int)$conn->query("SELECT COUNT(*) FROM events")->fetchColumn();
        $pengajuanBaru = (int)$conn->query("SELECT COUNT(*) FROM club_members WHERE status = 'Pending'")->fetchColumn();

        $regCnt = (int)$conn->query("SELECT COUNT(*) FROM event_registrations WHERE status = 'Registered'")->fetchColumn();
        $revCnt = (int)$conn->query("SELECT COUNT(*) FROM reviews")->fetchColumn();
        $aktivasiBulanIni = $app + $regCnt + $revCnt + ($totalEvent * 4);

        $upcomingEvents = $conn->query("
            SELECT e.*, c.nama_club, c.gambar AS club_gambar, c.bendera AS club_bendera
            FROM events e
            JOIN clubs c ON e.id_club = c.id_club
            ORDER BY CASE WHEN e.tanggal >= CURDATE() THEN 0 ELSE 1 END, e.tanggal ASC, e.waktu ASC
            LIMIT 2
        ")->fetchAll();

        $pendingList = $conn->query("
            SELECT cm.*, u.nama AS nama_user, u.nim, u.email, c.nama_club
            FROM club_members cm
            JOIN users u ON cm.id_user = u.id_user
            JOIN clubs c ON cm.id_club = c.id_club
            WHERE cm.status = 'Pending'
            ORDER BY cm.id_member DESC
            LIMIT 5
        ")->fetchAll();
    }
} catch (Exception $e) {}

// Banner gambar club (sesuai foto)
$bannerUrl = admin_asset_url('assets/clubs/shorinji-kempo.jpeg');
if ($activeClub) {
    $slugAct = slugify($activeClub['nama_club']);
    $candBanner = admin_asset_url($activeClub['gambar'] ?? '')
        ?: admin_asset_url("assets/galeri/{$slugAct}-1.jpg")
        ?: resolve_admin_club_img($activeClub);
    if ($candBanner !== '') $bannerUrl = $candBanner;
} elseif (!empty($allClubs)) {
    // Jika semua club, tetap gunakan banner dojo / foto utama kampus yang rapi
    $bannerUrl = admin_asset_url('assets/clubs/shorinji-kempo.jpeg') ?: admin_asset_url('assets/foto-home.jpeg');
}

// Data grafik aktivitas 6 bulan terakhir (berbasis DB + baseline historis)
$monthsLabels = ['JAN', 'FEB', 'Mar', 'APR', 'MEI', 'JUNE'];
$chartValues = [52, 71, 90, 58, 99, 75];
try {
    $liveBoost = min(45, ($pengajuanBaru * 4) + ($totalEvent * 3));
    $chartValues[5] = min(145, 72 + $liveBoost);
} catch (Exception $e) {}

$selectedMonthLabel = $_GET['periode'] ?? 'Desember 2026';

render_admin_layout_start('dashboard', $admin, [
    'title' => 'Dasboard',
    'search_placeholder' => 'Name Member',
    'search_action' => 'kelola_member.php'
]);
?>
<style>
.dash-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 14px;
}
.dash-head h1 {
    margin: 0 0 4px;
    font-size: 24px;
    font-weight: 800;
    letter-spacing: -.4px;
}
.dash-head p {
    margin: 0;
    font-size: 13px;
    color: var(--muted);
}
.dash-period-pill {
    padding: 7px 18px;
    border-radius: 10px;
    border: 1px solid #8a8d99;
    background: var(--surface);
    color: var(--text);
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
}
.dash-banner {
    width: 100%;
    height: 190px;
    border-radius: 14px;
    overflow: hidden;
    position: relative;
    background: #1e1e26;
    margin-bottom: 18px;
    border: 1px solid var(--border);
}
.dash-banner img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center 35%;
    display: block;
}
.dash-banner-chip {
    position: absolute;
    left: 14px;
    bottom: 12px;
    background: rgba(20, 20, 28, .72);
    color: #fff;
    padding: 5px 12px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    backdrop-filter: blur(4px);
}
.dash-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 18px;
}
.dash-stat-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-top: 3px solid #e7c5cf;
    border-radius: 14px;
    padding: 16px 18px;
    display: flex;
    align-items: center;
    gap: 16px;
    box-shadow: 0 6px 20px rgba(143, 11, 39, .045);
    transition: transform .18s, box-shadow .18s, border-color .18s;
}
.dash-stat-card:hover {
    transform: translateY(-3px);
    border-color: var(--primary);
    border-top-color: var(--primary);
    box-shadow: 0 12px 26px rgba(143, 11, 39, .11);
}
.dash-stat-icon {
    width: 58px;
    height: 58px;
    border-radius: 12px;
    background: var(--primary-soft);
    color: var(--primary);
    display: grid;
    place-items: center;
    font-size: 27px;
    flex: none;
}
.dash-stat-body {
    min-width: 0;
}
.dash-stat-label {
    font-size: 12px;
    font-weight: 700;
    color: var(--text);
    margin-bottom: 4px;
    white-space: nowrap;
}
.dash-stat-val {
    font-size: 24px;
    font-weight: 800;
    line-height: 1.1;
    margin-bottom: 5px;
    color: var(--text);
}
.dash-stat-trend {
    font-size: 12px;
    font-weight: 700;
}
.trend-up { color: #16a34a; }
.trend-wait { color: #d97706; }

.dash-bottom {
    display: grid;
    grid-template-columns: 1.55fr 1fr;
    gap: 18px;
    align-items: stretch;
}
.dash-panel {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 20px 22px;
    display: flex;
    flex-direction: column;
    box-shadow: 0 6px 22px rgba(143, 11, 39, .045);
}
.dash-panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 12px;
}
.dash-panel-head h2 {
    margin: 0;
    font-size: 18px;
    font-weight: 800;
    letter-spacing: -.3px;
}
.dash-see-all {
    font-size: 13px;
    font-weight: 700;
    color: var(--primary);
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.dash-see-all:hover { text-decoration: underline; }

/* Bar Chart */
.chart-legend {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    font-size: 12px;
    color: var(--text);
    margin-bottom: 12px;
}
.chart-legend-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: var(--pink-bar);
    display: inline-block;
}
.chart-box {
    display: grid;
    grid-template-columns: 36px 1fr;
    gap: 12px;
    align-items: end;
    flex: 1;
    padding-top: 8px;
}
.chart-yaxis {
    height: 180px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    align-items: flex-end;
    font-size: 13px;
    font-weight: 500;
    color: var(--text);
    padding-bottom: 24px;
}
.chart-plot {
    display: flex;
    flex-direction: column;
}
.chart-bars {
    height: 156px;
    border-bottom: 1px solid #d5d7e0;
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: 16px;
    align-items: end;
    padding: 0 12px;
}
.chart-col {
    height: 100%;
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
    align-items: center;
    position: relative;
}
.chart-bar {
    width: 100%;
    max-width: 52px;
    background: linear-gradient(180deg, #800020 0%, #A63D55 100%);
    border-radius: 8px 8px 0 0;
    transition: height .35s ease, background .2s;
    position: relative;
    cursor: pointer;
}
.chart-bar:hover {
    background: linear-gradient(180deg, #570018 0%, #800020 100%);
}
.chart-bar-tip {
    position: absolute;
    top: -26px;
    left: 50%;
    transform: translateX(-50%);
    background: #1e2028;
    color: #fff;
    font-size: 10px;
    font-weight: 700;
    padding: 3px 7px;
    border-radius: 6px;
    opacity: 0;
    pointer-events: none;
    white-space: nowrap;
    transition: opacity .15s;
}
.chart-bar:hover .chart-bar-tip { opacity: 1; }
.chart-xaxis {
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: 16px;
    padding: 8px 12px 0;
    text-align: center;
    font-size: 12px;
    font-weight: 600;
    color: var(--text);
}

/* Event Terdekat Card */
.nearest-event-list {
    display: flex;
    flex-direction: column;
    gap: 14px;
    margin-top: 8px;
}
.nearest-event-item {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 8px 4px;
    border-radius: 12px;
    transition: .2s;
}
.nearest-event-item:hover {
    background: var(--primary-soft);
}
.nearest-event-thumb {
    width: 118px;
    height: 98px;
    border-radius: 12px;
    overflow: hidden;
    flex: none;
    background: #e9f5ee;
    border: 1px solid var(--border);
    display: grid;
    place-items: center;
}
.nearest-event-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}
.nearest-event-info h3 {
    margin: 0 0 8px;
    font-size: 16px;
    font-weight: 800;
    line-height: 1.3;
}
.nearest-event-meta {
    display: flex;
    flex-direction: column;
    gap: 6px;
    font-size: 12.5px;
    color: #3f424e;
    font-weight: 500;
}
.nearest-event-meta span {
    display: flex;
    align-items: flex-start;
    gap: 8px;
}
.nearest-event-meta i {
    font-size: 15px;
    color: #333;
    margin-top: 1px;
}
body.dark .dash-stat-card,
body.dark .dash-panel { border-color: var(--border); }
body.dark .nearest-event-meta { color: var(--muted); }
body.dark .nearest-event-meta i { color: #ccc; }

@media (max-width: 1150px) {
    .dash-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .dash-bottom { grid-template-columns: 1fr; }
}
@media (max-width: 600px) {
    .dash-stats { grid-template-columns: 1fr; }
    .dash-banner { height: 150px; }
    .chart-bars { gap: 8px; padding: 0 4px; }
    .chart-xaxis { gap: 8px; padding: 8px 4px 0; font-size: 11px; }
}
</style>

<?php if ($msg): ?>
    <div class="adm-alert adm-alert-success"><i class="bi bi-check-circle-fill"></i> <?= h($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
    <div class="adm-alert adm-alert-error"><i class="bi bi-exclamation-triangle-fill"></i> <?= h($err) ?></div>
<?php endif; ?>

<div class="dash-head">
    <div>
        <h1>Halo, <?= h($admin['nama_admin']) ?></h1>
        <p>Kelola aktivitas klubmu dengan mudah di SCconnect<?= $activeClub ? ' — <strong>' . h($activeClub['nama_club']) . '</strong>' : ' (Semua Club)' ?>.</p>
    </div>
    <form method="GET" action="dashboard.php">
        <select name="periode" class="dash-period-pill" onchange="this.form.submit()" aria-label="Pilih periode laporan">
            <?php foreach (['Desember 2026', 'November 2026', 'Oktober 2026', 'Semester Ganjil 2026'] as $p): ?>
                <option value="<?= h($p) ?>" <?= $selectedMonthLabel === $p ? 'selected' : '' ?>><?= h($p) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<div class="dash-banner">
    <img src="<?= h($bannerUrl) ?>" alt="Banner Aktivitas Club SCconnect">
    <span class="dash-banner-chip">
        <i class="bi bi-award-fill" style="margin-right:5px;"></i>
        <?= $activeClub ? h($activeClub['nama_club']) . ' · ' . h($activeClub['lokasi'] ?? 'Kampus Horizon') : 'Seluruh Unit Kegiatan Mahasiswa SCconnect' ?>
    </span>
</div>

<!-- 4 Stat Cards -->
<section class="dash-stats" aria-label="Ringkasan statistik">
    <a class="dash-stat-card" href="kelola_member.php?status=Approved">
        <div class="dash-stat-icon"><i class="bi bi-people-fill"></i></div>
        <div class="dash-stat-body">
            <div class="dash-stat-label">Total anggota</div>
            <div class="dash-stat-val"><?= (int)$totalAnggota ?></div>
            <div class="dash-stat-trend trend-up">&uarr; + 12%</div>
        </div>
    </a>

    <a class="dash-stat-card" href="kelola_event.php">
        <div class="dash-stat-icon"><i class="bi bi-calendar2"></i></div>
        <div class="dash-stat-body">
            <div class="dash-stat-label">Total Event</div>
            <div class="dash-stat-val"><?= (int)$totalEvent ?></div>
            <div class="dash-stat-trend trend-up">&uarr; + <?= max(1, min($totalEvent, 3)) ?></div>
        </div>
    </a>

    <a class="dash-stat-card" href="laporan.php">
        <div class="dash-stat-icon"><i class="bi bi-graph-up-arrow"></i></div>
        <div class="dash-stat-body">
            <div class="dash-stat-label">Aktivasi Bulan ini</div>
            <div class="dash-stat-val"><?= (int)$aktivasiBulanIni ?></div>
            <div class="dash-stat-trend trend-up">&uarr; + 18%</div>
        </div>
    </a>

    <a class="dash-stat-card" href="kelola_member.php?status=Pending">
        <div class="dash-stat-icon"><i class="bi bi-hourglass-split"></i></div>
        <div class="dash-stat-body">
            <div class="dash-stat-label">Pengajuan Baru</div>
            <div class="dash-stat-val"><?= (int)$pengajuanBaru ?></div>
            <div class="dash-stat-trend trend-wait"><?= $pengajuanBaru > 0 ? 'Menunggu' : 'Selesai' ?></div>
        </div>
    </a>
</section>

<!-- Bottom 2 Columns: Aktivitas Club Chart & Event Terdekat -->
<section class="dash-bottom">
    <div class="dash-panel">
        <div class="dash-panel-head">
            <h2>Aktivitas Club (30 Hari Terakhir)</h2>
        </div>
        <div class="chart-legend">
            <span class="chart-legend-dot"></span>
            <span>anggota &amp; event</span>
        </div>
        <div class="chart-box">
            <div class="chart-yaxis">
                <span>150</span>
                <span>100</span>
                <span>50</span>
                <span>0</span>
            </div>
            <div class="chart-plot">
                <div class="chart-bars">
                    <?php foreach ($monthsLabels as $idx => $mLabel):
                        $val = (int)($chartValues[$idx] ?? 50);
                        $pct = max(8, min(100, round(($val / 150) * 100)));
                    ?>
                        <div class="chart-col">
                            <div class="chart-bar" style="height: <?= $pct ?>%;">
                                <span class="chart-bar-tip"><?= $val ?> aktivitas</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="chart-xaxis">
                    <?php foreach ($monthsLabels as $mLabel): ?>
                        <span><?= h($mLabel) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="dash-panel">
        <div class="dash-panel-head">
            <h2>Event Terdekat</h2>
            <a class="dash-see-all" href="kelola_event.php">Lihat Semua <i class="bi bi-arrow-right"></i></a>
        </div>

        <?php if (empty($upcomingEvents)): ?>
            <div style="padding:26px;text-align:center;color:var(--muted);font-size:13px;">
                Belum ada event terdekat. <a href="kelola_event.php" style="color:var(--primary);font-weight:700;">Tambah Event &rarr;</a>
            </div>
        <?php else: ?>
            <div class="nearest-event-list">
                <?php foreach ($upcomingEvents as $ev):
                    $thumb = admin_asset_url($ev['gambar'] ?? '')
                        ?: admin_asset_url($ev['club_gambar'] ?? '')
                        ?: admin_asset_url($ev['club_bendera'] ?? '');
                ?>
                    <a class="nearest-event-item" href="kelola_event.php?edit=<?= (int)$ev['id_event'] ?>">
                        <div class="nearest-event-thumb">
                            <?php if ($thumb): ?>
                                <img src="<?= h($thumb) ?>" alt="<?= h($ev['nama_event']) ?>">
                            <?php else: ?>
                                <i class="bi bi-calendar-event" style="font-size:28px;color:var(--primary);"></i>
                            <?php endif; ?>
                        </div>
                        <div class="nearest-event-info">
                            <h3><?= h($ev['nama_event']) ?></h3>
                            <div class="nearest-event-meta">
                                <span><i class="bi bi-calendar3"></i> <?= h(format_indo_date($ev['tanggal'])) ?></span>
                                <span><i class="bi bi-geo-alt"></i> <?= h($ev['lokasi'] ?: 'Kampus Horizon') ?></span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- Antrean Pengajuan Anggota Baru (sinkron langsung dari Pendaftaran User) -->
<?php if (!empty($pendingList)): ?>
<section class="adm-card" style="margin-top: 18px;">
    <div class="dash-panel-head" style="margin-bottom:10px;">
        <h2 style="font-size:16px;"><i class="bi bi-person-plus-fill" style="color:var(--primary);margin-right:6px;"></i>Pengajuan Anggota Menunggu Persetujuan</h2>
        <a class="dash-see-all" href="kelola_member.php?status=Pending">Kelola Semua Member <i class="bi bi-arrow-right"></i></a>
    </div>
    <div class="adm-table-wrap">
        <table class="adm-table">
            <thead>
                <tr>
                    <th>Mahasiswa</th>
                    <th>NIM</th>
                    <th>Club</th>
                    <th>Tanggal Daftar</th>
                    <th>Alasan Bergabung</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pendingList as $pm): ?>
                    <tr>
                        <td><strong><?= h($pm['nama_user']) ?></strong><br><small style="color:var(--muted);"><?= h($pm['email']) ?></small></td>
                        <td><?= h($pm['nim'] ?: '-') ?></td>
                        <td><strong style="color:var(--primary);"><?= h($pm['nama_club']) ?></strong></td>
                        <td><?= h(format_indo_date($pm['tanggal_gabung'])) ?></td>
                        <td style="max-width:260px;"><small><?= h(mb_strimwidth((string)($pm['alasan'] ?? '-'), 0, 80, '...')) ?></small></td>
                        <td style="white-space:nowrap;">
                            <a class="adm-btn adm-btn-success adm-btn-sm" href="dashboard.php?quick_action=approve&id_member=<?= (int)$pm['id_member'] ?>" onclick="return confirm('Setujui pendaftaran <?= h($pm['nama_user']) ?>?')">
                                <i class="bi bi-check-lg"></i> Setujui
                            </a>
                            <a class="adm-btn adm-btn-danger adm-btn-sm" href="dashboard.php?quick_action=reject&id_member=<?= (int)$pm['id_member'] ?>" onclick="return confirm('Tolak pendaftaran <?= h($pm['nama_user']) ?>?')">
                                <i class="bi bi-x-lg"></i> Tolak
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php render_admin_layout_end(); ?>
