<?php
// dashboard recent orders: the page asks every 20 seconds, so a new order or a status change shows without a reload
// GET recent_orders.php -> {"ok": true, "recent": [{order_id, ref, buyer, total, status}, ...]}
// Author: Faisal Abdulaziz Alhajri 

require_once __DIR__ . '/../includes/admin_page.php';   // admin login

// 1. only GET, it changes nothing
require_method('GET');

// 2. always the newest, never a saved copy
header('Cache-Control: no-store');
json_out(['ok' => true, 'recent' => recent_orders($pdo)]);
