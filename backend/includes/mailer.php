<?php
// email: every email the store sends goes through send_email() here, and is written in the email_log table.
// MAIL_MODE in .env: log  = only saved in email_log 
//                    smtp = really sent with PHPMailer (installed by composer in backend/lib) through the MAIL_ server in .env
// Name : NASSER TURKI WAHBU 

require_once __DIR__ . '/functions.php';

// PHPMailer from Composer (composer require phpmailer/phpmailer, run in backend/lib)
const PHPMAILER_DIR = __DIR__ . '/../lib/vendor/phpmailer/phpmailer/src/';

// what each kind of email is called in the admin's email log
const MAIL_KINDS = [
    'reset_code'       => 'Password code',
    'password_changed' => 'Password changed',
    'order_placed'     => 'Order placed',
    'order_status'     => 'Order update',
    'admin_message'    => 'Message from the store',
    'contact'          => 'Contact Us message',
    'admin_code'       => 'Admin login code',
    'redeem_codes'     => 'Redeem codes',
    'partner_coupon'   => 'Partner gift (to their customer)',
    'partner_gift'     => 'Partner gift (to our customer)',
];

const EMAIL_IMAGES = [
    'gs-logo'  => 'frontend/icons/logos/email-logo.png',
    'gs-riyal' => 'frontend/icons/icon/riyal-email.png',
];

// one MAIL_ setting from .env, or $default when it is missing or empty
function mail_setting(string $key, string $default = ''): string
{
    $value = $_ENV[$key] ?? getenv($key);   // $_ENV first: load_env() fills it
    return ($value === false || trim((string) $value) === '') ? $default : trim((string) $value);
}

// 'smtp' only when .env says so, anything else (or nothing) is 'log'
function mail_mode(): string
{
    return strtolower(mail_setting('MAIL_MODE', 'log')) === 'smtp' ? 'smtp' : 'log';
}

// the store email on the contact page only when .env has none of them
function contact_inbox(): string
{
    foreach (['CONTACT_TO', 'MAIL_FROM', 'MAIL_USER'] as $key) {
        if (filter_var(mail_setting($key), FILTER_VALIDATE_EMAIL)) {
            return mail_setting($key);
        }
    }
    return STORE_INFO['email'];
}

// sends one email and writes it in email_log.
function send_email(PDO $pdo, string $to, string $subject, string $html, string $kind, ?int $customerId = null, array $options = []): array
{
    $to      = trim($to);
    $subject = mb_substr(trim($subject), 0, 150);
    $error   = '';

    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $status = 'failed';
        $error  = 'Not a valid email address.';
    } elseif (mail_mode() === 'log') {
        $status = 'logged';
    } else {
        try {
            smtp_send($to, $subject, $html, $options['reply_to'] ?? [STORE_INFO['email'], 'GamingStore'], $options['attachments'] ?? []);
            $status = 'sent';
        } catch (Throwable $e) {
            $status = 'failed';
            $error  = $e->getMessage();
            error_log('send_email to ' . $to . ' failed: ' . $error);
        }
    }

    // the log keeps the email as it was, but a password code that really left is hidden
    $logged = $html;
    if (($status === 'sent' || !empty($options['always_mask'])) && !empty($options['secret'])) {
        $logged = str_replace(array_map('strval', (array) $options['secret']), '••••••', $logged);
    }
    try {
        $pdo->prepare('INSERT INTO email_log (customer_id, to_email, subject, body_html, kind, status, error)
                       VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$customerId, mb_substr($to, 0, 100), $subject, $logged, $kind, $status,
                       $error !== '' ? mb_substr($error, 0, 255) : null]);
    } catch (PDOException $e) {
        error_log('send_email: could not write email_log: ' . $e->getMessage());
    }

    return ['ok' => $status !== 'failed', 'status' => $status, 'error' => $error];
}

