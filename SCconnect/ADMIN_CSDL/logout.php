<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
unset($_SESSION['csdl_admin_id'], $_SESSION['csdl_admin_nama'], $_SESSION['csdl_admin_email'], $_SESSION['csdl_admin_jabatan'], $_SESSION['csdl_admin_scope_club_id']);
header('Location: login.php?logout=1');
exit;
