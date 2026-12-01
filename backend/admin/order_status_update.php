<?php
// Author: Faisal Abdulaziz Alhajri 

// check admin login
require_once __DIR__ . '/../includes/admin_page.php';

function back_to_orders(string $view, int $orderId, string $filter, array $extra): void
{
    $params = ($view === 'detail' && $orderId > 0) ? ['order_id' => $orderId] : [];
    if ($view !== 'detail' && in_array($filter, ORDER_STATUSES, true)) {
        $params['status'] = $filter;
    }
    $params = array_merge($params, $extra);
    if (($_POST['embed'] ?? '') === '1') {
        $params['embed'] = 1;
    }
    // json for the vue page
    $codes = ['notfound' => 404, 'illegal' => 409, 'badstatus' => 422, 'error' => 500];
    reply(['ok' => in_array($extra['msg'], ['updated', 'nochange'], true)] + $extra, $codes[$extra['msg']] ?? 200,
          '/GamingStore/frontend/admin/manage-orders.php' . ($params ? '?' . http_build_query($params) : ''));
}

// only post
require_method('POST');

$orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$newStatus = (string) ($_POST['status'] ?? '');
$view    = ($_POST['view'] ?? '') === 'detail' ? 'detail' : 'list';
$filter  = (string) ($_POST['filter'] ?? '');

if ($orderId === false) {
    back_to_orders('list', 0, $filter, ['msg' => 'notfound']);
}
if (!in_array($newStatus, ORDER_STATUSES, true)) {
    back_to_orders($view, $orderId, $filter, ['msg' => 'badstatus', 'order' => $orderId]);
}

$restocked = 0;
try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT status FROM orders WHERE order_id = ? FOR UPDATE');
    $stmt->execute([$orderId]);
    $current = $stmt->fetchColumn();

    if ($current === false) {
        $pdo->rollBack();
        back_to_orders('list', 0, $filter, ['msg' => 'notfound']);
    }
    if ($current === $newStatus) {
        $pdo->rollBack();
        back_to_orders($view, $orderId, $filter, ['msg' => 'nochange', 'order' => $orderId]);
    }
    // check allowed change
    if (!in_array($newStatus, ORDER_TRANSITIONS[$current] ?? [], true)) {
        $pdo->rollBack();
        back_to_orders($view, $orderId, $filter, ['msg' => 'illegal', 'order' => $orderId, 'from' => $current, 'to' => $newStatus]);
    }

    $pdo->prepare('UPDATE orders SET status = ? WHERE order_id = ?')->execute([$newStatus, $orderId]);

    $restocked = 0;
    // cancel = put stock back
    if ($newStatus === 'Cancelled') {
        $sum = $pdo->prepare("SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi JOIN products p ON p.product_id = oi.product_id
                              WHERE oi.order_id = ? AND p.condition_type <> 'Digital'");
        $sum->execute([$orderId]);
        $restocked = (int) $sum->fetchColumn();

        $pdo->prepare(
            'UPDATE products p
             JOIN (SELECT product_id, SUM(quantity) AS qty
                   FROM order_items WHERE order_id = ? GROUP BY product_id) oi
               ON oi.product_id = p.product_id
             SET p.stock = p.stock + oi.qty
             WHERE p.condition_type <> \'Digital\''
        )->execute([$orderId]);
    }

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('order_status_update failed: ' . $e->getMessage());
    back_to_orders($view, $orderId, $filter, ['msg' => 'error', 'order' => $orderId]);
}

// the customer gets an email when the order ships, arrives or is cancelled (a failed email doesn't undo the change)
try {
    require_once __DIR__ . '/../includes/receipt_pdf.php';
    require_once __DIR__ . '/../includes/mailer.php';
    $stmt = $pdo->prepare('SELECT customer_id FROM orders WHERE order_id = ?');
    $stmt->execute([$orderId]);
    $buyerId = (int) $stmt->fetchColumn();
    $changed = order_load($pdo, $orderId, $buyerId);
    if ($changed && trim((string) $changed['email']) !== '') {
        [$subject, $html] = email_order_status($changed, $newStatus, (string) $changed['name']);
        send_email($pdo, (string) $changed['email'], $subject, $html, 'order_status', $buyerId,
                   mail_mode() === 'log' ? [] : ['attachments' => receipt_pdf_for($pdo, $orderId)]);
    }
} catch (Throwable $e) {
    error_log('order_status_update: status email: ' . $e->getMessage());
}

$extra = ['msg' => 'updated', 'order' => $orderId, 'to' => $newStatus];
if ($newStatus === 'Cancelled') {
    $extra['n'] = $restocked;
}
back_to_orders($view, $orderId, $filter, $extra);

// Author: Faisal Abdulaziz Alhajri 
