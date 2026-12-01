<?php
// API Log page: fetch only, json replies
// GET  ?action=list&days=1|7|30   the rows of a period (no bodies)
// GET  ?action=row&id=            one call with what was sent and what came back
// POST action=clear_old           deletes calls older than 30 days
// POST action=import_file         moves the calls in node-server/api-log.jsonl into the table
// GET  ?action=partner&days=      partner codes: ours sent to the partner and theirs received
// POST action=partner_resend id=  sends one of our codes to the partner again now
// POST action=partner_email id=   emails the customer their gift code again
// Name : NASSER TURKI WAHBU

require_once __DIR__ . '/../includes/admin_page.php';   // admin login + csrf check
require_once __DIR__ . '/../includes/api_log.php';
require_once __DIR__ . '/../includes/partner_log.php';

$action = (string) ($_GET['action'] ?? $_POST['action'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    release_session();
    if ($action === 'list') {
        $days = (int) ($_GET['days'] ?? 7);
        $days = in_array($days, [1, 7, 30], true) ? $days : 7;
        json_out(['ok' => true] + api_log_page($pdo, $days));
    }
    if ($action === 'partner') {
        $days = (int) ($_GET['days'] ?? 7);
        json_out(['ok' => true] + partner_log_page($pdo, in_array($days, [1, 7, 30], true) ? $days : 7));
    }
    if ($action === 'row') {
        $row = api_log_row($pdo, (string) ($_GET['id'] ?? ''));
        if (!$row) {
            json_out(['error' => 'This call is not in the log any more.'], 404);
        }
        json_out(['ok' => true, 'row' => $row]);
    }
    json_out(['error' => 'Unknown action'], 400);
}

require_method('POST');

if ($action === 'partner_resend' || $action === 'partner_email') {
    $id     = (int) ($_POST['id'] ?? 0);
    $result = $action === 'partner_resend' ? partner_resend($pdo, $id) : partner_email_again($pdo, $id);
    json_out($result, isset($result['error']) ? $result['status'] : 200);
}

if ($action === 'import_file') {
    [$moved, $error] = api_log_import_file($pdo);
    if ($error !== '') {
        json_out(['error' => $error], 500);
    }
    json_out(['ok' => true, 'moved' => $moved]);
}

if ($action === 'clear_old') {
    $deleted = $pdo->exec('DELETE FROM api_log WHERE created_at < NOW() - INTERVAL 30 DAY');
    json_out(['ok' => true, 'deleted' => (int) $deleted]);
}
json_out(['error' => 'Unknown action'], 400);
