<?php
// for end session in the logout
// Name : NASSER TURKI WAHBU 

require_once __DIR__ . '/../../backend/includes/functions.php';
start_session();

// log out is a POST with the csrf code so a link or picture on another site can't log the admin out
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['admin_logged_in'])) {
    header('Location: /GamingStore/frontend/admin/login.php');
    exit;
}
check_csrf();

// close the igdb service only when an admin was logged in
if (!empty($_SESSION['admin_logged_in'])) {
    require_once __DIR__ . '/../../backend/includes/functions.php';
    igdb_service_stop();
}

unset($_SESSION['admin_logged_in'], $_SESSION['admin_id'], $_SESSION['admin_username']);
session_regenerate_id(true);

header('Location: /GamingStore/frontend/admin/login.php?loggedout=1');
exit;
