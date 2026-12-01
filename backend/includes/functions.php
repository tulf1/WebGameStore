<?php
// share file for use in other one

require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/validation.php';

const STORE_PLATFORMS = [
    'PS5', 'PS4', 'PS3', 'PS2', 'PS1', 'PS Vita', 'PSP',
    'Xbox Series X|S', 'Xbox One', 'Xbox 360', 'Xbox',
    'Switch 2', 'Switch', 'Wii U', 'Wii', 'GameCube', 'N64', 'SNES', 'NES',
    '3DS', 'DS', 'Game Boy Advance', 'Game Boy Color', 'Game Boy',
    'Dreamcast', 'Saturn', 'Mega Drive', 'Master System', 'Game Gear',
    'PC',
];

// the platform 
const PLATFORM_BOXES = ['PS5', 'PS4', 'Xbox Series X|S', 'Xbox One', 'Switch 2', 'Switch', 'PC'];
// retro
const RETRO_PLATFORMS = [
    'PS3', 'PS2', 'PS1', 'PS Vita', 'PSP', 'Xbox 360', 'Xbox', 'Wii U', 'Wii', 'GameCube', 'N64', 'SNES', 'NES',
    '3DS', 'DS', 'Game Boy Advance', 'Game Boy Color', 'Game Boy', 'Dreamcast', 'Saturn', 'Mega Drive', 'Master System', 'Game Gear',
];

const CONDITION_TYPES = ['New', 'Pre-Owned', 'Pre-order', 'Digital'];

// age rating
const AGE_RATINGS = ['+3', '+7', '+12', '+16', '+18', '+21'];

// Add Product is console-only remove PC
define('ADD_PLATFORMS', STORE_PLATFORMS);
const DIGITAL_ONLY_PLATFORMS = ['PC'];

// orders status ENUM values. 
const ORDER_STATUSES = ['Processing', 'Shipped', 'Delivered', 'Cancelled'];

// change order state
const ORDER_TRANSITIONS = [
    'Processing' => ['Shipped', 'Cancelled'],
    'Shipped'    => ['Delivered'],
    'Delivered'  => [],
    'Cancelled'  => [],
];

// folder of every svg icon, pages add the file name after it
const ICON_URL = '/GamingStore/frontend/icons/icon/';
const LOGO_URL = '/GamingStore/frontend/icons/logos/';   // the store logos 
const SCREENSHOT_URL = 'https://images.igdb.com/igdb/image/upload/';   // IGDB's image server: + size + '/' + code + '.jpg'

// The Saudi Riyal symbol icon
const RIYAL_ICON = ICON_URL . 'riyal.svg';

// the shop's details: the contact page and the printed receipt
const STORE_INFO = [
    'address' => 'Building A11, College of Computer Science and Information Technology, Imam Abdulrahman bin Faisal University, Dammam 31451, Saudi Arabia',
    'phone'   => '+966 13 555 0142',
    'email'   => 'example@example.com',
    'hours'   => ['Sat–Thu' => '10:00 AM – 11:00 PM', 'Friday' => '2:00 PM – 11:00 PM'],
];

// the topics of the Contact Us form (contact.php and contact_send.php)
const CONTACT_TOPICS = ['An order', 'A game or product', 'My account', 'Something else'];

// one key per game, so its platforms and conditions show as one game
function game_group_keys(array $rows): array
{
    $norm = fn($name) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $name));
    $igdbByName = [];
    foreach ($rows as $r) {
        if (!empty($r['igdb_id'])) {
            $igdbByName[$norm($r['name'])][(int) $r['igdb_id']] = true;
        }
    }
    $keys = [];
    foreach ($rows as $r) {
        $name = $norm($r['name']);
        if (!empty($r['igdb_id'])) {
            $keys[(int) $r['product_id']] = 'g' . (int) $r['igdb_id'];
        } elseif (count($igdbByName[$name] ?? []) === 1) {
            $keys[(int) $r['product_id']] = 'g' . array_key_first($igdbByName[$name]);
        } else {
            $keys[(int) $r['product_id']] = $name !== '' ? 'n' . $name : 'p' . (int) $r['product_id'];
        }
    }
    return $keys;
}

// every product id of the same game as $productId, removed versions too
function game_version_ids(PDO $pdo, int $productId, ?array $rows = null): array
{
    // $rows: every product when the page already has them, so the table isn't read again
    $keys = game_group_keys($rows ?? $pdo->query('SELECT product_id, name, igdb_id FROM products')->fetchAll());
    if (!isset($keys[$productId])) {
        return [$productId];
    }
    return array_keys(array_filter($keys, fn($key) => $key === $keys[$productId]));
}

// "Valve, Nightdive Studios" -> ["Valve", "Nightdive Studios"]
function company_list(?string $names): array
{
    return array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $names)), 'strlen')));
}

