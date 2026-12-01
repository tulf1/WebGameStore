<?php
// the AI assistant's chat on the php side: limits, which chat belongs to whom, saving, and the signed call to node (POST /ai/chat)
// Name : NASSER TURKI WAHBU

require_once __DIR__ . '/ai_tools.php';

const AI_KEEP_DAYS = 30;
// questions allowed: [in 5 minutes, in a day] per person, and per network address (many people can share one, like a campus)
const AI_LIMITS    = ['customer' => [8, 60], 'admin' => [30, 400]];
const AI_IP_LIMITS = [30, 300];

// the assistant is on unless AI_CHAT=off in .env
function ai_enabled(): bool
{
    return strtolower((string) getenv('AI_CHAT')) !== 'off';
}

// null when this person may ask now, or the message to show
function ai_rate_limited(PDO $pdo, string $role, ?int $customerId, ?int $adminId, string $ip): ?string
{
    $count = function (string $who, $value, string $since) use ($pdo, $role) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM ai_messages m JOIN ai_chats c ON c.chat_id = m.chat_id
                               WHERE m.sender = 'user' AND c.role = ? AND c.$who = ? AND m.created_at >= ?");
        $stmt->execute([$role, $value, $since]);
        return (int) $stmt->fetchColumn();
    };
    $fiveMin = date('Y-m-d H:i:s', strtotime('-5 minutes'));
    $oneDay  = date('Y-m-d H:i:s', strtotime('-1 day'));
    [$short, $day] = AI_LIMITS[$role];
    [$who, $value] = $role === 'admin' ? ['admin_id', $adminId] : ['customer_id', $customerId];
    if ($count($who, $value, $fiveMin) >= $short || ($role === 'customer' && $count('ip', $ip, $fiveMin) >= AI_IP_LIMITS[0])) {
        return 'You are asking a lot right now. Please wait a few minutes and try again.';
    }
    if ($count($who, $value, $oneDay) >= $day || ($role === 'customer' && $count('ip', $ip, $oneDay) >= AI_IP_LIMITS[1])) {
        return 'You reached today\'s limit for the assistant. Please try again tomorrow.';
    }
    return null;
}

