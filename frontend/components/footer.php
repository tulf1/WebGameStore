<?php
// Author: Saud Alshahrani 

// customer footer
if (!function_exists('e')) {
    require_once __DIR__ . '/../../backend/includes/functions.php';
}

$ftHome  = '/GamingStore/index.php';
$ftGames = '/GamingStore/frontend/customer/games.php';   // the all games page

// fixed links
$ftPlatforms = ['PS5', 'Xbox Series X|S', 'Switch', 'All'];
?>
<footer class="site-footer">
    <div class="container">
        <div class="footer-grid">
            <div class="footer-brand">
                <img class="footer-mark" src="/GamingStore/frontend/icons/logos/normal-logo.svg" alt="" width="54" height="48">
                <p class="footer-tagline">Every game. Every platform. Pre-owned or brand new and ready to play.</p>
                <p class="footer-text">Buy physical games for console, new, pre-owned or on pre-order.</p>
            </div>

            <nav class="footer-col" aria-labelledby="ftShop">
                <h2 class="footer-head" id="ftShop">Shop</h2>
                <ul>
                    <li><a href="<?= $ftHome ?>">Home</a></li>
                    <li><a href="<?= $ftGames ?>">All Games</a></li>
                    <?php foreach (CONDITION_TYPES as $cond): ?>
                        <li><a href="<?= $ftGames ?>?condition=<?= rawurlencode($cond) ?>"><?= e($cond) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </nav>

            <?php if ($ftPlatforms): ?>
                <nav class="footer-col" aria-labelledby="ftPlatforms">
                    <h2 class="footer-head" id="ftPlatforms">Platforms</h2>
                    <ul>
                        <?php foreach ($ftPlatforms as $plat): ?>
                            <li><a href="<?= $ftGames ?><?= $plat === 'All' ? '' : '?platform=' . rawurlencode($plat) ?>"><?= e($plat) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </nav>
            <?php endif; ?>

            <nav class="footer-col" aria-labelledby="ftSupport">
                <h2 class="footer-head" id="ftSupport">Support</h2>
                <ul>
                    <li><a href="/GamingStore/frontend/customer/contact.php">Contact Us</a></li>
                    <li><a href="mailto:<?= e(STORE_INFO['email']) ?>">Email</a></li>
                </ul>
            </nav>

            <div class="footer-col">
                <h2 class="footer-head">Partners</h2>
                <ul class="footer-plain">
                    <?php foreach (['Rakan', 'Nasser', 'Faisal', 'Fahad', 'Saud'] as $partner): ?>
                        <li><?= e($partner) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="footer-bottom">
            <p>&copy; <?= date('Y') ?> GamingStore. Web Course project.</p>
            <a class="footer-admin" href="/GamingStore/frontend/admin/login.php">Admin</a>
        </div>

        <img class="footer-wordmark" src="/GamingStore/frontend/icons/logos/footer-end-logo.svg" alt="" width="1000" height="218" loading="lazy">
    </div>
</footer>

<div class="toast" id="siteToast" role="status" aria-live="polite"></div>

<?php // Author: Saud Alshahrani ?>