// "2011-04-19" when it is a real date from 1970 to 2100, null for anything else
function valid_release_date(?string $value): ?string
{
    $value = trim((string) $value);
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        return null;
    }
    return ((int) $m[1] >= 1970 && (int) $m[1] <= 2100) ? $value : null;
}

// "19 Apr 2011" for the product page
function release_text(?string $date): string
{
    return $date ? date('j M Y', strtotime($date)) : '';
}

// screenshot codes from a form: letters and numbers only
function valid_screenshot_ids(mixed $list): array
{
    $ids = [];
    foreach (is_array($list) ? $list : [] as $id) {
        if (is_string($id) && preg_match('/^[a-z0-9]{1,20}$/', $id) && !in_array($id, $ids, true)) {
            $ids[] = $id;
        }
    }
    return array_slice($ids, 0, 12);
}

// replaces a game's screenshots: $all in their order, $shown the ones the admin ticked
function save_game_screenshots(PDO $pdo, int $igdbId, array $all, array $shown): void
{
    $pdo->prepare('DELETE FROM game_screenshots WHERE igdb_id = ?')->execute([$igdbId]);
    $add = $pdo->prepare('INSERT INTO game_screenshots (igdb_id, image_id, position, is_shown) VALUES (?, ?, ?, ?)');
    foreach (array_values($all) as $i => $id) {
        $add->execute([$igdbId, $id, $i, in_array($id, $shown, true) ? 1 : 0]);
    }
}

// a game's screenshots in order: [['id' => 'sc6kzm', 'shown' => true], ...], only the shown ones when $onlyShown
function game_screenshots(PDO $pdo, ?int $igdbId, bool $onlyShown): array
{
    if (!$igdbId) {
        return [];   // a game added by hand has none
    }
    $stmt = $pdo->prepare('SELECT image_id, is_shown FROM game_screenshots WHERE igdb_id = ?'
                        . ($onlyShown ? ' AND is_shown = 1' : '') . ' ORDER BY position, image_id');
    $stmt->execute([$igdbId]);
    return array_map(fn($r) => ['id' => $r['image_id'], 'shown' => (bool) $r['is_shown']], $stmt->fetchAll());
}

// trailers sent by a page: [['id' => YouTube id, 'name' => title], ...], 8 at most
function valid_video_list(mixed $list): array
{
    $videos = [];
    foreach (is_array($list) ? $list : [] as $v) {
        $id = is_array($v) ? (string) ($v['id'] ?? '') : (string) $v;
        if (preg_match('/^[A-Za-z0-9_-]{6,20}$/', $id) && !isset($videos[$id])) {
            $videos[$id] = ['id' => $id, 'name' => mb_substr(trim((string) (is_array($v) ? ($v['name'] ?? '') : '')), 0, 150)];
        }
    }
    return array_slice(array_values($videos), 0, 8);
}

// replaces a game's trailers: $all in their order, $shown the ids the admin ticked
function save_game_videos(PDO $pdo, int $igdbId, array $all, array $shown): void
{
    $pdo->prepare('DELETE FROM game_videos WHERE igdb_id = ?')->execute([$igdbId]);
    $add = $pdo->prepare('INSERT INTO game_videos (igdb_id, video_id, name, position, is_shown) VALUES (?, ?, ?, ?, ?)');
    foreach (array_values($all) as $i => $v) {
        $add->execute([$igdbId, $v['id'], $v['name'] !== '' ? $v['name'] : null, $i, in_array($v['id'], $shown, true) ? 1 : 0]);
    }
}

// a game's trailers in order: [['id', 'name', 'shown'], ...], none when GAME_VIDEOS=off and $onlyShown
function game_videos(PDO $pdo, ?int $igdbId, bool $onlyShown): array
{
    if (!$igdbId || ($onlyShown && strtolower((string) getenv('GAME_VIDEOS')) === 'off')) {
        return [];
    }
    try {
        $stmt = $pdo->prepare('SELECT video_id, name, is_shown FROM game_videos WHERE igdb_id = ?'
                            . ($onlyShown ? ' AND is_shown = 1' : '') . ' ORDER BY position, video_id');
        $stmt->execute([$igdbId]);
    } catch (PDOException $e) {
        return [];   // database/migrations/002_videos_ratings.sql not run yet
    }
    return array_map(fn($r) => ['id' => $r['video_id'], 'name' => (string) $r['name'], 'shown' => (bool) $r['is_shown']], $stmt->fetchAll());
}

