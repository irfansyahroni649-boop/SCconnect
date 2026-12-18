<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Jika sudah login, langsung ke home.php
if (isset($_SESSION['user_id'])) {
    header('Location: home.php');
    exit;
}

require_once dirname(__DIR__) . '/config/database.php';

$error = '';
$success = '';

if (isset($_GET['registered'])) {
    $success = 'Registrasi berhasil! Silakan masuk dengan akun Anda.';
}

if (isset($_GET['logout'])) {
    $success = 'Anda telah berhasil keluar.';
}

if (isset($_GET['auth']) && $_GET['auth'] === 'required') {
    $error = 'Silakan masuk dengan akun mahasiswa Anda terlebih dahulu untuk mengakses halaman tersebut.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($login === '' || $password === '') {
        $error = 'Silakan masukkan NIM/Email dan password Anda.';
    } else {
        try {
            $stmt = $conn->prepare("SELECT * FROM users WHERE email = ? OR nim = ? LIMIT 1");
            $stmt->execute([$login, $login]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                // Set sesi login user
                $_SESSION['user_id'] = $user['id_user'];
                $_SESSION['user_nama'] = $user['nama'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_nim'] = $user['nim'];
                $_SESSION['user_role'] = 'Mahasiswa';

                header('Location: home.php');
                exit;
            } else {
                $error = 'NIM/Email atau password salah. Silakan coba lagi.';
            }
        } catch (PDOException $e) {
            $error = 'Terjadi kesalahan sistem. Silakan coba beberapa saat lagi.';
        }
    }
}

