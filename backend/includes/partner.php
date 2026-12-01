<?php
// partner store gift codes: the codes they send us (partner_coupons) and the ones we send them (partner_outbox)
// Name : NASSER TURKI WAHBU

if (!function_exists('load_env')) {
    require_once __DIR__ . '/functions.php';
}
require_once __DIR__ . '/api_service.php';
require_once __DIR__ . '/mailer.php';
load_env(__DIR__ . '/../../.env');

const PARTNER_CODE_RE = '/^[A-Z0-9][A-Z0-9-]{0,19}$/';
const PARTNER_SESSION_KEY = 'partner_coupon';

// words in the partner's item names for each of our platforms, in this order (Switch 2 before Switch)
const PARTNER_PLATFORM_WORDS = [
    'PS5'             => ['playstation 5', 'playstation5', 'ps5', 'ps 5', 'dualsense'],
    'PS4'             => ['playstation 4', 'playstation4', 'ps4', 'ps 4', 'dualshock 4'],
    'Xbox Series X|S' => ['xbox series', 'series x', 'series s'],
    'Xbox One'        => ['xbox one'],
    'Switch 2'        => ['switch 2', 'switch2'],
    'Switch'          => ['nintendo switch', 'switch oled', 'switch lite', 'joy-con', 'switch'],
    'PC'              => ['gaming pc', 'gaming laptop', 'pc'],
];

// one PARTNER_ setting from .env
function partner_setting(string $key, string $default = ''): string
{
    $value = getenv($key);
    return ($value === false || trim((string) $value) === '') ? $default : trim((string) $value);
}

// the partner's name shown to customers
function partner_name(): string
{
    return partner_setting('PARTNER_NAME', 'Prime Electronics');
}

// "gaming" -> "GAMING", false when it can't be a code
function partner_clean_code(mixed $code): string|false
{
    $code = is_string($code) ? strtoupper(trim($code)) : '';
    return preg_match(PARTNER_CODE_RE, $code) ? $code : false;
}

// the platforms of the partner's order: [['name' => 'PlayStation 5']] -> ['PS5']
function partner_platforms_from_items(array $items): array
{
    $found = [];
    foreach ($items as $item) {
        $given = trim((string) ($item['platform'] ?? ''));
        foreach (STORE_PLATFORMS as $platform) {
            if ($given !== '' && strcasecmp($given, $platform) === 0) {
                $found[$platform] = true;
                continue 2;
            }
        }
        $name = ' ' . strtolower(preg_replace('/\s+/', ' ', $given . ' ' . (string) ($item['name'] ?? ''))) . ' ';
        foreach (PARTNER_PLATFORM_WORDS as $platform => $words) {
            foreach ($words as $word) {
                if (preg_match('/(?<![a-z0-9])' . preg_quote($word, '/') . '(?![a-z0-9])/', $name)) {
                    $found[$platform] = true;
                    continue 3;
                }
            }
        }
    }
    return array_keys($found);
}

// discount in riyals, rounded to halalas
function partner_discount(float $subtotal, int $percent): float
{
    return round($subtotal * max(0, min(100, $percent)) / 100, 2);
}

// "PS5" or "PS5 or Switch"
function partner_platform_text(array $platforms): string
{
    return implode(' or ', $platforms);
}

