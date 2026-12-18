<?php
require_once __DIR__ . '/common.php';

$user = get_logged_user();
$userId = $user['id_user'] ?? 1;
$unread = get_unread_notif_count($userId);

// Handle RSVP via POST
if (isset($_GET['action']) && $_GET['action'] === 'rsvp' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $eventId = (int)($_POST['event_id'] ?? 0);
    $rsvpVal = trim($_POST['rsvp'] ?? 'hadir');
    $status = ($rsvpVal === 'hadir') ? 'Registered' : 'Cancelled';

    try {
        $stmtC = $conn->prepare("SELECT id_registration FROM event_registrations WHERE id_user = ? AND id_event = ?");
        $stmtC->execute([$userId, $eventId]);
        $existingId = $stmtC->fetchColumn();

        if ($existingId) {
            $stmtU = $conn->prepare("UPDATE event_registrations SET status = ?, tanggal_daftar = NOW() WHERE id_registration = ?");
            $stmtU->execute([$status, $existingId]);
        } else {
            $stmtI = $conn->prepare("INSERT INTO event_registrations (id_user, id_event, tanggal_daftar, status) VALUES (?, ?, NOW(), ?)");
            $stmtI->execute([$userId, $eventId, $status]);
        }

        // Ambil nama event
        $stmtEv = $conn->prepare("SELECT nama_event FROM events WHERE id_event = ?");
        $stmtEv->execute([$eventId]);
        $evName = $stmtEv->fetchColumn() ?: 'Kegiatan';

        $msg = ($status === 'Registered') 
            ? "Kamu telah mengonfirmasi kehadiran untuk agenda '$evName'." 
            : "Kamu memperbarui status RSVP untuk agenda '$evName'.";
        $stmtN = $conn->prepare("INSERT INTO notifications (id_user, judul, pesan, status, created_at) VALUES (?, 'Konfirmasi Kehadiran', ?, 'Unread', NOW())");
        $stmtN->execute([$userId, $msg]);

        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// Handle Add Schedule via POST (khusus admin terautentikasi, bukan mahasiswa)
if (isset($_GET['action']) && $_GET['action'] === 'add_schedule' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    if (empty($_SESSION['admin_id'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Hanya pengurus atau Admin CSDL yang dapat menambahkan jadwal resmi club.']);
        exit;
    }
    $title = trim($_POST['title'] ?? '');
    $clubName = trim($_POST['club'] ?? '');
    $catKey = trim($_POST['category'] ?? 'latihan');
    $date = trim($_POST['date'] ?? date('Y-m-d'));
    $time = trim($_POST['time'] ?? '16:00 - 18:00');
    $loc = trim($_POST['location'] ?? 'Kampus SCconnect');
    $speaker = trim($_POST['speaker'] ?? 'Pengurus Club');
    $contact = trim($_POST['contact'] ?? '-');
    $equipment = trim($_POST['equipment'] ?? '');
    $desc = trim($_POST['description'] ?? '');

    if ($title === '' || $clubName === '') {
        echo json_encode(['success' => false, 'error' => 'Data tidak lengkap']);
        exit;
    }

    try {
        $stmtClub = $conn->prepare("SELECT id_club FROM clubs WHERE nama_club = ? LIMIT 1");
        $stmtClub->execute([$clubName]);
        $clubId = $stmtClub->fetchColumn();
        if (!$clubId) {
            $stmtFirst = $conn->query("SELECT id_club FROM clubs LIMIT 1");
            $clubId = $stmtFirst->fetchColumn() ?: 1;
        }

        $timeStart = '16:00:00';
        if (preg_match('/(\d{1,2})[:.](\d{2})/', $time, $m)) {
            $timeStart = sprintf('%02d:%02d:00', $m[1], $m[2]);
        }

        $stmtAdd = $conn->prepare("
            INSERT INTO events (id_club, nama_event, deskripsi, tanggal, waktu, lokasi, gambar)
            VALUES (?, ?, ?, ?, ?, ?, '')
        ");
        $fullDesc = $desc . ($speaker ? "\nNarahubung: $speaker" : "") . ($contact ? " ($contact)" : "") . ($equipment ? "\nPerlengkapan: $equipment" : "");
        $stmtAdd->execute([$clubId, $title, $fullDesc, $date, $timeStart, $loc]);
        $newId = (int)$conn->lastInsertId();

        echo json_encode(['success' => true, 'id' => $newId]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

$title = 'Jadwal Kegiatan';

$menus = [
    ['label' => 'Home', 'icon' => 'bi-house-door-fill', 'href' => 'home.php'],
    ['label' => 'Explore Club', 'icon' => 'bi-grid', 'href' => 'explore_club.php'],
    ['label' => 'Jadwal', 'icon' => 'bi-calendar3', 'href' => 'jadwal.php'],
    ['label' => 'Absen', 'icon' => 'bi-clipboard2-check', 'href' => 'absen.php'],
    ['label' => 'Club Saya', 'icon' => 'bi-grid-3x3-gap-fill', 'href' => 'club_saya.php'],
    ['label' => 'Profile', 'icon' => 'bi-person', 'href' => 'profile.php'],
];

$categories = [
    'all' => 'Semua Jadwal',
    'my_club' => 'Club Saya',
    'latihan' => 'Latihan Rutin',
    'workshop' => 'Workshop & Seminar',
    'kompetisi' => 'Kompetisi & Lomba',
    'rapat' => 'Rapat Pengurus',
];

// Query clubs for dropdown
$clubs_list = [];
try {
    $stmtAllClubs = $conn->query("SELECT nama_club FROM clubs ORDER BY nama_club ASC");
    $clubs_list = $stmtAllClubs->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}
if (empty($clubs_list)) {
    $clubs_list = ['Shorinji Kempo', 'Satu Layar', 'IoT & Networking', 'Esport', 'Modern Dance', 'Mahupala', 'Game Developer', 'Seni Lukis', 'Volly'];
}

// Query my clubs
$myClubIds = [];
try {
    $stmtMyClubs = $conn->prepare("SELECT id_club FROM club_members WHERE id_user = ? AND status = 'Approved'");
    $stmtMyClubs->execute([$userId]);
    $myClubIds = $stmtMyClubs->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}

// Query my RSVPs
$myRsvps = [];
try {
    $stmtMyRsvp = $conn->prepare("SELECT id_event, status FROM event_registrations WHERE id_user = ?");
    $stmtMyRsvp->execute([$userId]);
    $myRsvps = $stmtMyRsvp->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (Exception $e) {}

// Query events from database
$initial_schedules = [];
try {
    $stmtEvents = $conn->query("
        SELECT e.*, c.nama_club, cat.nama_category as category_name
        FROM events e
        JOIN clubs c ON e.id_club = c.id_club
        LEFT JOIN categories cat ON c.id_category = cat.id_category
        ORDER BY e.tanggal ASC, e.waktu ASC
    ");
    $dbEvents = $stmtEvents->fetchAll();

    $dayNamesIndo = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $monthNamesIndo = [1=>'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    foreach ($dbEvents as $ev) {
        $timestamp = !empty($ev['tanggal']) ? strtotime($ev['tanggal']) : time();
        $dayIdx = (int)date('w', $timestamp);
        $dayName = $dayNamesIndo[$dayIdx] ?? 'Hari';
        $mNum = (int)date('n', $timestamp);
        $mIndo = $monthNamesIndo[$mNum] ?? 'Nov';
        $dateDisplay = $dayName . ', ' . date('j', $timestamp) . ' ' . $mIndo . ' ' . date('Y', $timestamp);

        $catMapLabels = [
            'latihan'   => 'Latihan Rutin',
            'workshop'  => 'Workshop & Seminar',
            'kompetisi' => 'Kompetisi & Lomba',
            'rapat'     => 'Rapat Pengurus',
        ];
        $dbCatKey = strtolower(trim((string)($ev['kategori_event'] ?? '')));
        if (isset($catMapLabels[$dbCatKey])) {
            $catKey = $dbCatKey;
            $catLabel = $catMapLabels[$dbCatKey];
        } else {
            $catKey = 'latihan';
            $catLabel = 'Latihan Rutin';
            $titleLower = strtolower($ev['nama_event']);
            if (str_contains($titleLower, 'workshop') || str_contains($titleLower, 'seminar') || str_contains($titleLower, 'hands-on') || str_contains($titleLower, 'game jam')) {
                $catKey = 'workshop';
                $catLabel = 'Workshop & Seminar';
            } elseif (str_contains($titleLower, 'turnamen') || str_contains($titleLower, 'kompetisi') || str_contains($titleLower, 'lomba') || str_contains($titleLower, 'clash') || str_contains($titleLower, 'tournament')) {
                $catKey = 'kompetisi';
                $catLabel = 'Kompetisi & Lomba';
            } elseif (str_contains($titleLower, 'rapat') || str_contains($titleLower, 'pleno') || str_contains($titleLower, 'evaluasi')) {
                $catKey = 'rapat';
                $catLabel = 'Rapat Pengurus';
            }
        }

        $isMyClub = in_array($ev['id_club'], $myClubIds);
        $regStatus = $myRsvps[$ev['id_event']] ?? null;
        $rsvp = ($regStatus === 'Registered') ? 'hadir' : ($isMyClub ? 'ragu' : 'tidak');

        $isPast = ($ev['tanggal'] < date('Y-m-d'));
        $status = $isPast ? 'completed' : 'upcoming';
        $statusLabel = $isPast ? 'Selesai' : 'Akan Datang';

        $waktuFormatted = !empty($ev['waktu']) ? date('H:i', strtotime($ev['waktu'])) : '16:00';
        $waktuEnd = date('H:i', strtotime($waktuFormatted . ' +2 hours'));

        $initial_schedules[] = [
            'id' => (int)$ev['id_event'],
            'title' => $ev['nama_event'],
            'club' => $ev['nama_club'],
            'category' => $catLabel,
            'cat_key' => $catKey,
            'club_category' => $ev['category_name'] ?? 'Umum',
            'icon' => get_club_icon($ev['nama_club'], $ev['category_name'] ?? ''),
            'date' => date('Y-m-d', $timestamp),
            'day_name' => $dayName,
            'date_display' => $dateDisplay,
            'time' => $waktuFormatted . ' - ' . $waktuEnd . ' WIB',
            'time_start' => $waktuFormatted,
            'time_end' => $waktuEnd,
            'location' => $ev['lokasi'] ?? 'Kampus SCconnect',
            'speaker' => 'Pengurus ' . $ev['nama_club'],
            'contact' => '081234567890',
            'equipment' => 'Pakaian rapi, kartu mahasiswa & botol minum.',
            'description' => $ev['deskripsi'] ?? 'Kegiatan rutin dan agenda kegiatan club mahasiswa.',
            'is_my_club' => $isMyClub,
            'status' => $status,
            'status_label' => $statusLabel,
            'rsvp' => $rsvp
        ];
    }
} catch (Exception $e) {}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#ffffff">
    <title><?= e($title) ?> - SCconnect</title>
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
            --bg: #F5F5F7;
            --surface: #FFFFFF;
            --text: #333333;
            --muted: #6E6569;
            --border: #E5DADF;
            --card-bg: #F5F5F7;
            --success: #16a34a;
            --success-soft: #dcfce7;
            --warning: #d97706;
            --warning-soft: #fef3c7;
            --header: 88px;
            --sidebar: 265px;
            --radius-md: 14px;
            --radius-sm: 8px;
            --shadow-sm: 0 4px 16px rgba(128, 0, 32, 0.045);
            --shadow-md: 0 12px 30px rgba(128, 0, 32, 0.08);
        }

        * {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            background: radial-gradient(circle at 92% 4%, rgba(128, 0, 32, .05), transparent 36%), var(--bg);
            color: var(--text);
            font-family: 'Plus Jakarta Sans', Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }

        button, input, select, textarea {
            font: inherit;
        }

        button {
            cursor: pointer;
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        button:focus-visible, a:focus-visible, input:focus-visible, select:focus-visible, textarea:focus-visible {
            outline: 3px solid rgba(162, 12, 44, 0.28);
            outline-offset: 2px;
        }

        .bi {
            line-height: 1;
        }

        /* Topbar Header */
        .topbar {
            height: var(--header);
            position: sticky;
            top: 0;
            z-index: 50;
            display: grid;
            grid-template-columns: var(--sidebar) minmax(200px, 1fr) auto;
            align-items: center;
            gap: 24px;
            padding: 0 28px 0 30px;
            background: rgba(255, 255, 255, 0.96);
            backdrop-filter: blur(8px);
            border-top: 3px solid var(--primary);
            border-bottom: 1px solid var(--border);
            box-shadow: 0 4px 20px rgba(143, 11, 39, 0.04);
        }

        .brand {
            display: flex;
            align-items: center;
            min-width: 0;
        }

        .brand img {
            display: block;
            width: 190px;
            max-width: 95%;
            height: 50px;
            object-fit: contain;
            object-position: left center;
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
            transition: border-color .2s, box-shadow .2s;
        }

        .header-search:focus-within {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(143, 11, 39, 0.10);
            background: var(--surface);
        }

        .header-search i {
            font-size: 19px;
            color: var(--primary);
        }

        .header-search input {
            min-width: 0;
            flex: 1;
            border: 0;
            outline: 0;
            background: transparent;
            color: var(--text);
            font-size: 12px;
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .icon-btn {
            position: relative;
            display: grid;
            place-items: center;
            width: 40px;
            height: 40px;
            border: 0;
            background: transparent;
            border-radius: 10px;
            color: var(--text);
            font-size: 22px;
            transition: background .2s, color .2s;
        }

        .icon-btn:hover, .user-summary:hover {
            background: var(--primary-soft);
            color: var(--primary);
        }

        .notif-count {
            position: absolute;
            top: 1px;
            right: 1px;
            background: #c31c2a;
            color: #fff;
            border-radius: 50%;
            font-size: 10px;
            font-weight: 700;
            min-width: 16px;
            height: 16px;
            display: grid;
            place-items: center;
        }

        .user-summary {
            display: flex;
            align-items: center;
            gap: 12px;
            border: 0;
            background: transparent;
            border-radius: 12px;
            padding: 5px 8px;
            text-align: left;
            transition: background .2s;
        }

        .avatar {
            width: 44px;
            height: 44px;
            background: #dedee1;
            border-radius: 50%;
            display: grid;
            place-items: center;
            color: #85858d;
            font-size: 22px;
            overflow: hidden;
            flex: none;
        }

        .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .user-info {
            display: grid;
            gap: 2px;
            min-width: 110px;
        }

        .user-info strong {
            font-size: 12px;
            font-weight: 800;
        }

        .user-info small {
            font-size: 11px;
            color: var(--muted);
        }

        .mobile-toggle {
            display: none;
        }

        /* Popovers */
        .popup-anchor {
            position: relative;
        }

        .popover {
            display: none;
            position: absolute;
            top: calc(100% + 12px);
            right: 0;
            min-width: 250px;
            max-width: 90vw;
            background: var(--surface);
            padding: 16px;
            border: 1px solid var(--border);
            border-radius: 14px;
            box-shadow: 0 14px 40px rgba(0, 0, 0, 0.12);
            z-index: 90;
        }

        .popover.open {
            display: block;
        }

        .popover h3 {
            margin: 0 0 10px;
            font-size: 14px;
            font-weight: 800;
        }

        .popover p {
            font-size: 12px;
            color: var(--muted);
            line-height: 1.6;
            margin: 0 0 10px;
        }

        .popover a, .popover button {
            display: flex;
            align-items: center;
            gap: 10px;
            width: 100%;
            padding: 10px 12px;
            border: 0;
            border-radius: 9px;
            background: transparent;
            text-align: left;
            font-size: 12px;
            color: var(--text);
            font-weight: 600;
            transition: background .2s, color .2s;
        }

        .popover a:hover, .popover button:hover {
            background: var(--primary-soft);
            color: var(--primary);
        }

        /* Sidebar Navigation */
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
            overflow-y: auto;
        }

        .side-menu {
            display: flex;
            flex-direction: column;
            gap: 9px;
        }

        .side-link {
            display: flex;
            align-items: center;
            gap: 22px;
            min-height: 54px;
            padding: 0 22px;
            border-radius: 11px;
            font-size: 14px;
            font-weight: 700;
            transition: background .2s, color .2s;
        }

        .side-link i {
            width: 28px;
            text-align: center;
            font-size: 24px;
        }

        .side-link:hover, .side-link.active {
            background: linear-gradient(90deg, var(--primary-soft) 0%, var(--primary-soft-2) 100%);
            color: var(--primary);
        }

        .side-link.active {
            font-weight: 800;
            box-shadow: inset 3.5px 0 0 var(--primary);
        }

        .side-bottom {
            margin-top: auto;
            padding-top: 28px;
        }

        .sidebar-backdrop {
            display: none;
        }

        /* Main Container */
        .main {
            margin-left: var(--sidebar);
            min-height: calc(100vh - var(--header));
            padding: 32px clamp(20px, 4vw, 56px) 60px;
        }

        .content-inner {
            max-width: 1260px;
            margin: 0 auto;
        }

        /* Hero / Page Header */
        .page-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
            margin-bottom: 26px;
        }

        .page-header h1 {
            font-size: clamp(26px, 2.7vw, 32px);
            letter-spacing: -1px;
            margin: 0 0 6px;
            font-weight: 800;
        }

        .page-header p {
            font-size: 13px;
            line-height: 1.6;
            color: var(--muted);
            margin: 0;
            max-width: 620px;
        }

        .header-actions-right {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .btn-primary {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            background: var(--primary);
            color: #fff;
            border: 0;
            border-radius: 12px;
            padding: 12px 22px;
            font-size: 13px;
            font-weight: 700;
            box-shadow: 0 6px 18px rgba(162, 12, 44, 0.22);
            transition: transform .2s, background .2s, box-shadow .2s;
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 8px 22px rgba(162, 12, 44, 0.28);
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 18px 20px;
            display: flex;
            align-items: center;
            gap: 16px;
            box-shadow: var(--shadow-sm);
            transition: transform .2s, border-color .2s;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            border-color: #e2b6c1;
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: var(--primary-soft);
            color: var(--primary);
            display: grid;
            place-items: center;
            font-size: 22px;
            flex: none;
        }

        .stat-card:nth-child(2) .stat-icon {
            background: #eef2ff;
            color: #4f46e5;
        }

        .stat-card:nth-child(3) .stat-icon {
            background: #f0fdf4;
            color: #16a34a;
        }

        .stat-card:nth-child(4) .stat-icon {
            background: #fffbeb;
            color: #d97706;
        }

        .stat-meta small {
            display: block;
            font-size: 11px;
            color: var(--muted);
            font-weight: 600;
            margin-bottom: 4px;
        }

        .stat-meta strong {
            display: block;
            font-size: 18px;
            font-weight: 800;
            letter-spacing: -.5px;
            line-height: 1.2;
        }

        /* Filter & Controls Bar */
        .controls-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 18px 20px;
            margin-bottom: 24px;
            box-shadow: var(--shadow-sm);
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .category-tabs {
            display: flex;
            gap: 10px;
            overflow-x: auto;
            padding-bottom: 4px;
            scrollbar-width: none;
        }

        .category-tabs::-webkit-scrollbar {
            display: none;
        }

        .cat-tab {
            border: 0;
            background: #f1f1f4;
            color: var(--text);
            padding: 10px 18px;
            border-radius: 11px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
            transition: all .2s;
        }

        .cat-tab:hover {
            background: #fde8ec;
            color: var(--primary);
        }

        .cat-tab.active {
            background: var(--primary);
            color: #fff;
            box-shadow: 0 4px 12px rgba(162, 12, 44, 0.22);
        }

        .filter-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            padding-top: 12px;
            border-top: 1px solid var(--border);
        }

        .filter-inputs {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            flex: 1;
        }

        .search-schedule {
            position: relative;
            min-width: 240px;
            flex: 1;
            max-width: 380px;
        }

        .search-schedule i {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--muted);
            font-size: 15px;
        }

        .search-schedule input {
            width: 100%;
            height: 40px;
            padding: 0 14px 0 38px;
            background: #f7f7fa;
            border: 1px solid var(--border);
            border-radius: 10px;
            font-size: 12px;
            color: var(--text);
            transition: border-color .2s, box-shadow .2s;
        }

        .search-schedule input:focus {
            outline: 0;
            border-color: var(--primary);
            background: var(--surface);
            box-shadow: 0 0 0 3px rgba(162, 12, 44, 0.08);
        }

        .custom-select {
            height: 40px;
            padding: 0 14px;
            background: #f7f7fa;
            border: 1px solid var(--border);
            border-radius: 10px;
            font-size: 12px;
            color: var(--text);
            font-weight: 600;
            cursor: pointer;
            transition: border-color .2s;
        }

        .custom-select:focus {
            outline: 0;
            border-color: var(--primary);
        }

        .view-switchers {
            display: flex;
            align-items: center;
            gap: 4px;
            background: #f1f1f4;
            padding: 4px;
            border-radius: 10px;
        }

        .view-btn {
            border: 0;
            background: transparent;
            padding: 7px 13px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
            color: var(--muted);
            display: flex;
            align-items: center;
            gap: 6px;
            transition: background .2s, color .2s;
        }

        .view-btn.active {
            background: var(--surface);
            color: var(--primary);
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.08);
        }

        /* Two-Column Schedule Layout */
        .schedule-layout {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 340px;
            gap: 24px;
            align-items: start;
        }

        /* Schedule Cards List */
        .schedule-list {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .schedule-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 20px;
            display: grid;
            grid-template-columns: 105px minmax(0, 1fr);
            gap: 20px;
            box-shadow: var(--shadow-sm);
            transition: transform .2s, box-shadow .2s, border-color .2s;
            position: relative;
        }

        .schedule-card:hover {
            transform: translateY(-3px);
            border-color: #e2b6c1;
            box-shadow: 0 10px 28px rgba(162, 12, 44, 0.07);
        }

        .date-badge {
            background: linear-gradient(135deg, var(--primary-soft), #ffe4e9);
            border: 1px solid rgba(162, 12, 44, 0.12);
            border-radius: 13px;
            padding: 14px 8px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            height: 100%;
            min-height: 110px;
        }

        .date-badge .day-name {
            font-size: 11px;
            font-weight: 800;
            color: var(--primary);
            text-transform: uppercase;
            letter-spacing: .5px;
        }

        .date-badge .day-num {
            font-size: 30px;
            font-weight: 800;
            color: var(--primary);
            line-height: 1.1;
            margin: 2px 0;
        }

        .date-badge .month-year {
            font-size: 11px;
            font-weight: 700;
            color: var(--muted);
        }

        .card-main {
            display: flex;
            flex-direction: column;
            gap: 10px;
            min-width: 0;
        }

        .card-tags {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .tag {
            font-size: 11px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .tag-club {
            background: #f1f1f5;
            color: #3b3d4a;
        }

        .tag-cat {
            background: var(--primary-soft);
            color: var(--primary);
        }

        .tag-myclub {
            background: #e0f2fe;
            color: #0369a1;
        }

        .tag-status {
            margin-left: auto;
            font-size: 10.5px;
        }

        .tag-status.upcoming {
            background: #eef2ff;
            color: #4338ca;
        }

        .tag-status.completed {
            background: #f1f1f4;
            color: #6b7280;
        }

        .schedule-title {
            margin: 0;
            font-size: 17px;
            font-weight: 800;
            letter-spacing: -.4px;
            line-height: 1.35;
            color: var(--text);
            cursor: pointer;
            transition: color .2s;
        }

        .schedule-title:hover {
            color: var(--primary);
        }

        .meta-chips {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
            font-size: 12px;
            color: var(--muted);
        }

        .meta-chip {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .meta-chip i {
            color: var(--primary);
            font-size: 15px;
        }

        .card-desc-snippet {
            font-size: 12.5px;
            color: #555761;
            line-height: 1.55;
            margin: 0;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .card-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            padding-top: 14px;
            margin-top: 4px;
            border-top: 1px solid var(--border);
        }

        .rsvp-group {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .rsvp-label {
            font-size: 11px;
            font-weight: 700;
            color: var(--muted);
            margin-right: 4px;
        }

        .rsvp-btn {
            border: 1px solid var(--border);
            background: transparent;
            padding: 5px 11px;
            border-radius: 8px;
            font-size: 11px;
            font-weight: 700;
            color: var(--muted);
            transition: all .2s;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .rsvp-btn:hover {
            border-color: #cbd5e1;
            color: var(--text);
        }

        .rsvp-btn.selected-hadir {
            background: var(--success-soft);
            color: var(--success);
            border-color: #86efac;
        }

        .rsvp-btn.selected-ragu {
            background: var(--warning-soft);
            color: var(--warning);
            border-color: #fde68a;
        }

        .rsvp-btn.selected-tidak {
            background: #f3f4f6;
            color: #6b7280;
            border-color: #d1d5db;
        }

        .card-actions-row {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-outline-sm {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: 1.5px solid var(--primary);
            color: var(--primary);
            background: transparent;
            padding: 7px 14px;
            border-radius: 9px;
            font-size: 12px;
            font-weight: 700;
            transition: all .2s;
        }

        .btn-outline-sm:hover {
            background: var(--primary);
            color: #fff;
        }

        .btn-cal-icon {
            border: 1px solid var(--border);
            background: transparent;
            color: var(--muted);
            border-radius: 9px;
            width: 34px;
            height: 34px;
            display: grid;
            place-items: center;
            font-size: 15px;
            position: relative;
            transition: all .2s;
        }

        .btn-cal-icon:hover {
            color: var(--primary);
            border-color: var(--primary);
            background: var(--primary-soft);
        }

        /* Dropdown Kalender */
        .cal-dropdown-menu {
            display: none;
            position: absolute;
            bottom: calc(100% + 8px);
            right: 0;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
            box-shadow: var(--shadow-md);
            padding: 6px;
            min-width: 190px;
            z-index: 20;
        }

        .cal-dropdown-menu.show {
            display: block;
        }

        .cal-dropdown-item {
            display: flex;
            align-items: center;
            gap: 9px;
            padding: 8px 12px;
            font-size: 12px;
            font-weight: 600;
            border-radius: 7px;
            color: var(--text);
            cursor: pointer;
            transition: background .2s, color .2s;
        }

        .cal-dropdown-item:hover {
            background: var(--primary-soft);
            color: var(--primary);
        }

        /* Right Sidebar Widgets */
        .sidebar-widgets {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .widget-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 20px;
            box-shadow: var(--shadow-sm);
        }

        .widget-title {
            font-size: 15px;
            font-weight: 800;
            letter-spacing: -.3px;
            margin: 0 0 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        /* Mini Interactive Calendar */
        .mini-cal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 14px;
        }

        .mini-cal-header strong {
            font-size: 14px;
            font-weight: 800;
        }

        .mini-cal-nav {
            display: flex;
            gap: 4px;
        }

        .mini-cal-nav button {
            border: 0;
            background: #f1f1f4;
            color: var(--text);
            width: 28px;
            height: 28px;
            border-radius: 7px;
            display: grid;
            place-items: center;
            font-size: 12px;
            transition: background .2s;
        }

        .mini-cal-nav button:hover {
            background: #e4e4e9;
        }

        .mini-cal-days-head {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            text-align: center;
            font-size: 11px;
            font-weight: 700;
            color: var(--muted);
            margin-bottom: 8px;
        }

        .mini-cal-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 4px;
            text-align: center;
        }

        .mini-cal-cell {
            aspect-ratio: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            color: var(--text);
            cursor: pointer;
            position: relative;
            background: transparent;
            border: 0;
            transition: background .2s, color .2s;
        }

        .mini-cal-cell:hover:not(.empty) {
            background: #f3f3f6;
        }

        .mini-cal-cell.empty {
            cursor: default;
            color: #d1d5db;
        }

        .mini-cal-cell.today {
            border: 1.5px solid var(--primary);
            font-weight: 800;
            color: var(--primary);
        }

        .mini-cal-cell.active-date {
            background: var(--primary) !important;
            color: #fff !important;
        }

        .mini-cal-cell.has-event::after {
            content: '';
            position: absolute;
            bottom: 4px;
            width: 4px;
            height: 4px;
            border-radius: 50%;
            background: var(--primary);
        }

        .mini-cal-cell.active-date.has-event::after {
            background: #fff;
        }

        .clear-date-filter {
            margin-top: 14px;
            width: 100%;
            padding: 8px;
            border: 1px dashed var(--border);
            border-radius: 8px;
            background: transparent;
            color: var(--primary);
            font-size: 11px;
            font-weight: 700;
            display: none;
            text-align: center;
            cursor: pointer;
        }

        .clear-date-filter.show {
            display: block;
        }

        /* Upcoming List in Widget */
        .widget-item-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .widget-item {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 10px;
            border-radius: 10px;
            background: var(--card-bg);
            transition: background .2s;
            cursor: pointer;
        }

        .widget-item:hover {
            background: #f1f1f5;
        }

        .widget-icon {
            width: 36px;
            height: 36px;
            border-radius: 9px;
            background: var(--primary-soft);
            color: var(--primary);
            display: grid;
            place-items: center;
            font-size: 16px;
            flex: none;
        }

        .widget-item-text {
            min-width: 0;
            flex: 1;
        }

        .widget-item-text strong {
            display: block;
            font-size: 12.5px;
            line-height: 1.35;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-bottom: 3px;
        }

        .widget-item-text small {
            font-size: 11px;
            color: var(--muted);
            display: flex;
            align-items: center;
            gap: 6px;
        }

        /* Tips / Info Banner */
        .info-tip-box {
            background: linear-gradient(135deg, #fff7ed, #ffedd5);
            border: 1px solid #fed7aa;
            border-radius: 14px;
            padding: 16px;
            color: #9a3412;
            font-size: 12px;
            line-height: 1.6;
        }

        .info-tip-box strong {
            display: flex;
            align-items: center;
            gap: 7px;
            font-size: 13px;
            margin-bottom: 6px;
            color: #7c2d12;
        }

        /* Calendar Grid View (Monthly View) */
        .calendar-view-container {
            display: none;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 24px;
            box-shadow: var(--shadow-sm);
        }

        .calendar-view-container.show {
            display: block;
        }

        .month-view-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
        }

        .month-view-header h2 {
            margin: 0;
            font-size: 20px;
            font-weight: 800;
        }

        .month-grid {
            display: grid;
            grid-template-columns: repeat(7, 1fr);
            gap: 1px;
            background: var(--border);
            border: 1px solid var(--border);
            border-radius: 12px;
            overflow: hidden;
        }

        .month-col-head {
            background: #f8f8fa;
            padding: 12px 8px;
            text-align: center;
            font-size: 12px;
            font-weight: 800;
            color: var(--muted);
        }

        .month-cell {
            background: var(--surface);
            min-height: 110px;
            padding: 8px;
            display: flex;
            flex-direction: column;
            gap: 4px;
            position: relative;
        }

        .month-cell.different-month {
            background: #fafafc;
            color: #a1a1aa;
        }

        .cell-num {
            font-size: 12px;
            font-weight: 800;
            margin-bottom: 4px;
            width: 24px;
            height: 24px;
            display: grid;
            place-items: center;
            border-radius: 6px;
        }

        .month-cell.is-today .cell-num {
            background: var(--primary);
            color: #fff;
        }

        .cell-event {
            font-size: 10.5px;
            padding: 4px 6px;
            border-radius: 5px;
            background: var(--primary-soft);
            color: var(--primary);
            font-weight: 700;
            line-height: 1.25;
            cursor: pointer;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            transition: filter .2s;
        }

        .cell-event:hover {
            filter: brightness(0.95);
        }

        /* Empty State */
        .empty-state {
            display: none;
            text-align: center;
            padding: 60px 20px;
            background: var(--surface);
            border: 1px dashed var(--border);
            border-radius: 16px;
        }

        .empty-state i {
            font-size: 42px;
            color: var(--muted);
            margin-bottom: 14px;
            display: block;
        }

        .empty-state h3 {
            margin: 0 0 6px;
            font-size: 16px;
            font-weight: 800;
        }

        .empty-state p {
            color: var(--muted);
            font-size: 13px;
            margin: 0 0 16px;
        }

        /* Modals */
        .modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(18, 15, 23, 0.55);
            backdrop-filter: blur(4px);
            z-index: 100;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }

        .modal-backdrop.open {
            display: flex;
        }

        .modal-box {
            background: var(--surface);
            border-radius: 18px;
            width: min(100%, 580px);
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.2);
            animation: modalFadeIn .2s ease-out;
        }

        @keyframes modalFadeIn {
            from {
                opacity: 0;
                transform: scale(0.96) translateY(10px);
            }
            to {
                opacity: 1;
                transform: scale(1) translateY(0);
            }
        }

        .modal-header {
            padding: 22px 24px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            background: var(--surface);
            z-index: 5;
        }

        .modal-header h3 {
            margin: 0;
            font-size: 18px;
            font-weight: 800;
            letter-spacing: -.4px;
        }

        .modal-close {
            border: 0;
            background: #f1f1f4;
            color: var(--muted);
            width: 34px;
            height: 34px;
            border-radius: 9px;
            display: grid;
            place-items: center;
            font-size: 18px;
            transition: all .2s;
        }

        .modal-close:hover {
            background: #e4e4e9;
            color: var(--text);
        }

        .modal-body {
            padding: 24px;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        /* Detail Modal Specifics */
        .detail-banner {
            background: linear-gradient(135deg, var(--primary-soft), #fff5f7);
            border: 1px solid rgba(162, 12, 44, 0.1);
            border-radius: 14px;
            padding: 18px;
        }

        .detail-banner h4 {
            margin: 8px 0 4px;
            font-size: 19px;
            font-weight: 800;
            color: var(--text);
            line-height: 1.3;
        }

        .detail-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 14px;
        }

        .detail-info-item {
            background: var(--card-bg);
            border-radius: 12px;
            padding: 12px 14px;
        }

        .detail-info-item small {
            display: block;
            font-size: 11px;
            color: var(--muted);
            font-weight: 700;
            margin-bottom: 3px;
        }

        .detail-info-item span {
            font-size: 13px;
            font-weight: 700;
            color: var(--text);
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .detail-info-item span i {
            color: var(--primary);
        }

        .detail-full-desc {
            font-size: 13px;
            line-height: 1.65;
            color: #4b4e5a;
        }

        .detail-full-desc h5 {
            margin: 0 0 6px;
            font-size: 13px;
            font-weight: 800;
            color: var(--text);
        }

        .modal-footer {
            padding: 18px 24px;
            border-top: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            background: var(--surface);
            position: sticky;
            bottom: 0;
            z-index: 5;
        }

        /* Forms in Modal */
        .form-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .form-group label {
            font-size: 12px;
            font-weight: 700;
            color: var(--text);
        }

        .form-control {
            height: 42px;
            padding: 0 14px;
            border: 1px solid var(--border);
            border-radius: 10px;
            background: #f8f8fa;
            font-size: 13px;
            color: var(--text);
            transition: border-color .2s, box-shadow .2s;
        }

        .form-control:focus {
            outline: 0;
            border-color: var(--primary);
            background: var(--surface);
            box-shadow: 0 0 0 3px rgba(162, 12, 44, 0.08);
        }

        textarea.form-control {
            height: auto;
            min-height: 80px;
            padding: 10px 14px;
            resize: vertical;
        }

        .form-row-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        /* Toast Feedback */
        .toast-container {
            position: fixed;
            bottom: 24px;
            right: 24px;
            z-index: 150;
            display: flex;
            flex-direction: column;
            gap: 10px;
            pointer-events: none;
        }

        .toast {
            background: #1e1e24;
            color: #fff;
            padding: 12px 18px;
            border-radius: 12px;
            font-size: 12.5px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.25);
            pointer-events: auto;
            animation: toastSlideUp .25s ease-out;
            max-width: 340px;
        }

        .toast i {
            color: #4ade80;
            font-size: 16px;
        }

        @keyframes toastSlideUp {
            from {
                opacity: 0;
                transform: translateY(14px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Dark Theme Support */
        body.dark {
            --bg: #15151a;
            --surface: #1e1e25;
            --text: #f6f4f6;
            --muted: #aaaab5;
            --border: #34343d;
            --primary-soft: #392029;
            --card-bg: #262630;
        }

        body.dark .header-search,
        body.dark .cat-tab,
        body.dark .search-schedule input,
        body.dark .custom-select,
        body.dark .view-switchers,
        body.dark .form-control {
            background: #282832;
            color: var(--text);
            border-color: #383844;
        }

        body.dark .tag-club {
            background: #2b2b36;
            color: #e2e2ec;
        }

        body.dark .detail-info-item,
        body.dark .widget-item {
            background: #262630;
        }

        body.dark .detail-full-desc {
            color: #cccdd4;
        }

        body.dark .month-col-head {
            background: #24242e;
        }

        body.dark .month-cell.different-month {
            background: #191920;
        }

        /* Responsive Breakpoints */
        @media (max-width: 1200px) {
            :root {
                --sidebar: 225px;
            }
            .topbar {
                gap: 16px;
                padding: 0 22px;
            }
            .brand img {
                width: 184px;
            }
            .sidebar {
                padding: 27px 14px;
            }
            .side-link {
                gap: 15px;
                padding: 0 16px;
            }
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .schedule-layout {
                grid-template-columns: minmax(0, 1fr) 300px;
                gap: 20px;
            }
        }

        @media (max-width: 960px) {
            :root {
                --sidebar: 78px;
            }
            .topbar {
                grid-template-columns: 78px minmax(150px, 1fr) auto;
                padding: 0 20px;
                gap: 16px;
            }
            .brand img {
                width: 64px;
                height: 55px;
                object-fit: cover;
                object-position: left;
            }
            .sidebar {
                padding: 25px 10px;
            }
            .side-link {
                justify-content: center;
                padding: 0;
                gap: 0;
            }
            .side-link span {
                display: none;
            }
            .side-link i {
                font-size: 24px;
            }
            .schedule-layout {
                grid-template-columns: 1fr;
            }
            .sidebar-widgets {
                display: grid;
                grid-template-columns: 1fr 1fr;
            }
        }

        @media (max-width: 680px) {
            :root {
                --header: 72px;
                --sidebar: 0px;
            }
            .topbar {
                grid-template-columns: auto 1fr auto;
                gap: 12px;
                padding: 0 15px;
            }
            .mobile-toggle {
                display: grid;
            }
            .brand img {
                width: 138px;
                height: 52px;
                object-fit: contain;
            }
            .header-search {
                display: none;
            }
            .user-info, .more-btn {
                display: none;
            }
            .sidebar {
                width: 255px;
                transform: translateX(-105%);
                transition: transform .25s ease-out;
            }
            .sidebar.open {
                transform: translateX(0);
            }
            .sidebar .side-link {
                justify-content: flex-start;
                padding: 0 20px;
                gap: 20px;
            }
            .sidebar .side-link span {
                display: inline;
            }
            .sidebar-backdrop.open {
                display: block;
                position: fixed;
                inset: var(--header) 0 0;
                z-index: 30;
                background: rgba(0, 0, 0, 0.4);
            }
            .main {
                margin-left: 0;
                padding: 20px 14px 92px;
            }
            .mobile-bottom-nav { display: grid; }
            .full-calendar-view { overflow-x: auto; }
            .month-grid { min-width: 540px; }
            .stats-grid {
                grid-template-columns: 1fr;
                gap: 12px;
            }
            .schedule-card {
                grid-template-columns: 1fr;
                gap: 14px;
            }
            .date-badge {
                flex-direction: row;
                justify-content: flex-start;
                gap: 12px;
                min-height: auto;
                padding: 10px 14px;
            }
            .date-badge .day-num {
                font-size: 22px;
            }
            .sidebar-widgets {
                grid-template-columns: 1fr;
            }
            .detail-grid, .form-row-2 {
                grid-template-columns: 1fr;
            }
            .card-footer {
                flex-direction: column;
                align-items: stretch;
            }
            .card-actions-row {
                justify-content: space-between;
            }
        }
        .mobile-bottom-nav { display: none; }
        @media (max-width: 680px) {
            .mobile-bottom-nav { display: grid; grid-template-columns: repeat(5, 1fr); position: fixed; bottom: 0; left: 0; right: 0; z-index: 60; height: 66px; background: rgba(255,255,255,.97); backdrop-filter: blur(10px); border-top: 1px solid var(--border); box-shadow: 0 -4px 20px rgba(128,0,32,.07); }
            .mbn-link { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; font-size: 10.5px; font-weight: 700; color: var(--muted); padding: 6px 2px; }
            .mbn-link i { font-size: 19px; }
            .mbn-link.active { color: var(--primary); }
            body.dark .mobile-bottom-nav { background: rgba(30,30,37,.97); border-top-color: #34343d; }
        }
    </style>
</head>
<body>
    <!-- Topbar Navigation -->
    <header class="topbar">
        <button class="icon-btn mobile-toggle" id="menuToggle" aria-label="Buka navigasi" aria-controls="sidebar" aria-expanded="false">
            <i class="bi bi-list"></i>
        </button>
        <a class="brand" href="home.php" aria-label="SCconnect Beranda">
            <img src="../assets/logo.jpeg" alt="SCconnect">
        </a>
        <form class="header-search" id="topSearchForm" role="search">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input id="topSearch" type="search" placeholder="Cari jadwal, latihan, atau kegiatan club..." aria-label="Cari jadwal">
        </form>
        <div class="header-actions">
            <div class="popup-anchor">
                <a class="icon-btn notif-bell" href="notifikasi.php" id="notificationButton" aria-label="Notifikasi" title="Buka Notifikasi">
                    <i class="bi bi-bell-fill"></i>
                    <?php if ($unread > 0): ?><span class="notif-count"><?= $unread ?></span><?php endif; ?>
                </a>
                <div class="popover" id="notificationPopover">
                    <h3>Notifikasi Jadwal</h3>
                    <p>Pantau kegiatan dan konfirmasi kehadiran kamu.</p>
                    <a href="notifikasi.php" style="display:inline-block;margin-top:8px;color:var(--primary);font-weight:700;">Buka Halaman Notifikasi &rarr;</a>
                </div>
            </div>
            <div class="popup-anchor">
                <button class="user-summary" id="profileButton" aria-expanded="false" aria-controls="profilePopover">
                    <?php $jadwalAvatarSrc = user_avatar_url($user['foto']); ?>
                    <span class="avatar"><?php if ($jadwalAvatarSrc): ?><img src="<?= e($jadwalAvatarSrc) ?>" alt="<?= e($user['nama']) ?>"><?php else: ?><i class="bi bi-person-fill"></i><?php endif; ?></span>
                    <span class="user-info">
                        <strong><?= e($user['nama']) ?></strong>
                        <small><?= e($user['role']) ?></small>
                    </span>
                </button>
                <div class="popover" id="profilePopover">
                    <h3>Akun Mahasiswa</h3>
                    <a href="profile.php"><i class="bi bi-person"></i> Lihat profil</a>
                    <a href="club_saya.php"><i class="bi bi-grid-3x3-gap-fill"></i> Club Saya</a>
                    <a href="logout.php"><i class="bi bi-box-arrow-right"></i> Keluar</a>
                </div>
            </div>
            <div class="popup-anchor">
                <button class="icon-btn more-btn" id="moreButton" aria-label="Pengaturan" aria-expanded="false" aria-controls="morePopover">
                    <i class="bi bi-three-dots-vertical"></i>
                </button>
                <div class="popover" id="morePopover">
                    <h3>Pengaturan</h3>
                    <button type="button" id="themeToggle"><i class="bi bi-moon-stars"></i> Ganti tema terang / gelap</button>
                    <a href="home.php"><i class="bi bi-house-door"></i> Beranda</a>
                    <a href="../ADMIN/login.php"><i class="bi bi-shield-lock"></i> Portal Admin</a>
                </div>
            </div>
        </div>
    </header>

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <!-- Main Sidebar -->
    <aside class="sidebar" id="sidebar" aria-label="Menu utama">
        <nav class="side-menu">
            <?php foreach ($menus as $menu): $active = $menu['label'] === 'Jadwal'; ?>
                <a class="side-link <?= $active ? 'active' : '' ?>" href="<?= e($menu['href']) ?>" <?= $active ? 'aria-current="page"' : '' ?>>
                    <i class="bi <?= e($menu['icon']) ?>" aria-hidden="true"></i>
                    <span><?= e($menu['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="side-bottom">
            <a class="side-link" href="logout.php">
                <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                <span>Keluar</span>
            </a>
        </div>
    </aside>

    <!-- Main Content -->
    <main class="main">
        <div class="content-inner">
            <!-- Page Header -->
            <div class="page-header">
                <div>
                    <h1>Jadwal & Agenda Kegiatan</h1>
                    <p>Pantau seluruh agenda latihan rutin, pertemuan pengurus, workshop keahlian, dan kompetisi club mahasiswa di lingkungan kampus.</p>
                </div>
                <div class="header-actions-right">
                    <a class="btn-primary" href="absen.php" style="text-decoration:none;">
                        <i class="bi bi-clipboard2-check-fill"></i> Isi Absensi
                    </a>
                </div>
            </div>

            <!-- Stats Overview -->
            <section class="stats-grid" aria-label="Ringkasan Jadwal">
                <div class="stat-card">
                    <div class="stat-icon"><i class="bi bi-calendar-event"></i></div>
                    <div class="stat-meta">
                        <small>Total Agenda Bulan Ini</small>
                        <strong id="statTotalEvents">9 Kegiatan</strong>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="bi bi-clock-history"></i></div>
                    <div class="stat-meta">
                        <small>Jadwal Terdekat</small>
                        <strong id="statNextEvent">Rabu, 4 Nov (Kempo)</strong>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="bi bi-patch-check"></i></div>
                    <div class="stat-meta">
                        <small>Agenda Club Saya</small>
                        <strong id="statMyClubEvents">3 Kegiatan Terdaftar</strong>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon"><i class="bi bi-person-check"></i></div>
                    <div class="stat-meta">
                        <small>Konfirmasi Hadir (RSVP)</small>
                        <strong id="statRsvpHadir">3 Agenda Dihadiri</strong>
                    </div>
                </div>
            </section>

            <!-- Filters & Controls Bar -->
            <section class="controls-card" aria-label="Penyaring Jadwal">
                <div class="category-tabs" role="tablist">
                    <?php foreach ($categories as $cat_key => $cat_name): ?>
                        <button class="cat-tab <?= $cat_key === 'all' ? 'active' : '' ?>" type="button" data-category="<?= e($cat_key) ?>" role="tab">
                            <?= e($cat_name) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
                <div class="filter-row">
                    <div class="filter-inputs">
                        <div class="search-schedule">
                            <i class="bi bi-search"></i>
                            <input type="text" id="scheduleSearchInput" placeholder="Cari kegiatan, topik, atau lokasi..." aria-label="Cari jadwal">
                        </div>
                        <select class="custom-select" id="clubFilterSelect" aria-label="Pilih Club">
                            <option value="">Semua Club</option>
                            <?php foreach ($clubs_list as $cl): ?>
                                <option value="<?= e($cl) ?>"><?= e($cl) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select class="custom-select" id="timeFilterSelect" aria-label="Filter Waktu">
                            <option value="all">Semua Waktu</option>
                            <option value="upcoming">Akan Datang</option>
                            <option value="today">Hari Ini</option>
                            <option value="this_week">Minggu Ini</option>
                            <option value="completed">Sudah Selesai</option>
                        </select>
                    </div>
                    <div class="view-switchers" role="group" aria-label="Beralih Tampilan">
                        <button class="view-btn active" id="viewListBtn" type="button" aria-pressed="true">
                            <i class="bi bi-view-list"></i> Daftar
                        </button>
                        <button class="view-btn" id="viewCalBtn" type="button" aria-pressed="false">
                            <i class="bi bi-calendar3"></i> Kalender
                        </button>
                    </div>
                </div>
            </section>

            <!-- Two-Column Schedule Layout (List View) -->
            <div class="schedule-layout" id="scheduleListView">
                <!-- Left Column: Schedule Cards -->
                <div class="schedule-main-col">
                    <div class="schedule-list" id="scheduleCardContainer">
                        <!-- Populated via JavaScript for reactivity & local updates -->
                    </div>

                    <!-- Empty State -->
                    <div class="empty-state" id="emptyScheduleState">
                        <i class="bi bi-calendar-x"></i>
                        <h3>Tidak Ada Jadwal Ditemukan</h3>
                        <p>Tidak ada kegiatan yang sesuai dengan filter atau kata kunci pencarian Anda.</p>
                        <button class="btn-primary" id="btnResetFilters" type="button">Reset Semua Filter</button>
                    </div>
                </div>

                <!-- Right Column: Interactive Widgets -->
                <aside class="sidebar-widgets">
                    <!-- Mini Calendar Widget -->
                    <div class="widget-card">
                        <div class="mini-cal-header">
                            <strong id="miniCalMonthYear">Desember 2026</strong>
                            <div class="mini-cal-nav">
                                <button type="button" id="miniCalPrevBtn" aria-label="Bulan sebelumnya"><i class="bi bi-chevron-left"></i></button>
                                <button type="button" id="miniCalNextBtn" aria-label="Bulan berikutnya"><i class="bi bi-chevron-right"></i></button>
                            </div>
                        </div>
                        <div class="mini-cal-days-head">
                            <span>Min</span><span>Sen</span><span>Sel</span><span>Rab</span><span>Kam</span><span>Jum</span><span>Sab</span>
                        </div>
                        <div class="mini-cal-grid" id="miniCalGrid">
                            <!-- Populated via JS -->
                        </div>
                        <button type="button" class="clear-date-filter" id="btnClearDateFilter">
                            <i class="bi bi-x-circle"></i> Tampilkan Semua Tanggal
                        </button>
                    </div>

                    <!-- Quick Next Agenda -->
                    <div class="widget-card">
                        <div class="widget-title">
                            <span>Aktivitas Club Saya</span>
                            <span class="tag tag-myclub" style="font-size:10px;">Terdaftar</span>
                        </div>
                        <div class="widget-item-list" id="myClubUpcomingList">
                            <!-- Populated via JS -->
                        </div>
                    </div>

                    <!-- Attendance Policy Tip -->
                    <div class="info-tip-box">
                        <strong><i class="bi bi-info-circle-fill"></i> Info Kehadiran Kegiatan</strong>
                        Mahasiswa diwajibkan melakukan konfirmasi kehadiran (RSVP) minimal H-1 sebelum jadwal berlangsung untuk mempermudah presensi kehadiran digital club.
                    </div>
                </aside>
            </div>

            <!-- Full Calendar Grid View (Monthly View) -->
            <div class="calendar-view-container" id="scheduleCalendarView">
                <div class="month-view-header">
                    <h2 id="calendarViewTitle">Kalender Desember 2026</h2>
                    <div class="view-switchers">
                        <button class="view-btn" id="calMonthPrev"><i class="bi bi-chevron-left"></i> Bulan Lalu</button>
                        <button class="view-btn" id="calMonthNext">Bulan Depan <i class="bi bi-chevron-right"></i></button>
                    </div>
                </div>
                <div class="month-grid">
                    <div class="month-col-head">Minggu</div>
                    <div class="month-col-head">Senin</div>
                    <div class="month-col-head">Selasa</div>
                    <div class="month-col-head">Rabu</div>
                    <div class="month-col-head">Kamis</div>
                    <div class="month-col-head">Jumat</div>
                    <div class="month-col-head">Sabtu</div>
                </div>
                <div class="month-grid" id="fullCalendarCells" style="border-top:0;">
                    <!-- Populated via JS -->
                </div>
            </div>
        </div>
    </main>

    <!-- Detail Modal -->
    <div class="modal-backdrop" id="modalDetail" role="dialog" aria-modal="true" aria-labelledby="modalDetailTitle">
        <div class="modal-box">
            <div class="modal-header">
                <h3 id="modalDetailTitle">Detail Kegiatan</h3>
                <button type="button" class="modal-close" data-close-modal="modalDetail" aria-label="Tutup"><i class="bi bi-x-lg"></i></button>
            </div>
            <div class="modal-body" id="modalDetailBody">
                <!-- Dynamically rendered -->
            </div>
            <div class="modal-footer" id="modalDetailFooter">
                <!-- Actions rendered dynamically -->
            </div>
        </div>
    </div>

    <!-- Tambah Jadwal Modal -->
    <div class="modal-backdrop" id="modalAddSchedule" role="dialog" aria-modal="true" aria-labelledby="modalAddTitle">
        <div class="modal-box">
            <div class="modal-header">
                <h3 id="modalAddTitle">Tambah Jadwal Kegiatan Baru</h3>
                <button type="button" class="modal-close" data-close-modal="modalAddSchedule" aria-label="Tutup"><i class="bi bi-x-lg"></i></button>
            </div>
            <form id="formAddSchedule">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="inputTitle">Nama Kegiatan / Agenda *</label>
                        <input type="text" id="inputTitle" class="form-control" placeholder="Contoh: Latihan Rutin Fisik & Teknik" required>
                    </div>
                    <div class="form-row-2">
                        <div class="form-group">
                            <label for="inputClub">Club Penyelenggara *</label>
                            <select id="inputClub" class="form-control" required>
                                <option value="">-- Pilih Club --</option>
                                <?php foreach ($clubs_list as $cl): ?>
                                    <option value="<?= e($cl) ?>"><?= e($cl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="inputCategory">Kategori Kegiatan *</label>
                            <select id="inputCategory" class="form-control" required>
                                <option value="latihan">Latihan Rutin</option>
                                <option value="workshop">Workshop & Seminar</option>
                                <option value="kompetisi">Kompetisi & Lomba</option>
                                <option value="rapat">Rapat Pengurus</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row-2">
                        <div class="form-group">
                            <label for="inputDate">Tanggal Kegiatan *</label>
                            <input type="date" id="inputDate" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="inputTime">Waktu (Jam) *</label>
                            <input type="text" id="inputTime" class="form-control" placeholder="Contoh: 16:00 - 18:00 WIB" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="inputLocation">Tempat / Ruangan / Lapangan *</label>
                        <input type="text" id="inputLocation" class="form-control" placeholder="Contoh: Dojo Bela Diri Lt. 2 / Lab Jaringan" required>
                    </div>
                    <div class="form-row-2">
                        <div class="form-group">
                            <label for="inputSpeaker">Narahubung / Pelatih / PIC</label>
                            <input type="text" id="inputSpeaker" class="form-control" placeholder="Contoh: Ridho (08123456789)">
                        </div>
                        <div class="form-group">
                            <label for="inputContact">Nomor WhatsApp CP</label>
                            <input type="tel" id="inputContact" class="form-control" placeholder="08xxxxxxxxxx">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="inputEquipment">Perlengkapan / Dress Code Wajib</label>
                        <input type="text" id="inputEquipment" class="form-control" placeholder="Contoh: Pakaian olahraga rapi, botol minum">
                    </div>
                    <div class="form-group">
                        <label for="inputDesc">Deskripsi Rencana Kegiatan</label>
                        <textarea id="inputDesc" class="form-control" placeholder="Jelaskan garis besar agenda latihan atau acara..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-outline-sm" data-close-modal="modalAddSchedule">Batal</button>
                    <button type="submit" class="btn-primary"><i class="bi bi-check-circle"></i> Simpan Jadwal</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Toast Notification Container -->
    <div class="toast-container" id="toastContainer" aria-live="polite"></div>

    <nav class="mobile-bottom-nav" aria-label="Navigasi cepat mobile">
        <a class="mbn-link" href="home.php"><i class="bi bi-house-door-fill"></i><span>Home</span></a>
        <a class="mbn-link" href="explore_club.php"><i class="bi bi-grid"></i><span>Explore</span></a>
        <a class="mbn-link active" href="jadwal.php"><i class="bi bi-calendar3"></i><span>Jadwal</span></a>
        <a class="mbn-link" href="absen.php"><i class="bi bi-clipboard2-check"></i><span>Absen</span></a>
        <a class="mbn-link" href="profile.php"><i class="bi bi-person"></i><span>Profile</span></a>
    </nav>

    <!-- Script Application Logic -->
    <script>
        (function () {
            'use strict';

            // Initial Data injected from PHP
            const defaultSchedules = <?= json_encode($initial_schedules, JSON_UNESCAPED_UNICODE) ?>;
            const STORAGE_KEY = 'scconnect_schedules_data';

            // Selalu sinkron dengan jadwal resmi dari database
            function loadSchedules() {
                return Array.isArray(defaultSchedules) ? defaultSchedules : [];
            }

            function saveSchedules(data) {
                try {
                    localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
                } catch (e) {
                    console.error('Error saving schedules:', e);
                }
            }

            let schedules = loadSchedules();

            // UI State
            let activeCategory = 'all';
            let activeClub = '';
            let activeTimeFilter = 'all';
            let searchQuery = '';
            let selectedDateFilter = null; // 'YYYY-MM-DD'
            let currentView = 'list'; // 'list' or 'cal'

            const TODAY_STR = <?= json_encode(date('Y-m-d')) ?>;
            let calYear = <?= (int)date('Y') ?>;
            let calMonth = <?= (int)date('n') - 1 ?>; // 0-indexed current month

            // Jika belum ada jadwal di bulan sekarang tapi ada di bulan lain, arahkan ke bulan jadwal terdekat
            if (schedules.length > 0) {
                const curPrefix = `${calYear}-${String(calMonth + 1).padStart(2, '0')}`;
                const hasThisMonth = schedules.some(s => (s.date || '').startsWith(curPrefix));
                if (!hasThisMonth) {
                    const targetEv = schedules.find(s => s.date >= TODAY_STR) || schedules[0];
                    if (targetEv && targetEv.date) {
                        const [yStr, mStr] = targetEv.date.split('-');
                        calYear = parseInt(yStr, 10) || calYear;
                        calMonth = (parseInt(mStr, 10) || 1) - 1;
                    }
                }
            }

            // DOM Elements
            const $ = id => document.getElementById(id);
            const container = $('scheduleCardContainer');
            const emptyState = $('emptyScheduleState');
            const toastContainer = $('toastContainer');

            // Show Toast Notification
            function showToast(message, icon = 'bi-check-circle-fill') {
                const toast = document.createElement('div');
                toast.className = 'toast';
                toast.innerHTML = `<i class="bi ${icon}"></i><span>${message}</span>`;
                toastContainer.appendChild(toast);
                setTimeout(() => {
                    toast.style.opacity = '0';
                    toast.style.transform = 'translateY(10px)';
                    toast.style.transition = 'all .3s';
                    setTimeout(() => toast.remove(), 300);
                }, 3200);
            }

            // Generate Google Calendar Link
            function getGoogleCalendarUrl(item) {
                const title = encodeURIComponent(item.title);
                const desc = encodeURIComponent(`${item.description}\n\nLokasi: ${item.location}\nPenyelenggara: ${item.club}\nPerlengkapan: ${item.equipment || '-'}`);
                const loc = encodeURIComponent(item.location);
                
                // Format YYYYMMDDTHHMMSS
                const dateClean = item.date.replace(/-/g, '');
                let startT = '080000';
                let endT = '100000';
                if (item.time_start) {
                    startT = item.time_start.replace(':', '') + '00';
                }
                if (item.time_end) {
                    endT = item.time_end.replace(':', '') + '00';
                }
                const dates = `${dateClean}T${startT}/${dateClean}T${endT}`;
                return `https://calendar.google.com/calendar/render?action=TEMPLATE&text=${title}&dates=${dates}&details=${desc}&location=${loc}`;
            }

            // Generate & Download .ICS File
            function downloadIcsFile(item) {
                const startClean = item.date.replace(/-/g, '') + 'T' + (item.time_start ? item.time_start.replace(':', '') + '00' : '080000');
                const endClean = item.date.replace(/-/g, '') + 'T' + (item.time_end ? item.time_end.replace(':', '') + '00' : '100000');
                
                const icsContent = [
                    'BEGIN:VCALENDAR',
                    'VERSION:2.0',
                    'PRODID:-//SCconnect Campus Club//Jadwal Kegiatan//ID',
                    'CALSCALE:GREGORIAN',
                    'BEGIN:VEVENT',
                    `UID:event-${item.id}-${Date.now()}@scconnect.campus`,
                    `DTSTAMP:${new Date().toISOString().replace(/[-:]/g, '').split('.')[0]}Z`,
                    `DTSTART:${startClean}`,
                    `DTEND:${endClean}`,
                    `SUMMARY:${item.title}`,
                    `DESCRIPTION:${item.description.replace(/\n/g, '\\n')} - Club: ${item.club}`,
                    `LOCATION:${item.location}`,
                    'STATUS:CONFIRMED',
                    'END:VEVENT',
                    'END:VCALENDAR'
                ].join('\r\n');

                const blob = new Blob([icsContent], { type: 'text/calendar;charset=utf-8' });
                const link = document.createElement('a');
                link.href = window.URL.createObjectURL(blob);
                link.setAttribute('download', `jadwal-${item.club.toLowerCase().replace(/\s+/g, '-')}-${item.date}.ics`);
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                showToast(`File kalender .ics untuk "${item.title}" berhasil diunduh!`, 'bi-calendar-check');
            }

            // Filter logic
            function getFilteredSchedules() {
                const q = searchQuery.toLowerCase().trim();

                return schedules.filter(item => {
                    // Category Tab
                    if (activeCategory === 'my_club' && !item.is_my_club) return false;
                    if (activeCategory !== 'all' && activeCategory !== 'my_club' && item.cat_key !== activeCategory) return false;

                    // Club Filter
                    if (activeClub && item.club !== activeClub) return false;

                    // Specific Date Filter (from mini calendar)
                    if (selectedDateFilter && item.date !== selectedDateFilter) return false;

                    // Time filter
                    if (activeTimeFilter === 'upcoming' && item.status === 'completed') return false;
                    if (activeTimeFilter === 'completed' && item.status !== 'completed') return false;
                    if (activeTimeFilter === 'today' && item.date !== TODAY_STR) return false;
                    if (activeTimeFilter === 'this_week') {
                        const tObj = new Date(TODAY_STR + 'T00:00:00');
                        const iObj = new Date(item.date + 'T00:00:00');
                        const diffDays = Math.floor((iObj - tObj) / 86400000);
                        if (diffDays < 0 || diffDays > 7) return false;
                    }

                    // Search Query
                    if (q) {
                        const hay = `${item.title} ${item.club} ${item.location} ${item.category} ${item.speaker || ''}`.toLowerCase();
                        if (!hay.includes(q)) return false;
                    }

                    return true;
                });
            }

            // Render Schedule Cards
            function renderScheduleCards() {
                const list = getFilteredSchedules();
                container.innerHTML = '';

                if (list.length === 0) {
                    emptyState.style.display = 'block';
                    return;
                }
                emptyState.style.display = 'none';

                list.forEach(item => {
                    const card = document.createElement('article');
                    card.className = 'schedule-card';
                    card.dataset.id = item.id;

                    const dateParts = item.date.split('-'); // [2026, 11, 04]
                    const dayNum = dateParts[2] || '01';
                    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
                    const monthText = months[parseInt(dateParts[1], 10) - 1] || 'Nov';

                    const rsvpClass = item.rsvp ? `selected-${item.rsvp}` : '';

                    card.innerHTML = `
                        <div class="date-badge">
                            <span class="day-name">${item.day_name || 'HARI'}</span>
                            <span class="day-num">${dayNum}</span>
                            <span class="month-year">${monthText} ${dateParts[0]}</span>
                        </div>
                        <div class="card-main">
                            <div class="card-tags">
                                <span class="tag tag-club"><i class="bi ${item.icon || 'bi-people'}"></i> ${item.club}</span>
                                <span class="tag tag-cat">${item.category}</span>
                                ${item.is_my_club ? '<span class="tag tag-myclub"><i class="bi bi-star-fill"></i> Club Saya</span>' : ''}
                                <span class="tag tag-status ${item.status === 'completed' ? 'completed' : 'upcoming'}">
                                    <i class="bi ${item.status === 'completed' ? 'bi-check-circle' : 'bi-clock'}"></i>
                                    ${item.status === 'completed' ? 'Selesai' : 'Akan Datang'}
                                </span>
                            </div>
                            <h2 class="schedule-title" data-action="open-detail" data-id="${item.id}">${item.title}</h2>
                            <div class="meta-chips">
                                <div class="meta-chip"><i class="bi bi-clock"></i><span>${item.time}</span></div>
                                <div class="meta-chip"><i class="bi bi-geo-alt"></i><span>${item.location}</span></div>
                            </div>
                            <p class="card-desc-snippet">${item.description}</p>
                            <div class="card-footer">
                                <div class="rsvp-group" data-id="${item.id}">
                                    <span class="rsvp-label">RSVP:</span>
                                    <button type="button" class="rsvp-btn ${item.rsvp === 'hadir' ? 'selected-hadir' : ''}" data-rsvp="hadir">
                                        <i class="bi bi-check-lg"></i> Hadir
                                    </button>
                                    <button type="button" class="rsvp-btn ${item.rsvp === 'ragu' ? 'selected-ragu' : ''}" data-rsvp="ragu">
                                        <i class="bi bi-question-lg"></i> Ragu
                                    </button>
                                    <button type="button" class="rsvp-btn ${item.rsvp === 'tidak' ? 'selected-tidak' : ''}" data-rsvp="tidak">
                                        <i class="bi bi-x-lg"></i> Tidak
                                    </button>
                                </div>
                                <div class="card-actions-row">
                                    <div class="popup-anchor">
                                        <button type="button" class="btn-cal-icon" title="Simpan ke Kalender" data-action="toggle-cal-menu">
                                            <i class="bi bi-calendar-plus"></i>
                                        </button>
                                        <div class="cal-dropdown-menu">
                                            <a class="cal-dropdown-item" href="${getGoogleCalendarUrl(item)}" target="_blank" rel="noopener noreferrer">
                                                <i class="bi bi-google"></i> Google Calendar
                                            </a>
                                            <div class="cal-dropdown-item" data-action="download-ics" data-id="${item.id}">
                                                <i class="bi bi-download"></i> Unduh File (.ics)
                                            </div>
                                        </div>
                                    </div>
                                    <button type="button" class="btn-outline-sm" data-action="open-detail" data-id="${item.id}">
                                        Lihat Detail <i class="bi bi-arrow-right"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    `;

                    container.appendChild(card);
                });

                updateStats();
                renderMyClubUpcomingWidget();
            }

            // Update Header Stats
            function updateStats() {
                const total = schedules.length;
                const myClubEvents = schedules.filter(s => s.is_my_club).length;
                const rsvpHadirCount = schedules.filter(s => s.rsvp === 'hadir').length;

                $('statTotalEvents').textContent = `${total} Kegiatan`;
                $('statMyClubEvents').textContent = `${myClubEvents} Kegiatan Terdaftar`;
                $('statRsvpHadir').textContent = `${rsvpHadirCount} Agenda Dihadiri`;

                const next = schedules.find(s => s.status !== 'completed');
                if (next) {
                    const monthsShort = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
                    const [, nm, nd] = next.date.split('-');
                    const mLabel = monthsShort[parseInt(nm, 10) - 1] || '';
                    $('statNextEvent').textContent = `${next.day_name}, ${parseInt(nd, 10)} ${mLabel} (${next.club.split(' ')[0]})`;
                } else {
                    $('statNextEvent').textContent = 'Tidak ada jadwal terdekat';
                }
            }

            // Render Widget List: Aktivitas Club Saya
            function renderMyClubUpcomingWidget() {
                const myClubs = schedules.filter(s => s.is_my_club).slice(0, 3);
                const widgetContainer = $('myClubUpcomingList');
                widgetContainer.innerHTML = '';

                if (myClubs.length === 0) {
                    widgetContainer.innerHTML = '<small style="color:var(--muted)">Belum ada kegiatan club terdaftar.</small>';
                    return;
                }

                myClubs.forEach(item => {
                    const row = document.createElement('div');
                    row.className = 'widget-item';
                    row.innerHTML = `
                        <div class="widget-icon"><i class="bi ${item.icon || 'bi-calendar'}"></i></div>
                        <div class="widget-item-text">
                            <strong>${item.title}</strong>
                            <small><i class="bi bi-calendar3"></i> ${item.date_display}</small>
                        </div>
                    `;
                    row.addEventListener('click', () => openDetailModal(item.id));
                    widgetContainer.appendChild(row);
                });
            }

            // Mini Calendar Renderer
            function renderMiniCalendar() {
                const monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
                $('miniCalMonthYear').textContent = `${monthNames[calMonth]} ${calYear}`;

                const grid = $('miniCalGrid');
                grid.innerHTML = '';

                const firstDayIndex = new Date(calYear, calMonth, 1).getDay(); // 0 is Sunday
                const daysInMonth = new Date(calYear, calMonth + 1, 0).getDate();

                // Pad blank cells before 1st day of month
                for (let i = 0; i < firstDayIndex; i++) {
                    const blank = document.createElement('div');
                    blank.className = 'mini-cal-cell empty';
                    grid.appendChild(blank);
                }

                // Days of month
                for (let day = 1; day <= daysInMonth; day++) {
                    const dStr = day < 10 ? '0' + day : '' + day;
                    const mStr = (calMonth + 1) < 10 ? '0' + (calMonth + 1) : '' + (calMonth + 1);
                    const fullDateStr = `${calYear}-${mStr}-${dStr}`;

                    const cell = document.createElement('button');
                    cell.type = 'button';
                    cell.className = 'mini-cal-cell';
                    cell.textContent = day;

                    // Check if has event
                    const hasEvent = schedules.some(s => s.date === fullDateStr);
                    if (hasEvent) {
                        cell.classList.add('has-event');
                    }

                    // Check if today
                    if (fullDateStr === TODAY_STR) {
                        cell.classList.add('today');
                    }

                    // Check if currently filtered date
                    if (selectedDateFilter === fullDateStr) {
                        cell.classList.add('active-date');
                    }

                    cell.addEventListener('click', () => {
                        if (selectedDateFilter === fullDateStr) {
                            // Toggle off
                            selectedDateFilter = null;
                            $('btnClearDateFilter').classList.remove('show');
                        } else {
                            selectedDateFilter = fullDateStr;
                            // Reset time filter agar tanggal yang diklik langsung tampil meskipun bukan hari ini
                            if (activeTimeFilter !== 'all') {
                                activeTimeFilter = 'all';
                                $('timeFilterSelect').value = 'all';
                            }
                            $('btnClearDateFilter').classList.add('show');
                            showToast(`Memfilter kegiatan pada tanggal ${day} ${monthNames[calMonth]} ${calYear}`, 'bi-funnel');
                        }
                        renderMiniCalendar();
                        renderScheduleCards();
                    });

                    grid.appendChild(cell);
                }
            }

            // Full Calendar View Renderer
            function renderFullCalendar() {
                const monthNames = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
                $('calendarViewTitle').textContent = `Kalender ${monthNames[calMonth]} ${calYear}`;

                const cellsContainer = $('fullCalendarCells');
                cellsContainer.innerHTML = '';

                const firstDayIndex = new Date(calYear, calMonth, 1).getDay();
                const daysInMonth = new Date(calYear, calMonth + 1, 0).getDate();

                for (let i = 0; i < firstDayIndex; i++) {
                    const emptyCell = document.createElement('div');
                    emptyCell.className = 'month-cell different-month';
                    cellsContainer.appendChild(emptyCell);
                }

                for (let day = 1; day <= daysInMonth; day++) {
                    const dStr = day < 10 ? '0' + day : '' + day;
                    const mStr = (calMonth + 1) < 10 ? '0' + (calMonth + 1) : '' + (calMonth + 1);
                    const fullDateStr = `${calYear}-${mStr}-${dStr}`;

                    const cell = document.createElement('div');
                    cell.className = 'month-cell';
                    if (fullDateStr === TODAY_STR) cell.classList.add('is-today');

                    const numSpan = document.createElement('span');
                    numSpan.className = 'cell-num';
                    numSpan.textContent = day;
                    cell.appendChild(numSpan);

                    // Add events
                    const dayEvents = schedules.filter(s => s.date === fullDateStr);
                    dayEvents.forEach(ev => {
                        const evPill = document.createElement('div');
                        evPill.className = 'cell-event';
                        evPill.title = `${ev.club}: ${ev.title} (${ev.time})`;
                        evPill.textContent = `${ev.club}: ${ev.title}`;
                        evPill.addEventListener('click', e => {
                            e.stopPropagation();
                            openDetailModal(ev.id);
                        });
                        cell.appendChild(evPill);
                    });

                    cell.addEventListener('click', () => {
                        if (dayEvents.length === 1) {
                            openDetailModal(dayEvents[0].id);
                        } else if (dayEvents.length > 1) {
                            selectedDateFilter = fullDateStr;
                            activeTimeFilter = 'all';
                            $('timeFilterSelect').value = 'all';
                            $('btnClearDateFilter').classList.add('show');
                            $('viewListBtn').click();
                            renderMiniCalendar();
                            renderScheduleCards();
                        }
                    });

                    cellsContainer.appendChild(cell);
                }
            }

            // Open Detail Modal
            function openDetailModal(id) {
                const item = schedules.find(s => s.id === parseInt(id, 10));
                if (!item) return;

                const body = $('modalDetailBody');
                const footer = $('modalDetailFooter');

                body.innerHTML = `
                    <div class="detail-banner">
                        <div class="card-tags">
                            <span class="tag tag-club"><i class="bi ${item.icon || 'bi-people'}"></i> ${item.club}</span>
                            <span class="tag tag-cat">${item.category}</span>
                            ${item.is_my_club ? '<span class="tag tag-myclub"><i class="bi bi-star-fill"></i> Club Saya</span>' : ''}
                        </div>
                        <h4>${item.title}</h4>
                        <small style="color:var(--muted)"><i class="bi bi-calendar3"></i> ${item.date_display} · ${item.time}</small>
                    </div>

                    <div class="detail-grid">
                        <div class="detail-info-item">
                            <small>TEMPAT / LOKASI</small>
                            <span><i class="bi bi-geo-alt-fill"></i> ${item.location}</span>
                        </div>
                        <div class="detail-info-item">
                            <small>PENANGGUNG JAWAB / PELATIH</small>
                            <span><i class="bi bi-person-badge"></i> ${item.speaker || '-'}</span>
                        </div>
                        <div class="detail-info-item">
                            <small>NOMOR KONTAK / CP</small>
                            <span>
                                <i class="bi bi-whatsapp"></i> 
                                ${item.contact ? `<a href="https://wa.me/${item.contact.replace(/\D/g, '')}" target="_blank" style="color:var(--primary);text-decoration:underline;">${item.contact}</a>` : '-'}
                            </span>
                        </div>
                        <div class="detail-info-item">
                            <small>STATUS KEGIATAN</small>
                            <span><i class="bi bi-info-circle"></i> ${item.status === 'completed' ? 'Sudah Terlaksana' : 'Akan Datang'}</span>
                        </div>
                    </div>

                    <div class="detail-full-desc">
                        <h5>Deskripsi & Agenda:</h5>
                        <p>${item.description}</p>
                    </div>

                    <div class="detail-full-desc" style="background:#fef6f7;border:1px solid #fee2e6;padding:12px;border-radius:10px;">
                        <h5 style="color:var(--primary)"><i class="bi bi-backpack"></i> Perlengkapan & Tata Tertib:</h5>
                        <p style="margin:0;font-size:12px;">${item.equipment || 'Membawa kartu tanda mahasiswa & pakaian olahraga rapi.'}</p>
                    </div>

                    <div>
                        <span style="font-size:12px;font-weight:700;display:block;margin-bottom:8px;">Konfirmasi Kehadiran Anda (RSVP):</span>
                        <div class="rsvp-group" style="gap:10px;">
                            <button type="button" class="rsvp-btn modal-rsvp-btn ${item.rsvp === 'hadir' ? 'selected-hadir' : ''}" data-rsvp-val="hadir" data-id="${item.id}">
                                <i class="bi bi-check-lg"></i> Saya Akan Hadir
                            </button>
                            <button type="button" class="rsvp-btn modal-rsvp-btn ${item.rsvp === 'ragu' ? 'selected-ragu' : ''}" data-rsvp-val="ragu" data-id="${item.id}">
                                <i class="bi bi-question-lg"></i> Ragu-ragu
                            </button>
                            <button type="button" class="rsvp-btn modal-rsvp-btn ${item.rsvp === 'tidak' ? 'selected-tidak' : ''}" data-rsvp-val="tidak" data-id="${item.id}">
                                <i class="bi bi-x-lg"></i> Berhalangan Hadir
                            </button>
                        </div>
                    </div>
                `;

                footer.innerHTML = `
                    <div style="display:flex;gap:8px;">
                        <a href="${getGoogleCalendarUrl(item)}" target="_blank" class="btn-outline-sm" style="font-size:11px;">
                            <i class="bi bi-google"></i> Buka Kalender Google
                        </a>
                        <button type="button" class="btn-outline-sm" id="btnModalIcs" style="font-size:11px;">
                            <i class="bi bi-download"></i> Unduh .ICS
                        </button>
                    </div>
                    <button type="button" class="btn-primary" data-close-modal="modalDetail">Tutup</button>
                `;

                $('btnModalIcs').addEventListener('click', () => downloadIcsFile(item));

                // Modal RSVP buttons
                body.querySelectorAll('.modal-rsvp-btn').forEach(btn => {
                    btn.addEventListener('click', () => {
                        const val = btn.dataset.rsvpVal;
                        setRsvpStatus(item.id, val);
                        openDetailModal(item.id); // Refresh modal view
                    });
                });

                $('modalDetail').classList.add('open');
            }

            // Set RSVP Status
            function setRsvpStatus(id, rsvpVal) {
                const item = schedules.find(s => s.id === parseInt(id, 10));
                if (!item) return;

                item.rsvp = rsvpVal;
                saveSchedules(schedules);
                renderScheduleCards();

                // Persist RSVP status ke MySQL database via PDO
                fetch('jadwal.php?action=rsvp', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `event_id=${encodeURIComponent(id)}&rsvp=${encodeURIComponent(rsvpVal)}`
                }).catch(console.error);

                const textLabel = rsvpVal === 'hadir' ? 'Hadir' : (rsvpVal === 'ragu' ? 'Ragu-ragu' : 'Berhalangan');
                showToast(`Kehadiran untuk "${item.title}" disetel: ${textLabel}`, 'bi-check2-circle');
            }

            // Event Listeners for Cards container (Delegation)
            container.addEventListener('click', e => {
                // Dropdown calendar toggle
                const calBtn = e.target.closest('[data-action="toggle-cal-menu"]');
                if (calBtn) {
                    e.stopPropagation();
                    const menu = calBtn.nextElementSibling;
                    document.querySelectorAll('.cal-dropdown-menu.show').forEach(m => {
                        if (m !== menu) m.classList.remove('show');
                    });
                    menu.classList.toggle('show');
                    return;
                }

                // Download ICS
                const icsBtn = e.target.closest('[data-action="download-ics"]');
                if (icsBtn) {
                    const id = parseInt(icsBtn.dataset.id, 10);
                    const item = schedules.find(s => s.id === id);
                    if (item) downloadIcsFile(item);
                    return;
                }

                // Open detail
                const detailTrigger = e.target.closest('[data-action="open-detail"]');
                if (detailTrigger) {
                    const id = detailTrigger.dataset.id;
                    openDetailModal(id);
                    return;
                }

                // RSVP buttons on card
                const rsvpBtn = e.target.closest('.rsvp-btn');
                if (rsvpBtn) {
                    const group = rsvpBtn.closest('.rsvp-group');
                    if (group) {
                        const id = group.dataset.id;
                        const rsvpVal = rsvpBtn.dataset.rsvp;
                        setRsvpStatus(id, rsvpVal);
                    }
                    return;
                }
            });

            // Close open popovers when clicking outside
            document.addEventListener('click', e => {
                if (!e.target.closest('.popup-anchor')) {
                    document.querySelectorAll('.cal-dropdown-menu.show').forEach(m => m.classList.remove('show'));
                }
            });

            // Filter Tabs
            document.querySelectorAll('.cat-tab').forEach(tab => {
                tab.addEventListener('click', () => {
                    document.querySelectorAll('.cat-tab').forEach(t => t.classList.remove('active'));
                    tab.classList.add('active');
                    activeCategory = tab.dataset.category;
                    renderScheduleCards();
                });
            });

            // Search inputs
            $('scheduleSearchInput').addEventListener('input', e => {
                searchQuery = e.target.value;
                renderScheduleCards();
            });

            $('topSearchForm').addEventListener('submit', e => {
                e.preventDefault();
                searchQuery = $('topSearch').value;
                $('scheduleSearchInput').value = searchQuery;
                renderScheduleCards();
                $('scheduleListView').scrollIntoView({ behavior: 'smooth', block: 'start' });
            });

            // Club dropdown filter
            $('clubFilterSelect').addEventListener('change', e => {
                activeClub = e.target.value;
                renderScheduleCards();
            });

            // Time dropdown filter
            $('timeFilterSelect').addEventListener('change', e => {
                activeTimeFilter = e.target.value;
                renderScheduleCards();
            });

            // Reset filters button
            $('btnResetFilters').addEventListener('click', () => {
                activeCategory = 'all';
                activeClub = '';
                activeTimeFilter = 'all';
                searchQuery = '';
                selectedDateFilter = null;
                $('scheduleSearchInput').value = '';
                $('topSearch').value = '';
                $('clubFilterSelect').value = '';
                $('timeFilterSelect').value = 'all';
                $('btnClearDateFilter').classList.remove('show');
                document.querySelectorAll('.cat-tab').forEach(t => t.classList.toggle('active', t.dataset.category === 'all'));
                renderMiniCalendar();
                renderScheduleCards();
            });

            // Clear single date filter
            $('btnClearDateFilter').addEventListener('click', () => {
                selectedDateFilter = null;
                $('btnClearDateFilter').classList.remove('show');
                renderMiniCalendar();
                renderScheduleCards();
            });

            // Mini Calendar Prev/Next month
            $('miniCalPrevBtn').addEventListener('click', () => {
                calMonth--;
                if (calMonth < 0) {
                    calMonth = 11;
                    calYear--;
                }
                renderMiniCalendar();
                renderFullCalendar();
            });

            $('miniCalNextBtn').addEventListener('click', () => {
                calMonth++;
                if (calMonth > 11) {
                    calMonth = 0;
                    calYear++;
                }
                renderMiniCalendar();
                renderFullCalendar();
            });

            $('calMonthPrev').addEventListener('click', () => $('miniCalPrevBtn').click());
            $('calMonthNext').addEventListener('click', () => $('miniCalNextBtn').click());

            // View Mode Switching (List vs Calendar)
            $('viewListBtn').addEventListener('click', () => {
                $('viewListBtn').classList.add('active');
                $('viewListBtn').setAttribute('aria-pressed', 'true');
                $('viewCalBtn').classList.remove('active');
                $('viewCalBtn').setAttribute('aria-pressed', 'false');
                $('scheduleListView').style.display = 'grid';
                $('scheduleCalendarView').classList.remove('show');
            });

            $('viewCalBtn').addEventListener('click', () => {
                $('viewCalBtn').classList.add('active');
                $('viewCalBtn').setAttribute('aria-pressed', 'true');
                $('viewListBtn').classList.remove('active');
                $('viewListBtn').setAttribute('aria-pressed', 'false');
                $('scheduleListView').style.display = 'none';
                $('scheduleCalendarView').classList.add('show');
                renderFullCalendar();
            });

            // Add Schedule Modal (hanya aktif jika tombol tersedia untuk admin)
            if ($('btnOpenAddModal') && $('formAddSchedule')) {
            $('btnOpenAddModal').addEventListener('click', () => {
                $('formAddSchedule').reset();
                $('modalAddSchedule')?.classList.add('open');
            });

            $('formAddSchedule').addEventListener('submit', e => {
                e.preventDefault();

                const dayNames = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
                const selectedDateVal = $('inputDate').value;
                const dObj = new Date(selectedDateVal + 'T00:00:00');
                const dayName = dayNames[dObj.getDay()] || 'Hari';

                const catMap = {
                    'latihan': 'Latihan Rutin',
                    'workshop': 'Workshop & Seminar',
                    'kompetisi': 'Kompetisi & Lomba',
                    'rapat': 'Rapat Pengurus'
                };

                const catKey = $('inputCategory').value;
                const catLabel = catMap[catKey] || 'Kegiatan';

                const newEvent = {
                    id: Date.now(),
                    title: $('inputTitle').value.trim(),
                    club: $('inputClub').value,
                    category: catLabel,
                    cat_key: catKey,
                    club_category: 'Kampus',
                    icon: 'bi-calendar-check',
                    date: selectedDateVal,
                    day_name: dayName,
                    date_display: `${dayName}, ${dObj.getDate()} ${['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'][dObj.getMonth()] || ''} ${dObj.getFullYear()}`,
                    time: $('inputTime').value.trim(),
                    time_start: $('inputTime').value.split('-')[0].trim().replace('.', ':'),
                    time_end: $('inputTime').value.split('-')[1] ? $('inputTime').value.split('-')[1].replace('WIB', '').trim().replace('.', ':') : '20:00',
                    location: $('inputLocation').value.trim(),
                    speaker: $('inputSpeaker').value.trim() || 'Pengurus Club',
                    contact: $('inputContact').value.trim() || '-',
                    equipment: $('inputEquipment').value.trim() || 'Pakaian rapi & kartu mahasiswa.',
                    description: $('inputDesc').value.trim() || 'Kegiatan rutin mahasiswa SCconnect.',
                    is_my_club: false,
                    status: 'upcoming',
                    status_label: 'Akan Datang',
                    rsvp: 'hadir'
                };

                schedules.unshift(newEvent);
                saveSchedules(schedules);
                renderScheduleCards();
                renderMiniCalendar();
                renderFullCalendar();

                // Simpan jadwal ke MySQL database via PDO
                fetch('jadwal.php?action=add_schedule', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({
                        title: newEvent.title,
                        club: newEvent.club,
                        category: catKey,
                        date: selectedDateVal,
                        time: newEvent.time,
                        location: newEvent.location,
                        speaker: newEvent.speaker,
                        contact: newEvent.contact,
                        equipment: newEvent.equipment,
                        description: newEvent.description
                    })
                }).then(r => r.json()).then(res => {
                    if (res && res.id) newEvent.id = res.id;
                }).catch(console.error);

                $('modalAddSchedule')?.classList.remove('open');
                showToast(`Jadwal "${newEvent.title}" berhasil ditambahkan!`, 'bi-check-circle-fill');
            });
            }

            // Modal Close Triggers
            document.querySelectorAll('[data-close-modal]').forEach(btn => {
                btn.addEventListener('click', () => {
                    const targetModal = $(btn.dataset.closeModal);
                    if (targetModal) targetModal.classList.remove('open');
                });
            });

            // Close modals when clicking backdrop
            document.querySelectorAll('.modal-backdrop').forEach(modal => {
                modal.addEventListener('click', e => {
                    if (e.target === modal) modal.classList.remove('open');
                });
            });

            // Escape key closes modals and popups
            document.addEventListener('keydown', e => {
                if (e.key === 'Escape') {
                    document.querySelectorAll('.modal-backdrop.open').forEach(m => m.classList.remove('open'));
                    closePopups();
                    closeSidebar();
                }
            });

            // Navigation Popups & Sidebar Controls
            const sidebar = $('sidebar'), menuToggle = $('menuToggle'), backdrop = $('sidebarBackdrop');
            function closeSidebar() {
                sidebar.classList.remove('open');
                backdrop.classList.remove('open');
                menuToggle.setAttribute('aria-expanded', 'false');
            }

            menuToggle.addEventListener('click', () => {
                const open = !sidebar.classList.contains('open');
                sidebar.classList.toggle('open', open);
                backdrop.classList.toggle('open', open);
                menuToggle.setAttribute('aria-expanded', String(open));
            });

            backdrop.addEventListener('click', closeSidebar);
            sidebar.querySelectorAll('a').forEach(a => a.addEventListener('click', closeSidebar));

            const popups = [
                ['notificationButton', 'notificationPopover'],
                ['profileButton', 'profilePopover'],
                ['moreButton', 'morePopover']
            ];

            function closePopups() {
                popups.forEach(([b, p]) => {
                    $(p).classList.remove('open');
                    $(b).setAttribute('aria-expanded', 'false');
                });
            }

            popups.forEach(([b, p]) => {
                $(b).addEventListener('click', e => {
                    e.stopPropagation();
                    const wasOpen = $(p).classList.contains('open');
                    closePopups();
                    if (!wasOpen) {
                        $(p).classList.add('open');
                        $(b).setAttribute('aria-expanded', 'true');
                    }
                });
            });

            if (localStorage.getItem('scconnect-theme') === 'dark') {
                document.body.classList.add('dark');
            }
            $('themeToggle').addEventListener('click', e => {
                e.preventDefault();
                const isDark = document.body.classList.toggle('dark');
                localStorage.setItem('scconnect-theme', isDark ? 'dark' : 'light');
                closePopups();
            });

            // Initial Render
            renderMiniCalendar();
            renderScheduleCards();
        })();
    </script>
</body>
</html>
