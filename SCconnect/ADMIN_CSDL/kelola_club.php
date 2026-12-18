<?php
require_once __DIR__ . '/common_admin.php';

$admin = require_admin_auth();
$msg = '';
$err = '';

$categories = $conn->query("SELECT * FROM categories ORDER BY id_category ASC")->fetchAll();

// Handle Delete Club
if (isset($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    try {
        $conn->prepare("DELETE FROM clubs WHERE id_club = ?")->execute([$delId]);
        $msg = "Club berhasil dihapus dari database.";
    } catch (Exception $e) {
        $err = "Gagal menghapus club: " . $e->getMessage();
    }
}

// Handle Create / Update Club
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['save_club'])) {
    $editId = (int)($_POST['id_club'] ?? 0);
    $nama = trim($_POST['nama_club'] ?? '');
    $idCat = !empty($_POST['id_category']) ? (int)$_POST['id_category'] : null;
    $ketua = trim($_POST['ketua_club'] ?? '');
    $lokasi = trim($_POST['lokasi'] ?? '');
    $jadwal = trim($_POST['jadwal_rutin'] ?? 'Senin & Kamis, 16:00 - 18:00');
    $base = max(0, (int)($_POST['jumlah_anggota_base'] ?? 0));
    $status = in_array($_POST['status'] ?? 'Aktif', ['Aktif', 'Nonaktif'], true) ? $_POST['status'] : 'Aktif';
    $deskripsi = trim($_POST['deskripsi'] ?? '');

    if ($nama === '') {
        $err = "Nama club wajib diisi.";
    } else {
        try {
            $slug = slugify($nama);
            $benderaPath = trim($_POST['existing_bendera'] ?? '');
            $gambarPath = trim($_POST['existing_gambar'] ?? '');

            if (!empty($_FILES['bendera_file']['name']) && $_FILES['bendera_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['bendera_file']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg'], true)) {
                    throw new Exception("Format bendera harus PNG, JPG, JPEG, WEBP, atau SVG.");
                }
                $dir = dirname(__DIR__) . '/assets/bendera';
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $rel = "assets/bendera/{$slug}.{$ext}";
                if (move_uploaded_file($_FILES['bendera_file']['tmp_name'], dirname(__DIR__) . '/' . $rel)) {
                    $benderaPath = $rel;
                    if ($gambarPath === '') $gambarPath = $rel;
                }
            }

            if ($editId > 0) {
                $stmt = $conn->prepare("
                    UPDATE clubs
                    SET id_category = ?, nama_club = ?, deskripsi = ?, bendera = ?, gambar = ?, logo = ?, lokasi = ?, jadwal_rutin = ?, ketua_club = ?, jumlah_anggota_base = ?, status = ?
                    WHERE id_club = ?
                ");
                $stmt->execute([$idCat, $nama, $deskripsi, $benderaPath, $gambarPath ?: $benderaPath, $benderaPath ?: $gambarPath, $lokasi, $jadwal, $ketua, $base, $status, $editId]);
                $msg = "Data club {$nama} berhasil diperbarui dan otomatis tersinkron ke Portal User!";
            } else {
                $stmt = $conn->prepare("
                    INSERT INTO clubs (id_category, id_admin, nama_club, deskripsi, logo, gambar, bendera, lokasi, jadwal_rutin, ketua_club, jumlah_anggota_base, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$idCat, $admin['id_admin'], $nama, $deskripsi, $benderaPath, $benderaPath, $benderaPath, $lokasi, $jadwal, $ketua, $base, $status]);
                $msg = "Club baru {$nama} berhasil ditambahkan dan langsung tampil di halaman User!";
            }
        } catch (Exception $e) {
            $err = "Gagal menyimpan club: " . $e->getMessage();
        }
    }
}

