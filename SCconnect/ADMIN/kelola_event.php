<?php
require_once __DIR__ . '/common_admin.php';

$ctx = require_ketua_auth();
$admin = $ctx['admin'];
$club = $ctx['club'];
$myClubId = (int)$ctx['id_club'];

$msg = '';
$err = '';

// Hapus event (hanya milik club ini)
if (isset($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    $conn->prepare("DELETE FROM events WHERE id_event = ? AND id_club = ?")->execute([$delId, $myClubId]);
    $msg = 'Kegiatan berhasil dihapus.';
}

// Simpan / Edit Event (strictly for $myClubId)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['save_event'])) {
    $editId = (int)($_POST['id_event'] ?? 0);
    $namaEvent = trim($_POST['nama_event'] ?? '');
    $kategori = trim($_POST['kategori_event'] ?? 'latihan');
    $tanggal = $_POST['tanggal'] ?? '';
    $waktu = $_POST['waktu'] ?? '16:00';
    if (strlen($waktu) === 5) $waktu .= ':00';
    $lokasi = trim($_POST['lokasi'] ?? ($club['lokasi'] ?? 'Kampus Horizon'));
    $deskripsi = trim($_POST['deskripsi'] ?? '');

    if ($namaEvent === '' || $tanggal === '') {
        $err = 'Nama kegiatan dan tanggal wajib diisi.';
    } else {
        try {
            $gambarPath = trim($_POST['existing_gambar'] ?? '');
            if (!empty($_FILES['gambar_file']['name']) && $_FILES['gambar_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['gambar_file']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                    throw new Exception('Format gambar harus PNG, JPG, JPEG, atau WEBP.');
                }
                $dir = dirname(__DIR__) . '/assets/galeri';
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $rel = 'assets/galeri/event_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['gambar_file']['tmp_name'], dirname(__DIR__) . '/' . $rel)) {
                    $gambarPath = $rel;
                }
            }
            if ($gambarPath === '') {
                $gambarPath = $club['gambar'] ?: ($club['bendera'] ?: 'assets/foto-home.jpeg');
            }

            if ($editId > 0) {
                $conn->prepare("
                    UPDATE events
                    SET nama_event = ?, kategori_event = ?, deskripsi = ?, tanggal = ?, waktu = ?, lokasi = ?, gambar = ?
                    WHERE id_event = ? AND id_club = ?
                ")->execute([$namaEvent, $kategori, $deskripsi, $tanggal, $waktu, $lokasi, $gambarPath, $editId, $myClubId]);
                $msg = "Kegiatan '{$namaEvent}' berhasil diperbarui.";
            } else {
                $conn->prepare("
                    INSERT INTO events (id_club, nama_event, kategori_event, deskripsi, tanggal, waktu, lokasi, gambar)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ")->execute([$myClubId, $namaEvent, $kategori, $deskripsi, $tanggal, $waktu, $lokasi, $gambarPath]);

                // Notifikasi ke anggota aktif club ini saja
                $stM = $conn->prepare("SELECT id_user FROM club_members WHERE id_club = ? AND status = 'Approved'");
                $stM->execute([$myClubId]);
                $uids = $stM->fetchAll(PDO::FETCH_COLUMN);
                if (!empty($uids)) {
                    $stN = $conn->prepare("INSERT INTO notifications (id_user, judul, pesan, status, created_at) VALUES (?, ?, ?, 'Unread', NOW())");
                    $tglTxt = format_indo_date($tanggal);
                    foreach ($uids as $uid) {
                        $stN->execute([$uid, 'Event Baru ' . $club['nama_club'], "Jadwal baru '{$namaEvent}' pada {$tglTxt} di {$lokasi}."]);
                    }
                }
                $msg = "Kegiatan baru '{$namaEvent}' berhasil ditambahkan!";
            }
        } catch (Exception $e) {
            $err = 'Gagal menyimpan kegiatan: ' . $e->getMessage();
        }
    }
}

$editEvent = null;
if (isset($_GET['edit'])) {
    $stE = $conn->prepare("SELECT * FROM events WHERE id_event = ? AND id_club = ? LIMIT 1");
    $stE->execute([(int)$_GET['edit'], $myClubId]);
    $editEvent = $stE->fetch() ?: null;
}

$tab = $_GET['tab'] ?? 'all'; // all | upcoming | done
$q = trim($_GET['q'] ?? '');

$stAll = $conn->prepare("SELECT * FROM events WHERE id_club = ? ORDER BY tanggal DESC, waktu ASC");
$stAll->execute([$myClubId]);
$allClubEvents = $stAll->fetchAll();

$today = date('Y-m-d');
$upcomingCount = 0;
$doneCount = 0;
$filteredEvents = [];
foreach ($allClubEvents as $ev) {
    $isUpcoming = ($ev['tanggal'] >= $today);
    if ($isUpcoming) $upcomingCount++;
    else $doneCount++;

    if ($tab === 'upcoming' && !$isUpcoming) continue;
    if ($tab === 'done' && $isUpcoming) continue;
    if ($q !== '' && stripos($ev['nama_event'] . ' ' . $ev['lokasi'], $q) === false) continue;

    $ev['is_upcoming'] = $isUpcoming;
    $filteredEvents[] = $ev;
}

$openModal = isset($_GET['new']) || $editEvent !== null;

render_ketua_layout_start('event', $ctx, [
    'title' => 'Kelola Event',
    'search_placeholder' => 'Name Member',
    'search_action' => 'kelola_member.php'
]);
?>
<style>
.ke-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap; margin-bottom: 18px; }
.ke-head h1 { margin: 0 0 4px; font-size: 25px; font-weight: 800; letter-spacing: -.4px; }
.ke-head p { margin: 0; font-size: 13.5px; color: var(--muted); }

