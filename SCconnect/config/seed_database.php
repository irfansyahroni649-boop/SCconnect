<?php
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/review_helper.php';

function ensure_column(PDO $conn, string $table, string $column, string $definition): void {
    $cols = $conn->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array($column, $cols, true)) {
        $conn->exec("ALTER TABLE `{$table}` ADD COLUMN {$column} {$definition}");
    }
}

try {
    // 0. Pastikan seluruh tabel terbuat dari schema.sql (eksekusi per statement)
    $schemaFile = __DIR__ . '/schema.sql';
    if (is_file($schemaFile)) {
        $sql = file_get_contents($schemaFile);
        $statements = array_filter(array_map('trim', preg_split('/;\s*(?:\r?\n|$)/', $sql)));
        foreach ($statements as $stmtSql) {
            if ($stmtSql !== '' && !str_starts_with($stmtSql, '--')) {
                $conn->exec($stmtSql);
            }
        }
    }

    // Pastikan kolom tambahan tersedia jika tabel sudah ada sebelumnya
    ensure_column($conn, 'admins', 'role_type', "ENUM('csdl', 'ketua') NOT NULL DEFAULT 'ketua' AFTER password");
    ensure_column($conn, 'admins', 'jabatan', "VARCHAR(80) NOT NULL DEFAULT 'Ketua Club' AFTER role_type");
    ensure_column($conn, 'admins', 'id_club', "INT UNSIGNED NULL AFTER jabatan");
    ensure_column($conn, 'admins', 'foto', "VARCHAR(255) NULL DEFAULT 'assets/galeri/foto_profil.jpg' AFTER id_club");

    ensure_column($conn, 'users', 'prodi', "VARCHAR(100) NULL DEFAULT 'Teknik informatika' AFTER no_hp");
    ensure_column($conn, 'users', 'fakultas', "VARCHAR(100) NULL DEFAULT 'Fakultas Teknologi Informasi' AFTER prodi");
    ensure_column($conn, 'users', 'bio', "TEXT NULL AFTER fakultas");

    ensure_column($conn, 'clubs', 'bendera', "VARCHAR(255) NULL AFTER gambar");
    ensure_column($conn, 'clubs', 'jadwal_rutin', "VARCHAR(120) NULL DEFAULT 'Senin & Kamis, 16:00 - 18:00' AFTER lokasi");
    ensure_column($conn, 'clubs', 'ketua_club', "VARCHAR(100) NULL AFTER jadwal_rutin");
    ensure_column($conn, 'clubs', 'jumlah_anggota_base', "INT UNSIGNED NOT NULL DEFAULT 0 AFTER ketua_club");
    ensure_column($conn, 'clubs', 'status', "ENUM('Aktif','Nonaktif') NOT NULL DEFAULT 'Aktif' AFTER jumlah_anggota_base");

    ensure_column($conn, 'club_members', 'prodi', "VARCHAR(100) NULL AFTER tanggal_gabung");
    ensure_column($conn, 'club_members', 'alasan', "TEXT NULL AFTER prodi");
    ensure_column($conn, 'events', 'kategori_event', "VARCHAR(50) NULL DEFAULT 'latihan' AFTER nama_event");
    ensure_column($conn, 'reviews', 'review_period', "VARCHAR(16) NULL AFTER komentar");

    // 1. Seed / lengkapi Categories
    $defaultCats = [
        ['Olahraga', 'Kategori club dan kegiatan bidang kebugaran, bela diri, dan cabang olahraga kampus.'],
        ['Seni', 'Kategori minat bakat bidang seni rupa, desain, tari, fotografi, dan perfilman.'],
        ['Esport', 'Kategori game kompetitif dan turnamen esport mahasiswa.'],
        ['Teknologi', 'Kategori pengembangan perangkat lunak, IoT, robotika, dan inovasi digital.'],
        ['Sosial', 'Kategori bahasa, debat, sosial kemasyarakatan, dan pengabdian mahasiswa.'],
        ['Lainnya', 'Kategori kegiatan alam, literasi, dan minat khusus lainnya.']
    ];
    $stmtCatCheck = $conn->prepare("SELECT id_category FROM categories WHERE nama_category = ? LIMIT 1");
    $stmtCatIns = $conn->prepare("INSERT INTO categories (nama_category, deskripsi) VALUES (?, ?)");
    foreach ($defaultCats as $c) {
        $stmtCatCheck->execute([$c[0]]);
        if (!$stmtCatCheck->fetchColumn()) {
            $stmtCatIns->execute($c);
        }
    }
    echo "Categories verified/seeded.\n";

    // 2. Seed Admin CSDL & Admin Ketua if empty / ensure both roles exist
    $csdlCount = (int)$conn->query("SELECT COUNT(*) FROM admins WHERE role_type = 'csdl'")->fetchColumn();
    if ($csdlCount === 0) {
        $stmt = $conn->prepare("INSERT INTO admins (nama_admin, email, password, role_type, jabatan, id_club, foto) VALUES (?, ?, ?, 'csdl', ?, NULL, ?)");
        $stmt->execute([
            'Admin CSDL',
            'csdl@scconnect.ac.id',
            password_hash('csdl123', PASSWORD_DEFAULT),
            'Admin CSDL',
            'assets/galeri/foto_profil.jpg'
        ]);
        echo "Admin CSDL seeded (csdl@scconnect.ac.id / csdl123).\n";
    }

    // Pastikan akun admin lama (jika ada) yang id_club-nya masih null diset sesuai perannya
    $ketuaCount = (int)$conn->query("SELECT COUNT(*) FROM admins WHERE role_type = 'ketua'")->fetchColumn();
    if ($ketuaCount === 0) {
        $stmt = $conn->prepare("INSERT INTO admins (nama_admin, email, password, role_type, jabatan, foto) VALUES (?, ?, ?, 'ketua', ?, ?)");
        $stmt->execute([
            'Martiz',
            'admin@scconnect.ac.id',
            password_hash('admin123', PASSWORD_DEFAULT),
            'Ketua Club',
            'assets/galeri/foto_profil.jpg'
        ]);
        echo "Admin Ketua seeded (admin@scconnect.ac.id / admin123).\n";
    }
    $adminId = (int)$conn->query("SELECT id_admin FROM admins ORDER BY id_admin ASC LIMIT 1")->fetchColumn();

    // Map category names to IDs
    $catMap = [];
    $q = $conn->query("SELECT id_category, nama_category FROM categories");
    while ($r = $q->fetch(PDO::FETCH_ASSOC)) {
        $catMap[$r['nama_category']] = (int)$r['id_category'];
    }

    // 3. Seed Clubs if empty
    $countClubs = (int)$conn->query("SELECT COUNT(*) FROM clubs")->fetchColumn();
    if ($countClubs === 0) {
        $clubs = [
            [
                'cat' => 'Seni',
                'nama' => 'Satu Layar',
                'deskripsi' => 'Wadah bagi mahasiswa yang memiliki minat dan bakat di bidang perfilman, sinematografi, dan fotografi. Berfokus pada produksi film pendek dan dokumentasi visual.',
                'logo' => 'assets/galeri/satu-layar-1.jpg',
                'gambar' => 'assets/galeri/satu-layar-1.jpg',
                'bendera' => 'assets/galeri/satu-layar-1.jpg',
                'lokasi' => 'Studio Multimedia & Sinema Kampus',
                'jadwal' => 'Senin & Kamis, 16:00 - 18:00',
                'ketua' => 'Rafi Pratama',
                'base' => 78
            ],
            [
                'cat' => 'Olahraga',
                'nama' => 'Volly',
                'deskripsi' => 'Komunitas mahasiswa yang memiliki minat pada olahraga bola voli. Berlatih rutin untuk meningkatkan teknik, kerja sama tim, dan sportivitas.',
                'logo' => 'assets/bendera/volly.png',
                'gambar' => 'assets/bendera/volly.png',
                'bendera' => 'assets/bendera/volly.png',
                'lokasi' => 'Lapangan Voli Kampus',
                'jadwal' => 'Selasa & Jumat, 16:30 - 18:30',
                'ketua' => 'Dimas Saputra',
                'base' => 96
            ],
            [
                'cat' => 'Esport',
                'nama' => 'Esport',
                'deskripsi' => 'Wadah bagi mahasiswa yang tertarik dengan dunia game kompetitif untuk mengembangkan strategi, komunikasi, dan prestasi turnamen kampus.',
                'logo' => 'assets/galeri/esport-1.jpg',
                'gambar' => 'assets/galeri/esport-1.jpg',
                'bendera' => 'assets/galeri/esport-1.jpg',
                'lokasi' => 'Ruang Student Club',
                'jadwal' => 'Rabu & Sabtu, 15:00 - 18:00',
                'ketua' => 'Kevin Wijaya',
                'base' => 96
            ],
            [
                'cat' => 'Teknologi',
                'nama' => 'IoT & Networking',
                'deskripsi' => 'Belajar dan mengembangkan proyek Internet of Things, jaringan komputer, robotika, dan otomasi bersama mahasiswa teknologi.',
                'logo' => 'assets/bendera/iot-networking.jpg',
                'gambar' => 'assets/bendera/iot-networking.jpg',
                'bendera' => 'assets/bendera/iot-networking.jpg',
                'lokasi' => 'Laboratorium Komputer',
                'jadwal' => 'Rabu, 15:30 - 17:30',
                'ketua' => 'Ridho Syahroni',
                'base' => 72
            ],
            [
                'cat' => 'Olahraga',
                'nama' => 'Shorinji Kempo',
                'deskripsi' => 'Bela diri yang melatih fisik, mental, dan disiplin melalui Shorinji Kempo. Terbuka bagi mahasiswa yang ingin belajar teknik dasar dan karakter.',
                'logo' => 'assets/bendera/shorinji-kempo.jpeg',
                'gambar' => 'assets/clubs/shorinji-kempo.jpeg',
                'bendera' => 'assets/bendera/shorinji-kempo.jpeg',
                'lokasi' => 'Courtyard East Building Horizon',
                'jadwal' => 'Senin & Kamis, 16:00 - 18:00',
                'ketua' => 'Martiz',
                'base' => 122
            ],
            [
                'cat' => 'Seni',
                'nama' => 'Seni & Desain',
                'deskripsi' => 'Wadah kreativitas mahasiswa untuk belajar, berkarya, dan berbagi ide dalam bidang seni rupa, ilustrasi, dan desain grafis.',
                'logo' => 'assets/bendera/seni-desain.png',
                'gambar' => 'assets/bendera/seni-desain.png',
                'bendera' => 'assets/bendera/seni-desain.png',
                'lokasi' => 'Studio Kreatif Kampus',
                'jadwal' => 'Selasa & Kamis, 15:00 - 17:00',
                'ketua' => 'Nadia Kusuma',
                'base' => 73
            ],
            [
                'cat' => 'Sosial',
                'nama' => 'English Club',
                'deskripsi' => 'Komunitas komunikasi bahasa Inggris, public speaking, debate, dan diskusi lintas budaya untuk mahasiswa.',
                'logo' => 'assets/bendera/english-club.png',
                'gambar' => 'assets/bendera/english-club.png',
                'bendera' => 'assets/bendera/english-club.png',
                'lokasi' => 'Ruang Bahasa Gedung B',
                'jadwal' => 'Jumat, 15:30 - 17:30',
                'ketua' => 'Amelia',
                'base' => 84
            ],
            [
                'cat' => 'Olahraga',
                'nama' => 'Basket Club',
                'deskripsi' => 'Komunitas olahraga bola basket mahasiswa untuk mengasah teknik fundamental, stamina, serta kerja sama tim dalam kompetisi.',
                'logo' => 'assets/bendera/basket-club.png',
                'gambar' => 'assets/galeri/basket-club-1.jpg',
                'bendera' => 'assets/bendera/basket-club.png',
                'lokasi' => 'Lapangan Basket Kampus',
                'jadwal' => 'Senin & Rabu, 17:00 - 19:00',
                'ketua' => 'Fajar Nugroho',
                'base' => 69
            ],
            [
                'cat' => 'Seni',
                'nama' => 'Modern Dance',
                'deskripsi' => 'Komunitas untuk mahasiswa yang ingin mengekspresikan diri melalui gerakan, koreografi, dan penampilan tari modern.',
                'logo' => 'assets/bendera/modern-dance.svg',
                'gambar' => 'assets/bendera/modern-dance.svg',
                'bendera' => 'assets/bendera/modern-dance.svg',
                'lokasi' => 'Studio Seni Kampus',
                'jadwal' => 'Rabu & Jumat, 16:00 - 18:00',
                'ketua' => 'Salsabila Putri',
                'base' => 54
            ],
            [
                'cat' => 'Teknologi',
                'nama' => 'Programing',
                'deskripsi' => 'Komunitas coding mahasiswa untuk belajar pengembangan web, aplikasi mobile, AI, dan persiapan kompetisi hackathon.',
                'logo' => 'assets/bendera/programing.svg',
                'gambar' => 'assets/bendera/programing.svg',
                'bendera' => 'assets/bendera/programing.svg',
                'lokasi' => 'Laboratorium Software',
                'jadwal' => 'Selasa & Kamis, 16:00 - 18:00',
                'ketua' => 'Aditya Rahman',
                'base' => 65
            ],
            [
                'cat' => 'Lainnya',
                'nama' => 'Mahupala',
                'deskripsi' => 'Mahasiswa Pecinta Alam SCconnect yang aktif dalam kegiatan konservasi alam, pendakian, susur gua, dan ekspedisi alam terbuka.',
                'logo' => 'assets/bendera/mahupala.png',
                'gambar' => 'assets/bendera/mahupala.png',
                'bendera' => 'assets/bendera/mahupala.png',
                'lokasi' => 'Sekretariat Mahupala',
                'jadwal' => 'Sabtu, 08:00 - 12:00',
                'ketua' => 'Raka Santoso',
                'base' => 82
            ],
            [
                'cat' => 'Teknologi',
                'nama' => 'Game Developer',
                'deskripsi' => 'Wadah pembuatan game dari perancangan aset 2D/3D, audio, narasi cerita hingga implementasi engine game seperti Unity & Godot.',
                'logo' => 'assets/bendera/game-developer.png',
                'gambar' => 'assets/bendera/game-developer.png',
                'bendera' => 'assets/bendera/game-developer.png',
                'lokasi' => 'Lab Multimedia',
                'jadwal' => 'Jumat, 14:00 - 17:00',
                'ketua' => 'Hendra Wijaya',
                'base' => 48
            ]
        ];

        $stmt = $conn->prepare("
            INSERT INTO clubs (id_category, id_admin, nama_club, deskripsi, logo, gambar, bendera, lokasi, jadwal_rutin, ketua_club, jumlah_anggota_base)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        foreach ($clubs as $cl) {
            $catId = $catMap[$cl['cat']] ?? null;
            $stmt->execute([
                $catId,
                $adminId,
                $cl['nama'],
                $cl['deskripsi'],
                $cl['logo'],
                $cl['gambar'],
                $cl['bendera'],
                $cl['lokasi'],
                $cl['jadwal'],
                $cl['ketua'],
                $cl['base']
            ]);
        }
        echo "Clubs seeded (" . count($clubs) . " clubs).\n";
    }

    // 4. Seed Default Users if empty
    $countUser = (int)$conn->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($countUser === 0) {
        $seedUsers = [
            ['Irfan Syahroni', 'irfan.fict@student.horizon.ac.id', '1124573873', '+62 857 1277 4555', 'Teknik informatika', 'Fakultas Teknologi Informasi', 'assets/avatars/user_1_1796105980.png'],
            ['Nayla Azzahra', 'nayla.azzahra@student.horizon.ac.id', '1124573890', '+62 812 9988 1122', 'Sistem Informasi', 'Fakultas Teknologi Informasi', 'assets/galeri/foto_profil.jpg'],
            ['Bima Pratama', 'bima.pratama@student.horizon.ac.id', '1124573905', '+62 813 4455 6677', 'Manajemen Bisnis', 'Fakultas Ekonomi & Bisnis', 'assets/galeri/foto_profil.jpg'],
        ];
        $stmt = $conn->prepare("INSERT INTO users (nama, email, password, nim, no_hp, prodi, fakultas, foto) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $pass = password_hash('password123', PASSWORD_DEFAULT);
        foreach ($seedUsers as $su) {
            $stmt->execute([$su[0], $su[1], $pass, $su[2], $su[3], $su[4], $su[5], $su[6]]);
        }
        echo "Default users seeded.\n";
    }
    $userIds = $conn->query("SELECT id_user FROM users ORDER BY id_user ASC")->fetchAll(PDO::FETCH_COLUMN);
    $userId = (int)($userIds[0] ?? 1);

    $clubMap = [];
    $qc = $conn->query("SELECT id_club, nama_club FROM clubs");
    while ($rc = $qc->fetch(PDO::FETCH_ASSOC)) {
        $clubMap[$rc['nama_club']] = (int)$rc['id_club'];
    }

    // Set default club admin untuk Martiz & ketua lain ke Shorinji Kempo
    if (isset($clubMap['Shorinji Kempo'])) {
        $conn->prepare("UPDATE admins SET id_club = ?, jabatan = 'Ketua Club' WHERE role_type = 'ketua' AND id_club IS NULL")
             ->execute([$clubMap['Shorinji Kempo']]);
    }
    // Pastikan admin@scconnect.ac.id berperan sebagai Ketua Club Shorinji Kempo jika masih default
    if (isset($clubMap['Shorinji Kempo'])) {
        $conn->prepare("UPDATE admins SET role_type = 'ketua', jabatan = 'Ketua Club', id_club = COALESCE(id_club, ?) WHERE email = 'admin@scconnect.ac.id'")
             ->execute([$clubMap['Shorinji Kempo']]);
    }

    // 5. Seed Events if empty
    $countEvents = (int)$conn->query("SELECT COUNT(*) FROM events")->fetchColumn();
    if ($countEvents === 0 && !empty($clubMap)) {
        $events = [
            [
                'club' => 'Shorinji Kempo',
                'nama' => 'Shorinji Kempo Latihan',
                'kat' => 'latihan',
                'deskripsi' => 'Latihan pemantapan teknik kumi embu dan randori untuk persiapan kejuaraan antar perguruan tinggi.',
                'tanggal' => '2026-12-12',
                'waktu' => '16:00:00',
                'lokasi' => 'Courtyard East Building Horizon',
                'gambar' => 'assets/clubs/shorinji-kempo.jpeg'
            ],
            [
                'club' => 'Satu Layar',
                'nama' => 'Workshop Sinematografi: Pencahayaan & Sudut Kamera Film Pendek',
                'kat' => 'workshop',
                'deskripsi' => 'Eksplorasi teknik pencahayaan 3-point lighting, pergerakan kamera sinematik, serta praktik framing untuk produksi film pendek kampus.',
                'tanggal' => '2026-12-20',
                'waktu' => '16:00:00',
                'lokasi' => 'Studio Sinema & Multimedia Lt. 3',
                'gambar' => 'assets/galeri/satu-layar-1.jpg'
            ],
            [
                'club' => 'IoT & Networking',
                'nama' => 'Hands-on Workshop: Smart Home ESP32 & Cloud Telemetry',
                'kat' => 'workshop',
                'deskripsi' => 'Praktik langsung perancangan IoT device berbasis ESP32, integrasi sensor MQTT, dan dashboard telemetry real-time.',
                'tanggal' => '2026-12-22',
                'waktu' => '15:00:00',
                'lokasi' => 'Laboratorium Komputer',
                'gambar' => 'assets/bendera/iot-networking.jpg'
            ],
            [
                'club' => 'English Club',
                'nama' => 'Weekly Speaking & Debate Practice',
                'kat' => 'latihan',
                'deskripsi' => 'Latihan berbicara bahasa Inggris aktif, diskusi topik terkini, dan simulasi parlemen debat mahasiswa.',
                'tanggal' => '2026-12-24',
                'waktu' => '15:30:00',
                'lokasi' => 'Ruang Bahasa Gedung B',
                'gambar' => 'assets/bendera/english-club.png'
            ],
            [
                'club' => 'Volly',
                'nama' => 'Latihan Rutin & Sparring Persahabatan Bola Voli',
                'kat' => 'latihan',
                'deskripsi' => 'Latihan passing atas, blocking, dan simulasi pertandingan internal tim voli SCconnect.',
                'tanggal' => '2026-12-26',
                'waktu' => '16:00:00',
                'lokasi' => 'Lapangan Voli Kampus',
                'gambar' => 'assets/bendera/volly.png'
            ],
            [
                'club' => 'Esport',
                'nama' => 'Turnamen Mini SCconnect Mobile Legends & Valorant',
                'kat' => 'kompetisi',
                'deskripsi' => 'Turnamen esport mingguan antar mahasiswa untuk melatih strategi, komunikasi, dan mental bertanding.',
                'tanggal' => '2026-12-28',
                'waktu' => '13:00:00',
                'lokasi' => 'Ruang Student Club',
                'gambar' => 'assets/galeri/esport-1.jpg'
            ]
        ];

        $stmt = $conn->prepare("INSERT INTO events (id_club, nama_event, kategori_event, deskripsi, tanggal, waktu, lokasi, gambar) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        foreach ($events as $ev) {
            $cid = $clubMap[$ev['club']] ?? reset($clubMap);
            $stmt->execute([$cid, $ev['nama'], $ev['kat'], $ev['deskripsi'], $ev['tanggal'], $ev['waktu'], $ev['lokasi'], $ev['gambar']]);
        }
        echo "Events seeded.\n";
    }

    // 6. Seed Sample Club Memberships if empty
    $countMemb = (int)$conn->query("SELECT COUNT(*) FROM club_members")->fetchColumn();
    if ($countMemb === 0 && $userId && !empty($clubMap)) {
        $stmt = $conn->prepare("INSERT INTO club_members (id_user, id_club, tanggal_gabung, prodi, alasan, status) VALUES (?, ?, ?, ?, ?, ?)");
        if (isset($clubMap['English Club'])) {
            $stmt->execute([$userId, $clubMap['English Club'], '2026-09-15', 'Teknik informatika', 'Ingin melatih public speaking dan debate bahasa Inggris.', 'Approved']);
        }
        if (isset($clubMap['Shorinji Kempo'])) {
            $stmt->execute([$userId, $clubMap['Shorinji Kempo'], '2026-12-01', 'Teknik informatika', 'Ingin melatih fisik, disiplin, dan teknik bela diri Shorinji Kempo.', 'Approved']);
        }
        if (isset($clubMap['IoT & Networking'])) {
            $stmt->execute([$userId, $clubMap['IoT & Networking'], '2026-12-15', 'Teknik informatika', 'Tertarik membangun project mikrokontroler dan jaringan.', 'Pending']);
        }
        if (isset($userIds[1], $clubMap['Shorinji Kempo'])) {
            $stmt->execute([$userIds[1], $clubMap['Shorinji Kempo'], '2026-12-16', 'Sistem Informasi', 'Ingin ikut latihan rutin dan kejuaraan kampus.', 'Pending']);
        }
        if (isset($userIds[2], $clubMap['Basket Club'])) {
            $stmt->execute([$userIds[2], $clubMap['Basket Club'], '2026-12-10', 'Manajemen Bisnis', 'Suka bermain basket sejak SMA dan ingin ikut tim kampus.', 'Approved']);
        }
        if (isset($clubMap['Volly'])) {
            $stmt->execute([$userId, $clubMap['Volly'], '2026-08-20', 'Teknik informatika', 'Ingin mencoba olahraga voli.', 'Rejected']);
        }
        echo "Club memberships seeded.\n";
    }

    // 7. Seed Sample Saved Clubs if empty
    $countSaved = (int)$conn->query("SELECT COUNT(*) FROM saved_clubs")->fetchColumn();
    if ($countSaved === 0 && $userId && !empty($clubMap)) {
        $stmtSave = $conn->prepare("INSERT IGNORE INTO saved_clubs (id_user, id_club) VALUES (?, ?)");
        foreach (['Seni & Desain', 'Shorinji Kempo', 'Basket Club', 'Satu Layar', 'Esport'] as $scName) {
            if (isset($clubMap[$scName])) {
                $stmtSave->execute([$userId, $clubMap[$scName]]);
            }
        }
        echo "Saved clubs seeded.\n";
    }

    // 8. Seed Announcements if empty
    $countAnn = (int)$conn->query("SELECT COUNT(*) FROM announcements")->fetchColumn();
    if ($countAnn === 0 && !empty($clubMap)) {
        $stmtAnn = $conn->prepare("INSERT INTO announcements (id_admin, id_club, judul, isi, tanggal) VALUES (?, ?, ?, ?, ?)");
        $stmtAnn->execute([
            $adminId,
            $clubMap['Shorinji Kempo'] ?? null,
            'Latihan Gabungan & Ujian Kenaikan Tingkat Desember 2026',
            'Seluruh anggota aktif Shorinji Kempo diharapkan hadir tepat waktu pada sesi latihan di Courtyard East Building Horizon dengan mengenakan dogi lengkap.',
            '2026-12-10 09:00:00'
        ]);
        $stmtAnn->execute([
            $adminId,
            null,
            'Open Recruitment Gelombang Baru Student Club Horizon',
            'Pendaftaran keanggotaan baru untuk seluruh unit kegiatan mahasiswa dibuka sepanjang semester ini. Ajukan pendaftaran melalui halaman Explore Club.',
            '2026-12-14 10:30:00'
        ]);
        echo "Announcements seeded.\n";
    }

    // 9. Seed Notifications if <= 1
    $countNotifs = (int)$conn->query("SELECT COUNT(*) FROM notifications WHERE id_user = " . $userId)->fetchColumn();
    if ($countNotifs <= 1 && $userId) {
        $notifs = [
            ['Pendaftaran Diterima', 'Kamu telah diterima sebagai anggota aktif English Club & Shorinji Kempo.', 'Unread', '2026-12-02 10:00:00'],
            ['Peringatan Latihan', 'Latihan Shorinji Kempo 12 Desember di Courtyard East Building Horizon pukul 16.00 WIB.', 'Unread', '2026-12-11 14:00:00'],
            ['Foto Baru', 'Satu Layar Mengunggah dokumentasi workshop sinematografi terbaru.', 'Read', '2026-12-03 16:30:00'],
            ['Perubahan Jadwal', 'IoT & Networking memperbarui jadwal workshop ESP32 & Cloud Telemetry.', 'Read', '2026-12-05 09:15:00']
        ];
        $stmt = $conn->prepare("INSERT INTO notifications (id_user, judul, pesan, status, created_at) VALUES (?, ?, ?, ?, ?)");
        foreach ($notifs as $n) {
            $stmt->execute([$userId, $n[0], $n[1], $n[2], $n[3]]);
        }
        echo "Notifications seeded.\n";
    }

    // 10. Seed Event Registrations & Reviews if empty
    $countReg = (int)$conn->query("SELECT COUNT(*) FROM event_registrations")->fetchColumn();
    if ($countReg === 0 && $userId) {
        $evIds = $conn->query("SELECT id_event FROM events ORDER BY id_event ASC LIMIT 3")->fetchAll(PDO::FETCH_COLUMN);
        $stmtReg = $conn->prepare("INSERT INTO event_registrations (id_user, id_event, tanggal_daftar, status) VALUES (?, ?, NOW(), 'Registered')");
        foreach ($evIds as $eid) {
            $stmtReg->execute([$userId, $eid]);
        }
    }

    $countRev = (int)$conn->query("SELECT COUNT(*) FROM reviews")->fetchColumn();
    if ($countRev === 0 && $userId && !empty($clubMap)) {
        $revPeriod = get_review_period_info()['key'];
        $stmtRev = $conn->prepare("INSERT INTO reviews (id_user, id_club, rating, komentar, review_period, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
        if (isset($clubMap['Shorinji Kempo'])) {
            $stmtRev->execute([$userId, $clubMap['Shorinji Kempo'], 5, 'Latihannya terstruktur, senior ramah, dan sangat membantu membangun kedisiplinan.', $revPeriod]);
        }
        if (isset($clubMap['English Club'])) {
            $stmtRev->execute([$userId, $clubMap['English Club'], 5, 'Suasana diskusi seru dan sangat meningkatkan percaya diri saat speaking.', $revPeriod]);
        }
    }
    sync_review_period_cycle($conn);

    // 12. Pastikan semua user & admin yang belum punya foto profil memakai default assets/galeri/foto_profil.jpg
    $conn->exec("UPDATE users SET foto = 'assets/galeri/foto_profil.jpg' WHERE foto IS NULL OR foto = '' OR foto = 'assets/foto-home.jpeg'");
    $conn->exec("UPDATE admins SET foto = 'assets/galeri/foto_profil.jpg' WHERE foto IS NULL OR foto = '' OR foto = 'assets/foto-home.jpeg'");
    $conn->exec("ALTER TABLE users MODIFY COLUMN foto VARCHAR(255) NULL DEFAULT 'assets/galeri/foto_profil.jpg'");
    $conn->exec("ALTER TABLE admins MODIFY COLUMN foto VARCHAR(255) NULL DEFAULT 'assets/galeri/foto_profil.jpg'");

    // 11. Seed Attendance Sessions & Records if empty
    $countAttSess = (int)$conn->query("SELECT COUNT(*) FROM attendance_sessions")->fetchColumn();
    if ($countAttSess === 0 && !empty($clubMap)) {
        $ketuaId = (int)($conn->query("SELECT id_admin FROM admins WHERE role_type = 'ketua' ORDER BY id_admin ASC LIMIT 1")->fetchColumn() ?: $adminId);
        $stSess = $conn->prepare("
            INSERT INTO attendance_sessions (id_club, judul_sesi, tanggal, waktu_mulai, waktu_selesai, lokasi, kode_absen, status, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if (isset($clubMap['Shorinji Kempo'])) {
            $stSess->execute([$clubMap['Shorinji Kempo'], 'Latihan Rutin Shorinji Kempo #12', date('Y-m-d'), '16:00:00', '18:00:00', 'Courtyard East Building Horizon', 'KEMPO12', 'Dibuka', $ketuaId]);
            $kempoSessId = (int)$conn->lastInsertId();
            if ($userId && $kempoSessId) {
                $conn->prepare("INSERT IGNORE INTO attendance_records (id_session, id_user, id_club, status_kehadiran, catatan) VALUES (?, ?, ?, 'Hadir', 'Hadir tepat waktu')")
                     ->execute([$kempoSessId, $userId, $clubMap['Shorinji Kempo']]);
            }
        }
        if (isset($clubMap['English Club'])) {
            $stSess->execute([$clubMap['English Club'], 'Weekly Speaking & Debate Session', date('Y-m-d'), '15:30:00', '17:30:00', 'Ruang Bahasa Gedung B', 'ENG2026', 'Dibuka', $ketuaId]);
        }
        echo "Attendance sessions seeded.\n";
    }

    echo "Database seeding finished successfully!\n";
} catch (Exception $e) {
    echo "Seeding error: " . $e->getMessage() . "\n";
}
