<?php
require_once __DIR__ . '/common_admin.php';
require_once dirname(__DIR__) . '/config/review_helper.php';

$ctx = require_ketua_auth();
$admin = $ctx['admin'];
$club = $ctx['club'];
$myClubId = (int)$ctx['id_club'];
$reviewPeriod = sync_review_period_cycle($conn);

$tab = $_GET['tab'] ?? 'ringkasan'; // ringkasan | event | anggota | aktivitas

// Data ringkasan khusus $myClubId
$stApp = $conn->prepare("SELECT COUNT(*) FROM club_members WHERE id_club = ? AND status = 'Approved'");
$stApp->execute([$myClubId]);
$appCount = (int)$stApp->fetchColumn();
$totalAnggota = (int)($club['jumlah_anggota_base'] ?? 0) + $appCount;

$stEv = $conn->prepare("SELECT * FROM events WHERE id_club = ? ORDER BY tanggal DESC");
$stEv->execute([$myClubId]);
$clubEvents = $stEv->fetchAll();
$totalEvent = count($clubEvents);

$stAtt = $conn->prepare("SELECT COUNT(*) FROM attendance_records WHERE id_club = ? AND status_kehadiran = 'Hadir'");
$stAtt->execute([$myClubId]);
$totalHadir = (int)$stAtt->fetchColumn();

$stRsvp = $conn->prepare("SELECT COUNT(*) FROM event_registrations er JOIN events e ON er.id_event = e.id_event WHERE e.id_club = ?");
$stRsvp->execute([$myClubId]);
$totalRsvp = (int)$stRsvp->fetchColumn();

$totalAktivitas = $totalHadir + $totalRsvp + ($totalAnggota * 3) + ($totalEvent * 12);