// checks a code for a cart; $lock keeps the row locked until the checkout commits
function partner_coupon_check(PDO $pdo, string $code, array $platforms, float $subtotal, bool $lock = false): array
{
    $clean = partner_clean_code($code);
    if ($clean === false) {
        return ['ok' => false, 'message' => 'That doesn’t look like a gift code. Check it and try again.'];
    }
    $stmt = $pdo->prepare('SELECT coupon_id, code, discount_percent, expires_at, platforms, used_at, issued_by,
                                  (expires_at > UTC_TIMESTAMP()) AS still_valid
                           FROM partner_coupons WHERE code = ?' . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$clean]);
    $coupon = $stmt->fetch();
    if (!$coupon) {
        return ['ok' => false, 'message' => 'We don’t know the code ' . $clean . '. Check it, or try again in a minute if you just got it.'];
    }
    if ($coupon['used_at'] !== null) {
        return ['ok' => false, 'message' => 'The code ' . $clean . ' was already used.'];
    }
    if (!(int) $coupon['still_valid']) {
        return ['ok' => false, 'message' => 'The code ' . $clean . ' expired on ' . date('j M Y', strtotime($coupon['expires_at'] . ' UTC')) . '.'];
    }
    $needs = array_values(array_filter(explode(',', (string) $coupon['platforms'])));
    if ($needs && !array_intersect($needs, $platforms)) {
        return ['ok' => false, 'message' => 'The code ' . $clean . ' needs at least one ' . partner_platform_text($needs)
                                          . ' game in your cart.'];
    }
    $percent = (int) $coupon['discount_percent'];
    $amount  = partner_discount($subtotal, $percent);
    return [
        'ok'      => true,
        'coupon'  => $coupon,
        'code'    => $clean,
        'percent' => $percent,
        'amount'  => $amount,
        'total'   => round($subtotal - $amount, 2),
        'note'    => $percent . '% off from ' . (trim((string) $coupon['issued_by']) ?: partner_name())
                   . ($needs ? ' (with a ' . partner_platform_text($needs) . ' game)' : ''),
    ];
}

// ?coupon=CODE from the partner's link is kept in the session for checkout
function partner_coupon_remember(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || !isset($_GET['coupon'])) {
        return;
    }
    $code = partner_clean_code($_GET['coupon']);
    if ($code !== false) {
        $_SESSION[PARTNER_SESSION_KEY] = $code;
    }
}