$title = "Pengguna Masuk";
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#ffffff">
    <title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?> - SCconnect</title>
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
                <a href="absen.php">Absensi</a>
                <a href="register.php">Daftar Akun</a>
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

        <section class="content" aria-label="Halaman masuk SCconnect">
            <div class="photo-section">
                <img src="../assets/main.jpeg" alt="Kegiatan mahasiswa SCconnect">
                <div class="photo-overlay" aria-hidden="true"></div>
            </div>
            <div class="login-section">
                <div class="login-card">
                    <div class="role-tabs-auth" style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:18px;">
                        <a href="index.php" style="text-align:center;padding:8px 6px;border-radius:10px;font-size:11.5px;font-weight:700;border:1.5px solid #800020;background:#F5E8EC;color:#800020;text-decoration:none;">Login User</a>
                        <a href="../ADMIN/login.php" style="text-align:center;padding:8px 6px;border-radius:10px;font-size:11.5px;font-weight:700;border:1px solid #e5dadf;background:#F5F5F7;color:#333333;text-decoration:none;">Admin Ketua</a>
                        <a href="../ADMIN_CSDL/login.php" style="text-align:center;padding:8px 6px;border-radius:10px;font-size:11.5px;font-weight:700;border:1px solid #e5dadf;background:#F5F5F7;color:#333333;text-decoration:none;">Admin CSDL</a>
                    </div>
                    <div class="login-heading">
                        <h1>Login sebagai User</h1>
                        <p class="subtitle">Masuk untuk mulai menjelajahi club dan kegiatan kampus.</p>
                    </div>

                    <?php if ($error): ?>
                        <div style="background: #fee2e2; border-left: 4px solid #ef4444; color: #991b1b; padding: 12px 14px; border-radius: 8px; margin-bottom: 18px; font-size: 13px;">
                            <i class="bi bi-exclamation-circle-fill" style="margin-right: 6px;"></i><?= htmlspecialchars($error) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($success): ?>
                        <div style="background: #ecfdf5; border-left: 4px solid #10b981; color: #065f46; padding: 12px 14px; border-radius: 8px; margin-bottom: 18px; font-size: 13px;">
                            <i class="bi bi-check-circle-fill" style="margin-right: 6px;"></i><?= htmlspecialchars($success) ?>
                        </div>
                    <?php endif; ?>

                    <form id="loginForm" method="POST" action="index.php">
                        <div class="form-group">
                            <label for="email">NIM atau Email</label>
                            <div class="input-box">
                                <i class="bi bi-person" aria-hidden="true"></i>
                                <input type="text" id="email" name="email" placeholder="Masukkan NIM atau Email"
                                    value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" autocomplete="username" required>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="password">Password</label>
                            <div class="input-box">
                                <i class="bi bi-lock" aria-hidden="true"></i>
                                <input type="password" id="password" name="password" placeholder="Masukkan password"
                                    autocomplete="current-password" required>
                                <button type="button" class="password-toggle" id="togglePassword"
                                    title="Tampilkan password" aria-label="Tampilkan password" aria-pressed="false">
                                    <i class="bi bi-eye-slash" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                        <div class="login-options">
                            <label for="remember" class="remember">
                                <input type="checkbox" id="remember" name="remember">
                                <span>Ingat saya</span>
                            </label>
                            <a href="javascript:void(0)" onclick="alert('Untuk reset password akun mahasiswa, silakan hubungi Admin CSDL (csdl@scconnect.ac.id) atau datang ke sekretariat Student Club.')" class="forgot-password">Lupa password?</a>
                        </div>
                        <button type="submit" class="btn-login">
                            <span>Masuk</span>
                            <i class="bi bi-arrow-right"></i>
                        </button>
                    </form>
                    <div class="or"><span>Atau</span></div>
                    <a href="register.php" class="btn-google" style="text-decoration:none;">
                        <i class="bi bi-person-plus-fill" style="color:var(--primary);font-size:17px;" aria-hidden="true"></i>
                        <span>Buat Akun Mahasiswa Baru</span>
                    </a>
                    <div class="register">
                        <span>Belum punya akun?</span>
                        <a href="register.php">Daftar sekarang</a>
                    </div>
                    <div style="text-align: center; margin-top: 14px; display:flex; justify-content:center; gap:14px; flex-wrap:wrap;">
                        <a href="../ADMIN/login.php" style="font-size: 12px; color: var(--muted, #888); text-decoration: underline;">
                            <i class="bi bi-person-badge"></i> Login Admin Ketua Club
                        </a>
                        <a href="../ADMIN_CSDL/login.php" style="font-size: 12px; color: var(--muted, #888); text-decoration: underline;">
                            <i class="bi bi-building-lock"></i> Login Admin CSDL
                        </a>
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
            togglePassword.setAttribute('aria-pressed', String(visible));
            togglePassword.setAttribute('aria-label', visible ? 'Sembunyikan password' : 'Tampilkan password');
            togglePassword.title = visible ? 'Sembunyikan password' : 'Tampilkan password';
        });

        const themeToggle = document.getElementById('themeToggle');
        const applyTheme = (dark) => {
            document.body.classList.toggle('dark-theme', dark);
            themeToggle.querySelector('i').className = dark ? 'bi bi-sun' : 'bi bi-moon-stars';
            themeToggle.setAttribute('aria-pressed', String(dark));
            themeToggle.setAttribute('aria-label', dark ? 'Aktifkan tema terang' : 'Aktifkan tema gelap');
            document.querySelector('meta[name="theme-color"]').content = dark ? '#141519' : '#ffffff';
        };
        applyTheme(localStorage.getItem('scconnect-theme') === 'dark');
        themeToggle.addEventListener('click', () => {
            const dark = !document.body.classList.contains('dark-theme');
            applyTheme(dark);
            localStorage.setItem('scconnect-theme', dark ? 'dark' : 'light');
        });

        const menuToggle = document.getElementById('menuToggle');
        const navigationMenu = document.getElementById('navigationMenu');
        menuToggle.addEventListener('click', () => {
            const open = navigationMenu.classList.toggle('menu-open');
            menuToggle.setAttribute('aria-expanded', String(open));
            menuToggle.setAttribute('aria-label', open ? 'Tutup menu navigasi' : 'Buka menu navigasi');
            menuToggle.querySelector('i').className = open ? 'bi bi-x-lg' : 'bi bi-list';
        });
        navigationMenu.querySelectorAll('a').forEach(link => link.addEventListener('click', () => {
            navigationMenu.classList.remove('menu-open');
            menuToggle.setAttribute('aria-expanded', 'false');
            menuToggle.querySelector('i').className = 'bi bi-list';
        }));
    </script>
</body>

</html>
