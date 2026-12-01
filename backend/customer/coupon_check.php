<?php
// checkout gift code box: shows the discount for the cart (nothing is used yet), or removes the code
// Author: <FAHAD ALGHAMDI> 

require_once __DIR__ . '/../includes/customer_identity.php';
require_once __DIR__ . '/../includes/cart_lines.php';

require_method('POST');

if (!empty($_POST['remove'])) {
    unset($_SESSION[PARTNER_SESSION_KEY]);
    json_out(['ok' => true, 'removed' => true]);
}

$cart  = cart_lines($pdo);
$lines = array_filter($cart['lines'], fn($l) => $l['state'] !== 'gone');
if (!$lines) {
    json_out(['ok' => false, 'message' => 'Your cart is empty, add a game first.'], 422);
}

$check = partner_coupon_check($pdo, (string) ($_POST['coupon'] ?? ''), array_column($lines, 'platform'), (float) $cart['total']);
if (!$check['ok']) {
    json_out(['ok' => false, 'message' => $check['message']], 422);
}
$_SESSION[PARTNER_SESSION_KEY] = $check['code'];
json_out([
    'ok'       => true,
    'code'     => $check['code'],
    'percent'  => $check['percent'],
    'amount'   => $check['amount'],
    'subtotal' => (float) $cart['total'],
    'total'    => $check['total'],
    'note'     => $check['note'],
]);

// Author: <FAHAD ALGHAMDI> 
