<?php
// common.php - Konfigurasi Umum, Helper Database, dan Template SCconnect

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . '/config/database.php';

// Helper sanitasi output HTML
function h($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

// Helper slug dari teks (misal: "Satu Layar" -> "satu-layar")
function slugify($text) {
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = @iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    $text = preg_replace('~[^-\w]+~', '', (string)$text);
    $text = trim((string)$text, '-');
    $text = preg_replace('~-+~', '-', $text);
    $text = strtolower($text);
    return empty($text) ? 'n-a' : $text;
}

// Normalisasi path aset relatif terhadap root project
function asset_rel($path) {
    if (empty($path)) return '';
    $clean = ltrim(str_replace('\\', '/', (string)$path), '/');
    while (str_starts_with($clean, '../')) {
        $clean = substr($clean, 3);
    }
    return is_file(dirname(__DIR__) . '/' . $clean) ? $clean : '';
}

// Cek apakah file gambar ada dan kembalikan URL relatif untuk halaman di folder USER/
function club_image($path) {
    $rel = asset_rel($path);
    return $rel !== '' ? '../' . $rel : '';
}

// URL foto profil user (fallback ke assets/galeri/foto_profil.jpg jika belum punya foto)
function user_avatar_url($path) {
    $url = club_image($path);
    if ($url !== '') return $url;
    return club_image('assets/galeri/foto_profil.jpg');
}

// Cari gambar bendera UKM secara otomatis dari database maupun folder assets/bendera/
function resolve_club_flag($clubRow) {
    $slug = slugify($clubRow['nama_club'] ?? ($clubRow['name'] ?? ''));

    // 1. Cek kolom bendera dari database
    $benderaDb = club_image($clubRow['bendera'] ?? '');
    if ($benderaDb) return $benderaDb;

    // 2. Auto-detect di folder khusus assets/bendera/<slug>.{png,jpg,jpeg,webp,svg}
    $exts = ['png', 'jpg', 'jpeg', 'webp', 'svg'];
    foreach ($exts as $ext) {
        $candidate = "assets/bendera/{$slug}.{$ext}";
        if (club_image($candidate)) return $candidate;
    }

    // 3. Fallback ke gambar club di DB atau folder assets/clubs/
    $gambarDb = club_image($clubRow['gambar'] ?? ($clubRow['image'] ?? ''));
    if ($gambarDb) return $gambarDb;

    foreach ($exts as $ext) {
        $candidate = "assets/clubs/{$slug}.{$ext}";
        if (club_image($candidate)) return $candidate;
    }

    // 4. Fallback ke foto galeri pertama UKM tersebut jika tersedia
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        $candidate = "assets/galeri/{$slug}-1.{$ext}";
        if (club_image($candidate)) return $candidate;
    }

    return '';
}

// Menentukan style visual optimal (cover vs contain + warna latar serasi) agar gambar pas tanpa distorsi atau tepi kosong
function get_club_image_style($imgPath) {
    $base = strtolower(basename((string)$imgPath));

    $emblems = [
        'volly.png'            => ['bg' => '#00255a', 'clip' => 'none', 'pad' => '8px'],
        'basket-club.png'      => ['bg' => '#efe6d7', 'clip' => 'none', 'pad' => '6px'],
        'seni-desain.png'      => ['bg' => '#f9f0df', 'clip' => 'none', 'pad' => '6px'],
        'mahupala.png'         => ['bg' => '#ffc15e', 'clip' => 'none', 'pad' => '6px'],
        'game-developer.png'   => ['bg' => '#101d3f', 'clip' => 'inset(2.5% round 10px)', 'pad' => '6px'],
        'english-club.png'     => ['bg' => '#0173b1', 'clip' => 'inset(2% round 10px)', 'pad' => '6px'],
        'iot-networking.jpg'   => ['bg' => '#00255a', 'clip' => 'inset(4% round 12px)', 'pad' => '6px'],
        'shorinji-kempo.jpeg'  => ['bg' => '#e3e2e2', 'clip' => 'inset(1% round 10px)', 'pad' => '6px'],
        'modern-dance.svg'     => ['bg' => '#8f0b27', 'clip' => 'none', 'pad' => '0px', 'fit' => 'cover', 'pos' => 'center center'],
        'programing.svg'       => ['bg' => '#0f172a', 'clip' => 'none', 'pad' => '0px', 'fit' => 'cover', 'pos' => 'center center'],
    ];

    if (isset($emblems[$base])) {
        $e = $emblems[$base];
        return [
            'is_emblem' => ($e['fit'] ?? 'contain') === 'contain',
            'fit'       => $e['fit'] ?? 'contain',
            'pos'       => $e['pos'] ?? 'center center',
            'bg'        => $e['bg'],
            'clip'      => $e['clip'],
            'pad'       => $e['pad'],
        ];
    }

    // Foto aktivitas / banner fotografi -> cover penuh tanpa ruang kosong
    return [
        'is_emblem' => false,
        'fit'       => 'cover',
        'pos'       => 'center 35%',
        'bg'        => '#f3f3f6',
        'clip'      => 'none',
        'pad'       => '0px',
    ];
}

