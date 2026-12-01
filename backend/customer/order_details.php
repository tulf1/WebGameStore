<?php
// Author: <FAHAD ALGHAMDI> 

// order details
require_once __DIR__ . '/../includes/customer_identity.php';   
require_once __DIR__ . '/../includes/order_receipt.php';

require_method('GET');

$orderId = filter_var($_GET['order_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$order   = $orderId ? order_load($pdo, $orderId, (int) $customer_id) : null;
if (!$order) {
    json_out(['error' => "We couldn't find that order."], 404);
}

json_out(['ok' => true, 'html' => order_receipt($order)]);

// Author: <FAHAD ALGHAMDI> 
