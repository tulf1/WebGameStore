<?php
// POST igdb_id (and opencritic_id / steam_appid to fix a wrong match) -> gets the game's ratings again and saves them
// Name : NASSER TURKI WAHBU

require_once __DIR__ . '/../includes/admin_page.php';
require_once __DIR__ . '/../includes/ratings.php';

require_method('POST');
release_session();   // OpenCritic and Steam can be slow, the admin's other pages keep working

$id = fn($key) => filter_var($_POST[$key] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]) ?: null;
$igdbId = $id('igdb_id');
if (!$igdbId) {
    json_out(['error' => 'This game has no IGDB id, so it has no ratings.'], 422);
}

$done = ratings_refresh($pdo, $igdbId, $id('opencritic_id'), $id('steam_appid'));
if (!$done['ok']) {
    json_out(['error' => $done['error']], 502);
}
json_out(['ok' => true, 'ratings' => ratings_view(ratings_load($pdo, $igdbId)), 'notes' => $done['notes']]);
