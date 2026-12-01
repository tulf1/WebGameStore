<?php
// the receipt download pdf file use dompdf lib 
// Name : NASSER TURKI WAHBU 

require_once __DIR__ . '/order_receipt.php';

const DOMPDF_AUTOLOAD = __DIR__ . '/../lib/vendor/autoload.php';
const RECEIPT_PDF_CSS = __DIR__ . '/../../frontend/css/receipt-pdf.css';

function receipt_pdf_ready(): bool
{
    if (!is_file(DOMPDF_AUTOLOAD)) {
        return false;
    }
    require_once DOMPDF_AUTOLOAD;
    return class_exists(\Dompdf\Dompdf::class);
}

function receipt_pdf_image(string $file): string
{
    static $cache = [];
    return $cache[$file] ??= 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents(dirname(__DIR__, 2) . '/' . $file));
}
// add price with icon ryial
function receipt_pdf_price(float $amount): string
{
    return '<span class="rx-price"><img class="rx-riyal" src="' . receipt_pdf_image('frontend/icons/icon/riyal-receipt.jpg') . '" alt="SAR">&nbsp;'
         . number_format($amount, 2, '.', ',') . '</span>';
}
// text
function receipt_pdf_text(string $text): string
{
    if (preg_match('/\p{Arabic}/u', $text) && !preg_match('/[A-Za-z0-9]/', $text)) {
        $text = implode('', array_reverse(mb_str_split($text)));
    }
    return e($text);
}
// the pdf build the css from receipt-pdf.css in it only file
// the dompdf does't support some of css thing 
function receipt_pdf_html(array $order): string
{
    $ref       = order_ref($order['order_id']);
    $count     = array_sum(array_map(fn($i) => (int) $i['quantity'], $order['items']));
    $shop      = STORE_INFO;
    $cancelled = $order['status'] === 'Cancelled';
    ob_start();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>GamingStore receipt <?= e($ref) ?></title>
<style><?= is_file(RECEIPT_PDF_CSS) ? file_get_contents(RECEIPT_PDF_CSS) : '' ?></style>
</head>
<body>
    <table class="rx-head">
        <tr>
            <td><img class="rx-logo" src="<?= receipt_pdf_image('frontend/icons/logos/receipt-logo.jpg') ?>" alt="GamingStore"></td>
            <td style="text-align: right;">
                <div class="rx-kicker">Receipt</div>
                <div class="rx-ref"><?= e($ref) ?></div>
            </td>
        </tr>
    </table>

    <table class="rx-facts">
        <tr>
            <td class="rx-first"><span class="rx-label">Order date</span><?= e(date('j M Y · g:i A', strtotime($order['order_date']))) ?></td>
            <td><span class="rx-label">Items</span><?= $count ?> game<?= $count === 1 ? '' : 's' ?></td>
            <td><span class="rx-label">Status</span><span class="rx-status"><?= e($order['status']) ?></span></td>
        </tr>
    </table>

    <table class="rx-parties">
        <tr>
            <td class="rx-box">
                <span class="rx-label">Billed &amp; shipped to</span>
                <p class="rx-name"><?= receipt_pdf_text(($order['name'] ?? '') !== '' ? (string) $order['name'] : 'Guest') ?></p>
                <?php if (!empty($order['email'])): ?><p><?= e($order['email']) ?></p><?php endif; ?>
                <p><?= e(phone_display($order['phone'])) ?></p>
                <p>National address: <strong><?= e($order['shipping_address']) ?></strong></p>
            </td>
            <td class="rx-gap"></td>
            <td class="rx-box">
                <span class="rx-label">Sold by</span>
                <p class="rx-name">GamingStore</p>
                <p><?= e($shop['address']) ?></p>
                <p><?= e($shop['phone']) ?> · <?= e($shop['email']) ?></p>
            </td>
        </tr>
    </table>

    <table class="rx-items">
        <thead>
            <tr><th class="rx-n">#</th><th>Item</th><th class="rx-r">Qty</th><th class="rx-r">Unit price</th><th class="rx-r">Amount</th></tr>
        </thead>
        <tbody>
            <?php foreach ($order['items'] as $n => $item): ?>
                <tr>
                    <td class="rx-n"><?= $n + 1 ?></td>
                    <td>
                        <span class="rx-strong"><?= receipt_pdf_text((string) $item['name']) ?></span>
                        <span class="rx-meta"><?= e($item['platform'] . ' · ' . $item['condition_type']) ?></span>
                        <?php if (!empty($item['codes'])): ?>
                            <span class="rx-meta">Redeem code sent by email</span>
                        <?php endif; ?>
                    </td>
                    <td class="rx-r"><?= (int) $item['quantity'] ?></td>
                    <td class="rx-r"><?= receipt_pdf_price((float) $item['price_at_purchase']) ?></td>
                    <td class="rx-r rx-amount"><?= receipt_pdf_price($item['price_at_purchase'] * $item['quantity']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <table class="rx-bottom">
        <tr>
            <td class="rx-note">
                <?php if ($cancelled): ?>
                    <strong>This order was cancelled.</strong>
                <?php else: ?>
                    Shipping to your national address is free. Keep this receipt for returns or questions about your order.
                <?php endif; ?>
            </td>
            <td></td>
            <td style="width: 250px;">
                <table class="rx-totals">
                    <?php $money = order_money($order); ?>
                    <tr><td class="rx-dt">Subtotal (<?= $count ?> item<?= $count === 1 ? '' : 's' ?>)</td><td class="rx-dd"><?= receipt_pdf_price($money['subtotal']) ?></td></tr>
                    <?php if ($money['discount'] > 0): ?>
                        <tr><td class="rx-dt"><?= e($money['label']) ?></td><td class="rx-dd">−<?= receipt_pdf_price($money['discount']) ?></td></tr>
                    <?php endif; ?>
                    <tr><td class="rx-dt">Shipping</td><td class="rx-dd">Free</td></tr>
                    <tr class="rx-space"><td colspan="2"></td></tr>
                    <tr class="rx-grand"><td class="rx-dt"><?= $cancelled ? 'Order total' : 'Total paid' ?></td><td class="rx-dd"><?= receipt_pdf_price((float) $order['total']) ?></td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="rx-foot">
        <p class="rx-thanks">Thank you for shopping with GamingStore!</p>
        <p>Questions about this order? Call <?= e($shop['phone']) ?> or email <?= e($shop['email']) ?> with the order number <?= e($ref) ?>.</p>
    </div>
</body>
</html>
    <?php
    return (string) ob_get_clean();
}
// pdf rander
function receipt_pdf(array $order): string
{
    if (!receipt_pdf_ready()) {
        return '';
    }
    try {
        $dompdf = new \Dompdf\Dompdf([
            'defaultFont'     => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'chroot'          => dirname(__DIR__, 2),
            'tempDir'         => sys_get_temp_dir(),
        ]);
        $dompdf->loadHtml(receipt_pdf_html($order), 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        return (string) $dompdf->output();
    } catch (Throwable $e) {
        error_log('receipt_pdf: ' . $e->getMessage());
        return '';
    }
}
// name 
function receipt_pdf_name(int $orderId): string
{
    return 'GamingStore_' . order_ref($orderId) . '.pdf';
}
// customer info
function receipt_pdf_for(PDO $pdo, int $orderId): array
{
    $stmt = $pdo->prepare('SELECT customer_id FROM orders WHERE order_id = ?');
    $stmt->execute([$orderId]);
    $customerId = $stmt->fetchColumn();
    $order      = $customerId !== false ? order_load($pdo, $orderId, (int) $customerId) : null;
    $pdf        = $order ? receipt_pdf($order) : '';
    return $pdf !== '' ? [[$pdf, receipt_pdf_name($orderId), 'application/pdf']] : [];
}
