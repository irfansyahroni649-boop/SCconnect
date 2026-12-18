<?php
require_once __DIR__ . '/common_admin.php';

$ctx = require_ketua_auth();
$admin = $ctx['admin'];
$club = $ctx['club'];
$myClubId = (int)$ctx['id_club'];

$msg = '';
$err = '';

// 1. Update informasi club sendiri (hanya $myClubId)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['update_my_club'])) {
    $nama = trim($_POST['nama_club'] ?? $club['nama_club']);
    $lokasi = trim($_POST['lokasi'] ?? '');
    $jadwal = trim($_POST['jadwal_rutin'] ?? '');
    $ketua = trim($_POST['ketua_club'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $status = in_array($_POST['status'] ?? 'Aktif', ['Aktif', 'Nonaktif'], true) ? $_POST['status'] : 'Aktif';

    if ($nama === '') {
        $err = 'Nama club tidak boleh kosong.';
    } else {
        try {
            $benderaPath = $club['bendera'] ?? '';
            if (!empty($_FILES['bendera_file']['name']) && $_FILES['bendera_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['bendera_file']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg'], true)) {
                    throw new Exception('Format gambar harus PNG, JPG, JPEG, WEBP, atau SVG.');
                }
                $slug = slugify($nama);
                $dir = dirname(__DIR__) . '/assets/bendera';
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $rel = "assets/bendera/{$slug}.{$ext}";
                if (move_uploaded_file($_FILES['bendera_file']['tmp_name'], dirname(__DIR__) . '/' . $rel)) {
                    $benderaPath = $rel;
                }
            }

            $conn->prepare("
                UPDATE clubs
                SET nama_club = ?, deskripsi = ?, bendera = ?, lokasi = ?, jadwal_rutin = ?, ketua_club = ?, status = ?
                WHERE id_club = ?
            ")->execute([$nama, $deskripsi, $benderaPath, $lokasi, $jadwal, $ketua, $status, $myClubId]);

            $ctx = require_ketua_auth();
            $club = $ctx['club'];
            $msg = "Informasi club {$nama} berhasil diperbarui!";
        } catch (Exception $e) {
            $err = 'Gagal memperbarui informasi club: ' . $e->getMessage();
        }
    }
}

// 2. Buat Sesi Absensi Anggota Baru (khusus $myClubId)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['create_attendance_session'])) {
    $judul = trim($_POST['judul_sesi'] ?? '');
    $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
    $mulai = $_POST['waktu_mulai'] ?? '16:00';
    $selesai = $_POST['waktu_selesai'] ?? '18:00';
    $lokasi = trim($_POST['lokasi'] ?? ($club['lokasi'] ?? 'Kampus Horizon'));
    $kode = strtoupper(trim($_POST['kode_absen'] ?? ''));
    if ($kode === '') {
        $kode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $club['nama_club']), 0, 4)) . rand(100, 999);
    }

    if ($judul === '') {
        $err = 'Judul sesi absensi wajib diisi.';
    } else {
        try {
            $conn->prepare("
                INSERT INTO attendance_sessions (id_club, judul_sesi, tanggal, waktu_mulai, waktu_selesai, lokasi, kode_absen, status, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'Dibuka', ?)
            ")->execute([$myClubId, $judul, $tanggal, $mulai . ':00', $selesai . ':00', $lokasi, $kode, $admin['id_admin']]);

            // Kirim notifikasi ke semua anggota aktif club ini agar segera absen
            $stM = $conn->prepare("SELECT id_user FROM club_members WHERE id_club = ? AND status = 'Approved'");
            $stM->execute([$myClubId]);
            $uids = $stM->fetchAll(PDO::FETCH_COLUMN);
            if (!empty($uids)) {
                $stN = $conn->prepare("INSERT INTO notifications (id_user, judul, pesan, status, created_at) VALUES (?, ?, ?, 'Unread', NOW())");
                foreach ($uids as $uid) {
                    $stN->execute([$uid, 'Absensi Dibuka: ' . $club['nama_club'], "Sesi absensi '{$judul}' telah dibuka. Gunakan kode {$kode} di menu Absen."]);
                }
            }
            $msg = "Sesi absensi '{$judul}' berhasil dibuka dengan kode {$kode}!";
        } catch (Exception $e) {
            $err = 'Gagal membuat sesi absensi: ' . $e->getMessage();
        }
    }
}

