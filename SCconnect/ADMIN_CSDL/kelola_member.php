<?php
require_once __DIR__ . '/common_admin.php';

$admin = require_admin_auth();
$allClubs = get_admin_clubs();
$msg = '';
$err = '';

// Handle Approve / Reject / Delete Keanggotaan
if (isset($_GET['action'], $_GET['id_member'])) {
    $idMember = (int)$_GET['id_member'];
    $act = $_GET['action'];
    try {
        $st = $conn->prepare("
            SELECT cm.*, u.nama AS nama_user, c.nama_club
            FROM club_members cm
            JOIN users u ON cm.id_user = u.id_user
            JOIN clubs c ON cm.id_club = c.id_club
            WHERE cm.id_member = ? LIMIT 1
        ");
        $st->execute([$idMember]);
        $info = $st->fetch();

        if ($info) {
            if ($act === 'approve' || $act === 'reject') {
                $newStatus = $act === 'approve' ? 'Approved' : 'Rejected';
                $conn->prepare("UPDATE club_members SET status = ? WHERE id_member = ?")->execute([$newStatus, $idMember]);
                $judul = $newStatus === 'Approved' ? 'Pendaftaran Club Disetujui' : 'Status Pendaftaran Club';
                $pesan = $newStatus === 'Approved'
                    ? "Selamat! Pendaftaran Anda untuk bergabung dengan club {$info['nama_club']} telah disetujui."
                    : "Mohon maaf, pendaftaran Anda untuk club {$info['nama_club']} belum dapat diterima saat ini.";
                $conn->prepare("INSERT INTO notifications (id_user, judul, pesan, status, created_at) VALUES (?, ?, ?, 'Unread', NOW())")
                     ->execute([$info['id_user'], $judul, $pesan]);
                $msg = "Status {$info['nama_user']} di {$info['nama_club']} diperbarui menjadi {$newStatus} dan notifikasi terkirim ke user.";
            } elseif ($act === 'delete') {
                $conn->prepare("DELETE FROM club_members WHERE id_member = ?")->execute([$idMember]);
                $msg = "Data keanggotaan {$info['nama_user']} di {$info['nama_club']} berhasil dihapus.";
            }
        }
    } catch (Exception $e) {
        $err = "Gagal memproses data member: " . $e->getMessage();
    }
}

// Handle Tambah Member Manual oleh Admin
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['add_member_manual'])) {
    $uid = (int)($_POST['id_user'] ?? 0);
    $cid = (int)($_POST['id_club'] ?? 0);
    $status = in_array($_POST['status'] ?? 'Approved', ['Approved', 'Pending'], true) ? $_POST['status'] : 'Approved';
    if ($uid <= 0 || $cid <= 0) {
        $err = "Pilih mahasiswa dan club terlebih dahulu.";
    } else {
        try {
            $chk = $conn->prepare("SELECT id_member FROM club_members WHERE id_user = ? AND id_club = ? LIMIT 1");
            $chk->execute([$uid, $cid]);
            if ($chk->fetch()) {
                $conn->prepare("UPDATE club_members SET status = ?, tanggal_gabung = CURDATE() WHERE id_user = ? AND id_club = ?")
                     ->execute([$status, $uid, $cid]);
            } else {
                $conn->prepare("INSERT INTO club_members (id_user, id_club, tanggal_gabung, alasan, status) VALUES (?, ?, CURDATE(), 'Ditambahkan langsung oleh Admin', ?)")
                     ->execute([$uid, $cid, $status]);
            }
            $cName = $conn->query("SELECT nama_club FROM clubs WHERE id_club = " . $cid)->fetchColumn() ?: 'Club';
            $conn->prepare("INSERT INTO notifications (id_user, judul, pesan, status, created_at) VALUES (?, ?, ?, 'Unread', NOW())")
                 ->execute([$uid, 'Keanggotaan Club Diperbarui', "Admin telah menambahkan Anda ke club {$cName} dengan status {$status}."]);
            $msg = "Mahasiswa berhasil ditambahkan ke {$cName} ({$status}).";
        } catch (Exception $e) {
            $err = "Gagal menambahkan anggota: " . $e->getMessage();
        }
    }
}

$statusFilter = $_GET['status'] ?? 'Semua';
if (!in_array($statusFilter, ['Semua', 'Pending', 'Approved', 'Rejected'], true)) {
    $statusFilter = 'Semua';
}
$clubFilter = (int)($_GET['club_id'] ?? 0);
$q = trim($_GET['q'] ?? '');

$sql = "
    SELECT cm.*, u.nama AS nama_user, u.nim, u.email, u.no_hp, u.prodi AS user_prodi, u.foto,
           c.nama_club, cat.nama_category
    FROM club_members cm
    JOIN users u ON cm.id_user = u.id_user
    JOIN clubs c ON cm.id_club = c.id_club
    LEFT JOIN categories cat ON c.id_category = cat.id_category
    WHERE 1=1
