<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
unset($_SESSION['ketua_admin_id'], $_SESSION['ketua_admin_nama'], $_SESSION['ketua_admin_email'], $_SESSION['ketua_admin_jabatan'], $_SESSION['ketua_club_id']);
header('Location: login.php?logout=1');
exit;
