<?php
// Author: <FAHAD ALGHAMDI> 

// contact us shop address, phone, email, opening hours and a google map 

require_once __DIR__ . '/../../backend/includes/customer_identity.php';   

$shop = STORE_INFO;   // in functions.php, the printed receipt uses it too
// google map iau a11
$mapUrl = 'https://www.google.com/maps?q=26.3948879,50.1957014&z=17&output=embed';

$pageTitle  = 'Contact Us';
$pageType   = 'customer';
$activeNav  = 'contact';
$pageScript = 'contact';

// questions and answers: shown on the page and given to search engines and ai answers as schema.org data
$faq = store_faq();
$pageDescription = 'Contact GamingStore in Dammam: address, phone, email, opening hours, and answers about free delivery, digital codes, pre-orders and orders.';
$pageJsonLd = [
    store_json_ld(),
    ['@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => [
        '@type' => 'Question', 'name' => $f[0],
        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]],
    ], $faq)],
];

// the message form: a signed-in customer's name and email are filled in, ?contact= is the answer without js
$pageData = [
    'name'   => (string) ($signed_in_customer['name'] ?? ''),
    'email'  => (string) ($signed_in_customer['email'] ?? ''),
    'topics' => CONTACT_TOPICS,
    'flash'  => ['sent' => 'Thanks, your message was sent. We’ll reply by email.',
                 'error' => 'Your message wasn’t sent. Please check the form and try again.'][$_GET['contact'] ?? ''] ?? '',
    'flashIsError' => ($_GET['contact'] ?? '') === 'error',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<?php require __DIR__ . '/../components/header.php'; ?>
</head>
<body class="store-page">
<div id="app" v-cloak>
<?php require __DIR__ . '/../components/navbar.php'; ?>

<main id="main" class="container store-section">
    <h1 class="page-title">Contact Us</h1>
    <p class="page-sub">Visit our place or reach out, we're happy to help.</p>

    <div class="contact-grid">
        <section class="contact-card" aria-label="Store details">
            <div class="contact-item">
                <h2 class="contact-head"><img src="<?= ICON_URL ?>address-blue.svg" alt=""> Store Address</h2>
                <address class="contact-text"><?= e($shop['address']) ?></address>
            </div>
            <div class="contact-item">
                <h2 class="contact-head"><img src="<?= ICON_URL ?>contact-us-active.svg" alt=""> Phone</h2>
                <p class="contact-text"><a href="tel:<?= e(str_replace(' ', '', $shop['phone'])) ?>"><?= e($shop['phone']) ?></a></p>
            </div>
            <div class="contact-item">
                <h2 class="contact-head"><img src="<?= ICON_URL ?>mail-blue.svg" alt=""> Email</h2>
                <p class="contact-text"><a href="mailto:<?= e($shop['email']) ?>"><?= e($shop['email']) ?></a></p>
            </div>
            <div class="contact-item">
                <h2 class="contact-head"><img src="<?= ICON_URL ?>time-clock.svg" alt=""> Store Hours</h2>
                <dl class="contact-hours">
                    <?php foreach ($shop['hours'] as $days => $time): ?>
                        <div><dt><?= e($days) ?>:</dt> <dd><?= e($time) ?></dd></div>
                    <?php endforeach; ?>
                </dl>
            </div>
        </section>

        <div class="contact-map">
            <iframe src="<?= e($mapUrl) ?>" title="Map showing GamingStore at Imam Abdulrahman bin Faisal University, Dammam"
                    loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
        </div>
    </div>

    <!-- common questions, written in the html so search engines and ai answers can read them -->
    <section class="faq" aria-labelledby="faqTitle">
        <h2 class="faq-title" id="faqTitle">Common questions</h2>
        <div class="faq-list">
            <?php foreach ($faq as $i => [$question, $answer]): ?>
                <details class="faq-item"<?= $i === 0 ? ' open' : '' ?>>
                    <summary class="faq-q"><?= e($question) ?></summary>
                    <p class="faq-a"><?= e($answer) ?></p>
                </details>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- message form: emailed to the store with PHPMailer (contact_send.php) -->
    <section class="contact-form-card" aria-labelledby="contactFormTitle">
        <h2 class="contact-form-title" id="contactFormTitle">Send us a message</h2>
        <p class="contact-form-sub">We read every message and answer by email.</p>

        <p :class="['contact-sent', { 'is-error': sentIsError }]" role="status" tabindex="-1" ref="sentMsg" v-if="sentText">{{ sentText }}</p>

        <form class="contact-form" id="contactForm" method="post" action="/GamingStore/backend/customer/contact_send.php" novalidate
              @submit.prevent="sendMessage">
            <?= csrf_field() ?>
            <div class="field">
                <label for="cName">Name <span class="req" aria-hidden="true">*</span></label>
                <input class="input" id="cName" name="name" required maxlength="50" autocomplete="name"
                       v-model="msg.name" aria-describedby="cNameError" @input="clearError">
                <p class="field-error" id="cNameError" role="alert"></p>
            </div>
            <div class="field">
                <label for="cEmail">Email <span class="req" aria-hidden="true">*</span></label>
                <input class="input" id="cEmail" name="email" type="email" required maxlength="100" autocomplete="email"
                       v-model="msg.email" aria-describedby="cEmailError" @input="clearError">
                <p class="field-error" id="cEmailError" role="alert"></p>
            </div>
            <div class="field">
                <label for="cTopic">Topic <span class="req" aria-hidden="true">*</span></label>
                <select class="input" id="cTopic" name="topic" required v-model="msg.topic" aria-describedby="cTopicError" @change="clearError">
                    <option value="">Choose a topic</option>
                    <option v-for="t in topics" :key="t" :value="t">{{ t }}</option>
                </select>
                <p class="field-error" id="cTopicError" role="alert"></p>
            </div>
            <div class="field">
                <label for="cOrder">Order number <span class="field-optional">(optional)</span></label>
                <input class="input" id="cOrder" name="order" maxlength="12" autocomplete="off" placeholder="ORD-00012"
                       v-model="msg.order" aria-describedby="cOrderError" @input="clearError">
                <p class="field-error" id="cOrderError" role="alert"></p>
            </div>
            <div class="field contact-wide">
                <label for="cMessage">Message <span class="req" aria-hidden="true">*</span></label>
                <textarea class="input" id="cMessage" name="message" rows="6" required maxlength="2000"
                          v-model="msg.message" aria-describedby="cMessageError cMessageCount" @input="clearError"></textarea>
                <p class="field-error" id="cMessageError" role="alert"></p>
                <p class="field-hint" id="cMessageCount">{{ msg.message.length }} / 2000</p>
            </div>
            <!-- only bots fill this in (it is hidden from people) -->
            <div class="contact-trap" aria-hidden="true">
                <label for="cWebsite">Website</label>
                <input id="cWebsite" name="website" tabindex="-1" autocomplete="off" v-model="msg.website">
            </div>
            <p :class="['form-msg', 'contact-wide', formError ? 'is-error' : '']" role="status">{{ formError }}</p>
            <div class="contact-wide">
                <button type="submit" class="btn btn-primary" :disabled="sending">{{ sending ? 'Sending…' : 'Send message' }}</button>
            </div>
        </form>
    </section>
</main>

<?php require __DIR__ . '/../components/footer.php'; ?>
</div>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</body>
</html>
<?php // Author: <FAHAD ALGHAMDI> ?>
