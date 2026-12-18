<?php
require_once __DIR__.'/common.php';

$user = get_user_profile();
$userId = (int)($user['id_user'] ?? 1);
$title = 'Profile';

// Ambil Club Tersimpan dari database untuk Tab 2
$savedGalleryCards = [];
try {
    $stSav = $conn->prepare("
        SELECT c.*, cat.nama_category as category
        FROM saved_clubs sc
        JOIN clubs c ON sc.id_club = c.id_club
        LEFT JOIN categories cat ON c.id_category = cat.id_category
        WHERE sc.id_user = ?
        ORDER BY sc.created_at DESC
    ");
    $stSav->execute([$userId]);
    foreach ($stSav->fetchAll() as $row) {
        $fc = format_club_data($row);
        $savedGalleryCards[] = [
            'id_club' => $fc['id_club'],
            'slug'    => $fc['slug'],
            'name'    => $fc['name'],
            'cat'     => $fc['category'],
            'img'     => club_image($fc['flag'] ?: $fc['image']),
            'icon'    => $fc['icon'],
        ];
    }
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
</head>
<body>
<?php render_header('Profile'); ?>
<main class="main">
    <div class="content-inner" style="max-width: 1050px;">
        <!-- Banner & Header -->
        <div class="profile-banner"></div>

        <div class="profile-header-card">
            <div class="profile-avatar-row">
                <div class="profile-avatar-wrap">
                    <?php $profileAvatarSrc = user_avatar_url($user['avatar']); ?>
                    <?php if ($profileAvatarSrc): ?>
                        <img class="profile-avatar-img" src="<?= h($profileAvatarSrc) ?>" alt="Foto <?= h($user['nama']) ?>">
                    <?php else: ?>
                        <div class="profile-avatar-img" style="display:grid;place-items:center;font-size:52px;color:#fff;background:#888;">
                            <i class="bi bi-person-fill"></i>
                        </div>
                    <?php endif; ?>
                    <a class="avatar-camera-btn" href="edit_profile.php?pick_photo=1#avatarBox" title="Ubah Foto Profil">
                        <i class="bi bi-camera-fill"></i>
                    </a>
                </div>
                <a class="btn-edit-profile" href="edit_profile.php">
                    <i class="bi bi-person-fill-gear"></i> Edit Profile
                </a>
            </div>

            <div class="profile-name-row">
                <h2><?= h($user['nama']) ?></h2>
                <span class="role-badge"><?= h($user['role']) ?></span>
            </div>
            <p class="profile-meta-line">
                NIM <?= h($user['nim']) ?> | <?= h($user['prodi']) ?> | <?= h($user['universitas'] ?? 'Horizon University') ?>
            </p>
        </div>

        <!-- 4 Stat Cards -->
        <div class="profile-stats-grid">
            <a class="profile-stat-card" href="club_saya.php" title="Lihat Club Saya">
                <strong><?= (int)($user['stats']['clubs'] ?? 0) ?></strong>
                <small>Club Saya</small>
            </a>
            <a class="profile-stat-card" href="absen.php" title="Lihat Riwayat Kehadiran">
                <strong><?= (int)($user['stats']['hadir'] ?? 0) ?></strong>
                <small>Kehadiran Absen</small>
            </a>
            <a class="profile-stat-card" href="jadwal.php" title="Lihat Event">
                <strong><?= (int)($user['stats']['events'] ?? 0) ?></strong>
                <small>Event Diikuti</small>
            </a>
            <a class="profile-stat-card" href="club_saya.php?tab=saved" title="Lihat Club Tersimpan">
                <strong><?= (int)($user['stats']['saved'] ?? 0) ?></strong>
                <small>Club Tersimpan</small>
            </a>
        </div>

        <!-- Tabs -->
        <div class="profile-tabs" role="tablist">
            <button class="profile-tab active" data-tab="tentang" type="button">Tentang Saya</button>
            <button class="profile-tab" data-tab="gambar" type="button">Club Tersimpan (<?= count($savedGalleryCards) ?>)</button>
            <button class="profile-tab" data-tab="pengaturan" type="button">Pengaturan</button>
        </div>

        <!-- Tab 1: Tentang Saya -->
        <div class="profile-panel" id="tabPanelTentang">
            <h3>Tentang saya</h3>
            <p class="bio-text"><?= nl2br(h($user['bio'])) ?></p>

            <div class="profile-info-grid">
                <div class="profile-info-label">
                    <i class="bi bi-envelope"></i> Email
                </div>
                <div class="profile-info-value">
                    <?= h($user['email']) ?>
                </div>

                <div class="profile-info-label">
                    <i class="bi bi-telephone"></i> Nomor HP
                </div>
                <div class="profile-info-value">
                    <?= h($user['phone']) ?>
                </div>

                <div class="profile-info-label">
                    <i class="bi bi-journal-text"></i> Program Studi
                </div>
                <div class="profile-info-value">
                    <?= h($user['prodi']) ?>
                </div>

                <div class="profile-info-label">
                    <i class="bi bi-bank"></i> Fakultas
                </div>
                <div class="profile-info-value">
                    <?= h($user['fakultas']) ?>
                </div>

                <div class="profile-info-label">
                    <i class="bi bi-compass"></i> Angkatan
                </div>
                <div class="profile-info-value">
                    <?= h($user['angkatan'] ?? '2026') ?>
                </div>
            </div>
        </div>

        <!-- Tab 2: Club & Dokumentasi Tersimpan -->
        <div class="profile-panel" id="tabPanelGambar" style="display: none;">
            <h3>Club &amp; Dokumentasi Tersimpan</h3>
            <p class="page-subtitle" style="margin-bottom: 20px;">Daftar club favorit yang telah kamu simpan dari Explore Club.</p>
            <?php if (empty($savedGalleryCards)): ?>
                <div style="padding:28px;text-align:center;border:1.5px dashed var(--border);border-radius:14px;color:var(--muted);font-size:13px;">
                    Belum ada club tersimpan. Jelajahi <a href="explore_club.php" style="color:var(--primary);font-weight:700;">Explore Club</a> lalu tekan ikon bookmark.
                </div>
            <?php else: ?>
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 16px;">
                    <?php foreach ($savedGalleryCards as $sg): ?>
                        <a href="detail_club.php?id=<?= (int)$sg['id_club'] ?>&club=<?= h($sg['slug']) ?>" style="border-radius: 14px; overflow: hidden; border: 1px solid var(--border); background: var(--bg); display:block; transition:.2s;">
                            <div style="height: 130px; background: var(--soft); display: grid; place-items: center; color: var(--primary); font-size: 38px; overflow:hidden;">
                                <?php if ($sg['img']): ?>
                                    <img src="<?= h($sg['img']) ?>" alt="<?= h($sg['name']) ?>" style="width:100%;height:100%;object-fit:cover;display:block;">
                                <?php else: ?>
                                    <i class="bi <?= h($sg['icon']) ?>"></i>
                                <?php endif; ?>
                            </div>
                            <div style="padding: 12px 14px;">
                                <strong style="font-size: 14px; display: block; margin-bottom:3px;"><?= h($sg['name']) ?></strong>
                                <small style="color: var(--primary); font-size: 11.5px; font-weight:700;"><?= h($sg['cat']) ?></small>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Tab 3: Pengaturan -->
        <div class="profile-panel" id="tabPanelPengaturan" style="display: none;">
            <h3>Pengaturan Akun</h3>
            <p class="page-subtitle" style="margin-bottom: 24px;">Kelola preferensi dan privasi akun SCconnect kamu.</p>
            <div style="display: flex; flex-direction: column; gap: 14px; max-width: 600px;">
                <div style="display: flex; align-items: center; justify-content: space-between; padding: 14px 18px; border: 1px solid var(--border); border-radius: 12px;">
                    <div>
                        <strong style="font-size: 14px; display: block;">Edit Data Diri</strong>
                        <small style="color: var(--muted); font-size: 12px;">Perbarui nama, prodi, nomor kontak dan bio.</small>
                    </div>
                    <a class="secondary-btn" href="edit_profile.php" style="padding: 8px 16px; font-size: 12px;">Buka</a>
                </div>
                <div style="display: flex; align-items: center; justify-content: space-between; padding: 14px 18px; border: 1px solid var(--border); border-radius: 12px;">
                    <div>
                        <strong style="font-size: 14px; display: block;">Pemberitahuan & Notifikasi</strong>
                        <small style="color: var(--muted); font-size: 12px;">Kelola notifikasi kegiatan dan latihan club.</small>
                    </div>
                    <a class="secondary-btn" href="notifikasi.php" style="padding: 8px 16px; font-size: 12px;">Lihat</a>
                </div>
                <div style="display: flex; align-items: center; justify-content: space-between; padding: 14px 18px; border: 1px solid var(--border); border-radius: 12px;">
                    <div>
                        <strong style="font-size: 14px; display: block;">Keluar dari Akun</strong>
                        <small style="color: var(--muted); font-size: 12px;">Selesai sesi dan kembali ke halaman login.</small>
                    </div>
                    <a class="secondary-btn" href="logout.php" style="padding: 8px 16px; font-size: 12px; color: #8f0b27; border-color: #8f0b27;">Keluar</a>
                </div>
            </div>
        </div>
    </div>
</main>

<script>
(function(){
    const tabs = [...document.querySelectorAll('.profile-tab')];
    const panels = {
        tentang: document.getElementById('tabPanelTentang'),
        gambar: document.getElementById('tabPanelGambar'),
        pengaturan: document.getElementById('tabPanelPengaturan')
    };

    tabs.forEach(tab => {
        tab.addEventListener('click', () => {
            tabs.forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            const target = tab.dataset.tab;
            Object.keys(panels).forEach(k => {
                if (panels[k]) {
                    panels[k].style.display = (k === target) ? 'block' : 'none';
                }
            });
        });
    });
})();
</script>
</body>
</html>

