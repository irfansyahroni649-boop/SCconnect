<?php
// ADMIN/common_admin.php - Template, Auth Guard, dan Helper Portal Admin SCconnect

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

function resolve_admin_club_img(array $club): string {
    $slug = slugify($club['nama_club'] ?? '');
    foreach ([$club['bendera'] ?? '', $club['gambar'] ?? '', $club['logo'] ?? ''] as $cand) {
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

function require_admin_auth(): array {
    global $conn;
    if (!isset($_SESSION['csdl_admin_id'])) {
        header('Location: login.php');
        exit;
    }
    try {
        $stmt = $conn->prepare("SELECT * FROM admins WHERE id_admin = ? AND role_type = 'csdl' LIMIT 1");
        $stmt->execute([$_SESSION['csdl_admin_id']]);
        $admin = $stmt->fetch();
        if ($admin) {
            $_SESSION['csdl_admin_nama'] = $admin['nama_admin'];
            $_SESSION['csdl_admin_email'] = $admin['email'];
            $_SESSION['csdl_admin_jabatan'] = $admin['jabatan'] ?? 'Admin CSDL';
            return $admin;
        }
    } catch (Exception $e) {}

    unset($_SESSION['csdl_admin_id']);
    header('Location: login.php');
    exit;
}

function get_admin_clubs(): array {
    global $conn;
    try {
        return $conn->query("
            SELECT c.*, cat.nama_category,
                   (SELECT COUNT(*) FROM club_members WHERE id_club = c.id_club AND status = 'Approved') AS approved_count,
                   (SELECT COUNT(*) FROM club_members WHERE id_club = c.id_club AND status = 'Pending') AS pending_count
            FROM clubs c
            LEFT JOIN categories cat ON c.id_category = cat.id_category
            ORDER BY c.nama_club ASC
        ")->fetchAll();
    } catch (Exception $e) {
        return [];
    }
}

function get_active_club_filter(array $admin, array $allClubs): ?array {
    if (isset($_GET['club_scope'])) {
        $scope = $_GET['club_scope'];
        if ($scope === 'all') {
            $_SESSION['csdl_admin_scope_club_id'] = 0;
        } else {
            $_SESSION['csdl_admin_scope_club_id'] = (int)$scope;
        }
    }

    $scopeId = $_SESSION['csdl_admin_scope_club_id'] ?? 0;
    if ($scopeId === 0) {
        return null; // Semua Club
    }
    foreach ($allClubs as $c) {
        if ((int)$c['id_club'] === $scopeId) {
            return $c;
        }
    }
    return null;
}

function render_admin_layout_start(string $activeKey, array $admin, array $options = []): void {
    global $conn;

    $pageTitle = $options['title'] ?? 'Dasboard Admin';
    $searchPlaceholder = $options['search_placeholder'] ?? 'Name Member';
    $searchAction = $options['search_action'] ?? 'kelola_member.php';
    $searchValue = $options['search_value'] ?? ($_GET['q'] ?? '');

    $allClubs = get_admin_clubs();
    $activeClub = get_active_club_filter($admin, $allClubs);

    // Hitung notifikasi pending untuk lonceng admin
    $pendingAlerts = [];
    $pendingTotal = 0;
    try {
        $pendingTotal = (int)$conn->query("SELECT COUNT(*) FROM club_members WHERE status = 'Pending'")->fetchColumn();
        $pendingAlerts = $conn->query("
            SELECT cm.id_member, cm.tanggal_gabung, u.nama AS nama_user, c.nama_club
            FROM club_members cm
            JOIN users u ON cm.id_user = u.id_user
            JOIN clubs c ON cm.id_club = c.id_club
            WHERE cm.status = 'Pending'
            ORDER BY cm.id_member DESC
            LIMIT 5
        ")->fetchAll();
    } catch (Exception $e) {}

    // Emblem sidebar (default Shorinji Kempo atau club aktif yang dipilih, sesuai foto)
    $sidebarClub = $activeClub;
    if (!$sidebarClub) {
        foreach ($allClubs as $c) {
            if (stripos($c['nama_club'], 'kempo') !== false) {
                $sidebarClub = $c;
                break;
            }
        }
        if (!$sidebarClub && !empty($allClubs)) {
            $sidebarClub = $allClubs[0];
        }
    }
    $sidebarEmblemUrl = $sidebarClub ? resolve_admin_club_img($sidebarClub) : admin_asset_url('assets/bendera/shorinji-kempo.jpeg');
    $adminAvatarUrl = admin_avatar_url($admin['foto'] ?? '');

    $menus = [
        ['key' => 'dashboard', 'label' => 'Dasboard',      'icon' => 'bi-house-door-fill', 'href' => 'dashboard.php'],
        ['key' => 'club',      'label' => 'Kelola Club',   'icon' => 'bi-grid',            'href' => 'kelola_club.php'],
        ['key' => 'event',     'label' => 'Kelola Event',  'icon' => 'bi-calendar3',       'href' => 'kelola_event.php'],
        ['key' => 'member',    'label' => 'Kelola Member', 'icon' => 'bi-people',          'href' => 'kelola_member.php', 'badge' => $pendingTotal],
        ['key' => 'laporan',   'label' => 'Laporan',       'icon' => 'bi-bar-chart',       'href' => 'laporan.php'],
        ['key' => 'pengaturan','label' => 'Pengaturan',    'icon' => 'bi-gear',            'href' => 'pengaturan.php'],
    ];
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($pageTitle) ?> - Admin SCconnect</title>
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
    --sidebar: 220px;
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
.adm-topbar {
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
.adm-brand-wrap {
    display: flex;
    align-items: center;
    gap: 10px;
}
.adm-brand img {
    display: block;
    height: 40px;
    width: auto;
    max-width: 170px;
    object-fit: contain;
}
.adm-search {
    width: min(100%, 520px);
    height: 42px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 16px;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: #faf3f5;
    transition: .2s;
}
.adm-search:focus-within {
    border-color: var(--primary);
    background: #fff;
    box-shadow: 0 0 0 3px rgba(143, 11, 39, .10);
}
.adm-search i { font-size: 17px; color: var(--primary); }
.adm-search input {
    flex: 1;
    min-width: 0;
    border: 0;
    outline: 0;
    background: transparent;
    font-size: 13px;
    color: var(--text);
}
.adm-actions {
    display: flex;
    align-items: center;
    gap: 16px;
}
.adm-icon-btn {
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
    transition: .2s;
}
.adm-icon-btn:hover { background: var(--primary-soft); color: var(--primary); }
.adm-notif-badge {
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
.adm-user-chip {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 4px 8px;
    border-radius: 12px;
    border: 0;
    background: transparent;
    text-align: left;
}
.adm-user-chip:hover { background: var(--primary-soft); }
.adm-avatar {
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
.adm-avatar img { width: 100%; height: 100%; object-fit: cover; object-position: center 20%; display: block; }
.adm-user-meta strong { display: block; font-size: 13px; font-weight: 800; line-height: 1.2; }
.adm-user-meta small { display: block; font-size: 11px; color: var(--muted); font-weight: 500; }

.adm-popup-wrap { position: relative; }
.adm-popover {
    display: none;
    position: absolute;
    top: calc(100% + 12px);
    right: 0;
    min-width: 260px;
    max-width: min(340px, 90vw);
    padding: 14px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 14px;
    box-shadow: 0 14px 40px rgba(0, 0, 0, .14);
    z-index: 90;
}
.adm-popover.open { display: block; }
.adm-popover h4 { margin: 0 0 10px; font-size: 12px; text-transform: uppercase; color: var(--muted); letter-spacing: .5px; }
.adm-popover a, .adm-popover button {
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
.adm-popover a:hover, .adm-popover button:hover { background: var(--primary-soft); color: var(--primary); }
.adm-alert-item {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 8px 10px;
    border-radius: 8px;
    border: 1px solid var(--border);
    margin-bottom: 8px;
    font-size: 12px;
}
.adm-alert-item:hover { border-color: var(--primary); background: var(--primary-soft); }

/* Sidebar */
.adm-sidebar {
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
.adm-club-emblem {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 6px 8px 14px;
    margin-bottom: 8px;
}
.adm-club-emblem-box {
    width: 96px;
    height: 96px;
    border-radius: 18px;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #fff;
    border: 1.5px solid #efd9df;
    box-shadow: 0 6px 18px rgba(143, 11, 39, .07);
    padding: 6px;
    margin-bottom: 8px;
}
.adm-club-emblem-box img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    display: block;
}
.adm-scope-select {
    width: 100%;
    padding: 6px 10px;
    border-radius: 8px;
    border: 1px solid var(--border);
    background: #faf3f5;
    font-size: 11px;
    font-weight: 700;
    color: var(--text);
    text-align: center;
    cursor: pointer;
}
.adm-side-menu { display: flex; flex-direction: column; gap: 6px; }
.adm-side-link {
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
.adm-side-link i { font-size: 20px; width: 24px; text-align: center; }
.adm-side-link:hover { background: var(--primary-soft); color: var(--primary); }
.adm-side-link.active {
    background: linear-gradient(90deg, var(--primary-soft) 0%, var(--primary-soft-2) 100%);
    color: var(--primary);
    font-weight: 800;
    box-shadow: inset 3.5px 0 0 var(--primary);
}
.adm-side-badge {
    margin-left: auto;
    background: var(--primary);
    color: #fff;
    font-size: 10px;
    font-weight: 800;
    padding: 2px 7px;
    border-radius: 999px;
}
.adm-side-bottom { margin-top: auto; padding-top: 18px; }

/* Main Content */
.adm-main {
    margin-left: var(--sidebar);
    min-height: calc(100vh - var(--header));
    padding: 22px 28px 44px;
}
.adm-container { max-width: 1220px; margin: 0 auto; }

/* Shared Cards & UI Elements */
.adm-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 20px;
    box-shadow: 0 6px 22px rgba(143, 11, 39, .045);
}
.adm-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 10px 18px;
    border-radius: 10px;
    border: 0;
    font-size: 13px;
    font-weight: 700;
    transition: .2s;
}
.adm-btn-primary { background: var(--primary); color: #fff; }
.adm-btn-primary:hover { background: var(--primary-dark); }
.adm-btn-outline { background: transparent; border: 1.5px solid var(--border); color: var(--text); }
.adm-btn-outline:hover { border-color: var(--primary); color: var(--primary); background: var(--primary-soft); }
.adm-btn-success { background: #16a34a; color: #fff; }
.adm-btn-success:hover { background: #15803d; }
.adm-btn-danger { background: #dc2626; color: #fff; }
.adm-btn-danger:hover { background: #b91c1c; }
.adm-btn-sm { padding: 6px 12px; font-size: 12px; border-radius: 8px; }

.adm-alert {
    padding: 12px 16px;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 18px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.adm-alert-success { background: #ecfdf5; border-left: 4px solid #10b981; color: #065f46; }
.adm-alert-error { background: #fee2e2; border-left: 4px solid #ef4444; color: #991b1b; }

.adm-table-wrap { overflow-x: auto; }
.adm-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.adm-table th, .adm-table td { padding: 12px 14px; text-align: left; border-bottom: 1px solid var(--border); vertical-align: middle; }
.adm-table th { background: #f8f8fb; font-size: 12px; font-weight: 700; color: var(--muted); text-transform: uppercase; letter-spacing: .3px; }
.adm-table tr:hover td { background: #fcfcfd; }

.adm-pill { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; }
.adm-pill-pending { background: #fef3c7; color: #b45309; }
.adm-pill-approved { background: #dcfce7; color: #15803d; }
.adm-pill-rejected { background: #fee2e2; color: #b91c1c; }
.adm-pill-info { background: #eff6ff; color: #1d4ed8; }

.adm-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
.adm-field { display: flex; flex-direction: column; gap: 6px; }
.adm-field.full { grid-column: 1 / -1; }
.adm-field label { font-size: 12px; font-weight: 700; color: var(--text); }
.adm-field input, .adm-field select, .adm-field textarea {
    width: 100%;
    padding: 10px 12px;
    border-radius: 10px;
    border: 1px solid var(--border);
    background: var(--surface);
    color: var(--text);
    font-size: 13px;
}
.adm-field input:focus, .adm-field select:focus, .adm-field textarea:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(162, 12, 44, .08);
}

.adm-mobile-toggle { display: none; }
.adm-backdrop { display: none; }
.adm-grid-split { display: grid; grid-template-columns: 1.3fr 1fr; gap: 20px; align-items: start; }
.adm-grid-equal { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; align-items: start; }
.adm-grid-member-form { display: grid; grid-template-columns: 1.2fr 1.2fr 0.8fr auto; gap: 12px; align-items: end; }

/* Dark Theme */
body.dark {
    --bg: #14151a;
    --surface: #1e1f26;
    --text: #f3f4f6;
    --muted: #a1a6b3;
    --border: #2e303b;
    --primary-soft: #3a1f29;
}
body.dark .adm-search, body.dark .adm-scope-select { background: #272832; color: var(--text); }
body.dark .adm-side-link { color: #e5e7eb; }
body.dark .adm-side-link.active { color: #fff; }
body.dark .adm-table th { background: #252630; }
body.dark .adm-table tr:hover td { background: #23242d; }
body.dark .adm-icon-btn { color: #e5e7eb; }

@media (max-width: 960px) {
    :root { --sidebar: 0px; }
    .adm-topbar { grid-template-columns: auto 1fr auto; padding: 0 14px; gap: 10px; }
    .adm-mobile-toggle { display: grid; }
    .adm-sidebar { width: 235px; transform: translateX(-105%); transition: transform .25s; box-shadow: 10px 0 30px rgba(0,0,0,.15); z-index: 60; }
    .adm-sidebar.open { transform: translateX(0); }
    .adm-backdrop.open { display: block; position: fixed; inset: var(--header) 0 0; background: rgba(0,0,0,.35); z-index: 55; }
    .adm-main { margin-left: 0; padding: 18px 14px 44px; }
    .adm-grid-split, .adm-grid-equal, .adm-grid-member-form { grid-template-columns: 1fr; }
}
@media (max-width: 650px) {
    .adm-search { display: none; }
    .adm-user-meta { display: none; }
    .adm-form-grid { grid-template-columns: 1fr; }
    .adm-card { padding: 16px 14px; }
}
</style>
</head>
<body>
<header class="adm-topbar">
    <div class="adm-brand-wrap">
        <button type="button" class="adm-icon-btn adm-mobile-toggle" id="admMobileToggle" aria-label="Buka menu">
            <i class="bi bi-list"></i>
        </button>
        <a href="dashboard.php" class="adm-brand" aria-label="SCconnect Admin Dashboard">
            <img src="../assets/logo.jpeg" alt="SCconnect">
        </a>
    </div>

    <form class="adm-search" action="<?= h($searchAction) ?>" method="GET" role="search">
        <i class="bi bi-search"></i>
        <input type="search" name="q" value="<?= h($searchValue) ?>" placeholder="<?= h($searchPlaceholder) ?>" aria-label="<?= h($searchPlaceholder) ?>">
    </form>

    <div class="adm-actions">
        <div class="adm-popup-wrap">
            <button type="button" class="adm-icon-btn" id="admNotifBtn" aria-label="Notifikasi pengajuan">
                <i class="bi bi-bell-fill"></i>
                <?php if ($pendingTotal > 0): ?>
                    <span class="adm-notif-badge"><?= $pendingTotal ?></span>
                <?php endif; ?>
            </button>
            <div class="adm-popover" id="admNotifPop">
                <h4>Pengajuan Masuk (<?= $pendingTotal ?>)</h4>
                <?php if (empty($pendingAlerts)): ?>
                    <p style="font-size:12px;color:var(--muted);margin:0;">Tidak ada pengajuan anggota baru yang menunggu.</p>
                <?php else: ?>
                    <?php foreach ($pendingAlerts as $pa): ?>
                        <a class="adm-alert-item" href="kelola_member.php?status=Pending">
                            <strong><?= h($pa['nama_user']) ?></strong>
                            <span style="color:var(--primary);font-weight:700;"><?= h($pa['nama_club']) ?></span>
                            <small style="color:var(--muted);"><?= h(format_indo_date($pa['tanggal_gabung'])) ?></small>
                        </a>
                    <?php endforeach; ?>
                    <a href="kelola_member.php?status=Pending" style="color:var(--primary);font-weight:800;justify-content:center;">
                        Proses Semua Pengajuan &rarr;
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="adm-popup-wrap">
            <button type="button" class="adm-user-chip" id="admProfileBtn">
                <span class="adm-avatar">
                    <?php if ($adminAvatarUrl): ?>
                        <img src="<?= h($adminAvatarUrl) ?>" alt="<?= h($admin['nama_admin']) ?>">
                    <?php else: ?>
                        <i class="bi bi-person-fill"></i>
                    <?php endif; ?>
                </span>
                <span class="adm-user-meta">
                    <strong><?= h($admin['nama_admin']) ?></strong>
                    <small><?= h($admin['jabatan'] ?: 'Admin SCconnect') ?></small>
                </span>
            </button>
            <div class="adm-popover" id="admProfilePop">
                <h4>Akun Admin</h4>
                <a href="pengaturan.php"><i class="bi bi-person-gear"></i> Pengaturan Profil</a>
                <a href="../ADMIN/login.php"><i class="bi bi-shield-check"></i> Portal Admin Ketua Club</a>
                <a href="../USER/home.php" target="_blank"><i class="bi bi-box-arrow-up-right"></i> Buka Portal Mahasiswa</a>
                <a href="logout.php" style="color:#b91c1c;"><i class="bi bi-box-arrow-right"></i> Keluar</a>
            </div>
        </div>

        <div class="adm-popup-wrap">
            <button type="button" class="adm-icon-btn" id="admMoreBtn" aria-label="Menu lainnya">
                <i class="bi bi-three-dots-vertical"></i>
            </button>
            <div class="adm-popover" id="admMorePop">
                <h4>Opsi Cepat</h4>
                <button type="button" id="admThemeToggle"><i class="bi bi-moon-stars"></i> Ganti Tema Terang / Gelap</button>
                <a href="../USER/home.php"><i class="bi bi-people"></i> Lihat Portal User</a>
                <a href="laporan.php"><i class="bi bi-megaphone"></i> Buat Pengumuman</a>
            </div>
        </div>
    </div>
</header>

<div class="adm-backdrop" id="admBackdrop"></div>
<aside class="adm-sidebar" id="admSidebar" aria-label="Menu Admin">
    <div class="adm-club-emblem">
        <div class="adm-club-emblem-box">
            <?php if ($sidebarEmblemUrl): ?>
                <img src="<?= h($sidebarEmblemUrl) ?>" alt="<?= h($sidebarClub['nama_club'] ?? 'SCconnect') ?>">
            <?php else: ?>
                <i class="bi bi-shield-fill" style="font-size:44px;color:var(--primary);"></i>
            <?php endif; ?>
        </div>
        <form method="GET" style="width:100%;">
            <select name="club_scope" class="adm-scope-select" onchange="this.form.submit()" title="Pilih cakupan club yang dikelola">
                <option value="all" <?= $activeClub === null ? 'selected' : '' ?>>Semua Club (<?= count($allClubs) ?>)</option>
                <?php foreach ($allClubs as $c): ?>
                    <option value="<?= (int)$c['id_club'] ?>" <?= ($activeClub && (int)$activeClub['id_club'] === (int)$c['id_club']) ? 'selected' : '' ?>>
                        <?= h($c['nama_club']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <nav class="adm-side-menu">
        <?php foreach ($menus as $m): $isActive = $m['key'] === $activeKey; ?>
            <a class="adm-side-link <?= $isActive ? 'active' : '' ?>" href="<?= h($m['href']) ?>">
                <i class="bi <?= h($m['icon']) ?>"></i>
                <span><?= h($m['label']) ?></span>
                <?php if (!empty($m['badge'])): ?>
                    <span class="adm-side-badge"><?= (int)$m['badge'] ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="adm-side-bottom">
        <a class="adm-side-link" href="logout.php">
            <i class="bi bi-box-arrow-right"></i>
            <span>Keluar</span>
        </a>
    </div>
</aside>

<main class="adm-main">
    <div class="adm-container">
    <?php
}

function render_admin_layout_end(): void {
    ?>
    </div>
</main>
<script>
(() => {
    const sb = document.getElementById('admSidebar');
    const bd = document.getElementById('admBackdrop');
    const mt = document.getElementById('admMobileToggle');
    function closeSb(){ sb?.classList.remove('open'); bd?.classList.remove('open'); }
    mt?.addEventListener('click', () => {
        const o = !sb.classList.contains('open');
        sb.classList.toggle('open', o);
        bd?.classList.toggle('open', o);
    });
    bd?.addEventListener('click', closeSb);

    const pops = [
        ['admNotifBtn', 'admNotifPop'],
        ['admProfileBtn', 'admProfilePop'],
        ['admMoreBtn', 'admMorePop']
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
        if (!e.target.closest('.adm-popup-wrap')) closePops();
    });

    if (localStorage.getItem('scconnect-theme') === 'dark') document.body.classList.add('dark');
    document.getElementById('admThemeToggle')?.addEventListener('click', () => {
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