// asks the IGDB service for the developer, publisher, release dates and screenshots of up to 50 games
// returns ['ok' => true, 'companies' => [igdb_id => [...]]] or ['ok' => false, 'error' => message, 'status' => http code]
function igdb_service_companies(array $ids): array
{
    if (!igdb_service_start()) {
        return ['ok' => false, 'status' => 503,
                'error' => 'The IGDB service could not be started: ' . ($GLOBALS['igdbStartError'] ?? 'see node-server/service.log')];
    }
    $pass = igdb_pass(5);
    if ($pass === '') {
        return ['ok' => false, 'status' => 503, 'error' => 'IGDB_SERVICE_SECRET is missing in .env, so the IGDB service cannot be used.'];
    }
    $base    = rtrim(getenv('IGDB_SERVICE_URL') ?: 'http://127.0.0.1:' . (int) (getenv('IGDB_SERVICE_PORT') ?: 3000), '/');
    $context = stream_context_create(['http' => [
        'method'        => 'GET',
        'header'        => "Authorization: Bearer $pass\r\nAccept: application/json\r\n",
        'timeout'       => 25,
        'ignore_errors' => true,    
    ]]);
    $body  = @file_get_contents($base . '/companies?ids=' . implode(',', array_map('intval', $ids)), false, $context);
    $reply = $body === false ? null : json_decode($body, true);
    if (!is_array($reply) || !isset($reply['companies'])) {
        $why = is_array($reply) && isset($reply['error']) ? $reply['error'] : "The IGDB service didn't answer.";
        error_log('igdb_service_companies: ' . $why);
        return ['ok' => false, 'status' => 502, 'error' => $why];
    }
    return ['ok' => true, 'companies' => $reply['companies']];
}

// the word filter of node-server/igdb-api (obscenity) for texts customers write
function bad_words_found(array $texts): ?array
{
    load_env(__DIR__ . '/../../.env');
    $script = realpath(__DIR__ . '/../../node-server/igdb-api/wordcheck.js');
    $node   = PHP_OS_FAMILY === 'Windows' ? igdb_node_path() : (getenv('IGDB_NODE_PATH') ?: 'node');
    if ($script === false || $node === '') {
        error_log('bad_words_found: node or node-server/igdb-api/wordcheck.js was not found, the text was not checked.');
        return null;
    }
    $proc = @proc_open([$node, $script], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname($script),
                       null, ['bypass_shell' => true]);
    if ($proc === false) {
        error_log('bad_words_found: PHP could not run node, the text was not checked.');
        return null;
    }
    fwrite($pipes[0], json_encode(array_values(array_map('strval', $texts))));
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $reply = json_decode((string) $out, true);
    if (!is_array($reply) || empty($reply['ready']) || !is_array($reply['bad'] ?? null) || count($reply['bad']) !== count($texts)) {
        error_log('bad_words_found: the word filter is not installed (npm install in node-server), the text was not checked.');
        return null;
    }
    return array_map('boolval', $reply['bad']);
}

// status badge colour
function status_class(string $status): string
{
    return 'is-' . strtolower($status);
}

// float|int|string for every price my receive 
function format_price(float|int|string $amount): string
{
    return 'SAR ' . number_format((float) $amount, 2, '.', ',');
}

 // float|int|string for every price my receive 
function price_html(float|int|string $amount): string
{
    return '<span class="price"><img class="riyal-icon" src="' . RIYAL_ICON . '" alt="SAR">'
         . number_format((float) $amount, 2, '.', ',') . '</span>';
}

// remove thing not wanted from user
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Display reference for an order
function order_ref(int|string $order_id): string
{
    return sprintf('ORD-%05d', (int) $order_id);
}

// Browser URL for a product cover
function cover_url(?string $filename): string
{
    if ($filename === null || $filename === '' || $filename === 'pending') {
        return '/GamingStore/frontend/images/placeholder_cover.jpg';
    }
    $disk = __DIR__ . '/../../frontend/images/' . basename($filename);
    $v    = is_file($disk) ? '?v=' . filemtime($disk) : '';
    return '/GamingStore/frontend/images/' . rawurlencode(basename($filename)) . $v;
}

// Total number of items in the cart 
function cart_count(): int
{
    $count = 0;
    foreach ($_SESSION['cart'] ?? [] as $line) {
        $count += (int) ($line['quantity'] ?? 0);
    }
    return $count;
}

// Total price of the cart 
function cart_total(): float
{
    $total = 0.0;
    foreach ($_SESSION['cart'] ?? [] as $line) {
        $total += (float) ($line['price'] ?? 0) * (int) ($line['quantity'] ?? 0);
    }
    return round($total, 2);
}

// Cover images
function save_cover_image(array $file, int $product_id): string
{
    $maxBytes = 2 * 1024 * 1024;
    $allowed  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    // temp path and HTTP upload.
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The image did not upload. Please choose the file again.');
    }
    $tmp = $file['tmp_name'];
    if (!is_uploaded_file($tmp)) {
        throw new RuntimeException('Invalid upload.');
    }

    if (filesize($tmp) > $maxBytes) {
        throw new RuntimeException('The image is larger than 2 MB.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Only JPG, PNG or WebP images are allowed.');
    }

    $dir = __DIR__ . '/../../frontend/images/';

    // Remove any previous cover for this product 
    foreach (glob($dir . $product_id . '_cover.*') ?: [] as $old) {
        @unlink($old);
    }

    $filename = $product_id . '_cover.' . $allowed[$mime];
    $target   = $dir . $filename;

    // check upload work
    if (!move_uploaded_file($tmp, $target)) {
        throw new RuntimeException('Could not save the image. Check that frontend/images/ is writable.');
    }

    return $filename;
}

