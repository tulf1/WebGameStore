<?php
// Author: <FAHAD ALGHAMDI> 

require_once __DIR__ . '/../includes/admin_page.php';
require_once __DIR__ . '/../includes/receipt_pdf.php';

require_method('GET');
header('Cache-Control: no-store');

$orderId = filter_var($_GET['order_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$stmt    = $pdo->prepare('SELECT customer_id FROM orders WHERE order_id = ?');
$stmt->execute([$orderId ?: 0]);
$customerId = $stmt->fetchColumn();
$order      = $customerId !== false ? order_load($pdo, (int) $orderId, (int) $customerId) : null;
if (!$order) {
    json_out(['error' => 'That order doesn’t exist.'], 404);
}

if (($_GET['pdf'] ?? '') === '1') {
    $pdf = receipt_pdf($order);
    if ($pdf === '') {
        json_out(['error' => 'The PDF couldn’t be made.'], 500);
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . receipt_pdf_name((int) $order['order_id']) . '"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

json_out(['ok' => true, 'name' => 'GamingStore_' . order_ref($order['order_id']), 'html' => order_receipt_paper($order)]);

// Author: <FAHAD ALGHAMDI> 