";
$params = [];
if ($statusFilter !== 'Semua') {
    $sql .= " AND cm.status = ?";
    $params[] = $statusFilter;
}
if ($clubFilter > 0) {
    $sql .= " AND cm.id_club = ?";
    $params[] = $clubFilter;
}
if ($q !== '') {
    $sql .= " AND (u.nama LIKE ? OR u.nim LIKE ? OR u.email LIKE ? OR c.nama_club LIKE ?)";
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
}
$sql .= " ORDER BY CASE WHEN cm.status = 'Pending' THEN 0 ELSE 1 END, cm.id_member DESC";
$stMem = $conn->prepare($sql);
$stMem->execute($params);
$members = $stMem->fetchAll();

// Hitung ringkasan status
$cntAll = (int)$conn->query("SELECT COUNT(*) FROM club_members")->fetchColumn();
$cntPending = (int)$conn->query("SELECT COUNT(*) FROM club_members WHERE status = 'Pending'")->fetchColumn();
$cntApproved = (int)$conn->query("SELECT COUNT(*) FROM club_members WHERE status = 'Approved'")->fetchColumn();
$cntRejected = (int)$conn->query("SELECT COUNT(*) FROM club_members WHERE status = 'Rejected'")->fetchColumn();

// Daftar seluruh user mahasiswa terdaftar
$allUsers = $conn->query("
    SELECT u.*,
           (SELECT COUNT(*) FROM club_members WHERE id_user = u.id_user AND status = 'Approved') AS joined_clubs
    FROM users u
    ORDER BY u.id_user DESC
")->fetchAll();

render_admin_layout_start('member', $admin, [
    'title' => 'Kelola Member',
    'search_placeholder' => 'Name Member',
    'search_action' => 'kelola_member.php',
    'search_value' => $q
]);
?>

<div style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:20px;">
    <div>
        <h1 style="margin:0 0 4px;font-size:24px;font-weight:800;">Kelola Member &amp; Pengajuan</h1>
        <p style="margin:0;font-size:13px;color:var(--muted);">Setujui pendaftaran club mahasiswa, kelola anggota aktif, dan pantau seluruh akun mahasiswa.</p>
    </div>
    <a href="laporan.php?export=members" class="adm-btn adm-btn-outline">
        <i class="bi bi-download"></i> Export CSV Member
    </a>
</div>

<?php if ($msg): ?>
    <div class="adm-alert adm-alert-success"><i class="bi bi-check-circle-fill"></i> <?= h($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
    <div class="adm-alert adm-alert-error"><i class="bi bi-exclamation-triangle-fill"></i> <?= h($err) ?></div>
<?php endif; ?>

<!-- Tambah Anggota Manual & Filter Tabs -->
<section class="adm-card" style="margin-bottom:20px;">
    <form method="POST" action="kelola_member.php" class="adm-grid-member-form">
        <input type="hidden" name="add_member_manual" value="1">
        <div class="adm-field">
            <label>Tambah Mahasiswa ke Club</label>
            <select name="id_user" required>
                <option value="">-- Pilih Mahasiswa --</option>
                <?php foreach ($allUsers as $u): ?>
                    <option value="<?= (int)$u['id_user'] ?>"><?= h($u['nama']) ?> (<?= h($u['nim']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="adm-field">
            <label>Pilih Club</label>
            <select name="id_club" required>
                <option value="">-- Pilih Club --</option>
                <?php foreach ($allClubs as $c): ?>
                    <option value="<?= (int)$c['id_club'] ?>"><?= h($c['nama_club']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="adm-field">
            <label>Status Awal</label>
            <select name="status">
                <option value="Approved">Approved</option>
                <option value="Pending">Pending</option>
            </select>
        </div>
        <button type="submit" class="adm-btn adm-btn-primary" style="height:41px;">
            <i class="bi bi-person-plus-fill"></i> Tambahkan
        </button>
    </form>
</section>

<!-- Tabel Pengajuan & Anggota Club -->
<section class="adm-card" style="margin-bottom:22px;">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px;">
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <?php
            $statusTabs = [
                'Semua'    => "Semua ({$cntAll})",
                'Pending'  => "Menunggu ({$cntPending})",
                'Approved' => "Disetujui ({$cntApproved})",
                'Rejected' => "Ditolak ({$cntRejected})"
            ];
            foreach ($statusTabs as $sk => $sl):
                $act = $statusFilter === $sk;
            ?>
                <a href="kelola_member.php?status=<?= h($sk) ?>&club_id=<?= $clubFilter ?>&q=<?= urlencode($q) ?>"
                   class="adm-btn adm-btn-sm <?= $act ? 'adm-btn-primary' : 'adm-btn-outline' ?>">
                    <?= h($sl) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <form method="GET" action="kelola_member.php" style="display:flex;gap:8px;">
            <input type="hidden" name="status" value="<?= h($statusFilter) ?>">
            <input type="hidden" name="q" value="<?= h($q) ?>">
            <select name="club_id" onchange="this.form.submit()" style="padding:7px 12px;border-radius:8px;border:1px solid var(--border);font-size:12px;font-weight:600;">
                <option value="0">Semua Club</option>
                <?php foreach ($allClubs as $c): ?>
                    <option value="<?= (int)$c['id_club'] ?>" <?= $clubFilter === (int)$c['id_club'] ? 'selected' : '' ?>><?= h($c['nama_club']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <div class="adm-table-wrap">
        <table class="adm-table">
            <thead>
                <tr>
                    <th>Mahasiswa</th>
                    <th>NIM &amp; Prodi</th>
                    <th>Club</th>
                    <th>Tanggal</th>
                    <th>Alasan Bergabung</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($members)): ?>
                    <tr><td colspan="7" style="text-align:center;color:var(--muted);padding:26px;">Belum ada data member sesuai filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($members as $m):
                        $av = admin_avatar_url($m['foto'] ?? '');
                        $pillCls = $m['status'] === 'Approved' ? 'adm-pill-approved' : ($m['status'] === 'Pending' ? 'adm-pill-pending' : 'adm-pill-rejected');
                    ?>
                        <tr>
                            <td>
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <span class="adm-avatar" style="width:36px;height:36px;">
                                        <?php if ($av): ?><img src="<?= h($av) ?>" alt=""><?php else: ?><i class="bi bi-person-fill"></i><?php endif; ?>
                                    </span>
                                    <div>
                                        <strong><?= h($m['nama_user']) ?></strong><br>
                                        <small style="color:var(--muted);"><?= h($m['email']) ?></small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <strong><?= h($m['nim'] ?: '-') ?></strong><br>
                                <small style="color:var(--muted);"><?= h($m['prodi'] ?: ($m['user_prodi'] ?: '-')) ?></small>
                            </td>
                            <td><strong style="color:var(--primary);"><?= h($m['nama_club']) ?></strong></td>
                            <td><?= h(format_indo_date($m['tanggal_gabung'])) ?></td>
                            <td style="max-width:240px;"><small><?= h($m['alasan'] ?: '-') ?></small></td>
                            <td><span class="adm-pill <?= $pillCls ?>"><?= h($m['status']) ?></span></td>
                            <td style="white-space:nowrap;">
                                <?php if ($m['status'] !== 'Approved'): ?>
                                    <a class="adm-btn adm-btn-success adm-btn-sm" href="kelola_member.php?action=approve&id_member=<?= (int)$m['id_member'] ?>&status=<?= h($statusFilter) ?>" onclick="return confirm('Setujui keanggotaan <?= h($m['nama_user']) ?>?')"><i class="bi bi-check-lg"></i> Setujui</a>
                                <?php endif; ?>
                                <?php if ($m['status'] !== 'Rejected'): ?>
                                    <a class="adm-btn adm-btn-outline adm-btn-sm" href="kelola_member.php?action=reject&id_member=<?= (int)$m['id_member'] ?>&status=<?= h($statusFilter) ?>" onclick="return confirm('Tolak pengajuan <?= h($m['nama_user']) ?>?')"><i class="bi bi-x-lg"></i> Tolak</a>
                                <?php endif; ?>
                                <a class="adm-btn adm-btn-danger adm-btn-sm" href="kelola_member.php?action=delete&id_member=<?= (int)$m['id_member'] ?>&status=<?= h($statusFilter) ?>" onclick="return confirm('Hapus data keanggotaan ini?')"><i class="bi bi-trash"></i></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- Akun Mahasiswa Terdaftar -->
<section class="adm-card">
    <h2 style="margin:0 0 12px;font-size:17px;font-weight:800;">Semua Akun Mahasiswa Terdaftar (<?= count($allUsers) ?>)</h2>
    <div class="adm-table-wrap">
        <table class="adm-table">
            <thead>
                <tr>
                    <th>Nama Mahasiswa</th>
                    <th>NIM</th>
                    <th>Email &amp; No HP</th>
                    <th>Prodi &amp; Fakultas</th>
                    <th>Club Diikuti</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($allUsers as $u): ?>
                    <tr>
                        <td><strong><?= h($u['nama']) ?></strong></td>
                        <td><?= h($u['nim']) ?></td>
                        <td><?= h($u['email']) ?><br><small style="color:var(--muted);"><?= h($u['no_hp'] ?: '-') ?></small></td>
                        <td><?= h($u['prodi'] ?: '-') ?><br><small style="color:var(--muted);"><?= h($u['fakultas'] ?: '-') ?></small></td>
                        <td><span class="adm-pill adm-pill-info"><?= (int)$u['joined_clubs'] ?> Club Aktif</span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php render_admin_layout_end(); ?>
