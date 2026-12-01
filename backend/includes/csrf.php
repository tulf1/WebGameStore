<?php
// csrf: a secret code made once per session, every POST must send it back
// Author: <FAHAD ALGHAMDI> 

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// the hidden field for forms that also post without js
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

// stops a POST without this session's code, other websites can't read the code so their fake requests end here
function check_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }
    $sent = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf'] ?? '');
    if ($sent !== '' && hash_equals(csrf_token(), $sent)) {
        return;
    }
    $message = 'Your session has ended. Please reload the page and try again.';
    if (is_fetch_request()) {
        json_out(['error' => $message, 'message' => $message, 'csrf' => true], 403);
    }
    http_response_code(403);
    exit($message);
}

// Author: <FAHAD ALGHAMDI> 