$stMembers = $conn->prepare("
    SELECT cm.*, u.nama, u.nim, COALESCE(cm.prodi, u.prodi) AS prodi_val
    FROM club_members cm
    JOIN users u ON cm.id_user = u.id_user
    WHERE cm.id_club = ?
    ORDER BY cm.id_member DESC
");
$stMembers->execute([$myClubId]);
$clubMembers = $stMembers->fetchAll();

$stAttSessions = $conn->prepare("
    SELECT s.*,
           (SELECT COUNT(*) FROM attendance_records r WHERE r.id_session = s.id_session AND r.status_kehadiran = 'Hadir') AS hadir_cnt
    FROM attendance_sessions s
    WHERE s.id_club = ?
    ORDER BY s.tanggal DESC
");
$stAttSessions->execute([$myClubId]);
$attSessions = $stAttSessions->fetchAll();

$stClubReviews = $conn->prepare("
    SELECT r.*, u.nama AS nama_user
    FROM reviews r
    JOIN users u ON r.id_user = u.id_user
    WHERE r.id_club = ? AND r.review_period = ?
    ORDER BY r.created_at DESC
");
$stClubReviews->execute([$myClubId, $reviewPeriod['key']]);
$clubReviews = $stClubReviews->fetchAll();
$avgClubRating = !empty($clubReviews) ? round(array_sum(array_map(fn($r) => (int)$r['rating'], $clubReviews)) / count($clubReviews), 1) : 0;

$monthsLabels = ['Des', 'Jan', 'Feb', 'Mar', 'Apr'];
$chartVals = [78, 56, 88, 64, min(145, 95 + ($totalEvent * 4) + $appCount)];

render_ketua_layout_start('laporan', $ctx, [
    'title' => 'Laporan & Statistik',
    'search_placeholder' => 'Name Member',
    'search_action' => 'kelola_member.php'
]);
?>
<style>
.lap-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap; margin-bottom: 18px; }
.lap-head h1 { margin: 0 0 4px; font-size: 25px; font-weight: 800; letter-spacing: -.4px; }
.lap-head p { margin: 0; font-size: 13.5px; color: var(--muted); }
.lap-actions { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
.lap-date-pill {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    padding: 8px 14px;
    border: 1px solid #d5d7e0;
    border-radius: 10px;
    background: var(--surface);
    font-size: 13px;
    font-weight: 600;
}
.lap-tabs { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px; }

.lap-grid { display: grid; grid-template-columns: 1.55fr 1fr; gap: 20px; align-items: stretch; }
.lap-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 20px 22px;
    box-shadow: 0 6px 22px rgba(143, 11, 39, .045);
}
.lap-card h2 { margin: 0 0 14px; font-size: 18px; font-weight: 800; }

.lap-legend { display: flex; justify-content: center; gap: 24px; font-size: 12px; margin-bottom: 14px; }
.lap-legend span { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; }
.lap-dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; }

.lap-chart-box { display: grid; grid-template-columns: 36px 1fr; gap: 12px; align-items: end; }
.lap-yaxis { height: 185px; display: flex; flex-direction: column; justify-content: space-between; align-items: flex-end; font-size: 13px; padding-bottom: 24px; }
.lap-bars {
    height: 160px;
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 18px;
    align-items: end;
    padding: 0 14px;
}
.lap-col { height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; }
.lap-bar { width: 100%; max-width: 56px; background: linear-gradient(180deg, #b82948 0%, #f3a4b5 100%); border-radius: 8px 8px 0 0; transition: .2s; }
.lap-bar:hover { background: linear-gradient(180deg, #8f0b27 0%, #d44d6b 100%); }
.lap-xaxis { display: grid; grid-template-columns: repeat(5, 1fr); gap: 18px; padding: 10px 14px 0; text-align: center; font-size: 12.5px; font-weight: 600; }

.ringkasan-rows { display: flex; flex-direction: column; gap: 18px; margin-top: 10px; }
.ringkasan-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.ringkasan-left { display: flex; align-items: center; gap: 14px; }
.ringkasan-icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    background: var(--primary-soft);
    color: var(--primary);
    display: grid;
    place-items: center;
    font-size: 21px;
    flex: none;
}
.ringkasan-left small { display: block; font-size: 13px; font-weight: 700; color: var(--text); }
.ringkasan-left strong { font-size: 18px; font-weight: 800; }
.ringkasan-trend { color: #16a34a; font-size: 12.5px; font-weight: 700; white-space: nowrap; }

.lap-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.lap-table th, .lap-table td { padding: 11px 14px; border-bottom: 1px solid var(--border); text-align: left; }
.lap-table th { font-size: 12px; color: var(--muted); font-weight: 700; background: #f8f8fb; }

@media (max-width: 980px) { .lap-grid { grid-template-columns: 1fr; } }
</style>

<div class="lap-head">
    <div>
        <h1>Laporan &amp; Statistik</h1>
        <p>Pantau perkembangan club <?= h($club['nama_club']) ?> melalui laporan dan statistik.</p>
    </div>
    <div class="lap-actions no-print">
        <span class="lap-date-pill">
            <span>1/12/2026 - 31/12/2026</span>
            <i class="bi bi-calendar3" style="color:var(--primary);"></i>
        </span>
        <button type="button" class="kt-btn kt-btn-primary" onclick="window.print()">
            <i class="bi bi-download"></i> Export PDF
        </button>
    </div>
</div>

<div class="lap-tabs no-print">
    <a class="kt-pill-tab <?= $tab === 'ringkasan' ? 'active' : '' ?>" href="laporan.php?tab=ringkasan">Ringkasan</a>
    <a class="kt-pill-tab <?= $tab === 'event' ? 'active' : '' ?>" href="laporan.php?tab=event">Event</a>
    <a class="kt-pill-tab <?= $tab === 'anggota' ? 'active' : '' ?>" href="laporan.php?tab=anggota">Anggota</a>
    <a class="kt-pill-tab <?= $tab === 'aktivitas' ? 'active' : '' ?>" href="laporan.php?tab=aktivitas">Aktivitas</a>
</div>

<?php if ($tab === 'ringkasan'): ?>
<div class="lap-grid">
    <section class="lap-card">
        <h2>Grafik Aktivitas Club</h2>
        <div class="lap-legend">
            <span><i class="lap-dot" style="background:var(--pink-bar);"></i> Anggota Baru</span>
            <span><i class="lap-dot" style="background:#fce7f3;"></i> Event</span>
        </div>
        <div class="lap-chart-box">
            <div class="lap-yaxis">
                <span>150</span><span>100</span><span>50</span><span>0</span>
            </div>
            <div>
                <div class="lap-bars">
                    <?php foreach ($monthsLabels as $i => $ml):
                        $val = (int)$chartVals[$i];
                        $pct = max(10, min(100, round(($val / 150) * 100)));
                    ?>
                        <div class="lap-col">
                            <div class="lap-bar" style="height: <?= $pct ?>%;" title="<?= h($ml) ?>: <?= $val ?>"></div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="lap-xaxis">
                    <?php foreach ($monthsLabels as $ml): ?>
                        <span><?= h($ml) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </section>

    <section class="lap-card">
        <h2>Ringkasan Data</h2>
        <div class="ringkasan-rows">
            <div class="ringkasan-row">
                <div class="ringkasan-left">
                    <div class="ringkasan-icon"><i class="bi bi-people"></i></div>
                    <div>
                        <small>Total Anggota</small>
                        <strong><?= (int)$totalAnggota ?></strong>
                    </div>
                </div>
                <span class="ringkasan-trend">&uarr; + 12%</span>
            </div>

            <div class="ringkasan-row">
                <div class="ringkasan-left">
                    <div class="ringkasan-icon"><i class="bi bi-calendar2"></i></div>
                    <div>
                        <small>Total Event</small>
                        <strong><?= (int)$totalEvent ?></strong>
                    </div>
                </div>
                <span class="ringkasan-trend">&uarr; + <?= max(1, $totalEvent) ?>%</span>
            </div>

            <div class="ringkasan-row">
                <div class="ringkasan-left">
                    <div class="ringkasan-icon"><i class="bi bi-bar-chart-fill"></i></div>
                    <div>
                        <small>Total Aktivitas</small>
                        <strong><?= (int)$totalAktivitas ?></strong>
                    </div>
                </div>
                <span class="ringkasan-trend">&uarr; + 18%</span>
            </div>
        </div>
    </section>
</div>

<?php elseif ($tab === 'event'): ?>
<section class="lap-card">
    <h2>Laporan Event <?= h($club['nama_club']) ?> (<?= $totalEvent ?>)</h2>
    <div style="overflow-x:auto;">
        <table class="lap-table">
            <thead>
                <tr><th>No</th><th>Nama Kegiatan</th><th>Tanggal</th><th>Lokasi</th><th>Kategori</th></tr>
            </thead>
            <tbody>
                <?php foreach ($clubEvents as $i => $ev): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><strong><?= h($ev['nama_event']) ?></strong></td>
                        <td><?= h(format_indo_date($ev['tanggal'])) ?></td>
                        <td><?= h($ev['lokasi'] ?: '-') ?></td>
                        <td><span class="kt-badge kt-badge-blue"><?= h($ev['kategori_event'] ?: 'latihan') ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php elseif ($tab === 'anggota'): ?>
<section class="lap-card">
    <h2>Laporan Anggota <?= h($club['nama_club']) ?></h2>
    <div style="overflow-x:auto;">
        <table class="lap-table">
            <thead>
                <tr><th>No</th><th>Nama</th><th>NIM</th><th>Prodi</th><th>Status</th><th>Tanggal Daftar</th></tr>
            </thead>
            <tbody>
                <?php foreach ($clubMembers as $i => $m): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><strong><?= h($m['nama']) ?></strong></td>
                        <td><?= h($m['nim']) ?></td>
                        <td><?= h($m['prodi_val'] ?: '-') ?></td>
                        <td><span class="kt-badge <?= $m['status'] === 'Approved' ? 'kt-badge-green' : 'kt-badge-yellow' ?>"><?= h($m['status']) ?></span></td>
                        <td><?= h(format_slash_date($m['tanggal_gabung'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php else: ?>
<section class="lap-card">
    <h2>Laporan Sesi Absensi &amp; Aktivitas <?= h($club['nama_club']) ?></h2>
    <div style="overflow-x:auto;">
        <table class="lap-table">
            <thead>
                <tr><th>No</th><th>Sesi Pertemuan</th><th>Tanggal</th><th>Kode Absen</th><th>Total Hadir</th><th>Status</th></tr>
            </thead>
            <tbody>
                <?php if (empty($attSessions)): ?>
                    <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:20px;">Belum ada sesi absensi tercatat.</td></tr>
                <?php else: ?>
                    <?php foreach ($attSessions as $i => $as): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= h($as['judul_sesi']) ?></strong></td>
                            <td><?= h(format_indo_date($as['tanggal'])) ?></td>
                            <td><code><?= h($as['kode_absen']) ?></code></td>
                            <td><strong><?= (int)$as['hadir_cnt'] ?> hadir</strong></td>
                            <td><span class="kt-badge <?= $as['status'] === 'Dibuka' ? 'kt-badge-green' : 'kt-badge-red' ?>"><?= h($as['status']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="lap-card" style="margin-top:20px;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:12px;">
        <div>
            <h2 style="margin:0 0 3px;">Penilaian &amp; Review Anggota (<?= h($reviewPeriod['label']) ?>)</h2>
            <small style="color:var(--muted);">1 penilaian per user setiap 4 bulan &bull; Reset ke 0 pada <?= h($reviewPeriod['next_reset_label']) ?></small>
        </div>
        <span class="kt-badge kt-badge-yellow">⭐ <?= count($clubReviews) > 0 ? number_format($avgClubRating, 1) : '0.0' ?> / 5 (<?= count($clubReviews) ?> ulasan)</span>
    </div>
    <?php if (empty($clubReviews)): ?>
        <p style="font-size:13px;color:var(--muted);margin:0;">Belum ada ulasan anggota untuk periode ini (0 ulasan).</p>
    <?php else: ?>
        <div style="display:grid;gap:10px;">
            <?php foreach ($clubReviews as $cr): ?>
                <div style="padding:12px 14px;border:1px solid var(--border);border-radius:10px;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">
                        <strong style="font-size:13px;"><?= h($cr['nama_user']) ?></strong>
                        <span style="font-size:12px;color:#f59e0b;"><?= str_repeat('⭐', (int)$cr['rating']) ?></span>
                    </div>
                    <p style="margin:0 0 4px;font-size:12.5px;"><?= h($cr['komentar']) ?></p>
                    <small style="color:var(--muted);"><?= h(format_indo_date($cr['created_at'])) ?></small>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php render_ketua_layout_end(); ?>
