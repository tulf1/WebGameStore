<?php
// GET igdb_screenshots.php?igdb_id=72 -> {"ok": true, "screenshots": ["sc6kzm", ...], "videos": [{"id", "name"}, ...]}
// Name : NASSER TURKI WAHBU 

require_once __DIR__ . '/../includes/admin_page.php';   // admin login

// only GET, it changes nothing
require_method('GET');
release_session();   // IGDB can be slow, the admin's other pages keep working

// which game
$igdbId = filter_var($_GET['igdb_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
if ($igdbId === false) {
    json_out(['error' => 'This game has no IGDB id, so it has no IGDB screenshots.'], 422);
}

// ask the IGDB service
$reply = igdb_service_companies([$igdbId]);
if (!$reply['ok']) {
    json_out(['error' => rtrim($reply['error'], '. ') . '. Try again in a minute.'], $reply['status']);
}

// the codes, checked again: they become part of a picture address
$shots  = valid_screenshot_ids($reply['companies'][$igdbId]['screenshots'] ?? []);
$videos = valid_video_list($reply['companies'][$igdbId]['videos'] ?? []);
// an old node server (started before the update) sends no videos at all
$oldNode = isset($reply['companies'][$igdbId]) && !array_key_exists('videos', $reply['companies'][$igdbId]);
json_out([
    'ok'          => true,
    'screenshots' => $shots,
    'videos'      => $videos,
    'videos_note' => $oldNode ? 'The node server is still the old version. Close it (taskkill /F /IM node.exe in PowerShell), then try again.' : '',
    'message'     => $shots ? '' : 'IGDB has no screenshots for this game.',
]);