// hands one email to the mail server in .env with PHPMailer
function smtp_send(string $to, string $subject, string $html, array $replyTo, array $attachments = []): void
{
    if (!is_file(PHPMAILER_DIR . 'PHPMailer.php') || !is_file(PHPMAILER_DIR . 'SMTP.php') || !is_file(PHPMAILER_DIR . 'Exception.php')) {
        throw new RuntimeException('PHPMailer is not installed: run composer require phpmailer/phpmailer in backend/lib.');
    }
    require_once PHPMAILER_DIR . 'Exception.php';
    require_once PHPMAILER_DIR . 'PHPMailer.php';
    require_once PHPMAILER_DIR . 'SMTP.php';

    $port = (int) mail_setting('MAIL_PORT', '587');
    // tls on port 587 (Gmail), ssl on 465
    $encryption = strtolower(mail_setting('MAIL_ENCRYPTION', $port === 465 ? 'ssl' : 'tls'));
    $user = mail_setting('MAIL_USER');

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);   
    try {
        $mail->isSMTP();
        $mail->Host     = mail_setting('MAIL_HOST', 'localhost');
        $mail->Port     = $port;
        $mail->Timeout  = 15;
        $mail->CharSet  = 'UTF-8';                       
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = mail_setting('MAIL_PASS');
        if ($encryption === 'ssl') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        }

        $mail->setFrom(mail_setting('MAIL_FROM', $user !== '' ? $user : 'no-reply@gamingstore.test'),
                       mail_setting('MAIL_FROM_NAME', 'GamingStore'));
        $mail->addAddress($to);
        if (!empty($replyTo[0]) && filter_var($replyTo[0], FILTER_VALIDATE_EMAIL)) {
            $mail->addReplyTo($replyTo[0], (string) ($replyTo[1] ?? ''));
        }
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = email_embed_images($mail, $html);
        $mail->AltBody = email_text($html);              
        foreach ($attachments as [$data, $name, $type]) {
            $mail->addStringAttachment($data, $name, 'base64', $type);
        }
        $mail->send();
    } catch (\PHPMailer\PHPMailer\Exception $e) {
        // ErrorInfo says what the server answered
        throw new RuntimeException($mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage());
    }
}

// the plain text copy of an email
function email_image_url(string $cid): string
{
    return '/GamingStore/' . EMAIL_IMAGES[$cid];
}

function email_embed_images(object $mail, string $html): string
{
    foreach (EMAIL_IMAGES as $cid => $file) {
        $src = 'src="' . email_image_url($cid) . '"';
        if (str_contains($html, $src) && is_file(dirname(__DIR__, 2) . '/' . $file)) {
            $html = str_replace($src, 'src="cid:' . $cid . '"', $html);
            $mail->addEmbeddedImage(dirname(__DIR__, 2) . '/' . $file, $cid, basename($file), 'base64', 'image/png');
        }
    }
    return $html;
}

function email_price(float $amount): string
{
    return '<img src="' . email_image_url('gs-riyal') . '" width="12" height="12" alt="SAR" style="display:inline-block;width:12px;height:12px;border:0;vertical-align:-1px;"> '
         . e(number_format($amount, 2, '.', ','));
}

function email_text(string $html): string
{
    $html = preg_replace('#<img[^>]*\salt="([^"]*)"[^>]*>#i', '$1', $html);
    $text = preg_replace(['#<br\s*/?>#i', '#</(p|div|h1|h2|tr|li|table)>#i', '#</t[dh]>#i'], ["\n", "\n", "  "], $html);
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace("/[ \t]+\n/", "\n", $text);
    return trim(preg_replace("/\n{3,}/", "\n\n", $text));
}

// Email templates
// emails use inline styles and tables

// the frame every email shares: store name on top, the text, the store's address at the bottom
function email_page(string $heading, string $inner): string
{
    $footer = e(STORE_INFO['address']) . '<br>' . e(STORE_INFO['phone']) . ' · ' . e(STORE_INFO['email']);
    return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>'
         . '<body style="margin:0;padding:0;background:#eef2f7;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">'
         . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7;padding:24px 12px;"><tr><td align="center">'
         . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:10px;overflow:hidden;">'
         . '<tr><td style="background:#0b182d;padding:18px 24px;font-size:20px;font-weight:bold;color:#3fc5ff;">'
         . '<img src="' . email_image_url('gs-logo') . '" width="150" height="33" alt="GamingStore" style="display:block;width:150px;height:auto;border:0;"></td></tr>'
         . '<tr><td style="padding:26px 24px 8px;"><h1 style="margin:0 0 14px;font-size:20px;color:#0b182d;">' . e($heading) . '</h1>'
         . $inner . '</td></tr>'
         . '<tr><td style="padding:18px 24px 22px;font-size:12px;line-height:1.5;color:#6b7280;border-top:1px solid #e5e7eb;">' . $footer . '</td></tr>'
         . '</table></td></tr></table></body></html>';
}