// the chat if it belongs to this person, or a new one
function ai_chat_open(PDO $pdo, string $role, ?int $chatId, ?int $customerId, ?int $adminId, string $ip, string $question): int
{
    if ($chatId) {
        $stmt = $pdo->prepare('SELECT chat_id FROM ai_chats WHERE chat_id = ? AND role = ? AND ' . ($role === 'admin' ? 'admin_id = ?' : 'customer_id = ?'));
        $stmt->execute([$chatId, $role, $role === 'admin' ? $adminId : $customerId]);
        if ($stmt->fetchColumn()) {
            return $chatId;
        }
    }
    ai_cleanup($pdo);
    $now  = date('Y-m-d H:i:s');   // every chat time comes from php's clock, so the limits and the lists agree
    $stmt = $pdo->prepare('INSERT INTO ai_chats (role, customer_id, admin_id, ip, title, started_at, last_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$role, $customerId, $adminId, mb_substr($ip, 0, 45), mb_substr(ai_untrusted($question, 115), 0, 120), $now, $now]);
    return (int) $pdo->lastInsertId();
}

// the last messages of the chat, for the model to follow the conversation
function ai_history(PDO $pdo, int $chatId): array
{
    $stmt = $pdo->prepare('SELECT sender, body, blocked FROM ai_messages WHERE chat_id = ? ORDER BY message_id DESC LIMIT 16');
    $stmt->execute([$chatId]);
    $keep = [];
    foreach (array_reverse($stmt->fetchAll()) as $m) {
        // a refused or failed answer goes, with the question before it, so the model doesn't copy the refusal next time
        if ($m['sender'] === 'assistant' && ((int) $m['blocked'] === 1 || str_starts_with($m['body'], 'Error: '))) {
            if ($keep && end($keep)['role'] === 'user') {
                array_pop($keep);
            }
            continue;
        }
        if ((int) $m['blocked'] === 0) {
            $keep[] = ['role' => $m['sender'], 'content' => mb_substr($m['body'], 0, 800)];
        }
    }
    return array_slice($keep, -6);
}

function ai_save_message(PDO $pdo, int $chatId, string $sender, string $body, array $tools = [], bool $blocked = false, ?int $ms = null): void
{
    $now = date('Y-m-d H:i:s');
    $pdo->prepare('INSERT INTO ai_messages (chat_id, sender, body, tools, blocked, duration_ms, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$chatId, $sender, mb_substr($body, 0, 4000), $tools ? mb_substr(implode(', ', $tools), 0, 255) : null, $blocked ? 1 : 0, $ms, $now]);
    $pdo->prepare('UPDATE ai_chats SET messages = messages + 1, refused = refused + ?, last_at = ? WHERE chat_id = ?')
        ->execute([$blocked && $sender === 'assistant' ? 1 : 0, $now, $chatId]);
}

// chats older than 30 days are deleted (their messages go with them)
function ai_cleanup(PDO $pdo): void
{
    $pdo->prepare('DELETE FROM ai_chats WHERE last_at < ?')->execute([date('Y-m-d H:i:s', strtotime('-' . AI_KEEP_DAYS . ' days'))]);
}

// a signed POST to the node service; [http status, decoded answer or null]
function ai_node_post(string $path, array $data, int $timeout): array
{
    $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $base = rtrim(getenv('IGDB_SERVICE_URL') ?: 'http://127.0.0.1:' . (int) (getenv('IGDB_SERVICE_PORT') ?: 3000), '/');
    $context = stream_context_create(['http' => [
        'method'        => 'POST',
        'header'        => "Content-Type: application/json\r\nAccept: application/json\r\nX-GS-Signature: " . api_sign('to-node', $body) . "\r\n",
        'content'       => $body,
        'timeout'       => $timeout,
        'ignore_errors' => true,
    ]]);
    $answer = @file_get_contents($base . $path, false, $context);
    $code   = isset($http_response_header[0]) && preg_match('/\s(\d{3})\s?/', $http_response_header[0], $m) ? (int) $m[1] : 0;
    $reply  = $answer === false ? null : json_decode($answer, true);
    return [$code, is_array($reply) ? $reply : null];
}

// an old copy of node (from before the assistant) answers 404, or 401 from its admin pass check
function ai_old_service(int $code, ?array $reply): bool
{
    return $code === 404 || ($code === 401 && !str_contains((string) ($reply['error'] ?? ''), 'signature'));
}

// one call to node's AI routes: starts node, and restarts an old copy that doesn't have the route; [reply or null, why not]
function ai_node_call(string $path, array $data, int $timeout): array
{
    if (!igdb_service_start()) {
        return [null, 'The assistant service could not be started: ' . ($GLOBALS['igdbStartError'] ?? 'see node-server/service.log')];
    }
    [$code, $reply] = ai_node_post($path, $data, $timeout);
    if (ai_old_service($code, $reply) && igdb_service_restart()) {
        [$code, $reply] = ai_node_post($path, $data, $timeout);
    }
    if (ai_old_service($code, $reply)) {   // still the old copy: PHP could not stop it
        return [null, 'Node is still the old copy and could not be restarted from here. Docker: run docker compose up -d --build once. XAMPP: run taskkill /F /IM node.exe'];
    }
    if (!is_array($reply)) {
        return [null, $code === 404 ? 'Node is an old copy without this route. Restart the web container (docker compose restart web) or run taskkill /F /IM node.exe.'
                                    : 'Node did not answer (' . ($code ?: 'no connection') . ').'];
    }
    return [$reply, isset($reply['error']) ? (string) $reply['error'] : ''];
}

// the question to node's /ai/chat; the model on a laptop cpu can take a while
function ai_node_ask(array $data): array
{
    [$reply, $why] = ai_node_call('/ai/chat', $data, 160);
    if (!is_array($reply) || !isset($reply['answer'])) {
        return ['ok' => false, 'error' => $why !== '' ? $why : 'The assistant did not answer.'];
    }
    return ['ok' => true] + $reply;
}

// what stops the assistant right now: turned off, Ollama closed, model missing or the node service; warm = start loading the model
function ai_status(bool $warm): array
{
    $model = getenv('AI_MODEL') ?: 'qwen3:8b';
    $out   = fn(string $problem, string $message) => ['ready' => false, 'problem' => $problem, 'message' => $message, 'model' => $model];
    if (!ai_enabled()) {
        return $out('off', 'The assistant is turned off (AI_CHAT=off in .env).');
    }
    $base = rtrim(getenv('OLLAMA_URL') ?: 'http://127.0.0.1:11434', '/');
    $tags = @file_get_contents($base . '/api/tags', false, stream_context_create(['http' => ['timeout' => 2, 'ignore_errors' => true]]));
    $list = $tags === false ? null : json_decode($tags, true);
    if (!is_array($list)) {
        return $out('ollama', 'Ollama is not running at ' . $base . '. Open Ollama from the Start menu (it stays in the tray), then press Check again.');
    }
    $names = array_column($list['models'] ?? [], 'name');
    if (!in_array($model, $names, true) && !in_array($model . ':latest', $names, true)) {
        return $out('model', 'The model ' . $model . ' is not installed. In a terminal run: ollama pull ' . $model);
    }
    if (!$warm) {
        return ['ready' => true, 'problem' => '', 'message' => '', 'model' => $model];
    }
    if (!igdb_service_start()) {
        return $out('service', 'The node service could not be started: ' . ($GLOBALS['igdbStartError'] ?? 'see node-server/service.log'));
    }
    [$code, $reply] = ai_node_post('/ai/status', ['warm' => true], 5);
    if (($reply['service'] ?? '') !== 'ai' && ai_old_service($code, $reply) && igdb_service_restart()) {
        [$code, $reply] = ai_node_post('/ai/status', ['warm' => true], 5);
    }
    if (($reply['service'] ?? '') !== 'ai') {
        return $out('service', 'The node service is running old code. Run taskkill /F /IM node.exe in a terminal, then press Check again.');
    }
    return ['ready' => true, 'problem' => '', 'message' => '', 'model' => $model,
            'loaded' => !empty($reply['loaded']), 'loading' => !empty($reply['loading'])];
}

// one question from start to end: limit, chat, model, saving; the reply for the page
function ai_ask(PDO $pdo, string $role, string $question, ?int $chatId, ?int $customerId, ?int $adminId, bool $signedIn): array
{
    $question = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $question));
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if ($question === '') {
        return ['ok' => false, 'status' => 422, 'error' => 'Please type a question.'];
    }
    if (mb_strlen($question) > ($role === 'admin' ? 1000 : 500)) {
        return ['ok' => false, 'status' => 422, 'error' => 'Please keep the question under ' . ($role === 'admin' ? 1000 : 500) . ' characters.'];
    }
    if ($limit = ai_rate_limited($pdo, $role, $customerId, $adminId, $ip)) {
        return ['ok' => false, 'status' => 429, 'error' => $limit];
    }
    $chatId  = ai_chat_open($pdo, $role, $chatId, $customerId, $adminId, $ip, $question);
    $history = ai_history($pdo, $chatId);
    ai_save_message($pdo, $chatId, 'user', $question);
    release_session();   // the model can take a while, other pages shouldn't wait for the session

    // the ticket says who asks; only the signed-in account's id goes in it, so my_orders can't show a guest's or anyone else's orders
    $reply = ai_node_ask(['role' => $role, 'question' => $question, 'history' => $history, 'signed_in' => $signedIn,
                          'ticket' => ai_ticket_make($role, $signedIn ? $customerId : null)]);
    if (!$reply['ok']) {
        ai_save_message($pdo, $chatId, 'assistant', 'Error: ' . $reply['error'], [], false);
        return ['ok' => false, 'status' => 503, 'chat_id' => $chatId,
                'error' => $role === 'admin' ? $reply['error'] : 'The assistant is not available right now. Please try again later.'];
    }
    $answer = (string) $reply['answer'];
    $tools  = array_values(array_filter((array) ($reply['tools'] ?? []), 'is_string'));
    ai_save_message($pdo, $chatId, 'assistant', $answer, $tools, !empty($reply['blocked']), isset($reply['ms']) ? (int) $reply['ms'] : null);
    return ['ok' => true, 'chat_id' => $chatId, 'answer' => $answer, 'refused' => !empty($reply['blocked']),
            'draft' => $role === 'admin' ? ai_checked_draft($pdo, $reply['draft'] ?? null) : null];
}

