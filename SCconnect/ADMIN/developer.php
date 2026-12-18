<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/developer.php';

function dev_h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

if (isset($_GET['lock'])) {
    unset($_SESSION['dev_unlocked']);
    header('Location: developer.php?locked=1');
    exit;
}

$error = '';
$success = '';

if (isset($_GET['locked'])) {
    $success = 'Sesi Developer telah dikunci kembali.';
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['unlock_dev'])) {
    $inputKey = trim($_POST['dev_key'] ?? '');
    if ($inputKey !== '' && hash_equals(DEVELOPER_ACCESS_KEY, $inputKey)) {
        $_SESSION['dev_unlocked'] = true;
        $success = 'Akses Developer aktif! Anda dapat membuat dan mengelola akun Admin CSDL serta Admin Ketua Club.';
    } else {
        $error = 'Kunci Akses Developer tidak valid.';
    }
}

$isUnlocked = !empty($_SESSION['dev_unlocked']);

if ($isUnlocked) {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['create_admin'])) {
        $nama = trim($_POST['nama_admin'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $roleType = ($_POST['role_type'] ?? 'ketua') === 'csdl' ? 'csdl' : 'ketua';
        $jabatan = trim($_POST['jabatan'] ?? ($roleType === 'csdl' ? 'Admin CSDL' : 'Ketua Club'));
        $idClub = ($roleType === 'ketua' && !empty($_POST['id_club'])) ? (int)$_POST['id_club'] : null;

        if ($nama === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            $error = 'Nama admin, email valid, dan sandi minimal 6 karakter wajib diisi.';
        } elseif ($roleType === 'ketua' && !$idClub) {
            $error = 'Admin Ketua Club wajib dihubungkan ke salah satu Club.';
        } else {
            try {
                $chk = $conn->prepare("SELECT id_admin FROM admins WHERE email = ? LIMIT 1");
                $chk->execute([$email]);
                if ($chk->fetch()) {
                    $error = 'Email admin tersebut sudah terdaftar.';
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $conn->prepare("
                        INSERT INTO admins (nama_admin, email, password, role_type, jabatan, id_club, foto, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, 'assets/galeri/foto_profil.jpg', NOW())
                    ")->execute([$nama, $email, $hash, $roleType, $jabatan, $idClub]);
                    $success = "Akun " . ($roleType === 'csdl' ? 'Admin CSDL' : 'Admin Ketua Club') . " '{$nama}' ({$email}) berhasil dibuat oleh Developer!";
                }
            } catch (Exception $e) {
                $error = 'Gagal membuat akun admin: ' . $e->getMessage();
            }
        }
    }

    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['update_admin_cred'])) {
        $idAdmin = (int)($_POST['id_admin'] ?? 0);
        $emailBaru = trim($_POST['email'] ?? '');
        $sandiBaru = $_POST['new_password'] ?? '';
        $roleType = ($_POST['role_type'] ?? 'ketua') === 'csdl' ? 'csdl' : 'ketua';
        $idClub = ($roleType === 'ketua' && !empty($_POST['id_club'])) ? (int)$_POST['id_club'] : null;

        if ($idAdmin <= 0 || !filter_var($emailBaru, FILTER_VALIDATE_EMAIL)) {
            $error = 'ID admin dan format email valid wajib diisi.';
        } elseif ($roleType === 'ketua' && !$idClub) {
            $error = 'Akun Admin Ketua Club wajib memiliki Club yang dipegang.';
        } else {
            try {
                $chk = $conn->prepare("SELECT id_admin FROM admins WHERE email = ? AND id_admin != ? LIMIT 1");
                $chk->execute([$emailBaru, $idAdmin]);
                if ($chk->fetch()) {
                    $error = 'Email tersebut sudah digunakan oleh akun admin lain.';
                } else {
                    $jabatan = $roleType === 'csdl' ? 'Admin CSDL' : 'Ketua Club';
                    if ($sandiBaru !== '') {
                        if (strlen($sandiBaru) < 6) {
                            throw new Exception('Sandi baru minimal 6 karakter.');
                        }
                        $hash = password_hash($sandiBaru, PASSWORD_DEFAULT);
                        $conn->prepare("UPDATE admins SET email = ?, password = ?, role_type = ?, jabatan = ?, id_club = ? WHERE id_admin = ?")
                             ->execute([$emailBaru, $hash, $roleType, $jabatan, $idClub, $idAdmin]);
                    } else {
                        $conn->prepare("UPDATE admins SET email = ?, role_type = ?, jabatan = ?, id_club = ? WHERE id_admin = ?")
                             ->execute([$emailBaru, $roleType, $jabatan, $idClub, $idAdmin]);
                    }
                    $success = "Kredensial login Admin #{$idAdmin} berhasil diperbarui oleh Developer!";
                }
            } catch (Exception $e) {
                $error = 'Gagal memperbarui kredensial: ' . $e->getMessage();
            }
        }
    }

    if (isset($_GET['delete_admin'])) {
        $delId = (int)$_GET['delete_admin'];
        $totalAdmins = (int)$conn->query("SELECT COUNT(*) FROM admins")->fetchColumn();
        if ($totalAdmins <= 1) {
            $error = 'Minimal harus ada 1 akun Admin aktif di sistem.';
        } else {
            $conn->prepare("DELETE FROM admins WHERE id_admin = ?")->execute([$delId]);
            $success = 'Akun admin berhasil dihapus.';
        }
    }
}

