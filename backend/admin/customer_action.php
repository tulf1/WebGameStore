<?php
// Manage Customers: everything the page asks for or changes fetch only, json replies
// GET  ?action=details&id=  one customer: details, orders, emails
// GET  ?action=email&id=    one email from email_log, with its body
// POST action=update | block | unblock | send_email | send_code | resend
// Author: Rakan Tawfiq 

require_once __DIR__ . '/../includes/admin_page.php';    // admin login + csrf check
require_once __DIR__ . '/../includes/password_reset.php'; // the mailer too
require_once __DIR__ . '/../includes/ai_chat.php';       // the node call for "Write with AI"

// one email_log row for the page the body only when $withBody
function email_row(array $r, bool $withBody = false): array
{
    $row = [
        'email_id' => (int) $r['email_id'],
        'to'       => $r['to_email'],
        'name'     => isset($r['customer_name']) ? buyer_name($r['customer_name'], (int) $r['customer_id']) : '',
        'customer' => $r['customer_id'] !== null ? (int) $r['customer_id'] : null,
        'subject'  => $r['subject'],
        'kind'     => $r['kind'],
        'type'     => MAIL_KINDS[$r['kind']] ?? $r['kind'],
        'status'   => $r['status'],
        'error'    => (string) $r['error'],
        'date'     => date('M j, Y g:i A', strtotime($r['created_at'])),
        'resend'   => $r['kind'] !== 'reset_code',   // an old password code is hidden or no longer works
    ];
    if ($withBody) {
        $row['html'] = $r['body_html'];
    }
    return $row;
}

// the customer row, or a 404 reply
function customer_or_404(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT customer_id, name, email, phone, address, is_active, created_at,
                                  (password_hash IS NOT NULL) AS is_account
                           FROM customers WHERE customer_id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        json_out(['error' => 'This customer doesn’t exist any more.'], 404);
    }
    return $row;
}

// the customer for the page
function customer_row(array $c): array
{
    return [
        'customer_id' => (int) $c['customer_id'],
        'name'        => buyer_name($c['name'], (int) $c['customer_id']),
        'raw_name'    => (string) $c['name'],
        'email'       => (string) $c['email'],
        'phone'       => (string) $c['phone'],
        'address'     => (string) $c['address'],
        'is_account'  => (int) $c['is_account'] === 1,
        'is_active'   => (int) $c['is_active'] === 1,
        'since'       => date('M j, Y', strtotime($c['created_at'])),
    ];
}

$action = (string) ($_SERVER['REQUEST_METHOD'] === 'GET' ? ($_GET['action'] ?? '') : ($_POST['action'] ?? ''));
$id     = (int) ($_SERVER['REQUEST_METHOD'] === 'GET' ? ($_GET['id'] ?? 0) : ($_POST['id'] ?? 0));

