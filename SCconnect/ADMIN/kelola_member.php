<?php
require_once __DIR__ . '/common_admin.php';

$ctx = require_ketua_auth();
$admin = $ctx['admin'];
$club = $ctx['club'];
$myClubId = (int)$ctx['id_club'];

// Export CSV khusus member club sendiri
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="member_' . slugify($club['nama_club']) . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['No', 'Nama', 'NIM', 'Email', 'Prodi', 'Status', 'Tanggal Bergabung']);
    $stExp = $conn->prepare("
        SELECT u.nama, u.nim, u.email, COALESCE(cm.prodi, u.prodi), cm.status, cm.tanggal_gabung
        FROM club_members cm
        JOIN users u ON cm.id_user = u.id_user
        WHERE cm.id_club = ?
        ORDER BY cm.id_member DESC
    ");
    $stExp->execute([$myClubId]);
    $no = 1;
    foreach ($stExp->fetchAll(PDO::FETCH_NUM) as $r) {
        fputcsv($out, array_merge([$no++], $r));
    }
    fclose($out);
    exit;
}

$msg = '';
$err = '';

// Approve / Reject / Delete member (STRICTLY WHERE id_club = $myClubId)
if (isset($_GET['action'], $_GET['id_member'])) {
    $idMember = (int)$_GET['id_member'];
    $act = $_GET['action'];
    try {
        $st = $conn->prepare("
            SELECT cm.*, u.nama AS nama_user
            FROM club_members cm
            JOIN users u ON cm.id_user = u.id_user
            WHERE cm.id_member = ? AND cm.id_club = ? LIMIT 1
        ");
        $st->execute([$idMember, $myClubId]);
        $info = $st->fetch();

        if (!$info) {
            $err = 'Akses ditolak: Anggota tersebut bukan bagian dari ' . $club['nama_club'] . '.';
        } elseif ($act === 'approve' || $act === 'reject') {
            $newStatus = $act === 'approve' ? 'Approved' : 'Rejected';
            $conn->prepare("UPDATE club_members SET status = ? WHERE id_member = ? AND id_club = ?")->execute([$newStatus, $idMember, $myClubId]);

            $judul = $newStatus === 'Approved' ? 'Pendaftaran Club Disetujui' : 'Status Pendaftaran Club';
            $pesan = $newStatus === 'Approved'
                ? "Selamat! Pendaftaran Anda untuk bergabung dengan {$club['nama_club']} telah disetujui oleh Ketua Club."
                : "Mohon maaf, pendaftaran Anda untuk {$club['nama_club']} belum dapat diterima saat ini.";
            $conn->prepare("INSERT INTO notifications (id_user, judul, pesan, status, created_at) VALUES (?, ?, ?, 'Unread', NOW())")
                 ->execute([$info['id_user'], $judul, $pesan]);

            $msg = "Permintaan {$info['nama_user']} berhasil di-" . ($newStatus === 'Approved' ? 'setujui' : 'tolak') . '!';
        } elseif ($act === 'delete') {
            $conn->prepare("DELETE FROM club_members WHERE id_member = ? AND id_club = ?")->execute([$idMember, $myClubId]);
            $msg = "Anggota {$info['nama_user']} berhasil dihapus dari {$club['nama_club']}.";
        }
    } catch (Exception $e) {
        $err = 'Gagal memproses data: ' . $e->getMessage();
    }
}

// Tambah Member Baru langsung ke Club Sendiri
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['add_member'])) {
    $uid = (int)($_POST['id_user'] ?? 0);
    if ($uid <= 0) {
        $err = 'Pilih mahasiswa yang akan ditambahkan.';
    } else {
        try {
            $chk = $conn->prepare("SELECT id_member FROM club_members WHERE id_user = ? AND id_club = ? LIMIT 1");
            $chk->execute([$uid, $myClubId]);
            if ($chk->fetch()) {
                $conn->prepare("UPDATE club_members SET status = 'Approved', tanggal_gabung = CURDATE() WHERE id_user = ? AND id_club = ?")
                     ->execute([$uid, $myClubId]);
            } else {
                $conn->prepare("INSERT INTO club_members (id_user, id_club, tanggal_gabung, alasan, status) VALUES (?, ?, CURDATE(), 'Ditambahkan oleh Ketua Club', 'Approved')")
                     ->execute([$uid, $myClubId]);
            }
            $conn->prepare("INSERT INTO notifications (id_user, judul, pesan, status, created_at) VALUES (?, ?, ?, 'Unread', NOW())")
                 ->execute([$uid, 'Ditambahkan ke ' . $club['nama_club'], "Ketua Club telah menambahkan Anda sebagai Anggota Aktif {$club['nama_club']}."]);
            $msg = 'Anggota baru berhasil ditambahkan ke ' . $club['nama_club'] . '!';
        } catch (Exception $e) {
            $err = 'Gagal menambahkan anggota: ' . $e->getMessage();
        }
    }
}

