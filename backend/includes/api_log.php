<?php
// reads the API log for the admin API Log page: the api_log table, and node-server/api-log.jsonl
// (node writes there when MySQL refuses its insert-only user GameStoreLog)
// Name : NASSER TURKI WAHBU

const API_LOG_FILE  = __DIR__ . '/../../node-server/api-log.jsonl';
const API_LOG_LIMIT = 500;   // newest rows shown on the page

// whether the table already has the request_body and response_body columns
function api_log_has_bodies(PDO $pdo): bool
{
    static $has = null;
    return $has ??= (bool) $pdo->query("SHOW COLUMNS FROM api_log LIKE 'response_body'")->fetch();
}

// one row as the page uses it, the bodies only when $withBodies
function api_log_item(array $r, string $source, bool $withBodies = false): array
{
    $item = [
        'id'        => (string) $r['id'],
        'source'    => $source,   // db or file
        'service'   => (string) $r['service'],
        'direction' => $r['direction'] === 'in' ? 'in' : 'out',
        'method'    => (string) $r['method'],
        'endpoint'  => (string) $r['endpoint'],
        'status'    => $r['status'] === null ? null : (int) $r['status'],
        'ok'        => (int) $r['ok'] === 1,
        'ms'        => (int) $r['duration_ms'],
        'detail'    => (string) ($r['detail'] ?? ''),
        'error'     => (string) ($r['error'] ?? ''),
        'ip'        => (string) ($r['ip'] ?? ''),
        'time'      => strtotime((string) $r['created_at']) ?: 0,
    ];
    $item['date']     = date('M j, g:i:s A', $item['time']);
    $item['has_body'] = ($r['request_body'] ?? '') !== '' || ($r['response_body'] ?? '') !== '';
    if ($withBodies) {
        $item['sent'] = (string) ($r['request_body'] ?? '');
        $item['got']  = (string) ($r['response_body'] ?? '');
    }
    return $item;
}

