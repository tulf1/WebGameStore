<?php
// Manage Reviews: hide, show again or delete one review 
// POST action=hide | show | delete, id = review_id
// Author: Saud Alshahrani 

require_once __DIR__ . '/../includes/admin_page.php';   // admin login + csrf check

require_method('POST');

$action = (string) ($_POST['action'] ?? '');
$id     = (int) ($_POST['id'] ?? 0);

$stmt = $pdo->prepare('SELECT 1 FROM reviews WHERE review_id = ?');
$stmt->execute([$id]);
if (!$stmt->fetch()) {
    json_out(['error' => 'This review doesn’t exist any more. Refresh the page.'], 404);
}

switch ($action) {
    // a hidden review stays in the database: not on the product page, not in its stars, it can be shown again
    case 'hide':
    case 'show':
        $pdo->prepare('UPDATE reviews SET is_hidden = ? WHERE review_id = ?')->execute([$action === 'hide' ? 1 : 0, $id]);
        json_out(['ok' => true, 'is_hidden' => $action === 'hide',
                  'message' => $action === 'hide' ? 'The review is hidden from the store.' : 'The review is on the store again.']);
        break;

    // gone for good (the customer can write a new one for the same game)
    case 'delete':
        $pdo->prepare('DELETE FROM reviews WHERE review_id = ?')->execute([$id]);
        json_out(['ok' => true, 'deleted' => true, 'message' => 'The review was deleted.']);
        break;

    default:
        json_out(['error' => 'Unknown action'], 400);
}
