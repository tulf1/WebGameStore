<?php
// Author: Saud Alshahrani 

// customer reviews 
if (!function_exists('e')) {
    require_once __DIR__ . '/functions.php';
}

const REVIEW_COMMENT_MAX = 1000;

// count and average rating of a game
function review_summary(PDO $pdo, int|array $productId): array
{
    $ids   = array_values(array_map('intval', (array) $productId));
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(AVG(r.rating), 0) AS avg_rating
                           FROM reviews r
                           JOIN order_items oi ON oi.order_item_id = r.order_item_id
                           JOIN orders o       ON o.order_id = oi.order_id
                           WHERE oi.product_id IN ($marks) AND o.status <> 'Cancelled' AND r.is_hidden = 0");
    $stmt->execute($ids);
    $row = $stmt->fetch();
    return ['count' => (int) $row['n'], 'average' => round((float) $row['avg_rating'], 1)];
}

// a game's reviews, newest first 
function product_reviews(PDO $pdo, int|array $productId): array
{
    $ids   = array_values(array_map('intval', (array) $productId));   // with the platform each review was for
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT r.reviewer_name, r.rating, r.comment, r.review_date, p.platform, p.condition_type
                           FROM reviews r
                           JOIN order_items oi ON oi.order_item_id = r.order_item_id
                           JOIN orders o       ON o.order_id = oi.order_id
                           JOIN products p     ON p.product_id = oi.product_id
                           WHERE oi.product_id IN ($marks) AND o.status <> 'Cancelled' AND r.is_hidden = 0   -- hidden by the admin: not shown
                           ORDER BY r.review_date DESC, r.review_id DESC");
    $stmt->execute($ids);
    return $stmt->fetchAll();
}

// check ifcan this customer review this game
function review_status(PDO $pdo, int $customerId, int|array $productId): array
{
    // one product, or every version of a game: one review per game, bought on any platform
    $ids   = array_values(array_map('intval', (array) $productId));
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT oi.order_item_id, o.status, r.review_id, p.platform, p.condition_type
                           FROM order_items oi
                           JOIN orders o       ON o.order_id = oi.order_id
                           JOIN products p     ON p.product_id = oi.product_id
                           LEFT JOIN reviews r ON r.order_item_id = oi.order_item_id
                           WHERE o.customer_id = ? AND oi.product_id IN ($marks)
                           ORDER BY o.order_date DESC, oi.order_item_id DESC");
    $stmt->execute(array_merge([$customerId], $ids));
    $item = null;
    foreach ($stmt->fetchAll() as $row) {
        if ($row['review_id'] !== null) {
            return ['can' => false, 'reason' => 'reviewed', 'order_item_id' => null, 'version' => ''];
        }
        if ($item === null && $row['status'] !== 'Cancelled') {
            $item = $row;   // the newest order that counts
        }
    }
    return $item === null
        ? ['can' => false, 'reason' => 'not_bought', 'order_item_id' => null, 'version' => '']
        : ['can' => true, 'reason' => 'ok', 'order_item_id' => (int) $item['order_item_id'],
           'version' => $item['platform'] . ' · ' . $item['condition_type']];   // the copy the review is saved on
}

// the review form check
function review_field_errors(array $values): array
{
    $errors = [];
    if ($values['rating'] < 1 || $values['rating'] > 5) {
        $errors['rating'] = 'Choose a rating from 1 to 5 stars.';
    }
    if ($values['name'] === '') {
        $errors['name'] = 'Please enter the name to show on your review.';
    } elseif (mb_strlen($values['name']) > 50) {
        $errors['name'] = 'Name must be 50 characters or fewer.';
    }
    if (mb_strlen($values['comment']) > REVIEW_COMMENT_MAX) {
        $errors['comment'] = 'Your review must be ' . number_format(REVIEW_COMMENT_MAX) . ' characters or fewer.';
    }
    return $errors;
}

// name the review 
function review_default_name(?string $fullName): string
{
    $parts = preg_split('/\s+/', trim((string) $fullName), -1, PREG_SPLIT_NO_EMPTY);
    if (!$parts) {
        return '';
    }
    $first = array_shift($parts);
    return $parts ? $first . ' ' . mb_strtoupper(mb_substr(end($parts), 0, 1)) . '.' : $first;
}

// Author: Saud Alshahrani 