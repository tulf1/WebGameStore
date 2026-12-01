<?php
// dashboard low stock: adds copies to a game's stock in one click
// POST product_id, amount -> the new stock
// Author: Faisal Abdulaziz Alhajri 

require_once __DIR__ . '/../includes/admin_page.php';   // admin login + csrf check

const RESTOCK_MAX_ADD = 1000;     // copies in one go
const STOCK_LIMIT     = 100000;   // same limit as the edit form

// 1. only POST, it changes the stock
require_method('POST');

// 2. which game and how many, whole numbers only
$productId = filter_var($_POST['product_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$amount    = filter_var($_POST['amount'] ?? '', FILTER_VALIDATE_INT);
if ($productId === false) {
    json_out(['error' => 'That game was not found.'], 404);
}
if ($amount === false || $amount < 1 || $amount > RESTOCK_MAX_ADD) {
    json_out(['error' => 'Add between 1 and ' . number_format(RESTOCK_MAX_ADD) . ' copies.', 'field' => 'amount'], 422);
}

// 3. add in one step, so two admins at once can't lose a count; removed games and the limit are checked in the same query
$upd = $pdo->prepare("UPDATE products SET stock = stock + ? WHERE product_id = ? AND is_deleted = 0 AND stock + ? <= ? AND condition_type <> 'Digital'");
$upd->execute([$amount, $productId, $amount, STOCK_LIMIT]);

$stmt = $pdo->prepare('SELECT name, platform, condition_type, stock, is_deleted FROM products WHERE product_id = ?');
$stmt->execute([$productId]);
$row = $stmt->fetch();
if (!$row || (int) $row['is_deleted'] === 1) {
    json_out(['error' => 'That game was not found or was removed.'], 404);
}
if ($row['condition_type'] === 'Digital') {
    json_out(['error' => 'Digital games get their stock from redeem codes. Add codes in Redeem Codes.', 'field' => 'amount'], 422);
}
if ($upd->rowCount() === 0) {
    json_out(['error' => 'Stock can be ' . number_format(STOCK_LIMIT) . ' at most.', 'field' => 'amount'], 422);
}

json_out([
    'ok'      => true,
    'stock'   => (int) $row['stock'],
    'message' => 'Added ' . $amount . ' to ' . $row['name'] . ' (' . $row['platform'] . '). It now has ' . (int) $row['stock'] . ' in stock.',
]);