// Gradasi rapi untuk UKM yang belum memiliki file gambar
function get_club_fallback_theme($category = '') {
    $cat = strtolower((string)$category);
    if (str_contains($cat, 'seni'))      return 'linear-gradient(135deg, #fdf2f4 0%, #f8dce2 100%)';
    if (str_contains($cat, 'teknologi')) return 'linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%)';
    if (str_contains($cat, 'olahraga'))  return 'linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%)';
    if (str_contains($cat, 'esport'))    return 'linear-gradient(135deg, #f5f3ff 0%, #ede9fe 100%)';
    if (str_contains($cat, 'sosial'))    return 'linear-gradient(135deg, #f0fdfa 0%, #ccfbf1 100%)';
    return 'linear-gradient(135deg, #f5f5f7 0%, #e7e7ee 100%)';
}

// Cari logo UKM dari database atau folder assets/clubs/ atau fallback ke bendera
function resolve_club_logo($clubRow) {
    $slug = slugify($clubRow['nama_club'] ?? ($clubRow['name'] ?? ''));

    $logoDb = club_image($clubRow['logo'] ?? '');
    if ($logoDb) return $logoDb;

    $exts = ['png', 'jpg', 'jpeg', 'webp', 'svg'];
    foreach ($exts as $ext) {
        $candidate = "assets/clubs/{$slug}-logo.{$ext}";
        if (club_image($candidate)) return $candidate;
    }

    return resolve_club_flag($clubRow);
}

// Helper ikon kategori / club
function get_club_icon($name, $category = '') {
    $nameLower = strtolower($name . ' ' . $category);
    if (str_contains($nameLower, 'layar') || str_contains($nameLower, 'foto') || str_contains($nameLower, 'film')) {
        return 'bi-camera-fill';
    }
    if (str_contains($nameLower, 'kempo') || str_contains($nameLower, 'bela diri')) {
        return 'bi-shield-fill';
    }
    if (str_contains($nameLower, 'volly') || str_contains($nameLower, 'voli')) {
        return 'bi-trophy-fill';
    }
    if (str_contains($nameLower, 'esport') || str_contains($nameLower, 'game')) {
        return 'bi-controller';
    }
    if (str_contains($nameLower, 'iot') || str_contains($nameLower, 'network') || str_contains($nameLower, 'program')) {
        return 'bi-cpu-fill';
    }
    if (str_contains($nameLower, 'english') || str_contains($nameLower, 'bahasa') || str_contains($nameLower, 'sosial')) {
        return 'bi-translate';
    }
    if (str_contains($nameLower, 'dance') || str_contains($nameLower, 'tari')) {
        return 'bi-music-note-beamed';
    }
    if (str_contains($nameLower, 'desain') || str_contains($nameLower, 'lukis') || str_contains($nameLower, 'seni')) {
        return 'bi-palette-fill';
    }
    if (str_contains($nameLower, 'alam') || str_contains($nameLower, 'pala') || str_contains($nameLower, 'hutan')) {
        return 'bi-tree-fill';
    }
    if (str_contains($nameLower, 'basket')) {
        return 'bi-dribbble';
    }
    return 'bi-people-fill';
}