function email_p(string $html): string
{
    return '<p style="margin:0 0 14px;font-size:15px;line-height:1.55;">' . $html . '</p>';
}

function email_hello(string $name): string
{
    $name = trim($name);
    return email_p('Hi' . ($name !== '' ? ' ' . e($name) : '') . ',');
}

// [subject, html] of the "Forgot password" code
function email_reset_code(string $name, string $code, int $minutes): array
{
    $inner = email_hello($name)
           . email_p('Use this code to choose a new password for your GamingStore account:')
           . '<p style="margin:0 0 14px;padding:14px 0;text-align:center;font-size:30px;font-weight:bold;letter-spacing:8px;color:#0b182d;background:#eef6ff;border-radius:8px;">'
           . e($code) . '</p>'
           . email_p('It works for ' . $minutes . ' minutes and only once.')
           . email_p('Didn’t ask for this? You can ignore this email, your password stays the same.');
    return ['Your GamingStore password code', email_page('Your password code', $inner)];
}

function email_admin_code(string $code, int $minutes, string $purpose = 'login'): array
{
    $first = [
        'setup' => 'Use this code to finish setting up the GamingStore admin account with this email:',
        'email' => 'Use this code to confirm this as your new GamingStore admin email:',
    ][$purpose] ?? 'Use this code to finish logging in to the GamingStore admin panel:';
    $inner = email_p($first)
           . '<p style="margin:0 0 14px;padding:14px 0;text-align:center;font-size:30px;font-weight:bold;letter-spacing:8px;color:#0b182d;background:#eef6ff;border-radius:8px;">'
           . e($code) . '</p>'
           . email_p('It works for ' . $minutes . ' minutes and only once.')
           . email_p($purpose === 'login' ? 'Didn’t try to log in? Someone knows your admin password, change it right away.'
                                          : 'Didn’t ask for this? You can ignore this email.');
    $titles = ['setup' => 'Admin setup code', 'email' => 'Confirm your admin email'];
    return ['Your GamingStore ' . strtolower($titles[$purpose] ?? 'Admin login code'), email_page($titles[$purpose] ?? 'Admin login code', $inner)];
}

function email_password_changed(string $name): array
{
    $inner = email_hello($name)
           . email_p('The password of your GamingStore account was just changed.')
           . email_p('If this wasn’t you, use “Forgot password?” in the sign in window to choose a new one, and contact us at '
                     . e(STORE_INFO['email']) . '.');
    return ['Your GamingStore password was changed', email_page('Password changed', $inner)];
}

// the items table of an order rows from order_load()
function email_order_items(array $order): string
{
    $rows = '';
    foreach ($order['items'] as $it) {
        $rows .= '<tr><td style="padding:8px 0;border-bottom:1px solid #e5e7eb;font-size:14px;">' . e($it['name'])
               . '<br><span style="color:#6b7280;font-size:12.5px;">' . e($it['platform']) . ' · ' . e($it['condition_type'])
               . ' · × ' . (int) $it['quantity'] . '</span></td>'
               . '<td align="right" style="padding:8px 0;border-bottom:1px solid #e5e7eb;font-size:14px;white-space:nowrap;">'
               . email_price($it['quantity'] * $it['price_at_purchase']) . '</td></tr>';
    }
    // a partner gift code: the discount line before the total
    $discount = (float) ($order['discount_amount'] ?? 0);
    if ($discount > 0) {
        $rows .= '<tr><td style="padding:8px 0;font-size:14px;color:#047857;">Discount ' . e((string) ($order['discount_code'] ?? ''))
               . ' (' . (int) ($order['discount_percent'] ?? 0) . '%)</td><td align="right" style="padding:8px 0;font-size:14px;color:#047857;white-space:nowrap;">−'
               . email_price($discount) . '</td></tr>';
    }
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 14px;">' . $rows
         . '<tr><td style="padding:10px 0;font-weight:bold;">Total</td><td align="right" style="padding:10px 0;font-weight:bold;white-space:nowrap;">'
         . email_price((float) $order['total']) . '</td></tr></table>';
}

