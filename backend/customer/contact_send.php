<?php
// Contact Us: the visitor's message is emailed to the store's own inbox from .env 
// Author: <FAHAD ALGHAMDI> 

require_once __DIR__ . '/../includes/customer_identity.php';
require_once __DIR__ . '/../includes/mailer.php';

const CONTACT_TRIES     = 3;    // messages from one email in one browser in 15 minutes
const CONTACT_TRIES_ALL = 5;    // messages from one browser in 15 minutes
const CONTACT_MINUTES   = 15;

// json for contact.js, the page again without js
function contact_reply(array $data, int $status = 200): void
{
    reply($data, $status, '/GamingStore/frontend/customer/contact.php?contact=' . (!empty($data['ok']) ? 'sent' : 'error') . '#contactForm');
}

require_method('POST');

$name    = trim((string) ($_POST['name'] ?? ''));
$email   = strtolower(trim((string) ($_POST['email'] ?? '')));
$topic   = (string) ($_POST['topic'] ?? '');
$order   = strtoupper(trim((string) ($_POST['order'] ?? '')));
$message = trim(str_replace("\r\n", "\n", (string) ($_POST['message'] ?? '')));

// a box people can't see: only a bot fills it in, it gets the normal reply and nothing is sent
if (trim((string) ($_POST['website'] ?? '')) !== '') {
    contact_reply(['ok' => true, 'message' => 'Thanks, your message was sent.']);
}

$errors = [];
if ($name === '') {
    $errors['name'] = 'Please enter your name.';
} elseif (mb_strlen($name) > 50) {
    $errors['name'] = 'Name must be 50 characters or fewer.';
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
    $errors['email'] = 'Please enter a valid email address.';
}
if (!in_array($topic, CONTACT_TOPICS, true)) {
    $errors['topic'] = 'Please choose a topic.';
}
// an order number is optional: ORD-00012, ORD12 or 12
$orderRef = '';
if ($order !== '') {
    if (preg_match('/^(ORD-?)?0*(\d{1,8})$/', $order, $m) && (int) $m[2] > 0) {
        $orderRef = order_ref((int) $m[2]);
    } else {
        $errors['order'] = 'Order numbers look like ORD-00012.';
    }
}
if (mb_strlen($message) < 10) {
    $errors['message'] = 'Please write a little more (at least 10 characters).';
} elseif (mb_strlen($message) > 2000) {
    $errors['message'] = 'Please keep the message under 2000 characters.';
}
if ($errors) {
    contact_reply(['error' => reset($errors), 'field' => array_key_first($errors), 'fields' => $errors], 422);
}

// a few messages per visitor, so the form can't be used to flood the store's inbox
$wait = attempts_wait_minutes('contact', $email, CONTACT_TRIES, CONTACT_TRIES_ALL, CONTACT_MINUTES);
if ($wait > 0) {
    contact_reply(['error' => 'You sent a few messages already. Please wait ' . $wait . ' minute' . ($wait === 1 ? '' : 's')
                            . ' before sending another.'], 429);
}
attempt_record('contact', $email);

[$subject, $html] = email_contact($name, $email, $topic, $orderRef, $message);
$sent = send_email($pdo, contact_inbox(), $subject, $html, 'contact', $customer_id,
                   ['reply_to' => [$email, $name]]);

// the message is in email_log either way, so the admin sees it even when the email itself failed
contact_reply(['ok' => true, 'message' => $sent['ok']
    ? 'Thanks ' . $name . ', your message was sent. We’ll reply to ' . $email . '.'
    : 'Thanks ' . $name . ', your message was saved. Our email had a problem, but we’ll still see it and reply to ' . $email . '.']);
