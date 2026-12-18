<?php
require_once __DIR__.'/common.php';

// Handle Clear Read notifications
if (isset($_GET['action']) && $_GET['action'] === 'clear_read') {
    $u = get_logged_user();
    $uid = $u['id_user'] ?? 1;
    $stmt = $conn->prepare("DELETE FROM notifications WHERE id_user = ? AND status = 'Read'");
    $stmt->execute([$uid]);
    header('Location: notifikasi.php');
    exit;
}

// Handle Mark All Read action
if (isset($_GET['action']) && $_GET['action'] === 'mark_all_read') {
    $u = get_logged_user();
    $uid = $u['id_user'] ?? 1;
    $stmt = $conn->prepare("UPDATE notifications SET status = 'Read' WHERE id_user = ?");
    $stmt->execute([$uid]);

    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    }
    header('Location: notifikasi.php');
    exit;
}

// Handle Mark Single Read action
if (isset($_GET['mark_read'])) {
    $id = (int)$_GET['mark_read'];
    $u = get_logged_user();
    $uid = $u['id_user'] ?? 1;
    $stmt = $conn->prepare("UPDATE notifications SET status = 'Read' WHERE id_notification = ? AND id_user = ?");
    $stmt->execute([$id, $uid]);

    $target = $_GET['redirect'] ?? 'notifikasi.php';
    header('Location: '.$target);
    exit;
}

$title = 'Notifikasi';
$notifications = get_notifications();
$unread_total = get_unread_notif_count();

// Count per category
$counts = ['all' => count($notifications), 'pendaftaran' => 0, 'jadwal' => 0, 'kegiatan' => 0, 'sistem' => 0];
foreach ($notifications as $n) {
    if (isset($counts[$n['category']])) {
        $counts[$n['category']]++;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($title) ?> - SCconnect</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
<?php include 'style_explore.php'; ?>
</head>
<body>
<?php render_header('Notifikasi'); ?>
<main class="main">
    <div class="content-inner" style="max-width: 950px;">
        <div class="notif-header">
            <div>
                <h1>Notifikasi</h1>
                <p>Dapatkan informasi terbaru tentang club, kegiatan, dan pendaftaran kamu.</p>
            </div>
            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                <button class="mark-all-btn" id="markAllBtn" type="button" title="Tandai semua notifikasi sudah dibaca">
                    <i class="bi bi-check-circle"></i> Tandai Semua Dibaca
                </button>
                <a class="mark-all-btn" href="notifikasi.php?action=clear_read" onclick="return confirm('Hapus semua notifikasi yang sudah dibaca?')" style="color:var(--primary);">
                    <i class="bi bi-trash3"></i> Bersihkan Dibaca
                </a>
            </div>
        </div>

        <div class="notif-tabs" id="notifFilterTabs">
            <button class="notif-tab active" data-category="all" type="button">Semua (<?= $counts['all'] ?>)</button>
            <button class="notif-tab" data-category="pendaftaran" type="button">Pendaftaran (<?= $counts['pendaftaran'] ?>)</button>
            <button class="notif-tab" data-category="jadwal" type="button">Jadwal (<?= $counts['jadwal'] ?>)</button>
            <button class="notif-tab" data-category="kegiatan" type="button">Kegiatan (<?= $counts['kegiatan'] ?>)</button>
            <button class="notif-tab" data-category="sistem" type="button">Sistem (<?= $counts['sistem'] ?>)</button>
        </div>

        <div class="notif-list" id="notifList">
            <?php foreach ($notifications as $item): ?>
                <a class="notif-item <?= $item['read'] ? 'read' : 'unread' ?>" 
                   href="notifikasi.php?mark_read=<?= $item['id'] ?>&redirect=<?= urlencode($item['link']) ?>"
                   data-category="<?= h($item['category']) ?>"
                   data-id="<?= $item['id'] ?>">
                    <div class="notif-icon-circle <?= h($item['color']) ?>">
                        <?php if ($item['category'] === 'sistem'): ?>
                            <span style="font-size: 8px; font-weight: 800; letter-spacing: -0.5px;">SCconnect</span>
                        <?php else: ?>
                            <i class="bi <?= h($item['icon']) ?>"></i>
                        <?php endif; ?>
                    </div>
                    <div class="notif-body">
                        <h3><?= h($item['title']) ?></h3>
                        <p><?= h($item['message']) ?></p>
                        <small><?= h($item['date']) ?></small>
                    </div>
                    <div class="notif-unread-dot" title="Belum dibaca"></div>
                </a>
            <?php endforeach; ?>
        </div>

        <p id="emptyNotifMessage" class="page-subtitle" style="text-align: center; margin-top: 40px;" <?= count($notifications) > 0 ? 'hidden' : '' ?>>
            Belum ada notifikasi pada kategori ini.
        </p>
    </div>
</main>

<script>
(function(){
    const tabs = [...document.querySelectorAll('.notif-tab')];
    const items = [...document.querySelectorAll('.notif-item')];
    const markAllBtn = document.getElementById('markAllBtn');
    let activeCategory = 'all';

    function filterItems() {
        let count = 0;
        items.forEach(item => {
            const matches = activeCategory === 'all' || item.dataset.category === activeCategory;
            item.style.display = matches ? 'flex' : 'none';
            if (matches) count++;
        });
        document.getElementById('emptyNotifMessage').hidden = count > 0;
    }

    tabs.forEach(tab => {
        tab.addEventListener('click', () => {
            tabs.forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            activeCategory = tab.dataset.category;
            filterItems();
        });
    });

    markAllBtn?.addEventListener('click', () => {
        fetch('notifikasi.php?action=mark_all_read', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(() => {
            items.forEach(item => {
                item.classList.remove('unread');
                item.classList.add('read');
            });
            document.querySelectorAll('.notif-count').forEach(el => el.remove());
        })
        .catch(() => {
            window.location.href = 'notifikasi.php?action=mark_all_read';
        });
    });
})();
</script>
</script>
</body>
</html>