// Browser URL of a file in frontend/ with ?v=
function asset_url(string $path): string
{
    $v = @filemtime(__DIR__ . '/../../frontend/' . $path) ?: 1;
    return '/GamingStore/frontend/' . $path . '?v=' . $v;
}

// Reads KEY=VALUE lines from a .env file into getenv() 
function load_env(string $path): void
{
    if (!is_readable($path)) {
        return;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        $value = trim($value, "\"'");
        putenv("$key=$value");
        $_ENV[$key] = $value;
    }
}

// short signed pass for the igdb service
function igdb_pass(int $minutes = 30): string
{
    load_env(__DIR__ . '/../../.env');
    $secret = getenv('IGDB_SERVICE_SECRET') ?: '';
    if (strlen($secret) < 32) {
        return '';
    }
    $exp = time() + $minutes * 60;
    return $exp . '.' . hash_hmac('sha256', 'igdb|' . $exp, $secret);
}

// true when something answers on the igdb service port (only opens the port, sends nothing)
function igdb_service_up(int $port): bool
{
    $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.3);
    if ($socket === false) {
        return false;
    }
    fclose($socket);
    return true;
}

// node.exe on windows: .env, the install folders, then the PATH saved in windows
function igdb_node_path(): string
{
    $set = (string) getenv('IGDB_NODE_PATH');
    if ($set !== '') {
        return is_file($set) ? $set : '';
    }
    $places = [];
    foreach (['ProgramFiles', 'ProgramW6432', 'ProgramFiles(x86)'] as $var) {
        if (getenv($var)) {
            $places[] = getenv($var) . '\\nodejs\\node.exe';
        }
    }
    $places[] = 'C:\\Program Files\\nodejs\\node.exe';
    if (getenv('NVM_SYMLINK')) {
        $places[] = getenv('NVM_SYMLINK') . '\\node.exe';
    }
    if (getenv('LOCALAPPDATA')) {
        $places[] = getenv('LOCALAPPDATA') . '\\Programs\\nodejs\\node.exe';
    }
    foreach ($places as $place) {
        if (is_file($place)) {
            return $place;
        }
    }
    // apache may have an old PATH, so ask windows where node is
    $found = trim((string) @shell_exec('where node.exe 2>NUL'));
    $first = $found === '' ? '' : trim(strtok($found, "\r\n"));
    return ($first !== '' && is_file($first)) ? $first : '';
}

// starts the node igdb service in the background when it isn't running, so no terminal is needed
// node-server/server.js: igdb-api and the partner API (partner-api) in one process. $wait = false: start it and go on at once
function igdb_service_start(bool $wait = true): bool
{
    load_env(__DIR__ . '/../../.env');
    $port = (int) (getenv('IGDB_SERVICE_PORT') ?: 3000);
    if (igdb_service_up($port)) {
        return true;
    }

    $dir = realpath(__DIR__ . '/../../node-server');
    if ($dir === false || !is_file($dir . DIRECTORY_SEPARATOR . 'server.js')) {
        $GLOBALS['igdbStartError'] = 'node-server/server.js was not found next to the backend folder.';
        return false;
    }
    $server = $dir . DIRECTORY_SEPARATOR . 'server.js';
    $log    = $dir . DIRECTORY_SEPARATOR . 'service.log';
    $proc   = false;

    if (PHP_OS_FAMILY === 'Windows') {
        // apache often can't see node on PATH, so try the normal install folder too
        $node = igdb_node_path();
        if ($node === '') {
            $GLOBALS['igdbStartError'] = 'Node.js was not found. Add IGDB_NODE_PATH=C:\\path\\to\\node.exe to .env.';
            return false;
        }
        @file_put_contents($log, 'PHP started: ' . $node . ' ' . $server . "\r\n");
        // node runs on its own, and keeps running after this request ends
        $proc = @proc_open([$node, $server], [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['redirect', 1]],
                           $pipes, $dir, null, ['bypass_shell' => true, 'create_process_group' => true]);
        if ($proc === false) {
            $err = error_get_last();
            $GLOBALS['igdbStartError'] = 'PHP could not run ' . $node . ($err ? ': ' . $err['message'] : '');
            return false;
        }
    } else {
        $node = getenv('IGDB_NODE_PATH') ?: 'node';
        @exec('nohup ' . escapeshellarg($node) . ' ' . escapeshellarg($server)
            . ' > ' . escapeshellarg($log) . ' 2>&1 &');
    }

    if (!$wait) {
        return false;
    }

    // wait up to 8 seconds for it to listen, the first start on windows can be slow
    for ($i = 0; $i < 40; $i++) {
        usleep(200000);
        if (igdb_service_up($port)) {
            return true;
        }
        $status = $proc ? proc_get_status($proc) : null;
        if ($status && !$status['running']) {
            $GLOBALS['igdbStartError'] = 'Node closed right away (exit code ' . $status['exitcode'] . ').';
            return false;
        }
    }
    $GLOBALS['igdbStartError'] = 'Node did not open port ' . $port . ' within 8 seconds.';
    return false;
}

