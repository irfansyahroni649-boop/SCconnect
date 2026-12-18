<?php
require_once __DIR__ . '/common.php';

$user = get_user_profile();
$errors = [];
$pwErrors = [];
$pwSuccess = '';
$success = false;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $actionType = $_POST['action_type'] ?? 'update_profile';

    if ($actionType === 'change_password') {
        $oldPass = $_POST['old_password'] ?? '';
        $newPass = $_POST['new_password'] ?? '';
        $confirmPass = $_POST['confirm_password'] ?? '';
        $uid = (int)($user['id_user'] ?? 0);

        if ($oldPass === '' || $newPass === '' || $confirmPass === '') {
            $pwErrors[] = 'Semua kolom password wajib diisi.';
        } elseif (strlen($newPass) < 6) {
            $pwErrors[] = 'Password baru minimal terdiri dari 6 karakter.';
        } elseif ($newPass !== $confirmPass) {
            $pwErrors[] = 'Konfirmasi password baru tidak cocok.';
        } else {
            try {
                $stmtCur = $conn->prepare("SELECT password FROM users WHERE id_user = ? LIMIT 1");
                $stmtCur->execute([$uid]);
                $hash = $stmtCur->fetchColumn();
                if (!$hash || !password_verify($oldPass, $hash)) {
                    $pwErrors[] = 'Password saat ini tidak sesuai.';
                } else {
                    $newHash = password_hash($newPass, PASSWORD_DEFAULT);
                    $stmtUpPw = $conn->prepare("UPDATE users SET password = ? WHERE id_user = ?");
                    $stmtUpPw->execute([$newHash, $uid]);
                    $stmtNotifPw = $conn->prepare("
                        INSERT INTO notifications (id_user, judul, pesan, status, created_at)
                        VALUES (?, 'Keamanan Akun', 'Password akun SCconnect kamu baru saja diperbarui.', 'Unread', NOW())
                    ");
                    $stmtNotifPw->execute([$uid]);
                    $pwSuccess = 'Password akun berhasil diperbarui.';
                }
            } catch (Exception $e) {
                $pwErrors[] = 'Terjadi kesalahan saat memperbarui password.';
            }
        }
    } else {
    $nama = trim($_POST['nama'] ?? '');
    $nim = trim($_POST['nim'] ?? '');
    $prodi = trim($_POST['prodi'] ?? '');
    $fakultas = trim($_POST['fakultas'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $bio = trim($_POST['bio'] ?? '');

    if ($nama === '' || $nim === '' || $email === '') {
        $errors[] = 'Nama lengkap, NIM, dan email tidak boleh kosong.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format alamat email tidak valid.';
    } else {
        $uid = (int)($user['id_user'] ?? 1);

        // Cek duplikasi email atau NIM ke pengguna lain
        $stmtCheck = $conn->prepare("SELECT id_user FROM users WHERE (email = ? OR nim = ?) AND id_user != ? LIMIT 1");
        $stmtCheck->execute([$email, $nim, $uid]);
        if ($stmtCheck->fetch()) {
            $errors[] = 'Email atau NIM sudah digunakan oleh pengguna lain.';
        } else {
            try {
                $newFoto = !empty($user['avatar']) ? $user['avatar'] : 'assets/galeri/foto_profil.jpg';

                // Proses upload foto profil jika user memilih gambar baru
                if (!empty($_FILES['foto']['name']) && ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                    $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
                    $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
                    if (!in_array($ext, $allowedExt, true)) {
                        $errors[] = 'Format foto harus JPG, JPEG, PNG, atau WEBP.';
                    } elseif (($_FILES['foto']['size'] ?? 0) > 5 * 1024 * 1024) {
                        $errors[] = 'Ukuran foto maksimal 5 MB.';
                    } else {
                        $avatarDir = dirname(__DIR__) . '/assets/avatars';
                        if (!is_dir($avatarDir)) {
                            mkdir($avatarDir, 0775, true);
                        }
                        $fileName = 'user_' . $uid . '_' . time() . '.' . $ext;
                        $destRel = 'assets/avatars/' . $fileName;
                        if (move_uploaded_file($_FILES['foto']['tmp_name'], dirname(__DIR__) . '/' . $destRel)) {
                            $newFoto = $destRel;
                        } else {
                            $errors[] = 'Gagal mengunggah file foto profil.';
                        }
                    }
                }

                if (empty($errors)) {
                    // Update ke database users menggunakan prepared statements
                    $stmtUpdate = $conn->prepare("
                        UPDATE users
                        SET nama = ?, nim = ?, email = ?, no_hp = ?, prodi = ?, fakultas = ?, bio = ?, foto = ?
                        WHERE id_user = ?
                    ");
                    $stmtUpdate->execute([$nama, $nim, $email, $phone, $prodi, $fakultas, $bio, $newFoto, $uid]);

                    // Simpan atribut pelengkap ke sesi
                    $_SESSION['user_nama'] = $nama;
                    $_SESSION['user_profile']['nama'] = $nama;
                    $_SESSION['user_profile']['nim'] = $nim;
                    $_SESSION['user_profile']['prodi'] = $prodi;
                    $_SESSION['user_profile']['fakultas'] = $fakultas;
                    $_SESSION['user_profile']['email'] = $email;
                    $_SESSION['user_profile']['phone'] = $phone;
                    $_SESSION['user_profile']['bio'] = $bio;
                    $_SESSION['user_profile']['foto'] = $newFoto;

                    // Tambahkan notifikasi pembaruan profil
                    $stmtNotif = $conn->prepare("
                        INSERT INTO notifications (id_user, judul, pesan, status, created_at)
                        VALUES (?, 'Pembaruan Profil', 'Informasi profil akun SCconnect kamu berhasil diperbarui.', 'Unread', NOW())
                    ");
                    $stmtNotif->execute([$uid]);

                    header('Location: profile.php?updated=1');
                    exit;
                }
            } catch (Exception $e) {
                $errors[] = 'Terjadi kesalahan sistem saat memperbarui profil di database.';
            }
        }
    }
    }
}

$title = 'Edit Profile';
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
.avatar-photo-box{cursor:pointer}
.avatar-photo-box:hover .avatar-edit-icon{background:var(--primary);transform:scale(1.08)}
.avatar-edit-icon{transition:.2s}
.avatar-hint{font-size:12px;color:var(--muted);margin:0}
.avatar-center-wrap.highlight .avatar-photo-box img,.avatar-center-wrap.highlight .avatar-edit-icon{box-shadow:0 0 0 4px rgba(143,11,39,.22)}
</style>
</head>
<body>
<?php render_header('Profile'); ?>
<main class="main">
    <div class="content-inner" style="max-width: 950px;">
        <a class="back-pill" href="profile.php">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>

        <div style="margin-bottom: 24px;">
            <h1 class="page-title">Edit Profile</h1>
            <p class="page-subtitle" style="margin-bottom: 0;">Perbarui informasi Profile kamu</p>
        </div>

        <?php if ($errors): ?>
            <div style="background:#fee2e2;color:#991b1b;padding:12px 18px;border-radius:10px;margin-bottom:20px;font-size:14px;">
                <i class="bi bi-exclamation-triangle-fill"></i> <?= h($errors[0]) ?>
            </div>
        <?php endif; ?>

        <div class="edit-profile-card">
            <form method="post" action="edit_profile.php" enctype="multipart/form-data">
                <!-- Avatar Upload Section -->
                <div class="avatar-center-wrap <?= isset($_GET['pick_photo']) ? 'highlight' : '' ?>" id="avatarBox">
                    <label for="avatarInput" class="avatar-photo-box" title="Klik untuk ganti foto profil">
                        <?php $avatarPreviewSrc = user_avatar_url($user['avatar']); ?>
                        <?php if ($avatarPreviewSrc): ?>
                            <img id="avatarPreview" src="<?= h($avatarPreviewSrc) ?>" alt="Foto <?= h($user['nama']) ?>">
                        <?php else: ?>
                            <div id="avatarFallback" style="width:100%;height:100%;border-radius:50%;background:#888;color:#fff;display:grid;place-items:center;font-size:42px;">
                                <i class="bi bi-person-fill"></i>
                            </div>
                            <img id="avatarPreview" src="" alt="Preview Foto" style="display:none;">
                        <?php endif; ?>
                        <span class="avatar-edit-icon" title="Pilih foto baru">
                            <i class="bi bi-camera-fill"></i>
                        </span>
                    </label>
                    <input type="file" id="avatarInput" name="foto" accept="image/png,image/jpeg,image/webp" hidden>
                    <label for="avatarInput" style="font-weight: 700; font-size: 13px; color: var(--text); cursor: pointer;">Edit foto Profile</label>
                    <p class="avatar-hint" id="avatarHint">Tekan ikon kamera untuk memilih foto baru (JPG, PNG, WEBP, maks. 5 MB)</p>
                </div>

                <!-- Form Inputs -->
                <div class="form-grid-2">
                    <div class="form-group">
                        <label for="nama">Nama lengkap</label>
                        <input id="nama" name="nama" value="<?= h($_POST['nama'] ?? $user['nama']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="nim">NIM</label>
                        <input id="nim" name="nim" value="<?= h($_POST['nim'] ?? $user['nim']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="prodi">Program studi</label>
                        <select id="prodi" name="prodi">
                            <?php
                            $prodis = ['Teknik informatika', 'Sistem Informasi', 'Manajemen Informatika', 'Ilmu Komunikasi', 'Manajemen Bisnis'];
                            $curProdi = $_POST['prodi'] ?? $user['prodi'];
                            foreach ($prodis as $p): ?>
                                <option value="<?= h($p) ?>" <?= $curProdi === $p ? 'selected' : '' ?>><?= h($p) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="fakultas">Fakultas</label>
                        <select id="fakultas" name="fakultas">
                            <?php
                            $fakultas_list = ['Fakultas Teknologi Informasi', 'Fakultas Ekonomi & Bisnis', 'Fakultas Ilmu Komunikasi', 'Fakultas Teknik'];
                            $curFak = $_POST['fakultas'] ?? $user['fakultas'];
                            foreach ($fakultas_list as $f): ?>
                                <option value="<?= h($f) ?>" <?= $curFak === $f ? 'selected' : '' ?>><?= h($f) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="email">Email</label>
                        <input id="email" type="email" name="email" value="<?= h($_POST['email'] ?? $user['email']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="phone">Nomor HP</label>
                        <input id="phone" name="phone" value="<?= h($_POST['phone'] ?? $user['phone']) ?>" required>
                    </div>

                    <div class="form-group full-width">
                        <label for="bio">Tentang Saya</label>
                        <textarea id="bio" name="bio" rows="4"><?= h($_POST['bio'] ?? $user['bio']) ?></textarea>
                    </div>
                </div>

                <div class="edit-actions">
                    <a class="secondary-btn" href="profile.php">Batal</a>
                    <button class="primary-btn" type="submit">Simpan Perubahan</button>
                </div>
            </form>
        </div>

        <div class="edit-profile-card" id="keamanan-akun" style="margin-top: 22px;">
            <div style="margin-bottom: 18px;">
                <h2 style="margin:0 0 4px; font-size: 18px; font-weight: 800; color: var(--text);">Keamanan Akun &amp; Ubah Password</h2>
                <p style="margin:0; font-size: 13px; color: var(--muted);">Ganti kata sandi mahasiswa secara berkala untuk menjaga keamanan akunmu.</p>
            </div>
            <?php if ($pwSuccess): ?>
                <div style="background:#dcfce7;color:#166534;padding:12px 18px;border-radius:10px;margin-bottom:16px;font-size:13.5px;font-weight:600;">
                    <i class="bi bi-check-circle-fill"></i> <?= h($pwSuccess) ?>
                </div>
            <?php endif; ?>
            <?php if ($pwErrors): ?>
                <div style="background:#fee2e2;color:#991b1b;padding:12px 18px;border-radius:10px;margin-bottom:16px;font-size:13.5px;font-weight:600;">
                    <i class="bi bi-exclamation-triangle-fill"></i> <?= h($pwErrors[0]) ?>
                </div>
            <?php endif; ?>
            <form method="post" action="edit_profile.php#keamanan-akun">
                <input type="hidden" name="action_type" value="change_password">
                <div class="form-grid-2">
                    <div class="form-group full-width">
                        <label for="old_password">Password Saat Ini</label>
                        <input id="old_password" type="password" name="old_password" placeholder="Masukkan password aktif" required>
                    </div>
                    <div class="form-group">
                        <label for="new_password">Password Baru</label>
                        <input id="new_password" type="password" name="new_password" placeholder="Minimal 6 karakter" minlength="6" required>
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Konfirmasi Password Baru</label>
                        <input id="confirm_password" type="password" name="confirm_password" placeholder="Ulangi password baru" minlength="6" required>
                    </div>
                </div>
                <div class="edit-actions">
                    <button class="primary-btn" type="submit"><i class="bi bi-shield-lock-fill"></i> Perbarui Password</button>
                </div>
            </form>
        </div>
    </div>
</main>

<script>
(() => {
    const input = document.getElementById('avatarInput');
    const preview = document.getElementById('avatarPreview');
    const fallback = document.getElementById('avatarFallback');
    const hint = document.getElementById('avatarHint');

    input?.addEventListener('change', () => {
        const file = input.files && input.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = (e) => {
            if (preview) {
                preview.src = e.target.result;
                preview.style.display = 'block';
            }
            if (fallback) fallback.style.display = 'none';
            if (hint) {
                hint.textContent = 'Foto dipilih: ' + file.name + ' (klik Simpan Perubahan untuk menyimpan)';
                hint.style.color = 'var(--primary)';
                hint.style.fontWeight = '600';
            }
        };
        reader.readAsDataURL(file);
    });
})();
</script>
</body>
</html>
