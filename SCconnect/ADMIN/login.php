<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (isset($_SESSION['ketua_admin_id'])) {
    header('Location: dashboard.php');
    exit;
}

require_once dirname(__DIR__) . '/config/database.php';

$error = '';
$success = '';
if (isset($_GET['logout'])) {
    $success = 'Anda berhasil keluar dari Portal Admin Ketua Club.';
}
if (isset($_GET['error']) && $_GET['error'] === 'no_club') {
    $error = 'Akun Ketua Club belum terhubung ke club manapun. Hubungi Developer untuk menetapkan club Anda.';
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Email dan password Admin Ketua Club wajib diisi.';
    } else {
        try {
            $stmt = $conn->prepare("SELECT * FROM admins WHERE email = ? AND role_type = 'ketua' LIMIT 1");
            $stmt->execute([$email]);
            $admin = $stmt->fetch();

            if ($admin && password_verify($password, $admin['password'])) {
                if (empty($admin['id_club'])) {
                    $error = 'Akun ini belum ditetapkan ke Club manapun oleh Developer.';
                } else {
                    $_SESSION['ketua_admin_id'] = (int)$admin['id_admin'];
                    $_SESSION['ketua_admin_nama'] = $admin['nama_admin'];
                    $_SESSION['ketua_admin_email'] = $admin['email'];
                    $_SESSION['ketua_admin_jabatan'] = $admin['jabatan'] ?: 'Ketua Club';
                    $_SESSION['ketua_club_id'] = (int)$admin['id_club'];

                    header('Location: dashboard.php');
                    exit;
                }
            } else {
                $error = 'Email/password salah atau akun ini bukan Admin Ketua Club.';
            }
        } catch (PDOException $e) {
            $error = 'Kesalahan database: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin Ketua Club - SCconnect</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../USER/style.css">
    <style>
        .admin-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #800020;
            color: #fff;
            padding: 5px 13px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            margin-bottom: 10px;
        }
        .role-switcher {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
            margin-bottom: 18px;
        }
        .role-pill {
            text-align: center;
            padding: 8px 6px;
            border-radius: 10px;
            font-size: 11.5px;
            font-weight: 700;
            border: 1px solid #E5DADF;
            color: #333333;
            text-decoration: none;
            background: #F5F5F7;
        }
        .role-pill.active {
            background: #F5E8EC;
            border-color: #800020;
            color: #800020;
        }
    </style>
</head>
<body>
    <main class="main-container">
        <nav class="navbar-custom" aria-label="Navigasi utama">
            <a href="../USER/home.php" class="logo" aria-label="SCconnect - Beranda">
                <img src="../assets/logo.jpeg" alt="SCconnect">
            </a>
            <div class="menu" id="navigationMenu">
                <a href="../USER/index.php">Login User</a>
                <a href="login.php" style="color:var(--primary);font-weight:800;">Login Admin Ketua</a>
                <a href="../ADMIN_CSDL/login.php">Login Admin CSDL</a>
            </div>
        </nav>

        <section class="content" aria-label="Halaman login admin ketua club SCconnect">
            <div class="photo-section">
                <img src="../assets/main.jpeg" alt="Kegiatan mahasiswa SCconnect">
                <div class="photo-overlay" aria-hidden="true"></div>
            </div>
            <div class="login-section">
                <div class="login-card">
                    <div class="role-switcher">
                        <a class="role-pill" href="../USER/index.php">Login User</a>
                        <a class="role-pill active" href="login.php">Admin Ketua</a>
                        <a class="role-pill" href="../ADMIN_CSDL/login.php">Admin CSDL</a>
                    </div>

                    <div class="login-heading">
                        <span class="admin-badge"><i class="bi bi-person-badge-fill"></i> Portal Ketua Club</span>
                        <h1>Login Admin Ketua</h1>
                        <p class="subtitle">Masuk untuk mengelola klub, absensi, event, dan anggota klub kamu sendiri.</p>
                    </div>

                    <div style="background:#F5E8EC;border:1px solid #E5C4CE;color:#570018;padding:10px 13px;border-radius:10px;margin-bottom:16px;font-size:12px;line-height:1.5;">
                        <i class="bi bi-info-circle-fill" style="margin-right:5px;"></i>
                        Email dan sandi Admin Ketua Club dibuat secara khusus oleh <strong>Developer</strong>.
                    </div>

                    <?php if ($error): ?>
                        <div style="background: #fee2e2; border-left: 4px solid #ef4444; color: #991b1b; padding: 12px 14px; border-radius: 8px; margin-bottom: 18px; font-size: 13px;">
                            <i class="bi bi-exclamation-circle-fill" style="margin-right: 6px;"></i><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div style="background: #ecfdf5; border-left: 4px solid #10b981; color: #065f46; padding: 12px 14px; border-radius: 8px; margin-bottom: 18px; font-size: 13px;">
                            <i class="bi bi-check-circle-fill" style="margin-right: 6px;"></i><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="login.php">
                        <div class="form-group">
                            <label for="email">Email Admin Ketua</label>
                            <div class="input-box">
                                <i class="bi bi-envelope" aria-hidden="true"></i>
                                <input type="email" id="email" name="email" placeholder="Masukkan email ketua dari Developer"
                                    value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="password">Password</label>
                            <div class="input-box">
                                <i class="bi bi-lock" aria-hidden="true"></i>
                                <input type="password" id="password" name="password" placeholder="Masukkan password ketua club" required>
                                <button type="button" class="password-toggle" id="togglePassword" title="Tampilkan password" aria-label="Tampilkan password">
                                    <i class="bi bi-eye-slash" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <button type="submit" class="btn-login" style="margin-top: 10px;">
                            <span>Masuk ke Dashboard Ketua</span>
                            <i class="bi bi-arrow-right"></i>
                        </button>
                    </form>

                    <div style="margin-top: 22px; display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
                        <a href="../USER/index.php" style="color: var(--primary); font-size: 13px; font-weight: 700; text-decoration: none;">
                            <i class="bi bi-arrow-left"></i> Portal Mahasiswa
                        </a>
                        <a href="developer.php" style="color: #14161f; font-size: 12px; font-weight: 700; text-decoration: none; background:#f3f4f6; padding:6px 12px; border-radius:8px; border:1px solid #e5e7eb;">
                            <i class="bi bi-terminal-fill"></i> Fitur Khusus Developer
                        </a>
                    </div>
                </div>
            </div>
        </section>
    </main>
    <script>
        const pw = document.getElementById('password');
        const tgl = document.getElementById('togglePassword');
        tgl?.addEventListener('click', () => {
            const v = pw.type === 'password';
            pw.type = v ? 'text' : 'password';
            tgl.querySelector('i').className = v ? 'bi bi-eye' : 'bi bi-eye-slash';
        });
    </script>
</body>
</html>
