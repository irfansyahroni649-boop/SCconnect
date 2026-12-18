<?php
require_once __DIR__ . '/common.php';
require_once dirname(__DIR__) . '/config/review_helper.php';

$idOrSlug = $_GET['id'] ?? ($_GET['club'] ?? 'satu-layar');
$club = get_club_by_id_or_slug($idOrSlug);

if (!$club) {
    header('Location: explore_club.php');
    exit;
}

$user = get_logged_user();
$userId = (int)($user['id_user'] ?? 1);
$slug = $club['slug'];
$title = 'Detail ' . $club['name'];

// Cek status keanggotaan mahasiswa saat ini di club ini
$memberStatus = null;
if ($userId) {
    $stmtMem = $conn->prepare("SELECT status FROM club_members WHERE id_user = ? AND id_club = ? ORDER BY id_member DESC LIMIT 1");
    $stmtMem->execute([$userId, $club['id_club']]);
    $memberStatus = $stmtMem->fetchColumn();
}

$savedIds = get_saved_club_ids($userId);
$isSaved = in_array((int)$club['id_club'], $savedIds, true);

// Sinkronkan periode review 4 bulan & reset otomatis setiap 4 bulan ke 0
$reviewPeriod = sync_review_period_cycle($conn);
$currentPeriodKey = $reviewPeriod['key'];

// Cek apakah user sudah memberi review untuk club ini pada periode 4 bulan berjalan
$userPeriodReview = null;
if ($userId) {
    $stmtChkRev = $conn->prepare("SELECT * FROM reviews WHERE id_user = ? AND id_club = ? AND review_period = ? LIMIT 1");
    $stmtChkRev->execute([$userId, $club['id_club'], $currentPeriodKey]);
    $userPeriodReview = $stmtChkRev->fetch() ?: null;
}