// --- the admin's view of the saved chats ---

// the email draft from the model, checked again here: the customer must exist and the address comes from the database
function ai_checked_draft(PDO $pdo, $draft): ?array
{
    if (!is_array($draft)) {
        return null;
    }
    $id = (int) ($draft['customer_id'] ?? 0);
    $name = '';
    if ($id > 0) {   // a customer: the name and address come from the database
        $stmt = $pdo->prepare('SELECT customer_id, name, email FROM customers WHERE customer_id = ?');
        $stmt->execute([$id]);
        $c = $stmt->fetch();
        if (!$c || !filter_var((string) $c['email'], FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $name = (string) $c['name'];
        $email = (string) $c['email'];
    } else {         // an address the admin typed
        $email = strtolower(trim((string) ($draft['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
    }
    return ['customer_id' => $id > 0 ? $id : null, 'name' => $name, 'email' => $email,
            'subject' => mb_substr(trim((string) ($draft['subject'] ?? '')), 0, 150),
            'message' => mb_substr(trim((string) ($draft['message'] ?? '')), 0, 4000)];
}

function ai_chat_list(PDO $pdo, string $filter): array
{
    $where = match ($filter) {
        'refused' => "WHERE c.role = 'customer' AND c.refused > 0",
        'admin'   => "WHERE c.role = 'admin'",
        default   => "WHERE c.role = 'customer'",
    };
    $rows = $pdo->query("SELECT c.chat_id, c.role, c.title, c.messages, c.refused, c.started_at, c.last_at, c.customer_id,
                                cu.name, cu.password_hash IS NOT NULL AS has_account
                         FROM ai_chats c LEFT JOIN customers cu ON cu.customer_id = c.customer_id
                         $where ORDER BY c.last_at DESC LIMIT 200")->fetchAll();
    return array_map(fn($c) => [
        'id' => (int) $c['chat_id'], 'role' => $c['role'], 'title' => (string) $c['title'], 'messages' => (int) $c['messages'],
        'refused' => (int) $c['refused'], 'last' => date('M j, g:i A', strtotime($c['last_at'])),
        'who' => $c['role'] === 'admin' ? 'Admin' : ($c['has_account'] && $c['name'] ? (string) $c['name'] : 'Guest #' . (int) $c['customer_id']),
    ], $rows);
}

function ai_chat_messages(PDO $pdo, int $chatId): array
{
    $stmt = $pdo->prepare('SELECT sender, body, tools, blocked, duration_ms, created_at FROM ai_messages WHERE chat_id = ? ORDER BY message_id');
    $stmt->execute([$chatId]);
    return array_map(fn($m) => [
        'sender' => $m['sender'], 'body' => (string) $m['body'], 'tools' => (string) ($m['tools'] ?? ''), 'blocked' => (int) $m['blocked'] === 1,
        'seconds' => $m['duration_ms'] !== null ? round((int) $m['duration_ms'] / 1000, 1) : null, 'time' => date('g:i A', strtotime($m['created_at'])),
    ], $stmt->fetchAll());
}
