<?php
require_once __DIR__ . '/common_admin.php';

$ctx = require_ketua_auth();
$admin = $ctx['admin'];
$club = $ctx['club'];
$myClubId = (int)$ctx['id_club'];

// Statistik strictly for $myClubId
$totalAnggota = 0;
$totalEvent = 0;
$aktivasiBulanIni = 0;
$pengajuanBaru = 0;
$upcomingEvents = [];

try {
    $stApp = $conn->prepare("SELECT COUNT(*) FROM club_members WHERE id_club = ? AND status = 'Approved'");
    $stApp->execute([$myClubId]);
    $appCount = (int)$stApp->fetchColumn();
    $totalAnggota = (int)($club['jumlah_anggota_base'] ?? 0) + $appCount;

    $stEv = $conn->prepare("SELECT COUNT(*) FROM events WHERE id_club = ?");
    $stEv->execute([$myClubId]);
    $totalEvent = (int)$stEv->fetchColumn();

    $stPend = $conn->prepare("SELECT COUNT(*) FROM club_members WHERE id_club = ? AND status = 'Pending'");
    $stPend->execute([$myClubId]);
    $pengajuanBaru = (int)$stPend->fetchColumn();

    $stAtt = $conn->prepare("SELECT COUNT(*) FROM attendance_records WHERE id_club = ? AND status_kehadiran = 'Hadir'");
    $stAtt->execute([$myClubId]);
    $stRsvp = $conn->prepare("SELECT COUNT(*) FROM event_registrations er JOIN events e ON er.id_event = e.id_event WHERE e.id_club = ? AND er.status IN ('Registered','Attended')");
    $stRsvp->execute([$myClubId]);
    $aktivasiBulanIni = $appCount + (int)$stAtt->fetchColumn() + (int)$stRsvp->fetchColumn() + ($totalEvent * 5);

    $stUp = $conn->prepare("
        SELECT e.*, c.nama_club, c.gambar AS club_gambar, c.bendera AS club_bendera
        FROM events e
        JOIN clubs c ON e.id_club = c.id_club
        WHERE e.id_club = ?
        ORDER BY CASE WHEN e.tanggal >= CURDATE() THEN 0 ELSE 1 END, e.tanggal ASC, e.waktu ASC
        LIMIT 2
    ");
    $stUp->execute([$myClubId]);
    $upcomingEvents = $stUp->fetchAll();
} catch (Exception $e) {}

$slug = slugify($club['nama_club']);
$bannerUrl = admin_asset_url($club['gambar'] ?? '')
    ?: admin_asset_url("assets/galeri/{$slug}-1.jpg")
    ?: resolve_ketua_club_img($club)
    ?: admin_asset_url('assets/clubs/shorinji-kempo.jpeg');

$monthsLabels = ['JAN', 'FEB', 'Mar', 'APR', 'MEI', 'JUNE'];
$chartValues = [52, 71, 90, 58, 99, min(145, 72 + ($pengajuanBaru * 4) + ($totalEvent * 3))];
$selectedPeriod = $_GET['periode'] ?? 'Desember 2026';

render_ketua_layout_start('dashboard', $ctx, [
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
.dash-head h1 { margin: 0 0 4px; font-size: 24px; font-weight: 800; letter-spacing: -.4px; }
.dash-head p { margin: 0; font-size: 13px; color: var(--muted); }
.dash-period-pill {
    padding: 7px 18px;
    border-radius: 10px;
    border: 1px solid #8a8d99;
    background: var(--surface);
    color: var(--text);
    font-size: 13px;
    font-weight: 600;
}
.dash-banner {
    width: 100%;
    height: 196px;
    border-radius: 16px;
    overflow: hidden;
    position: relative;
    background: #3a0612;
    margin-bottom: 18px;
    border: 1px solid var(--border);
    box-shadow: 0 10px 26px rgba(143, 11, 39, .10);
}
.dash-banner::after {
    content: '';
    position: absolute;
    inset: 0;
    pointer-events: none;
    background: linear-gradient(180deg, rgba(143, 11, 39, .04) 40%, rgba(72, 4, 20, .35) 100%);
}
.dash-banner img { width: 100%; height: 100%; object-fit: cover; object-position: center 35%; display: block; }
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
    transition: .2s;
}
.dash-stat-card:hover { transform: translateY(-3px); border-color: var(--primary); border-top-color: var(--primary); box-shadow: 0 12px 26px rgba(143,11,39,.11); }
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
.dash-stat-label { font-size: 12px; font-weight: 700; color: var(--text); margin-bottom: 4px; white-space: nowrap; }
.dash-stat-val { font-size: 24px; font-weight: 800; line-height: 1.1; margin-bottom: 5px; }
.dash-stat-trend { font-size: 12px; font-weight: 700; }
.trend-up { color: #16a34a; }
.trend-wait { color: #d97706; }

.dash-bottom { display: grid; grid-template-columns: 1.55fr 1fr; gap: 18px; align-items: stretch; }
.dash-panel {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 20px 22px;
    display: flex;
    flex-direction: column;
    box-shadow: 0 6px 22px rgba(143, 11, 39, .045);
}
.dash-panel-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 12px; }
.dash-panel-head h2 { margin: 0; font-size: 18px; font-weight: 800; letter-spacing: -.3px; }
.dash-see-all { font-size: 13px; font-weight: 700; color: var(--primary); display: inline-flex; align-items: center; gap: 6px; }
.dash-see-all:hover { text-decoration: underline; }

.chart-legend { display: flex; align-items: center; justify-content: center; gap: 8px; font-size: 12px; margin-bottom: 12px; }
.chart-legend-dot { width: 10px; height: 10px; border-radius: 50%; background: var(--pink-bar); display: inline-block; }
.chart-box { display: grid; grid-template-columns: 36px 1fr; gap: 12px; align-items: end; flex: 1; padding-top: 8px; }
.chart-yaxis { height: 180px; display: flex; flex-direction: column; justify-content: space-between; align-items: flex-end; font-size: 13px; padding-bottom: 24px; }
.chart-bars {
    height: 156px;
    border-bottom: 1px solid #d5d7e0;
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: 16px;
    align-items: end;
    padding: 0 12px;
}
.chart-col { height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; }
.chart-bar {
    width: 100%;
    max-width: 52px;
    background: linear-gradient(180deg, #800020 0%, #A63D55 100%);
    border-radius: 8px 8px 0 0;
    position: relative;
    transition: .2s;
}
.chart-bar:hover { background: linear-gradient(180deg, #570018 0%, #800020 100%); }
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
}
.chart-bar:hover .chart-bar-tip { opacity: 1; }
.chart-xaxis { display: grid; grid-template-columns: repeat(6, 1fr); gap: 16px; padding: 8px 12px 0; text-align: center; font-size: 12px; font-weight: 600; }

.nearest-event-list { display: flex; flex-direction: column; gap: 14px; margin-top: 8px; }
.nearest-event-item { display: flex; align-items: center; gap: 16px; padding: 8px 4px; border-radius: 12px; transition: .2s; }
.nearest-event-item:hover { background: var(--primary-soft); }
.nearest-event-thumb {
    width: 116px;
    height: 96px;
    border-radius: 12px;
    overflow: hidden;
    flex: none;
    background: #e9f5ee;
    border: 1px solid var(--border);
    display: grid;
    place-items: center;
}
.nearest-event-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.nearest-event-info h3 { margin: 0 0 8px; font-size: 16px; font-weight: 800; line-height: 1.3; }
.nearest-event-meta { display: flex; flex-direction: column; gap: 6px; font-size: 12.5px; color: #3f424e; font-weight: 500; }
.nearest-event-meta span { display: flex; align-items: flex-start; gap: 8px; }

body.dark .dash-stat-card, body.dark .dash-panel { border-color: var(--border); }
body.dark .nearest-event-meta { color: var(--muted); }
@media (max-width: 1150px) {
    .dash-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .dash-bottom { grid-template-columns: 1fr; }
}
@media (max-width: 600px) {
    .dash-stats { grid-template-columns: 1fr; }
    .dash-banner { height: 140px; }
    .chart-bars { gap: 8px; padding: 0 4px; }
    .chart-xaxis { gap: 8px; padding: 8px 4px 0; font-size: 11px; }
    .nearest-event-thumb { width: 84px; height: 74px; }
}
</style>

<div class="dash-head">
    <div>
        <h1>Halo, <?= h($admin['nama_admin']) ?></h1>
        <p>Kelola aktivitas klubmu dengan mudah di Sconnect.</p>
    </div>
    <form method="GET" action="dashboard.php">
        <select name="periode" class="dash-period-pill" onchange="this.form.submit()">
            <?php foreach (['Desember 2026', 'November 2026', 'Oktober 2026'] as $p): ?>
                <option value="<?= h($p) ?>" <?= $selectedPeriod === $p ? 'selected' : '' ?>><?= h($p) ?></option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<div class="dash-banner">
    <img src="<?= h($bannerUrl) ?>" alt="Banner <?= h($club['nama_club']) ?>">
</div>

<section class="dash-stats" aria-label="Statistik club">
    <a class="dash-stat-card" href="kelola_member.php">
        <div class="dash-stat-icon"><i class="bi bi-people-fill"></i></div>
        <div>
            <div class="dash-stat-label">Total anggota</div>
            <div class="dash-stat-val"><?= (int)$totalAnggota ?></div>
            <div class="dash-stat-trend trend-up">&uarr; + 12%</div>
        </div>
    </a>

    <a class="dash-stat-card" href="kelola_event.php">
        <div class="dash-stat-icon"><i class="bi bi-calendar2"></i></div>
        <div>
            <div class="dash-stat-label">Total Event</div>
            <div class="dash-stat-val"><?= (int)$totalEvent ?></div>
            <div class="dash-stat-trend trend-up">&uarr; + <?= max(1, $totalEvent) ?></div>
        </div>
    </a>

    <a class="dash-stat-card" href="laporan.php">
        <div class="dash-stat-icon"><i class="bi bi-graph-up-arrow"></i></div>
        <div>
            <div class="dash-stat-label">Aktivasi Bulan ini</div>
            <div class="dash-stat-val"><?= (int)$aktivasiBulanIni ?></div>
            <div class="dash-stat-trend trend-up">&uarr; + 18%</div>
        </div>
    </a>

    <a class="dash-stat-card" href="kelola_member.php?view=approvals">
        <div class="dash-stat-icon"><i class="bi bi-hourglass-split"></i></div>
        <div>
            <div class="dash-stat-label">Pengajuan Baru</div>
            <div class="dash-stat-val"><?= (int)$pengajuanBaru ?></div>
            <div class="dash-stat-trend trend-wait"><?= $pengajuanBaru > 0 ? 'Menunggu' : 'Selesai' ?></div>
        </div>
    </a>
</section>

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
                <span>150</span><span>100</span><span>50</span><span>0</span>
            </div>
            <div>
                <div class="chart-bars">
                    <?php foreach ($monthsLabels as $i => $mLabel):
                        $val = (int)$chartValues[$i];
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
            <p style="font-size:13px;color:var(--muted);">Belum ada event terdekat untuk <?= h($club['nama_club']) ?>.</p>
        <?php else: ?>
            <div class="nearest-event-list">
                <?php foreach ($upcomingEvents as $ev):
                    $thumb = admin_asset_url($ev['gambar'] ?? '') ?: admin_asset_url($ev['club_gambar'] ?? '') ?: admin_asset_url($ev['club_bendera'] ?? '');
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
                                <span><i class="bi bi-geo-alt"></i> <?= h($ev['lokasi'] ?: $club['lokasi']) ?></span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php render_ketua_layout_end(); ?>
