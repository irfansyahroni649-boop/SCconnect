<?php
require_once __DIR__ . '/common.php';

$user = get_logged_user();
$userId = (int)($user['id_user'] ?? 1);
$unread = get_unread_notif_count($userId);
$title = 'Club Saya';

$bulanEng = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
$bulanIndo = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

// Ambil data keanggotaan mahasiswa dari database
$userMemberships = [];
try {
    $stmtMembers = $conn->prepare("
        SELECT cm.id_member, cm.id_club, cm.tanggal_gabung, cm.status,
               c.nama_club, c.deskripsi, c.gambar, c.logo, c.bendera, c.lokasi, c.ketua_club,
               cat.nama_category as category,
               COALESCE(NULLIF(c.ketua_club, ''), adm.nama_admin, 'Pengurus Club') as leader_name
        FROM club_members cm
        JOIN clubs c ON cm.id_club = c.id_club
        LEFT JOIN categories cat ON c.id_category = cat.id_category
        LEFT JOIN admins adm ON c.id_admin = adm.id_admin
        WHERE cm.id_user = ?
        ORDER BY cm.tanggal_gabung DESC, cm.id_member DESC
    ");
    $stmtMembers->execute([$userId]);
    $userMemberships = $stmtMembers->fetchAll();
} catch (Exception $e) {
    $userMemberships = [];
}

$currentClubs = [];
$historyClubs = [];
$joinedClubIds = [];

foreach ($userMemberships as $m) {
    $joinedClubIds[] = (int)$m['id_club'];
    $slug = slugify($m['nama_club']);
    $dateFormatted = !empty($m['tanggal_gabung']) ? date('j F Y', strtotime($m['tanggal_gabung'])) : '2026';
    $dateFormatted = str_replace($bulanEng, $bulanIndo, $dateFormatted);

    $statusRaw = $m['status'];
    $statusType = 'neutral';
    $statusLabel = 'Riwayat';
    $dateLabel = 'Tanggal Daftar';

    if ($statusRaw === 'Approved') {
        $statusType = 'active';
        $statusLabel = 'Anggota Aktif';
        $dateLabel = 'Tanggal Bergabung';
    } elseif ($statusRaw === 'Pending') {
        $statusType = 'pending';
        $statusLabel = 'Menunggu Persetujuan';
        $dateLabel = 'Tanggal Daftar';
    } elseif ($statusRaw === 'Rejected') {
        $statusType = 'rejected';
        $statusLabel = 'Pendaftaran Ditolak';
        $dateLabel = 'Tanggal Pengajuan';
    }

    $flagOrLogo = resolve_club_logo($m) ?: resolve_club_flag($m);

    $clubData = [
        'id_club' => (int)$m['id_club'],
        'name' => $m['nama_club'],
        'slug' => $slug,
        'category' => $m['category'] ?? 'Umum',
        'description' => $m['deskripsi'] ?? 'Komunitas dan kegiatan mahasiswa di kampus.',
        'leader' => $m['leader_name'] ?? 'Pengurus Club',
        'date_label' => $dateLabel,
        'date' => $dateFormatted,
        'status_raw' => $statusRaw,
        'status' => $statusLabel,
        'status_type' => $statusType,
        'image' => $flagOrLogo,
        'icon' => get_club_icon($m['nama_club'], $m['category'] ?? '')
    ];

    if ($statusRaw === 'Approved' || $statusRaw === 'Pending') {
        $currentClubs[] = $clubData;
    }

    $historyClubs[] = $clubData;
}

// Ambil daftar Club Tersimpan dari tabel saved_clubs
$savedClubs = [];
$savedClubIds = [];
try {
    $stmtSaved = $conn->prepare("
        SELECT c.*, cat.nama_category as category,
               COALESCE(NULLIF(c.ketua_club, ''), adm.nama_admin, 'Pengurus Club') as leader_name,
               sc.created_at as saved_at
        FROM saved_clubs sc
        JOIN clubs c ON sc.id_club = c.id_club
        LEFT JOIN categories cat ON c.id_category = cat.id_category
        LEFT JOIN admins adm ON c.id_admin = adm.id_admin
        WHERE sc.id_user = ?
        ORDER BY sc.created_at DESC, sc.id_saved DESC
    ");
    $stmtSaved->execute([$userId]);
    foreach ($stmtSaved->fetchAll() as $sc) {
        $savedClubIds[] = (int)$sc['id_club'];
        $savedClubs[] = [
            'id_club' => (int)$sc['id_club'],
            'name' => $sc['nama_club'],
            'slug' => slugify($sc['nama_club']),
            'category' => $sc['category'] ?? 'Umum',
            'description' => $sc['deskripsi'] ?? '',
            'leader' => $sc['leader_name'] ?? 'Pengurus Club',
            'icon' => get_club_icon($sc['nama_club'], $sc['category'] ?? ''),
            'image' => resolve_club_logo($sc) ?: resolve_club_flag($sc)
        ];
    }
} catch (Exception $e) {
    $savedClubs = [];
}

// Rekomendasi Club Lainnya (yang belum diikuti user)
$recommendations = [];
try {
    if (!empty($joinedClubIds)) {
        $placeholders = implode(',', array_fill(0, count($joinedClubIds), '?'));
        $stmtRec = $conn->prepare("
            SELECT c.*, cat.nama_category as category
            FROM clubs c
            LEFT JOIN categories cat ON c.id_category = cat.id_category
            WHERE c.id_club NOT IN ($placeholders)
            ORDER BY FIELD(c.nama_club, 'Seni & Desain', 'Shorinji Kempo', 'Basket Club') DESC, c.id_club ASC
            LIMIT 3
        ");
        $stmtRec->execute($joinedClubIds);
        $recRaw = $stmtRec->fetchAll();
    } else {
        $recRaw = $conn->query("
            SELECT c.*, cat.nama_category as category
            FROM clubs c
            LEFT JOIN categories cat ON c.id_category = cat.id_category
            ORDER BY c.id_club ASC
            LIMIT 3
        ")->fetchAll();
    }

    foreach ($recRaw as $rc) {
        $recommendations[] = [
            'id_club' => (int)$rc['id_club'],
            'name' => $rc['nama_club'],
            'slug' => slugify($rc['nama_club']),
            'category' => $rc['category'] ?? 'Umum',
            'icon' => get_club_icon($rc['nama_club'], $rc['category'] ?? ''),
            'image' => resolve_club_logo($rc) ?: resolve_club_flag($rc)
        ];
    }
} catch (Exception $e) {
    $recommendations = [];
}

$activeTab = $_GET['tab'] ?? 'current';
if (!in_array($activeTab, ['current', 'history', 'saved'], true)) {
    $activeTab = 'current';
}

$tabs = [
    'current' => ['label' => 'Club Saat Ini', 'count' => count($currentClubs)],
    'history' => ['label' => 'Riwayat Pendaftaran', 'count' => count($historyClubs)],
    'saved'   => ['label' => 'Club Tersimpan', 'count' => count($savedClubs)]
];

$menus = [
    ['label' => 'Home', 'icon' => 'bi-house-door-fill', 'href' => 'home.php'],
    ['label' => 'Explore Club', 'icon' => 'bi-grid', 'href' => 'explore_club.php'],
    ['label' => 'Jadwal', 'icon' => 'bi-calendar3', 'href' => 'jadwal.php'],
    ['label' => 'Absen', 'icon' => 'bi-clipboard2-check', 'href' => 'absen.php'],
    ['label' => 'Club Saya', 'icon' => 'bi-grid-3x3-gap-fill', 'href' => 'club_saya.php'],
    ['label' => 'Profile', 'icon' => 'bi-person', 'href' => 'profile.php'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($title) ?> - SCconnect</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
<style>
:root{--primary:#800020;--primary-dark:#570018;--primary-accent:#A63D55;--soft:#F5E8EC;--soft-2:#EED5DD;--bg:#F5F5F7;--surface:#FFFFFF;--text:#333333;--muted:#6E6569;--border:#E5DADF;--header:88px;--sidebar:265px}
*{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;background:radial-gradient(circle at 92% 4%,rgba(128,0,32,.05),transparent 36%),var(--bg);color:var(--text);font-family:'Plus Jakarta Sans',Arial,sans-serif;-webkit-font-smoothing:antialiased;overflow-x:hidden}a{color:inherit;text-decoration:none}button,input{font:inherit}button{cursor:pointer}button:focus-visible,a:focus-visible,input:focus-visible{outline:3px solid #c65a75;outline-offset:2px}.bi{line-height:1}
.topbar{height:var(--header);position:sticky;top:0;z-index:50;display:grid;grid-template-columns:var(--sidebar) minmax(180px,1fr) auto;align-items:center;gap:24px;padding:0 28px 0 30px;background:rgba(255,255,255,.96);backdrop-filter:blur(8px);border-top:3px solid var(--primary);border-bottom:1px solid var(--border);box-shadow:0 4px 20px rgba(143,11,39,.04)}.brand img{display:block;width:190px;max-width:95%;height:50px;object-fit:contain;object-position:left center}.header-search{width:min(100%,580px);height:46px;margin:auto;display:flex;align-items:center;gap:12px;padding:0 17px;border:1px solid var(--border);border-radius:14px;background:#faf3f5}.header-search i{font-size:18px;color:var(--primary)}.header-search input{flex:1;min-width:0;border:0;outline:0;background:transparent;color:var(--text);font-size:13px}.header-actions{display:flex;align-items:center;gap:14px}.icon-btn{position:relative;display:grid;place-items:center;width:40px;height:40px;border:0;background:transparent;border-radius:10px;color:var(--text);font-size:21px}.icon-btn:hover,.user-summary:hover{background:var(--soft);color:var(--primary)}.notif-count{position:absolute;top:2px;right:2px;background:#c31c2a;color:#fff;border-radius:50%;font-size:10px;font-weight:800;min-width:17px;height:17px;display:grid;place-items:center}.user-summary{display:flex;align-items:center;gap:12px;border:0;background:transparent;padding:5px 8px;border-radius:12px;text-align:left}.avatar{width:44px;height:44px;background:#dedee2;border-radius:50%;display:grid;place-items:center;color:#888;font-size:21px;overflow:hidden;flex:none}.avatar img{width:100%;height:100%;object-fit:cover;object-position:center 25%}.user-info{display:grid;gap:2px;min-width:110px}.user-info strong{font-size:13px;font-weight:700}.user-info small{font-size:11px;color:var(--muted)}.mobile-toggle{display:none}.popup-anchor{position:relative}.popover{display:none;position:absolute;top:calc(100% + 12px);right:0;min-width:220px;max-width:90vw;background:var(--surface);padding:14px;border:1px solid var(--border);border-radius:14px;box-shadow:0 14px 40px #0002;z-index:90}.popover.open{display:block}.popover h3{margin:0 0 8px;font-size:13px;color:var(--muted);text-transform:uppercase}.popover a,.popover button{display:flex;align-items:center;gap:10px;width:100%;padding:9px 10px;border:0;border-radius:8px;background:transparent;text-align:left;font-size:13px;color:var(--text)}.popover a:hover,.popover button:hover{background:var(--soft);color:var(--primary)}
.sidebar{position:fixed;z-index:35;top:var(--header);bottom:0;left:0;width:var(--sidebar);padding:32px 18px 23px;background:var(--surface);border-right:1px solid var(--border);display:flex;flex-direction:column;overflow-y:auto}.side-menu{display:flex;flex-direction:column;gap:8px}.side-link{display:flex;align-items:center;gap:20px;min-height:52px;padding:0 22px;border-radius:12px;font-size:14px;font-weight:700;transition:.2s}.side-link i{width:26px;text-align:center;font-size:23px}.side-link:hover,.side-link.active{background:linear-gradient(90deg,var(--soft) 0%,var(--soft-2) 100%);color:var(--primary)}.side-link.active{font-weight:800;box-shadow:inset 3.5px 0 0 var(--primary)}.side-bottom{margin-top:auto;padding-top:24px}
.main{margin-left:var(--sidebar);min-height:calc(100vh - var(--header));padding:32px clamp(20px,4vw,56px) 60px}.content-inner{max-width:1180px;margin:0 auto}.page-heading h1{font-size:clamp(26px,2.8vw,32px);line-height:1.2;letter-spacing:-1px;margin:0 0 6px;font-weight:800;color:#241118}.page-heading p{font-size:14px;line-height:1.6;color:var(--muted);margin:0 0 22px}.tabs{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px}.tab{border:1px solid var(--border);border-radius:10px;background:#fff;color:var(--text);padding:13px 22px;font-size:13px;font-weight:700;transition:.2s}.tab:hover{background:#fff0f3;border-color:#d8a3b0}.tab.active{background:var(--soft);color:var(--primary);border-color:var(--soft);box-shadow:inset 0 -3.5px 0 var(--primary);border-radius:10px 10px 2px 2px}.tab-panel[hidden]{display:none!important}.club-list{display:grid;gap:18px}
.membership-card{display:grid;grid-template-columns:144px minmax(0,1fr) auto;gap:22px;align-items:center;min-height:170px;background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:18px;box-shadow:0 5px 18px rgba(143,11,39,.04);transition:.2s}.membership-card:hover,.mini-card:hover{border-color:#d8a3b0;box-shadow:0 10px 26px rgba(143,11,39,.09)}
.club-logo{width:144px;height:140px;border-radius:14px;background:#f3f3f6;border:1px solid var(--border);display:flex;align-items:center;justify-content:center;overflow:hidden;position:relative}.club-logo img{width:100%;height:100%;object-fit:cover;object-position:center;display:block}.club-logo .logo-placeholder{width:100%;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:5px;color:var(--primary);padding:8px;text-align:center}.club-logo .logo-placeholder i{font-size:32px}.club-logo .logo-placeholder span{font-size:10px;font-weight:700;color:#555}
.membership-info{min-width:0}.membership-top{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.membership-top h2{font-size:21px;letter-spacing:-.5px;margin:0;font-weight:800}
.cat-pill{display:inline-flex;align-items:center;padding:6px 14px;border-radius:10px;font-size:12px;font-weight:700;background:#dcfce7;color:#1e7e4f;white-space:nowrap}
.cat-pill.seni{background:#fce7f3;color:#9d174d}.cat-pill.teknologi{background:#dbeafe;color:#1d4ed8}.cat-pill.esport{background:#ede9fe;color:#6d28d9}.cat-pill.sosial{background:#dcfce7;color:#1e7e4f}.cat-pill.lainnya{background:#f3f4f6;color:#4b5563}
.status{display:inline-flex;align-items:center;gap:7px;padding:7px 14px;border-radius:10px;font-size:12px;font-weight:700;white-space:nowrap}.status.active{background:#dcfce7;color:#1e7e4f}.status.pending{background:#fef0c7;color:#b46914}.status.rejected{background:#fee2e2;color:#b91c1c}.status.neutral{background:#f1f1f4;color:#666}
.membership-info>p{font-size:13px;line-height:1.55;color:var(--muted);margin:10px 0 14px}.club-meta{display:flex;gap:clamp(18px,5vw,68px);flex-wrap:wrap}.meta-item{display:flex;align-items:center;gap:10px;font-size:12px}.meta-item i{font-size:23px;color:#333}.meta-item span{display:grid;gap:2px}.meta-item small{font-size:11px;color:var(--muted)}.meta-item strong{font-weight:600;color:var(--text)}
.card-actions{height:100%;display:flex;flex-direction:column;align-items:flex-end;justify-content:space-between;gap:12px;position:relative}.more-card{border:0;background:transparent;color:var(--muted);padding:6px;font-size:19px;border-radius:8px}.more-card:hover{background:var(--soft);color:var(--primary)}.card-menu{display:none;position:absolute;top:34px;right:0;min-width:190px;background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:8px;box-shadow:0 12px 30px rgba(0,0,0,.12);z-index:20}.card-menu.open{display:block}.card-menu a,.card-menu button{display:flex;align-items:center;gap:8px;width:100%;padding:8px 10px;border:0;border-radius:8px;background:transparent;font-size:12px;font-weight:600;color:var(--text);text-align:left}.card-menu a:hover,.card-menu button:hover{background:var(--soft);color:var(--primary)}.card-menu button.danger:hover{background:#fee2e2;color:#b91c1c}
.detail-btn{border:1.5px solid var(--primary);color:var(--primary);background:transparent;border-radius:8px;padding:10px 18px;font-size:12px;font-weight:700;white-space:nowrap;transition:.2s}.detail-btn:hover{background:var(--primary);color:#fff}
.recommend-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:28px 0 14px}.recommend-heading h2{font-size:17px;letter-spacing:-.4px;margin:0;font-weight:800}.view-all{font-size:12px;font-weight:800;color:var(--primary);white-space:nowrap}.view-all i{margin-left:6px}
.mini-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}.mini-card{display:flex;align-items:center;gap:14px;min-width:0;border:1px solid var(--border);background:var(--surface);border-radius:12px;padding:10px;transition:.2s;position:relative}.mini-icon{width:78px;height:76px;flex:none;display:flex;align-items:center;justify-content:center;border-radius:10px;background:#f3f3f6;color:var(--primary);font-size:30px;overflow:hidden;border:1px solid var(--border)}.mini-icon img{width:100%;height:100%;object-fit:cover;object-position:center;display:block}.mini-card strong{display:block;font-size:14px;font-weight:800;line-height:1.35;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.mini-card small{display:block;font-size:12px;color:var(--muted);margin-top:3px}
.saved-card-actions{margin-left:auto;display:flex;align-items:center;gap:8px}
.unsave-btn{border:1px solid var(--border);background:var(--surface);color:var(--primary);width:34px;height:34px;border-radius:8px;display:grid;place-items:center;font-size:14px;flex:none}
.unsave-btn:hover{background:#fee2e2;border-color:#fca5a5;color:#b91c1c}
.empty{padding:36px;text-align:center;border:1px dashed var(--border);border-radius:12px;color:var(--muted);font-size:13px}.sidebar-backdrop{display:none}
body.dark{--bg:#15151a;--surface:#1e1e25;--text:#f6f4f6;--muted:#b1b1ba;--border:#34343d;--soft:#392029}body.dark .header-search,body.dark .tab{background:#292930;color:var(--text)}body.dark .tab.active{background:var(--soft);color:#ff9aac}body.dark .club-logo,body.dark .mini-icon{background:#292930;border-color:#3a3a45}body.dark .meta-item i{color:#ccc}body.dark .status.neutral{background:#303039;color:#ddd}
.mobile-bottom-nav{display:none}
@media(max-width:1200px){:root{--sidebar:225px}.topbar{gap:16px;padding:0 22px}.brand img{width:184px}.sidebar{padding:27px 14px}.side-link{gap:15px;padding:0 16px}.main{padding:30px 28px 50px}.membership-card{grid-template-columns:120px minmax(0,1fr) auto;gap:15px}.club-logo{width:120px;height:120px}.club-meta{gap:18px}.mini-icon{width:64px;height:64px}}
@media(max-width:960px){:root{--sidebar:78px}.topbar{grid-template-columns:78px minmax(150px,1fr) auto;padding:0 20px;gap:16px}.brand img{width:145px;height:46px;object-fit:contain;object-position:left}.sidebar{padding:25px 10px}.side-link{justify-content:center;padding:0;gap:0}.side-link span{display:none}.side-link i{font-size:24px}.membership-card{grid-template-columns:108px minmax(0,1fr)}.club-logo{width:108px;height:108px}.card-actions{grid-column:2;flex-direction:row;align-items:center;justify-content:flex-end;height:auto}.mini-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:650px){:root{--header:72px;--sidebar:0px}.topbar{grid-template-columns:auto 1fr auto;gap:10px;padding:0 12px}.mobile-toggle{display:grid}.brand img{width:135px;height:52px;object-fit:contain}.header-search{display:none}.header-actions{gap:3px}.user-info,.more-btn{display:none}.avatar{width:37px;height:37px}.sidebar{width:255px;transform:translateX(-105%);transition:transform .25s}.sidebar.open{transform:translateX(0)}.sidebar .side-link{justify-content:flex-start;padding:0 20px;gap:20px}.sidebar .side-link span{display:inline}.sidebar-backdrop.open{display:block;position:fixed;inset:var(--header) 0 0;z-index:30;background:#0005}.main{margin-left:0;padding:20px 14px 92px}.tabs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px}.tab{padding:11px 5px;font-size:10.5px;line-height:1.35}.membership-card{grid-template-columns:82px minmax(0,1fr);gap:12px;padding:12px;align-items:start}.club-logo{width:82px;height:82px}.club-logo .logo-placeholder i{font-size:26px}.membership-top h2{font-size:17px}.status,.cat-pill{padding:5px 9px;font-size:10px}.membership-info>p{font-size:12px;margin:8px 0}.club-meta{gap:12px}.meta-item{font-size:11px}.meta-item i{font-size:18px}.card-actions{grid-column:1/-1}.mini-grid{grid-template-columns:1fr}.mini-icon{width:64px;height:64px}.mobile-bottom-nav{display:grid;grid-template-columns:repeat(5,1fr);position:fixed;bottom:0;left:0;right:0;z-index:60;height:66px;background:rgba(255,255,255,.97);backdrop-filter:blur(10px);border-top:1px solid var(--border);box-shadow:0 -4px 20px rgba(128,0,32,.07)}.mbn-link{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;font-size:10.5px;font-weight:700;color:var(--muted);padding:6px 2px}.mbn-link i{font-size:19px}.mbn-link.active{color:var(--primary)}body.dark .mobile-bottom-nav{background:rgba(30,30,37,.97);border-top-color:#34343d}}
</style>
</head>
<body>
<header class="topbar">
 <button class="icon-btn mobile-toggle" id="menuToggle" type="button" aria-label="Buka navigasi" aria-controls="sidebar" aria-expanded="false"><i class="bi bi-list"></i></button>
 <a class="brand" href="home.php" aria-label="SCconnect Beranda"><img src="../assets/logo.jpeg" alt="SCconnect"></a>
 <form class="header-search" id="topSearchForm" action="explore_club.php" method="GET" role="search"><i class="bi bi-search"></i><input id="topSearch" name="q" type="search" placeholder="Cari club, kegiatan, atau kata kunci" aria-label="Cari club"></form>
 <div class="header-actions">
  <div class="popup-anchor"><a class="icon-btn notif-bell" href="notifikasi.php" id="notificationButton" aria-label="Notifikasi" title="Buka Notifikasi"><i class="bi bi-bell-fill"></i><?php if($unread > 0): ?><span class="notif-count"><?= $unread ?></span><?php endif; ?></a><div class="popover" id="notificationPopover"><h3>Notifikasi</h3><p style="font-size:12px;color:var(--muted);margin:0 0 8px;">Anda memiliki <?= $unread ?> notifikasi belum dibaca.</p><a href="notifikasi.php" style="color:var(--primary);font-weight:700;">Buka Halaman Notifikasi &rarr;</a></div></div>
  <?php $userAvatarSrc = user_avatar_url($user['foto']); ?>
  <div class="popup-anchor"><button class="user-summary" type="button" id="profileButton" aria-expanded="false" aria-controls="profilePopover"><span class="avatar"><?php if ($userAvatarSrc): ?><img src="<?= h($userAvatarSrc) ?>" alt="<?= h($user['nama']) ?>"><?php else: ?><i class="bi bi-person-fill"></i><?php endif; ?></span><span class="user-info"><strong><?= h($user['nama']) ?></strong><small><?= h($user['role']) ?></small></span></button><div class="popover" id="profilePopover"><h3>Akun Mahasiswa</h3><a href="profile.php"><i class="bi bi-person"></i> Lihat profil</a><a href="edit_profile.php"><i class="bi bi-person-gear"></i> Edit profil</a><a href="logout.php"><i class="bi bi-box-arrow-right"></i> Keluar</a></div></div>
  <div class="popup-anchor"><button class="icon-btn more-btn" type="button" id="moreButton" aria-label="Pengaturan" aria-expanded="false" aria-controls="morePopover"><i class="bi bi-three-dots-vertical"></i></button><div class="popover" id="morePopover"><h3>Pengaturan</h3><button type="button" id="themeToggle"><i class="bi bi-moon-stars"></i> Ganti tema terang / gelap</button><a href="notifikasi.php"><i class="bi bi-bell"></i> Pemberitahuan notifikasi</a><a href="../ADMIN/login.php"><i class="bi bi-shield-lock"></i> Portal Admin</a></div></div>
 </div>
</header>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<aside class="sidebar" id="sidebar" aria-label="Menu utama"><nav class="side-menu">
<?php foreach($menus as $menu): $active = $menu['label'] === 'Club Saya'; ?>
<a class="side-link <?= $active ? 'active' : '' ?>" href="<?= h($menu['href']) ?>" <?= $active ? 'aria-current="page"' : '' ?>><i class="bi <?= h($menu['icon']) ?>" aria-hidden="true"></i><span><?= h($menu['label']) ?></span></a>
<?php endforeach; ?>
</nav><div class="side-bottom"><a class="side-link" href="logout.php"><i class="bi bi-box-arrow-right"></i><span>Keluar</span></a></div></aside>
<main class="main"><div class="content-inner">
 <div class="page-heading"><h1>Club Saya</h1><p>Kelola keanggotaan, pantau status pendaftaran, dan lihat aktivitas club kamu.</p></div>
 <div class="tabs" role="tablist" aria-label="Kategori club saya">
 <?php foreach($tabs as $key=>$tab): ?>
    <button class="tab <?= $key === $activeTab ? 'active' : '' ?>" type="button" id="tab-<?= h($key) ?>" role="tab" aria-controls="panel-<?= h($key) ?>" aria-selected="<?= $key === $activeTab ? 'true' : 'false' ?>" data-tab="<?= h($key) ?>"><?= h($tab['label']) ?> (<?= (int)$tab['count'] ?>)</button>
 <?php endforeach; ?>
 </div>

 <!-- Panel: Club Saat Ini -->
 <section class="tab-panel" id="panel-current" role="tabpanel" aria-labelledby="tab-current" <?= $activeTab !== 'current' ? 'hidden' : '' ?>>
    <div class="club-list">
    <?php if(empty($currentClubs)): ?>
        <div class="empty">
            <i class="bi bi-info-circle" style="font-size:24px;display:block;margin-bottom:8px;"></i>
            Belum ada club yang kamu ikuti saat ini. Jelajahi pilihan club kampus di menu <a href="explore_club.php" style="color:var(--primary);font-weight:700;">Explore Club</a>.
        </div>
    <?php else: ?>
        <?php foreach($currentClubs as $club):
            $catClass = strtolower(preg_replace('/[^a-z]+/i', '', $club['category']));
            $isSaved = in_array($club['id_club'], $savedClubIds, true);
            $imgPath = club_image($club['image']);
            $imgMeta = $imgPath ? get_club_image_style($imgPath) : null;
            $fallbackBg = get_club_fallback_theme($club['category']);
        ?>
        <article class="membership-card" data-name="<?= h(strtolower($club['name'].' '.$club['category'])) ?>">
            <div class="club-logo" style="background: <?= h($imgMeta ? $imgMeta['bg'] : $fallbackBg) ?>;">
                <?php if($imgPath): ?>
                    <img src="<?= h($imgPath) ?>"
                         alt="Bendera / Logo <?= h($club['name']) ?>"
                         style="object-fit: <?= $imgMeta['fit'] ?>; object-position: <?= $imgMeta['pos'] ?>; padding: <?= $imgMeta['pad'] ?>; clip-path: <?= $imgMeta['clip'] ?>;"
                         loading="lazy">
                <?php else: ?>
                    <div class="logo-placeholder">
                        <i class="bi <?= h($club['icon']) ?>" aria-hidden="true"></i>
                        <span><?= h($club['category']) ?></span>
                    </div>
                <?php endif; ?>
            </div>
            <div class="membership-info">
                <div class="membership-top">
                    <h2><?= h($club['name']) ?></h2>
                    <span class="cat-pill <?= h($catClass) ?>"><?= h($club['category']) ?></span>
                    <span class="status <?= h($club['status_type']) ?>">
                        <i class="bi <?= $club['status_type']==='active'?'bi-check-circle-fill':($club['status_type']==='pending'?'bi-clock-fill':'bi-x-circle-fill') ?>"></i>
                        <?= h($club['status']) ?>
                    </span>
                </div>
                <p><?= h($club['description']) ?></p>
                <div class="club-meta">
                    <div class="meta-item"><i class="bi bi-person"></i><span><small>Ketua Club</small><strong><?= h($club['leader']) ?></strong></span></div>
                    <div class="meta-item"><i class="bi bi-calendar3"></i><span><small><?= h($club['date_label']) ?></small><strong><?= h($club['date']) ?></strong></span></div>
                </div>
            </div>
            <div class="card-actions">
                <button type="button" class="more-card" aria-label="Menu opsi club"><i class="bi bi-three-dots-vertical"></i></button>
                <div class="card-menu">
                    <a href="detail_club.php?id=<?= (int)$club['id_club'] ?>&club=<?= h($club['slug']) ?>"><i class="bi bi-eye"></i> Lihat Detail</a>
                    <a href="club_action.php?action=toggle_save&id_club=<?= (int)$club['id_club'] ?>&redirect=club_saya.php"><i class="bi <?= $isSaved ? 'bi-bookmark-fill' : 'bi-bookmark' ?>"></i> <?= $isSaved ? 'Hapus dari Tersimpan' : 'Simpan Club' ?></a>
                    <?php if ($club['status_raw'] === 'Pending'): ?>
                        <form method="POST" action="club_action.php" onsubmit="return confirm('Batalkan pengajuan pendaftaran ke club ini?')">
                            <input type="hidden" name="action" value="cancel_pending">
                            <input type="hidden" name="id_club" value="<?= (int)$club['id_club'] ?>">
                            <input type="hidden" name="redirect" value="club_saya.php">
                            <button type="submit" class="danger"><i class="bi bi-x-circle"></i> Batalkan Pendaftaran</button>
                        </form>
                    <?php elseif ($club['status_raw'] === 'Approved'): ?>
                        <form method="POST" action="club_action.php" onsubmit="return confirm('Yakin ingin keluar dari club ini?')">
                            <input type="hidden" name="action" value="leave_club">
                            <input type="hidden" name="id_club" value="<?= (int)$club['id_club'] ?>">
                            <input type="hidden" name="redirect" value="club_saya.php">
                            <button type="submit" class="danger"><i class="bi bi-box-arrow-left"></i> Keluar dari Club</button>
                        </form>
                    <?php endif; ?>
                </div>
                <a class="detail-btn" href="detail_club.php?id=<?= (int)$club['id_club'] ?>&club=<?= h($club['slug']) ?>">Lihat Detail</a>
            </div>
        </article>
        <?php endforeach; ?>
    <?php endif; ?>
    </div>
 </section>

 <!-- Panel: Riwayat Pendaftaran -->
 <section class="tab-panel" id="panel-history" role="tabpanel" aria-labelledby="tab-history" <?= $activeTab !== 'history' ? 'hidden' : '' ?>>
    <div class="club-list">
    <?php if(empty($historyClubs)): ?>
        <div class="empty">
            <i class="bi bi-clock-history" style="font-size:24px;display:block;margin-bottom:8px;"></i>
            Belum ada riwayat pendaftaran club.
        </div>
    <?php else: ?>
        <?php foreach($historyClubs as $club):
            $catClass = strtolower(preg_replace('/[^a-z]+/i', '', $club['category']));
            $imgPath = club_image($club['image']);
            $imgMeta = $imgPath ? get_club_image_style($imgPath) : null;
            $fallbackBg = get_club_fallback_theme($club['category']);
        ?>
        <article class="membership-card" data-name="<?= h(strtolower($club['name'].' '.$club['category'])) ?>">
            <div class="club-logo" style="background: <?= h($imgMeta ? $imgMeta['bg'] : $fallbackBg) ?>;">
                <?php if($imgPath): ?>
                    <img src="<?= h($imgPath) ?>"
                         alt="Bendera / Logo <?= h($club['name']) ?>"
                         style="object-fit: <?= $imgMeta['fit'] ?>; object-position: <?= $imgMeta['pos'] ?>; padding: <?= $imgMeta['pad'] ?>; clip-path: <?= $imgMeta['clip'] ?>;"
                         loading="lazy">
                <?php else: ?>
                    <div class="logo-placeholder">
                        <i class="bi <?= h($club['icon']) ?>" aria-hidden="true"></i>
                        <span><?= h($club['category']) ?></span>
                    </div>
                <?php endif; ?>
            </div>
            <div class="membership-info">
                <div class="membership-top">
                    <h2><?= h($club['name']) ?></h2>
                    <span class="cat-pill <?= h($catClass) ?>"><?= h($club['category']) ?></span>
                    <span class="status <?= h($club['status_type']) ?>">
                        <i class="bi <?= $club['status_type']==='active'?'bi-check-circle-fill':($club['status_type']==='pending'?'bi-clock-fill':'bi-x-circle-fill') ?>"></i>
                        <?= h($club['status']) ?>
                    </span>
                </div>
                <p><?= h($club['description']) ?></p>
                <div class="club-meta">
                    <div class="meta-item"><i class="bi bi-person"></i><span><small>Ketua Club</small><strong><?= h($club['leader']) ?></strong></span></div>
                    <div class="meta-item"><i class="bi bi-calendar3"></i><span><small><?= h($club['date_label']) ?></small><strong><?= h($club['date']) ?></strong></span></div>
                </div>
            </div>
            <div class="card-actions">
                <a class="detail-btn" href="detail_club.php?id=<?= (int)$club['id_club'] ?>&club=<?= h($club['slug']) ?>">Lihat Detail</a>
            </div>
        </article>
        <?php endforeach; ?>
    <?php endif; ?>
    </div>
 </section>

 <!-- Panel: Club Tersimpan -->
 <section class="tab-panel" id="panel-saved" role="tabpanel" aria-labelledby="tab-saved" <?= $activeTab !== 'saved' ? 'hidden' : '' ?>>
    <div class="mini-grid">
    <?php if(empty($savedClubs)): ?>
        <div class="empty" style="grid-column: 1 / -1;">
            <i class="bi bi-bookmark" style="font-size:24px;display:block;margin-bottom:8px;"></i>
            Belum ada club tersimpan. Klik ikon <i class="bi bi-bookmark"></i> di <a href="explore_club.php" style="color:var(--primary);font-weight:700;">Explore Club</a> untuk menyimpan club favoritmu!
        </div>
    <?php else: ?>
        <?php foreach($savedClubs as $club):
            $imgPath = club_image($club['image']);
            $imgMeta = $imgPath ? get_club_image_style($imgPath) : null;
            $fallbackBg = get_club_fallback_theme($club['category']);
        ?>
        <div class="mini-card" data-name="<?= h(strtolower($club['name'].' '.$club['category'])) ?>">
            <a href="detail_club.php?id=<?= (int)$club['id_club'] ?>&club=<?= h($club['slug']) ?>" style="display:flex;align-items:center;gap:13px;min-width:0;flex:1;">
                <div class="mini-icon" style="background: <?= h($imgMeta ? $imgMeta['bg'] : $fallbackBg) ?>;">
                    <?php if($imgPath): ?>
                        <img src="<?= h($imgPath) ?>"
                             alt="<?= h($club['name']) ?>"
                             style="object-fit: <?= $imgMeta['fit'] ?>; object-position: <?= $imgMeta['pos'] ?>; padding: <?= $imgMeta['is_emblem'] ? '5px' : '0px' ?>; clip-path: <?= $imgMeta['clip'] ?>;"
                             loading="lazy">
                    <?php else: ?>
                        <i class="bi <?= h($club['icon']) ?>"></i>
                    <?php endif; ?>
                </div>
                <div style="min-width:0;">
                    <strong><?= h($club['name']) ?></strong>
                    <small><?= h($club['category']) ?></small>
                </div>
            </a>
            <div class="saved-card-actions">
                <a class="unsave-btn" href="club_action.php?action=toggle_save&id_club=<?= (int)$club['id_club'] ?>&redirect=<?= urlencode('club_saya.php?tab=saved') ?>" title="Hapus dari Club Tersimpan">
                    <i class="bi bi-bookmark-x-fill"></i>
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
    </div>
 </section>

 <section aria-labelledby="recommendTitle">
    <div class="recommend-heading">
        <h2 id="recommendTitle">Rekomendasi Club Lainnya</h2>
        <a class="view-all" href="explore_club.php">Lihat Semua <i class="bi bi-arrow-right"></i></a>
    </div>
    <div class="mini-grid">
    <?php foreach($recommendations as $club):
        $imgPath = club_image($club['image']);
        $imgMeta = $imgPath ? get_club_image_style($imgPath) : null;
        $fallbackBg = get_club_fallback_theme($club['category']);
    ?>
        <a class="mini-card" href="detail_club.php?id=<?= (int)$club['id_club'] ?>&club=<?= h($club['slug']) ?>">
            <div class="mini-icon" style="background: <?= h($imgMeta ? $imgMeta['bg'] : $fallbackBg) ?>;">
                <?php if($imgPath): ?>
                    <img src="<?= h($imgPath) ?>"
                         alt="<?= h($club['name']) ?>"
                         style="object-fit: <?= $imgMeta['fit'] ?>; object-position: <?= $imgMeta['pos'] ?>; padding: <?= $imgMeta['is_emblem'] ? '5px' : '0px' ?>; clip-path: <?= $imgMeta['clip'] ?>;"
                         loading="lazy">
                <?php else: ?>
                    <i class="bi <?= h($club['icon']) ?>"></i>
                <?php endif; ?>
            </div>
            <div style="min-width:0;">
                <strong><?= h($club['name']) ?></strong>
                <small><?= h($club['category']) ?></small>
            </div>
        </a>
    <?php endforeach; ?>
    </div>
 </section>

</div></main>
<nav class="mobile-bottom-nav" aria-label="Navigasi cepat mobile">
    <a class="mbn-link" href="home.php"><i class="bi bi-house-door-fill"></i><span>Home</span></a>
    <a class="mbn-link" href="explore_club.php"><i class="bi bi-grid"></i><span>Explore</span></a>
    <a class="mbn-link" href="jadwal.php"><i class="bi bi-calendar3"></i><span>Jadwal</span></a>
    <a class="mbn-link" href="absen.php"><i class="bi bi-clipboard2-check"></i><span>Absen</span></a>
    <a class="mbn-link active" href="club_saya.php"><i class="bi bi-grid-3x3-gap-fill"></i><span>Club Saya</span></a>
</nav>
<script>
(()=>{
const $=id=>document.getElementById(id),sidebar=$('sidebar'),toggle=$('menuToggle'),backdrop=$('sidebarBackdrop');
function closeSidebar(){sidebar.classList.remove('open');backdrop.classList.remove('open');toggle.setAttribute('aria-expanded','false')}
toggle.addEventListener('click',()=>{let open=!sidebar.classList.contains('open');sidebar.classList.toggle('open',open);backdrop.classList.toggle('open',open);toggle.setAttribute('aria-expanded',String(open))});backdrop.addEventListener('click',closeSidebar);sidebar.querySelectorAll('a').forEach(a=>a.addEventListener('click',closeSidebar));
const popups=[['notificationButton','notificationPopover'],['profileButton','profilePopover'],['moreButton','morePopover']];function closePopups(){popups.forEach(([b,p])=>{$(p)?.classList.remove('open');$(b)?.setAttribute('aria-expanded','false')});document.querySelectorAll('.card-menu').forEach(m=>m.classList.remove('open'))}popups.forEach(([b,p])=>$(b)?.addEventListener('click',e=>{e.stopPropagation();let open=!$(p).classList.contains('open');closePopups();$(p).classList.toggle('open',open);$(b).setAttribute('aria-expanded',String(open))}));
document.querySelectorAll('.more-card').forEach(btn=>btn.addEventListener('click',e=>{e.stopPropagation();const menu=btn.nextElementSibling;const wasOpen=menu.classList.contains('open');closePopups();menu.classList.toggle('open',!wasOpen)}));
document.addEventListener('click',e=>{if(!e.target.closest('.popup-anchor')&&!e.target.closest('.card-actions'))closePopups()});document.addEventListener('keydown',e=>{if(e.key==='Escape'){closePopups();closeSidebar()}});
if(localStorage.getItem('scconnect-theme')==='dark')document.body.classList.add('dark');
$('themeToggle')?.addEventListener('click',()=>{const d=document.body.classList.toggle('dark');localStorage.setItem('scconnect-theme',d?'dark':'light');closePopups()});
document.querySelectorAll('.tab').forEach(tab=>tab.addEventListener('click',()=>{document.querySelectorAll('.tab').forEach(t=>{let active=t===tab;t.classList.toggle('active',active);t.setAttribute('aria-selected',String(active))});document.querySelectorAll('.tab-panel').forEach(p=>p.hidden=p.id!=='panel-'+tab.dataset.tab)}));
})();
</script>
</body></html>
