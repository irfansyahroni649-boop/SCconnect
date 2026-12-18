<?php
require_once __DIR__ . '/common.php';

$user = get_logged_user();
$userId = (int)($user['id_user'] ?? 1);
$title = 'Explore Club';

// Ambil kategori dari database (urutan: Semua, Olahraga, Seni, Esport, Teknologi, Sosial, Lainnya)
$dbCategories = get_categories();
$categories = ['Semua'];
foreach ($dbCategories as $cat) {
    $categories[] = $cat['nama_category'];
}

$initial_cat = trim($_GET['category'] ?? 'Semua');
if (!in_array($initial_cat, $categories, true)) {
    $initial_cat = 'Semua';
}

$search_query = trim($_GET['q'] ?? '');
$savedIds = get_saved_club_ids($userId);

// Ambil clubs dari database tabel clubs & categories
try {
    $stmt = $conn->query("
        SELECT c.*, cat.nama_category as category,
               COALESCE(NULLIF(c.ketua_club, ''), adm.nama_admin, 'Pengurus Club') as leader_name,
               (SELECT COUNT(*) FROM club_members WHERE id_club = c.id_club AND status = 'Approved') as members_count
        FROM clubs c
        LEFT JOIN categories cat ON c.id_category = cat.id_category
        LEFT JOIN admins adm ON c.id_admin = adm.id_admin
        ORDER BY c.id_club ASC
    ");
    $dbClubs = $stmt->fetchAll();
} catch (PDOException $e) {
    $dbClubs = [];
}

$clubsList = [];
foreach ($dbClubs as $c) {
    $clubsList[] = format_club_data($c);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($title) ?> - SCconnect</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
<?php include 'style_explore.php'; ?>
</head>
<body>
<?php render_header('Explore Club'); ?>
<main class="main">
    <div class="content-inner">
        <h1 class="page-title">Explore Club</h1>
        <p class="page-subtitle">Temukan komunitas berdasarkan minatmu.</p>

        <div class="filters" id="filters" role="tablist" aria-label="Filter kategori club">
            <?php foreach ($categories as $cat): ?>
                <button class="filter <?= $cat === $initial_cat ? 'active' : '' ?>" type="button" data-category="<?= h($cat) ?>">
                    <?= h($cat) ?>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="club-grid" id="clubGrid">
            <?php foreach ($clubsList as $club):
                $isSaved = in_array((int)$club['id_club'], $savedIds, true);
                $flagImg = $club['flag'] ?: club_image($club['image']);
                $imgMeta = $flagImg ? get_club_image_style($flagImg) : null;
                $fallbackBg = get_club_fallback_theme($club['category']);
            ?>
                <article class="club-card"
                         data-category="<?= h($club['category']) ?>"
                         data-search="<?= h(strtolower($club['name'] . ' ' . $club['category'] . ' ' . $club['description'] . ' ' . $club['leader'])) ?>">
                    <button type="button"
                            class="save-club-btn <?= $isSaved ? 'saved' : '' ?>"
                            data-club-id="<?= (int)$club['id_club'] ?>"
                            title="<?= $isSaved ? 'Hapus dari Club Tersimpan' : 'Simpan ke Club Tersimpan' ?>"
                            aria-label="<?= $isSaved ? 'Hapus dari Club Tersimpan' : 'Simpan ke Club Tersimpan' ?>">
                        <i class="bi <?= $isSaved ? 'bi-bookmark-fill' : 'bi-bookmark' ?>"></i>
                    </button>

                    <a class="club-card-link" href="detail_club.php?id=<?= (int)$club['id_club'] ?>&club=<?= h($club['slug']) ?>">
                        <!-- Tempat simpan gambar Bendera per UKM -->
                        <div class="club-card-image" style="background: <?= h($imgMeta ? $imgMeta['bg'] : $fallbackBg) ?>;">
                            <?php if ($flagImg): ?>
                                <img src="<?= h($flagImg) ?>"
                                     alt="Bendera <?= h($club['name']) ?>"
                                     style="object-fit: <?= $imgMeta['fit'] ?>; object-position: <?= $imgMeta['pos'] ?>; padding: <?= $imgMeta['pad'] ?>; clip-path: <?= $imgMeta['clip'] ?>;"
                                     loading="lazy">
                            <?php else: ?>
                                <div class="club-card-fallback">
                                    <span class="fallback-badge"><i class="bi <?= h($club['icon']) ?>"></i></span>
                                    <span><?= h($club['category']) ?></span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="club-card-body">
                            <h2><?= h($club['name']) ?></h2>
                            <p class="category"><?= h($club['category']) ?></p>
                            <p class="desc"><?= h(mb_strimwidth($club['description'], 0, 82, '...')) ?></p>
                            <p class="members">(<?= h($club['count']) ?>)</p>
                            <span class="outline-btn">Lihat Club <i class="bi bi-arrow-right"></i></span>
                        </div>
                    </a>
                </article>
            <?php endforeach; ?>
        </div>

        <p id="emptyMessage" class="page-subtitle" style="margin-top:24px;" hidden>Club tidak ditemukan.</p>
    </div>
</main>

<script>
(() => {
    const filters = [...document.querySelectorAll('.filter')];
    const cards = [...document.querySelectorAll('.club-card')];
    const search = document.getElementById('topSearch');
    let selected = <?= json_encode($initial_cat) ?>;

    function filterClubs() {
        const q = (search?.value || '').toLowerCase().trim();
        let shown = 0;
        cards.forEach(card => {
            const ok = (selected === 'Semua' || card.dataset.category === selected) && card.dataset.search.includes(q);
            card.hidden = !ok;
            card.style.display = ok ? 'flex' : 'none';
            if (ok) shown++;
        });
        document.getElementById('emptyMessage').hidden = shown > 0;
    }

    filters.forEach(btn => btn.addEventListener('click', () => {
        selected = btn.dataset.category;
        filters.forEach(b => b.classList.toggle('active', b === btn));
        filterClubs();
    }));

    search?.addEventListener('input', filterClubs);

    if ((search && search.value.trim().length > 0) || selected !== 'Semua') {
        filterClubs();
    }

    document.querySelectorAll('.save-club-btn').forEach(btn => {
        btn.addEventListener('click', async (e) => {
            e.preventDefault();
            e.stopPropagation();
            const clubId = btn.dataset.clubId;
            try {
                const body = new URLSearchParams({ action: 'toggle_save', id_club: clubId });
                const res = await fetch('club_action.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body.toString(),
                    credentials: 'same-origin'
                });
                const data = await res.json();
                if (data.success) {
                    btn.classList.toggle('saved', !!data.saved);
                    const icon = btn.querySelector('i');
                    if (icon) icon.className = data.saved ? 'bi bi-bookmark-fill' : 'bi bi-bookmark';
                    btn.title = data.saved ? 'Hapus dari Club Tersimpan' : 'Simpan ke Club Tersimpan';
                }
            } catch (err) {
                console.error(err);
            }
        });
    });
})();
</script>
</body>
</html>