// asks the igdb service to close, used when the admin logs out
function igdb_service_stop(): void
{
    load_env(__DIR__ . '/../../.env');
    $port = (int) (getenv('IGDB_SERVICE_PORT') ?: 3000);
    $pass = igdb_pass(1);
    if ($pass === '' || !igdb_service_up($port)) {
        return;
    }
    $context = stream_context_create(['http' => [
        'method'        => 'GET',
        'header'        => 'Authorization: Bearer ' . $pass,
        'timeout'       => 2,
        'ignore_errors' => true,
    ]]);
    @file_get_contents('http://127.0.0.1:' . $port . '/shutdown', false, $context);
}

// stops an old copy of the node service that holds the port (it doesn't know newer routes) and starts the current code
function igdb_service_restart(): bool
{
    load_env(__DIR__ . '/../../.env');
    $port = (int) (getenv('IGDB_SERVICE_PORT') ?: 3000);
    if (PHP_OS_FAMILY === 'Windows') {
        $lines = [];
        @exec('netstat -ano -p tcp', $lines);
        foreach ($lines as $line) {
            if (preg_match('/^\s*TCP\s+\S+:' . $port . '\s+\S+\s+LISTENING\s+(\d+)/i', $line, $m)) {
                $task = [];
                @exec('tasklist /FI "PID eq ' . (int) $m[1] . '" /NH', $task);
                if (stripos(implode(' ', $task), 'node.exe') !== false) {   // only node, never another program on that port
                    @exec('taskkill /F /PID ' . (int) $m[1]);
                }
            }
        }
    } else {
        @exec('pkill -f ' . escapeshellarg('node (.*/node-server/)?server[.]js'));
    }
    for ($i = 0; $i < 30 && igdb_service_up($port); $i++) {
        usleep(100000);
    }
    return igdb_service_start();
}

// sends a JSON response with an HTTP status 
function json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

// fetch gets the json, a normal form post goes to $redirect instead (no $redirect: json for both)
function reply(array $data, int $status = 200, ?string $redirect = null): void
{
    if ($redirect !== null && !is_fetch_request()) {
        header('Location: ' . $redirect);
        exit;
    }
    json_out($data, $status);
}

// the store's full link for search engines and share cards, from STORE_URL in .env ('/GamingStore/' at the start is dropped)
function site_url(string $path = ''): string
{
    $base = rtrim((string) getenv('STORE_URL'), '/');
    if (!preg_match('~^https?://[^/\s]+(/\S*)?$~', $base)) {
        $host = preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $_SERVER['HTTP_HOST'] ?? '') ? $_SERVER['HTTP_HOST'] : 'localhost';
        $base = (($_SERVER['HTTPS'] ?? 'off') !== 'off' ? 'https' : 'http') . '://' . $host . '/GamingStore';
    }
    return $base . '/' . ltrim(preg_replace('~^/GamingStore/~', '', $path), '/');
}

// the questions customers ask, shown on the Contact page and in llms.txt (one list, so both say the same)
function store_faq(): array
{
    $hours = implode(', ', array_map(fn($d, $h) => $d . ' ' . $h, array_keys(STORE_INFO['hours']), STORE_INFO['hours']));
    return [
        ['How much is delivery?',
         'Delivery is free on every order. We ship to your Saudi National Address.'],
        ['What address do I need at checkout?',
         'Your Saudi National Address short address: 4 letters and 4 numbers. You can find it in Absher or the SPL app.'],
        ['What do New, Pre-Owned, Pre-order and Digital mean?',
         'New is factory sealed and never opened. Pre-Owned was played before, tested by us and guaranteed to work. '
         . 'Pre-order is a game not released yet, it ships on release day. Digital is a redeem code sent to your email.'],
        ['How do I get a digital game?',
         'We email you a redeem code right after you buy, and the code is on your receipt too. Enter it in your platform\'s store to download the game.'],
        ['When does a pre-order ship?',
         'On the game\'s release day. The product page shows the release date for each platform.'],
        ['Do I need an account to order?',
         'No. You can check out as a guest with your name, email, phone and national address. With an account you can also see your order history.'],
        ['How do I know where my order is?',
         'We email you when the order is placed and every time its status changes: Processing, Shipped and Delivered.'],
        ['Which platforms do you sell games for?',
         'PlayStation, Xbox, Nintendo and PC, for new consoles and retro ones. The Platforms menu shows which platforms have games right now.'],
        ['Where is the shop and when is it open?',
         STORE_INFO['address'] . '. Open ' . $hours . '.'],
        ['How can I ask about my order?',
         'Send the form on the Contact page with your order number (like ORD-00012) and we reply by email, or call us on ' . STORE_INFO['phone'] . '.'],
    ];
}

