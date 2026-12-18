<?php
require_once __DIR__ . '/common.php';

$user = get_logged_user();
$userId = $user['id_user'] ?? 1;
$unread = get_unread_notif_count($userId);
$title = 'Beranda';

// Ambil statistik ringkas user yang sedang login
$myClubStatusMap = [];
$statMyClubs = 0;
$statSavedClubs = 0;
$statMyEvents = 0;
$openAttCount = 0;
$openAttLatest = null;
$upcomingEvents = [];
$latestAnnouncements = [];

try {
    $stmtMem = $conn->prepare("SELECT id_club, status FROM club_members WHERE id_user = ?");
    $stmtMem->execute([$userId]);
    $approvedClubIds = [];
    while ($m = $stmtMem->fetch()) {
        $myClubStatusMap[(int)$m['id_club']] = $m['status'];
        if (in_array($m['status'], ['Approved', 'Pending'], true)) {
            $statMyClubs++;
        }
        if ($m['status'] === 'Approved') {
            $approvedClubIds[] = (int)$m['id_club'];
        }
    }

    if (!empty($approvedClubIds)) {
        $ph = implode(',', array_fill(0, count($approvedClubIds), '?'));
        $stOpenAtt = $conn->prepare("
            SELECT s.judul_sesi, s.kode_absen, c.nama_club
            FROM attendance_sessions s
            JOIN clubs c ON s.id_club = c.id_club
            LEFT JOIN attendance_records ar ON ar.id_session = s.id_session AND ar.id_user = ?
            WHERE s.id_club IN ($ph) AND s.status = 'Dibuka' AND ar.id_attendance IS NULL
            ORDER BY s.tanggal DESC, s.id_session DESC
        ");
        $stOpenAtt->execute(array_merge([$userId], $approvedClubIds));
        $openRows = $stOpenAtt->fetchAll();
        $openAttCount = count($openRows);
        $openAttLatest = $openRows[0] ?? null;
    }

    $stmtSav = $conn->prepare("SELECT COUNT(*) FROM saved_clubs WHERE id_user = ?");
    $stmtSav->execute([$userId]);
    $statSavedClubs = (int)$stmtSav->fetchColumn();

    $stmtEvReg = $conn->prepare("SELECT COUNT(*) FROM event_registrations WHERE id_user = ? AND status = 'Registered'");
    $stmtEvReg->execute([$userId]);
    $statMyEvents = (int)$stmtEvReg->fetchColumn();
} catch (Exception $e) {}

// Ambil club populer dari tabel clubs JOIN categories dan hitung anggota dari club_members
$clubs = [];
try {
    $stmtClubs = $conn->query("
        SELECT c.*, cat.nama_category as category,
               (SELECT COUNT(*) FROM club_members WHERE id_club = c.id_club AND status = 'Approved') as members_count
        FROM clubs c
        LEFT JOIN categories cat ON c.id_category = cat.id_category
        WHERE c.status = 'Aktif' OR c.status IS NULL
        ORDER BY c.id_club ASC
    ");
    $dbClubs = $stmtClubs->fetchAll();
    foreach ($dbClubs as $c) {
        $fc = format_club_data($c);
        $clubs[] = [
            'id_club' => $fc['id_club'],
            'name' => $fc['name'],
            'category' => $fc['category'],
            'members' => $fc['members'],
            'icon' => $fc['icon'],
            'image' => $fc['flag'] ?: $fc['image'],
            'slug' => $fc['slug'],
            'my_status' => $myClubStatusMap[$fc['id_club']] ?? null
        ];
    }
} catch (Exception $e) {}

// Ambil Event Terdekat dari Admin/Database
try {
    $stmtUpEv = $conn->query("
        SELECT e.*, c.nama_club, c.gambar as club_gambar, c.bendera as club_bendera
        FROM events e
        JOIN clubs c ON e.id_club = c.id_club
        ORDER BY CASE WHEN e.tanggal >= CURDATE() THEN 0 ELSE 1 END, e.tanggal ASC, e.waktu ASC
        LIMIT 3
    ");
    $upcomingEvents = $stmtUpEv->fetchAll();
} catch (Exception $e) {}

// Ambil Pengumuman Terbaru dari Admin/Database
try {
    $stmtAnn = $conn->query("
        SELECT a.*, c.nama_club, adm.nama_admin
        FROM announcements a
        LEFT JOIN clubs c ON a.id_club = c.id_club
        LEFT JOIN admins adm ON a.id_admin = adm.id_admin
        ORDER BY a.tanggal DESC, a.id_announcement DESC
        LIMIT 3
    ");
    $latestAnnouncements = $stmtAnn->fetchAll();
} catch (Exception $e) {}

if (empty($clubs)) {
    $clubs = [
        ['name' => 'Shorinji Kempo', 'category' => 'Olahraga', 'members' => '124 anggota', 'icon' => 'bi-shield-fill', 'image' => '../assets/bendera/shorinji-kempo.jpeg', 'slug' => 'shorinji-kempo', 'my_status' => null],
        ['name' => 'Satu Layar', 'category' => 'Seni', 'members' => '78 anggota', 'icon' => 'bi-camera-fill', 'image' => '../assets/galeri/satu-layar-1.jpg', 'slug' => 'satu-layar', 'my_status' => null],
        ['name' => 'Volly', 'category' => 'Olahraga', 'members' => '96 anggota', 'icon' => 'bi-trophy', 'image' => '../assets/bendera/volly.png', 'slug' => 'volly', 'my_status' => null],
        ['name' => 'Esport', 'category' => 'Esport', 'members' => '96 anggota', 'icon' => 'bi-controller', 'image' => '../assets/galeri/esport-1.jpg', 'slug' => 'esport', 'my_status' => null],
        ['name' => 'IoT & Networking', 'category' => 'Teknologi', 'members' => '72 anggota', 'icon' => 'bi-cpu', 'image' => '../assets/bendera/iot-networking.jpg', 'slug' => 'iot-networking', 'my_status' => null],
        ['name' => 'Modern Dance', 'category' => 'Seni', 'members' => '54 anggota', 'icon' => 'bi-music-note-beamed', 'image' => '../assets/bendera/modern-dance.svg', 'slug' => 'modern-dance', 'my_status' => null],
        ['name' => 'Programing', 'category' => 'Teknologi', 'members' => '65 anggota', 'icon' => 'bi-code-slash', 'image' => '../assets/bendera/programing.svg', 'slug' => 'programing', 'my_status' => null],
        ['name' => 'Mahupala', 'category' => 'Lainnya', 'members' => '82 anggota', 'icon' => 'bi-tree', 'image' => '../assets/bendera/mahupala.png', 'slug' => 'mahupala', 'my_status' => null],
        ['name' => 'Seni & Desain', 'category' => 'Seni', 'members' => '73 anggota', 'icon' => 'bi-palette', 'image' => '../assets/bendera/seni-desain.png', 'slug' => 'seni-desain', 'my_status' => null],
        ['name' => 'Game Developer', 'category' => 'Teknologi', 'members' => '48 anggota', 'icon' => 'bi-joystick', 'image' => '../assets/bendera/game-developer.png', 'slug' => 'game-developer', 'my_status' => null],
    ];
}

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
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ffffff">
    <title><?= htmlspecialchars($title) ?> - SCconnect</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <style>
        :root {
            --primary: #800020;
            --primary-dark: #570018;
            --primary-accent: #A63D55;
            --primary-soft: #F5E8EC;
            --primary-soft-2: #EED5DD;
            --bg: #F5F5F7;
            --surface: #FFFFFF;
            --text: #333333;
            --muted: #6E6569;
            --border: #E5DADF;
            --card: #F5F5F7;
            --shadow: 0 6px 24px rgba(128, 0, 32, .05);
            --header: 88px;
            --sidebar: 265px
        }

        * {
            box-sizing: border-box
        }

        html {
            scroll-behavior: smooth
        }

        body {
            margin: 0;
            background: radial-gradient(circle at 92% 4%, rgba(128, 0, 32, .05), transparent 36%), var(--bg);
            color: var(--text);
            font-family: 'Plus Jakarta Sans', Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden
        }

        button,
        input {
            font: inherit
        }

        button {
            cursor: pointer
        }

        a {
            color: inherit;
            text-decoration: none
        }

        button:focus-visible,
        a:focus-visible,
        input:focus-visible {
            outline: 3px solid rgba(162, 12, 44, .3);
            outline-offset: 3px
        }

        .bi {
            line-height: 1
        }

        /* Header */
        .topbar {
            height: var(--header);
            position: sticky;
            top: 0;
            z-index: 50;
            display: grid;
            grid-template-columns: var(--sidebar) minmax(250px, 1fr) auto;
            align-items: center;
            gap: 24px;
            padding: 0 28px 0 30px;
            background: rgba(255, 255, 255, .96);
            backdrop-filter: blur(8px);
            border-top: 3px solid var(--primary);
            border-bottom: 1px solid var(--border);
            box-shadow: 0 4px 20px rgba(143, 11, 39, .04)
        }

        .brand {
            display: flex;
            align-items: center;
            min-width: 0
        }

        .brand img {
            display: block;
            width: 190px;
            max-width: 95%;
            height: 50px;
            object-fit: contain;
            object-position: left center
        }

        .header-search {
            width: min(100%, 580px);
            height: 46px;
            margin: auto;
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 0 17px;
            border: 1px solid var(--border);
            border-radius: 14px;
            background: #faf3f5;
            transition: .2s
        }

        .header-search:focus-within {
            border-color: var(--primary);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(143, 11, 39, .10)
        }

        .header-search i {
            font-size: 20px;
            color: var(--primary)
        }

        .header-search input {
            min-width: 0;
            flex: 1;
            border: 0;
            outline: 0;
            background: transparent;
            color: var(--text);
            font-size: 12px
        }

        .header-search input::placeholder {
            color: #9a9ba2
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 19px
        }

        .icon-btn {
            position: relative;
            display: grid;
            place-items: center;
            width: 39px;
            height: 39px;
            background: transparent;
            border: 0;
            border-radius: 11px;
            color: var(--text);
            font-size: 22px
        }

        .icon-btn:hover {
            background: var(--primary-soft);
            color: var(--primary)
        }

        .notif-count {
            position: absolute;
            top: 1px;
            right: 1px;
            display: grid;
            place-items: center;
            min-width: 16px;
            height: 16px;
            padding: 0 3px;
            border-radius: 50%;
            background: #c31c2a;
            color: white;
            font-size: 10px;
            font-weight: 800
        }

        .user-summary {
            display: flex;
            align-items: center;
            gap: 12px;
            border: 0;
            background: transparent;
            text-align: left;
            border-radius: 12px;
            padding: 5px
        }

        .user-summary:hover {
            background: var(--primary-soft)
        }

        .avatar {
            width: 45px;
            height: 45px;
            flex: none;
            border-radius: 50%;
            background: #dedee1;
            display: grid;
            place-items: center;
            color: #85858d;
            font-size: 21px;
            overflow: hidden
        }

        .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center 25%;
            display: block
        }

        .user-info {
            display: grid;
            gap: 3px;
            min-width: 120px
        }

        .user-info strong {
            font-size: 12px;
            font-weight: 800;
            white-space: nowrap
        }

        .user-info small {
            font-size: 11px;
            color: var(--muted)
        }

        .mobile-toggle {
            display: none
        }

        .popup-anchor {
            position: relative
        }

        .popover {
            display: none;
            position: absolute;
            top: calc(100% + 14px);
            right: 0;
            min-width: 245px;
            max-width: min(340px, 90vw);
            padding: 15px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            box-shadow: 0 14px 40px rgba(0, 0, 0, .13);
            z-index: 80
        }

        .popover.open {
            display: block
        }

        .popover h3 {
            margin: 0 0 10px;
            font-size: 14px
        }

        .popover p {
            font-size: 12px;
            color: var(--muted);
            line-height: 1.7;
            margin: 0
        }

        .popover a {
            display: block;
            padding: 11px 8px;
            border-radius: 8px;
            font-size: 12px
        }

        .popover a:hover {
            background: var(--primary-soft);
            color: var(--primary)
        }

        /* Sidebar */
        .sidebar {
            position: fixed;
            z-index: 35;
            top: var(--header);
            bottom: 0;
            left: 0;
            width: var(--sidebar);
            padding: 35px 18px 23px;
            background: var(--surface);
            border-right: 1px solid var(--border);
            display: flex;
            flex-direction: column;
            overflow-y: auto
        }

        .side-menu {
            display: flex;
            flex-direction: column;
            gap: 9px
        }

        .side-link {
            display: flex;
            align-items: center;
            gap: 23px;
            min-height: 55px;
            padding: 0 23px;
            border-radius: 11px;
            font-size: 14px;
            font-weight: 700;
            transition: background .2s, color .2s
        }

        .side-link i {
            width: 28px;
            text-align: center;
            font-size: 25px;
            font-weight: 400
        }

        .side-link:hover,
        .side-link.active {
            background: linear-gradient(90deg, var(--primary-soft) 0%, var(--primary-soft-2) 100%);
            color: var(--primary)
        }

        .side-link.active {
            font-weight: 800;
            box-shadow: inset 3.5px 0 0 var(--primary)
        }

        .side-bottom {
            margin-top: auto;
            padding-top: 28px
        }

        .side-bottom .side-link:hover {
            background: #fff1f3
        }

        /* Content */
        .main {
            margin-left: var(--sidebar);
            min-height: calc(100vh - var(--header));
            padding: 36px clamp(24px, 5.3vw, 76px) 60px
        }

        .content-inner {
            max-width: 1200px;
            margin: 0 auto
        }

        .hero {
            position: relative;
            isolation: isolate;
            overflow: hidden;
            min-height: 287px;
            border-radius: 15px;
            background: linear-gradient(110deg, #750b1c 0%, #9c0e2a 60%, #b02b3c 100%);
            color: #fff;
            display: flex;
            align-items: center;
            padding: 30px 34px
        }

        .hero::before {
            content: '';
            position: absolute;
            inset: 0;
            z-index: -2;
            background-image: url('../assets/foto-home.jpeg');
            background-position: center 42%;
            background-size: cover
        }

        .hero::after {
            content: '';
            position: absolute;
            inset: 0;
            z-index: -1;
            background: linear-gradient(95deg, rgba(87, 0, 24, .97) 0%, rgba(128, 0, 32, .93) 40%, rgba(166, 61, 85, .60) 70%, rgba(87, 0, 24, .22) 100%)
        }

        .hero-content {
            max-width: 600px;
            width: 100%
        }

        .hero h1 {
            font-size: clamp(27px, 3vw, 37px);
            line-height: 1.19;
            letter-spacing: -1.25px;
            font-weight: 800;
            margin: 0 0 17px
        }

        .hero p {
            max-width: 450px;
            margin: 0 0 27px;
            font-size: 13px;
            line-height: 1.7;
            font-weight: 500;
            color: #fff1f3
        }

        .hero-search {
            display: flex;
            align-items: center;
            gap: 12px;
            max-width: 510px;
            height: 60px;
            background: #fff;
            border-radius: 13px;
            padding: 6px 6px 6px 20px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, .1)
        }

        .hero-search>i {
            color: #24242b;
            font-size: 23px
        }

        .hero-search input {
            flex: 1;
            min-width: 0;
            outline: 0;
            border: 0;
            color: #24242b;
            font-size: 13px
        }

        .hero-search input::placeholder {
            color: #999ba2
        }

        .hero-search button {
            height: 48px;
            width: 58px;
            border: 0;
            border-radius: 10px;
            background: var(--primary);
            color: white;
            font-size: 24px;
            display: grid;
            place-items: center;
            transition: .2s
        }

        .hero-search button:hover {
            background: var(--primary-dark)
        }

        .section-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            margin: 26px 0 24px
        }

        .section-heading h2 {
            font-size: 17px;
            font-weight: 800;
            letter-spacing: -.4px;
            margin: 0
        }

        .view-all {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            color: var(--primary);
            font-size: 12px;
            font-weight: 800;
            white-space: nowrap
        }

        .view-all:hover {
            text-decoration: underline
        }

        .club-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 18px 14px
        }

        .club-card {
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            min-width: 0;
            min-height: 175px;
            overflow: hidden;
            padding: 17px 15px;
            border-radius: 11px;
            background: linear-gradient(160deg, #e9e9ec, #dedee2);
            border: 1px solid #e5e5e9;
            transition: transform .2s, box-shadow .2s, border-color .2s
        }

        .club-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 25px rgba(36, 20, 25, .1);
            border-color: #d9b3bd
        }

        .club-card::after {
            content: '';
            position: absolute;
            inset: 0;
            pointer-events: none;
            background: linear-gradient(180deg, transparent 35%, rgba(255, 255, 255, .4) 100%)
        }

        .club-art {
            position: absolute;
            right: 14px;
            top: 15px;
            color: rgba(130, 130, 140, .19);
            font-size: 48px
        }

        .club-details {
            position: relative;
            z-index: 1
        }

        .club-card h3 {
            margin: 0 0 5px;
            font-size: 13px;
            font-weight: 800;
            letter-spacing: -.3px;
            line-height: 1.35;
            overflow-wrap: anywhere
        }

        .club-category {
            display: block;
            color: #777983;
            font-size: 11px;
            font-weight: 600;
            margin-bottom: 8px
        }

        .club-members {
            display: flex;
            align-items: center;
            gap: 7px;
            color: #858791;
            font-size: 10px;
            font-weight: 700
        }

        .club-members i {
            font-size: 11px
        }

        .empty-state {
            display: none;
            text-align: center;
            padding: 60px 20px;
            color: var(--muted);
            font-size: 13px
        }

        .empty-state i {
            display: block;
            font-size: 32px;
            margin-bottom: 12px
        }

        .sidebar-backdrop {
            display: none
        }

        /* Dark theme */
        body.dark {
            --bg: #15151a;
            --surface: #1e1e25;
            --text: #f6f4f6;
            --muted: #aaaab5;
            --border: #34343d;
            --primary-soft: #392029;
            --card: #2a2a32
        }

        .dark .header-search {
            background: #292930
        }

        .dark .header-search input {
            color: var(--text)
        }

        .dark .avatar {
            background: #3b3b45;
            color: #c1c1c9
        }

        .dark .club-card {
            background: linear-gradient(160deg, #35353d, #292930);
            border-color: #3b3b45
        }

        .dark .club-card::after {
            background: linear-gradient(180deg, transparent 35%, rgba(0, 0, 0, .12) 100%)
        }

        .dark .club-category,
        .dark .club-members {
            color: #b3b3bd
        }

        .dark .club-art {
            color: rgba(255, 255, 255, .09)
        }

        @media(max-width:1200px) {
            :root {
                --sidebar: 225px
            }

            .topbar {
                gap: 16px;
                padding: 0 22px
            }

            .brand img {
                width: 184px
            }

            .sidebar {
                padding: 27px 14px
            }

            .side-link {
                gap: 15px;
                padding: 0 16px
            }

            .main {
                padding: 30px 30px 50px
            }

            .club-grid {
                gap: 14px
            }

            .club-card {
                padding: 14px 12px
            }
        }

        @media(max-width:960px) {
            :root {
                --sidebar: 78px
            }

            .topbar {
                grid-template-columns: 78px minmax(150px, 1fr) auto;
                padding: 0 20px;
                gap: 16px
            }

            .brand img {
                width: 145px;
                height: 46px;
                object-fit: contain;
                object-position: left
            }

            .sidebar {
                padding: 25px 10px
            }

            .side-link {
                justify-content: center;
                padding: 0;
                gap: 0
            }

            .side-link span {
                display: none
            }

            .side-link i {
                font-size: 24px
            }

            .club-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr))
            }

            .hero {
                min-height: 275px
            }
        }

        @media(max-width:650px) {
            :root {
                --header: 72px;
                --sidebar: 0px
            }

            .topbar {
                grid-template-columns: auto 1fr auto;
                gap: 12px;
                padding: 0 15px
            }

            .mobile-toggle {
                display: grid
            }

            .brand img {
                width: 138px;
                height: 52px;
                object-fit: contain
            }

            .header-search {
                display: none
            }

            .header-actions {
                gap: 4px
            }

            .user-info,
            .more-btn {
                display: none
            }

            .avatar {
                width: 37px;
                height: 37px;
                border-radius: 50%;
                font-size: 18px
            }

            .sidebar {
                width: 255px;
                transform: translateX(-105%);
                transition: transform .25s;
                box-shadow: 12px 0 35px rgba(0, 0, 0, .08)
            }

            .sidebar.open {
                transform: translateX(0)
            }

            .sidebar .side-link {
                justify-content: flex-start;
                padding: 0 20px;
                gap: 20px
            }

            .sidebar .side-link span {
                display: inline
            }

            .sidebar-backdrop.open {
                display: block;
                position: fixed;
                inset: var(--header) 0 0;
                z-index: 30;
                background: rgba(0, 0, 0, .32)
            }

            .main {
                margin-left: 0;
                padding: 18px 15px 92px
            }
            .mobile-bottom-nav { display: grid; }

            .hero {
                min-height: 300px;
                padding: 25px 22px;
                border-radius: 13px
            }

            .hero h1 {
                font-size: 29px
            }

            .hero p {
                font-size: 12px;
                max-width: 310px
            }

            .hero-search {
                height: 55px;
                padding-left: 14px
            }

            .hero-search button {
                height: 43px;
                width: 48px
            }

            .section-heading {
                margin: 24px 0 18px
            }

            .club-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 12px
            }

            .club-card {
                min-height: 168px
            }

            .club-card h3 {
                font-size: 12px
            }
        }

        @media(max-width:370px) {
            .brand img {
                width: 113px
            }

            .topbar {
                gap: 6px;
                padding: 0 9px
            }

            .hero h1 {
                font-size: 25px
            }

            .hero {
                padding: 22px 17px
            }

            .club-grid {
                gap: 9px
            }

            .club-card {
                padding: 12px 10px
            }

            .club-members {
                font-size: 9px
            }
        }

        @media(prefers-reduced-motion:reduce) {

            *,
            *::before,
            *::after {
                scroll-behavior: auto !important;
                transition: none !important
            }
        }

        /* CLUB POPULER — kartu dengan foto/logo, tanpa mengubah bagian halaman lain */
        .club-grid {
            gap: 20px 16px
        }

        .club-card {
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            min-height: 0;
            padding: 0;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 15px;
            box-shadow: 0 3px 12px rgba(25, 20, 30, .035);
            overflow: hidden
        }

        .club-card::after {
            display: none
        }

        .club-card:hover {
            border-color: #dfb5be;
            box-shadow: 0 14px 30px rgba(65, 17, 30, .11);
            transform: translateY(-4px)
        }

        .club-photo {
            position: relative;
            height: 138px;
            width: 100%;
            overflow: hidden;
            background: #f3f3f6;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: center
        }

        .club-photo img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center;
            transition: transform .25s ease
        }

        .club-card:hover .club-photo img {
            transform: scale(1.04)
        }

        .club-photo-fallback {
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 6px;
            color: var(--primary);
            text-align: center;
            padding: 10px
        }

        .club-photo-fallback .fallback-circle {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            background: rgba(255, 255, 255, .86);
            display: grid;
            place-items: center;
            font-size: 26px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, .06)
        }

        .club-photo-fallback span {
            font-size: 11px;
            font-weight: 700;
            color: #4b4c57
        }

        .club-details {
            padding: 14px 15px 16px;
            display: flex;
            flex-direction: column;
            flex: 1
        }

        .club-card h3 {
            font-size: 14px;
            font-weight: 800;
            line-height: 1.35;
            margin: 0 0 4px;
            color: var(--text)
        }

        .club-category {
            font-size: 12px;
            font-weight: 600;
            color: var(--muted);
            margin-bottom: 12px
        }

        .club-members {
            font-size: 11px;
            color: var(--muted);
            margin-top: auto
        }

        .dark .club-card {
            background: var(--surface);
            border-color: var(--border)
        }

        .dark .club-photo {
            background: #26262f;
            border-color: #3a3a45
        }

        .dark .club-photo-placeholder {
            background: #23232c;
            border-color: #444452
        }

        .dark .club-photo-placeholder i {
            color: #e49aac
        }

        @media(max-width:1200px) {
            .club-card {
                padding: 0
            }

            .club-photo {
                height: 130px
            }
        }

        @media(max-width:650px) {
            .club-card {
                padding: 0;
                min-height: 0
            }

            .club-photo {
                height: 125px
            }

            .club-details {
                padding: 12px
            }

            .club-grid {
                gap: 12px
            }

            .club-card h3 {
                font-size: 12px
            }
        }

        @media(max-width:370px) {
            .club-card {
                padding: 0
            }

            .club-photo {
                height: 105px
            }

            .club-details {
                padding: 10px
            }
        }

        /* Ringkasan Aktivitas, Event Terdekat & Pengumuman Admin Cards */
        .home-stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-top: 22px;
        }
        .home-stat-card {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 16px 18px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-top: 3px solid #e6c6cf;
            border-radius: 15px;
            box-shadow: 0 6px 20px rgba(143, 11, 39, .045);
            transition: transform .2s, box-shadow .2s, border-color .2s;
        }
        .home-stat-card:hover {
            transform: translateY(-3px);
            border-color: var(--primary);
            border-top-color: var(--primary);
            box-shadow: 0 12px 26px rgba(143, 11, 39, .11);
        }
        .home-stat-icon {
            width: 46px;
            height: 46px;
            border-radius: 12px;
            background: var(--primary-soft);
            color: var(--primary);
            display: grid;
            place-items: center;
            font-size: 20px;
            flex: none;
        }
        .home-stat-meta small {
            display: block;
            font-size: 11px;
            font-weight: 700;
            color: var(--muted);
            margin-bottom: 3px;
        }
        .home-stat-meta strong {
            font-size: 20px;
            font-weight: 800;
            color: var(--text);
            line-height: 1.1;
        }
        .club-status-pill {
            position: absolute;
            top: 10px;
            left: 10px;
            z-index: 2;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 10px;
            font-weight: 800;
            backdrop-filter: blur(4px);
        }
        .club-status-pill.approved {
            background: rgba(22, 163, 74, .92);
            color: #fff;
        }
        .club-status-pill.pending {
            background: rgba(217, 119, 6, .92);
            color: #fff;
        }
        .home-bottom-grid {
            display: grid;
            grid-template-columns: 1.35fr 1fr;
            gap: 22px;
            margin-top: 32px;
        }
        .home-cat-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            margin: -10px 0 18px;
        }
        .home-cat-pill {
            padding: 7px 16px;
            border-radius: 999px;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text);
            font-size: 12px;
            font-weight: 700;
            transition: .18s;
        }
        .home-cat-pill:hover {
            border-color: var(--primary);
            color: var(--primary);
            background: var(--primary-soft);
        }
        .home-cat-pill.active {
            background: linear-gradient(135deg, #8f0b27 0%, #ad1435 100%);
            border-color: var(--primary);
            color: #fff;
            box-shadow: 0 5px 14px rgba(143, 11, 39, .22);
        }
        .absen-alert-banner {
            margin-top: 18px;
            padding: 15px 20px;
            border-radius: 15px;
            background: linear-gradient(120deg, #fff0f3 0%, #ffffff 70%);
            border: 1px solid #ecc6d0;
            border-left: 5px solid var(--primary);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            box-shadow: 0 6px 20px rgba(143, 11, 39, .06);
        }
        .absen-alert-btn {
            background: var(--primary);
            color: #fff;
            padding: 9px 18px;
            border-radius: 10px;
            font-size: 12.5px;
            font-weight: 800;
            white-space: nowrap;
            transition: .2s;
        }
        .absen-alert-btn:hover { background: var(--primary-dark); }
        .home-panel {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 20px 22px;
            box-shadow: 0 6px 22px rgba(143, 11, 39, .045);
        }
        .home-panel-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }
        .home-panel-head h2 {
            margin: 0;
            font-size: 16px;
            font-weight: 800;
            letter-spacing: -.3px;
        }
        .event-mini-list, .ann-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .event-mini-card {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px;
            border: 1px solid var(--border);
            border-radius: 13px;
            background: var(--bg);
            transition: .2s;
        }
        .event-mini-card:hover {
            border-color: #dfb5be;
            background: var(--surface);
            transform: translateY(-2px);
        }
        .event-mini-thumb {
            width: 72px;
            height: 72px;
            border-radius: 11px;
            overflow: hidden;
            flex: none;
            background: var(--primary-soft);
            display: grid;
            place-items: center;
            color: var(--primary);
            font-size: 24px;
        }
        .event-mini-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .event-mini-body {
            min-width: 0;
            flex: 1;
        }
        .event-mini-club {
            display: inline-block;
            font-size: 10px;
            font-weight: 800;
            color: var(--primary);
            background: var(--primary-soft);
            padding: 3px 9px;
            border-radius: 999px;
            margin-bottom: 5px;
        }
        .event-mini-body h3 {
            margin: 0 0 5px;
            font-size: 13px;
            font-weight: 800;
            line-height: 1.35;
        }
        .event-mini-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            font-size: 11px;
            color: var(--muted);
            font-weight: 600;
        }
        .event-mini-meta i {
            color: var(--primary);
            margin-right: 4px;
        }
        .ann-card {
            padding: 14px 16px;
            border: 1px solid var(--border);
            border-left: 4px solid var(--primary);
            border-radius: 12px;
            background: var(--bg);
        }
        .ann-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 6px;
        }
        .ann-badge {
            font-size: 10px;
            font-weight: 800;
            color: var(--primary);
            background: var(--primary-soft);
            padding: 3px 9px;
            border-radius: 999px;
        }
        .ann-date {
            font-size: 11px;
            color: var(--muted);
            font-weight: 600;
        }
        .ann-card h3 {
            margin: 0 0 5px;
            font-size: 13px;
            font-weight: 800;
            line-height: 1.35;
        }
        .ann-card p {
            margin: 0;
            font-size: 12px;
            color: var(--muted);
            line-height: 1.55;
        }
        .dark .home-stat-card,
        .dark .home-panel {
            background: var(--surface);
            border-color: var(--border);
        }
        .dark .event-mini-card,
        .dark .ann-card {
            background: #25252d;
            border-color: var(--border);
        }
        @media(max-width:960px) {
            .home-stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .home-bottom-grid { grid-template-columns: 1fr; }
        }
        @media(max-width:650px) {
            .home-stats-grid { gap: 10px; }
            .home-stat-card { padding: 12px; gap: 10px; }
            .home-stat-icon { width: 38px; height: 38px; font-size: 17px; }
            .home-stat-meta strong { font-size: 17px; }
        }
        .mobile-bottom-nav{display:none}
        @media(max-width:650px){
            .mobile-bottom-nav{display:grid;grid-template-columns:repeat(5,1fr);position:fixed;bottom:0;left:0;right:0;z-index:60;height:66px;background:rgba(255,255,255,.97);backdrop-filter:blur(10px);border-top:1px solid var(--border);box-shadow:0 -4px 20px rgba(128,0,32,.07)}
            .mbn-link{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;font-size:10.5px;font-weight:700;color:var(--muted);padding:6px 2px}
            .mbn-link i{font-size:19px}
            .mbn-link.active{color:var(--primary)}
            body.dark .mobile-bottom-nav{background:rgba(30,30,37,.97);border-top-color:#34343d}
            .absen-alert-banner{flex-direction:column;align-items:stretch}
            .absen-alert-btn{text-align:center;justify-content:center}
        }
    </style>
</head>

<body>
    <header class="topbar">
        <button class="icon-btn mobile-toggle" id="menuToggle" aria-label="Buka navigasi" aria-controls="sidebar"
            aria-expanded="false"><i class="bi bi-list"></i></button>
        <a class="brand" href="home.php" aria-label="SCconnect Beranda"><img src="../assets/logo.jpeg" alt="SCconnect"></a>
        <form class="header-search" role="search" id="topSearchForm"><i class="bi bi-search"
                aria-hidden="true"></i><input id="topSearch" type="search"
                placeholder="Cari club, kegiatan, atau kata kunci..." aria-label="Cari club dan kegiatan"></form>
        <div class="header-actions">
            <div class="popup-anchor"><a class="icon-btn notif-bell" href="notifikasi.php" id="notificationButton" aria-label="Notifikasi" title="Buka Notifikasi"><i class="bi bi-bell-fill"></i><?php if($unread > 0): ?><span class="notif-count"><?= $unread ?></span><?php endif; ?></a>
                <div class="popover" id="notificationPopover">
                    <h3>Notifikasi</h3>
                    <p><?= $unread > 0 ? "Anda memiliki {$unread} pemberitahuan belum dibaca." : "Semua pemberitahuan sudah dibaca." ?></p>
                    <a href="notifikasi.php" style="display:inline-block;margin-top:8px;color:var(--primary);font-weight:700;">Buka Halaman Notifikasi &rarr;</a>
                </div>
            </div>
            <?php $homeAvatarSrc = user_avatar_url($user['foto']); ?>
            <div class="popup-anchor"><button class="user-summary" type="button" id="profileButton" aria-expanded="false"
                    aria-controls="profilePopover"><span class="avatar"><?php if ($homeAvatarSrc): ?><img src="<?= htmlspecialchars($homeAvatarSrc, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($user['nama'], ENT_QUOTES, 'UTF-8') ?>"><?php else: ?><i class="bi bi-person-fill"></i><?php endif; ?></span><span
                        class="user-info"><strong><?= htmlspecialchars($user['nama']) ?></strong><small><?= htmlspecialchars($user['role']) ?></small></span></button>
                <div class="popover" id="profilePopover">
                    <h3>Akun Mahasiswa</h3><a href="profile.php"><i class="bi bi-person"></i> Lihat profil</a><a
                        href="edit_profile.php"><i class="bi bi-person-fill-gear"></i> Edit profil</a><a
                        href="logout.php"><i class="bi bi-box-arrow-right"></i> Keluar</a>
                </div>
            </div>
            <div class="popup-anchor"><button class="icon-btn more-btn" type="button" id="moreButton" aria-label="Pengaturan lainnya"
                    aria-expanded="false" aria-controls="morePopover"><i class="bi bi-three-dots-vertical"></i></button>
                <div class="popover" id="morePopover">
                    <h3>Pengaturan</h3><a href="#" id="themeToggle"><i class="bi bi-moon-stars"></i> Ganti tema terang /
                        gelap</a><a href="explore_club.php"><i class="bi bi-grid"></i> Jelajahi club</a><a href="notifikasi.php"><i class="bi bi-bell"></i> Pemberitahuan notifikasi</a><a href="../ADMIN/login.php"><i class="bi bi-person-badge"></i> Login Admin Ketua</a><a href="../ADMIN_CSDL/login.php"><i class="bi bi-building-lock"></i> Login Admin CSDL</a>
                </div>
            </div>
        </div>
    </header>
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
    <aside class="sidebar" id="sidebar" aria-label="Menu utama">
        <nav class="side-menu">
            <?php foreach ($menus as $index => $menu): ?>
                <a class="side-link <?= $index === 0 ? 'active' : '' ?>"
                    href="<?= htmlspecialchars($menu['href'], ENT_QUOTES, 'UTF-8') ?>" <?= $index === 0 ? 'aria-current="page"' : '' ?>><i class="bi <?= htmlspecialchars($menu['icon'], ENT_QUOTES, 'UTF-8') ?>"
                        aria-hidden="true"></i><span><?= htmlspecialchars($menu['label']) ?></span></a>
            <?php endforeach; ?>
        </nav>
        <div class="side-bottom"><a class="side-link" href="logout.php"><i class="bi bi-box-arrow-right"
                    aria-hidden="true"></i><span>Keluar</span></a></div>
    </aside>
    <main class="main">
        <div class="content-inner">
            <section class="hero" aria-labelledby="heroTitle">
                <div class="hero-content">
                    <h1 id="heroTitle">Temukan Club<br>yang Sesuai Denganmu.</h1>
                    <p>Bergabung dengan Club, Kembangkan Minat<br>dan temukan pengalaman baru di kampus</p>
                    <form class="hero-search" id="heroSearchForm" role="search"><i class="bi bi-search"
                            aria-hidden="true"></i><input type="search" id="heroSearch"
                            placeholder="Cari club atau kegiatan ..." aria-label="Cari club atau kegiatan"><button
                            type="submit" aria-label="Cari"><i class="bi bi-search"></i></button></form>
                </div>
            </section>

            <!-- Ringkasan Aktivitas Mahasiswa (Cards yang sebelumnya kosong) -->
            <section class="home-stats-grid" aria-label="Ringkasan aktivitas saya">
                <a class="home-stat-card" href="club_saya.php">
                    <div class="home-stat-icon"><i class="bi bi-people-fill"></i></div>
                    <div class="home-stat-meta">
                        <small>Club Saya</small>
                        <strong><?= (int)$statMyClubs ?> Club</strong>
                    </div>
                </a>
                <a class="home-stat-card" href="club_saya.php?tab=saved">
                    <div class="home-stat-icon"><i class="bi bi-bookmark-heart-fill"></i></div>
                    <div class="home-stat-meta">
                        <small>Club Tersimpan</small>
                        <strong><?= (int)$statSavedClubs ?> Club</strong>
                    </div>
                </a>
                <a class="home-stat-card" href="jadwal.php">
                    <div class="home-stat-icon"><i class="bi bi-calendar-check-fill"></i></div>
                    <div class="home-stat-meta">
                        <small>Agenda Diikuti</small>
                        <strong><?= (int)$statMyEvents ?> Event</strong>
                    </div>
                </a>
                <a class="home-stat-card" href="absen.php">
                    <div class="home-stat-icon"><i class="bi bi-clipboard2-check-fill"></i></div>
                    <div class="home-stat-meta">
                        <small>Absensi Club</small>
                        <strong><?= $openAttCount > 0 ? $openAttCount . ' Sesi Buka' : 'Isi Hadir' ?></strong>
                    </div>
                </a>
            </section>

            <?php if ($openAttLatest): ?>
            <section class="absen-alert-banner" aria-label="Absensi dibuka hari ini">
                <div style="display:flex;align-items:center;gap:14px;">
                    <div class="home-stat-icon" style="background:var(--primary);color:#fff;"><i class="bi bi-qr-code-scan"></i></div>
                    <div>
                        <strong style="font-size:14px;display:block;color:#241118;">Absensi Sedang Dibuka: <?= h($openAttLatest['nama_club']) ?></strong>
                        <small style="font-size:12.5px;color:var(--muted);">
                            <?= h($openAttLatest['judul_sesi']) ?> &bull; Kode: <strong style="color:var(--primary);"><?= h($openAttLatest['kode_absen']) ?></strong>
                        </small>
                    </div>
                </div>
                <a class="absen-alert-btn" href="absen.php">Isi Absen Sekarang &rarr;</a>
            </section>
            <?php endif; ?>

            <section id="club-populer" aria-labelledby="clubTitle">
                <div class="section-heading">
                    <h2 id="clubTitle">Club Populer</h2><a class="view-all" href="explore_club.php" id="viewAll">Lihat
                        Semua <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                </div>
                <div class="home-cat-pills" id="homeCatPills">
                    <?php foreach (['Semua', 'Olahraga', 'Seni', 'Esport', 'Teknologi', 'Sosial', 'Lainnya'] as $hc): ?>
                        <button type="button" class="home-cat-pill <?= $hc === 'Semua' ? 'active' : '' ?>" data-cat="<?= h($hc) ?>"><?= h($hc) ?></button>
                    <?php endforeach; ?>
                </div>
                <div class="club-grid" id="clubGrid">
                    <?php foreach ($clubs as $club):
                        $cardImg = club_image($club['image'] ?? '');
                        $imgMeta = $cardImg ? get_club_image_style($cardImg) : null;
                        $fallbackBg = get_club_fallback_theme($club['category'] ?? '');
                        $myStatus = $club['my_status'] ?? null;
                    ?>
                        <a class="club-card" href="detail_club.php?<?= !empty($club['id_club']) ? 'id=' . (int)$club['id_club'] . '&' : '' ?>club=<?= htmlspecialchars($club['slug'], ENT_QUOTES, 'UTF-8') ?>"
                            data-category="<?= htmlspecialchars($club['category'], ENT_QUOTES, 'UTF-8') ?>"
                            data-search="<?= htmlspecialchars(strtolower($club['name'] . ' ' . $club['category']), ENT_QUOTES, 'UTF-8') ?>"
                            aria-label="<?= htmlspecialchars($club['name'] . ' - ' . $club['category'] . ' - ' . $club['members'], ENT_QUOTES, 'UTF-8') ?>">
                            <div class="club-photo" style="background: <?= htmlspecialchars($imgMeta ? $imgMeta['bg'] : $fallbackBg, ENT_QUOTES, 'UTF-8') ?>;">
                                <?php if ($myStatus === 'Approved'): ?>
                                    <span class="club-status-pill approved"><i class="bi bi-check-circle-fill"></i> Anggota</span>
                                <?php elseif ($myStatus === 'Pending'): ?>
                                    <span class="club-status-pill pending"><i class="bi bi-clock-fill"></i> Pending</span>
                                <?php endif; ?>
                                <?php if ($cardImg): ?>
                                    <img src="<?= htmlspecialchars($cardImg, ENT_QUOTES, 'UTF-8') ?>"
                                        alt="Bendera <?= htmlspecialchars($club['name'], ENT_QUOTES, 'UTF-8') ?>"
                                        style="object-fit: <?= $imgMeta['fit'] ?>; object-position: <?= $imgMeta['pos'] ?>; padding: <?= $imgMeta['pad'] ?>; clip-path: <?= $imgMeta['clip'] ?>;"
                                        loading="lazy">
                                <?php else: ?>
                                    <div class="club-photo-fallback">
                                        <span class="fallback-circle"><i class="bi <?= htmlspecialchars($club['icon'], ENT_QUOTES, 'UTF-8') ?>"></i></span>
                                        <span><?= htmlspecialchars($club['category'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="club-details">
                                <h3><?= htmlspecialchars($club['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                                <span
                                    class="club-category"><?= htmlspecialchars($club['category'], ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="club-members"><i class="bi bi-people-fill"
                                        aria-hidden="true"></i><?= htmlspecialchars($club['members'], ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
                <div class="empty-state" id="emptyState"><i class="bi bi-search"></i>Tidak ada club yang cocok dengan
                    pencarian Anda. <div style="margin-top:10px;"><a href="explore_club.php" style="color:var(--primary);font-weight:700;text-decoration:underline;">Jelajahi semua club di halaman Explore Club &rarr;</a></div></div>
            </section>

            <!-- Event Terdekat & Pengumuman Terbaru dari Admin -->
            <section class="home-bottom-grid" aria-label="Agenda dan pengumuman terbaru">
                <div class="home-panel">
                    <div class="home-panel-head">
                        <h2><i class="bi bi-calendar-event" style="color:var(--primary);margin-right:8px;"></i>Event &amp; Jadwal Terdekat</h2>
                        <a class="view-all" href="jadwal.php">Lihat Semua <i class="bi bi-arrow-right"></i></a>
                    </div>
                    <?php if (empty($upcomingEvents)): ?>
                        <p style="font-size:13px;color:var(--muted);margin:0;">Belum ada jadwal kegiatan terdekat.</p>
                    <?php else: ?>
                        <div class="event-mini-list">
                            <?php
                            $bulanShort = [1=>'Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
                            foreach ($upcomingEvents as $ev):
                                $evImg = club_image($ev['gambar'] ?: ($ev['club_gambar'] ?: $ev['club_bendera']));
                                $ts = strtotime($ev['tanggal']);
                                $tglStr = date('j', $ts) . ' ' . ($bulanShort[(int)date('n', $ts)] ?? date('M', $ts)) . ' ' . date('Y', $ts);
                                $jamStr = substr((string)($ev['waktu'] ?? '16:00:00'), 0, 5);
                            ?>
                                <a class="event-mini-card" href="jadwal.php">
                                    <div class="event-mini-thumb">
                                        <?php if ($evImg): ?>
                                            <img src="<?= h($evImg) ?>" alt="<?= h($ev['nama_event']) ?>">
                                        <?php else: ?>
                                            <i class="bi bi-calendar3"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="event-mini-body">
                                        <span class="event-mini-club"><?= h($ev['nama_club']) ?></span>
                                        <h3><?= h($ev['nama_event']) ?></h3>
                                        <div class="event-mini-meta">
                                            <span><i class="bi bi-calendar3"></i><?= h($tglStr) ?> · <?= h($jamStr) ?> WIB</span>
                                            <span><i class="bi bi-geo-alt-fill"></i><?= h($ev['lokasi'] ?: 'Kampus Horizon') ?></span>
                                        </div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="home-panel">
                    <div class="home-panel-head">
                        <h2><i class="bi bi-megaphone-fill" style="color:var(--primary);margin-right:8px;"></i>Pengumuman Terbaru</h2>
                        <a class="view-all" href="notifikasi.php">Notifikasi <i class="bi bi-arrow-right"></i></a>
                    </div>
                    <?php if (empty($latestAnnouncements)): ?>
                        <p style="font-size:13px;color:var(--muted);margin:0;">Belum ada pengumuman terbaru dari pengurus.</p>
                    <?php else: ?>
                        <div class="ann-list">
                            <?php foreach ($latestAnnouncements as $ann):
                                $tsAnn = strtotime($ann['tanggal'] ?? 'now');
                                $annDate = date('j M Y', $tsAnn);
                            ?>
                                <article class="ann-card">
                                    <div class="ann-card-top">
                                        <span class="ann-badge"><?= h($ann['nama_club'] ?: 'Pengumuman Kampus') ?></span>
                                        <span class="ann-date"><?= h($annDate) ?></span>
                                    </div>
                                    <h3><?= h($ann['judul']) ?></h3>
                                    <p><?= h(mb_strimwidth((string)$ann['isi'], 0, 125, '...')) ?></p>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </main>
    <nav class="mobile-bottom-nav" aria-label="Navigasi cepat mobile">
        <a class="mbn-link active" href="home.php"><i class="bi bi-house-door-fill"></i><span>Home</span></a>
        <a class="mbn-link" href="explore_club.php"><i class="bi bi-grid"></i><span>Explore</span></a>
        <a class="mbn-link" href="jadwal.php"><i class="bi bi-calendar3"></i><span>Jadwal</span></a>
        <a class="mbn-link" href="absen.php"><i class="bi bi-clipboard2-check"></i><span>Absen</span></a>
        <a class="mbn-link" href="profile.php"><i class="bi bi-person"></i><span>Profile</span></a>
    </nav>
    <script>
        (function () {
            const $ = id => document.getElementById(id);
            const sidebar = $('sidebar'), menuToggle = $('menuToggle'), backdrop = $('sidebarBackdrop');
            function closeSidebar() { sidebar.classList.remove('open'); backdrop.classList.remove('open'); menuToggle.setAttribute('aria-expanded', 'false') }
            menuToggle.addEventListener('click', () => { const open = !sidebar.classList.contains('open'); sidebar.classList.toggle('open', open); backdrop.classList.toggle('open', open); menuToggle.setAttribute('aria-expanded', String(open)) });
            backdrop.addEventListener('click', closeSidebar);
            sidebar.querySelectorAll('a').forEach(a => a.addEventListener('click', closeSidebar));
            const popups = [['notificationButton', 'notificationPopover'], ['profileButton', 'profilePopover'], ['moreButton', 'morePopover']];
            function closePopups() { popups.forEach(([b, p]) => { $(p).classList.remove('open'); $(b).setAttribute('aria-expanded', 'false') }) }
            popups.forEach(([b, p]) => $(b).addEventListener('click', e => { e.stopPropagation(); const wasOpen = $(p).classList.contains('open'); closePopups(); if (!wasOpen) { $(p).classList.add('open'); $(b).setAttribute('aria-expanded', 'true') } }));
            document.addEventListener('click', e => { if (!e.target.closest('.popup-anchor')) closePopups() });
            document.addEventListener('keydown', e => { if (e.key === 'Escape') { closePopups(); closeSidebar() } });
            if (localStorage.getItem('scconnect-theme') === 'dark') document.body.classList.add('dark');
            const theme = $('themeToggle'); theme.addEventListener('click', e => { e.preventDefault(); const d = document.body.classList.toggle('dark'); localStorage.setItem('scconnect-theme', d ? 'dark' : 'light'); closePopups() });
            const cards = [...document.querySelectorAll('.club-card')];
            const catPills = [...document.querySelectorAll('.home-cat-pill')];
            let activeHomeCat = 'Semua';
            function filterHomeClubs() {
                const q = ($('heroSearch')?.value || $('topSearch')?.value || '').toLocaleLowerCase('id').trim();
                let visible = 0;
                cards.forEach(card => {
                    const catOk = activeHomeCat === 'Semua' || (card.dataset.category || '') === activeHomeCat;
                    const qOk = (card.dataset.search || '').includes(q);
                    const match = catOk && qOk;
                    card.hidden = !match;
                    card.style.display = match ? '' : 'none';
                    if (match) visible++;
                });
                $('emptyState').style.display = visible ? 'none' : 'block';
                $('clubTitle').textContent = q ? 'Hasil Pencarian' : (activeHomeCat !== 'Semua' ? `Club ${activeHomeCat}` : 'Club Populer');
            }
            catPills.forEach(p => p.addEventListener('click', () => {
                activeHomeCat = p.dataset.cat;
                catPills.forEach(b => b.classList.toggle('active', b === p));
                filterHomeClubs();
            }));
            function searchClubs(query) {
                if ($('heroSearch')) $('heroSearch').value = query;
                if ($('topSearch')) $('topSearch').value = query;
                filterHomeClubs();
                $('club-populer').scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            $('topSearchForm').addEventListener('submit', e => { e.preventDefault(); searchClubs($('topSearch').value) });
            $('heroSearchForm').addEventListener('submit', e => { e.preventDefault(); searchClubs($('heroSearch').value) });
            $('heroSearch')?.addEventListener('input', e => filterHomeClubs());
            $('topSearch')?.addEventListener('input', e => filterHomeClubs());
        })();
    </script>
</body>

</html>