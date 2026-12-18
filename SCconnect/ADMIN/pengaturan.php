<?php
require_once __DIR__ . '/common_admin.php';

$ctx = require_ketua_auth();
$admin = $ctx['admin'];
$club = $ctx['club'];
$myClubId = (int)$ctx['id_club'];

$msg = '';
$err = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['save_ketua_profile'])) {
    $nama = trim($_POST['nama_admin'] ?? '');
    $jabatan = trim($_POST['jabatan'] ?? 'Ketua Club');

    if ($nama === '') {
        $err = 'Nama tampilan Ketua wajib diisi.';
    } else {
        try {
            $fotoPath = !empty($admin['foto']) ? $admin['foto'] : 'assets/galeri/foto_profil.jpg';
            if (!empty($_FILES['foto']['name']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    throw new Exception('Format foto harus JPG, JPEG, PNG, atau WEBP.');
                }
                $dir = dirname(__DIR__) . '/assets/avatars';
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $rel = 'assets/avatars/ketua_' . $admin['id_admin'] . '_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['foto']['tmp_name'], dirname(__DIR__) . '/' . $rel)) {
                    $fotoPath = $rel;
                }
            }

            $conn->prepare("UPDATE admins SET nama_admin = ?, jabatan = ?, foto = ? WHERE id_admin = ?")
                 ->execute([$nama, $jabatan, $fotoPath, $admin['id_admin']]);

            $ctx = require_ketua_auth();
            $admin = $ctx['admin'];
            $msg = 'Profil Ketua Club berhasil diperbarui!';
        } catch (Exception $e) {
            $err = 'Gagal memperbarui profil: ' . $e->getMessage();
        }
    }
}

render_ketua_layout_start('pengaturan', $ctx, [
    'title' => 'Pengaturan',
    'search_placeholder' => 'Name Member',
    'search_action' => 'kelola_member.php'
]);
?>

<div style="margin-bottom:20px;">
    <h1 style="margin:0 0 4px;font-size:25px;font-weight:800;">Pengaturan Ketua Club</h1>
    <p style="margin:0;font-size:13.5px;color:var(--muted);">Kelola profil tampilan Anda sebagai pengurus <?= h($club['nama_club']) ?>.</p>
</div>

<?php if ($msg): ?>
    <div class="kt-alert kt-alert-success"><i class="bi bi-check-circle-fill"></i> <?= h($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
    <div class="kt-alert kt-alert-error"><i class="bi bi-exclamation-triangle-fill"></i> <?= h($err) ?></div>
<?php endif; ?>

<div class="kt-grid-split">
    <section class="kt-card">
        <h2 style="margin:0 0 14px;font-size:17px;font-weight:800;">Profil Tampilan Ketua</h2>
        <form method="POST" action="pengaturan.php" enctype="multipart/form-data" style="display:grid;gap:14px;">
            <input type="hidden" name="save_ketua_profile" value="1">
            <div class="kt-field">
                <label>Nama Ketua</label>
                <input type="text" name="nama_admin" value="<?= h($admin['nama_admin']) ?>" required>
            </div>
            <div class="kt-field">
                <label>Label Jabatan</label>
                <input type="text" name="jabatan" value="<?= h($admin['jabatan'] ?: 'Ketua Club') ?>">
            </div>
            <div class="kt-field">
                <label>Club yang Dikelola (Terkunci oleh Developer)</label>
                <input type="text" value="<?= h($club['nama_club']) ?>" disabled style="background:#f3f4f6;color:var(--muted);">
            </div>
            <div class="kt-field">
                <label>Email Login (Dikelola Khusus Developer)</label>
                <input type="email" value="<?= h($admin['email']) ?>" disabled style="background:#f3f4f6;color:var(--muted);">
            </div>
            <div class="kt-field">
                <label>Foto Profil (Opsional)</label>
                <input type="file" name="foto" accept=".jpg,.jpeg,.png,.webp">
            </div>
            <button type="submit" class="kt-btn kt-btn-primary">
                <i class="bi bi-save"></i> Simpan Pengaturan
            </button>
        </form>
    </section>

    <section class="kt-card">
        <h2 style="margin:0 0 8px;font-size:17px;font-weight:800;">
            <i class="bi bi-terminal-fill" style="color:var(--primary);margin-right:6px;"></i>Kredensial Login &amp; Penugasan Club
        </h2>
        <p style="margin:0 0 14px;font-size:13px;color:var(--muted);line-height:1.6;">
            Sesuai aturan sistem, email login, sandi akun, dan pergantian club yang dipegang oleh Ketua hanya dapat dibuat atau diubah melalui <strong>Console Khusus Developer</strong>.
        </p>
        <a href="developer.php" class="kt-btn kt-btn-outline" style="width:100%;">
            <i class="bi bi-shield-lock-fill"></i> Buka Console Developer
        </a>
    </section>
</div>

<?php render_ketua_layout_end(); ?>