// structured data search engines and ai answers read (schema.org json-ld), safe inside a script tag
function json_ld(array $data): string
{
    $data = ['@context' => 'https://schema.org'] + $data;
    return '<script type="application/ld+json">' . json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . "</script>\n";
}

// the store as schema.org data: name, address, phone and opening hours (home and contact pages)
function store_json_ld(): array
{
    return [
        '@type'     => 'Store',
        '@id'       => site_url('#store'),
        'name'      => 'GamingStore',
        'url'       => site_url(),
        'logo'      => site_url('frontend/icons/logos/favicon-192.png'),
        'image'     => site_url('frontend/icons/logos/favicon-192.png'),
        'email'     => STORE_INFO['email'],
        'telephone' => STORE_INFO['phone'],
        'address'   => [
            '@type' => 'PostalAddress', 'streetAddress' => 'Building A11, College of Computer Science and Information Technology, Imam Abdulrahman bin Faisal University',
            'addressLocality' => 'Dammam', 'postalCode' => '31451', 'addressCountry' => 'SA',
        ],
        'geo' => ['@type' => 'GeoCoordinates', 'latitude' => 26.3948879, 'longitude' => 50.1957014],
        'openingHoursSpecification' => [
            ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'], 'opens' => '10:00', 'closes' => '23:00'],
            ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'Friday', 'opens' => '14:00', 'closes' => '23:00'],
        ],
        'currenciesAccepted' => 'SAR',
    ];
}

// shows the store's "page not found" page (404) and stops
function not_found_page(): void
{
    require __DIR__ . '/../../frontend/customer/404.php';
    exit;
}

// stops a request sent with the wrong method: fetch gets 405, a backend file opened in the browser gets the 404 page
function require_method(string $method): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        if (!is_fetch_request()) {
            not_found_page();
        }
        header('Allow: ' . $method);
        json_out(['error' => $method . ' only.', 'message' => $method . ' only.'], 405);
    }
}