function email_order_placed(array $order, string $name): array
{
    $ref   = order_ref($order['order_id']);
    $inner = email_hello($name)
           . email_p('Thank you for your order! We got it and are getting it ready.')
           . email_p('<strong>Order ' . e($ref) . '</strong> · ' . e(date('j M Y', strtotime($order['order_date']))))
           . email_order_items($order)
           . email_p('Shipping to national address <strong>' . e($order['shipping_address']) . '</strong>.')
           . email_p('We’ll email you again when it ships.');
    return ['GamingStore order ' . $ref . ' confirmed', email_page('Order confirmed', $inner)];
}

function email_redeem_codes(array $order, string $name): array
{
    $ref  = order_ref($order['order_id']);
    $rows = '';
    foreach ($order['items'] as $it) {
        foreach ($it['codes'] ?? [] as $code) {
            $rows .= '<tr><td style="padding:10px 0;border-bottom:1px solid #e5e7eb;font-size:14px;">' . e($it['name'])
                   . '<br><span style="color:#6b7280;font-size:12.5px;">' . e($it['platform']) . '</span></td>'
                   . '<td align="right" style="padding:10px 0;border-bottom:1px solid #e5e7eb;">'
                   . '<span style="display:inline-block;padding:6px 10px;font-family:Consolas,Menlo,monospace;font-size:15px;font-weight:bold;'
                   . 'letter-spacing:1px;color:#0b182d;background:#eef6ff;border-radius:6px;">' . e($code) . '</span></td></tr>';
        }
    }
    $inner = email_hello($name)
           . email_p('Here are the redeem codes for the digital games in order <strong>' . e($ref) . '</strong>:')
           . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 14px;">' . $rows . '</table>'
           . email_p('Redeem each code in the store of its platform (PlayStation Store, Microsoft Store, Nintendo eShop or the PC launcher).')
           . email_p('Keep this email safe and don’t share the codes, each one works only once.');
    return ['Your GamingStore redeem codes for order ' . $ref, email_page('Your redeem codes', $inner)];
}

function email_order_status(array $order, string $status, string $name): array
{
    $ref  = order_ref($order['order_id']);
    $text = [
        'Shipped'   => ['Your order is on its way', 'Good news: order ' . $ref . ' has shipped and is on its way to you.'],
        'Delivered' => ['Your order was delivered', 'Order ' . $ref . ' was delivered. Enjoy your games!'],
        'Cancelled' => ['Your order was cancelled', 'Order ' . $ref . ' was cancelled. If you didn’t expect this, please contact us.'],
    ][$status] ?? ['Your order was updated', 'Order ' . $ref . ' is now ' . $status . '.'];
    $inner = email_hello($name) . email_p(e($text[1])) . email_order_items($order)
           . email_p('Questions? Just reply to this email.');
    return ['GamingStore order ' . $ref . ': ' . $status, email_page($text[0], $inner)];
}

// a message the admin wrote in Manage Customers 
function email_admin_message(string $name, string $subject, string $message): array
{
    $inner = email_hello($name) . email_p(nl2br(e($message), false))
           . email_p('- GamingStore team<br><span style="color:#6b7280;font-size:13px;">You can reply to this email.</span>');
    return [$subject, email_page($subject, $inner)];
}

// a Contact Us message, sent to the store's own inbox reply goes to the visitor
function email_contact(string $name, string $email, string $topic, string $orderRef, string $message): array
{
    $row = fn($label, $value) => '<tr><td style="padding:4px 12px 4px 0;font-size:13px;color:#6b7280;white-space:nowrap;vertical-align:top;">'
                               . $label . '</td><td style="padding:4px 0;font-size:14px;">' . $value . '</td></tr>';
    $inner = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 14px;">'
           . $row('From', e($name)) . $row('Email', e($email)) . $row('Topic', e($topic))
           . ($orderRef !== '' ? $row('Order', e($orderRef)) : '')
           . '</table>'
           . '<div style="margin:0 0 14px;padding:14px;font-size:15px;line-height:1.55;background:#f6f8fb;border-radius:8px;">'
           . nl2br(e($message), false) . '</div>'
           . email_p('<span style="color:#6b7280;font-size:13px;">Sent from the Contact Us page. Reply to this email to answer ' . e($name) . '.</span>');
    return ['Contact Us: ' . $topic . ' - ' . $name, email_page('New message from the website', $inner)];
}