// Query counts strictly for $myClubId
$stC = $conn->prepare("SELECT COUNT(*) FROM club_members WHERE id_club = ?");
$stC->execute([$myClubId]);
$cntAll = (int)$stC->fetchColumn();

$stA = $conn->prepare("SELECT COUNT(*) FROM club_members WHERE id_club = ? AND status = 'Approved'");
$stA->execute([$myClubId]);
$cntActive = (int)$stA->fetchColumn();

$stP = $conn->prepare("SELECT COUNT(*) FROM club_members WHERE id_club = ? AND status = 'Pending'");
$stP->execute([$myClubId]);
$cntPending = (int)$stP->fetchColumn();

$stEvR = $conn->prepare("
    SELECT COUNT(*)
    FROM event_registrations er
    JOIN events e ON er.id_event = e.id_event
    WHERE e.id_club = ? AND er.status = 'Registered'
");
$stEvR->execute([$myClubId]);
$cntEventReg = (int)$stEvR->fetchColumn();

$view = $_GET['view'] ?? 'members'; // members | approvals
$tab = $_GET['tab'] ?? 'all';       // all | active | pending (for members) OR anggota | event (for approvals)
$q = trim($_GET['q'] ?? '');

// Ambil data member club ini saja
$members = [];
$eventRegs = [];
if ($view === 'approvals') {
    if ($tab === 'event') {
        $stEr = $conn->prepare("
            SELECT er.*, u.nama AS nama_user, u.nim, e.nama_event
            FROM event_registrations er
            JOIN users u ON er.id_user = u.id_user
            JOIN events e ON er.id_event = e.id_event
            WHERE e.id_club = ?
            ORDER BY er.tanggal_daftar DESC
        ");
        $stEr->execute([$myClubId]);
        $eventRegs = $stEr->fetchAll();
    } else {
        $sql = "
            SELECT cm.*, u.nama AS nama_user, u.nim, u.email, COALESCE(cm.prodi, u.prodi) AS prodi_val
            FROM club_members cm
            JOIN users u ON cm.id_user = u.id_user
            WHERE cm.id_club = ? AND cm.status = 'Pending'
        ";
        $params = [$myClubId];
        if ($q !== '') {
            $sql .= " AND (u.nama LIKE ? OR u.nim LIKE ?)";
            $params[] = "%$q%";
            $params[] = "%$q%";
        }
        $sql .= " ORDER BY cm.id_member DESC";
        $st = $conn->prepare($sql);
        $st->execute($params);
        $members = $st->fetchAll();
    }
} else {
    $sql = "
        SELECT cm.*, u.nama AS nama_user, u.nim, u.email, u.no_hp, COALESCE(cm.prodi, u.prodi) AS prodi_val
        FROM club_members cm
        JOIN users u ON cm.id_user = u.id_user
        WHERE cm.id_club = ?
    ";
    $params = [$myClubId];
    if ($tab === 'active') {
        $sql .= " AND cm.status = 'Approved'";
    } elseif ($tab === 'pending') {
        $sql .= " AND cm.status = 'Pending'";
    }
    if ($q !== '') {
        $sql .= " AND (u.nama LIKE ? OR u.nim LIKE ? OR u.email LIKE ?)";
        $params[] = "%$q%";
        $params[] = "%$q%";
        $params[] = "%$q%";
    }
    $sql .= " ORDER BY CASE WHEN cm.status = 'Pending' THEN 0 ELSE 1 END, cm.id_member DESC";
    $st = $conn->prepare($sql);
    $st->execute($params);
    $members = $st->fetchAll();
}

// Detail member jika klik icon mata
$detailMember = null;
if (isset($_GET['detail'])) {
    $stD = $conn->prepare("
        SELECT cm.*, u.nama AS nama_user, u.nim, u.email, u.no_hp, COALESCE(cm.prodi, u.prodi) AS prodi_val, u.fakultas
        FROM club_members cm
        JOIN users u ON cm.id_user = u.id_user
        WHERE cm.id_member = ? AND cm.id_club = ? LIMIT 1
    ");
    $stD->execute([(int)$_GET['detail'], $myClubId]);
    $detailMember = $stD->fetch() ?: null;
}

$stAllUsers = $conn->prepare("
    SELECT id_user, nama, nim FROM users
    WHERE id_user NOT IN (SELECT id_user FROM club_members WHERE id_club = ? AND status = 'Approved')
    ORDER BY nama ASC
");
$stAllUsers->execute([$myClubId]);
$allUsers = $stAllUsers->fetchAll();

render_ketua_layout_start('member', $ctx, [
    'title' => $view === 'approvals' ? 'Permintaan Persetujuan' : 'Kelola Member',
    'search_placeholder' => 'Name Member',
    'search_action' => 'kelola_member.php',
    'search_value' => $q
]);
?>
<style>
.km-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap; margin-bottom: 18px; }
.km-head h1 { margin: 0 0 4px; font-size: 25px; font-weight: 800; letter-spacing: -.4px; }
.km-head p { margin: 0; font-size: 13.5px; color: var(--muted); }
.km-head-actions { display: flex; gap: 10px; flex-wrap: wrap; }

.km-tabs-row { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 18px; }
.km-tabs { display: flex; gap: 10px; flex-wrap: wrap; }

.km-table-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: 16px;
    overflow-x: auto;
    box-shadow: 0 6px 22px rgba(128, 0, 32, .045);
}
.km-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.km-table th {
    padding: 14px 18px;
    text-align: left;
    font-size: 13px;
    font-weight: 800;
    color: var(--text);
    background: var(--bg);
    border-bottom: 1px solid var(--border);
}
.km-table td {
    padding: 13px 18px;
    border-bottom: 1px solid var(--border);
    vertical-align: middle;
}
.km-table tr:last-child td { border-bottom: 0; }
.km-act-icon {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    border: 1px solid #e5e7eb;
    background: #f9fafb;
    display: inline-grid;
    place-items: center;
    font-size: 14px;
    color: var(--text);
}
.km-act-icon:hover { border-color: var(--primary); color: var(--primary); }
.km-act-icon.del { background: #fff1f3; border-color: #f4c7d1; color: #dc2626; }
.km-btn-approve {
    background: var(--primary);
    color: #fff;
    padding: 7px 20px;
    border-radius: 9px;
    font-size: 12.5px;
    font-weight: 700;
    display: inline-block;
}
.km-btn-approve:hover { background: var(--primary-dark); }
.km-btn-reject {
    background: var(--surface);
    border: 1px solid #d5d7e0;
    color: var(--text);
    padding: 7px 20px;
    border-radius: 9px;
    font-size: 12.5px;
    font-weight: 700;
    display: inline-block;
    margin-left: 8px;
}
.km-btn-reject:hover { border-color: #dc2626; color: #dc2626; }
</style>

<?php if ($msg): ?>
    <div class="kt-alert kt-alert-success"><i class="bi bi-check-circle-fill"></i> <?= h($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
    <div class="kt-alert kt-alert-error"><i class="bi bi-exclamation-triangle-fill"></i> <?= h($err) ?></div>
<?php endif; ?>

<?php if ($detailMember): ?>
<section class="kt-card" style="margin-bottom:18px;border-color:var(--primary);">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
        <h2 style="margin:0;font-size:17px;font-weight:800;">Detail Anggota: <?= h($detailMember['nama_user']) ?></h2>
        <a href="kelola_member.php" class="kt-btn kt-btn-outline kt-btn-sm">Tutup</a>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;font-size:13px;">
        <div><small style="color:var(--muted);display:block;">NIM</small><strong><?= h($detailMember['nim']) ?></strong></div>
        <div><small style="color:var(--muted);display:block;">Email</small><strong><?= h($detailMember['email']) ?></strong></div>
        <div><small style="color:var(--muted);display:block;">No HP</small><strong><?= h($detailMember['no_hp'] ?: '-') ?></strong></div>
        <div><small style="color:var(--muted);display:block;">Prodi / Fakultas</small><strong><?= h($detailMember['prodi_val'] ?: '-') ?></strong></div>
        <div style="grid-column:1/-1;"><small style="color:var(--muted);display:block;">Alasan Bergabung</small><span><?= h($detailMember['alasan'] ?: '-') ?></span></div>
    </div>
</section>
<?php endif; ?>

<!-- Form Tambah Member (toggle) -->
<section class="kt-card" id="addMemberBox" hidden style="margin-bottom:18px;">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
        <h2 style="margin:0;font-size:16px;font-weight:800;">Tambah Anggota ke <?= h($club['nama_club']) ?></h2>
        <button type="button" class="kt-btn kt-btn-outline kt-btn-sm" onclick="document.getElementById('addMemberBox').hidden=true">Tutup</button>
    </div>
    <form method="POST" action="kelola_member.php" style="display:flex;gap:12px;align-items:end;flex-wrap:wrap;">
        <input type="hidden" name="add_member" value="1">
        <div class="kt-field" style="flex:1;min-width:240px;">
            <label>Pilih Mahasiswa</label>
            <select name="id_user" required>
                <option value="">-- Pilih Mahasiswa Terdaftar --</option>
                <?php foreach ($allUsers as $u): ?>
                    <option value="<?= (int)$u['id_user'] ?>"><?= h($u['nama']) ?> (<?= h($u['nim']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="kt-btn kt-btn-primary" style="height:41px;">Tambahkan Sebagai Anggota Aktif</button>
    </form>
</section>

<?php if ($view === 'approvals'): ?>
    <!-- VIEW: Permintaan Persetujuan (sesuai gambar 2) -->
    <div class="km-head">
        <div>
            <h1>Permintaan Persetujuan</h1>
            <p>Tinjau dan setujui permintaan bergabung ke <?= h($club['nama_club']) ?>.</p>
        </div>
        <div class="km-head-actions">
            <a href="kelola_member.php" class="kt-btn kt-btn-outline"><i class="bi bi-people"></i> Kembali ke Kelola Member</a>
        </div>
    </div>

    <div class="km-tabs-row">
        <div class="km-tabs">
            <a class="kt-pill-tab <?= $tab !== 'event' ? 'active' : '' ?>" href="kelola_member.php?view=approvals&tab=anggota">
                Pendaftaran Anggota (<?= $cntPending ?>)
            </a>
            <a class="kt-pill-tab <?= $tab === 'event' ? 'active' : '' ?>" href="kelola_member.php?view=approvals&tab=event">
                Pendaftaran Event (<?= $cntEventReg ?>)
            </a>
        </div>
    </div>

    <?php if ($tab === 'event'): ?>
        <div class="km-table-card">
            <table class="km-table">
                <thead>
                    <tr>
                        <th>No</th><th>Nama</th><th>NIM</th><th>Event</th><th>Tanggal Daftar</th><th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($eventRegs)): ?>
                        <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:26px;">Belum ada pendaftaran event untuk <?= h($club['nama_club']) ?>.</td></tr>
                    <?php else: ?>
                        <?php foreach ($eventRegs as $i => $er): ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td><strong><?= h($er['nama_user']) ?></strong></td>
                                <td><?= h($er['nim']) ?></td>
                                <td><?= h($er['nama_event']) ?></td>
                                <td><?= h(format_slash_date($er['tanggal_daftar'])) ?></td>
                                <td><span class="kt-badge kt-badge-green"><?= h($er['status']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="km-table-card">
            <table class="km-table">
                <thead>
                    <tr>
                        <th>No</th><th>Nama</th><th>NIM</th><th>Tanggal</th><th>Status</th><th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($members)): ?>
                        <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:28px;">Tidak ada permintaan persetujuan yang menunggu untuk <?= h($club['nama_club']) ?>.</td></tr>
                    <?php else: ?>
                        <?php foreach ($members as $i => $m): ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td><strong><?= h($m['nama_user']) ?></strong></td>
                                <td><?= h($m['nim']) ?></td>
                                <td><?= h(format_slash_date($m['tanggal_gabung'])) ?></td>
                                <td><span class="kt-badge kt-badge-yellow">Menunggu</span></td>
                                <td style="white-space:nowrap;">
                                    <a class="km-btn-approve" href="kelola_member.php?view=approvals&action=approve&id_member=<?= (int)$m['id_member'] ?>" onclick="return confirm('Setujui <?= h($m['nama_user']) ?> bergabung ke <?= h($club['nama_club']) ?>?')">Setujui</a>
                                    <a class="km-btn-reject" href="kelola_member.php?view=approvals&action=reject&id_member=<?= (int)$m['id_member'] ?>" onclick="return confirm('Tolak pengajuan <?= h($m['nama_user']) ?>?')">Tolak</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

<?php else: ?>
    <!-- VIEW: Kelola Member (sesuai gambar 4) -->
    <div class="km-head">
        <div>
            <h1>Kelola Member</h1>
            <p>Kelola data anggota club <?= h($club['nama_club']) ?> kamu.</p>
        </div>
        <div class="km-head-actions">
            <a href="kelola_member.php?export=csv" class="kt-btn kt-btn-outline"><i class="bi bi-download"></i> Export</a>
            <button type="button" class="kt-btn kt-btn-primary" onclick="document.getElementById('addMemberBox').hidden = !document.getElementById('addMemberBox').hidden;">
                + Tambah Member
            </button>
        </div>
    </div>

    <div class="km-tabs-row">
        <div class="km-tabs">
            <a class="kt-pill-tab <?= $tab === 'all' ? 'active' : '' ?>" href="kelola_member.php?tab=all&q=<?= urlencode($q) ?>">Semua Member (<?= $cntAll ?>)</a>
            <a class="kt-pill-tab <?= $tab === 'active' ? 'active' : '' ?>" href="kelola_member.php?tab=active&q=<?= urlencode($q) ?>">Anggota Aktif (<?= $cntActive ?>)</a>
            <a class="kt-pill-tab <?= $tab === 'pending' ? 'active' : '' ?>" href="kelola_member.php?view=approvals">Menunggu (<?= $cntPending ?>)</a>
        </div>

        <form method="GET" action="kelola_member.php">
            <input type="hidden" name="q" value="<?= h($q) ?>">
            <select name="tab" onchange="this.form.submit()" class="kt-btn kt-btn-outline kt-btn-sm" style="height:38px;">
                <option value="all" <?= $tab === 'all' ? 'selected' : '' ?>>Filter: Semua</option>
                <option value="active" <?= $tab === 'active' ? 'selected' : '' ?>>Filter: Aktif</option>
                <option value="pending" <?= $tab === 'pending' ? 'selected' : '' ?>>Filter: Menunggu</option>
            </select>
        </form>
    </div>

    <div class="km-table-card">
        <table class="km-table">
            <thead>
                <tr>
                    <th>No</th><th>Nama</th><th>NIM</th><th>Status</th><th>Tanggal Bergabung</th><th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($members)): ?>
                    <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:28px;">Belum ada data anggota di <?= h($club['nama_club']) ?>.</td></tr>
                <?php else: ?>
                    <?php foreach ($members as $i => $m): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><strong><?= h($m['nama_user']) ?></strong></td>
                            <td><?= h($m['nim']) ?></td>
                            <td>
                                <?php if ($m['status'] === 'Approved'): ?>
                                    <span class="kt-badge kt-badge-green"><i class="bi bi-check-circle-fill"></i> Aktif</span>
                                <?php elseif ($m['status'] === 'Pending'): ?>
                                    <span class="kt-badge kt-badge-yellow">Menunggu</span>
                                <?php else: ?>
                                    <span class="kt-badge kt-badge-red">Ditolak</span>
                                <?php endif; ?>
                            </td>
                            <td><?= h(format_slash_date($m['tanggal_gabung'])) ?></td>
                            <td style="white-space:nowrap;">
                                <a class="km-act-icon" href="kelola_member.php?detail=<?= (int)$m['id_member'] ?>" title="Lihat detail anggota"><i class="bi bi-eye"></i></a>
                                <?php if ($m['status'] === 'Pending'): ?>
                                    <a class="km-act-icon" href="kelola_member.php?action=approve&id_member=<?= (int)$m['id_member'] ?>" title="Setujui" style="color:#16a34a;"><i class="bi bi-check-lg"></i></a>
                                <?php endif; ?>
                                <a class="km-act-icon del" href="kelola_member.php?action=delete&id_member=<?= (int)$m['id_member'] ?>" title="Hapus anggota" onclick="return confirm('Hapus <?= h($m['nama_user']) ?> dari <?= h($club['nama_club']) ?>?')"><i class="bi bi-trash"></i></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php render_ketua_layout_end(); ?>
