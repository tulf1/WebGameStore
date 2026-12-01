<?php
// the store's chat assistant: one question from the chat box, the answer as json
// GET ?status=1 says if the assistant can answer now (warm=1 also starts loading the model); no details for visitors
// Name : NASSER TURKI WAHBU

require_once __DIR__ . '/../includes/customer_identity.php';   // session, csrf check, the visitor's customer row
require_once __DIR__ . '/../includes/ai_chat.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['status'])) {
    release_session();
    $status = ai_status(!empty($_GET['warm']));
    json_out(['ok' => true, 'ready' => $status['ready'], 'loading' => !empty($status['loading'])]);
}

require_method('POST');
set_time_limit(180);
if (!ai_enabled()) {
    json_out(['error' => 'The assistant is turned off right now.'], 503);
}

$chatId = filter_var($_POST['chat_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
$result = ai_ask($pdo, 'customer', (string) ($_POST['message'] ?? ''), $chatId, customer_id_for_saving($pdo), null, $signed_in_customer !== null);

if (!$result['ok']) {
    json_out(['error' => $result['error'], 'chat_id' => $result['chat_id'] ?? null], $result['status']);
}
json_out(['ok' => true, 'chat_id' => $result['chat_id'], 'answer' => $result['answer']]);
