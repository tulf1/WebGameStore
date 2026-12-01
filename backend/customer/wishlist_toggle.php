<?php
// Author: Saud Alshahrani 

// wishlist heart 
require_once __DIR__ . '/../includes/customer_identity.php';  

require_method('POST');

$productId = filter_var($_POST['product_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$stmt = $pdo->prepare('SELECT 1 FROM products WHERE product_id = ? AND is_deleted = 0');
$stmt->execute([$productId ?: 0]);
if ($productId === false || !$stmt->fetchColumn()) {
    json_out(['error' => 'Sorry, this game is no longer available.'], 404);
}

$customer_id = customer_id_for_saving($pdo);
// saves the game, or takes it off when it was saved already (or action=remove)
$saved = false;
if (($_POST['action'] ?? '') !== 'remove') {
    $add = $pdo->prepare('INSERT IGNORE INTO wishlist (customer_id, product_id) VALUES (?, ?)');
    $add->execute([$customer_id, $productId]);
    $saved = $add->rowCount() === 1;
}
if (!$saved) {
    $pdo->prepare('DELETE FROM wishlist WHERE customer_id = ? AND product_id = ?')->execute([$customer_id, $productId]);
}

// the updated list
json_out(['ok' => true, 'saved' => $saved, 'items' => wishlist_items($pdo, (int) $customer_id)]);

// Author: Saud Alshahrani 