// the newest rows of the last $days days, without the bodies
function api_log_rows(PDO $pdo, int $days): array
{
    $bodies = api_log_has_bodies($pdo)
        ? "(request_body IS NOT NULL AND request_body <> '') AS has_req, (response_body IS NOT NULL AND response_body <> '') AS has_res"
        : '0 AS has_req, 0 AS has_res';
    $stmt = $pdo->prepare("SELECT log_id AS id, service, direction, method, endpoint, status, ok, duration_ms, detail, error, ip, created_at, $bodies
                           FROM api_log WHERE created_at >= NOW() - INTERVAL ? DAY ORDER BY log_id DESC LIMIT " . API_LOG_LIMIT);
    $stmt->execute([$days]);
    return array_map(function ($r) {
        $r['request_body']  = $r['has_req'] ? 'x' : '';
        $r['response_body'] = $r['has_res'] ? 'x' : '';
        return api_log_item($r, 'db');
    }, $stmt->fetchAll());
}

// the newest rows node wrote to api-log.jsonl; the id is the line's place in the file, so one row can be opened later
function api_log_file_rows(int $days, bool $withBodies = false, ?int $only = null): array
{
    if (!is_file(API_LOG_FILE) || !($fh = fopen(API_LOG_FILE, 'rb'))) {
        return [];
    }
    $since = time() - $days * 86400;
    $rows  = [];
    $at    = 0;
    while (($line = fgets($fh)) !== false) {
        $offset = $at;
        $at    += strlen($line);
        if ($only !== null && $offset !== $only) {
            continue;
        }
        $r = json_decode($line, true);
        if (!is_array($r) || !isset($r['service'], $r['created_at']) || strtotime($r['created_at']) < $since) {
            continue;
        }
        $r += ['direction' => 'out', 'method' => '', 'endpoint' => '', 'status' => null, 'ok' => 0, 'duration_ms' => 0];
        $r['id'] = 'f' . $offset;
        $rows[]  = api_log_item($r, 'file', $withBodies);
        if (count($rows) > API_LOG_LIMIT) {
            array_shift($rows);   // keep the newest only
        }
    }
    fclose($fh);
    return array_reverse($rows);
}

// one row with what was sent and what came back, or null
function api_log_row(PDO $pdo, string $id): ?array
{
    if (preg_match('/^f(\d{1,12})$/', $id, $m)) {
        return api_log_file_rows(3650, true, (int) $m[1])[0] ?? null;
    }
    if (!ctype_digit($id)) {
        return null;
    }
    $cols = api_log_has_bodies($pdo) ? ', request_body, response_body' : '';
    $stmt = $pdo->prepare("SELECT log_id AS id, service, direction, method, endpoint, status, ok, duration_ms, detail, error, ip, created_at $cols
                           FROM api_log WHERE log_id = ?");
    $stmt->execute([(int) $id]);
    $row = $stmt->fetch();
    return $row ? api_log_item($row, 'db', true) : null;
}

// logs in as the log user from .env the way node does, so the page can say exactly what is wrong: ['ok', 'why']
function api_log_user_check(): array
{
    $user = (string) getenv('LOG_DB_USER');
    if ($user === '') {
        return ['ok' => false, 'why' => 'LOG_DB_USER is empty in .env, so Node writes every call to the file.'];
    }
    try {
        $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', $user, (string) getenv('LOG_DB_PASS'),
                      [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
        $grants = implode("\n", $db->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN));
    } catch (PDOException $e) {
        $code = preg_match('/\[(\d{4})\]/', $e->getMessage(), $m) ? (int) $m[1] : (int) ($e->errorInfo[1] ?? 0);   // "[1045] Access denied"
        if ($code === 1045 && DB_USER !== '' && DB_USER !== $user) {   // no log user (Docker): node writes the log with the store's own user
            try {
                new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
                return ['ok' => true, 'why' => ''];
            } catch (PDOException $e2) {
                // the store user fails too: say so below
            }
        }
        if ($code === 1045) {
            return ['ok' => false, 'why' => "MySQL refused $user on " . DB_HOST . ' and also the store\'s own user ' . DB_USER . ' (error 1045). Check DB_USER and DB_PASS in .env (in Docker: .env.docker, then docker compose restart web).'];
        }
        if ($code === 1044) {
            return ['ok' => false, 'why' => "$user can log in but has no access to " . DB_NAME . '.'];
        }
        return ['ok' => false, 'why' => "Could not log in as $user: " . rtrim($e->getMessage(), '.') . '.'];
    }
    if (!preg_match('/GRANT ALL PRIVILEGES|GRANT [^\n]*\bINSERT\b[^\n]* ON [`\'"]?(' . preg_quote(DB_NAME, '/') . '|\*)[`\'"]?\.[`\'"]?(api_log|\*)/i', $grants)) {
        return ['ok' => false, 'why' => "$user can log in but isn't allowed to add rows to api_log (no INSERT grant)."];
    }
    return ['ok' => true, 'why' => ''];
}

// moves every row of api-log.jsonl into the api_log table and empties the file: [moved, error]
function api_log_import_file(PDO $pdo): array
{
    if (!is_file(API_LOG_FILE)) {
        return [0, ''];
    }
    if (!is_writable(API_LOG_FILE)) {
        return [0, 'PHP is not allowed to change node-server/api-log.jsonl.'];
    }
    $bodies = api_log_has_bodies($pdo);
    $stmt = $pdo->prepare('INSERT INTO api_log (service, direction, method, endpoint, status, ok, duration_ms, detail, error, ip, created_at'
                        . ($bodies ? ', request_body, response_body' : '') . ') VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?' . ($bodies ? ', ?, ?' : '') . ')');
    $moved = 0;
    $pdo->beginTransaction();
    foreach (file(API_LOG_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $r = json_decode($line, true);
        if (!is_array($r) || !isset($r['service'], $r['created_at']) || !($time = strtotime($r['created_at']))) {
            continue;
        }
        $values = [
            mb_substr((string) $r['service'], 0, 30), ($r['direction'] ?? '') === 'in' ? 'in' : 'out', mb_substr((string) ($r['method'] ?? 'GET'), 0, 8),
            mb_substr((string) ($r['endpoint'] ?? '/'), 0, 200), isset($r['status']) && is_int($r['status']) ? $r['status'] : null, !empty($r['ok']) ? 1 : 0,
            max(0, (int) ($r['duration_ms'] ?? 0)), isset($r['detail']) ? mb_substr((string) $r['detail'], 0, 255) : null,
            isset($r['error']) ? mb_substr((string) $r['error'], 0, 255) : null, isset($r['ip']) ? mb_substr((string) $r['ip'], 0, 45) : null, date('Y-m-d H:i:s', $time),
        ];
        if ($bodies) {
            array_push($values, $r['request_body'] ?? null, $r['response_body'] ?? null);
        }
        $stmt->execute($values);
        $moved++;
    }
    if (file_put_contents(API_LOG_FILE, '') === false) {   // the file is only emptied when every row is in the table
        $pdo->rollBack();
        return [0, 'Could not empty node-server/api-log.jsonl, nothing was moved.'];
    }
    $pdo->commit();
    return [$moved, ''];
}

// everything the page shows for a period: table rows and file rows together, newest first
function api_log_page(PDO $pdo, int $days): array
{
    $db   = api_log_rows($pdo, $days);
    $file = api_log_file_rows($days);
    $all  = array_merge($db, $file);
    usort($all, fn($a, $b) => $b['time'] <=> $a['time']);
    $fileAll = api_log_file_rows(3650);
    return [
        'rows'       => array_slice($all, 0, API_LOG_LIMIT),
        'fileCount'  => count($fileAll),
        // node still writes to the file when the newest call is there and not in the table
        'fileIsNewest' => $fileAll && (!$db || max(array_column($fileAll, 'time')) > max(array_column($db, 'time'))),
        'logUser'    => api_log_user_check(),
        'hasBodies'  => api_log_has_bodies($pdo),
        'days'       => $days,
        'updated'    => date('g:i A'),
    ];
}
