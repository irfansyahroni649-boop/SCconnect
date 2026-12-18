<?php
require_once __DIR__ . '/common.php';

$user = get_logged_user();
$userId = (int)($user['id_user'] ?? 1);

$action = $_REQUEST['action'] ?? '';
$clubId = (int)($_REQUEST['id_club'] ?? 0);
$redirect = $_REQUEST['redirect'] ?? 'club_saya.php';
$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

$result = ['success' => false, 'message' => 'Aksi tidak valid.'];

if ($clubId > 0) {
    try {
        if ($action === 'toggle_save') {
            $stmt = $conn->prepare("SELECT id_saved FROM saved_clubs WHERE id_user = ? AND id_club = ? LIMIT 1");
            $stmt->execute([$userId, $clubId]);
            $savedId = $stmt->fetchColumn();

            if ($savedId) {
                $del = $conn->prepare("DELETE FROM saved_clubs WHERE id_saved = ?");
                $del->execute([$savedId]);
                $result = ['success' => true, 'saved' => false, 'message' => 'Club dihapus dari daftar tersimpan.'];
            } else {
                $ins = $conn->prepare("INSERT IGNORE INTO saved_clubs (id_user, id_club) VALUES (?, ?)");
                $ins->execute([$userId, $clubId]);
                $result = ['success' => true, 'saved' => true, 'message' => 'Club berhasil disimpan ke Club Tersimpan.'];
            }
        } elseif ($action === 'cancel_pending') {
            $del = $conn->prepare("DELETE FROM club_members WHERE id_user = ? AND id_club = ? AND status = 'Pending'");
            $del->execute([$userId, $clubId]);
            $result = ['success' => true, 'message' => 'Pengajuan pendaftaran berhasil dibatalkan.'];
        } elseif ($action === 'leave_club') {
            $del = $conn->prepare("DELETE FROM club_members WHERE id_user = ? AND id_club = ? AND status = 'Approved'");
            $del->execute([$userId, $clubId]);
            $result = ['success' => true, 'message' => 'Kamu telah keluar dari keanggotaan club.'];
        }
    } catch (Exception $e) {
        $result = ['success' => false, 'message' => 'Terjadi kesalahan database.'];
    }
}

if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode($result);
    exit;
}

// Sanitasi redirect agar tetap di aplikasi lokal
if (preg_match('/^https?:\/\//i', $redirect)) {
    $redirect = 'club_saya.php';
}
header('Location: ' . $redirect);
exit;