// Pastikan mahasiswa sudah login sebelum mengakses portal USER
function require_user_auth($isApi = false) {
    if (empty($_SESSION['user_id'])) {
        $acceptJson = strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
        $isXhr = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
        if ($isApi || $isXhr || $acceptJson) {
            if (!headers_sent()) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['success' => false, 'error' => 'Sesi login berakhir. Silakan masuk kembali.']);
            exit;
        }
        if (!headers_sent()) {
            header('Location: index.php?auth=required');
        }
        exit;
    }
}

// Ambil data user yang sedang login dari database (wajib terautentikasi)
function get_logged_user() {
    global $conn;
    require_user_auth(isset($_GET['action']));

    $user = null;
    try {
        $stmt = $conn->prepare("SELECT * FROM users WHERE id_user = ? LIMIT 1");
        $stmt->execute([(int)$_SESSION['user_id']]);
        $user = $stmt->fetch();
    } catch (Exception $e) {
        $user = null;
    }

    if (!$user) {
        unset($_SESSION['user_id'], $_SESSION['user_nama'], $_SESSION['user_email'], $_SESSION['user_nim'], $_SESSION['user_role'], $_SESSION['user_profile']);
        require_user_auth(isset($_GET['action']));
    }

    return [
        'id_user' => (int)$user['id_user'],
        'nama' => $_SESSION['user_profile']['nama'] ?? $user['nama'],
        'email' => $_SESSION['user_profile']['email'] ?? $user['email'],
        'nim' => $_SESSION['user_profile']['nim'] ?? ($user['nim'] ?? '-'),
        'no_hp' => $_SESSION['user_profile']['phone'] ?? ($user['no_hp'] ?? '-'),
        'foto' => !empty($user['foto']) ? $user['foto'] : 'assets/galeri/foto_profil.jpg',
        'role' => 'Mahasiswa',
        'prodi' => $_SESSION['user_profile']['prodi'] ?? ($user['prodi'] ?: 'Teknik informatika'),
        'fakultas' => $_SESSION['user_profile']['fakultas'] ?? ($user['fakultas'] ?: 'Fakultas Teknologi Informasi'),
        'universitas' => 'Horizon University',
        'angkatan' => '2026',
        'bio' => $_SESSION['user_profile']['bio'] ?? ($user['bio'] ?: 'Mahasiswa yang tertarik dengan teknologi, olahraga, dan pengembangan diri, selalu terbuka untuk mencoba hal baru dan bertemu dengan teman teman baru.'),
    ];
}

