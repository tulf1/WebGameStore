<?php
// starts the igdb service again when add product finds it closed
// Name : NASSER TURKI WAHBU 

require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../includes/functions.php';

require_method('POST');
release_session();   // starting node can take 8 seconds, the admin's other pages keep working

if (igdb_service_start()) {
    json_out(['ok' => true]);
}
// the last lines of service.log say why, the page prints them in the console
$log = @file(__DIR__ . '/../../node-server/service.log', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
$log[] = $GLOBALS['igdbStartError'] ?? 'No reason was recorded.';
json_out(['error' => 'The IGDB service could not be started.', 'log' => implode("\n", array_slice($log, -8))], 503);
