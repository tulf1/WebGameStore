<?php
// AI Assistant page: fetch only, json replies
// POST action=ask     one question to the admin assistant
// GET  ?action=status&warm=1                         what stops the assistant now, and start loading the model
// GET  ?action=chats&filter=customer|refused|admin   the saved chats
// GET  ?action=chat&id=                               one saved chat with its messages
// Name : NASSER TURKI WAHBU

require_once __DIR__ . '/../includes/admin_page.php';   // admin login + csrf check
require_once __DIR__ . '/../includes/ai_chat.php';

$action = (string) ($_GET['action'] ?? $_POST['action'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    release_session();
    if ($action === 'status') {
        json_out(['ok' => true] + ai_status(!empty($_GET['warm'])));
    }
    if ($action === 'chats') {
        ai_cleanup($pdo);
        json_out(['ok' => true, 'chats' => ai_chat_list($pdo, (string) ($_GET['filter'] ?? 'customer'))]);
    }
    if ($action === 'chat') {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $messages = $id ? ai_chat_messages($pdo, $id) : [];
        if (!$messages) {
            json_out(['error' => 'This chat is not saved any more.'], 404);
        }
        json_out(['ok' => true, 'messages' => $messages]);
    }
    json_out(['error' => 'Unknown action'], 400);
}

require_method('POST');
set_time_limit(180);

if ($action === 'ask') {
    if (!ai_enabled()) {
        json_out(['error' => 'The assistant is turned off (AI_CHAT=off in .env).'], 503);
    }
    $chatId = filter_var($_POST['chat_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    $result = ai_ask($pdo, 'admin', (string) ($_POST['message'] ?? ''), $chatId, null, (int) ($_SESSION['admin_id'] ?? 0), false);
    if (!$result['ok']) {
        json_out(['error' => $result['error'], 'chat_id' => $result['chat_id'] ?? null], $result['status']);
    }
    json_out(['ok' => true, 'chat_id' => $result['chat_id'], 'answer' => $result['answer'], 'draft' => $result['draft']]);
}
json_out(['error' => 'Unknown action'], 400);
