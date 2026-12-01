<?php
// database side of the partner API: only node on this laptop calls it, with the signed header
// Name : NASSER TURKI WAHBU

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/partner.php';

header('Cache-Control: no-store');

// this laptop only, POST only, signed only
$remote = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remote, ['127.0.0.1', '::1'], true)) {
    json_out(['ok' => false, 'error' => 'Not allowed'], 403);
}
require_method('POST');
$raw = (string) file_get_contents('php://input');
if (!api_verify('to-php', (string) ($_SERVER['HTTP_X_GS_SIGNATURE'] ?? ''), $raw)) {
    json_out(['ok' => false, 'error' => 'Bad or old signature. Is API_SERVICE_SECRET the same for PHP and node (one .env)?'], 401);
}
$in = json_decode($raw, true);
if (!is_array($in)) {
    json_out(['ok' => false, 'error' => 'The body is not JSON.'], 422);
}

try {
    switch ((string) ($in['action'] ?? '')) {
        case 'save_coupon':
            json_out(internal_save_coupon($pdo, (array) ($in['coupon'] ?? [])));
        case 'email_coupon':
            json_out(internal_email_coupon($pdo, (string) ($in['code'] ?? '')));
        case 'outbox_due':
            json_out(internal_outbox_due($pdo));
        case 'outbox_result':
            json_out(internal_outbox_result($pdo, $in));
        case 'email_gift':
            json_out(partner_email_gift($pdo, (int) ($in['outbox_id'] ?? 0)));
        default:
            json_out(['ok' => false, 'error' => 'Unknown action.'], 422);
    }
} catch (Throwable $e) {
    error_log('internal/partner: ' . $e->getMessage());
    $hint = preg_match("/doesn't exist|Unknown column/", $e->getMessage()) ? ' Run the partner part of GamingStoreSchema.sql (or v14_partner_update.sql).' : '';
    json_out(['ok' => false, 'error' => 'Database error: ' . $e->getMessage() . $hint], 500);
}