// 3. Toggle Buka/Tutup Sesi Absensi atau Hapus Sesi (strictly WHERE id_club = $myClubId)
if (isset($_GET['toggle_session'])) {
    $sid = (int)$_GET['toggle_session'];
    $conn->prepare("UPDATE attendance_sessions SET status = IF(status = 'Dibuka', 'Ditutup', 'Dibuka') WHERE id_session = ? AND id_club = ?")
         ->execute([$sid, $myClubId]);
    $msg = 'Status sesi absensi berhasil diubah.';
}
if (isset($_GET['delete_session'])) {
    $sid = (int)$_GET['delete_session'];
    $conn->prepare("DELETE FROM attendance_sessions WHERE id_session = ? AND id_club = ?")->execute([$sid, $myClubId]);
    $msg = 'Sesi absensi berhasil dihapus.';
}

// 4. Ketua menandai / mengubah status kehadiran anggota club sendiri
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['mark_member_attendance'])) {
    $sid = (int)($_POST['id_session'] ?? 0);
    $uid = (int)($_POST['id_user'] ?? 0);
    $statusKehadiran = $_POST['status_kehadiran'] ?? 'Hadir';
    $catatan = trim($_POST['catatan'] ?? '');
    if (!in_array($statusKehadiran, ['Hadir', 'Izin', 'Sakit', 'Alpa'], true)) {
        $statusKehadiran = 'Hadir';
    }

    // Pastikan sesi milik club ketua & user adalah anggota approved club ini
    $chkS = $conn->prepare("SELECT id_session FROM attendance_sessions WHERE id_session = ? AND id_club = ? LIMIT 1");
    $chkS->execute([$sid, $myClubId]);
    $chkM = $conn->prepare("SELECT id_member FROM club_members WHERE id_user = ? AND id_club = ? AND status = 'Approved' LIMIT 1");
    $chkM->execute([$uid, $myClubId]);

    if ($chkS->fetch() && $chkM->fetch()) {
        $conn->prepare("
            INSERT INTO attendance_records (id_session, id_user, id_club, status_kehadiran, catatan, waktu_absen)
            VALUES (?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE status_kehadiran = VALUES(status_kehadiran), catatan = VALUES(catatan), waktu_absen = NOW()
        ")->execute([$sid, $uid, $myClubId, $statusKehadiran, $catatan]);
        $msg = 'Status absensi anggota berhasil disimpan.';
    } else {
        $err = 'Akses ditolak: Anggota atau sesi bukan bagian dari club Anda.';
    }
}

// 5. Upload / Hapus Foto Galeri Detail Club (tampil di atas foto profil di USER/detail_club.php)
$galeriDir = dirname(__DIR__) . '/assets/galeri';
$slugClub = slugify($club['nama_club']);
$galeriSlotLabels = [
    'main' => ['label' => 'Foto Utama (Besar)', 'tag' => 'Kegiatan Utama'],
    '1'    => ['label' => 'Foto Galeri 1',      'tag' => 'Latihan 1'],
    '2'    => ['label' => 'Foto Galeri 2',      'tag' => 'Latihan 2'],
    '3'    => ['label' => 'Foto Galeri 3',      'tag' => 'Turnamen 1'],
    '4'    => ['label' => 'Foto Galeri 4',      'tag' => 'Turnamen 2'],
    '5'    => ['label' => 'Foto Galeri 5',      'tag' => 'Dokumentasi'],
];

if (isset($_GET['del_galeri'])) {
    $delSlot = (string)$_GET['del_galeri'];
    if (array_key_exists($delSlot, $galeriSlotLabels)) {
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            $p1 = "{$galeriDir}/{$slugClub}-{$delSlot}.{$ext}";
            if (is_file($p1)) @unlink($p1);
        }
        $msg = "Foto galeri slot '{$galeriSlotLabels[$delSlot]['label']}' berhasil dihapus.";
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['upload_club_gallery'])) {
    $slot = (string)($_POST['galeri_slot'] ?? 'main');
    if (!array_key_exists($slot, $galeriSlotLabels)) {
        $slot = 'main';
    }
    if (empty($_FILES['galeri_file']['name']) || ($_FILES['galeri_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $err = 'Pilih file foto galeri terlebih dahulu.';
    } else {
        try {
            $ext = strtolower(pathinfo($_FILES['galeri_file']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                throw new Exception('Format foto galeri harus PNG, JPG, JPEG, atau WEBP.');
            }
            if (!is_dir($galeriDir)) mkdir($galeriDir, 0775, true);
            foreach (['png', 'jpg', 'jpeg', 'webp'] as $oldExt) {
                $oldFile = "{$galeriDir}/{$slugClub}-{$slot}.{$oldExt}";
                if (is_file($oldFile)) @unlink($oldFile);
            }
            $dest = "{$galeriDir}/{$slugClub}-{$slot}.{$ext}";
            if (move_uploaded_file($_FILES['galeri_file']['tmp_name'], $dest)) {
                $msg = "Foto {$galeriSlotLabels[$slot]['label']} untuk {$club['nama_club']} berhasil diunggah dan langsung tampil di Detail Club User!";
            } else {
                throw new Exception('Gagal menyimpan file gambar.');
            }
        } catch (Exception $e) {
            $err = 'Gagal mengunggah foto galeri: ' . $e->getMessage();
        }
    }
}

$galeriPreview = [];
foreach ($galeriSlotLabels as $k => $meta) {
    $found = '';
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        if ($u = admin_asset_url("assets/galeri/{$slugClub}-{$k}.{$ext}")) {
            $found = $u;
            break;
        }
        if ($u = admin_asset_url("assets/clubs/{$slugClub}-{$k}.{$ext}")) {
            $found = $u;
            break;
        }
    }
    $galeriPreview[$k] = [
        'slot'  => $k,
        'label' => $meta['label'],
        'tag'   => $meta['tag'],
        'url'   => $found
    ];
}

// Ambil statistik club sendiri
$stApp = $conn->prepare("SELECT COUNT(*) FROM club_members WHERE id_club = ? AND status = 'Approved'");
$stApp->execute([$myClubId]);
$totalAnggota = (int)($club['jumlah_anggota_base'] ?? 0) + (int)$stApp->fetchColumn();

$stEv = $conn->prepare("SELECT COUNT(*) FROM events WHERE id_club = ?");
$stEv->execute([$myClubId]);
$totalEvent = (int)$stEv->fetchColumn();

// Ambil daftar sesi absensi club ini
$stSessions = $conn->prepare("
    SELECT s.*,
           (SELECT COUNT(*) FROM attendance_records r WHERE r.id_session = s.id_session AND r.status_kehadiran = 'Hadir') AS hadir_count,
           (SELECT COUNT(*) FROM attendance_records r WHERE r.id_session = s.id_session) AS total_recorded
    FROM attendance_sessions s
    WHERE s.id_club = ?
    ORDER BY s.tanggal DESC, s.id_session DESC
");
$stSessions->execute([$myClubId]);
$sessions = $stSessions->fetchAll();

$activeSessionId = (int)($_GET['session_id'] ?? ($sessions[0]['id_session'] ?? 0));
$activeSession = null;
foreach ($sessions as $s) {
    if ((int)$s['id_session'] === $activeSessionId) {
        $activeSession = $s;
        break;
    }
}

// Ambil anggota Approved club ini beserta status kehadirannya pada sesi terpilih
$clubMembers = [];
if ($activeSession) {
    $stMembers = $conn->prepare("
        SELECT u.id_user, u.nama, u.nim, u.prodi, u.foto,
               ar.status_kehadiran, ar.catatan, ar.waktu_absen
        FROM club_members cm
        JOIN users u ON cm.id_user = u.id_user
        LEFT JOIN attendance_records ar ON ar.id_session = ? AND ar.id_user = u.id_user
        WHERE cm.id_club = ? AND cm.status = 'Approved'
        ORDER BY u.nama ASC
    ");
    $stMembers->execute([$activeSession['id_session'], $myClubId]);
    $clubMembers = $stMembers->fetchAll();
}

$showEdit = isset($_GET['edit']);

render_ketua_layout_start('club', $ctx, [
    'title' => 'Kelola Club',
    'search_placeholder' => 'Name Member',
    'search_action' => 'kelola_member.php'
]);
?>
<style>
.kc-head { margin-bottom: 20px; }
.kc-head h1 { margin: 0 0 4px; font-size: 25px; font-weight: 800; letter-spacing: -.4px; }
.kc-head p { margin: 0; font-size: 13.5px; color: var(--muted); }

.kc-hero-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-top: 3.5px solid var(--primary);
    border-radius: 18px;
    padding: 24px 28px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 24px;
    flex-wrap: wrap;
    box-shadow: 0 8px 24px rgba(143, 11, 39, .055);
    margin-bottom: 24px;
}
.kc-club-title-row { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; margin-bottom: 8px; }
.kc-club-title-row h2 { margin: 0; font-size: 22px; font-weight: 800; letter-spacing: -.3px; }
.kc-verified-pill { background: #d1fae5; color: #059669; font-size: 12px; font-weight: 700; padding: 5px 16px; border-radius: 10px; }
.kc-club-meta { font-size: 14px; font-weight: 700; color: var(--text); margin-bottom: 10px; }
.kc-club-desc { font-size: 13.5px; color: var(--text); line-height: 1.55; max-width: 440px; margin: 0; }

.kc-actions-grid { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
.kc-square-btn {
    width: 78px;
    height: 78px;
    border-radius: 14px;
    border: 1px solid #d5d7e0;
    background: var(--surface);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 6px;
    font-size: 11.5px;
    font-weight: 700;
    color: var(--text);
    text-align: center;
    transition: .18s;
}
.kc-square-btn i { font-size: 20px; }
.kc-square-btn:hover { border-color: var(--primary); color: var(--primary); background: var(--primary-soft); }
.kc-square-btn.danger { border-color: #f3b5c0; color: #b91c1c; }
.kc-square-btn.danger:hover { background: #fee2e2; border-color: #dc2626; }

.att-grid { display: grid; grid-template-columns: 1fr 1.45fr; gap: 20px; align-items: start; }
.att-sess-item {
    padding: 13px 15px;
    border: 1px solid var(--border);
    border-radius: 12px;
    margin-bottom: 10px;
    transition: .18s;
    background: var(--surface);
}
.att-sess-item.active { border-color: var(--primary); background: var(--primary-soft); }
.att-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.att-table th, .att-table td { padding: 11px 12px; border-bottom: 1px solid var(--border); text-align: left; vertical-align: middle; }
.att-table th { font-size: 12px; color: var(--muted); font-weight: 700; background: #f8f8fb; }

.gal-admin-grid {
    display: grid;
    grid-template-columns: 1.5fr 1fr 1fr;
    grid-template-rows: 118px 118px;
    gap: 12px;
    margin-bottom: 16px;
}
.gal-slot-box {
    position: relative;
    border-radius: 14px;
    border: 1px solid var(--border);
    background: #f5f6fa;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
}
.gal-slot-box.is-main { grid-row: 1 / 3; grid-column: 1 / 2; }
.gal-slot-box img { width: 100%; height: 100%; object-fit: cover; display: block; }
.gal-slot-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 4px;
    text-align: center;
    padding: 8px;
    color: var(--muted);
    font-size: 11px;
    font-weight: 600;
}
.gal-slot-empty i { font-size: 22px; color: var(--primary); opacity: .7; }
.gal-slot-tag {
    position: absolute;
    left: 8px;
    bottom: 8px;
    background: rgba(20, 20, 28, .78);
    color: #fff;
    font-size: 10.5px;
    font-weight: 700;
    padding: 3px 9px;
    border-radius: 999px;
    backdrop-filter: blur(4px);
}
.gal-slot-del {
    position: absolute;
    top: 8px;
    right: 8px;
    width: 28px;
    height: 28px;
    border-radius: 8px;
    background: rgba(220, 38, 38, .9);
    color: #fff;
    display: grid;
    place-items: center;
    font-size: 13px;
}
.gal-slot-del:hover { background: #b91c1c; }

@media (max-width: 980px) { .att-grid { grid-template-columns: 1fr; } }
@media (max-width: 720px) {
    .gal-admin-grid { grid-template-columns: 1fr 1fr; grid-template-rows: auto; }
    .gal-slot-box.is-main { grid-column: 1 / -1; grid-row: auto; height: 180px; }
    .gal-slot-box { height: 120px; }
}
</style>

<div class="kc-head">
    <h1>Kelola Club</h1>
    <p>Atur informasi klub, verifikasi anggota, dan kelola data klub serta absensi anggota.</p>
</div>

<?php if ($msg): ?>
    <div class="kt-alert kt-alert-success"><i class="bi bi-check-circle-fill"></i> <?= h($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
    <div class="kt-alert kt-alert-error"><i class="bi bi-exclamation-triangle-fill"></i> <?= h($err) ?></div>
<?php endif; ?>

<!-- Card Utama Club Sendiri (sesuai gambar) -->
<section class="kc-hero-card">
    <div>
        <div class="kc-club-title-row">
            <h2><?= h($club['nama_club']) ?></h2>
            <span class="kc-verified-pill"><?= ($club['status'] ?? 'Aktif') === 'Aktif' ? 'Terverifikasi' : 'Nonaktif' ?></span>
        </div>
        <div class="kc-club-meta"><?= (int)$totalAnggota ?> Anggota &bull; <?= (int)$totalEvent ?> Event</div>
        <p class="kc-club-desc">
            <?= h($club['deskripsi'] ?: 'Bersama, Berprestasi, dan Berkembang di Sconnect.') ?>
        </p>
    </div>

    <div class="kc-actions-grid">
        <a class="kc-square-btn" href="kelola_club.php?edit=1#formEditClub">
            <i class="bi bi-pencil"></i>
            <span>Edit</span>
        </a>
        <a class="kc-square-btn" href="kelola_member.php">
            <i class="bi bi-people"></i>
            <span>Kelola<br>Anggota</span>
        </a>
        <a class="kc-square-btn" href="../USER/detail_club.php?id=<?= $myClubId ?>" target="_blank">
            <i class="bi bi-info-circle"></i>
            <span>Lihat<br>Detail</span>
        </a>
        <a class="kc-square-btn" href="#galeriClubSection">
            <i class="bi bi-images"></i>
            <span>Galeri<br>Club</span>
        </a>
        <a class="kc-square-btn danger" href="#absensiSection">
            <i class="bi bi-clipboard2-check-fill"></i>
            <span>Absensi<br>Anggota</span>
        </a>
    </div>
</section>

<!-- Kelola Galeri Foto Club (tampil di atas foto profil di halaman Detail Club User) -->
<section class="kt-card" id="galeriClubSection" style="margin-bottom:24px;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
        <div>
            <h2 style="margin:0 0 4px;font-size:18px;font-weight:800;">
                <i class="bi bi-images" style="color:var(--primary);margin-right:8px;"></i>Galeri Foto <?= h($club['nama_club']) ?>
            </h2>
            <p style="margin:0;font-size:13px;color:var(--muted);">Unggah foto kegiatan club agar tampil di bagian galeri atas halaman Detail Club User.</p>
        </div>
        <a href="../USER/detail_club.php?id=<?= $myClubId ?>" target="_blank" class="kt-btn kt-btn-outline kt-btn-sm">
            <i class="bi bi-eye"></i> Lihat di Detail Club User
        </a>
    </div>

    <!-- Preview 5 Kotak Persis seperti di Detail Club User -->
    <div class="gal-admin-grid">
        <?php foreach (['main', '1', '2', '3', '4'] as $slotKey):
            $slotData = $galeriPreview[$slotKey];
        ?>
            <div class="gal-slot-box <?= $slotKey === 'main' ? 'is-main' : '' ?>">
                <?php if ($slotData['url'] !== ''): ?>
                    <img src="<?= h($slotData['url']) ?>" alt="<?= h($slotData['label']) ?>">
                    <a href="kelola_club.php?del_galeri=<?= h($slotKey) ?>#galeriClubSection" class="gal-slot-del" title="Hapus foto <?= h($slotData['label']) ?>" onclick="return confirm('Hapus foto <?= h($slotData['label']) ?>?')">
                        <i class="bi bi-trash"></i>
                    </a>
                <?php else: ?>
                    <div class="gal-slot-empty">
                        <i class="bi bi-image"></i>
                        <span><?= h($slotData['label']) ?> (Kosong)</span>
                    </div>
                <?php endif; ?>
                <span class="gal-slot-tag"><?= h($slotData['tag']) ?></span>
            </div>
        <?php endforeach; ?>
    </div>

    <form method="POST" action="kelola_club.php#galeriClubSection" enctype="multipart/form-data" class="kt-grid-upload" style="background:var(--bg);padding:14px;border-radius:12px;border:1px solid var(--border);">
        <input type="hidden" name="upload_club_gallery" value="1">
        <div class="kt-field">
            <label>Pilih Slot Galeri</label>
            <select name="galeri_slot" required>
                <?php foreach ($galeriSlotLabels as $k => $meta): ?>
                    <option value="<?= h($k) ?>"><?= h($meta['label']) ?> (<?= h($meta['tag']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="kt-field">
            <label>Pilih File Foto (JPG, PNG, WEBP)</label>
            <input type="file" name="galeri_file" accept=".jpg,.jpeg,.png,.webp" required style="background:var(--surface);">
        </div>
        <button type="submit" class="kt-btn kt-btn-primary" style="height:41px;">
            <i class="bi bi-cloud-arrow-up-fill"></i> Upload Foto Galeri
        </button>
    </form>
</section>

<!-- Form Edit Club (muncul saat klik Edit) -->
<?php if ($showEdit): ?>
<section class="kt-card" id="formEditClub" style="margin-bottom:24px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
        <h2 style="margin:0;font-size:17px;font-weight:800;">Edit Informasi <?= h($club['nama_club']) ?></h2>
        <a href="kelola_club.php" class="kt-btn kt-btn-outline kt-btn-sm">Tutup</a>
    </div>
    <form method="POST" action="kelola_club.php" enctype="multipart/form-data">
        <input type="hidden" name="update_my_club" value="1">
        <div class="kt-grid-2">
            <div class="kt-field">
                <label>Nama Club</label>
                <input type="text" name="nama_club" value="<?= h($club['nama_club']) ?>" required>
            </div>
            <div class="kt-field">
                <label>Ketua Club</label>
                <input type="text" name="ketua_club" value="<?= h($club['ketua_club'] ?? $admin['nama_admin']) ?>">
            </div>
            <div class="kt-field">
                <label>Lokasi Kegiatan</label>
                <input type="text" name="lokasi" value="<?= h($club['lokasi'] ?? '') ?>">
            </div>
            <div class="kt-field">
                <label>Jadwal Rutin</label>
                <input type="text" name="jadwal_rutin" value="<?= h($club['jadwal_rutin'] ?? '') ?>">
            </div>
            <div class="kt-field">
                <label>Status Club</label>
                <select name="status">
                    <option value="Aktif" <?= ($club['status'] ?? 'Aktif') === 'Aktif' ? 'selected' : '' ?>>Aktif (Terverifikasi)</option>
                    <option value="Nonaktif" <?= ($club['status'] ?? 'Aktif') === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </div>
            <div class="kt-field">
                <label>Logo / Bendera Club (Opsional)</label>
                <input type="file" name="bendera_file" accept=".png,.jpg,.jpeg,.webp,.svg">
            </div>
            <div class="kt-field" style="grid-column:1/-1;">
                <label>Deskripsi Club</label>
                <textarea name="deskripsi" rows="3"><?= h($club['deskripsi'] ?? '') ?></textarea>
            </div>
        </div>
        <button type="submit" class="kt-btn kt-btn-primary" style="margin-top:14px;">
            <i class="bi bi-save"></i> Simpan Perubahan Club
        </button>
    </form>
</section>
<?php endif; ?>

<!-- Fitur Absensi Anggota Club (terhubung langsung ke User/absen.php) -->
<section id="absensiSection">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
        <div>
            <h2 style="margin:0 0 3px;font-size:20px;font-weight:800;"><i class="bi bi-calendar2-check" style="color:var(--primary);margin-right:8px;"></i>Absensi Anggota <?= h($club['nama_club']) ?></h2>
            <p style="margin:0;font-size:13px;color:var(--muted);">Buka sesi absensi agar anggota bisa melakukan absen dari akun User mereka, atau catat kehadiran secara langsung.</p>
        </div>
        <a href="../USER/absen.php" target="_blank" class="kt-btn kt-btn-outline kt-btn-sm">
            <i class="bi bi-box-arrow-up-right"></i> Pratinjau Halaman Absen User
        </a>
    </div>

    <div class="att-grid">
        <!-- Kolom Kiri: Buat Sesi Absen & Daftar Sesi -->
        <div style="display:flex;flex-direction:column;gap:18px;">
            <div class="kt-card">
                <h3 style="margin:0 0 12px;font-size:16px;font-weight:800;">Buat Sesi Absen Baru</h3>
                <form method="POST" action="kelola_club.php#absensiSection" style="display:grid;gap:10px;">
                    <input type="hidden" name="create_attendance_session" value="1">
                    <div class="kt-field">
                        <label>Nama Pertemuan / Latihan</label>
                        <input type="text" name="judul_sesi" required placeholder="Contoh: Latihan Rutin Shorinji Kempo #13">
                    </div>
                    <div class="kt-grid-2" style="gap:10px;">
                        <div class="kt-field">
                            <label>Tanggal</label>
                            <input type="date" name="tanggal" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="kt-field">
                            <label>Kode Absen (Opsional)</label>
                            <input type="text" name="kode_absen" placeholder="Otomatis jika kosong">
                        </div>
                    </div>
                    <div class="kt-grid-2" style="gap:10px;">
                        <div class="kt-field">
                            <label>Jam Mulai</label>
                            <input type="time" name="waktu_mulai" value="16:00">
                        </div>
                        <div class="kt-field">
                            <label>Jam Selesai</label>
                            <input type="time" name="waktu_selesai" value="18:00">
                        </div>
                    </div>
                    <div class="kt-field">
                        <label>Lokasi</label>
                        <input type="text" name="lokasi" value="<?= h($club['lokasi'] ?? 'Kampus Horizon') ?>">
                    </div>
                    <button type="submit" class="kt-btn kt-btn-primary" style="margin-top:4px;">
                        <i class="bi bi-plus-circle-fill"></i> Buka Sesi Absensi
                    </button>
                </form>
            </div>

            <div class="kt-card">
                <h3 style="margin:0 0 12px;font-size:16px;font-weight:800;">Daftar Sesi Absensi (<?= count($sessions) ?>)</h3>
                <?php if (empty($sessions)): ?>
                    <p style="font-size:13px;color:var(--muted);margin:0;">Belum ada sesi absensi untuk club ini.</p>
                <?php else: ?>
                    <?php foreach ($sessions as $s):
                        $isSel = $activeSession && (int)$activeSession['id_session'] === (int)$s['id_session'];
                    ?>
                        <div class="att-sess-item <?= $isSel ? 'active' : '' ?>">
                            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;">
                                <a href="kelola_club.php?session_id=<?= (int)$s['id_session'] ?>#absensiSection" style="flex:1;">
                                    <strong style="font-size:14px;display:block;margin-bottom:3px;"><?= h($s['judul_sesi']) ?></strong>
                                    <small style="color:var(--muted);display:block;">
                                        <?= h(format_indo_date($s['tanggal'])) ?> &bull; <?= h(substr((string)$s['waktu_mulai'],0,5)) ?>-<?= h(substr((string)$s['waktu_selesai'],0,5)) ?>
                                    </small>
                                    <small style="color:var(--primary);font-weight:700;">
                                        Kode: <code><?= h($s['kode_absen']) ?></code> &bull; Hadir: <?= (int)$s['hadir_count'] ?> orang
                                    </small>
                                </a>
                                <span class="kt-badge <?= $s['status'] === 'Dibuka' ? 'kt-badge-green' : 'kt-badge-red' ?>">
                                    <?= h($s['status']) ?>
                                </span>
                            </div>
                            <div style="display:flex;gap:8px;margin-top:10px;">
                                <a href="kelola_club.php?session_id=<?= (int)$s['id_session'] ?>#absensiSection" class="kt-btn kt-btn-outline kt-btn-sm">Lihat Daftar</a>
                                <a href="kelola_club.php?toggle_session=<?= (int)$s['id_session'] ?>&session_id=<?= (int)$s['id_session'] ?>#absensiSection" class="kt-btn kt-btn-outline kt-btn-sm">
                                    <?= $s['status'] === 'Dibuka' ? 'Tutup Absen' : 'Buka Lagi' ?>
                                </a>
                                <a href="kelola_club.php?delete_session=<?= (int)$s['id_session'] ?>#absensiSection" class="kt-btn kt-btn-outline kt-btn-sm" style="color:#dc2626;" onclick="return confirm('Hapus sesi absensi ini?')">
                                    <i class="bi bi-trash"></i>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Kolom Kanan: Rekap & Checklist Absensi Anggota Club Ini -->
        <div class="kt-card">
            <?php if (!$activeSession): ?>
                <div style="padding:36px 20px;text-align:center;color:var(--muted);font-size:13px;">
                    <i class="bi bi-clipboard-check" style="font-size:32px;display:block;margin-bottom:8px;color:var(--primary);"></i>
                    Buat sesi absensi terlebih dahulu di sebelah kiri untuk mulai mencatat kehadiran anggota <?= h($club['nama_club']) ?>.
                </div>
            <?php else: ?>
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
                    <div>
                        <span class="kt-badge <?= $activeSession['status'] === 'Dibuka' ? 'kt-badge-green' : 'kt-badge-red' ?>" style="margin-bottom:6px;">
                            Sesi <?= h($activeSession['status']) ?> &bull; Kode: <?= h($activeSession['kode_absen']) ?>
                        </span>
                        <h3 style="margin:0;font-size:17px;font-weight:800;"><?= h($activeSession['judul_sesi']) ?></h3>
                        <small style="color:var(--muted);"><?= h(format_indo_date($activeSession['tanggal'])) ?> &bull; <?= h($activeSession['lokasi']) ?></small>
                    </div>
                </div>

                <div style="overflow-x:auto;">
                    <table class="att-table">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Anggota</th>
                                <th>NIM</th>
                                <th>Status</th>
                                <th>Catat / Ubah Absen</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($clubMembers)): ?>
                                <tr><td colspan="5" style="text-align:center;color:var(--muted);padding:24px;">Belum ada anggota berstatus Aktif (Approved) di club ini.</td></tr>
                            <?php else: ?>
                                <?php foreach ($clubMembers as $idx => $m):
                                    $st = $m['status_kehadiran'] ?? '';
                                    $badgeCls = $st === 'Hadir' ? 'kt-badge-green' : ($st === 'Izin' || $st === 'Sakit' ? 'kt-badge-yellow' : ($st === 'Alpa' ? 'kt-badge-red' : 'kt-badge-blue'));
                                ?>
                                    <tr>
                                        <td><?= $idx + 1 ?></td>
                                        <td>
                                            <strong><?= h($m['nama']) ?></strong><br>
                                            <small style="color:var(--muted);"><?= h($m['prodi'] ?: '-') ?></small>
                                        </td>
                                        <td><?= h($m['nim']) ?></td>
                                        <td>
                                            <span class="kt-badge <?= $badgeCls ?>">
                                                <?= $st !== '' ? h($st) : 'Belum Absen' ?>
                                            </span>
                                            <?php if (!empty($m['waktu_absen'])): ?>
                                                <br><small style="color:var(--muted);"><?= date('H:i', strtotime($m['waktu_absen'])) ?> WIB</small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <form method="POST" action="kelola_club.php?session_id=<?= (int)$activeSession['id_session'] ?>#absensiSection" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                                                <input type="hidden" name="mark_member_attendance" value="1">
                                                <input type="hidden" name="id_session" value="<?= (int)$activeSession['id_session'] ?>">
                                                <input type="hidden" name="id_user" value="<?= (int)$m['id_user'] ?>">
                                                <select name="status_kehadiran" style="padding:6px 8px;border:1px solid var(--border);border-radius:8px;font-size:12px;">
                                                    <?php foreach (['Hadir', 'Izin', 'Sakit', 'Alpa'] as $opt): ?>
                                                        <option value="<?= $opt ?>" <?= $st === $opt ? 'selected' : '' ?>><?= $opt ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button type="submit" class="kt-btn kt-btn-primary kt-btn-sm">Simpan</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php render_ketua_layout_end(); ?>
