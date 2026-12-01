<?php
// Author: Saud Alshahrani 

// write a review 
require_once __DIR__ . '/../includes/customer_identity.php';   
require_once __DIR__ . '/../includes/reviews.php';

function review_reply(array $data, int $status, int $productId): void
{
    reply($data, $status, $productId > 0 ? '/GamingStore/frontend/customer/product-detail.php?id=' . $productId
        . '&review=' . (!empty($data['ok']) ? 'added' : 'error') . '#reviews' : null);
}

require_method('POST');

$productId = (int) filter_var($_POST['product_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$stmt = $pdo->prepare('SELECT 1 FROM products WHERE product_id = ? AND is_deleted = 0');
$stmt->execute([$productId]);
if (!$stmt->fetchColumn()) {
    review_reply(['error' => 'Sorry, this game is no longer available.'], 404, 0);
}

// buyers only (bought on any platform of this game, the review is saved on that copy)
$status = review_status($pdo, (int) $customer_id, game_version_ids($pdo, $productId));
if (!$status['can']) {
    review_reply(['error' => $status['reason'] === 'reviewed'
                    ? 'You have already reviewed this game. Thank you!'
                    : 'Only customers who bought this game can review it.'], 403, $productId);
}

// re-validate everything 
$values = [
    'rating'  => (int) filter_var($_POST['rating'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]),
    'name'    => trim((string) ($_POST['reviewer_name'] ?? '')),
    'comment' => trim((string) ($_POST['comment'] ?? '')),
];
$errors = review_field_errors($values);
// no bad words in the name or the review (same word filter as the game search)
if (!$errors) {
    $bad = bad_words_found([$values['name'], $values['comment']]) ?? [false, false];
    if ($bad[0]) {
        $errors['name'] = 'Please choose a name without bad words.';
    }
    if ($bad[1]) {
        $errors['comment'] = 'Please remove the bad words from your review.';
    }
}
if ($errors) {
    review_reply(['error' => 'Please fix the highlighted fields.', 'fields' => $errors], 422, $productId);
}

try {
    $stmt = $pdo->prepare('INSERT INTO reviews (order_item_id, reviewer_name, rating, comment) VALUES (?, ?, ?, ?)');
    $stmt->execute([$status['order_item_id'], $values['name'], $values['rating'],
                    $values['comment'] === '' ? null : $values['comment']]);
} catch (PDOException $e) {
    // 23000 = the UNIQUE order_item_id the same review sent twice
    if ($e->getCode() === '23000') {
        review_reply(['error' => 'You have already reviewed this game. Thank you!'], 409, $productId);
    }
    error_log('review_add failed: ' . $e->getMessage());
    review_reply(['error' => 'Your review could not be saved. Please try again.'], 500, $productId);
}

review_reply(['ok' => true, 'message' => 'Thanks! Your review was posted.'], 201, $productId);

// Author: Saud Alshahrani 