// saves a code from the partner (checked again here), a resent code isn't added twice
function internal_save_coupon(PDO $pdo, array $c): array
{
    $code = partner_clean_code($c['code'] ?? '');
    $percent = filter_var($c['discount_percent'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
    $expires = (string) ($c['expires_at_utc'] ?? '');
    if ($code === false || $percent === false || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $expires)) {
        return ['ok' => false, 'error' => 'code, discount_percent or expires_at_utc is not valid.'];
    }
    $items = array_values(array_filter((array) ($c['items'] ?? []), 'is_array'));
    $platforms = partner_platforms_from_items($items);
    $itemsText = mb_substr(implode(', ', array_map(fn($i) => trim(((int) ($i['quantity'] ?? 1)) . ' × ' . (string) ($i['name'] ?? '')), $items)), 0, 500);
    $email = filter_var((string) ($c['customer_email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: null;
    $orderId = filter_var($c['partner_order_id'] ?? null, FILTER_VALIDATE_INT);

    // a resent code: count it, update it only while unused
    $stmt = $pdo->prepare('INSERT INTO partner_coupons
                               (code, discount_percent, expires_at, platforms, customer_name, customer_email, partner_order_id, partner_items, issued_by)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                           ON DUPLICATE KEY UPDATE times_received = times_received + 1,
                               discount_percent = IF(used_at IS NULL, VALUES(discount_percent), discount_percent),
                               expires_at       = IF(used_at IS NULL, VALUES(expires_at), expires_at)');
    $stmt->execute([
        $code, $percent, $expires, $platforms ? implode(',', $platforms) : null,
        mb_substr((string) ($c['customer_name'] ?? ''), 0, 100) ?: null, $email,
        $orderId === false ? null : $orderId, $itemsText !== '' ? $itemsText : null,
        mb_substr((string) ($c['issued_by'] ?? ''), 0, 100) ?: null,
    ]);
    $created = $stmt->rowCount() === 1;

    $row = $pdo->prepare('SELECT coupon_id, emailed_at, customer_email FROM partner_coupons WHERE code = ?');
    $row->execute([$code]);
    $saved = $row->fetch();
    return [
        'ok'          => true,
        'created'     => $created,
        'coupon_id'   => (int) $saved['coupon_id'],
        'platforms'   => $platforms,
        'needs_email' => $saved['emailed_at'] === null && $saved['customer_email'] !== null,
    ];
}

// emails the partner's customer once (the row is claimed first)
function internal_email_coupon(PDO $pdo, string $code): array
{
    $code = partner_clean_code($code);
    if ($code === false) {
        return ['ok' => false, 'error' => 'Not a code.'];
    }
    if (partner_setting('PARTNER_EMAIL_CUSTOMERS', 'on') === 'off') {
        return ['ok' => true, 'status' => 'off'];
    }
    $claim = $pdo->prepare('UPDATE partner_coupons SET emailed_at = NOW() WHERE code = ? AND emailed_at IS NULL AND customer_email IS NOT NULL');
    $claim->execute([$code]);
    if ($claim->rowCount() !== 1) {
        return ['ok' => true, 'status' => 'already'];
    }
    $stmt = $pdo->prepare('SELECT * FROM partner_coupons WHERE code = ?');
    $stmt->execute([$code]);
    $coupon = $stmt->fetch();
    [$subject, $html] = email_partner_coupon_received($coupon);
    $sent = send_email($pdo, $coupon['customer_email'], $subject, $html, 'partner_coupon');
    if (!$sent['ok']) {
        // not sent: try again next time
        $pdo->prepare('UPDATE partner_coupons SET emailed_at = NULL WHERE code = ?')->execute([$code]);
    }
    return ['ok' => true, 'status' => $sent['status'], 'error' => $sent['error']];
}

// our codes that still need sending, with their JSON, and the emails that didn't go out yet
// a code that keeps failing waits longer each time: 4, 8, 16, 32, 64 minutes, then every 2 hours
function internal_outbox_due(PDO $pdo): array
{
    $statuses = partner_setting('PARTNER_SEND_URL') !== '' ? "'pending', 'failed', 'skipped'" : "'pending', 'failed'";
    $rows = $pdo->query("SELECT * FROM partner_outbox
                         WHERE status IN ($statuses) AND tries < 30
                           AND (last_try_at IS NULL OR last_try_at < NOW() - INTERVAL LEAST(4 * POW(2, LEAST(tries, 5) - 1), 120) MINUTE)
                           AND expires_at > UTC_TIMESTAMP()
                         ORDER BY outbox_id LIMIT 20")->fetchAll();
    $gifts = $pdo->query("SELECT outbox_id FROM partner_outbox
                          WHERE status = 'sent' AND emailed_at IS NULL AND sent_at > NOW() - INTERVAL 3 DAY LIMIT 20")->fetchAll(PDO::FETCH_COLUMN);
    $coupons = $pdo->query("SELECT code FROM partner_coupons
                            WHERE emailed_at IS NULL AND customer_email IS NOT NULL AND used_at IS NULL
                              AND expires_at > UTC_TIMESTAMP() AND received_at > NOW() - INTERVAL 3 DAY LIMIT 20")->fetchAll(PDO::FETCH_COLUMN);
    return ['ok' => true, 'items' => array_map(fn($r) => ['outbox_id' => (int) $r['outbox_id'], 'payload' => partner_outbox_payload($pdo, $r)], $rows),
            'gift_emails' => array_map('intval', $gifts), 'coupon_emails' => $coupons];
}

// saves sent or failed for one of our codes
function internal_outbox_result(PDO $pdo, array $in): array
{
    $id = filter_var($in['outbox_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        return ['ok' => false, 'error' => 'outbox_id is needed.'];
    }
    $ok = !empty($in['ok']);
    $status = $ok ? 'sent' : (!empty($in['skipped']) ? 'skipped' : 'failed');
    $http = filter_var($in['status'] ?? null, FILTER_VALIDATE_INT);
    // a code already sent stays sent
    $pdo->prepare("UPDATE partner_outbox SET status = ?, tries = tries + 1, last_try_at = NOW(), last_status = ?, last_error = ?,
                          sent_at = IF(? = 'sent', NOW(), sent_at)
                   WHERE outbox_id = ? AND status <> 'sent'")
        ->execute([$status, $http === false ? null : $http, $ok ? null : mb_substr((string) ($in['error'] ?? ''), 0, 255), $status, $id]);
    $mail = $pdo->prepare("SELECT 1 FROM partner_outbox WHERE outbox_id = ? AND status = 'sent' AND emailed_at IS NULL");
    $mail->execute([$id]);
    return ['ok' => true, 'status' => $status, 'needs_email' => (bool) $mail->fetchColumn()];
}
