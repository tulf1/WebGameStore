<?php
// Author: Saud Alshahrani 

if (!function_exists('e')) {
    require_once __DIR__ . '/../../backend/includes/functions.php';
}

$hdrIsAdmin = (($pageType ?? 'customer') === 'admin');
$hdrCss     = $hdrIsAdmin ? 'admin.css' : 'style.css';
$hdrTitle   = ($pageTitle ?? 'Home') . ($hdrIsAdmin ? ' · GamingStore Admin' : ' · GamingStore');

// search engines and share cards: a page can set $pageDescription, $pageCanonical, $pageImage, $pageOgType, $pageNoindex and $pageJsonLd
$hdrDesc      = $pageDescription ?? 'Buy video games new, pre-owned, on pre-order or as digital codes for PlayStation, Xbox, Nintendo and PC, with free delivery to your Saudi national address.';
$hdrDesc      = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($hdrDesc))), 0, 160);
$hdrNoindex   = $hdrIsAdmin || !empty($pageNoindex);   // admin, cart and checkout stay out of search results
$hdrCanonical = site_url($pageCanonical ?? (string) strtok($_SERVER['REQUEST_URI'] ?? '/', '?'));
$hdrImage     = site_url($pageImage ?? 'frontend/icons/logos/favicon-192.png');

$hdrJs = $hdrIsAdmin
    ? ['js/lib/vue.global.prod.js', 'js/validation.js', 'js/common.js', 'js/vue/shared.js', 'js/admin/admin-shell.js']
    : ['js/lib/vue.global.prod.js', 'js/validation.js', 'js/common.js', 'js/vue/shared.js', 'js/vue/store-shell.js'];
if (!empty($pageScript)) {
    $hdrJs[] = 'js/' . ($hdrIsAdmin ? 'admin/' : '') . $pageScript . '.js';
}
// the chat assistant on every store page, unless AI_CHAT=off in .env
if (!$hdrIsAdmin && strtolower((string) getenv('AI_CHAT')) !== 'off') {
    $hdrJs[] = 'js/ai-chat.js';
}
// Tom Select only where there are dropdowns and store pages that set $useDropdowns
// a copy saved as js/lib/tom-select.complete.min.js is used when it is there
$hdrDropdowns = $hdrIsAdmin ? ($pageScript ?? '') !== 'login' : !empty($useDropdowns);
$hdrTomSelect = is_file(__DIR__ . '/../js/lib/tom-select.complete.min.js')
    ? asset_url('js/lib/tom-select.complete.min.js')
    : 'https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js';
?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- the site is dark already: stops the browser's own dark mode -->
    <meta name="color-scheme" content="dark">
    <meta name="darkreader-lock">   <!-- the same for the dark reader extension -->
    <title><?= e($hdrTitle) ?></title>
    <meta name="description" content="<?= e($hdrDesc) ?>">
<?php if ($hdrNoindex): ?>
    <meta name="robots" content="noindex, nofollow">
<?php else: ?>
    <link rel="canonical" href="<?= e($hdrCanonical) ?>">
    <!-- the card shown when the link is shared -->
    <meta property="og:site_name" content="GamingStore">
    <meta property="og:type" content="<?= e($pageOgType ?? 'website') ?>">
    <meta property="og:title" content="<?= e($hdrTitle) ?>">
    <meta property="og:description" content="<?= e($hdrDesc) ?>">
    <meta property="og:url" content="<?= e($hdrCanonical) ?>">
    <meta property="og:image" content="<?= e($hdrImage) ?>">
    <meta name="twitter:card" content="summary">
<?php foreach ($pageJsonLd ?? [] as $hdrLd): ?>
    <?= json_ld($hdrLd) ?>
<?php endforeach; ?>
<?php endif; ?>
    <!-- the store's icon in the browser tab and on a phone's home screen -->
    <link rel="icon" href="/GamingStore/frontend/icons/logos/favicon.ico" sizes="48x48">
    <link rel="icon" type="image/png" href="/GamingStore/frontend/icons/logos/favicon-192.png" sizes="192x192">
    <link rel="apple-touch-icon" href="/GamingStore/frontend/icons/logos/apple-touch-icon.png">
    <!-- Tom Select: dropdown library from the CDN -->
<?php if ($hdrDropdowns): ?>
    <script src="<?= e($hdrTomSelect) ?>" async id="tomSelectJs"></script>
<?php endif; ?>
    <meta name="riyal-icon" content="<?= RIYAL_ICON ?>">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <link rel="stylesheet" href="<?= asset_url('css/base.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/' . $hdrCss) ?>">
    <script>document.documentElement.classList.add("js");</script>
<?php foreach ($hdrJs as $hdrSrc): ?>
    <script src="<?= asset_url($hdrSrc) ?>" defer></script>
<?php endforeach; ?>
<?php // Author: Saud Alshahran ?>
