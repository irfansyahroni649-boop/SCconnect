<?php
// ADMIN/common_admin.php - Layout & Auth Guard khusus Admin Ketua Club (terkunci 1 club saja)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . '/config/database.php';

function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function slugify(string $text): string {
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = @iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    $text = preg_replace('~[^-\w]+~', '', (string)$text);
    $text = trim((string)$text, '-');
    $text = preg_replace('~-+~', '-', $text);
    $text = strtolower($text);
    return empty($text) ? 'n-a' : $text;
}

function admin_asset_rel(?string $path): string {
    if (empty($path)) return '';
    $clean = ltrim(str_replace('\\', '/', (string)$path), '/');
    while (str_starts_with($clean, '../')) {
        $clean = substr($clean, 3);
    }
    return is_file(dirname(__DIR__) . '/' . $clean) ? $clean : '';
}

function admin_asset_url(?string $path): string {
    $rel = admin_asset_rel($path);
    return $rel !== '' ? '../' . $rel : '';
}

function admin_avatar_url(?string $path): string {
    $url = admin_asset_url($path);
    return $url !== '' ? $url : admin_asset_url('assets/galeri/foto_profil.jpg');
}

function resolve_ketua_club_img(array $club): string {
    $slug = slugify($club['nama_club'] ?? '');
    foreach ([$club['bendera'] ?? '', $club['logo'] ?? '', $club['gambar'] ?? ''] as $cand) {
        $url = admin_asset_url($cand);
        if ($url !== '') return $url;
    }
    foreach (['png', 'jpg', 'jpeg', 'webp', 'svg'] as $ext) {
        if ($u = admin_asset_url("assets/bendera/{$slug}.{$ext}")) return $u;
        if ($u = admin_asset_url("assets/clubs/{$slug}.{$ext}")) return $u;
    }
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        if ($u = admin_asset_url("assets/galeri/{$slug}-1.{$ext}")) return $u;
    }
    return '';
}

function format_indo_date(?string $dateStr): string {
    if (empty($dateStr)) return '-';
    $ts = strtotime($dateStr);
    if (!$ts) return $dateStr;
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return date('j', $ts) . ' ' . ($bulan[(int)date('n', $ts)] ?? date('M', $ts)) . ' ' . date('Y', $ts);
}

function format_slash_date(?string $dateStr): string {
    if (empty($dateStr)) return '-';
    $ts = strtotime($dateStr);
    return $ts ? date('d/m/Y', $ts) : $dateStr;
}

