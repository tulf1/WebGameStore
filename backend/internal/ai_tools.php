<?php
// the AI assistant's data: only node on this laptop calls it, signed, with the role php gave it at the start of the chat
// the model picks the tool and its words; the role and the customer were signed by php in ai_chat.php, node only passes them on
// Name : NASSER TURKI WAHBU

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../includes/api_service.php';
require_once __DIR__ . '/../includes/ai_tools.php';

header('Cache-Control: no-store');

if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    json_out(['ok' => false, 'error' => 'Not allowed'], 403);
}
require_method('POST');
$raw = (string) file_get_contents('php://input');
if (!api_verify('to-php', (string) ($_SERVER['HTTP_X_GS_SIGNATURE'] ?? ''), $raw)) {
    json_out(['ok' => false, 'error' => 'Bad or old signature.'], 401);
}
$in = json_decode($raw, true);
$who = is_array($in) ? ai_ticket_open((string) ($in['ticket'] ?? '')) : null;
if (!$who) {
    json_out(['ok' => false, 'error' => 'The chat ticket is missing, wrong or too old.'], 401);
}

try {
    $args = is_array($in['args'] ?? null) ? $in['args'] : [];
    json_out(['ok' => true, 'result' => ai_run_tool($pdo, (string) ($in['tool'] ?? ''), $args, $who)]);
} catch (Throwable $e) {
    error_log('internal/ai_tools: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'The store data could not be read.'], 500);
}
