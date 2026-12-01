<?php
// everything an admin page or admin action needs
// Author: Rakan Tawfiq 
require_once __DIR__ . '/admin_auth.php';
require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/functions.php';

// the node server with the partner API (node-server) runs while an admin works, so codes from the partner are received (doesn't wait)
require_once __DIR__ . '/api_service.php';
api_service_start(false);