function require_ketua_auth(): array {
    global $conn;
    if (!isset($_SESSION['ketua_admin_id'])) {
        header('Location: login.php');
        exit;
    }
    try {
        $stmt = $conn->prepare("SELECT * FROM admins WHERE id_admin = ? AND role_type = 'ketua' LIMIT 1");
        $stmt->execute([$_SESSION['ketua_admin_id']]);
        $admin = $stmt->fetch();
        if ($admin && !empty($admin['id_club'])) {
            $stmtClub = $conn->prepare("
                SELECT c.*, cat.nama_category
                FROM clubs c
                LEFT JOIN categories cat ON c.id_category = cat.id_category
                WHERE c.id_club = ? LIMIT 1
            ");
            $stmtClub->execute([(int)$admin['id_club']]);
            $club = $stmtClub->fetch();
            if ($club) {
                $_SESSION['ketua_admin_nama'] = $admin['nama_admin'];
                $_SESSION['ketua_admin_email'] = $admin['email'];
                $_SESSION['ketua_admin_jabatan'] = $admin['jabatan'] ?: 'Ketua Club';
                $_SESSION['ketua_club_id'] = (int)$club['id_club'];
                return ['admin' => $admin, 'club' => $club, 'id_club' => (int)$club['id_club']];
            }
        }
    } catch (Exception $e) {}

    unset($_SESSION['ketua_admin_id'], $_SESSION['ketua_club_id']);
    header('Location: login.php?error=no_club');
    exit;
}

function render_ketua_layout_start(string $activeKey, array $ctx, array $options = []): void {
    global $conn;

    $admin = $ctx['admin'];
    $club = $ctx['club'];
    $myClubId = (int)$ctx['id_club'];

    $pageTitle = $options['title'] ?? 'Dasboard';
    $searchPlaceholder = $options['search_placeholder'] ?? 'Name Member';
    $searchAction = $options['search_action'] ?? 'kelola_member.php';
    $searchValue = $options['search_value'] ?? ($_GET['q'] ?? '');

    $pendingTotal = 0;
    $pendingAlerts = [];
    try {
        $stCnt = $conn->prepare("SELECT COUNT(*) FROM club_members WHERE id_club = ? AND status = 'Pending'");
        $stCnt->execute([$myClubId]);
        $pendingTotal = (int)$stCnt->fetchColumn();

        $stAl = $conn->prepare("
            SELECT cm.id_member, cm.tanggal_gabung, u.nama AS nama_user
            FROM club_members cm
            JOIN users u ON cm.id_user = u.id_user
            WHERE cm.id_club = ? AND cm.status = 'Pending'
            ORDER BY cm.id_member DESC
            LIMIT 5
        ");
        $stAl->execute([$myClubId]);
        $pendingAlerts = $stAl->fetchAll();
    } catch (Exception $e) {}

    $clubEmblemUrl = resolve_ketua_club_img($club);
    $adminAvatarUrl = admin_avatar_url($admin['foto'] ?? '');

    $menus = [
        ['key' => 'dashboard',  'label' => 'Dasboard',      'icon' => 'bi-house-door-fill', 'href' => 'dashboard.php'],
        ['key' => 'club',       'label' => 'Kelola Club',   'icon' => 'bi-grid',            'href' => 'kelola_club.php'],
        ['key' => 'event',      'label' => 'Kelola Event',  'icon' => 'bi-calendar3',       'href' => 'kelola_event.php'],
        ['key' => 'member',     'label' => 'Kelola Member', 'icon' => 'bi-people',          'href' => 'kelola_member.php'],
        ['key' => 'laporan',    'label' => 'Laporan',       'icon' => 'bi-bar-chart',       'href' => 'laporan.php'],
        ['key' => 'pengaturan', 'label' => 'Pengaturan',    'icon' => 'bi-gear',            'href' => 'pengaturan.php'],
    ];
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($pageTitle) ?> - <?= h($club['nama_club']) ?> | SCconnect</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
<style>
:root {
    --primary: #800020;
    --primary-dark: #570018;
    --primary-accent: #A63D55;
    --primary-soft: #F5E8EC;
    --primary-soft-2: #EED5DD;
    --pink-bar: #A63D55;
    --pink-bar-hover: #800020;
    --bg: #F5F5F7;
    --surface: #FFFFFF;
    --text: #333333;
    --muted: #6E6569;
    --border: #E5DADF;
    --header: 76px;
    --sidebar: 215px;
}
* { box-sizing: border-box; }
html { scroll-behavior: smooth; }
body {
    margin: 0;
    background: radial-gradient(circle at 92% 4%, rgba(128, 0, 32, .05), transparent 36%), var(--bg);
    color: var(--text);
    font-family: 'Plus Jakarta Sans', Arial, sans-serif;
    -webkit-font-smoothing: antialiased;
    overflow-x: hidden;
}
a { color: inherit; text-decoration: none; }
button, input, select, textarea { font: inherit; }
button { cursor: pointer; }
.bi { line-height: 1; }

/* Topbar */
.kt-topbar {
    height: var(--header);
    position: sticky;
    top: 0;
    z-index: 50;
    display: grid;
    grid-template-columns: var(--sidebar) minmax(200px, 1fr) auto;
    align-items: center;
    gap: 20px;
    padding: 0 26px 0 22px;
    background: rgba(255, 255, 255, .96);
    backdrop-filter: blur(8px);
    border-top: 3px solid var(--primary);
    border-bottom: 1px solid var(--border);
    box-shadow: 0 4px 20px rgba(143, 11, 39, .04);
}
.kt-brand-wrap { display: flex; align-items: center; gap: 10px; }
.kt-brand img { display: block; height: 40px; width: auto; max-width: 165px; object-fit: contain; }
.kt-search {
    width: min(100%, 520px);
    height: 42px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 16px;
    border: 1px solid var(--border);
    border-radius: 999px;
    background: #faf3f5;
    transition: .2s;
}
.kt-search:focus-within { border-color: var(--primary); background: #fff; box-shadow: 0 0 0 3px rgba(143,11,39,.10); }
.kt-search i { font-size: 16px; color: var(--primary); }
.kt-search input { flex: 1; min-width: 0; border: 0; outline: 0; background: transparent; font-size: 13px; color: var(--text); }
.kt-actions { display: flex; align-items: center; gap: 14px; }
.kt-icon-btn {
    position: relative;
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    border: 0;
    background: transparent;
    border-radius: 10px;
    color: #111;
    font-size: 20px;
}
.kt-icon-btn:hover { background: var(--primary-soft); color: var(--primary); }
.kt-notif-badge {
    position: absolute;
    top: 2px;
    right: 2px;
    min-width: 17px;
    height: 17px;
    padding: 0 4px;
    border-radius: 50%;
    background: #c81e2b;
    color: #fff;
    font-size: 10px;
    font-weight: 800;
    display: grid;
    place-items: center;
}
.kt-user-chip {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 4px 8px;
    border-radius: 12px;
    border: 0;
    background: transparent;
    text-align: left;
}
.kt-user-chip:hover { background: var(--primary-soft); }
.kt-avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    overflow: hidden;
    background: #e5e5ea;
    display: grid;
    place-items: center;
    color: #777;
    flex: none;
}
.kt-avatar img { width: 100%; height: 100%; object-fit: cover; object-position: center 20%; display: block; }
.kt-user-meta strong { display: block; font-size: 13px; font-weight: 800; line-height: 1.2; }
.kt-user-meta small { display: block; font-size: 11px; color: var(--muted); font-weight: 600; }

.kt-popup-wrap { position: relative; }
.kt-popover {
    display: none;
    position: absolute;
    top: calc(100% + 12px);
    right: 0;
    min-width: 255px;
    max-width: min(330px, 90vw);
    padding: 14px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 14px;
    box-shadow: 0 14px 40px rgba(0, 0, 0, .14);
    z-index: 90;
}
.kt-popover.open { display: block; }
.kt-popover h4 { margin: 0 0 10px; font-size: 11.5px; text-transform: uppercase; color: var(--muted); letter-spacing: .5px; }
.kt-popover a, .kt-popover button {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 9px 10px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    text-align: left;
    font-size: 13px;
    font-weight: 600;
    color: var(--text);
}
.kt-popover a:hover, .kt-popover button:hover { background: var(--primary-soft); color: var(--primary); }
.kt-alert-item {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 8px 10px;
    border-radius: 8px;
    border: 1px solid var(--border);
    margin-bottom: 8px;
    font-size: 12px;
}
.kt-alert-item:hover { border-color: var(--primary); background: var(--primary-soft); }

/* Sidebar */
.kt-sidebar {
    position: fixed;
    top: var(--header);
    bottom: 0;
    left: 0;
    width: var(--sidebar);
    padding: 14px 12px 18px;
    background: var(--surface);
    border-right: 1px solid var(--border);
    display: flex;
    flex-direction: column;
    overflow-y: auto;
    z-index: 35;
}
.kt-club-emblem {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 4px 8px 16px;
}
.kt-club-emblem-box {
    width: 104px;
    height: 104px;
    border-radius: 18px;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #fff;
    border: 1.5px solid #efd9df;
    box-shadow: 0 6px 18px rgba(143, 11, 39, .07);
    padding: 6px;
}
.kt-club-emblem-box img { width: 100%; height: 100%; object-fit: contain; display: block; }
.kt-side-menu { display: flex; flex-direction: column; gap: 6px; }
.kt-side-link {
    display: flex;
    align-items: center;
    gap: 14px;
    min-height: 46px;
    padding: 0 16px;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 600;
    color: #2b2327;
    transition: .2s;
}
.kt-side-link i { font-size: 20px; width: 24px; text-align: center; }
.kt-side-link:hover { background: var(--primary-soft); color: var(--primary); }
.kt-side-link.active,
.kt-side-link.active-dark {
    background: linear-gradient(90deg, var(--primary-soft) 0%, var(--primary-soft-2) 100%);
    color: var(--primary);
    font-weight: 800;
    box-shadow: inset 3.5px 0 0 var(--primary);
}
.kt-side-bottom { margin-top: auto; padding-top: 18px; }

/* Main Content */
.kt-main {
    margin-left: var(--sidebar);
    min-height: calc(100vh - var(--header));
    padding: 24px 28px 46px;
}
.kt-container { max-width: 1180px; margin: 0 auto; }

/* Common Components */
.kt-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 20px;
    box-shadow: 0 6px 22px rgba(143, 11, 39, .045);
}
.kt-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 9px 18px;
    border-radius: 10px;
    border: 0;
    font-size: 13px;
    font-weight: 700;
    transition: .2s;
}
.kt-btn-primary { background: var(--primary); color: #fff; }
.kt-btn-primary:hover { background: var(--primary-dark); }
.kt-btn-outline { background: #fff; border: 1px solid #d5d7e0; color: var(--text); }
.kt-btn-outline:hover { border-color: var(--primary); color: var(--primary); background: var(--primary-soft); }
.kt-btn-sm { padding: 7px 13px; font-size: 12px; border-radius: 8px; }

.kt-pill-tab {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 9px 20px;
    border-radius: 10px;
    border: 1px solid var(--border);
    background: var(--surface);
    color: var(--text);
    font-size: 13px;
    font-weight: 700;
    transition: .2s;
}
.kt-pill-tab:hover { border-color: var(--primary); color: var(--primary); }
.kt-pill-tab.active { background: var(--primary); border-color: var(--primary); color: #fff; }

.kt-alert {
    padding: 12px 16px;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 18px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.kt-alert-success { background: #ecfdf5; border-left: 4px solid #10b981; color: #065f46; }
.kt-alert-error { background: #fee2e2; border-left: 4px solid #ef4444; color: #991b1b; }

.kt-badge { display: inline-flex; align-items: center; gap: 5px; padding: 5px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; }
.kt-badge-green { background: #dcfce7; color: #15803d; }
.kt-badge-yellow { background: #fef3c7; color: #b45309; }
.kt-badge-blue { background: #dbeafe; color: #1d4ed8; }
.kt-badge-red { background: #fee2e2; color: #b91c1c; }

.kt-field { display: flex; flex-direction: column; gap: 6px; }
.kt-field label { font-size: 12px; font-weight: 700; color: var(--text); }
.kt-field input, .kt-field select, .kt-field textarea {
    width: 100%;
    padding: 10px 12px;
    border-radius: 10px;
    border: 1px solid var(--border);
    background: var(--surface);
    color: var(--text);
    font-size: 13px;
}
.kt-field input:focus, .kt-field select:focus, .kt-field textarea:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(156,14,42,.08);
}

.kt-mobile-toggle { display: none; }
.kt-backdrop { display: none; }
.kt-grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
.kt-grid-split { display: grid; grid-template-columns: 1.2fr 1fr; gap: 20px; align-items: start; }
.kt-grid-upload { display: grid; grid-template-columns: 1fr 1.4fr auto; gap: 12px; align-items: end; }

/* Dark Theme */
body.dark {
    --bg: #14151a;
    --surface: #1e1f26;
    --text: #f3f4f6;
    --muted: #a1a6b3;
    --border: #2e303b;
    --primary-soft: #3a1f29;
}
body.dark .kt-search { background: #272832; color: var(--text); }
body.dark .kt-side-link { color: #e5e7eb; }
body.dark .kt-side-link.active, body.dark .kt-side-link.active-dark { color: #fff; }
body.dark .kt-icon-btn { color: #e5e7eb; }
body.dark .kt-btn-outline { background: #252630; border-color: var(--border); color: var(--text); }

@media (max-width: 960px) {
    :root { --sidebar: 0px; }
    .kt-topbar { grid-template-columns: auto 1fr auto; padding: 0 14px; gap: 10px; }
    .kt-mobile-toggle { display: grid; }
    .kt-sidebar { width: 230px; transform: translateX(-105%); transition: transform .25s; box-shadow: 10px 0 30px rgba(0,0,0,.15); z-index: 60; }
    .kt-sidebar.open { transform: translateX(0); }
    .kt-backdrop.open { display: block; position: fixed; inset: var(--header) 0 0; background: rgba(0,0,0,.35); z-index: 55; }
    .kt-main { margin-left: 0; padding: 18px 14px 44px; }
    .kt-grid-split, .kt-grid-upload { grid-template-columns: 1fr; }
}
@media (max-width: 650px) {
    .kt-search { display: none; }
    .kt-user-meta { display: none; }
    .kt-grid-2 { grid-template-columns: 1fr; }
    .kt-card { padding: 16px 14px; }
}
@media print {
    .kt-topbar, .kt-sidebar, .kt-backdrop, .no-print { display: none !important; }
    .kt-main { margin-left: 0 !important; padding: 0 !important; }
}
</style>
</head>
<body>
<header class="kt-topbar">
    <div class="kt-brand-wrap">
        <button type="button" class="kt-icon-btn kt-mobile-toggle" id="ktMobileToggle" aria-label="Buka menu">
            <i class="bi bi-list"></i>
        </button>
        <a href="dashboard.php" class="kt-brand" aria-label="SCconnect Admin Ketua">
            <img src="../assets/logo.jpeg" alt="SCconnect">
        </a>
    </div>

    <form class="kt-search" action="<?= h($searchAction) ?>" method="GET" role="search">
        <i class="bi bi-search"></i>
        <input type="search" name="q" value="<?= h($searchValue) ?>" placeholder="<?= h($searchPlaceholder) ?>" aria-label="<?= h($searchPlaceholder) ?>">
    </form>

    <div class="kt-actions">
        <div class="kt-popup-wrap">
            <button type="button" class="kt-icon-btn" id="ktNotifBtn" aria-label="Permintaan persetujuan">
                <i class="bi bi-bell-fill"></i>
                <?php if ($pendingTotal > 0): ?>
                    <span class="kt-notif-badge"><?= $pendingTotal ?></span>
                <?php endif; ?>
            </button>
            <div class="kt-popover" id="ktNotifPop">
                <h4>Permintaan Bergabung (<?= $pendingTotal ?>)</h4>
                <?php if (empty($pendingAlerts)): ?>
                    <p style="font-size:12px;color:var(--muted);margin:0;">Tidak ada pengajuan baru untuk <?= h($club['nama_club']) ?>.</p>
                <?php else: ?>
                    <?php foreach ($pendingAlerts as $pa): ?>
                        <a class="kt-alert-item" href="kelola_member.php?view=approvals">
                            <strong><?= h($pa['nama_user']) ?></strong>
                            <small style="color:var(--muted);">Menunggu persetujuan · <?= h(format_slash_date($pa['tanggal_gabung'])) ?></small>
                        </a>
                    <?php endforeach; ?>
                    <a href="kelola_member.php?view=approvals" style="color:var(--primary);font-weight:800;justify-content:center;">
                        Tinjau Semua Pengajuan &rarr;
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="kt-popup-wrap">
            <button type="button" class="kt-user-chip" id="ktProfileBtn">
                <span class="kt-avatar">
                    <?php if ($adminAvatarUrl): ?>
                        <img src="<?= h($adminAvatarUrl) ?>" alt="<?= h($admin['nama_admin']) ?>">
                    <?php else: ?>
                        <i class="bi bi-person-fill"></i>
                    <?php endif; ?>
                </span>
                <span class="kt-user-meta">
                    <strong><?= h($admin['nama_admin']) ?></strong>
                    <small><?= h($admin['jabatan'] ?: 'Ketua Club') ?></small>
                </span>
            </button>
            <div class="kt-popover" id="ktProfilePop">
                <h4><?= h($club['nama_club']) ?></h4>
                <a href="pengaturan.php"><i class="bi bi-gear"></i> Pengaturan Akun</a>
                <a href="../USER/detail_club.php?id=<?= $myClubId ?>" target="_blank"><i class="bi bi-box-arrow-up-right"></i> Halaman Club User</a>
                <a href="logout.php" style="color:#b91c1c;"><i class="bi bi-box-arrow-right"></i> Keluar</a>
            </div>
        </div>

        <div class="kt-popup-wrap">
            <button type="button" class="kt-icon-btn" id="ktMoreBtn" aria-label="Menu lainnya">
                <i class="bi bi-three-dots-vertical"></i>
            </button>
            <div class="kt-popover" id="ktMorePop">
                <h4>Opsi</h4>
                <button type="button" id="ktThemeToggle"><i class="bi bi-moon-stars"></i> Ganti Tema Terang / Gelap</button>
                <a href="kelola_member.php?view=approvals"><i class="bi bi-person-check"></i> Permintaan Persetujuan</a>
                <a href="../USER/absen.php" target="_blank"><i class="bi bi-qr-code-scan"></i> Halaman Absen User</a>
            </div>
        </div>
    </div>
</header>

<div class="kt-backdrop" id="ktBackdrop"></div>
<aside class="kt-sidebar" id="ktSidebar" aria-label="Menu Ketua Club">
    <div class="kt-club-emblem">
        <div class="kt-club-emblem-box">
            <?php if ($clubEmblemUrl): ?>
                <img src="<?= h($clubEmblemUrl) ?>" alt="<?= h($club['nama_club']) ?>">
            <?php else: ?>
                <i class="bi bi-shield-fill" style="font-size:48px;color:var(--primary);"></i>
            <?php endif; ?>
        </div>
    </div>

    <nav class="kt-side-menu">
        <?php foreach ($menus as $m):
            $isActive = $m['key'] === $activeKey;
            $cls = $isActive ? ($m['key'] === 'dashboard' ? 'active-dark' : 'active') : '';
        ?>
            <a class="kt-side-link <?= $cls ?>" href="<?= h($m['href']) ?>">
                <i class="bi <?= h($m['icon']) ?>"></i>
                <span><?= h($m['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="kt-side-bottom">
        <a class="kt-side-link" href="logout.php">
            <i class="bi bi-box-arrow-right"></i>
            <span>Keluar</span>
        </a>
    </div>
</aside>

<main class="kt-main">
    <div class="kt-container">
    <?php
}

function render_ketua_layout_end(): void {
    ?>
    </div>
</main>
<script>
(() => {
    const sb = document.getElementById('ktSidebar');
    const bd = document.getElementById('ktBackdrop');
    const mt = document.getElementById('ktMobileToggle');
    function closeSb(){ sb?.classList.remove('open'); bd?.classList.remove('open'); }
    mt?.addEventListener('click', () => {
        const o = !sb.classList.contains('open');
        sb.classList.toggle('open', o);
        bd?.classList.toggle('open', o);
    });
    bd?.addEventListener('click', closeSb);

    const pops = [
        ['ktNotifBtn', 'ktNotifPop'],
        ['ktProfileBtn', 'ktProfilePop'],
        ['ktMoreBtn', 'ktMorePop']
    ];
    function closePops() { pops.forEach(([, p]) => document.getElementById(p)?.classList.remove('open')); }
    pops.forEach(([b, p]) => {
        document.getElementById(b)?.addEventListener('click', (e) => {
            e.stopPropagation();
            const popEl = document.getElementById(p);
            const was = popEl?.classList.contains('open');
            closePops();
            if (!was) popEl?.classList.add('open');
        });
    });
    document.addEventListener('click', (e) => {
        if (!e.target.closest('.kt-popup-wrap')) closePops();
    });

    if (localStorage.getItem('scconnect-theme') === 'dark') document.body.classList.add('dark');
    document.getElementById('ktThemeToggle')?.addEventListener('click', () => {
        const d = document.body.classList.toggle('dark');
        localStorage.setItem('scconnect-theme', d ? 'dark' : 'light');
        closePops();
    });
})();
</script>
</body>
</html>
<?php
}
