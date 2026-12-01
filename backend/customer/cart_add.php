<?php
// Author: Saud Alshahrani 

// add to cart
require_once __DIR__ . '/../includes/customer_identity.php';  

// json for cart.js
function cart_reply(array $data, int $status, int $productId): void
{
    // buy now without js goes straight to checkout
    if (!empty($data['ok']) && ($_POST['buy'] ?? '') === '1') {
        reply($data, $status, '/GamingStore/frontend/customer/checkout.php');
    }
    $back = '/GamingStore/frontend/customer/product-detail.php?id=' . $productId;
    if (!empty($data['ok'])) {
        $back .= '&cart=added';
    } elseif (($data['error'] ?? '') === 'stock') {
        $back .= '&cart=stock';
    } else {
        $back .= '&cart=error';
    }
    reply($data, $status, $productId > 0 ? $back : '/GamingStore/index.php');
}

require_method('POST');

$productId = filter_var($_POST['product_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$quantity  = filter_var($_POST['quantity'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999]]);

if ($productId === false) {
    cart_reply(['error' => 'invalid', 'message' => 'Unknown product.'], 400, 0);
}
if ($quantity === false) {
    cart_reply(['error' => 'invalid', 'message' => 'Please enter a whole number from 1 upwards.'], 400, $productId);
}

// current row price and name come from the db
$stmt = $pdo->prepare('SELECT name, platform, price, stock FROM products WHERE product_id = ? AND is_deleted = 0');
$stmt->execute([$productId]);
$product = $stmt->fetch();
if (!$product) {
    cart_reply(['error' => 'not_found', 'message' => 'Sorry, this game is no longer available.'], 404, $productId);
}

$inCart = (int) ($_SESSION['cart'][$productId]['quantity'] ?? 0);

$available = (int) $product['stock'];
if ($inCart + $quantity > $available) {
    if ($available <= 0) {
        $msg = 'Sorry, this game is out of stock.';
    } elseif ($inCart >= $available) {
        $msg = 'Only ' . $available . ' left, and all ' . $available . ' are already in your cart.';
    } elseif ($inCart > 0) {
        $msg = 'Only ' . $available . ' left - you already have ' . $inCart . ' in your cart, so you can add ' . ($available - $inCart) . ' more.';
    } else {
        $msg = 'Only ' . $available . ' left.';
    }
    cart_reply([
        'error'     => 'stock',
        'message'   => $msg,
        'available' => $available,
        'in_cart'   => $inCart,
        'count'     => cart_count(),
        'total'     => cart_total(),
    ], 409, $productId);
}

cart_save_line($pdo, customer_id_for_saving($pdo), $productId, $inCart + $quantity);
$_SESSION['cart'][$productId] = [
    'name'     => $product['name'],
    'platform' => $product['platform'],
    'price'    => (float) $product['price'],   
    'quantity' => $inCart + $quantity,
];

cart_reply([
    'ok'        => true,
    'count'     => cart_count(),
    'total'     => cart_total(),
    'in_cart'   => $inCart + $quantity,
    'available' => $available,
    'message'   => $quantity . ' × ' . $product['name'] . ' (' . $product['platform'] . ') added to your cart.',
], 200, $productId);

// Author: Saud Alshahrani 