// Handle Upload Galeri Foto Aktivitas UKM
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['upload_galeri'])) {
    $cid = (int)($_POST['id_club_galeri'] ?? 0);
    $slot = trim($_POST['galeri_slot'] ?? '1');
    if (!in_array($slot, ['main', '1', '2', '3', '4', '5'], true)) $slot = '1';

    if ($cid <= 0 || empty($_FILES['galeri_file']['name'])) {
        $err = "Pilih club dan file foto aktivitas terlebih dahulu.";
    } else {
        try {
            $st = $conn->prepare("SELECT nama_club FROM clubs WHERE id_club = ?");
            $st->execute([$cid]);
            $cName = $st->fetchColumn();
            if ($cName) {
                $slug = slugify($cName);
                $ext = strtolower(pathinfo($_FILES['galeri_file']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                    throw new Exception("Format foto galeri harus PNG, JPG, JPEG, atau WEBP.");
                }
                $dirG = dirname(__DIR__) . '/assets/galeri';
                if (!is_dir($dirG)) mkdir($dirG, 0775, true);
                foreach (['png', 'jpg', 'jpeg', 'webp'] as $oldExt) {
                    $old = "{$dirG}/{$slug}-{$slot}.{$oldExt}";
                    if (is_file($old)) @unlink($old);
                }
                move_uploaded_file($_FILES['galeri_file']['tmp_name'], "{$dirG}/{$slug}-{$slot}.{$ext}");
                $msg = "Foto galeri ({$cName}, slot {$slot}) berhasil diunggah dan tampil di halaman Detail Club!";
            }
        } catch (Exception $e) {
            $err = "Gagal mengunggah foto galeri: " . $e->getMessage();
        }
    }
}

$editClub = null;
if (isset($_GET['edit'])) {
    $st = $conn->prepare("SELECT * FROM clubs WHERE id_club = ? LIMIT 1");
    $st->execute([(int)$_GET['edit']]);
    $editClub = $st->fetch() ?: null;
}

$q = trim($_GET['q'] ?? '');
$catFilter = (int)($_GET['cat'] ?? 0);

$sql = "
    SELECT c.*, cat.nama_category,
           (SELECT COUNT(*) FROM club_members WHERE id_club = c.id_club AND status = 'Approved') AS approved_count,
           (SELECT COUNT(*) FROM club_members WHERE id_club = c.id_club AND status = 'Pending') AS pending_count,
           (SELECT COUNT(*) FROM events WHERE id_club = c.id_club) AS events_count
    FROM clubs c
    LEFT JOIN categories cat ON c.id_category = cat.id_category
    WHERE 1=1
";
$params = [];
if ($q !== '') {
    $sql .= " AND (c.nama_club LIKE ? OR c.ketua_club LIKE ? OR c.lokasi LIKE ?)";
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
}
if ($catFilter > 0) {
    $sql .= " AND c.id_category = ?";
    $params[] = $catFilter;
}
$sql .= " ORDER BY c.id_club DESC";
$stmtClubs = $conn->prepare($sql);
$stmtClubs->execute($params);
$clubs = $stmtClubs->fetchAll();

render_admin_layout_start('club', $admin, [
    'title' => 'Kelola Club',
    'search_placeholder' => 'Cari nama club, ketua, atau lokasi...',
    'search_action' => 'kelola_club.php',
    'search_value' => $q
]);
?>

<div style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:20px;">
    <div>
        <h1 style="margin:0 0 4px;font-size:24px;font-weight:800;">Kelola Club &amp; UKM</h1>
        <p style="margin:0;font-size:13px;color:var(--muted);">Tambah, ubah, atur bendera/galeri club yang terhubung langsung dengan Portal Mahasiswa.</p>
    </div>
    <a href="../USER/explore_club.php" target="_blank" class="adm-btn adm-btn-outline">
        <i class="bi bi-box-arrow-up-right"></i> Lihat di Explore Club User
    </a>
</div>

<?php if ($msg): ?>
    <div class="adm-alert adm-alert-success"><i class="bi bi-check-circle-fill"></i> <?= h($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
    <div class="adm-alert adm-alert-error"><i class="bi bi-exclamation-triangle-fill"></i> <?= h($err) ?></div>
<?php endif; ?>

<div class="adm-grid-split" style="margin-bottom:22px;">
    <!-- Form Tambah / Edit Club -->
    <section class="adm-card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <h2 style="margin:0;font-size:17px;font-weight:800;">
                <i class="bi <?= $editClub ? 'bi-pencil-square' : 'bi-plus-circle-fill' ?>" style="color:var(--primary);margin-right:6px;"></i>
                <?= $editClub ? 'Edit Club: ' . h($editClub['nama_club']) : 'Tambah Club Baru' ?>
            </h2>
            <?php if ($editClub): ?>
                <a href="kelola_club.php" class="adm-btn adm-btn-outline adm-btn-sm">Batal Edit</a>
            <?php endif; ?>
        </div>

        <form method="POST" action="kelola_club.php" enctype="multipart/form-data">
            <input type="hidden" name="save_club" value="1">
            <input type="hidden" name="id_club" value="<?= (int)($editClub['id_club'] ?? 0) ?>">
            <input type="hidden" name="existing_bendera" value="<?= h($editClub['bendera'] ?? '') ?>">
            <input type="hidden" name="existing_gambar" value="<?= h($editClub['gambar'] ?? '') ?>">

            <div class="adm-form-grid">
                <div class="adm-field">
                    <label>Nama Club</label>
                    <input type="text" name="nama_club" required placeholder="Contoh: Basket Club" value="<?= h($editClub['nama_club'] ?? '') ?>">
                </div>
                <div class="adm-field">
                    <label>Kategori</label>
                    <select name="id_category" required>
                        <option value="">-- Pilih Kategori --</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat['id_category'] ?>" <?= ((int)($editClub['id_category'] ?? 0) === (int)$cat['id_category']) ? 'selected' : '' ?>>
                                <?= h($cat['nama_category']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-field">
                    <label>Ketua Club</label>
                    <input type="text" name="ketua_club" placeholder="Nama Ketua Club" value="<?= h($editClub['ketua_club'] ?? '') ?>">
                </div>
                <div class="adm-field">
                    <label>Lokasi Latihan / Sekretariat</label>
                    <input type="text" name="lokasi" placeholder="Contoh: Courtyard East Building" value="<?= h($editClub['lokasi'] ?? '') ?>">
                </div>
                <div class="adm-field">
                    <label>Jadwal Rutin</label>
                    <input type="text" name="jadwal_rutin" placeholder="Senin & Kamis, 16:00 - 18:00" value="<?= h($editClub['jadwal_rutin'] ?? 'Senin & Kamis, 16:00 - 18:00') ?>">
                </div>
                <div class="adm-field">
                    <label>Anggota Awal (Base) &amp; Status</label>
                    <div style="display:flex;gap:8px;">
                        <input type="number" name="jumlah_anggota_base" min="0" value="<?= (int)($editClub['jumlah_anggota_base'] ?? 25) ?>" style="width:95px;">
                        <select name="status">
                            <option value="Aktif" <?= ($editClub['status'] ?? 'Aktif') === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
                            <option value="Nonaktif" <?= ($editClub['status'] ?? 'Aktif') === 'Nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                    </div>
                </div>
                <div class="adm-field full">
                    <label>Bendera / Gambar Kartu Club (PNG, JPG, WEBP, SVG)</label>
                    <input type="file" name="bendera_file" accept=".png,.jpg,.jpeg,.webp,.svg">
                </div>
                <div class="adm-field full">
                    <label>Deskripsi Club</label>
                    <textarea name="deskripsi" rows="3" placeholder="Jelaskan visi, kegiatan utama, dan manfaat bergabung..."><?= h($editClub['deskripsi'] ?? '') ?></textarea>
                </div>
            </div>

            <div style="margin-top:16px;display:flex;gap:10px;">
                <button type="submit" class="adm-btn adm-btn-primary">
                    <i class="bi bi-save"></i> <?= $editClub ? 'Simpan Perubahan Club' : 'Tambah Club ke Database' ?>
                </button>
            </div>
        </form>
    </section>

    <!-- Upload Galeri Aktivitas Club -->
    <section class="adm-card">
        <h2 style="margin:0 0 6px;font-size:17px;font-weight:800;">
            <i class="bi bi-images" style="color:var(--primary);margin-right:6px;"></i>Upload Galeri Aktivitas UKM
        </h2>
        <p style="margin:0 0 14px;font-size:12.5px;color:var(--muted);">Foto akan tampil di bagian Galeri pada halaman Detail Club User.</p>

        <form method="POST" action="kelola_club.php" enctype="multipart/form-data">
            <input type="hidden" name="upload_galeri" value="1">
            <div style="display:flex;flex-direction:column;gap:12px;">
                <div class="adm-field">
                    <label>Pilih Club</label>
                    <select name="id_club_galeri" required>
                        <option value="">-- Pilih Club --</option>
                        <?php foreach ($clubs as $cl): ?>
                            <option value="<?= (int)$cl['id_club'] ?>"><?= h($cl['nama_club']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-field">
                    <label>Slot Galeri</label>
                    <select name="galeri_slot">
                        <option value="main">Foto Utama (Main Banner Galeri)</option>
                        <option value="1">Slot 1 - Aktivitas Latihan 1</option>
                        <option value="2">Slot 2 - Aktivitas Latihan 2</option>
                        <option value="3">Slot 3 - Turnamen &amp; Lomba 1</option>
                        <option value="4">Slot 4 - Turnamen &amp; Lomba 2</option>
                        <option value="5">Slot 5 - Dokumentasi Tim</option>
                    </select>
                </div>
                <div class="adm-field">
                    <label>File Foto Aktivitas</label>
                    <input type="file" name="galeri_file" accept=".png,.jpg,.jpeg,.webp" required>
                </div>
                <button type="submit" class="adm-btn adm-btn-primary">
                    <i class="bi bi-cloud-arrow-up"></i> Unggah ke Galeri Club
                </button>
            </div>
        </form>
    </section>
</div>

<!-- Filter & Daftar Club -->
<section class="adm-card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
        <h2 style="margin:0;font-size:17px;font-weight:800;">Daftar Seluruh Club (<?= count($clubs) ?>)</h2>
        <form method="GET" action="kelola_club.php" style="display:flex;gap:8px;flex-wrap:wrap;">
            <input type="hidden" name="q" value="<?= h($q) ?>">
            <select name="cat" onchange="this.form.submit()" style="padding:7px 12px;border-radius:8px;border:1px solid var(--border);font-size:12px;font-weight:600;">
                <option value="0">Semua Kategori</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int)$cat['id_category'] ?>" <?= $catFilter === (int)$cat['id_category'] ? 'selected' : '' ?>><?= h($cat['nama_category']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <div class="adm-table-wrap">
        <table class="adm-table">
            <thead>
                <tr>
                    <th>Bendera / Logo</th>
                    <th>Nama Club</th>
                    <th>Kategori</th>
                    <th>Ketua &amp; Lokasi</th>
                    <th>Anggota</th>
                    <th>Event</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($clubs)): ?>
                    <tr><td colspan="8" style="text-align:center;color:var(--muted);padding:26px;">Tidak ada club yang sesuai filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($clubs as $cl):
                        $imgUrl = resolve_admin_club_img($cl);
                        $totAng = (int)$cl['jumlah_anggota_base'] + (int)$cl['approved_count'];
                    ?>
                        <tr>
                            <td>
                                <?php if ($imgUrl): ?>
                                    <img src="<?= h($imgUrl) ?>" alt="<?= h($cl['nama_club']) ?>" style="width:64px;height:42px;object-fit:cover;border-radius:8px;border:1px solid var(--border);">
                                <?php else: ?>
                                    <span style="font-size:11px;color:var(--muted);border:1px dashed var(--border);padding:6px 10px;border-radius:6px;">Kosong</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?= h($cl['nama_club']) ?></strong><br>
                                <small style="color:var(--muted);"><?= h($cl['jadwal_rutin'] ?? '-') ?></small>
                            </td>
                            <td><span class="adm-pill adm-pill-info"><?= h($cl['nama_category'] ?? 'Umum') ?></span></td>
                            <td>
                                <strong><?= h($cl['ketua_club'] ?: '-') ?></strong><br>
                                <small style="color:var(--muted);"><?= h($cl['lokasi'] ?: '-') ?></small>
                            </td>
                            <td>
                                <strong><?= $totAng ?></strong><br>
                                <?php if ((int)$cl['pending_count'] > 0): ?>
                                    <small style="color:#d97706;font-weight:700;"><?= (int)$cl['pending_count'] ?> pending</small>
                                <?php endif; ?>
                            </td>
                            <td><?= (int)$cl['events_count'] ?> event</td>
                            <td>
                                <span class="adm-pill <?= ($cl['status'] ?? 'Aktif') === 'Aktif' ? 'adm-pill-approved' : 'adm-pill-rejected' ?>">
                                    <?= h($cl['status'] ?? 'Aktif') ?>
                                </span>
                            </td>
                            <td style="white-space:nowrap;">
                                <a class="adm-btn adm-btn-outline adm-btn-sm" href="kelola_club.php?edit=<?= (int)$cl['id_club'] ?>"><i class="bi bi-pencil"></i> Edit</a>
                                <a class="adm-btn adm-btn-outline adm-btn-sm" href="../USER/detail_club.php?id=<?= (int)$cl['id_club'] ?>" target="_blank" title="Lihat di Portal User"><i class="bi bi-eye"></i></a>
                                <a class="adm-btn adm-btn-danger adm-btn-sm" href="kelola_club.php?delete=<?= (int)$cl['id_club'] ?>" onclick="return confirm('Hapus club <?= h($cl['nama_club']) ?>? Semua event dan keanggotaan terkait ikut terhapus.')"><i class="bi bi-trash"></i></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php render_admin_layout_end(); ?>