// Handle kirim review (maksimal 1x per user per 4 bulan per club)
$reviewSuccess = false;
$reviewError = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['kirim_review'])) {
    $rating = max(1, min(5, (int)($_POST['rating'] ?? 5)));
    $komentar = trim($_POST['komentar'] ?? '');

    if ($userPeriodReview) {
        $reviewError = 'Kamu sudah memberikan penilaian untuk club ini pada periode ' . $reviewPeriod['label'] . '. Penilaian baru dapat dikirim setelah reset pada ' . $reviewPeriod['next_reset_label'] . '.';
    } elseif ($userId && $komentar !== '') {
        try {
            $stmtRevIns = $conn->prepare("
                INSERT INTO reviews (id_user, id_club, rating, komentar, review_period, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            $stmtRevIns->execute([$userId, $club['id_club'], $rating, $komentar, $currentPeriodKey]);
            $reviewSuccess = true;

            $stmtChkRev->execute([$userId, $club['id_club'], $currentPeriodKey]);
            $userPeriodReview = $stmtChkRev->fetch() ?: null;
        } catch (PDOException $e) {
            $reviewError = 'Gagal menyimpan review.';
        }
    }
}

// Ambil event terkait club ini dari database
try {
    $stmtEv = $conn->prepare("SELECT * FROM events WHERE id_club = ? ORDER BY tanggal ASC");
    $stmtEv->execute([$club['id_club']]);
    $events = $stmtEv->fetchAll();
} catch (PDOException $e) {
    $events = [];
}

// Ambil review periode 4 bulan berjalan (reset ke 0 setiap ganti periode)
try {
    $stmtRev = $conn->prepare("
        SELECT r.*, u.nama, u.foto
        FROM reviews r
        JOIN users u ON r.id_user = u.id_user
        WHERE r.id_club = ? AND r.review_period = ?
        ORDER BY r.created_at DESC
    ");
    $stmtRev->execute([$club['id_club'], $currentPeriodKey]);
    $reviews = $stmtRev->fetchAll();
} catch (PDOException $e) {
    $reviews = [];
}

$avgRating = 0;
if (!empty($reviews)) {
    $sumRating = array_sum(array_map(fn($r) => (int)$r['rating'], $reviews));
    $avgRating = round($sumRating / count($reviews), 1);
}

$logoImg = $club['logo'] ?: ($club['flag'] ?: club_image($club['image']));
$logoMeta = $logoImg ? get_club_image_style($logoImg) : null;
$fallbackBg = get_club_fallback_theme($club['category']);

$galleryData = get_club_gallery($club);
$mainGallery = $galleryData['main'];
$galleryItems = $galleryData['items'];

// Kumpulkan daftar foto KHUSUS kegiatan UKM ini saja (sinkron 1:1 antara klik & tampilan frame)
$clubViewerPhotos = [];
$slotToViewerIdx = [];

if (!empty($mainGallery['src'])) {
    $slotToViewerIdx['main'] = count($clubViewerPhotos);
    $clubViewerPhotos[] = [
        'src'   => $mainGallery['src'],
        'tag'   => $mainGallery['tag'],
        'title' => $mainGallery['title'],
        'desc'  => $mainGallery['desc'],
        'bg'    => '#14141b',
        'fit'   => 'contain',
        'clip'  => 'none'
    ];
}

foreach ($galleryItems as $item) {
    if (!empty($item['src'])) {
        $slotToViewerIdx['slot_' . $item['slot']] = count($clubViewerPhotos);
        $clubViewerPhotos[] = [
            'src'   => $item['src'],
            'tag'   => $item['tag'],
            'title' => $item['title'],
            'desc'  => $item['desc'],
            'bg'    => '#14141b',
            'fit'   => 'contain',
            'clip'  => 'none'
        ];
    }
}

$uploadedGalleryItems = array_values(array_filter(array_merge([$mainGallery], $galleryItems), fn($item) => !empty($item['src'])));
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
.badge-joined { padding: 12px 24px; border-radius: 25px; font-weight: 700; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; }
.badge-joined.approved { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
.badge-joined.pending { background: #fef3c7; color: #b45309; border: 1px solid #fde68a; }
.review-card { background: #fcfcfd; border: 1px solid var(--border); border-radius: 12px; padding: 16px; margin-bottom: 12px; }
.star-rating { color: #f59e0b; font-size: 14px; margin-bottom: 4px; }

.gallery-item.is-clickable { cursor: pointer; transition: .2s; }
.gallery-item.is-clickable:hover { border-color: var(--primary); box-shadow: 0 6px 16px rgba(143,11,39,.12); }
.gallery-badge { position: absolute; left: 10px; bottom: 10px; background: rgba(20, 20, 28, .78); color: #fff; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 999px; backdrop-filter: blur(4px); pointer-events: none; }

.gallery-grid-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 14px; margin-top: 14px; }
.activity-photo-card { border: 1px solid var(--border); border-radius: 14px; overflow: hidden; background: var(--surface); cursor: pointer; transition: .2s; display: flex; flex-direction: column; }
.activity-photo-card:hover { transform: translateY(-3px); border-color: #d9aab5; box-shadow: 0 8px 20px rgba(0,0,0,.06); }
.activity-photo-thumb { position: relative; height: 170px; width: 100%; background: #f3f3f6; overflow: hidden; }
.activity-photo-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.activity-tag-pill { position: absolute; top: 10px; left: 10px; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 999px; color: #fff; background: var(--primary); }
.activity-tag-pill.turnamen { background: #b45309; }
.activity-photo-meta { padding: 12px 14px; }
.activity-photo-meta strong { display: block; font-size: 14px; margin-bottom: 4px; }
.activity-photo-meta small { font-size: 12px; color: var(--muted); line-height: 1.45; display: block; }
.gal-filters { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px; }
.gal-filter { border: 1px solid var(--border); background: var(--surface); color: var(--text); border-radius: 999px; padding: 6px 15px; font-size: 12px; font-weight: 700; }
.gal-filter.active { background: var(--primary); border-color: var(--primary); color: #fff; }
.gal-empty-box { padding: 28px 20px; border: 1.5px dashed var(--border); border-radius: 14px; text-align: center; color: var(--muted); font-size: 13px; margin-top: 14px; }

/* Frame Tunggal UKM dengan ukuran konsisten dan tetap */
.lightbox { position: fixed; inset: 0; z-index: 200; background: rgba(12, 12, 18, .86); display: none; align-items: center; justify-content: center; padding: 20px; backdrop-filter: blur(4px); }
.lightbox.open { display: flex; }
.lightbox-box { position: relative; width: min(760px, 94vw); background: var(--surface); border-radius: 18px; overflow: hidden; box-shadow: 0 24px 60px rgba(0,0,0,.45); }
.lightbox-img-wrap { width: 100%; height: 430px; background: #14141b; display: flex; align-items: center; justify-content: center; overflow: hidden; position: relative; }
.lightbox-img-wrap img { width: 100%; height: 100%; object-fit: contain; display: block; }
.lightbox-nav { position: absolute; top: 50%; transform: translateY(-50%); width: 42px; height: 42px; border-radius: 50%; border: 0; background: rgba(255,255,255,.92); color: #1e2028; font-size: 20px; display: grid; place-items: center; z-index: 4; }
.lightbox-nav:hover { background: var(--primary); color: #fff; }
.lightbox-nav[hidden] { display: none !important; }
.lightbox-prev { left: 14px; }
.lightbox-next { right: 14px; }
.lightbox-close { position: absolute; top: 12px; right: 12px; z-index: 5; width: 38px; height: 38px; border-radius: 50%; border: 0; background: rgba(0,0,0,.65); color: #fff; font-size: 18px; display: grid; place-items: center; }
.lightbox-close:hover { background: var(--primary); }
.lightbox-caption { padding: 16px 20px; display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap; border-top: 1px solid var(--border); }
.lightbox-caption h3 { margin: 0 0 4px; font-size: 17px; font-weight: 800; }
.lightbox-caption p { margin: 0; font-size: 13px; color: var(--muted); }
@media(max-width:650px){ .lightbox-img-wrap { height: 260px; } }
body.dark .review-card { background: #262630; }
</style>
</head>
<body>
<?php render_header('Explore Club'); ?>
<main class="main">
    <div class="content-inner">
        <a class="back-link" href="explore_club.php">
            <i class="bi bi-arrow-left"></i> Kembali ke Explore Club
        </a>

        <!-- Galeri Foto Kegiatan Khusus UKM Ini (5 Kotak Seperti Desain Awal) -->
        <div class="gallery" id="secGaleri">
            <?php if (!empty($mainGallery['src']) && isset($slotToViewerIdx['main'])): ?>
                <div class="gallery-item gallery-main is-clickable"
                     onclick="openClubFrame(<?= (int)$slotToViewerIdx['main'] ?>)"
                     title="Klik untuk melihat <?= h($mainGallery['title']) ?>">
                    <img src="<?= h($mainGallery['src']) ?>" alt="<?= h($mainGallery['title']) ?>">
                    <span class="gallery-badge"><i class="bi bi-camera-fill"></i> <?= h($mainGallery['tag']) ?></span>
                </div>
            <?php else: ?>
                <div class="gallery-item gallery-main">
                    <div class="gallery-placeholder">
                        <i class="bi bi-camera-fill" style="color:var(--primary);opacity:.68;"></i>
                        <small>Foto Utama <?= h($club['name']) ?> (Diunggah oleh Admin Club)</small>
                    </div>
                </div>
            <?php endif; ?>

            <?php foreach ($galleryItems as $item):
                $key = 'slot_' . $item['slot'];
                $hasImg = !empty($item['src']) && isset($slotToViewerIdx[$key]);
            ?>
                <?php if ($hasImg): ?>
                    <div class="gallery-item is-clickable" onclick="openClubFrame(<?= (int)$slotToViewerIdx[$key] ?>)" title="Klik untuk melihat <?= h($item['title']) ?>">
                        <img src="<?= h($item['src']) ?>" alt="<?= h($item['title']) ?>" loading="lazy">
                        <span class="gallery-badge"><?= h($item['tag']) ?></span>
                    </div>
                <?php else: ?>
                    <div class="gallery-item">
                        <div class="gallery-placeholder">
                            <i class="bi bi-image"></i>
                            <small><?= h($item['tag']) ?> &bull; Belum diunggah Admin</small>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <!-- Detail Top Header -->
        <div class="detail-top">
            <div class="club-logo" style="background: <?= h($logoMeta ? $logoMeta['bg'] : $fallbackBg) ?>;">
                <?php if ($logoImg): ?>
                    <img src="<?= h($logoImg) ?>"
                         alt="Logo <?= h($club['name']) ?>"
                         style="object-fit: <?= $logoMeta['fit'] ?>; object-position: <?= $logoMeta['pos'] ?>; padding: <?= $logoMeta['is_emblem'] ? '8px' : '0px' ?>; clip-path: <?= $logoMeta['clip'] ?>;">
                <?php else: ?>
                    <i class="bi <?= h($club['icon']) ?>"></i>
                <?php endif; ?>
            </div>
            <div class="club-heading">
                <h1><?= h($club['name']) ?></h1>
                <p><?= h($club['category']) ?> · <?= h($club['members']) ?></p>
            </div>

            <!-- Tombol Aksi / Status Keanggotaan -->
            <div class="detail-actions-wrap">
                <a class="btn-bookmark-detail <?= $isSaved ? 'saved' : '' ?>"
                   href="club_action.php?action=toggle_save&id_club=<?= (int)$club['id_club'] ?>&redirect=<?= urlencode('detail_club.php?id=' . (int)$club['id_club'] . '&club=' . $slug) ?>">
                    <i class="bi <?= $isSaved ? 'bi-bookmark-fill' : 'bi-bookmark' ?>"></i>
                    <?= $isSaved ? 'Tersimpan' : 'Simpan Club' ?>
                </a>

                <?php if ($memberStatus === 'Approved'): ?>
                    <div class="badge-joined approved">
                        <i class="bi bi-check-circle-fill"></i> Anggota Aktif
                    </div>
                <?php elseif ($memberStatus === 'Pending'): ?>
                    <div class="badge-joined pending">
                        <i class="bi bi-hourglass-split"></i> Menunggu Persetujuan
                    </div>
                <?php else: ?>
                    <a class="detail-action" href="pendaftaran_club.php?id=<?= (int)$club['id_club'] ?>&club=<?= h($slug) ?>">
                        Daftar Sekarang <i class="bi bi-arrow-right"></i>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Detail Tabs -->
        <nav class="detail-tabs" id="detailTabs">
            <a class="active" href="#secTentang" data-tab="tentang">Tentang</a>
            <a href="#secJadwal" data-tab="jadwal">Jadwal (<?= count($events) ?>)</a>
            <a href="#secGaleriAktivitas" data-tab="galeri">Galeri (<?= count($uploadedGalleryItems) ?>)</a>
            <a href="#secReview" data-tab="review">Review (<?= count($reviews) ?>)</a>
        </nav>

        <!-- Tab 1: Tentang & Jadwal -->
        <div class="detail-columns" id="secTentang">
            <section class="panel" id="tentang">
                <h2>Tentang club</h2>
                <p><?= h($club['description']) ?></p>
                <div class="tag-list">
                    <?php foreach ($club['tags'] as $tag): ?>
                        <span class="tag"><?= h($tag) ?></span>
                    <?php endforeach; ?>
                </div>
            </section>

            <aside class="panel" id="jadwal">
                <h2>Jadwal & Informasi</h2>
                <div class="schedule-line"><i class="bi bi-person-badge"></i>Ketua Club: <strong><?= h($club['leader']) ?></strong></div>
                <div class="schedule-line"><i class="bi bi-calendar3"></i><?= h($club['days']) ?></div>
                <div class="schedule-line"><i class="bi bi-clock-history"></i><?= h($club['time']) ?></div>
                <div class="schedule-line"><i class="bi bi-geo-alt"></i><u><?= h($club['location']) ?></u></div>

                <div class="club-stats">
                    <div>
                        <i class="bi bi-people"></i>
                        <span><b>Anggota</b><small><?= h($club['members']) ?></small></span>
                    </div>
                    <div>
                        <i class="bi bi-calendar3"></i>
                        <span><b>Didirikan</b><small><?= h($club['founded']) ?></small></span>
                    </div>
                </div>
            </aside>
        </div>

        <!-- Tab 2: Galeri Aktivitas Latihan & Turnamen Khusus UKM Ini -->
        <div class="panel" id="secGaleriAktivitas" style="margin-top: 20px;">
            <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                <div>
                    <h2 style="margin:0 0 4px;">Galeri Aktivitas <?= h($club['name']) ?></h2>
                    <p style="font-size:13px; color:var(--muted); margin:0;">Foto khusus kegiatan latihan & turnamen milik <?= h($club['name']) ?>. Tekan gambar untuk membuka satu frame penuh.</p>
                </div>
                <?php if (!empty($uploadedGalleryItems)): ?>
                    <div class="gal-filters" id="galFilters">
                        <button type="button" class="gal-filter active" data-gal="all">Semua</button>
                        <button type="button" class="gal-filter" data-gal="Latihan">Aktivitas Latihan</button>
                        <button type="button" class="gal-filter" data-gal="Turnamen">Turnamen</button>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (empty($uploadedGalleryItems)): ?>
                <div class="gal-empty-box">
                    <i class="bi bi-images" style="font-size:28px; display:block; margin-bottom:8px; color:var(--primary);"></i>
                    Belum ada foto galeri aktivitas untuk <strong><?= h($club['name']) ?></strong>.<br>
                    Foto galeri diunggah oleh Pengurus melalui menu <a href="../ADMIN/kelola_club.php#galeriClubSection" style="color:var(--primary); font-weight:700;">Kelola Club (Admin Ketua)</a>.
                </div>
            <?php else: ?>
                <div class="gallery-grid-cards" id="galleryCardsGrid">
                    <?php foreach ($uploadedGalleryItems as $item):
                        $viewerIdx = ($item['slot'] === 'main') ? ($slotToViewerIdx['main'] ?? 0) : ($slotToViewerIdx['slot_' . $item['slot']] ?? 0);
                    ?>
                        <div class="activity-photo-card" data-tag="<?= h($item['tag']) ?>" onclick="openClubFrame(<?= (int)$viewerIdx ?>)">
                            <div class="activity-photo-thumb">
                                <img src="<?= h($item['src']) ?>" alt="<?= h($item['title']) ?>" loading="lazy">
                                <span class="activity-tag-pill <?= strtolower($item['tag']) ?>"><?= h($item['tag']) ?></span>
                            </div>
                            <div class="activity-photo-meta">
                                <strong><?= h($item['title']) ?></strong>
                                <small><?= h($item['desc']) ?></small>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Tab 3: Kegiatan & Event Club -->
        <div class="panel" id="secJadwal" style="margin-top: 20px;">
            <h2>Agenda Kegiatan Mendatang</h2>
            <?php if (empty($events)): ?>
                <p style="color:var(--muted); font-size:14px;">Belum ada jadwal kegiatan baru untuk club ini.</p>
            <?php else: ?>
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:16px; margin-top:14px;">
                    <?php foreach ($events as $ev): ?>
                        <div style="background:#f9fafb; border:1px solid var(--border); border-radius:12px; padding:16px;">
                            <strong style="font-size:15px; display:block; margin-bottom:6px;"><?= h($ev['nama_event']) ?></strong>
                            <p style="font-size:13px; color:var(--muted); margin:0 0 10px;"><?= h($ev['deskripsi'] ?? '') ?></p>
                            <div style="font-size:12px; color:#555; display:flex; flex-direction:column; gap:4px;">
                                <span><i class="bi bi-calendar-event"></i> <?= h($ev['tanggal']) ?> · <?= h($ev['waktu']) ?> WIB</span>
                                <span><i class="bi bi-geo-alt-fill"></i> <?= h($ev['lokasi'] ?? $club['location']) ?></span>
                            </div>
                            <div style="margin-top:12px;">
                                <a href="jadwal.php" class="secondary-btn" style="padding:6px 14px; font-size:12px;">
                                    Lihat di Jadwal Lengkap &rarr;
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Tab 4: Review Mahasiswa -->
        <div class="panel" id="secReview" style="margin-top: 20px;">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
                <div>
                    <h2 style="margin:0 0 4px;">Review &amp; Penilaian Anggota</h2>
                    <p style="margin:0;font-size:12.5px;color:var(--muted);">
                        Periode <strong><?= h($reviewPeriod['label']) ?></strong> &bull; Maksimal 1 penilaian per user setiap 4 bulan &bull; Reset ke 0 pada <strong><?= h($reviewPeriod['next_reset_label']) ?></strong>
                    </p>
                </div>
                <div style="background:var(--soft);border:1px solid #f4c7d1;color:var(--primary);padding:8px 14px;border-radius:12px;font-size:13px;font-weight:800;">
                    ⭐ <?= count($reviews) > 0 ? number_format($avgRating, 1) : '0.0' ?> / 5 &bull; <?= count($reviews) ?> Ulasan
                </div>
            </div>

            <?php if ($reviewSuccess): ?>
                <div style="background:#ecfdf5; color:#065f46; padding:10px 16px; border-radius:8px; margin-bottom:14px; font-size:13px;">
                    <i class="bi bi-check-circle-fill"></i> Terima kasih! Penilaian Anda untuk periode <?= h($reviewPeriod['label']) ?> berhasil dikirim.
                </div>
            <?php endif; ?>
            <?php if ($reviewError !== ''): ?>
                <div style="background:#fee2e2; color:#991b1b; padding:10px 16px; border-radius:8px; margin-bottom:14px; font-size:13px;">
                    <i class="bi bi-exclamation-triangle-fill"></i> <?= h($reviewError) ?>
                </div>
            <?php endif; ?>

            <?php if ($userId && $userPeriodReview): ?>
                <div style="background:#f8f9fc; border:1px solid var(--border); border-left:4px solid var(--primary); padding:14px 16px; border-radius:12px; margin-bottom:18px; font-size:13px;">
                    <strong style="display:block;margin-bottom:4px;color:var(--primary);">
                        <i class="bi bi-check-circle-fill"></i> Kamu sudah memberikan penilaian pada periode <?= h($reviewPeriod['label']) ?>
                    </strong>
                    <span style="color:var(--muted);">
                        Setiap anggota dapat memberikan 1 penilaian per 4 bulan. Penilaian akan di-reset kembali dari 0 pada <strong><?= h($reviewPeriod['next_reset_label']) ?></strong>.
                    </span>
                </div>
            <?php elseif ($userId): ?>
                <form method="POST" action="detail_club.php?id=<?= (int)$club['id_club'] ?>&club=<?= h($slug) ?>#secReview" style="background:#f8f8fa; padding:16px; border-radius:12px; margin-bottom:20px;">
                    <strong style="font-size:14px; display:block; margin-bottom:8px;">Tulis Penilaian untuk <?= h($club['name']) ?> (Periode <?= h($reviewPeriod['label']) ?>)</strong>
                    <div style="display:flex; gap:14px; align-items:center; margin-bottom:10px;">
                        <label style="font-size:13px; font-weight:700;">Rating:</label>
                        <select name="rating" style="padding:6px 12px; border-radius:8px; border:1px solid #ccc; font-weight:700;">
                            <option value="5">⭐⭐⭐⭐⭐ (5 / 5)</option>
                            <option value="4">⭐⭐⭐⭐ (4 / 5)</option>
                            <option value="3">⭐⭐⭐ (3 / 5)</option>
                            <option value="2">⭐⭐ (2 / 5)</option>
                            <option value="1">⭐ (1 / 5)</option>
                        </select>
                    </div>
                    <textarea name="komentar" rows="3" placeholder="Bagikan pengalamanmu beraktivitas di club ini (1x penilaian per 4 bulan)..." required style="width:100%; border:1px solid #ccc; border-radius:8px; padding:10px; font-size:13px; font-family:inherit;"></textarea>
                    <button type="submit" name="kirim_review" class="primary-btn" style="margin-top:10px; min-width:140px; padding:10px 20px; font-size:13px;">
                        Kirim Penilaian
                    </button>
                </form>
            <?php endif; ?>

            <?php if (empty($reviews)): ?>
                <p style="color:var(--muted); font-size:13px;">Belum ada penilaian pada periode <?= h($reviewPeriod['label']) ?> (0 ulasan). Jadilah yang pertama memberikan penilaian!</p>
            <?php else: ?>
                <div>
                    <?php foreach ($reviews as $rev): ?>
                        <div class="review-card">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                                <strong><?= h($rev['nama']) ?></strong>
                                <small style="color:#888;"><?= date('d M Y', strtotime($rev['created_at'])) ?></small>
                            </div>
                            <div class="star-rating">
                                <?= str_repeat('⭐', (int)$rev['rating']) ?>
                            </div>
                            <p style="margin:0; font-size:13px; color:#555; line-height:1.6;"><?= h($rev['komentar']) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<!-- Frame Tunggal Khusus Gambar UKM Ini (ukuran seragam & konsisten) -->
<div class="lightbox" id="galleryLightbox" role="dialog" aria-modal="true" aria-label="Frame Foto <?= h($club['name']) ?>">
    <div class="lightbox-box">
        <button type="button" class="lightbox-close" id="lightboxClose" aria-label="Tutup frame"><i class="bi bi-x-lg"></i></button>
        <div class="lightbox-img-wrap" id="lightboxImgWrap">
            <button type="button" class="lightbox-nav lightbox-prev" id="lightboxPrev" aria-label="Foto sebelumnya"><i class="bi bi-chevron-left"></i></button>
            <img id="lightboxImg" src="" alt="">
            <button type="button" class="lightbox-nav lightbox-next" id="lightboxNext" aria-label="Foto berikutnya"><i class="bi bi-chevron-right"></i></button>
        </div>
        <div class="lightbox-caption">
            <div>
                <h3 id="lightboxTitle"></h3>
                <p id="lightboxDesc"></p>
            </div>
            <span id="lightboxBadge" class="activity-tag-pill" style="position:static;"></span>
        </div>
    </div>
</div>

<script>
const clubViewerPhotos = <?= json_encode($clubViewerPhotos) ?>;
let currentPhotoIdx = 0;

function renderClubFrame() {
    const item = clubViewerPhotos[currentPhotoIdx];
    if (!item) return;
    const wrap = document.getElementById('lightboxImgWrap');
    const img = document.getElementById('lightboxImg');
    if (wrap) wrap.style.background = item.bg || '#14141b';
    img.src = item.src;
    img.alt = item.title;
    img.style.objectFit = item.fit || 'contain';
    img.style.clipPath = item.clip || 'none';
    img.style.padding = (item.fit === 'contain' && item.bg && item.bg !== '#14141b') ? '16px' : '0px';
    document.getElementById('lightboxTitle').textContent = item.title;
    document.getElementById('lightboxDesc').textContent = item.desc;
    const badge = document.getElementById('lightboxBadge');
    badge.textContent = item.tag;
    badge.className = 'activity-tag-pill ' + (item.tag.toLowerCase().includes('turnamen') ? 'turnamen' : '');

    const hasMultiple = clubViewerPhotos.length > 1;
    document.getElementById('lightboxPrev').hidden = !hasMultiple;
    document.getElementById('lightboxNext').hidden = !hasMultiple;
}

function openClubFrame(idx) {
    if (!clubViewerPhotos.length || idx < 0 || idx >= clubViewerPhotos.length) return;
    currentPhotoIdx = idx;
    renderClubFrame();
    document.getElementById('galleryLightbox').classList.add('open');
}

function closeClubFrame() {
    document.getElementById('galleryLightbox').classList.remove('open');
}

document.getElementById('lightboxClose')?.addEventListener('click', closeClubFrame);
document.getElementById('lightboxPrev')?.addEventListener('click', () => {
    if (clubViewerPhotos.length <= 1) return;
    currentPhotoIdx = (currentPhotoIdx - 1 + clubViewerPhotos.length) % clubViewerPhotos.length;
    renderClubFrame();
});
document.getElementById('lightboxNext')?.addEventListener('click', () => {
    if (clubViewerPhotos.length <= 1) return;
    currentPhotoIdx = (currentPhotoIdx + 1) % clubViewerPhotos.length;
    renderClubFrame();
});
document.getElementById('galleryLightbox')?.addEventListener('click', (e) => {
    if (e.target.id === 'galleryLightbox') closeClubFrame();
});
document.addEventListener('keydown', (e) => {
    const lb = document.getElementById('galleryLightbox');
    if (!lb?.classList.contains('open')) return;
    if (e.key === 'Escape') closeClubFrame();
    if (e.key === 'ArrowLeft') document.getElementById('lightboxPrev')?.click();
    if (e.key === 'ArrowRight') document.getElementById('lightboxNext')?.click();
});

document.querySelectorAll('#detailTabs a').forEach(link => {
    link.addEventListener('click', () => {
        document.querySelectorAll('#detailTabs a').forEach(a => a.classList.remove('active'));
        link.classList.add('active');
    });
});

document.querySelectorAll('.gal-filter').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.gal-filter').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        const filter = btn.dataset.gal;
        document.querySelectorAll('.activity-photo-card').forEach(card => {
            const ok = filter === 'all' || card.dataset.tag === filter;
            card.style.display = ok ? 'flex' : 'none';
        });
    });
});
</script>
</body>
</html>