$allClubs = $conn->query("SELECT id_club, nama_club FROM clubs ORDER BY nama_club ASC")->fetchAll();
$allAdmins = $conn->query("
    SELECT a.*, c.nama_club
    FROM admins a
    LEFT JOIN clubs c ON a.id_club = c.id_club
    ORDER BY a.role_type ASC, a.id_admin ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Developer Console - Kredensial Admin SCconnect</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <style>
        :root { --primary:#800020; --primary-dark:#570018; --soft:#F5E8EC; --bg:#F5F5F7; --surface:#FFFFFF; --text:#333333; --muted:#6E6569; --border:#E5DADF; }
        * { box-sizing:border-box; }
        body { margin:0; background:var(--bg); color:var(--text); font-family:'Plus Jakarta Sans',Arial,sans-serif; }
        a { color:inherit; text-decoration:none; }
        button, input, select { font:inherit; }
        .dev-top { height:72px; background:var(--surface); border-bottom:1px solid var(--border); padding:0 28px; display:flex; align-items:center; justify-content:space-between; gap:16px; position:sticky; top:0; z-index:20; }
        .dev-brand { display:flex; align-items:center; gap:12px; }
        .dev-brand img { height:38px; object-fit:contain; }
        .dev-pill { display:inline-flex; align-items:center; gap:6px; background:#14161f; color:#fff; padding:5px 12px; border-radius:999px; font-size:11px; font-weight:800; letter-spacing:.4px; }
        .dev-wrap { max-width:1180px; margin:28px auto; padding:0 20px 50px; }
        .dev-card { background:var(--surface); border:1px solid var(--border); border-radius:16px; padding:24px; box-shadow:0 4px 16px rgba(20,20,30,.04); margin-bottom:22px; }
        .dev-btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; padding:10px 18px; border-radius:10px; border:0; font-size:13px; font-weight:700; cursor:pointer; transition:.2s; }
        .dev-btn-primary { background:var(--primary); color:#fff; }
        .dev-btn-primary:hover { background:var(--primary-dark); }
        .dev-btn-dark { background:#14161f; color:#fff; }
        .dev-btn-outline { background:transparent; border:1.5px solid var(--border); color:var(--text); }
        .dev-btn-outline:hover { border-color:var(--primary); color:var(--primary); background:var(--soft); }
        .dev-btn-danger { background:#dc2626; color:#fff; padding:7px 12px; font-size:12px; }
        .dev-alert { padding:12px 16px; border-radius:10px; font-size:13px; font-weight:600; margin-bottom:18px; display:flex; align-items:center; gap:10px; }
        .dev-alert.ok { background:#ecfdf5; border-left:4px solid #10b981; color:#065f46; }
        .dev-alert.err { background:#fee2e2; border-left:4px solid #ef4444; color:#991b1b; }
        .dev-grid { display:grid; grid-template-columns:1fr 1.55fr; gap:22px; align-items:start; }
        .dev-field { display:flex; flex-direction:column; gap:6px; margin-bottom:12px; }
        .dev-field label { font-size:12px; font-weight:700; }
        .dev-field input, .dev-field select { padding:10px 12px; border:1px solid var(--border); border-radius:10px; font-size:13px; width:100%; }
        .dev-table { width:100%; border-collapse:collapse; font-size:13px; }
        .dev-table th, .dev-table td { padding:11px 12px; border-bottom:1px solid var(--border); text-align:left; vertical-align:top; }
        .dev-table th { background:#f8f8fb; font-size:11.5px; color:var(--muted); text-transform:uppercase; }
        .role-tag { display:inline-block; padding:3px 9px; border-radius:999px; font-size:10.5px; font-weight:800; }
        .role-tag.csdl { background:#ede9fe; color:#5b21b6; }
        .role-tag.ketua { background:#fff1f3; color:#a20c2c; }
        @media(max-width:920px) { .dev-grid { grid-template-columns:1fr; } }
    </style>
</head>
<body>
<header class="dev-top">
    <div class="dev-brand">
        <a href="../USER/index.php"><img src="../assets/logo.jpeg" alt="SCconnect"></a>
        <span class="dev-pill"><i class="bi bi-terminal-fill"></i> DEVELOPER ONLY</span>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a href="../ADMIN/login.php" class="dev-btn dev-btn-outline"><i class="bi bi-person-badge"></i> Login Admin Ketua</a>
        <a href="../ADMIN_CSDL/login.php" class="dev-btn dev-btn-outline"><i class="bi bi-building-lock"></i> Login Admin CSDL</a>
        <?php if ($isUnlocked): ?>
            <a href="developer.php?lock=1" class="dev-btn dev-btn-dark"><i class="bi bi-lock-fill"></i> Kunci Sesi Developer</a>
        <?php endif; ?>
    </div>
</header>

<main class="dev-wrap">
    <?php if ($success): ?>
        <div class="dev-alert ok"><i class="bi bi-check-circle-fill"></i> <?= dev_h($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="dev-alert err"><i class="bi bi-exclamation-triangle-fill"></i> <?= dev_h($error) ?></div>
    <?php endif; ?>

    <?php if (!$isUnlocked): ?>
        <section class="dev-card" style="max-width:480px;margin:40px auto;">
            <span class="dev-pill" style="margin-bottom:12px;"><i class="bi bi-shield-lock-fill"></i> Akses Khusus Developer</span>
            <h1 style="margin:0 0 8px;font-size:22px;font-weight:800;">Kelola Email &amp; Sandi Admin</h1>
            <p style="margin:0 0 18px;font-size:13px;color:var(--muted);line-height:1.6;">
                Hanya <strong>Developer</strong> yang dapat membuat akun, menentukan email login, mengatur sandi, dan menetapkan Club untuk <strong>Admin Ketua Club</strong> maupun <strong>Admin CSDL</strong>.
            </p>
            <form method="POST" action="developer.php">
                <input type="hidden" name="unlock_dev" value="1">
                <div class="dev-field">
                    <label for="dev_key">Developer Access Key</label>
                    <input type="password" id="dev_key" name="dev_key" placeholder="Masukkan kunci akses developer..." required autofocus>
                </div>
                <button type="submit" class="dev-btn dev-btn-primary" style="width:100%;">
                    <i class="bi bi-unlock-fill"></i> Buka Console Developer
                </button>
            </form>
            <p style="margin:14px 0 0;font-size:11.5px;color:var(--muted);">
                Kunci akses dikonfigurasi di file <code>config/developer.php</code>.
            </p>
        </section>
    <?php else: ?>
        <div style="margin-bottom:18px;">
            <h1 style="margin:0 0 4px;font-size:24px;font-weight:800;">Console Khusus Developer</h1>
            <p style="margin:0;font-size:13px;color:var(--muted);">Buat email &amp; sandi untuk Admin Ketua Club (terkunci 1 club) dan Admin CSDL (pengelola seluruh club).</p>
        </div>

        <div class="dev-grid">
            <!-- Form Buat Akun Admin Baru -->
            <section class="dev-card">
                <h2 style="margin:0 0 6px;font-size:17px;font-weight:800;">
                    <i class="bi bi-person-plus-fill" style="color:var(--primary);margin-right:6px;"></i>Buat Akun Admin Baru
                </h2>
                <p style="margin:0 0 14px;font-size:12.5px;color:var(--muted);">Pilih peran Admin Ketua Club atau Admin CSDL, lalu tetapkan email dan sandinya.</p>

                <form method="POST" action="developer.php">
                    <input type="hidden" name="create_admin" value="1">
                    <div class="dev-field">
                        <label>Peran Admin</label>
                        <select name="role_type" id="createRoleType" onchange="toggleClubField()">
                            <option value="ketua">Admin Ketua Club (Hanya 1 Club)</option>
                            <option value="csdl">Admin CSDL (Semua Club)</option>
                        </select>
                    </div>
                    <div class="dev-field" id="createClubWrap">
                        <label>Club yang Dikelola (Khusus Admin Ketua)</label>
                        <select name="id_club" id="createClubSelect">
                            <option value="">-- Pilih Club --</option>
                            <?php foreach ($allClubs as $c): ?>
                                <option value="<?= (int)$c['id_club'] ?>"><?= dev_h($c['nama_club']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="dev-field">
                        <label>Nama Admin / Ketua</label>
                        <input type="text" name="nama_admin" required placeholder="Contoh: Martiz">
                    </div>
                    <div class="dev-field">
                        <label>Email Login Admin</label>
                        <input type="email" name="email" required placeholder="ketua.kempo@scconnect.ac.id">
                    </div>
                    <div class="dev-field">
                        <label>Sandi Login Admin (min. 6 karakter)</label>
                        <input type="password" name="password" required minlength="6" placeholder="Buat sandi admin...">
                    </div>
                    <div class="dev-field">
                        <label>Label Jabatan</label>
                        <input type="text" name="jabatan" id="createJabatan" value="Ketua Club" placeholder="Ketua Club / Admin CSDL">
                    </div>
                    <button type="submit" class="dev-btn dev-btn-primary" style="width:100%;margin-top:4px;">
                        <i class="bi bi-check-circle-fill"></i> Buat Akun &amp; Sandi Admin
                    </button>
                </form>
            </section>

            <!-- Daftar Admin & Reset Email/Sandi -->
            <section class="dev-card">
                <h2 style="margin:0 0 6px;font-size:17px;font-weight:800;">Daftar Akun Admin (<?= count($allAdmins) ?>)</h2>
                <p style="margin:0 0 14px;font-size:12.5px;color:var(--muted);">Kelola email, peran, club yang dipegang, serta reset sandi masing-masing akun.</p>

                <div style="overflow-x:auto;">
                    <table class="dev-table">
                        <thead>
                            <tr>
                                <th>Admin</th>
                                <th>Kredensial, Peran &amp; Reset Sandi</th>
                                <th>Hapus</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allAdmins as $adm):
                                $isCsdl = ($adm['role_type'] ?? 'ketua') === 'csdl';
                            ?>
                                <tr>
                                    <td>
                                        <strong><?= dev_h($adm['nama_admin']) ?></strong><br>
                                        <span class="role-tag <?= $isCsdl ? 'csdl' : 'ketua' ?>">
                                            <?= $isCsdl ? 'ADMIN CSDL' : 'KETUA CLUB' ?>
                                        </span><br>
                                        <small style="color:var(--primary);font-weight:700;"><?= $isCsdl ? 'Semua Club' : dev_h($adm['nama_club'] ?: 'Belum dipilih') ?></small>
                                    </td>
                                    <td>
                                        <form method="POST" action="developer.php" style="display:grid;gap:6px;">
                                            <input type="hidden" name="update_admin_cred" value="1">
                                            <input type="hidden" name="id_admin" value="<?= (int)$adm['id_admin'] ?>">
                                            <input type="email" name="email" value="<?= dev_h($adm['email']) ?>" required style="padding:7px 10px;border:1px solid var(--border);border-radius:8px;font-size:12px;">
                                            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                                <select name="role_type" style="padding:7px 8px;border:1px solid var(--border);border-radius:8px;font-size:12px;">
                                                    <option value="ketua" <?= !$isCsdl ? 'selected' : '' ?>>Admin Ketua</option>
                                                    <option value="csdl" <?= $isCsdl ? 'selected' : '' ?>>Admin CSDL</option>
                                                </select>
                                                <select name="id_club" style="flex:1;min-width:130px;padding:7px 8px;border:1px solid var(--border);border-radius:8px;font-size:12px;">
                                                    <option value="">-- Pilih Club (untuk Ketua) --</option>
                                                    <?php foreach ($allClubs as $c): ?>
                                                        <option value="<?= (int)$c['id_club'] ?>" <?= ((int)($adm['id_club'] ?? 0) === (int)$c['id_club']) ? 'selected' : '' ?>><?= dev_h($c['nama_club']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="password" name="new_password" placeholder="Sandi baru (opsional)" style="flex:1;min-width:140px;padding:7px 10px;border:1px solid var(--border);border-radius:8px;font-size:12px;">
                                            </div>
                                            <button type="submit" class="dev-btn dev-btn-outline" style="padding:6px 12px;font-size:12px;">
                                                <i class="bi bi-key-fill"></i> Simpan Perubahan Kredensial
                                            </button>
                                        </form>
                                    </td>
                                    <td>
                                        <a href="developer.php?delete_admin=<?= (int)$adm['id_admin'] ?>" class="dev-btn dev-btn-danger" onclick="return confirm('Hapus akun admin <?= dev_h($adm['nama_admin']) ?>?')">
                                            <i class="bi bi-trash"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <script>
            function toggleClubField() {
                const role = document.getElementById('createRoleType').value;
                const wrap = document.getElementById('createClubWrap');
                const jab = document.getElementById('createJabatan');
                if (role === 'csdl') {
                    wrap.style.display = 'none';
                    jab.value = 'Admin CSDL';
                } else {
                    wrap.style.display = 'flex';
                    jab.value = 'Ketua Club';
                }
            }
            toggleClubField();
        </script>
    <?php endif; ?>
</main>
</body>
</html>
