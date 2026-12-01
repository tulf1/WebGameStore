<?php
// Manage Products "Fill from IGDB": gets the developer, publisher and release date of the games already in the store
// Name : NASSER TURKI WAHBU 

require_once __DIR__ . '/../includes/admin_page.php';   // admin login + csrf check

const COMPANY_BATCH = 50;   // IGDB ids in one call to the service

// only POST, it changes products
require_method('POST');
release_session();   // this can take a while, the admin's other pages keep working

// the IGDB games that are missing a developer, a publisher, a release date or screenshots
$rows = $pdo->query("SELECT DISTINCT igdb_id FROM products p
                     WHERE igdb_id IS NOT NULL
                       AND (developer IS NULL OR developer = '' OR publisher IS NULL OR publisher = '' OR release_date IS NULL
                            OR supporting_developers IS NULL OR game_modes IS NULL OR player_perspectives IS NULL
                            OR NOT EXISTS (SELECT 1 FROM game_screenshots s WHERE s.igdb_id = p.igdb_id))")->fetchAll(PDO::FETCH_COLUMN);
$ids  = array_map('intval', $rows);
if (!$ids) {
    json_out(['ok' => true, 'updated' => [], 'message' => 'Every game from IGDB already has its developer, publisher, release date, screenshots and game details.']);
}

// ask the IGDB service in batches (it holds the IGDB keys)
@set_time_limit(120);   // a big store needs a few calls
$found   = [];
$changed = [];   // games where something new was saved
$has     = $pdo->prepare('SELECT COUNT(*) FROM game_screenshots WHERE igdb_id = ?');
foreach (array_chunk($ids, COMPANY_BATCH) as $batch) {
    $reply = igdb_service_companies($batch);
    if (!$reply['ok']) {
        json_out(['error' => rtrim($reply['error'], '. ') . '. Nothing more was changed, try again in a minute.', 'updated' => array_values($found)], $reply['status']);
    }

    // fill only the empty columns, so a name typed in Edit stays
    $upd = $pdo->prepare("UPDATE products
                          SET developer = CASE WHEN developer IS NULL OR developer = '' THEN ? ELSE developer END,
                              publisher = CASE WHEN publisher IS NULL OR publisher = '' THEN ? ELSE publisher END
                          WHERE igdb_id = ?");
    // supporting developers, game modes and player perspectives: only for the products added before these columns (NULL),
    $setMore = $pdo->prepare("UPDATE products
                              SET supporting_developers = COALESCE(supporting_developers, ?),
                                  game_modes = COALESCE(game_modes, ?),
                                  player_perspectives = COALESCE(player_perspectives, ?)
                              WHERE igdb_id = ? AND (supporting_developers IS NULL OR game_modes IS NULL OR player_perspectives IS NULL)");
    // each platform has its own release date
    $setDate = $pdo->prepare('UPDATE products SET release_date = ? WHERE igdb_id = ? AND platform = ? AND release_date IS NULL');
    foreach ($reply['companies'] as $igdbId => $c) {
        $dev = mb_substr(trim((string) ($c['developer'] ?? '')), 0, 150);
        $pub = mb_substr(trim((string) ($c['publisher'] ?? '')), 0, 150);
        $dates = is_array($c['releases'] ?? null) ? $c['releases'] : [];
        $shots = valid_screenshot_ids($c['screenshots'] ?? []);
        $setMore->execute([mb_substr(trim((string) ($c['supporting'] ?? '')), 0, 150), mb_substr(trim((string) ($c['game_modes'] ?? '')), 0, 150),
                           mb_substr(trim((string) ($c['perspectives'] ?? '')), 0, 150), (int) $igdbId]);
        if ($setMore->rowCount() > 0) {
            $changed[(int) $igdbId] = true;
            $found[(int) $igdbId] = (int) $igdbId;
        }
        if ($dev === '' && $pub === '' && !$dates && !$shots) {
            continue;   // IGDB doesn't know them either
        }
        if ($dev !== '' || $pub !== '') {
            $upd->execute([$dev === '' ? null : $dev, $pub === '' ? null : $pub, (int) $igdbId]);
            if ($upd->rowCount() > 0) {
                $changed[(int) $igdbId] = true;
            }
        }
        foreach ($dates as $platform => $date) {
            if (in_array($platform, STORE_PLATFORMS, true) && ($date = valid_release_date((string) $date)) !== null) {
                $setDate->execute([$date, (int) $igdbId, $platform]);
                if ($setDate->rowCount() > 0) {
                    $changed[(int) $igdbId] = true;
                }
            }
        }
        // screenshots only for a game that has none yet, so the admin's choice is never replaced
        if ($shots) {
            $has->execute([(int) $igdbId]);
            if ((int) $has->fetchColumn() === 0) {
                save_game_screenshots($pdo, (int) $igdbId, $shots, $shots);
                $changed[(int) $igdbId] = true;
            }
        }
        $found[(int) $igdbId] = (int) $igdbId;
    }
}

// the changed rows, so the table updates without a reload
$updated = [];
if ($found) {
    $marks = implode(',', array_fill(0, count($found), '?'));
    $stmt  = $pdo->prepare("SELECT product_id, developer, publisher, release_date, supporting_developers, game_modes, player_perspectives
                            FROM products WHERE igdb_id IN ($marks)");
    $stmt->execute(array_values($found));
    foreach ($stmt as $r) {
        $updated[] = ['product_id' => (int) $r['product_id'], 'developer' => (string) $r['developer'],
                      'publisher' => (string) $r['publisher'], 'release_date' => (string) $r['release_date'],
                      'supporting_developers' => $r['supporting_developers'], 'game_modes' => $r['game_modes'],
                      'player_perspectives' => $r['player_perspectives']];
    }
}
$done    = count($changed);
$missing = count($ids) - $done;
// and each filled game's screenshots for the edit popup
$shotsOf = [];
foreach ($found as $igdbId) {
    $shotsOf[$igdbId] = game_screenshots($pdo, $igdbId, false);
}
json_out([
    'ok'      => true,
    'updated' => $updated,
    'screenshots' => (object) $shotsOf,
    'message' => ($done > 0 ? $done . ' game' . ($done === 1 ? '' : 's') . ' got details from IGDB (developer, publisher, release date, screenshots, game modes). ' : 'Nothing new from IGDB. ')
               . ($missing > 0 ? 'IGDB is missing some details for ' . $missing . ' game' . ($missing === 1 ? '' : 's') . ', you can type them in Edit.' : ''),
]);