// Ambil jumlah notifikasi belum dibaca dari database
function get_unread_notif_count($userId = null) {
    global $conn;
    try {
        if (!$userId) {
            $user = get_logged_user();
            $userId = $user['id_user'] ?? 1;
        }
        $stmt = $conn->prepare("SELECT COUNT(*) FROM notifications WHERE id_user = ? AND status = 'Unread'");
        $stmt->execute([$userId]);
        return (int)$stmt->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}

// Ambil daftar id_club yang disimpan (bookmark) oleh user
function get_saved_club_ids($userId = null) {
    global $conn;
    try {
        if (!$userId) {
            $user = get_logged_user();
            $userId = $user['id_user'] ?? 1;
        }
        $stmt = $conn->prepare("SELECT id_club FROM saved_clubs WHERE id_user = ?");
        $stmt->execute([$userId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (Exception $e) {
        return [];
    }
}

// Ambil semua kategori dari database (Lainnya di akhir)
function get_categories() {
    global $conn;
    try {
        $stmt = $conn->query("
            SELECT * FROM categories
            ORDER BY CASE WHEN LOWER(nama_category) = 'lainnya' THEN 1 ELSE 0 END ASC, id_category ASC
        ");
        return $stmt->fetchAll();
    } catch (Exception $e) {
        return [];
    }
}

// Ambil data club berdasarkan ID atau slug nama
function get_club_by_id_or_slug($idOrSlug) {
    global $conn;
    try {
        if (is_numeric($idOrSlug)) {
            $stmt = $conn->prepare("
                SELECT c.*, cat.nama_category as category,
                       COALESCE(NULLIF(c.ketua_club, ''), adm.nama_admin, 'Pengurus Club') as leader_name,
                       (SELECT COUNT(*) FROM club_members WHERE id_club = c.id_club AND status = 'Approved') as members_count
                FROM clubs c
                LEFT JOIN categories cat ON c.id_category = cat.id_category
                LEFT JOIN admins adm ON c.id_admin = adm.id_admin
                WHERE c.id_club = ? LIMIT 1
            ");
            $stmt->execute([(int)$idOrSlug]);
            $club = $stmt->fetch();
            if ($club) return format_club_data($club);
        }

        $searchSlug = slugify($idOrSlug);
        $stmt = $conn->query("
            SELECT c.*, cat.nama_category as category,
                   COALESCE(NULLIF(c.ketua_club, ''), adm.nama_admin, 'Pengurus Club') as leader_name,
                   (SELECT COUNT(*) FROM club_members WHERE id_club = c.id_club AND status = 'Approved') as members_count
            FROM clubs c
            LEFT JOIN categories cat ON c.id_category = cat.id_category
            LEFT JOIN admins adm ON c.id_admin = adm.id_admin
        ");
        $all = $stmt->fetchAll();
        foreach ($all as $c) {
            if (slugify($c['nama_club']) === $searchSlug) {
                return format_club_data($c);
            }
        }

        if (!empty($all)) {
            return format_club_data($all[0]);
        }
    } catch (Exception $e) {
        // Fallback aman
    }
    return null;
}

// Alias get_club untuk kompatibilitas kode lama
function get_club($idOrSlug = 'satu-layar') {
    $club = get_club_by_id_or_slug($idOrSlug);
    if (!$club) {
        $club = [
            'id_club' => 1,
            'slug' => 'satu-layar',
            'name' => 'Satu Layar',
            'category' => 'Seni',
            'members' => '78 anggota',
            'count' => '78',
            'description' => 'Komunitas perfilman dan fotografi kampus.',
            'days' => 'Senin & Kamis',
            'time' => '16:00 - 18:00',
            'location' => 'Studio Multimedia',
            'leader' => 'Rafi Pratama',
            'founded' => '2021',
            'icon' => 'bi-camera-fill',
            'tags' => ['Film', 'Fotografi'],
            'image' => 'assets/clubs/satu-layar.jpg',
            'flag' => '',
            'logo' => ''
        ];
    }
    return [$club['slug'], $club];
}

// Ambil notifikasi pengguna dari tabel notifications
function get_notifications($userId = null) {
    global $conn;
    try {
        if (!$userId) {
            $user = get_logged_user();
            $userId = $user['id_user'] ?? 1;
        }
        $stmt = $conn->prepare("SELECT * FROM notifications WHERE id_user = ? ORDER BY created_at DESC, id_notification DESC");
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll();

        $bulanEng = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        $bulanIndo = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        $results = [];
        foreach ($rows as $r) {
            $title = $r['judul'];
            $msg = $r['pesan'];
            $tLower = strtolower($title);
            $mLower = strtolower($msg);

            $cat = 'sistem';
            $icon = 'bi-bell-fill';
            $color = 'red';
            $link = 'notifikasi.php';

            if (str_contains($tLower, 'absen') || str_contains($mLower, 'absensi') || str_contains($mLower, 'kode ')) {
                $cat = 'jadwal';
                $icon = 'bi-clipboard2-check-fill';
                $color = 'red';
                $link = 'absen.php';
            } elseif (str_contains($tLower, 'daftar') || str_contains($mLower, 'daftar') || str_contains($mLower, 'anggota') || str_contains($tLower, 'diterima')) {
                $cat = 'pendaftaran';
                $icon = 'bi-check-circle-fill';
                $color = 'green';
                $link = 'club_saya.php';
            } elseif (str_contains($tLower, 'jadwal') || str_contains($mLower, 'jadwal') || str_contains($tLower, 'latihan') || str_contains($mLower, 'latihan') || str_contains($tLower, 'kehadiran')) {
                $cat = 'jadwal';
                $icon = 'bi-calendar3';
                $color = 'red';
                $link = 'jadwal.php';
            } elseif (str_contains($tLower, 'foto') || str_contains($mLower, 'foto') || str_contains($tLower, 'kegiatan') || str_contains($mLower, 'kegiatan') || str_contains($tLower, 'workshop')) {
                $cat = 'kegiatan';
                $icon = 'bi-camera-fill';
                $color = 'red';
                $link = 'jadwal.php';
            } elseif (str_contains($tLower, 'selamat') || str_contains($mLower, 'scconnect')) {
                $cat = 'sistem';
                $icon = 'bi-bell-fill';
                $color = 'red';
                $link = 'explore_club.php';
            }

            $dateStr = !empty($r['created_at']) ? date('j, F Y', strtotime($r['created_at'])) : 'Baru saja';
            $dateStr = str_replace($bulanEng, $bulanIndo, $dateStr);

            $results[] = [
                'id' => $r['id_notification'],
                'title' => $title,
                'message' => $msg,
                'category' => $cat,
                'icon' => $icon,
                'color' => $color,
                'date' => $dateStr,
                'read' => ($r['status'] === 'Read'),
                'link' => $link
            ];
        }
        return $results;
    } catch (Exception $e) {
        return [];
    }
}

// Ambil profil lengkap pengguna untuk halaman profile.php dan edit_profile.php
function get_user_profile($userId = null) {
    global $conn;
    $user = get_logged_user();
    if ($userId) {
        $stmt = $conn->prepare("SELECT * FROM users WHERE id_user = ? LIMIT 1");
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        if ($row) {
            $user = [
                'id_user' => (int)$row['id_user'],
                'nama' => $row['nama'],
                'email' => $row['email'],
                'nim' => $row['nim'] ?? '1124573873',
                'no_hp' => $row['no_hp'] ?? '+62 857 1277 4555',
                'foto' => !empty($row['foto']) ? $row['foto'] : 'assets/galeri/foto_profil.jpg',
                'role' => 'Mahasiswa',
                'prodi' => $row['prodi'] ?: 'Teknik informatika',
                'fakultas' => $row['fakultas'] ?: 'Fakultas Teknologi Informasi',
                'universitas' => 'Horizon University',
                'angkatan' => '2026',
                'bio' => $row['bio'] ?: 'Mahasiswa yang tertarik dengan teknologi, olahraga, dan pengembangan diri, selalu terbuka untuk mencoba hal baru dan bertemu dengan teman teman baru.',
            ];
        }
    }

    $uid = $user['id_user'] ?? 1;

    $clubCount = 0;
    $eventCount = 0;
    $hadirCount = 0;
    $savedCount = 0;
    try {
        $stmtC = $conn->prepare("SELECT COUNT(*) FROM club_members WHERE id_user = ? AND status IN ('Approved', 'Pending')");
        $stmtC->execute([$uid]);
        $clubCount = (int)$stmtC->fetchColumn();

        $stmtE = $conn->prepare("SELECT COUNT(*) FROM event_registrations WHERE id_user = ? AND status = 'Registered'");
        $stmtE->execute([$uid]);
        $eventCount = (int)$stmtE->fetchColumn();

        $stmtH = $conn->prepare("SELECT COUNT(*) FROM attendance_records WHERE id_user = ? AND status_kehadiran = 'Hadir'");
        $stmtH->execute([$uid]);
        $hadirCount = (int)$stmtH->fetchColumn();

        $stmtS = $conn->prepare("SELECT COUNT(*) FROM saved_clubs WHERE id_user = ?");
        $stmtS->execute([$uid]);
        $savedCount = (int)$stmtS->fetchColumn();
    } catch (Exception $e) {}

    $prodi = $_SESSION['user_profile']['prodi'] ?? $user['prodi'] ?? 'Teknik informatika';
    $fakultas = $_SESSION['user_profile']['fakultas'] ?? $user['fakultas'] ?? 'Fakultas Teknologi Informasi';
    $bio = $_SESSION['user_profile']['bio'] ?? $user['bio'] ?? 'Mahasiswa yang tertarik dengan teknologi, olahraga, dan pengembangan diri, selalu terbuka untuk mencoba hal baru dan bertemu dengan teman teman baru.';

    return [
        'id_user' => $user['id_user'],
        'nama' => $user['nama'],
        'email' => $user['email'],
        'nim' => $user['nim'],
        'phone' => $user['no_hp'],
        'avatar' => $user['foto'],
        'role' => 'Mahasiswa',
        'prodi' => $prodi,
        'fakultas' => $fakultas,
        'universitas' => 'Horizon University',
        'angkatan' => '2026',
        'bio' => $bio,
        'stats' => [
            'clubs' => $clubCount,
            'hadir' => $hadirCount,
            'events' => $eventCount,
            'saved' => $savedCount
        ]
    ];
}

// Format club agar kompatibel dengan template view
function format_club_data($c) {
    $slug = slugify($c['nama_club']);
    $baseCount = (int)($c['jumlah_anggota_base'] ?? 0);
    $approvedCount = (int)($c['members_count'] ?? 0);
    $count = $baseCount + $approvedCount;
    if ($count === 0) $count = 75;

    $flag = resolve_club_flag($c);
    $logo = resolve_club_logo($c);

    $jadwalParts = explode(',', (string)($c['jadwal_rutin'] ?? 'Senin & Kamis, 16:00 - 18:00'), 2);
    $days = trim($jadwalParts[0] ?? 'Senin & Kamis');
    $time = trim($jadwalParts[1] ?? '16:00 - 18:00');

    return [
        'id_club' => (int)$c['id_club'],
        'slug' => $slug,
        'name' => $c['nama_club'],
        'category' => $c['category'] ?? 'Umum',
        'members' => $count . ' anggota',
        'count' => (string)$count,
        'description' => $c['deskripsi'] ?? '',
        'days' => $days !== '' ? $days : 'Senin & Kamis',
        'time' => $time !== '' ? $time : '16:00 - 18:00',
        'location' => $c['lokasi'] ?? 'Kampus SCconnect',
        'leader' => $c['leader_name'] ?? ($c['ketua_club'] ?? 'Pengurus Club'),
        'founded' => '2021',
        'icon' => get_club_icon($c['nama_club'], $c['category'] ?? ''),
        'tags' => ['Latihan Rutin', 'Kompetisi', 'Skill Development', 'Kolaborasi'],
        'image' => $flag !== '' ? $flag : ($c['gambar'] ?? ''),
        'flag' => $flag,
        'logo' => $logo
    ];
}

// Ambil daftar foto aktivitas latihan & turnamen khusus untuk UKM terkait saja (tidak mencampur UKM lain)
function get_club_gallery($club) {
    $slug = $club['slug'] ?? slugify($club['name'] ?? 'club');
    $name = $club['name'] ?? 'Club';

    $slotMeta = [
        'main' => ['tag' => 'Kegiatan Utama', 'title' => 'Kegiatan Utama · ' . $name,      'desc' => 'Dokumentasi utama kegiatan UKM ' . $name . '.'],
        1      => ['tag' => 'Latihan',        'title' => 'Aktivitas Latihan 1 · ' . $name, 'desc' => 'Dokumentasi kegiatan latihan rutin ' . $name . '.'],
        2      => ['tag' => 'Latihan',        'title' => 'Aktivitas Latihan 2 · ' . $name, 'desc' => 'Dokumentasi pembinaan dan praktik bersama ' . $name . '.'],
        3      => ['tag' => 'Turnamen',       'title' => 'Turnamen & Lomba 1 · ' . $name,  'desc' => 'Dokumentasi partisipasi ' . $name . ' dalam ajang turnamen.'],
        4      => ['tag' => 'Turnamen',       'title' => 'Turnamen & Lomba 2 · ' . $name,  'desc' => 'Momen kompetisi dan kejuaraan tim ' . $name . '.'],
        5      => ['tag' => 'Dokumentasi',    'title' => 'Dokumentasi Tim · ' . $name,     'desc' => 'Dokumentasi kebersamaan anggota UKM ' . $name . '.'],
    ];

    $exts = ['jpg', 'jpeg', 'png', 'webp'];
    $findSlot = function($key) use ($slug, $exts) {
        foreach ($exts as $ext) {
            if ($p = club_image("assets/galeri/{$slug}-{$key}.{$ext}")) return $p;
            if ($p = club_image("assets/clubs/{$slug}-{$key}.{$ext}")) return $p;
        }
        return '';
    };

    $mainSrc = $findSlot('main') ?: $findSlot('0');
    $slots = [];
    for ($i = 1; $i <= 5; $i++) {
        $slots[$i] = $findSlot((string)$i);
    }

    // Jika -main belum ada tetapi slot 1 ada, gunakan slot 1 sebagai foto utama & tampilkan slot 2..5 di kanan
    if ($mainSrc === '' && $slots[1] !== '') {
        $mainSrc = $slots[1];
        $rightKeys = [2, 3, 4, 5];
    } else {
        $rightKeys = [1, 2, 3, 4];
    }

    $gallery = [
        'main' => [
            'slot'  => 'main',
            'src'   => $mainSrc,
            'tag'   => $slotMeta['main']['tag'],
            'title' => $slotMeta['main']['title'],
            'desc'  => $slotMeta['main']['desc'],
            'hint'  => "assets/galeri/{$slug}-main.jpg"
        ],
        'items' => []
    ];

    foreach ($rightKeys as $k) {
        $meta = $slotMeta[$k];
        $gallery['items'][] = [
            'slot'  => $k,
            'src'   => $slots[$k],
            'tag'   => $meta['tag'],
            'title' => $meta['title'],
            'desc'  => $meta['desc'],
            'hint'  => "assets/galeri/{$slug}-{$k}.jpg"
        ];
    }

    return $gallery;
}

// Render Topbar & Sidebar untuk konsistensi di seluruh halaman
function render_header($active = 'Explore Club') {
    $user = get_logged_user();
    $unread = get_unread_notif_count($user['id_user']);

    $menus = [
        ['Home', 'bi-house-door-fill', 'home.php'],
        ['Explore Club', 'bi-grid', 'explore_club.php'],
        ['Jadwal', 'bi-calendar3', 'jadwal.php'],
        ['Absen', 'bi-clipboard2-check', 'absen.php'],
        ['Club Saya', 'bi-grid-3x3-gap-fill', 'club_saya.php'],
        ['Profile', 'bi-person', 'profile.php']
    ];

    echo '<header class="topbar">';
    echo '<button class="icon-btn mobile-toggle" id="mobileToggle" type="button" aria-label="Buka navigasi"><i class="bi bi-list"></i></button>';
    echo '<a class="brand" href="home.php" aria-label="SCconnect Beranda"><img src="../assets/logo.jpeg" alt="SCconnect"></a>';
    echo '<form class="header-search" action="explore_club.php" method="GET" role="search">';
    echo '<i class="bi bi-search" aria-hidden="true"></i>';
    echo '<input id="topSearch" name="q" type="search" placeholder="Cari club, Kegiatan, atau kata kunci......" value="' . h($_GET['q'] ?? '') . '" aria-label="Cari club">';
    echo '</form>';

    echo '<div class="header-actions">';
    echo '<div class="popup-anchor">';
    echo '<a class="icon-btn notif-bell" href="notifikasi.php" id="notificationButton" title="Notifikasi" aria-label="Notifikasi">';
    echo '<i class="bi bi-bell-fill"></i>';
    if ($unread > 0) {
        echo '<span class="notif-count">' . $unread . '</span>';
    }
    echo '</a>';
    echo '</div>';

    $avatarSrc = user_avatar_url($user['foto']);
    echo '<a class="user-summary" href="profile.php" title="Lihat Profil">';
    if ($avatarSrc) {
        echo '<span class="avatar"><img src="' . h($avatarSrc) . '" alt="' . h($user['nama']) . '"></span>';
    } else {
        echo '<span class="avatar"><i class="bi bi-person-fill"></i></span>';
    }
    echo '<span class="user-info"><strong>' . h($user['nama']) . '</strong><small>' . h($user['role']) . '</small></span>';
    echo '</a>';

    echo '<div class="popup-anchor">';
    echo '<button class="icon-btn more-btn" id="moreButton" type="button" title="Pengaturan" aria-expanded="false" aria-controls="morePopover"><i class="bi bi-three-dots-vertical"></i></button>';
    echo '<div class="popover" id="morePopover">';
    echo '<h3>Pengaturan</h3>';
    echo '<button type="button" id="themeToggle"><i class="bi bi-moon-stars"></i> Ganti tema terang / gelap</button>';
    echo '<a href="edit_profile.php"><i class="bi bi-person-gear"></i> Edit profil</a>';
    echo '<a href="notifikasi.php"><i class="bi bi-bell"></i> Halaman notifikasi</a>';
    echo '<a href="../ADMIN/login.php"><i class="bi bi-person-badge"></i> Login Admin Ketua</a>';
    echo '<a href="../ADMIN_CSDL/login.php"><i class="bi bi-building-lock"></i> Login Admin CSDL</a>';
    echo '</div>';
    echo '</div>';
    echo '</div>';
    echo '</header>';

    echo '<div class="sidebar-backdrop" id="sidebarBackdrop"></div>';
    echo '<aside class="sidebar" id="sidebar" aria-label="Menu utama"><nav class="side-menu">';
    foreach ($menus as $m) {
        $on = $m[0] === $active ? ' active' : '';
        echo '<a class="side-link' . $on . '" href="' . h($m[2]) . '"><i class="bi ' . h($m[1]) . '"></i><span>' . h($m[0]) . '</span></a>';
    }
    echo '</nav>';
    echo '<div class="side-bottom">';
    echo '<a class="side-link" href="logout.php"><i class="bi bi-box-arrow-right"></i><span>Keluar</span></a>';
    echo '</div></aside>';

    $bottomMenus = [
        ['Home', 'bi-house-door-fill', 'home.php'],
        ['Explore Club', 'bi-grid', 'explore_club.php'],
        ['Jadwal', 'bi-calendar3', 'jadwal.php'],
        ['Absen', 'bi-clipboard2-check', 'absen.php'],
        ['Profile', 'bi-person', 'profile.php']
    ];
    echo '<nav class="mobile-bottom-nav" aria-label="Navigasi cepat mobile">';
    foreach ($bottomMenus as $bm) {
        $on = $bm[0] === $active ? ' active' : '';
        $shortLabel = $bm[0] === 'Explore Club' ? 'Explore' : $bm[0];
        echo '<a class="mbn-link' . $on . '" href="' . h($bm[2]) . '"><i class="bi ' . h($bm[1]) . '"></i><span>' . h($shortLabel) . '</span></a>';
    }
    echo '</nav>';

    echo '<script>(function(){
        const sb=document.getElementById("sidebar"),bd=document.getElementById("sidebarBackdrop"),mt=document.getElementById("mobileToggle");
        function closeSb(){sb?.classList.remove("open");bd?.classList.remove("open");}
        mt?.addEventListener("click",()=>{const o=!sb.classList.contains("open");sb.classList.toggle("open",o);bd?.classList.toggle("open",o);});
        bd?.addEventListener("click",closeSb);
        const mb=document.getElementById("moreButton"),mp=document.getElementById("morePopover");
        mb?.addEventListener("click",e=>{e.stopPropagation();const o=!mp.classList.contains("open");mp.classList.toggle("open",o);mb.setAttribute("aria-expanded",String(o));});
        document.addEventListener("click",e=>{if(!e.target.closest(".popup-anchor")){mp?.classList.remove("open");mb?.setAttribute("aria-expanded","false");}});
        if(localStorage.getItem("scconnect-theme")==="dark")document.body.classList.add("dark");
        document.getElementById("themeToggle")?.addEventListener("click",()=>{const d=document.body.classList.toggle("dark");localStorage.setItem("scconnect-theme",d?"dark":"light");mp?.classList.remove("open");});
    })();</script>';
}
?>
