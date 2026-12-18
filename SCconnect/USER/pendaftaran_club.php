<?php
require_once __DIR__ . '/common.php';

$idOrSlug = $_GET['id'] ?? ($_GET['club'] ?? 'satu-layar');
[$slug, $club] = get_club($idOrSlug);
$user = get_logged_user();
$errors = [];
$success = false;

// Cek apakah mahasiswa sudah terdaftar sebelumnya di club ini
$existingMembership = null;
if (isset($user['id_user']) && isset($club['id_club'])) {
    $stmtCheck = $conn->prepare("SELECT * FROM club_members WHERE id_user = ? AND id_club = ? ORDER BY id_member DESC LIMIT 1");
    $stmtCheck->execute([$user['id_user'], $club['id_club']]);
    $existingMembership = $stmtCheck->fetch();
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $nama = trim($_POST['nama'] ?? '');
    $nim = trim($_POST['nim'] ?? '');
    $prodi = trim($_POST['prodi'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $alasan = trim($_POST['alasan'] ?? '');
    $persetujuan = ($_POST['persetujuan'] ?? '') === '1';

    if ($nama === '' || $nim === '' || $prodi === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $alasan === '') {
        $errors[] = 'Mohon lengkapi semua data formulir pendaftaran dengan benar.';
    } elseif (!$persetujuan) {
        $errors[] = 'Anda wajib menyetujui syarat & ketentuan club serta proses persetujuan admin terlebih dahulu.';
    } elseif ($existingMembership && $existingMembership['status'] === 'Approved') {
        $errors[] = 'Kamu sudah terdaftar sebagai anggota aktif di ' . $club['name'] . '.';
    } elseif ($existingMembership && $existingMembership['status'] === 'Pending') {
        $errors[] = 'Pendaftaran kamu untuk club ' . $club['name'] . ' sedang dalam proses persetujuan oleh Admin.';
    } else {
        try {
            if ($existingMembership && $existingMembership['status'] === 'Rejected') {
                $stmtUpdate = $conn->prepare("
                    UPDATE club_members SET tanggal_gabung = CURDATE(), prodi = ?, alasan = ?, status = 'Pending'
                    WHERE id_member = ?
                ");
                $stmtUpdate->execute([$prodi, $alasan, $existingMembership['id_member']]);
            } else {
                // Simpan pendaftaran ke tabel club_members menggunakan PDO prepared statements
                $stmtInsert = $conn->prepare("
                    INSERT INTO club_members (id_user, id_club, tanggal_gabung, prodi, alasan, status)
                    VALUES (?, ?, CURDATE(), ?, ?, 'Pending')
                ");
                $stmtInsert->execute([$user['id_user'], $club['id_club'], $prodi, $alasan]);
            }

            // Kirim notifikasi pemberitahuan ke tabel notifications
            $judulNotif = 'Pendaftaran Terkirim';
            $pesanNotif = 'Pendaftaran kamu untuk bergabung dengan ' . $club['name'] . ' telah dikirim dan sedang menunggu persetujuan pengurus.';
            $stmtNotif = $conn->prepare("
                INSERT INTO notifications (id_user, judul, pesan, status, created_at)
                VALUES (?, ?, ?, 'Unread', NOW())
            ");
            $stmtNotif->execute([$user['id_user'], $judulNotif, $pesanNotif]);

            $success = true;
        } catch (Exception $e) {
            $errors[] = 'Terjadi kesalahan sistem saat menyimpan pendaftaran. Silakan coba lagi.';
        }
    }
}

$title = 'Pendaftaran ' . $club['name'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title) ?> - SCconnect</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <?php include 'style_explore.php'; ?>
</head>
<body>
<?php render_header('Explore Club'); ?>
<main class="main">
    <div class="content-inner">
        <a class="back-link" href="detail_club.php?id=<?= (int)$club['id_club'] ?>&club=<?= h($slug) ?>"><i class="bi bi-arrow-left"></i> Kembali</a>
        <h1 class="page-title">Bergabung Dengan <?= h($club['name']) ?></h1>
        
        <div class="steps">
            <div class="step active"><span class="step-num">1</span>Data diri</div>
            <span class="step-arrow">⟶</span>
            <div class="step active"><span class="step-num">2</span>Alasan bergabung</div>
            <span class="step-arrow">⟶</span>
            <div class="step <?= $success ? 'active' : '' ?>"><span class="step-num">3</span>Konfirmasi</div>
        </div>

        <?php if ($success): ?>
            <section class="panel">
                <h2><i class="bi bi-check-circle-fill" style="color:green"></i> Pendaftaran berhasil dikirim</h2>
                <p>Terima kasih, <strong><?= h($nama) ?></strong> (NIM: <?= h($nim) ?>). Formulir pendaftaran kamu untuk bergabung dengan <strong><?= h($club['name']) ?></strong> telah berhasil tersimpan di sistem.</p>
                <p style="color:var(--muted); font-size:13px; margin-top:6px;">Status pendaftaran saat ini adalah <strong>Pending (Menunggu Persetujuan Pengurus)</strong>. Kamu dapat memantau statusnya di halaman Club Saya.</p>
                <p style="margin-top:20px; display:flex; gap:12px; flex-wrap:wrap;">
                    <a class="primary-btn" href="club_saya.php">Lihat di Club Saya</a>
                    <a class="secondary-btn" href="detail_club.php?id=<?= (int)$club['id_club'] ?>&club=<?= h($slug) ?>">Kembali ke Detail Club</a>
                    <a class="secondary-btn" href="explore_club.php">Explore Club Lainnya</a>
                </p>
            </section>
        <?php else: ?>
            <?php if ($errors): ?>
                <div style="background:#fee2e2; color:#991b1b; padding:12px 18px; border-radius:10px; margin-bottom:20px; font-size:14px;">
                    <i class="bi bi-exclamation-triangle-fill"></i> <?= h($errors[0]) ?>
                </div>
            <?php endif; ?>

            <?php if ($existingMembership && $existingMembership['status'] === 'Approved'): ?>
                <div style="background:#dcfce7; color:#166534; padding:20px 24px; border-radius:16px; margin-bottom:20px; border:1px solid #bbf7d0;">
                    <h3 style="margin:0 0 6px; font-size:16px;"><i class="bi bi-check-circle-fill"></i> Sudah Terdaftar</h3>
                    <p style="margin:0; font-size:13.5px;">Kamu sudah menjadi anggota aktif di <strong><?= h($club['name']) ?></strong>.</p>
                    <p style="margin-top:14px; display:flex; gap:10px; flex-wrap:wrap;">
                        <a class="primary-btn" href="club_saya.php">Buka Club Saya</a>
                        <a class="secondary-btn" href="detail_club.php?club=<?= urlencode($slug) ?>">Lihat Detail Club</a>
                    </p>
                </div>
            <?php elseif ($existingMembership && $existingMembership['status'] === 'Pending'): ?>
                <div style="background:#fef3c7; color:#92400e; padding:20px 24px; border-radius:16px; margin-bottom:20px; border:1px solid #fde68a;">
                    <h3 style="margin:0 0 6px; font-size:16px;"><i class="bi bi-clock-history"></i> Pendaftaran Sedang Diproses</h3>
                    <p style="margin:0; font-size:13.5px;">Kamu sudah mendaftar di <strong><?= h($club['name']) ?></strong> dan permohonan sedang ditinjau oleh pengurus.</p>
                    <p style="margin-top:14px; display:flex; gap:10px; flex-wrap:wrap;">
                        <a class="primary-btn" href="club_saya.php">Pantau di Club Saya</a>
                        <a class="secondary-btn" href="detail_club.php?club=<?= urlencode($slug) ?>">Kembali ke Detail Club</a>
                    </p>
                </div>
            <?php else: ?>
                <div class="registration-layout">
                <form method="post" action="pendaftaran_club.php?id=<?= (int)$club['id_club'] ?>&club=<?= h($slug) ?>">
                    <div class="form-grid">
                        <div class="field">
                            <label for="nama">Nama lengkap</label>
                            <input id="nama" name="nama" placeholder="Masukkan nama lengkap" value="<?= h($_POST['nama'] ?? $user['nama'] ?? '') ?>" required>
                        </div>
                        <div class="field">
                            <label for="nim">NIM</label>
                            <input id="nim" name="nim" placeholder="Masukkan NIM" value="<?= h($_POST['nim'] ?? $user['nim'] ?? '') ?>" required>
                        </div>
                        <div class="field">
                            <label for="prodi">Program Studi</label>
                            <input id="prodi" name="prodi" placeholder="Masukkan program studi" value="<?= h($_POST['prodi'] ?? $user['prodi'] ?? 'Teknik informatika') ?>" required>
                        </div>
                        <div class="field">
                            <label for="email">Email</label>
                            <input id="email" type="email" name="email" placeholder="nama@email.com" value="<?= h($_POST['email'] ?? $user['email'] ?? '') ?>" required>
                        </div>
                        <div class="field full">
                            <label for="alasan">Alasan bergabung</label>
                            <textarea id="alasan" name="alasan" placeholder="Ceritakan motivasi dan alasan kamu ingin bergabung dengan <?= h($club['name']) ?>..." required><?= h($_POST['alasan'] ?? '') ?></textarea>
                        </div>
                        <div class="field full" style="background:#fff1f3;border:1px solid #f4c7d1;border-radius:12px;padding:14px 16px;">
                            <label for="persetujuan" style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:13px;line-height:1.55;font-weight:600;color:var(--text);margin:0;">
                                <input type="checkbox" id="persetujuan" name="persetujuan" value="1" <?= isset($_POST['persetujuan']) ? 'checked' : '' ?> required style="width:18px;height:18px;margin-top:2px;accent-color:var(--primary);flex:none;">
                                <span>
                                    Saya menyetujui tata tertib <strong><?= h($club['name']) ?></strong>, bersedia mengikuti kegiatan secara aktif, dan memahami bahwa pendaftaran ini <strong>memerlukan persetujuan Admin Club terlebih dahulu</strong> sebelum berstatus Anggota Aktif.
                                </span>
                            </label>
                        </div>
                    </div>
                    <div class="form-actions">
                        <a class="secondary-btn" href="detail_club.php?club=<?= h($slug) ?>">Batal</a>
                        <button class="primary-btn" type="submit">Kirim Pengajuan <i class="bi bi-arrow-right"></i></button>
                    </div>
                </form>

                <aside class="club-summary">
                    <div class="summary-image">
                        <?php $summaryImg = $club['flag'] ?: club_image($club['image']); ?>
                        <?php if ($summaryImg): ?>
                            <img src="<?= h($summaryImg) ?>" alt="<?= h($club['name']) ?>">
                        <?php else: ?>
                            <div class="gallery-placeholder"><i class="bi <?= h($club['icon']) ?>"></i></div>
                        <?php endif; ?>
                    </div>
                    <h2><?= h($club['name']) ?></h2>
                    <p><?= h($club['category']) ?></p>
                    <p>(<?= h($club['members']) ?>)</p>
                    <div class="schedule-title">Jadwal Latihan</div>
                    <div class="summary-line"><i class="bi bi-calendar3"></i><?= h($club['days']) ?></div>
                    <div class="summary-line"><i class="bi bi-clock-history"></i><?= h($club['time']) ?></div>
                    <div class="summary-line"><i class="bi bi-geo-alt"></i><?= h($club['location']) ?></div>
                </aside>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
