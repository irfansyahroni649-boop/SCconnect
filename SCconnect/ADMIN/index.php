<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (isset($_SESSION['ketua_admin_id'])) {
    header('Location: dashboard.php');
} else {
    header('Location: login.php');
}
exit;
