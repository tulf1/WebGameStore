<?php
// for check if it a logged admin if not login
// Author: Rakan Tawfiq 

require_once __DIR__ . '/functions.php';
start_session();

if (empty($_SESSION['admin_logged_in'])) {
    reply(['error' => 'Not logged in'], 401, '/GamingStore/frontend/admin/login.php');
}
require_once __DIR__ . '/../config/db_connect.php';
$adminNow = $pdo->prepare('SELECT email FROM admin WHERE admin_id = ?');
$adminNow->execute([(int) ($_SESSION['admin_id'] ?? 0)]);
$adminEmail = $adminNow->fetchColumn();
if ($adminEmail === false) {
    unset($_SESSION['admin_logged_in'], $_SESSION['admin_id'], $_SESSION['admin_username']);
    reply(['error' => 'Not logged in'], 401, '/GamingStore/frontend/admin/login.php');
}
$_SESSION['admin_username'] = $adminEmail;

// a POST must carry this session's csrf code
check_csrf();