// reading
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($action === 'details') {
        $c = customer_or_404($pdo, $id);

        $stmt = $pdo->prepare('SELECT order_id, order_date, total, status FROM orders WHERE customer_id = ? ORDER BY order_date DESC, order_id DESC');
        $stmt->execute([$id]);
        $orders = array_map(fn($o) => [
            'order_id' => (int) $o['order_id'],
            'ref'      => order_ref($o['order_id']),
            'date'     => date('M j, Y', strtotime($o['order_date'])),
            'total'    => (float) $o['total'],
            'status'   => $o['status'],
        ], $stmt->fetchAll());

        $stmt = $pdo->prepare('SELECT email_id, customer_id, to_email, subject, kind, status, error, created_at
                               FROM email_log WHERE customer_id = ? ORDER BY email_id DESC LIMIT 30');
        $stmt->execute([$id]);
        $emails = array_map('email_row', $stmt->fetchAll());

        $stmt = $pdo->prepare('SELECT (SELECT COUNT(*) FROM wishlist WHERE customer_id = ?) AS wishlist,
                                      (SELECT COALESCE(SUM(quantity), 0) FROM cart WHERE customer_id = ?) AS cart');
        $stmt->execute([$id, $id]);
        $counts = $stmt->fetch();

        json_out(['ok' => true, 'customer' => customer_row($c), 'orders' => $orders, 'emails' => $emails,
                  'wishlist' => (int) $counts['wishlist'], 'cart' => (int) $counts['cart']]);
    }

    if ($action === 'email') {
        $stmt = $pdo->prepare('SELECT e.*, c.name AS customer_name FROM email_log e
                               LEFT JOIN customers c ON c.customer_id = e.customer_id WHERE e.email_id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            json_out(['error' => 'This email isn’t in the log.'], 404);
        }
        json_out(['ok' => true, 'email' => email_row($row, true)]);
    }

    json_out(['error' => 'Unknown action'], 400);
}

require_method('POST');

switch ($action) {

    // name, email, phone, national address
    case 'update':
        $c       = customer_or_404($pdo, $id);
        $name    = trim((string) ($_POST['name'] ?? ''));
        $email   = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phone   = preg_replace('/[\s-]+/', '', (string) ($_POST['phone'] ?? ''));
        $address = normalize_short_address((string) ($_POST['address'] ?? ''));

        $errors = customer_field_errors(['name' => $name, 'email' => $email, 'phone' => $phone, 'address' => $address], false);
        if ($errors) {
            json_out(['error' => reset($errors), 'field' => array_key_first($errors), 'fields' => $errors], 422);
        }
        if (email_taken($pdo, $email, $id)) {
            json_out(['error' => 'Another account already uses this email.', 'field' => 'email'], 409);
        }
        $pdo->prepare('UPDATE customers SET name = ?, email = ?, phone = ?, address = ? WHERE customer_id = ?')
            ->execute([$name, $email, $phone === '' ? null : valid_ksa_phone($phone), $address === '' ? null : $address, $id]);

        json_out(['ok' => true, 'customer' => customer_row(customer_or_404($pdo, $id))]);
        break;

    // a blocked account can't sign in and is signed out on its next page 
    case 'block':
    case 'unblock':
        $c = customer_or_404($pdo, $id);
        if ((int) $c['is_account'] !== 1) {
            json_out(['error' => 'Only accounts can be blocked (a guest has no sign in).'], 422);
        }
        if ($action === 'block') {
            // an open password code stops working too
            $pdo->prepare('UPDATE customers SET is_active = 0, reset_code_hash = NULL, reset_expires = NULL, reset_tries = 0 WHERE customer_id = ?')
                ->execute([$id]);
        } else {
            $pdo->prepare('UPDATE customers SET is_active = 1 WHERE customer_id = ?')->execute([$id]);
        }
        json_out(['ok' => true, 'customer' => customer_row(customer_or_404($pdo, $id))]);
        break;

    // the admin's short instruction -> a subject and message the admin edits before Send (the AI, or the admin's own words if it can't)
    case 'compose_email':
        $c           = customer_or_404($pdo, $id);
        $instruction = trim((string) ($_POST['instruction'] ?? ''));
        if (mb_strlen($instruction) < 3 || mb_strlen($instruction) > 500) {
            json_out(['error' => 'Write what the email should say (3 to 500 characters).', 'field' => 'instruction'], 422);
        }
        $subject = 'Message from GamingStore';
        $message = $instruction;
        $source  = 'your words';
        [$reply, $why] = ai_node_call('/ai/compose', ['name' => (string) $c['name'], 'instruction' => $instruction], 120);
        if (is_array($reply) && !empty($reply['ok'])) {
            $subject = (string) $reply['subject'];
            $message = (string) $reply['message'];
            $source  = 'AI';
        } elseif (is_array($reply) && !empty($reply['error'])) {
            $why = (string) $reply['error'];
        }
        json_out(['ok' => true, 'subject' => $subject, 'message' => $message, 'source' => $source,
                  'note' => $source === 'AI' ? 'Written by the AI. Check it before you send.'
                          : 'The AI could not write it (' . rtrim($why ?: 'no answer', '.') . '), so your words are used. Edit them before you send.']);
        break;

    // a message the admin writes, from the store to a customer or to an address
    case 'send_email':
        // to a customer (id), or to any address the admin typed (email, no customer)
        $c       = $id > 0 ? customer_or_404($pdo, $id) : null;
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $message = trim(str_replace("\r\n", "\n", (string) ($_POST['message'] ?? '')));
        $to      = $c ? strtolower(trim((string) $c['email'])) : strtolower(trim((string) ($_POST['email'] ?? '')));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            json_out(['error' => $c ? 'This customer has no email address.' : 'Enter a valid email address.', 'field' => 'email'], 422);
        }
        if ($subject === '' || mb_strlen($subject) > 150) {
            json_out(['error' => 'Write a subject of up to 150 characters.', 'field' => 'subject'], 422);
        }
        if ($message === '' || mb_strlen($message) > 4000) {
            json_out(['error' => 'Write a message of up to 4000 characters.', 'field' => 'message'], 422);
        }
        [$subj, $html] = email_admin_message($c ? (string) $c['name'] : '', $subject, $message);
        $sent = send_email($pdo, $to, $subj, $html, 'admin_message', $c ? $id : null);
        json_out(['ok' => $sent['ok'], 'status' => $sent['status'],
                  'error' => $sent['ok'] ? '' : 'The email failed: ' . $sent['error'],
                  'message' => 'Email sent to ' . $to . '.'],
                 $sent['ok'] ? 200 : 502);
        break;

    // the same 6-digit code "Forgot password" sends, the customer types it in the sign in window
    case 'send_code':
        $c = customer_or_404($pdo, $id);
        if ((int) $c['is_account'] !== 1) {
            json_out(['error' => 'Only accounts have a password.'], 422);
        }
        if ((int) $c['is_active'] !== 1) {
            json_out(['error' => 'Unblock the account first.'], 422);
        }
        $sent = reset_code_send($pdo, $c);
        json_out(['ok' => $sent['ok'], 'status' => $sent['status'],
                  'error' => $sent['ok'] ? '' : 'The code wasn’t sent: ' . $sent['error'],
                  'message' => 'Code sent to ' . $c['email'] . '. It works for ' . RESET_CODE_MINUTES . ' minutes.'],
                 $sent['ok'] ? 200 : 502);
        break;

    // one email from the log, again 
    case 'resend':
        $stmt = $pdo->prepare('SELECT * FROM email_log WHERE email_id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            json_out(['error' => 'This email isn’t in the log.'], 404);
        }
        if ($row['kind'] === 'reset_code') {
            json_out(['error' => 'Password codes can’t be sent again. Use “Send password code” for a new one.'], 422);
        }
        $options = [];
        if ($row['kind'] === 'contact' && preg_match('/>Email<\/td><td[^>]*>([^<]+)</', $row['body_html'], $m)) {
            $options['reply_to'] = [html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'), ''];   // answers still go to the visitor
        }
        if ($row['kind'] === 'order_status' && mail_mode() !== 'log' && preg_match('/ORD-(\d+)/', $row['subject'], $m)) {
            require_once __DIR__ . '/../includes/receipt_pdf.php';
            $options['attachments'] = receipt_pdf_for($pdo, (int) $m[1]);
        }
        $sent = send_email($pdo, $row['to_email'], $row['subject'], $row['body_html'], $row['kind'],
                           $row['customer_id'] !== null ? (int) $row['customer_id'] : null, $options);
        json_out(['ok' => $sent['ok'], 'status' => $sent['status'],
                  'error' => $sent['ok'] ? '' : 'The email failed again: ' . $sent['error'],
                  'message' => 'Email sent to ' . $row['to_email'] . '.'],
                 $sent['ok'] ? 200 : 502);
        break;

    default:
        json_out(['error' => 'Unknown action'], 400);
}
