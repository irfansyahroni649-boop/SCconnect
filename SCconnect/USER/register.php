<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (isset($_SESSION['user_id'])) {
    header('Location: home.php');
    exit;
}

require_once dirname(__DIR__) . '/config/database.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama'] ?? '');
    $nim = trim($_POST['nim'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($nama === '' || $nim === '' || $email === '' || $password === '') {
        $error = 'Nama, NIM, Email, dan Password wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal harus 6 karakter.';
    } elseif ($password !== $confirm) {
        $error = 'Konfirmasi password tidak cocok.';
    } else {
        try {
            // Cek apakah email sudah terdaftar
            $stmt = $conn->prepare("SELECT id_user FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $error = 'Email sudah digunakan oleh akun lain.';
            } else {
                // Cek apakah NIM sudah terdaftar
                $stmt = $conn->prepare("SELECT id_user FROM users WHERE nim = ? LIMIT 1");
                $stmt->execute([$nim]);
                if ($stmt->fetch()) {
                    $error = 'NIM sudah terdaftar dalam sistem.';
                } else {
                    // Hash password dengan password_hash()
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                    // Insert ke tabel users
                    $stmt = $conn->prepare("
                        INSERT INTO users (nama, email, password, nim, no_hp, foto, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $stmt->execute([$nama, $email, $hashedPassword, $nim, $no_hp, 'assets/galeri/foto_profil.jpg']);
                    $newUserId = $conn->lastInsertId();

                    // Buat notifikasi sambutan untuk mahasiswa baru
                    $stmtNotif = $conn->prepare("
                        INSERT INTO notifications (id_user, judul, pesan, status, created_at)
                        VALUES (?, ?, ?, 'Unread', NOW())
                    ");
                    $stmtNotif->execute([
                        $newUserId,
                        'Selamat Datang di SCconnect',
                        'Akun mahasiswa Anda berhasil dibuat! Jelajahi berbagai club dan kegiatan kampus yang tersedia.'
                    ]);

                    header('Location: index.php?registered=1');
                    exit;
                }
            }
        } catch (PDOException $e) {
            $error = 'Gagal mendaftar: ' . $e->getMessage();
        }
    }
}

$title = "Daftar Akun Mahasiswa";
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#ffffff">
    <title><?= htmlspecialchars($title) ?> - SCconnect</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="style.css">
</head>

<body>
    <main class="main-container">
        <nav class="navbar-custom" aria-label="Navigasi utama">
            <a href="home.php" class="logo" aria-label="SCconnect - Beranda">
                <img src="../assets/logo.jpeg" alt="SCconnect">
            </a>
            <div class="menu" id="navigationMenu">
                <a href="home.php">Beranda</a>
                <a href="explore_club.php">Club</a>
                <a href="jadwal.php">Kegiatan</a>
                <a href="index.php">Login User</a>
            </div>
            <div class="nav-right">
                <button type="button" class="theme-button" id="themeToggle" title="Ganti tema"
                    aria-label="Aktifkan tema gelap" aria-pressed="false">
                    <i class="bi bi-moon-stars" aria-hidden="true"></i>
                </button>
                <select class="language" aria-label="Pilih bahasa">
                    <option value="ID">ID</option>
                    <option value="EN">EN</option>
                </select>
                <button type="button" class="mobile-menu-button" id="menuToggle" aria-label="Buka menu navigasi"
                    aria-expanded="false" aria-controls="navigationMenu">
                    <i class="bi bi-list" aria-hidden="true"></i>
                </button>
            </div>
        </nav>

        <section class="content" aria-label="Halaman registrasi SCconnect">
            <div class="photo-section">
                <img src="../assets/main.jpeg" alt="Kegiatan mahasiswa SCconnect">
                <div class="photo-overlay" aria-hidden="true"></div>
            </div>
            <div class="login-section">
                <div class="login-card" style="max-width: 460px;">
                    <div class="login-heading">
                        <h1>Daftar Akun Mahasiswa</h1>
                        <p class="subtitle">Buat akun untuk bergabung dengan club & kegiatan SCconnect.</p>
                    </div>

                    <?php if ($error): ?>
                        <div style="background: #fee2e2; border-left: 4px solid #ef4444; color: #991b1b; padding: 12px 14px; border-radius: 8px; margin-bottom: 18px; font-size: 13px;">
                            <i class="bi bi-exclamation-circle-fill" style="margin-right: 6px;"></i><?= htmlspecialchars($error) ?>
                        </div>
                    <?php endif; ?>

                    <form id="registerForm" method="POST" action="register.php">
                        <div class="form-group">
                            <label for="nama">Nama Lengkap</label>
                            <div class="input-box">
                                <i class="bi bi-person" aria-hidden="true"></i>
                                <input type="text" id="nama" name="nama" placeholder="Masukkan nama lengkap"
                                    value="<?= htmlspecialchars($_POST['nama'] ?? '') ?>" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="nim">NIM (Nomor Induk Mahasiswa)</label>
                            <div class="input-box">
                                <i class="bi bi-card-text" aria-hidden="true"></i>
                                <input type="text" id="nim" name="nim" placeholder="Contoh: 1124573873"
                                    value="<?= htmlspecialchars($_POST['nim'] ?? '') ?>" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="email">Email Mahasiswa</label>
                            <div class="input-box">
                                <i class="bi bi-envelope" aria-hidden="true"></i>
                                <input type="email" id="email" name="email" placeholder="nama@student.horizon.ac.id"
                                    value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="no_hp">Nomor HP / WhatsApp</label>
                            <div class="input-box">
                                <i class="bi bi-telephone" aria-hidden="true"></i>
                                <input type="text" id="no_hp" name="no_hp" placeholder="08xxxxxxxxxx"
                                    value="<?= htmlspecialchars($_POST['no_hp'] ?? '') ?>">
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="password">Password</label>
                            <div class="input-box">
                                <i class="bi bi-lock" aria-hidden="true"></i>
                                <input type="password" id="password" name="password" placeholder="Minimal 6 karakter" required>
                                <button type="button" class="password-toggle" id="togglePassword"
                                    title="Tampilkan password" aria-label="Tampilkan password" aria-pressed="false">
                                    <i class="bi bi-eye-slash" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="confirm_password">Konfirmasi Password</label>
                            <div class="input-box">
                                <i class="bi bi-shield-check" aria-hidden="true"></i>
                                <input type="password" id="confirm_password" name="confirm_password" placeholder="Ulangi password" required>
                            </div>
                        </div>

                        <button type="submit" class="btn-login" style="margin-top: 15px;">
                            <span>Daftar Sekarang</span>
                            <i class="bi bi-arrow-right"></i>
                        </button>
                    </form>

                    <div class="register" style="margin-top: 20px;">
                        <span>Sudah punya akun?</span>
                        <a href="index.php">Masuk di sini</a>
                    </div>
                </div>
            </div>
        </section>
    </main>
    <script>
        const password = document.getElementById('password');
        const togglePassword = document.getElementById('togglePassword');
        togglePassword.addEventListener('click', () => {
            const visible = password.type === 'password';
            password.type = visible ? 'text' : 'password';
            togglePassword.querySelector('i').className = visible ? 'bi bi-eye' : 'bi bi-eye-slash';
        });

        const themeToggle = document.getElementById('themeToggle');
        const applyTheme = (dark) => {
            document.body.classList.toggle('dark-theme', dark);
            themeToggle.querySelector('i').className = dark ? 'bi bi-sun' : 'bi bi-moon-stars';
        };
        applyTheme(localStorage.getItem('scconnect-theme') === 'dark');
        themeToggle.addEventListener('click', () => {
            const dark = !document.body.classList.contains('dark-theme');
            applyTheme(dark);
            localStorage.setItem('scconnect-theme', dark ? 'dark' : 'light');
        });
    </script>
</body>

</html>

