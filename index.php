<?php
require_once __DIR__ . '/includes/auth.php';
bootSession();
if (!empty($_SESSION['user_id'])) {
    redirect(BASE_PATH . '/dashboard.php');
} else {
    redirect(BASE_PATH . '/login.php');
}
