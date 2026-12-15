<?php
require __DIR__ . '/includes/auth.php';
unset($_SESSION['member_id']);
clear_guest_order_codes();
if (session_status() === PHP_SESSION_ACTIVE) {
    session_regenerate_id(true);
}
header('Location: index.php');
exit;
