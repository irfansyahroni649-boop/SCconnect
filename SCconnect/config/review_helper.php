<?php
// config/review_helper.php - Pengaturan siklus Review 4 bulan sekali & reset otomatis ke 0

function get_review_period_info(?int $timestamp = null): array {
    $ts = $timestamp ?? time();
    $year = (int)date('Y', $ts);
    $month = (int)date('n', $ts);

    if ($month <= 4) {
        $pNum = 1;
        $label = "Jan – Apr {$year}";
        $start = "{$year}-01-01 00:00:00";
        $end = "{$year}-04-30 23:59:59";
        $nextResetLabel = "1 Mei {$year}";
    } elseif ($month <= 8) {
        $pNum = 2;
        $label = "Mei – Agu {$year}";
        $start = "{$year}-05-01 00:00:00";
        $end = "{$year}-08-31 23:59:59";
        $nextResetLabel = "1 September {$year}";
    } else {
        $pNum = 3;
        $label = "Sep – Des {$year}";
        $start = "{$year}-09-01 00:00:00";
        $end = "{$year}-12-31 23:59:59";
        $nextYear = $year + 1;
        $nextResetLabel = "1 Januari {$nextYear}";
    }

    return [
        'key'              => "{$year}-P{$pNum}",
        'period_num'       => $pNum,
        'year'             => $year,
        'label'            => $label,
        'start'            => $start,
        'end'              => $end,
        'next_reset_label' => $nextResetLabel,
    ];
}

function sync_review_period_cycle(PDO $conn): array {
    $period = get_review_period_info();
    try {
        // Pastikan kolom review_period tersedia
        $cols = $conn->query("SHOW COLUMNS FROM reviews")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('review_period', $cols, true)) {
            $conn->exec("ALTER TABLE reviews ADD COLUMN review_period VARCHAR(16) NULL AFTER komentar");
        }

        // Isi review_period untuk baris lama berdasarkan created_at jika masih NULL
        $stmtNull = $conn->query("SELECT id_review, created_at FROM reviews WHERE review_period IS NULL OR review_period = ''");
        $rows = $stmtNull->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($rows)) {
            $upd = $conn->prepare("UPDATE reviews SET review_period = ? WHERE id_review = ?");
            foreach ($rows as $r) {
                $pInfo = get_review_period_info(strtotime($r['created_at'] ?: 'now'));
                $upd->execute([$pInfo['key'], $r['id_review']]);
            }
        }

        // Reset otomatis ke 0 setiap berganti periode 4 bulan
        $stmtDel = $conn->prepare("DELETE FROM reviews WHERE review_period <> ?");
        $stmtDel->execute([$period['key']]);
    } catch (Exception $e) {
        // Abaikan jika tabel belum siap
    }

    return $period;
}
