<?php
// critic (OpenCritic) and player (Steam) ratings of a game, fetched by the node server and saved in game_ratings
// Name : NASSER TURKI WAHBU

if (!function_exists('load_env')) {
    require_once __DIR__ . '/functions.php';
}

// asks node-server/igdb-api for the ratings of one game
function igdb_service_ratings(int $igdbId, ?int $openCriticId = null, ?int $steamAppid = null): array
{
    if (!igdb_service_start()) {
        return ['ok' => false, 'error' => 'The node server could not be started: ' . ($GLOBALS['igdbStartError'] ?? 'see node-server/service.log')];
    }
    $pass = igdb_pass(5);
    if ($pass === '') {
        return ['ok' => false, 'error' => 'IGDB_SERVICE_SECRET is missing in .env.'];
    }
    $query = http_build_query(array_filter(['igdb_id' => $igdbId, 'oc' => $openCriticId, 'steam' => $steamAppid]));
    $base  = rtrim(getenv('IGDB_SERVICE_URL') ?: 'http://127.0.0.1:' . (int) (getenv('IGDB_SERVICE_PORT') ?: 3000), '/');
    $body  = @file_get_contents($base . '/ratings?' . $query, false, stream_context_create(['http' => [
        'header' => "Authorization: Bearer $pass\r\nAccept: application/json\r\n", 'timeout' => 40, 'ignore_errors' => true,
    ]]));
    $reply = $body === false ? null : json_decode($body, true);
    if (!is_array($reply) || !isset($reply['game'])) {
        return ['ok' => false, 'error' => is_array($reply) && isset($reply['error']) ? $reply['error'] : "The node server didn't answer."];
    }
    return ['ok' => true] + $reply;
}

// fetches and saves a game's ratings; ['ok', 'notes' => [['text', 'problem']]] or ['ok' => false, 'error']
function ratings_refresh(PDO $pdo, int $igdbId, ?int $openCriticId = null, ?int $steamAppid = null): array
{
    $r = igdb_service_ratings($igdbId, $openCriticId, $steamAppid);
    if (!$r['ok']) {
        return $r;
    }
    $oc = $r['opencritic'] ?? null;
    $st = $r['steam'] ?? null;
    $ig = $r['game'];
    $json = fn($list) => $list ? json_encode(array_slice($list, 0, 6), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
    $cm = $r['community'] ?? null;
    try {
        $pdo->prepare('REPLACE INTO game_ratings (igdb_id, opencritic_id, critic_score, critic_percent, critic_tier, critic_count, critic_url,
                           critic_reviews, steam_appid, steam_desc, steam_positive, steam_total, steam_reviews, steam_news, steam_players_now, updated_at)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())')
            ->execute([
                $igdbId, $oc['id'] ?? null, $oc['score'] ?? null, $oc['percent'] ?? null, ($oc['tier'] ?? '') ?: null, $oc['count'] ?? null,
                $oc['url'] ?? null, $json($oc['reviews'] ?? []),
                $st['appid'] ?? ($steamAppid ?: ($ig['steam'] ?? null)), ($st['desc'] ?? '') ?: null, $st['positive'] ?? null, $st['total'] ?? null,
                $json($st['reviews'] ?? []), $json($cm['news'] ?? []), $cm['playersNow'] ?? null,
            ]);
    } catch (PDOException $e) {
        if (str_contains($e->getMessage(), 'steam_news') || str_contains($e->getMessage(), 'steam_players_now')) {
            return ['ok' => false, 'error' => 'Run database/migrations/005_steam_community.sql in phpMyAdmin first.'];
        }
        throw $e;
    }
    $notes = array_map(fn($n) => is_array($n) ? ['text' => (string) ($n['text'] ?? ''), 'problem' => !empty($n['problem'])]
                                              : ['text' => (string) $n, 'problem' => false], $r['notes'] ?? []);
    return ['ok' => true, 'notes' => $notes];
}

// the saved ratings of a game, or null
function ratings_load(PDO $pdo, ?int $igdbId): ?array
{
    if (!$igdbId) {
        return null;
    }
    try {
        $stmt = $pdo->prepare('SELECT * FROM game_ratings WHERE igdb_id = ?');
        $stmt->execute([$igdbId]);
        return $stmt->fetch() ?: null;
    } catch (PDOException $e) {
        return null;   // database/migrations/002_videos_ratings.sql not run yet
    }
}

// the shape the product page and the admin popup use
function ratings_view(?array $row): ?array
{
    if (!$row) {
        return null;
    }
    $num  = fn($v) => $v === null ? null : (int) $v;
    $list = fn($v) => is_array($d = json_decode((string) $v, true)) ? $d : [];
    $critics = $row['critic_score'] !== null ? [
        'score' => (int) $row['critic_score'], 'percent' => $num($row['critic_percent']),
        'tier' => (string) $row['critic_tier'], 'count' => $num($row['critic_count']), 'url' => (string) $row['critic_url'],
    ] : null;
    $players = $row['steam_total'] ? [
        'desc' => (string) $row['steam_desc'], 'positive' => (int) $row['steam_positive'], 'total' => (int) $row['steam_total'],
        'percent' => (int) round($row['steam_positive'] * 100 / max(1, $row['steam_total'])),
        'url' => 'https://store.steampowered.com/app/' . (int) $row['steam_appid'] . '/',
    ] : null;
    $appid = $num($row['steam_appid']);
    $news  = $appid ? $list($row['steam_news'] ?? null) : [];
    $now   = isset($row['steam_players_now']) && $row['steam_players_now'] !== null ? (int) $row['steam_players_now'] : null;
    $community = $appid && ($news || $now !== null) ? [
        'playersNow' => $now, 'news' => $news,
        'hub' => 'https://steamcommunity.com/app/' . $appid,
    ] : null;
    return [
        'critics'        => $critics,
        'community'      => $community,
        'players'        => $players,
        'criticReviews'  => $row['critic_score'] !== null ? $list($row['critic_reviews']) : [],
        'playerReviews'  => $row['steam_total'] ? $list($row['steam_reviews']) : [],
        'opencriticId'   => $num($row['opencritic_id']),
        'steamAppid'     => $num($row['steam_appid']),
        'updated'        => $row['updated_at'] ? date('j M Y', strtotime($row['updated_at'])) : '',
    ];
}
