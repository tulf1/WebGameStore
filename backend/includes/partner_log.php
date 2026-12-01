<?php
// the partner part of the API Log page: our gift codes (partner_outbox) and the partner's codes (partner_coupons)
// Name : NASSER TURKI WAHBU

require_once __DIR__ . '/partner.php';

const PARTNER_LOG_LIMIT = 200;

// a UTC time from the partner tables in the store's time
function partner_log_local(?string $utc): string
{
    return $utc ? date('M j, Y g:i A', strtotime($utc . ' UTC')) : '';
}

// a time saved with NOW()
function partner_log_time(?string $time): string
{
    return $time ? date('M j, Y g:i A', strtotime($time)) : '';
}

// the partner settings and both lists for one period
function partner_log_page(PDO $pdo, int $days): array
{
    $since  = date('Y-m-d H:i:s', strtotime("-$days days"));
    $sendTo = partner_setting('PARTNER_SEND_URL');
    $sent = $pdo->prepare("SELECT b.*, c.name AS customer_name, c.customer_id, b.expires_at <= UTC_TIMESTAMP() AS expired
                           FROM partner_outbox b JOIN orders o ON o.order_id = b.order_id LEFT JOIN customers c ON c.customer_id = o.customer_id
                           WHERE b.created_at >= ? ORDER BY b.outbox_id DESC LIMIT " . PARTNER_LOG_LIMIT);
    $sent->execute([$since]);
    $got = $pdo->prepare("SELECT *, expires_at <= UTC_TIMESTAMP() AS expired FROM partner_coupons
                          WHERE received_at >= ? ORDER BY coupon_id DESC LIMIT " . PARTNER_LOG_LIMIT);
    $got->execute([$since]);
    return [
        'partner' => [
            'name'     => partner_name(),
            'apiOn'    => partner_setting('PARTNER_API', 'on') !== 'off',
            'giftsOn'  => partner_setting('PARTNER_GIFTS', 'on') !== 'off',
            'sendTo'   => $sendTo === '' ? '' : (string) parse_url($sendTo, PHP_URL_HOST) . (parse_url($sendTo, PHP_URL_PORT) ? ':' . parse_url($sendTo, PHP_URL_PORT) : ''),
            'keySet'   => partner_setting('PARTNER_SEND_KEY', partner_setting('PARTNER_KEY')) !== '',
            'running'  => api_service_up(),
            'port'     => api_service_port(),
        ],
        'sent' => array_map(fn($r) => [
            'id'        => (int) $r['outbox_id'],
            'code'      => $r['code'],
            'order'     => order_ref((int) $r['order_id']),
            'orderId'   => (int) $r['order_id'],
            'customer'  => $r['customer_id'] !== null ? buyer_name((string) $r['customer_name'], (int) $r['customer_id']) : '',
            'percent'   => (int) $r['discount_percent'],
            'status'    => $r['status'],
            'tries'     => (int) $r['tries'],
            'answer'    => $r['last_status'] === null ? null : (int) $r['last_status'],
            'error'     => (string) $r['last_error'],
            'created'   => partner_log_time($r['created_at']),
            'lastTry'   => partner_log_time($r['last_try_at']),
            'sentAt'    => partner_log_time($r['sent_at']),
            'emailedAt' => partner_log_time($r['emailed_at']),
            'expires'   => partner_log_local($r['expires_at']),
            'expired'   => (bool) $r['expired'],
        ], $sent->fetchAll()),
        'received' => array_map(fn($r) => [
            'code'      => $r['code'],
            'percent'   => (int) $r['discount_percent'],
            'customer'  => (string) $r['customer_name'],
            'email'     => (string) $r['customer_email'],
            'items'     => (string) $r['partner_items'],
            'platforms' => partner_platform_text($r['platforms'] ? explode(',', $r['platforms']) : []),
            'received'  => partner_log_time($r['received_at']),
            'times'     => (int) $r['times_received'],
            'emailedAt' => partner_log_time($r['emailed_at']),
            'usedAt'    => partner_log_time($r['used_at']),
            'usedOrder' => $r['used_order_id'] ? order_ref((int) $r['used_order_id']) : '',
            'expires'   => partner_log_local($r['expires_at']),
            'expired'   => (bool) $r['expired'],
        ], $got->fetchAll()),
    ];
}

// sends one of our codes to the partner again now, even if it failed many times
function partner_resend(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT * FROM partner_outbox WHERE outbox_id = ? AND expires_at > UTC_TIMESTAMP()');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['error' => 'This code is not there any more or has expired.', 'status' => 404];
    }
    if (partner_setting('PARTNER_SEND_URL') === '') {
        return ['error' => 'PARTNER_SEND_URL is empty in .env, so there is nowhere to send it.', 'status' => 422];
    }
    if (partner_setting('PARTNER_API', 'on') === 'off') {
        return ['error' => 'The partner API is off (PARTNER_API=off in .env).', 'status' => 422];
    }
    if (!api_service_start()) {
        return ['error' => 'The partner API (node) could not be started: ' . ($GLOBALS['igdbStartError'] ?? 'see node-server/service.log'), 'status' => 503];
    }
    $pdo->prepare("UPDATE partner_outbox SET tries = LEAST(tries, 29), last_try_at = NULL WHERE outbox_id = ?")->execute([$id]);
    $sent = api_service_post('/internal/partner/send', ['outbox_id' => $id, 'payload' => partner_outbox_payload($pdo, $row)], 3.0);
    return $sent['ok'] ? ['ok' => true, 'message' => 'Sending ' . $row['code'] . ' to ' . partner_name() . '…']
                       : ['error' => 'The partner API did not take it: ' . $sent['error'], 'status' => 502];
}

// emails the order's customer their gift code again (only once the partner has it)
function partner_email_again(PDO $pdo, int $id): array
{
    $pdo->prepare("UPDATE partner_outbox SET emailed_at = NULL WHERE outbox_id = ? AND status = 'sent'")->execute([$id]);
    $sent = partner_email_gift($pdo, $id);
    if (($sent['status'] ?? '') === 'already' || ($sent['status'] ?? '') === 'no email') {
        return ['error' => $sent['status'] === 'no email' ? 'This order has no customer email.' : 'Only codes the partner has can be emailed.', 'status' => 422];
    }
    return ($sent['error'] ?? '') === '' ? ['ok' => true, 'message' => 'Email sent.'] : ['error' => 'The email failed: ' . $sent['error'], 'status' => 502];
}