.ke-tabs { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 18px; }
.ke-toolbar { display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap; margin-bottom: 18px; }
.ke-search-box {
    flex: 1;
    min-width: 240px;
    height: 44px;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 0 16px;
    background: var(--surface);
    border: 1px solid #d5d7e0;
    border-radius: 12px;
}
.ke-search-box input { flex: 1; border: 0; outline: 0; background: transparent; font-size: 13px; color: var(--text); }
.ke-status-select {
    height: 44px;
    padding: 0 16px;
    border-radius: 12px;
    border: 1px solid #d5d7e0;
    background: var(--surface);
    color: var(--text);
    font-size: 13px;
    font-weight: 700;
}

.ke-list { display: flex; flex-direction: column; gap: 14px; }
.ke-item {
    display: grid;
    grid-template-columns: 185px minmax(0, 1fr) auto auto;
    gap: 20px;
    align-items: center;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    padding: 14px 18px;
    box-shadow: 0 5px 18px rgba(143, 11, 39, .04);
    transition: .2s;
}
.ke-item:hover { border-color: #d8a3b0; box-shadow: 0 10px 24px rgba(143, 11, 39, .08); }
.ke-thumb {
    width: 185px;
    height: 94px;
    border-radius: 12px;
    overflow: hidden;
    background: #f3f3f6;
    display: grid;
    place-items: center;
}
.ke-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.ke-info h3 { margin: 0 0 8px; font-size: 17px; font-weight: 800; }
.ke-meta { display: flex; flex-direction: column; gap: 5px; font-size: 12.5px; color: var(--muted); font-weight: 600; }
.ke-meta span { display: flex; align-items: center; gap: 8px; }
.ke-row-actions { display: flex; align-items: center; gap: 8px; }
.ke-icon-act {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    border: 1px solid #e5e7eb;
    background: #f9fafb;
    display: grid;
    place-items: center;
    font-size: 15px;
    color: var(--text);
}
.ke-icon-act:hover { border-color: var(--primary); color: var(--primary); }
.ke-icon-act.del { background: #fff1f3; border-color: #f4c7d1; color: #dc2626; }
.ke-icon-act.del:hover { background: #fee2e2; }

@media (max-width: 820px) {
    .ke-item { grid-template-columns: 1fr; gap: 12px; }
    .ke-thumb { width: 100%; height: 160px; }
}
</style>

<div class="ke-head">
    <div>
        <h1>Kelola Event</h1>
        <p>Buat dan kelola event yang akan datang untuk <?= h($club['nama_club']) ?>.</p>
    </div>
    <button type="button" class="kt-btn kt-btn-primary" onclick="document.getElementById('evFormBox').hidden = !document.getElementById('evFormBox').hidden;">
        Buat Kegiatan
    </button>
</div>

<?php if ($msg): ?>
    <div class="kt-alert kt-alert-success"><i class="bi bi-check-circle-fill"></i> <?= h($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
    <div class="kt-alert kt-alert-error"><i class="bi bi-exclamation-triangle-fill"></i> <?= h($err) ?></div>
<?php endif; ?>

<!-- Form Buat / Edit Kegiatan -->
<section class="kt-card" id="evFormBox" <?= $openModal ? '' : 'hidden' ?> style="margin-bottom:20px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
        <h2 style="margin:0;font-size:17px;font-weight:800;"><?= $editEvent ? 'Edit Kegiatan' : 'Buat Kegiatan Baru (' . h($club['nama_club']) . ')' ?></h2>
        <a href="kelola_event.php" class="kt-btn kt-btn-outline kt-btn-sm">Tutup</a>
    </div>
    <form method="POST" action="kelola_event.php" enctype="multipart/form-data">
        <input type="hidden" name="save_event" value="1">
        <input type="hidden" name="id_event" value="<?= (int)($editEvent['id_event'] ?? 0) ?>">
        <input type="hidden" name="existing_gambar" value="<?= h($editEvent['gambar'] ?? '') ?>">
        <div class="kt-grid-2">
            <div class="kt-field">
                <label>Nama Kegiatan</label>
                <input type="text" name="nama_event" required placeholder="Contoh: Shorinji Kempo Tournament 2026" value="<?= h($editEvent['nama_event'] ?? '') ?>">
            </div>
            <div class="kt-field">
                <label>Kategori</label>
                <select name="kategori_event">
                    <?php foreach (['latihan' => 'Latihan', 'workshop' => 'Workshop', 'kompetisi' => 'Tournament / Lomba', 'rapat' => 'Rapat'] as $k => $v): ?>
                        <option value="<?= $k ?>" <?= ($editEvent['kategori_event'] ?? 'latihan') === $k ? 'selected' : '' ?>><?= $v ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="kt-field">
                <label>Tanggal</label>
                <input type="date" name="tanggal" required value="<?= h($editEvent['tanggal'] ?? date('Y-m-d')) ?>">
            </div>
            <div class="kt-field">
                <label>Waktu</label>
                <input type="time" name="waktu" required value="<?= h(substr((string)($editEvent['waktu'] ?? '16:00:00'), 0, 5)) ?>">
            </div>
            <div class="kt-field">
                <label>Lokasi</label>
                <input type="text" name="lokasi" value="<?= h($editEvent['lokasi'] ?? ($club['lokasi'] ?? '')) ?>">
            </div>
            <div class="kt-field">
                <label>Foto Kegiatan (Opsional)</label>
                <input type="file" name="gambar_file" accept=".png,.jpg,.jpeg,.webp">
            </div>
            <div class="kt-field" style="grid-column:1/-1;">
                <label>Deskripsi</label>
                <textarea name="deskripsi" rows="2"><?= h($editEvent['deskripsi'] ?? '') ?></textarea>
            </div>
        </div>
        <button type="submit" class="kt-btn kt-btn-primary" style="margin-top:14px;">
            <i class="bi bi-check-circle"></i> Simpan Kegiatan
        </button>
    </form>
</section>

<!-- Tabs -->
<div class="ke-tabs">
    <a class="kt-pill-tab <?= $tab === 'all' ? 'active' : '' ?>" href="kelola_event.php?tab=all&q=<?= urlencode($q) ?>">kegiatan</a>
    <a class="kt-pill-tab <?= $tab === 'upcoming' ? 'active' : '' ?>" href="kelola_event.php?tab=upcoming&q=<?= urlencode($q) ?>">Mendatang (<?= $upcomingCount ?>)</a>
    <a class="kt-pill-tab <?= $tab === 'done' ? 'active' : '' ?>" href="kelola_event.php?tab=done&q=<?= urlencode($q) ?>">Selesai (<?= $doneCount ?>)</a>
</div>

<!-- Search & Status Filter -->
<form class="ke-toolbar" method="GET" action="kelola_event.php">
    <div class="ke-search-box">
        <i class="bi bi-search"></i>
        <input type="search" name="q" value="<?= h($q) ?>" placeholder="Cari Event....">
    </div>
    <select name="tab" class="ke-status-select" onchange="this.form.submit()">
        <option value="all" <?= $tab === 'all' ? 'selected' : '' ?>>Semua Status</option>
        <option value="upcoming" <?= $tab === 'upcoming' ? 'selected' : '' ?>>Mendatang</option>
        <option value="done" <?= $tab === 'done' ? 'selected' : '' ?>>Selesai</option>
    </select>
</form>

<!-- Event Cards -->
<div class="ke-list">
    <?php if (empty($filteredEvents)): ?>
        <div class="kt-card" style="text-align:center;padding:36px;color:var(--muted);font-size:13px;">
            Belum ada kegiatan untuk <?= h($club['nama_club']) ?> pada filter ini.
        </div>
    <?php else: ?>
        <?php foreach ($filteredEvents as $ev):
            $thumb = admin_asset_url($ev['gambar'] ?? '') ?: admin_asset_url($club['gambar'] ?? '') ?: resolve_ketua_club_img($club);
            $jam = substr((string)($ev['waktu'] ?? '16:00:00'), 0, 5);
        ?>
            <article class="ke-item">
                <div class="ke-thumb">
                    <?php if ($thumb): ?>
                        <img src="<?= h($thumb) ?>" alt="<?= h($ev['nama_event']) ?>">
                    <?php else: ?>
                        <i class="bi bi-calendar3" style="font-size:28px;color:var(--primary);"></i>
                    <?php endif; ?>
                </div>
                <div class="ke-info">
                    <h3><?= h($ev['nama_event']) ?></h3>
                    <div class="ke-meta">
                        <span><i class="bi bi-calendar3"></i> <?= h(format_indo_date($ev['tanggal'])) ?> &bull; <?= h(str_replace(':', '.', $jam)) ?> WIB</span>
                        <span><i class="bi bi-geo-alt"></i> <?= h($ev['lokasi'] ?: $club['lokasi']) ?></span>
                    </div>
                </div>
                <div>
                    <span class="kt-badge <?= $ev['is_upcoming'] ? 'kt-badge-green' : 'kt-badge-blue' ?>">
                        <?= $ev['is_upcoming'] ? 'Mendatang' : 'Selesai' ?>
                    </span>
                </div>
                <div class="ke-row-actions">
                    <a class="ke-icon-act" href="kelola_event.php?edit=<?= (int)$ev['id_event'] ?>" title="Edit kegiatan"><i class="bi bi-pencil"></i></a>
                    <a class="ke-icon-act del" href="kelola_event.php?delete=<?= (int)$ev['id_event'] ?>" title="Hapus kegiatan" onclick="return confirm('Hapus kegiatan <?= h($ev['nama_event']) ?>?')"><i class="bi bi-trash"></i></a>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php render_ketua_layout_end(); ?>
