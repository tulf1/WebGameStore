<?php
// php side of the partner API: the signed header, starting node and calling it
// Name : NASSER TURKI WAHBU

if (!function_exists('load_env')) {
    require_once __DIR__ . '/functions.php';
}
load_env(__DIR__ . '/../../.env');

const API_SIGN_MAX_AGE = 60;   // seconds, the same as node-server/partner-api/sign.js

// API_SERVICE_SECRET from .env
function api_service_secret(): string
{
    return (string) (getenv('API_SERVICE_SECRET') ?: '');
}

// the partner API port
function api_service_port(): int
{
    return (int) (getenv('API_SERVICE_PORT') ?: 3001);
}

// HMAC of "purpose|time|body hash", the same as node-server/partner-api/sign.js
function api_signature(string $purpose, int $time, string $body): string
{
    return hash_hmac('sha256', $purpose . '|' . $time . '|' . hash('sha256', $body), api_service_secret());
}

// the X-GS-Signature header value for a body
function api_sign(string $purpose, string $body): string
{
    $time = time();
    return $time . '.' . api_signature($purpose, $time, $body);
}

// true when the header was made with our secret for this body in the last minute
function api_verify(string $purpose, string $header, string $body): bool
{
    if (strlen(api_service_secret()) < 32 || !preg_match('/^(\d{9,12})\.([a-f0-9]{64})$/', $header, $m)) {
        return false;
    }
    if (abs(time() - (int) $m[1]) > API_SIGN_MAX_AGE) {
        return false;
    }
    return hash_equals(api_signature($purpose, (int) $m[1], $body), $m[2]);
}

// true when the partner API port answers
function api_service_up(): bool
{
    return igdb_service_up(api_service_port());
}

// starts the node server when the partner API is down; $wait = false doesn't wait for it
function api_service_start(bool $wait = true): bool
{
    if (api_service_up()) {
        return true;
    }
    igdb_service_start($wait);
    return api_service_up();
}

// signed JSON POST to the partner API
function api_service_post(string $path, array $data, float $timeout = 2.0): array
{
    $body = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $context = stream_context_create(['http' => [
        'method'        => 'POST',
        'header'        => "Content-Type: application/json\r\nAccept: application/json\r\nX-GS-Signature: " . api_sign('to-node', $body) . "\r\n",
        'content'       => $body,
        'timeout'       => $timeout,
        'ignore_errors' => true,
    ]]);
    $answer = @file_get_contents('http://127.0.0.1:' . api_service_port() . $path, false, $context);
    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int) $m[1];
        }
    }
    $reply = $answer === false ? null : json_decode($answer, true);
    $ok    = $status >= 200 && $status < 300;
    return ['ok' => $ok, 'status' => $status, 'data' => is_array($reply) ? $reply : null,
            'error' => $ok ? '' : ($answer === false ? 'The API service did not answer.' : (string) ($reply['error'] ?? 'HTTP ' . $status))];
}
