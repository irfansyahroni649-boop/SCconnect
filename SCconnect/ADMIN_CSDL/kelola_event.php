<?php
require_once __DIR__ . '/common_admin.php';

$admin = require_admin_auth();
$allClubs = get_admin_clubs();
$msg = '';
$err = '';

// Handle Delete Event
if (isset($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    try {
        $conn->prepare("DELETE FROM events WHERE id_event = ?")->execute([$delId]);
        $msg = "Event berhasil dihapus dari jadwal.";
    } catch (Exception $e) {
        $err = "Gagal menghapus event: " . $e->getMessage();
    }
}

// Handle Update Kehadiran Peserta RSVP
if (isset($_GET['set_rsvp'], $_GET['reg_id']) && in_array($_GET['set_rsvp'], ['Registered', 'Attended', 'Cancelled'], true)) {
    $regId = (int)$_GET['reg_id'];
    try {
        $conn->prepare("UPDATE event_registrations SET status = ? WHERE id_registration = ?")->execute([$_GET['set_rsvp'], $regId]);
        $msg = "Status kehadiran peserta berhasil diperbarui.";
    } catch (Exception $e) {
        $err = "Gagal memperbarui status peserta.";
    }
}

// Handle Create / Update Event
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['save_event'])) {
    $editId = (int)($_POST['id_event'] ?? 0);
    $idClub = (int)($_POST['id_club'] ?? 0);
    $namaEvent = trim($_POST['nama_event'] ?? '');
    $kategori = trim($_POST['kategori_event'] ?? 'latihan');
    $tanggal = $_POST['tanggal'] ?? '';
    $waktu = $_POST['waktu'] ?? '16:00';
    if (strlen($waktu) === 5) $waktu .= ':00';
    $lokasi = trim($_POST['lokasi'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $notifyMembers = isset($_POST['notify_members']);

    if ($idClub <= 0 || $namaEvent === '' || $tanggal === '') {
        $err = "Club, nama kegiatan, dan tanggal wajib diisi.";
    } else {
        try {
            $gambarPath = trim($_POST['existing_gambar'] ?? '');
            if (!empty($_FILES['gambar_file']['name']) && $_FILES['gambar_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['gambar_file']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                    throw new Exception("Format gambar event harus PNG, JPG, JPEG, atau WEBP.");
                }
                $dir = dirname(__DIR__) . '/assets/galeri';
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $rel = 'assets/galeri/event_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['gambar_file']['tmp_name'], dirname(__DIR__) . '/' . $rel)) {
                    $gambarPath = $rel;
                }
            }
            if ($gambarPath === '') {
                $stC = $conn->prepare("SELECT gambar, bendera FROM clubs WHERE id_club = ?");
                $stC->execute([$idClub]);
                $cRow = $stC->fetch();
                $gambarPath = $cRow['gambar'] ?: ($cRow['bendera'] ?: 'assets/foto-home.jpeg');
            }

            if ($editId > 0) {
                $stmt = $conn->prepare("
                    UPDATE events
                    SET id_club = ?, nama_event = ?, kategori_event = ?, deskripsi = ?, tanggal = ?, waktu = ?, lokasi = ?, gambar = ?
                    WHERE id_event = ?
                ");
                $stmt->execute([$idClub, $namaEvent, $kategori, $deskripsi, $tanggal, $waktu, $lokasi, $gambarPath, $editId]);
                $msg = "Event '{$namaEvent}' berhasil diperbarui dan tersinkron ke Jadwal User!";
            } else {
                $stmt = $conn->prepare("
                    INSERT INTO events (id_club, nama_event, kategori_event, deskripsi, tanggal, waktu, lokasi, gambar)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$idClub, $namaEvent, $kategori, $deskripsi, $tanggal, $waktu, $lokasi, $gambarPath]);

                // Kirim notifikasi ke anggota aktif club terkait
                if ($notifyMembers) {
                    $stMembers = $conn->prepare("SELECT id_user FROM club_members WHERE id_club = ? AND status = 'Approved'");
                    $stMembers->execute([$idClub]);
                    $uids = $stMembers->fetchAll(PDO::FETCH_COLUMN);
                    if (!empty($uids)) {
                        $stNotif = $conn->prepare("INSERT INTO notifications (id_user, judul, pesan, status, created_at) VALUES (?, ?, ?, 'Unread', NOW())");
                        $tglTxt = format_indo_date($tanggal);
                        foreach ($uids as $uid) {
                            $stNotif->execute([$uid, 'Event Baru: ' . $namaEvent, "Ada jadwal baru '{$namaEvent}' pada {$tglTxt} di {$lokasi}. Konfirmasi kehadiranmu di halaman Jadwal!"]);
                        }
                    }
                }
                $msg = "Event baru '{$namaEvent}' berhasil disimpan dan langsung muncul di Portal Mahasiswa!";
            }
        } catch (Exception $e) {
            $err = "Gagal menyimpan event: " . $e->getMessage();
        }
    }
}

$editEvent = null;
if (isset($_GET['edit'])) {
    $st = $conn->prepare("SELECT * FROM events WHERE id_event = ? LIMIT 1");
    $st->execute([(int)$_GET['edit']]);
    $editEvent = $st->fetch() ?: null;
}

$pesertaEvent = null;
$pesertaList = [];
if (isset($_GET['peserta'])) {
    $pid = (int)$_GET['peserta'];
    $stP = $conn->prepare("SELECT e.*, c.nama_club FROM events e JOIN clubs c ON e.id_club = c.id_club WHERE e.id_event = ?");
    $stP->execute([$pid]);
    $pesertaEvent = $stP->fetch() ?: null;
    if ($pesertaEvent) {
        $stList = $conn->prepare("
            SELECT er.*, u.nama, u.nim, u.email, u.prodi
            FROM event_registrations er
            JOIN users u ON er.id_user = u.id_user
            WHERE er.id_event = ?
            ORDER BY er.tanggal_daftar DESC
        ");
        $stList->execute([$pid]);
        $pesertaList = $stList->fetchAll();
    }
}

$q = trim($_GET['q'] ?? '');
$clubFilter = (int)($_GET['club_id'] ?? 0);

$sql = "
    SELECT e.*, c.nama_club, c.gambar AS club_gambar, c.bendera AS club_bendera,
           (SELECT COUNT(*) FROM event_registrations WHERE id_event = e.id_event AND status IN ('Registered','Attended')) AS rsvp_count
    FROM events e
    JOIN clubs c ON e.id_club = c.id_club
    WHERE 1=1
";
$params = [];
if ($q !== '') {
    $sql .= " AND (e.nama_event LIKE ? OR c.nama_club LIKE ? OR e.lokasi LIKE ?)";
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
}
if ($clubFilter > 0) {
    $sql .= " AND e.id_club = ?";
    $params[] = $clubFilter;
}
$sql .= " ORDER BY e.tanggal DESC, e.waktu ASC";
$stmtEv = $conn->prepare($sql);
$stmtEv->execute($params);
$events = $stmtEv->fetchAll();

render_admin_layout_start('event', $admin, [
    'title' => 'Kelola Event',
    'search_placeholder' => 'Cari nama event, club, atau lokasi...',
    'search_action' => 'kelola_event.php',
    'search_value' => $q
]);
?>

<div style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:20px;">
    <div>
        <h1 style="margin:0 0 4px;font-size:24px;font-weight:800;">Kelola Event &amp; Jadwal</h1>
        <p style="margin:0;font-size:13px;color:var(--muted);">Kelola agenda kegiatan club dan pantau konfirmasi kehadiran (RSVP) mahasiswa.</p>
    </div>
    <a href="../USER/jadwal.php" target="_blank" class="adm-btn adm-btn-outline">
        <i class="bi bi-box-arrow-up-right"></i> Lihat Jadwal Mahasiswa
    </a>
</div>

<?php if ($msg): ?>
    <div class="adm-alert adm-alert-success"><i class="bi bi-check-circle-fill"></i> <?= h($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
    <div class="adm-alert adm-alert-error"><i class="bi bi-exclamation-triangle-fill"></i> <?= h($err) ?></div>
<?php endif; ?>

<?php if ($pesertaEvent): ?>
<section class="adm-card" style="margin-bottom:20px;border-color:var(--primary);">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
        <div>
            <h2 style="margin:0 0 4px;font-size:17px;font-weight:800;">Peserta RSVP: <?= h($pesertaEvent['nama_event']) ?></h2>
            <small style="color:var(--muted);"><?= h($pesertaEvent['nama_club']) ?> · <?= h(format_indo_date($pesertaEvent['tanggal'])) ?> · <?= h($pesertaEvent['lokasi']) ?></small>
        </div>
        <a href="kelola_event.php" class="adm-btn adm-btn-outline adm-btn-sm">Tutup Panel Peserta</a>
    </div>
    <div class="adm-table-wrap">
        <table class="adm-table">
            <thead>
                <tr>
                    <th>Nama Mahasiswa</th>
                    <th>NIM</th>
                    <th>Prodi</th>
                    <th>Tanggal Konfirmasi</th>
                    <th>Status</th>
                    <th>Ubah Kehadiran</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($pesertaList)): ?>
                    <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:20px;">Belum ada mahasiswa yang melakukan RSVP pada event ini.</td></tr>
                <?php else: ?>
                    <?php foreach ($pesertaList as $p): ?>
                        <tr>
                            <td><strong><?= h($p['nama']) ?></strong><br><small style="color:var(--muted);"><?= h($p['email']) ?></small></td>
                            <td><?= h($p['nim']) ?></td>
                            <td><?= h($p['prodi'] ?: '-') ?></td>
                            <td><?= h(date('d M Y H:i', strtotime($p['tanggal_daftar']))) ?></td>
                            <td>
                                <span class="adm-pill <?= $p['status'] === 'Cancelled' ? 'adm-pill-rejected' : 'adm-pill-approved' ?>"><?= h($p['status']) ?></span>
                            </td>
                            <td style="white-space:nowrap;">
                                <a class="adm-btn adm-btn-success adm-btn-sm" href="kelola_event.php?peserta=<?= (int)$pesertaEvent['id_event'] ?>&set_rsvp=Attended&reg_id=<?= (int)$p['id_registration'] ?>">Hadir</a>
                                <a class="adm-btn adm-btn-outline adm-btn-sm" href="kelola_event.php?peserta=<?= (int)$pesertaEvent['id_event'] ?>&set_rsvp=Registered&reg_id=<?= (int)$p['id_registration'] ?>">Terdaftar</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<div class="adm-grid-split">
    <!-- Form Tambah / Edit Event -->
    <section class="adm-card">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <h2 style="margin:0;font-size:17px;font-weight:800;">
                <i class="bi bi-calendar-plus" style="color:var(--primary);margin-right:6px;"></i>
                <?= $editEvent ? 'Edit Event' : 'Tambah Event Baru' ?>
            </h2>
            <?php if ($editEvent): ?>
                <a href="kelola_event.php" class="adm-btn adm-btn-outline adm-btn-sm">Batal</a>
            <?php endif; ?>
        </div>

        <form method="POST" action="kelola_event.php" enctype="multipart/form-data">
            <input type="hidden" name="save_event" value="1">
            <input type="hidden" name="id_event" value="<?= (int)($editEvent['id_event'] ?? 0) ?>">
            <input type="hidden" name="existing_gambar" value="<?= h($editEvent['gambar'] ?? '') ?>">

            <div class="adm-form-grid">
                <div class="adm-field full">
                    <label>Club Penyelenggara</label>
                    <select name="id_club" required>
                        <option value="">-- Pilih Club --</option>
                        <?php foreach ($allClubs as $ac): ?>
                            <option value="<?= (int)$ac['id_club'] ?>" <?= ((int)($editEvent['id_club'] ?? 0) === (int)$ac['id_club']) ? 'selected' : '' ?>>
                                <?= h($ac['nama_club']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-field full">
                    <label>Nama Event / Kegiatan</label>
                    <input type="text" name="nama_event" required placeholder="Contoh: Shorinji Kempo Latihan" value="<?= h($editEvent['nama_event'] ?? '') ?>">
                </div>
                <div class="adm-field">
                    <label>Kategori Kegiatan</label>
                    <select name="kategori_event">
                        <?php
                        $evCats = ['latihan' => 'Latihan Rutin', 'workshop' => 'Workshop & Seminar', 'kompetisi' => 'Kompetisi & Lomba', 'rapat' => 'Rapat Pengurus'];
                        $curCat = $editEvent['kategori_event'] ?? 'latihan';
                        foreach ($evCats as $k => $lbl): ?>
                            <option value="<?= h($k) ?>" <?= $curCat === $k ? 'selected' : '' ?>><?= h($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-field">
                    <label>Lokasi</label>
                    <input type="text" name="lokasi" placeholder="Courtyard East Building Horizon" value="<?= h($editEvent['lokasi'] ?? '') ?>">
                </div>
                <div class="adm-field">
                    <label>Tanggal</label>
                    <input type="date" name="tanggal" required value="<?= h($editEvent['tanggal'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="adm-field">
                    <label>Waktu</label>
                    <input type="time" name="waktu" required value="<?= h(substr((string)($editEvent['waktu'] ?? '16:00:00'), 0, 5)) ?>">
                </div>
                <div class="adm-field full">
                    <label>Gambar Poster Event (Opsional)</label>
                    <input type="file" name="gambar_file" accept=".png,.jpg,.jpeg,.webp">
                </div>
                <div class="adm-field full">
                    <label>Deskripsi Kegiatan</label>
                    <textarea name="deskripsi" rows="3" placeholder="Jelaskan agenda dan detail kegiatan..."><?= h($editEvent['deskripsi'] ?? '') ?></textarea>
                </div>
                <?php if (!$editEvent): ?>
                <div class="adm-field full">
                    <label style="display:flex;align-items:center;gap:8px;font-weight:600;cursor:pointer;">
                        <input type="checkbox" name="notify_members" value="1" checked style="width:auto;">
                        Kirim notifikasi otomatis ke seluruh anggota aktif club ini
                    </label>
                </div>
                <?php endif; ?>
            </div>

            <button type="submit" class="adm-btn adm-btn-primary" style="margin-top:14px;width:100%;">
                <i class="bi bi-check-circle"></i> <?= $editEvent ? 'Simpan Perubahan Event' : 'Publikasikan Event' ?>
            </button>
        </form>
    </section>

    <!-- Daftar Event -->
    <section class="adm-card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
            <h2 style="margin:0;font-size:17px;font-weight:800;">Semua Jadwal Event (<?= count($events) ?>)</h2>
            <form method="GET" action="kelola_event.php">
                <input type="hidden" name="q" value="<?= h($q) ?>">
                <select name="club_id" onchange="this.form.submit()" style="padding:7px 12px;border-radius:8px;border:1px solid var(--border);font-size:12px;font-weight:600;">
                    <option value="0">Semua Club</option>
                    <?php foreach ($allClubs as $ac): ?>
                        <option value="<?= (int)$ac['id_club'] ?>" <?= $clubFilter === (int)$ac['id_club'] ? 'selected' : '' ?>><?= h($ac['nama_club']) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>

        <div class="adm-table-wrap">
            <table class="adm-table">
                <thead>
                    <tr>
                        <th>Event</th>
                        <th>Club</th>
                        <th>Tanggal &amp; Lokasi</th>
                        <th>RSVP</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($events)): ?>
                        <tr><td colspan="5" style="text-align:center;color:var(--muted);padding:24px;">Belum ada event ditemukan.</td></tr>
                    <?php else: ?>
                        <?php foreach ($events as $ev):
                            $thumb = admin_asset_url($ev['gambar'] ?: ($ev['club_gambar'] ?: $ev['club_bendera']));
                        ?>
                            <tr>
                                <td>
                                    <div style="display:flex;align-items:center;gap:10px;">
                                        <?php if ($thumb): ?>
                                            <img src="<?= h($thumb) ?>" alt="" style="width:46px;height:46px;object-fit:cover;border-radius:8px;flex:none;">
                                        <?php endif; ?>
                                        <div>
                                            <strong><?= h($ev['nama_event']) ?></strong><br>
                                            <small style="color:var(--muted);text-transform:capitalize;"><?= h($ev['kategori_event'] ?: 'latihan') ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td><span style="font-weight:700;color:var(--primary);"><?= h($ev['nama_club']) ?></span></td>
                                <td>
                                    <strong><?= h(format_indo_date($ev['tanggal'])) ?></strong> (<?= h(substr((string)$ev['waktu'], 0, 5)) ?>)<br>
                                    <small style="color:var(--muted);"><?= h($ev['lokasi'] ?: '-') ?></small>
                                </td>
                                <td>
                                    <a href="kelola_event.php?peserta=<?= (int)$ev['id_event'] ?>" class="adm-pill adm-pill-info">
                                        <i class="bi bi-people"></i> <?= (int)$ev['rsvp_count'] ?> Peserta
                                    </a>
                                </td>
                                <td style="white-space:nowrap;">
                                    <a class="adm-btn adm-btn-outline adm-btn-sm" href="kelola_event.php?edit=<?= (int)$ev['id_event'] ?>"><i class="bi bi-pencil"></i></a>
                                    <a class="adm-btn adm-btn-danger adm-btn-sm" href="kelola_event.php?delete=<?= (int)$ev['id_event'] ?>" onclick="return confirm('Hapus event ini?')"><i class="bi bi-trash"></i></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<?php render_admin_layout_end(); ?>