// an error nothing caught: the details go to the php error log
set_exception_handler(function (Throwable $e): void {
    error_log('Uncaught ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    $message = 'Something went wrong. Please try again.';
    if (!headers_sent()) {
        if (is_fetch_request()) {
            json_out(['error' => $message, 'message' => $message], 500);
        }
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo $message;
});

// true when cart.js and popups.js sent the request with fetch
function is_fetch_request(): bool
{
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
}

// starts the session, SameSite=Lax stops the browser sending the session cookie on form posts from other sites
function start_session(): void
{
    if (session_status() === PHP_SESSION_NONE && empty($GLOBALS['gsSessionReleased'])) {
        session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
        session_start();
    }
}

// lets this admin's other pages load while a slow request waits
function release_session(): void
{
    csrf_token();   // made now, the page prints it later
    session_write_close();
    $GLOBALS['gsSessionReleased'] = true;
}

// phone for display
function phone_display(?string $phone): string
{
    $digits = valid_ksa_phone((string) $phone);
    return $digits !== '' ? '0' . $digits : (string) $phone;
}

function masked_email(string $email): string
{
    [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
    return mb_substr($name, 0, 1) . str_repeat('•', max(3, min(8, mb_strlen($name) - 1))) . '@' . $domain;
}

// product fields add product
function validate_product_fields(PDO $pdo, array $post, array &$errors): array
{
    $name = trim((string) ($post['name'] ?? ''));
    if ($name === '') {
        $errors['name'] = 'Enter the game name.';
    } elseif (mb_strlen($name, 'UTF-8') > 150) {
        $errors['name'] = 'Game name must be 150 characters or fewer.';
    }

    $condition = (string) ($post['condition_type'] ?? '');
    if (!in_array($condition, CONDITION_TYPES, true)) {
        $errors['condition_type'] = 'Choose a condition.';
    }

    $ageRating = (string) ($post['age_rating'] ?? '');
    if (!in_array($ageRating, AGE_RATINGS, true)) {
        $errors['age_rating'] = 'Choose the store age rating.';
    }

    // price is DECIMAL(6,2)
    $priceRaw = trim((string) ($post['price'] ?? ''));
    if ($priceRaw === '') {
        $errors['price'] = 'Enter a price.';
    } elseif (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $priceRaw)) {
        $errors['price'] = 'Price must be a number up to 9999.99 with at most 2 decimals.';
    } elseif ((float) $priceRaw <= 0) {
        $errors['price'] = 'Price must be more than 0.';
    }

    $stockRaw = trim((string) ($post['stock'] ?? ''));
    if ($stockRaw === '') {
        $errors['stock'] = 'Enter the stock quantity.';
    } elseif (!ctype_digit($stockRaw)) {
        $errors['stock'] = 'Stock must be a whole number, 0 or more.';
    } elseif ((int) $stockRaw > 100000) {
        $errors['stock'] = 'Stock must be 100,000 or less.';
    }

    $description = trim((string) ($post['description'] ?? ''));
    if (mb_strlen($description, 'UTF-8') > 2000) {
        $errors['description'] = 'Description must be 2,000 characters or fewer.';
    }

    // developer and publisher
    $companies = [];
    foreach (['developer' => 'Developer', 'publisher' => 'Publisher', 'supporting_developers' => 'Supporting developers',
              'game_modes' => 'Game modes', 'player_perspectives' => 'Player perspectives'] as $field => $label) {
        $value = trim(preg_replace('/\s+/u', ' ', (string) ($post[$field] ?? '')));
        $value = implode(', ', array_filter(array_map('trim', explode(',', $value)), 'strlen'));   // "Valve ,, EA" -> "Valve, EA"
        if (mb_strlen($value, 'UTF-8') > 150) {
            $errors[$field] = $label . ' must be 150 characters or fewer.';
        }
        $companies[$field] = $value;
    }

    // release date: optional, from the date box (yyyy-mm-dd)
    $releaseDate = trim((string) ($post['release_date'] ?? ''));
    if ($releaseDate !== '' && valid_release_date($releaseDate) === null) {
        $errors['release_date'] = 'Enter a real date between 1970 and 2100.';
    }

    // genres local 
    $genreIds = [];
    foreach ((array) ($post['genres'] ?? []) as $g) {
        if (!ctype_digit((string) $g)) {
            $errors['genres'] = 'One of the genres is not valid.';
            break;
        }
        $genreIds[(int) $g] = (int) $g;
    }
    $genreIds = array_values($genreIds);
    if (!isset($errors['genres']) && $genreIds) {
        $marks = implode(',', array_fill(0, count($genreIds), '?'));
        $check = $pdo->prepare("SELECT COUNT(*) FROM genres WHERE genre_id IN ($marks)");
        $check->execute($genreIds);
        if ((int) $check->fetchColumn() !== count($genreIds)) {
            $errors['genres'] = 'One of the genres is not in the store genre list.';
        }
    }

    return [
        'name' => $name, 'condition_type' => $condition, 'age_rating' => $ageRating,
        'price' => $priceRaw, 'stock' => $stockRaw, 'description' => $description, 'genres' => $genreIds,
        'developer' => $companies['developer'], 'publisher' => $companies['publisher'],
        'supporting_developers' => $companies['supporting_developers'], 'game_modes' => $companies['game_modes'],
        'player_perspectives' => $companies['player_perspectives'],
        'release_date' => valid_release_date($releaseDate),
    ];
}

// optional cover upload field
function has_cover_upload(mixed $file, array &$errors): bool
{
    $hasFile = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($hasFile && $file['error'] !== UPLOAD_ERR_OK) {
        $errors['cover'] = in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'The image is larger than 2 MB.'
            : 'The image did not upload. Please choose the file again.';
    }
    return $hasFile;
}

// the games wishlist 
function wishlist_items(PDO $pdo, int $customerId): array
{
    $stmt = $pdo->prepare('SELECT p.product_id, p.name, p.platform, p.condition_type, p.picture, p.price, p.stock
                           FROM wishlist w JOIN products p ON p.product_id = w.product_id
                           WHERE w.customer_id = ? AND p.is_deleted = 0
                           ORDER BY w.added_date DESC');
    $stmt->execute([$customerId]);
    $items = [];
    foreach ($stmt->fetchAll() as $w) {
        $items[] = [
            'id'        => (int) $w['product_id'],
            'name'      => $w['name'],
            'platform'  => $w['platform'],
            'condition' => $w['condition_type'],
            'price'     => (float) $w['price'],
            'stock'     => (int) $w['stock'],
            'cover'     => cover_url($w['picture']),
        ];
    }
    return $items;
}

// one product for the Manage Products table and its edit popup (manage-products.php and product_action.php)
function admin_product_row(array $row, array $genreIds): array
{
    return [
        'product_id'     => (int) $row['product_id'],
        'name'           => $row['name'],
        'platform'       => $row['platform'],
        'condition_type' => $row['condition_type'],
        'cover'          => cover_url($row['picture']),
        'price'          => $row['price'],
        'stock'          => (int) $row['stock'],
        'age_rating'     => $row['age_rating'],
        'is_deleted'     => (int) $row['is_deleted'],
        'igdb_id'        => $row['igdb_id'] !== null ? (int) $row['igdb_id'] : null,
        'description'    => (string) $row['description'],
        'developer'      => (string) $row['developer'],
        'publisher'      => (string) $row['publisher'],
        // null = added before these columns, "Fill from IGDB" asks for them
        'supporting_developers' => $row['supporting_developers'],
        'game_modes'     => $row['game_modes'],
        'player_perspectives' => $row['player_perspectives'],
        'release_date'   => (string) $row['release_date'],
        'created_at'     => (string) $row['created_at'],
        'genre_ids'      => $genreIds,
    ];
}

// failed logins: 5 wrong passwords for one username/email from one browser, or 20 from one browser,
// within 15 minutes and that login waits until the oldest of them is 15 minutes old
const LOGIN_TRIES        = 5;
const LOGIN_TRIES_IP     = 20;
const LOGIN_LOCK_MINUTES = 15;

// the same login written in other letter case counts as one
function login_key(string $login): string
{
    return mb_strtolower(mb_substr(trim($login), 0, 100));
}

// the tries are kept in the session ($_SESSION['attempts'][scope][login] = times), no table:
// 'admin' / 'customer' = wrong passwords, 'reset' = asking for a password code, 'contact' = Contact Us messages
function attempts_wait_minutes(string $scope, string $key, int $maxKey, int $maxAll, int $minutes): int
{
    start_session();
    $since = time() - $minutes * 60;
    $mine  = $all = [];
    foreach ($_SESSION['attempts'][$scope] ?? [] as $login => $times) {
        foreach ($times as $at) {
            if ($at > $since) {
                $all[] = $at;
                if ($login === login_key($key)) {
                    $mine[] = $at;
                }
            }
        }
    }
    $wait = 0;
    foreach ([[$mine, $maxKey], [$all, $maxAll]] as [$times, $max]) {
        if (count($times) >= $max) {
            rsort($times);
            $wait = max($wait, (int) ceil(($times[$max - 1] + $minutes * 60 - time()) / 60));
        }
    }
    return max(0, $wait);
}

// counts one try (tries older than a day are dropped)
function attempt_record(string $scope, string $key): void
{
    start_session();
    $times   = array_filter($_SESSION['attempts'][$scope][login_key($key)] ?? [], fn($at) => $at > time() - 86400);
    $times[] = time();
    $_SESSION['attempts'][$scope][login_key($key)] = array_values($times);
}

// forgets the tries of $key in this browser
function attempts_clear(string $scope, string $key): void
{
    start_session();
    unset($_SESSION['attempts'][$scope][login_key($key)]);
}

// minutes this login has to wait, 0 when it may try
function login_wait_minutes(string $scope, string $login): int
{
    return attempts_wait_minutes($scope, $login, LOGIN_TRIES, LOGIN_TRIES_IP, LOGIN_LOCK_MINUTES);
}

// remembers a wrong password
function login_failed(string $scope, string $login): void
{
    attempt_record($scope, $login);
}

// the right password clears this login's wrong ones from this browser
function login_succeeded(string $scope, string $login): void
{
    attempts_clear($scope, $login);
}

function login_wait_message(int $minutes): string
{
    return 'Too many wrong passwords. Please wait ' . $minutes . ' minute' . ($minutes === 1 ? '' : 's') . ' and try again.';
}

// buyer shown in the admin pages
function buyer_name(?string $name, int $customerId): string
{
    $name = trim((string) $name);
    return $name !== '' ? $name : 'Customer #' . (int) $customerId;
}

// the dashboard's recent orders: the last orders placed, newest first 
const RECENT_ORDERS = 5;
function recent_orders(PDO $pdo): array
{
    $rows = $pdo->query(
        'SELECT o.order_id, o.total, o.status, o.customer_id, c.name AS buyer_name
         FROM orders o
         JOIN customers c ON c.customer_id = o.customer_id
         ORDER BY o.order_id DESC
         LIMIT ' . RECENT_ORDERS
    )->fetchAll();
    return array_map(fn($o) => [
        'order_id' => (int) $o['order_id'],
        'ref'      => order_ref($o['order_id']),
        'buyer'    => buyer_name($o['buyer_name'], (int) $o['customer_id']),
        'total'    => (float) $o['total'],
        'status'   => $o['status'],
    ], $rows);
}

// change from $before to $now
function pct_change(float $now, float $before): ?string
{
    if ($before <= 0) {
        return null;
    }
    $pct = ($now - $before) / $before * 100;
    return ($pct >= 0 ? '+' : '−') . number_format(abs($pct), 1) . '%';
}

// clock for the admin stat now, today, this month and last month
function store_clock(PDO $pdo): array
{
    return $pdo->query("SELECT NOW() AS now_at, CURDATE() AS today,
                               DATE_FORMAT(CURDATE(), '%Y-%m-01') AS month_start,
                               DATE_FORMAT(CURDATE() + INTERVAL 1 MONTH, '%Y-%m-01') AS month_end,
                               DATE_FORMAT(CURDATE() - INTERVAL 1 MONTH, '%Y-%m-01') AS last_month_start")->fetch();
}
