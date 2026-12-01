<?php
// Author: Rakan Tawfiq 

// database login comes from .env, the xampp defaults are used when a key is missing
require_once __DIR__ . '/../includes/functions.php';
load_env(__DIR__ . '/../../.env');
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'gamestore_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

// charset=utf8mb4 
$dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, 
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       
    PDO::ATTR_EMULATE_PREPARES   => false,                 
];

/** @var PDO $pdo  the connection every page uses */
try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    // if connection fail
    error_log('DB connection failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Database connection failed. Check that MySQL is running in XAMPP and that '
       . 'GamingStoreSchema.sql has been imported.');
}

// close unset() removes the last reference, so PDO closes it 
register_shutdown_function(function () {
    unset($GLOBALS['pdo']);
});