// "GS-7KQ2X9": the prefix from .env and 6 capital letters or digits
function partner_new_code(): string
{
    $prefix = strtoupper(partner_setting('PARTNER_COUPON_PREFIX', 'GS-'));
    $chars  = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // no 0/O or 1/I, easier to type
    $code   = '';
    for ($i = 0; $i < 6; $i++) {
        $code .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return substr($prefix . $code, 0, 20);
}

// makes this order's gift code (once), returns the partner_outbox row
function partner_outbox_create(PDO $pdo, int $orderId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM partner_outbox WHERE order_id = ?');
    $stmt->execute([$orderId]);
    $row = $stmt->fetch();
    if ($row) {
        return $row;
    }
    $percent = max(1, min(100, (int) partner_setting('PARTNER_COUPON_DISCOUNT', '15')));
    $days    = max(1, (int) partner_setting('PARTNER_COUPON_DAYS', '30'));
    $expires = gmdate('Y-m-d H:i:s', time() + $days * 86400);
    $add     = $pdo->prepare('INSERT INTO partner_outbox (order_id, code, discount_percent, expires_at) VALUES (?, ?, ?, ?)');
    for ($try = 0; $try < 5; $try++) {
        try {
            $add->execute([$orderId, partner_new_code(), $percent, $expires]);
            $stmt->execute([$orderId]);
            return $stmt->fetch() ?: null;
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
            // same code twice: try another one; same order twice: read it
            $stmt->execute([$orderId]);
            if ($found = $stmt->fetch()) {
                return $found;
            }
        }
    }
    return null;
}

// "2026-12-18 16:30:00" (UTC) -> "2026-12-18T16:30:00+00:00"
function partner_iso_utc(string $utc): string
{
    return str_replace(' ', 'T', $utc) . '+00:00';
}

// the JSON we send the partner, the same shape as theirs
function partner_outbox_payload(PDO $pdo, array $row): array
{
    $stmt = $pdo->prepare('SELECT o.order_id, c.name, c.email,
                                  DATE_SUB(o.order_date, INTERVAL TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) SECOND) AS order_utc
                           FROM orders o JOIN customers c ON c.customer_id = o.customer_id WHERE o.order_id = ?');
    $stmt->execute([(int) $row['order_id']]);
    $order = $stmt->fetch() ?: ['order_id' => (int) $row['order_id'], 'name' => '', 'email' => '', 'order_utc' => gmdate('Y-m-d H:i:s')];
    $stmt = $pdo->prepare('SELECT p.name, p.platform, oi.quantity FROM order_items oi JOIN products p ON p.product_id = oi.product_id
                           WHERE oi.order_id = ? ORDER BY oi.order_item_id');
    $stmt->execute([(int) $row['order_id']]);
    return [
        'code'             => $row['code'],
        'discount_percent' => (int) $row['discount_percent'],
        'expires_at'       => partner_iso_utc($row['expires_at']),
        'customer'         => ['name' => (string) $order['name'], 'email' => (string) $order['email']],
        'order'            => [
            'id'    => (int) $order['order_id'],
            'date'  => partner_iso_utc((string) $order['order_utc']),
            'items' => array_map(fn($it) => ['name' => $it['name'], 'quantity' => (int) $it['quantity'], 'platform' => $it['platform']],
                                 $stmt->fetchAll()),
        ],
        'issued_by'        => 'GamingStore',
    ];
}

// after an order: makes its gift code and asks node to send it (it stays pending when node is off);
// the customer gets the email only once the partner has the code (partner_email_gift)
function partner_send_gift(PDO $pdo, int $orderId): ?array
{
    // no code while the partner's address isn't set, or while the partner API (which sends it) is off
    if (partner_setting('PARTNER_GIFTS', 'on') === 'off' || partner_setting('PARTNER_SEND_URL') === '' || partner_setting('PARTNER_API', 'on') === 'off') {
        return null;
    }
    $row = partner_outbox_create($pdo, $orderId);
    if (!$row) {
        return null;
    }
    if (!api_service_up()) {
        api_service_start(false);   // starts it for the next time, the retry sends this one
        return $row;
    }
    $sent = api_service_post('/internal/partner/send', ['outbox_id' => (int) $row['outbox_id'], 'payload' => partner_outbox_payload($pdo, $row)], 1.5);
    if (!$sent['ok']) {
        error_log('partner_send_gift: ' . $sent['error']);
    }
    return $row;
}

// the partner's page with ?coupon=CODE (or &coupon= when it has a ? already)
function partner_link(string $code): string
{
    $base = partner_setting('PARTNER_LINK');
    if ($base === '') {
        return '';
    }
    return $base . (str_contains($base, '?') ? '&' : '?') . 'coupon=' . rawurlencode($code);
}

// our store's link with the code filled in
function partner_store_link(string $code): string
{
    $base = rtrim(partner_setting('STORE_URL', 'http://localhost/GamingStore'), '/');
    return $base . '/index.php?coupon=' . rawurlencode($code);
}

// an order's gift code for the receipt, or null
function partner_order_gift(PDO $pdo, int $orderId): ?array
{
    try {
        $stmt = $pdo->prepare("SELECT code, discount_percent, expires_at, status FROM partner_outbox WHERE order_id = ? AND status <> 'skipped'");
        $stmt->execute([$orderId]);
        $row = $stmt->fetch();
    } catch (PDOException $e) {
        return null;   // the migration wasn't run yet
    }
    if (!$row) {
        return null;
    }
    return [
        'code'    => $row['code'],
        'percent' => (int) $row['discount_percent'],
        'until'   => date('j M Y', strtotime($row['expires_at'] . ' UTC')),
        'link'    => partner_link($row['code']),
        'partner' => partner_name(),
        'ready'   => $row['status'] === 'sent',   // the partner has it; before that the code isn't shown
    ];
}

// emails our customer the order's gift code once the partner has it; the row is claimed first so it goes once
function partner_email_gift(PDO $pdo, int $outboxId): array
{
    $claim = $pdo->prepare("UPDATE partner_outbox SET emailed_at = NOW() WHERE outbox_id = ? AND status = 'sent' AND emailed_at IS NULL");
    $claim->execute([$outboxId]);
    if ($claim->rowCount() !== 1) {
        return ['ok' => true, 'status' => 'already'];
    }
    $stmt = $pdo->prepare("SELECT b.order_id, c.customer_id, c.name, c.email FROM partner_outbox b
                           JOIN orders o ON o.order_id = b.order_id JOIN customers c ON c.customer_id = o.customer_id
                           WHERE b.outbox_id = ? AND o.status <> 'Cancelled'");
    $stmt->execute([$outboxId]);
    $order = $stmt->fetch();
    $gift  = $order ? partner_order_gift($pdo, (int) $order['order_id']) : null;
    if (!$order || !$gift || !filter_var((string) $order['email'], FILTER_VALIDATE_EMAIL)) {
        return ['ok' => true, 'status' => 'no email'];
    }
    [$subject, $html] = email_partner_gift($gift, (string) $order['name'], order_ref((int) $order['order_id']));
    $sent = send_email($pdo, $order['email'], $subject, $html, 'partner_gift', (int) $order['customer_id']);
    if (!$sent['ok']) {
        // not sent: the next retry round tries again
        $pdo->prepare('UPDATE partner_outbox SET emailed_at = NULL WHERE outbox_id = ?')->execute([$outboxId]);
    }
    return ['ok' => true, 'status' => $sent['status'], 'error' => $sent['error']];
}


// the big code in an email
function partner_email_code_box(string $code): string
{
    return '<p style="margin:0 0 14px;padding:14px 0;text-align:center;font-family:Consolas,Menlo,monospace;font-size:26px;font-weight:bold;'
         . 'letter-spacing:3px;color:#0b182d;background:#eef6ff;border-radius:8px;">' . e($code) . '</p>';
}

// a button link in an email
function partner_email_button(string $url, string $label): string
{
    return '<p style="margin:0 0 18px;text-align:center;"><a href="' . e($url) . '" style="display:inline-block;padding:12px 22px;'
         . 'background:#1d8fe1;color:#ffffff;font-weight:bold;font-size:15px;text-decoration:none;border-radius:8px;">' . e($label) . '</a></p>';
}

// email to the partner's customer with the code for our store
function email_partner_coupon_received(array $coupon): array
{
    $from  = trim((string) ($coupon['issued_by'] ?? '')) ?: partner_name();
    $needs = array_values(array_filter(explode(',', (string) ($coupon['platforms'] ?? ''))));
    $until = date('j M Y', strtotime($coupon['expires_at'] . ' UTC'));
    $inner = email_hello((string) ($coupon['customer_name'] ?? ''))
           . email_p('Thanks for your purchase at ' . e($from) . '! Here is your gift: <strong>' . (int) $coupon['discount_percent']
                     . '% off</strong> your next order at GamingStore.')
           . partner_email_code_box($coupon['code'])
           . partner_email_button(partner_store_link($coupon['code']), 'Shop at GamingStore')
           . email_p('The button fills in the code for you. It works once, until <strong>' . e($until) . '</strong>'
                     . ($needs ? ', on an order with at least one <strong>' . e(partner_platform_text($needs)) . '</strong> game' : '') . '.');
    return ['Your ' . (int) $coupon['discount_percent'] . '% gift at GamingStore', email_page('A gift from ' . $from, $inner)];
}

// email to our customer with the code for the partner's store
function email_partner_gift(array $gift, string $name, string $orderRef): array
{
    $inner = email_hello($name)
           . email_p('Thanks for order <strong>' . e($orderRef) . '</strong>! Here is a gift from us and ' . e($gift['partner'])
                     . ': <strong>' . (int) $gift['percent'] . '% off</strong> at ' . e($gift['partner']) . '.')
           . partner_email_code_box($gift['code'])
           . ($gift['link'] !== '' ? partner_email_button($gift['link'], 'Use it at ' . $gift['partner']) : '')
           . email_p('It works once, until <strong>' . e($gift['until']) . '</strong>.');
    return ['Your ' . (int) $gift['percent'] . '% gift at ' . $gift['partner'], email_page('A gift for your next order', $inner)];
}
