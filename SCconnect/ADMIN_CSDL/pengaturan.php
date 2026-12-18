<?php
require_once __DIR__ . '/common_admin.php';

$admin = require_admin_auth();
$allClubs = get_admin_clubs();
$msg = '';
$err = '';

// Update Profil Tampilan Admin (Email & Sandi hanya dikelola Developer di developer.php)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['save_profile'])) {
    $nama = trim($_POST['nama_admin'] ?? '');
    $jabatan = trim($_POST['jabatan'] ?? 'Admin SCconnect');
    $idClub = !empty($_POST['id_club']) ? (int)$_POST['id_club'] : null;

    if ($nama === '') {
        $err = "Nama admin wajib diisi.";
    } else {
        try {
            $fotoPath = !empty($admin['foto']) ? $admin['foto'] : 'assets/galeri/foto_profil.jpg';
            if (!empty($_FILES['foto']['name']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    throw new Exception("Format foto harus JPG, JPEG, PNG, atau WEBP.");
                }
                $dir = dirname(__DIR__) . '/assets/avatars';
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $rel = 'assets/avatars/admin_' . $admin['id_admin'] . '_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['foto']['tmp_name'], dirname(__DIR__) . '/' . $rel)) {
                    $fotoPath = $rel;
                }
            }

            $conn->prepare("UPDATE admins SET nama_admin = ?, jabatan = ?, id_club = ?, foto = ? WHERE id_admin = ?")
                 ->execute([$nama, $jabatan, $idClub, $fotoPath, $admin['id_admin']]);

            $_SESSION['admin_nama'] = $nama;
            $_SESSION['admin_jabatan'] = $jabatan;
            $_SESSION['admin_club_id'] = $idClub ?? 0;
            $_SESSION['admin_scope_club_id'] = $idClub ?? 0;

            $admin = require_admin_auth();
            $msg = "Profil tampilan administrator berhasil diperbarui!";
        } catch (Exception $e) {
            $err = "Gagal memperbarui profil: " . $e->getMessage();
        }
    }
}

// Tambah Kategori Club Baru
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['add_category'])) {
    $catName = trim($_POST['nama_category'] ?? '');
    $catDesc = trim($_POST['deskripsi'] ?? '');
    if ($catName !== '') {
        try {
            $conn->prepare("INSERT INTO categories (nama_category, deskripsi) VALUES (?, ?)")->execute([$catName, $catDesc]);
            $msg = "Kategori '{$catName}' berhasil ditambahkan dan langsung tersedia di Explore Club User!";
        } catch (Exception $e) {
            $err = "Kategori sudah ada atau gagal ditambahkan.";
        }
    }
}

$categories = $conn->query("SELECT * FROM categories ORDER BY id_category ASC")->fetchAll();

render_admin_layout_start('pengaturan', $admin, [
    'title' => 'Pengaturan',
    'search_placeholder' => 'Name Member',
    'search_action' => 'kelola_member.php'
]);
?>

<div style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:20px;">
    <div>
        <h1 style="margin:0 0 4px;font-size:24px;font-weight:800;">Pengaturan Admin &amp; Kategori</h1>
        <p style="margin:0;font-size:13px;color:var(--muted);">Kelola akun administrator, club default yang dikelola, keamanan password, dan kategori club.</p>
    </div>
    <a href="../USER/home.php" target="_blank" class="adm-btn adm-btn-outline">
        <i class="bi bi-box-arrow-up-right"></i> Buka Portal Mahasiswa
    </a>
</div>

<?php if ($msg): ?>
    <div class="adm-alert adm-alert-success"><i class="bi bi-check-circle-fill"></i> <?= h($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
    <div class="adm-alert adm-alert-error"><i class="bi bi-exclamation-triangle-fill"></i> <?= h($err) ?></div>
<?php endif; ?>

<div class="adm-grid-split">
    <!-- Profil Admin -->
    <section class="adm-card">
        <h2 style="margin:0 0 14px;font-size:17px;font-weight:800;">Profil Administrator</h2>
        <form method="POST" action="pengaturan.php" enctype="multipart/form-data">
            <input type="hidden" name="save_profile" value="1">
            <div class="adm-form-grid">
                <div class="adm-field">
                    <label>Nama Admin</label>
                    <input type="text" name="nama_admin" required value="<?= h($admin['nama_admin']) ?>">
                </div>
                <div class="adm-field">
                    <label>Jabatan / Peran</label>
                    <input type="text" name="jabatan" value="<?= h($admin['jabatan'] ?? 'Admin SCconnect') ?>">
                </div>
                <div class="adm-field full">
                    <label>Email Login Admin (Dikelola Khusus Developer)</label>
                    <input type="email" value="<?= h($admin['email']) ?>" disabled style="background:#f3f4f6;color:var(--muted);cursor:not-allowed;">
                </div>
                <div class="adm-field full">
                    <label>Club Utama yang Dikelola (Default Dashboard)</label>
                    <select name="id_club">
                        <option value="">-- Semua Club SCconnect --</option>
                        <?php foreach ($allClubs as $c): ?>
                            <option value="<?= (int)$c['id_club'] ?>" <?= ((int)($admin['id_club'] ?? 0) === (int)$c['id_club']) ? 'selected' : '' ?>>
                                <?= h($c['nama_club']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-field full">
                    <label>Foto Profil Admin (Opsional)</label>
                    <input type="file" name="foto" accept=".jpg,.jpeg,.png,.webp">
                </div>
            </div>
            <button type="submit" class="adm-btn adm-btn-primary" style="margin-top:16px;">
                <i class="bi bi-save"></i> Simpan Pengaturan Profil
            </button>
        </form>
    </section>

    <div style="display:flex;flex-direction:column;gap:20px;">
        <!-- Kredensial Khusus Developer -->
        <section class="adm-card">
            <h2 style="margin:0 0 8px;font-size:17px;font-weight:800;">
                <i class="bi bi-terminal-fill" style="color:var(--primary);margin-right:6px;"></i>Kredensial Login (Khusus Developer)
            </h2>
            <p style="margin:0 0 14px;font-size:13px;color:var(--muted);line-height:1.6;">
                Pembuatan akun admin baru, perubahan email login, dan reset sandi admin hanya dapat dilakukan melalui <strong>Fitur Khusus Developer</strong>.
            </p>
            <a href="developer.php" class="adm-btn adm-btn-primary" style="width:100%;">
                <i class="bi bi-shield-lock-fill"></i> Buka Console Developer
            </a>
        </section>

        <!-- Kategori Club -->
        <section class="adm-card">
            <h2 style="margin:0 0 12px;font-size:17px;font-weight:800;">Kategori Club (Explore Club)</h2>
            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px;">
                <?php foreach ($categories as $cat): ?>
                    <span class="adm-pill adm-pill-info"><?= h($cat['nama_category']) ?></span>
                <?php endforeach; ?>
            </div>
            <form method="POST" action="pengaturan.php" style="display:flex;flex-direction:column;gap:10px;">
                <input type="hidden" name="add_category" value="1">
                <div class="adm-field">
                    <label>Tambah Kategori Baru</label>
                    <input type="text" name="nama_category" placeholder="Contoh: Musik / Keilmuan" required>
                </div>
                <div class="adm-field">
                    <input type="text" name="deskripsi" placeholder="Deskripsi singkat kategori (opsional)">
                </div>
                <button type="submit" class="adm-btn adm-btn-primary adm-btn-sm">
                    <i class="bi bi-plus-lg"></i> Tambah Kategori
                </button>
            </form>
        </section>
    </div>
</div>

<?php render_admin_layout_end(); ?>
