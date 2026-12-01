<?php
// Author: <FAHAD ALGHAMDI> 

//  receipt card
if (!function_exists('price_html')) {
    require_once __DIR__ . '/functions.php';
}
require_once __DIR__ . '/redeem_codes.php';
require_once __DIR__ . '/partner.php';

// order data load
function order_load(PDO $pdo, int $orderId, int $customerId): ?array
{
    $stmt = $pdo->prepare('SELECT o.order_id, o.order_date, o.total, o.subtotal, o.discount_code, o.discount_percent, o.discount_amount,
                                  o.shipping_address, o.phone, o.status, c.name, c.email
                           FROM orders o JOIN customers c ON c.customer_id = o.customer_id
                           WHERE o.order_id = ? AND o.customer_id = ?');
    $stmt->execute([$orderId, $customerId]);
    $order = $stmt->fetch();
    if (!$order) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT oi.order_item_id, oi.quantity, oi.price_at_purchase, p.name, p.platform, p.condition_type
                           FROM order_items oi JOIN products p ON p.product_id = oi.product_id
                           WHERE oi.order_id = ? ORDER BY oi.order_item_id');
    $stmt->execute([$orderId]);
    $codes = redeem_order_codes($pdo, $orderId);
    $order['items'] = array_map(fn($it) => $it + ['codes' => $codes[(int) $it['order_item_id']] ?? []], $stmt->fetchAll());
    $order['gift']  = partner_order_gift($pdo, $orderId);   // our code for the partner store, or null
    return $order;
}

// the amounts of an order: subtotal before the discount (old orders have none), the discount, the total paid
function order_money(array $order): array
{
    $total    = (float) $order['total'];
    $discount = (float) ($order['discount_amount'] ?? 0);
    return [
        'subtotal' => isset($order['subtotal']) ? (float) $order['subtotal'] : $total + $discount,
        'discount' => $discount,
        'label'    => $discount > 0 ? 'Discount ' . ($order['discount_code'] ?? '') . ' (' . (int) ($order['discount_percent'] ?? 0) . '%)' : '',
        'total'    => $total,
    ];
}

// customer orders
function customer_orders(PDO $pdo, int $customerId): array
{
    $stmt = $pdo->prepare('SELECT order_id, order_date, total, status, shipping_address FROM orders
                           WHERE customer_id = ? ORDER BY order_date DESC, order_id DESC');
    $stmt->execute([$customerId]);

    $orders = [];
    foreach ($stmt->fetchAll() as $o) {
        $o['items'] = [];
        $orders[(int) $o['order_id']] = $o;
    }
    if (!$orders) {
        return [];
    }

    // removed game still belongs to the order
    $ids   = array_keys($orders);
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt  = $pdo->prepare("SELECT oi.order_id, oi.quantity, p.product_id, p.name, p.platform, p.picture, p.is_deleted
                            FROM order_items oi JOIN products p ON p.product_id = oi.product_id
                            WHERE oi.order_id IN ($marks) ORDER BY oi.order_item_id");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $item) {
        $orders[(int) $item['order_id']]['items'][] = $item;
    }
    return $orders;
}


// the receipt card 
function order_receipt(array $order): string
{
    $phone = phone_display($order['phone']);
    ob_start();
    ?>
    <div class="confirm-card" data-order-id="<?= (int) $order['order_id'] ?>" data-print-name="GamingStore_<?= e(order_ref($order['order_id'])) ?>">
        <div class="confirm-top">
            <div>
                <h3 class="confirm-ref">Order <?= e(order_ref($order['order_id'])) ?></h3>
                <p class="confirm-date"><?= e(date('F j, Y · g:i A', strtotime($order['order_date']))) ?></p>
            </div>
            <span class="status-badge <?= status_class($order['status']) ?>"><?= e($order['status']) ?></span>
        </div>

        <ul class="confirm-items">
            <?php foreach ($order['items'] as $item): ?>
                <li>
                    <div>
                        <span class="confirm-name"><?= e($item['name']) ?></span>
                        <span class="confirm-meta"><?= e($item['platform'] . ' · ' . $item['condition_type'] . ' · Qty ' . $item['quantity']) ?></span>
                        <?php if (!empty($item['codes'])): ?>
                            <span class="confirm-code">Redeem code sent to your email</span>
                        <?php endif; ?>
                    </div>
                    <span class="confirm-price"><?= price_html($item['price_at_purchase'] * $item['quantity']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php $money = order_money($order); ?>
        <dl class="summary-list confirm-sum">
            <div><dt>Subtotal</dt><dd><?= price_html($money['subtotal']) ?></dd></div>
            <?php if ($money['discount'] > 0): ?>
                <div class="summary-discount"><dt><?= e($money['label']) ?></dt><dd>−<?= price_html($money['discount']) ?></dd></div>
            <?php endif; ?>
            <div><dt>Shipping</dt><dd>Free</dd></div>
            <div class="summary-total"><dt>Total Paid</dt><dd><?= price_html($money['total']) ?></dd></div>
        </dl>

        <?php if (!empty($order['gift']) && $order['status'] !== 'Cancelled'): $gift = $order['gift']; ?>
            <div class="gift-card">
                <p class="gift-card-title">Your gift: <?= (int) $gift['percent'] ?>% off at <?= e($gift['partner']) ?></p>
                <?php if (!$gift['ready']): ?>
                    <p class="gift-card-note">We're passing your code to <?= e($gift['partner']) ?>. It comes by email in a few minutes, and shows here too.</p>
                <?php else: ?>
                <p class="gift-card-code"><?= e($gift['code']) ?></p>
                <p class="gift-card-note">Works once, until <?= e($gift['until']) ?>. We emailed it to you too.</p>
                <?php endif; ?>
                <?php if ($gift['ready'] && $gift['link'] !== ''): ?>
                    <a class="btn btn-primary btn-sm" href="<?= e($gift['link']) ?>" target="_blank" rel="noopener">Use it at <?= e($gift['partner']) ?></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="confirm-ship">
            <h4 class="confirm-label">Shipping to</h4>
            <p><?= e(trim(($order['name'] ?? '') . ' · ' . $order['shipping_address'], ' ·')) ?></p>
            <p>Phone: <?= e($phone) ?></p>
        </div>
        <?= order_receipt_paper($order) ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

// the printed receipt
function order_receipt_paper(array $order): string
{
    $ref   = order_ref($order['order_id']);
    $count = array_sum(array_map(fn($i) => (int) $i['quantity'], $order['items']));
    $shop  = STORE_INFO;
    ob_start();
    ?>
    <div class="receipt-paper" hidden>
        <header class="rp-head">
            <img class="rp-logo" src="<?= e(LOGO_URL) ?>header-logo.svg" alt="GamingStore">
            <div class="rp-title">
                <span class="rp-kicker">Receipt</span>
                <span class="rp-ref"><?= e($ref) ?></span>
            </div>
        </header>

        <div class="rp-facts">
            <div><span class="rp-label">Order date</span><?= e(date('j M Y · g:i A', strtotime($order['order_date']))) ?></div>
            <div><span class="rp-label">Items</span><?= $count ?> game<?= $count === 1 ? '' : 's' ?></div>
            <div><span class="rp-label">Status</span><span class="rp-status <?= status_class($order['status']) ?>"><?= e($order['status']) ?></span></div>
        </div>

        <div class="rp-parties">
            <div>
                <h4 class="rp-label">Billed &amp; shipped to</h4>
                <p class="rp-strong"><?= e(($order['name'] ?? '') !== '' ? $order['name'] : 'Guest') ?></p>
                <?php if (!empty($order['email'])): ?><p><?= e($order['email']) ?></p><?php endif; ?>
                <p><?= e(phone_display($order['phone'])) ?></p>
                <p>National address: <strong><?= e($order['shipping_address']) ?></strong></p>
            </div>
            <div>
                <h4 class="rp-label">Sold by</h4>
                <p class="rp-strong">GamingStore</p>
                <p><?= e($shop['address']) ?></p>
                <p><?= e($shop['phone']) ?> · <?= e($shop['email']) ?></p>
            </div>
        </div>

        <table class="rp-table">
            <thead>
                <tr><th scope="col">#</th><th scope="col">Item</th><th scope="col">Qty</th><th scope="col">Unit price</th><th scope="col">Amount</th></tr>
            </thead>
            <tbody>
                <?php foreach ($order['items'] as $n => $item): ?>
                    <tr>
                        <td><?= $n + 1 ?></td>
                        <td>
                            <span class="rp-strong"><?= e($item['name']) ?></span>
                            <span class="rp-meta"><?= e($item['platform'] . ' · ' . $item['condition_type']) ?></span>
                            <?php if (!empty($item['codes'])): ?>
                                <span class="rp-meta">Redeem code sent by email</span>
                            <?php endif; ?>
                        </td>
                        <td><?= (int) $item['quantity'] ?></td>
                        <td><?= price_html($item['price_at_purchase']) ?></td>
                        <td><?= price_html($item['price_at_purchase'] * $item['quantity']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="rp-bottom">
            <p class="rp-note">
                <?php if ($order['status'] === 'Cancelled'): ?>
                    <strong>This order was cancelled.</strong>
                <?php else: ?>
                    Shipping to your national address is free. Keep this receipt for returns or questions about your order.
                <?php endif; ?>
            </p>
            <dl class="rp-totals">
                <?php $money = order_money($order); ?>
                <div><dt>Subtotal (<?= $count ?> item<?= $count === 1 ? '' : 's' ?>)</dt><dd><?= price_html($money['subtotal']) ?></dd></div>
                <?php if ($money['discount'] > 0): ?>
                    <div><dt><?= e($money['label']) ?></dt><dd>−<?= price_html($money['discount']) ?></dd></div>
                <?php endif; ?>
                <div><dt>Shipping</dt><dd>Free</dd></div>
                <div class="rp-grand"><dt><?= $order['status'] === 'Cancelled' ? 'Order total' : 'Total paid' ?></dt><dd><?= price_html($money['total']) ?></dd></div>
            </dl>
        </div>

        <footer class="rp-foot">
            <p class="rp-thanks">Thank you for shopping with GamingStore!</p>
            <p>Questions about this order? Call <?= e($shop['phone']) ?> or email <?= e($shop['email']) ?> with the order number <?= e($ref) ?>.</p>
        </footer>
    </div>
    <?php
    return (string) ob_get_clean();
}

// Author: <FAHAD ALGHAMDI> 