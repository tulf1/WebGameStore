<?php
// Author: Saud Alshahrani 

// llms.txt (opened as /GamingStore/llms.txt): a short plain summary of the store for ai answers (chatgpt, gemini, claude)
require_once __DIR__ . '/../backend/config/db_connect.php';

$platforms = $pdo->query('SELECT DISTINCT platform FROM products WHERE is_deleted = 0 ORDER BY platform')->fetchAll(PDO::FETCH_COLUMN);
$games     = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_deleted = 0')->fetchColumn();

header('Content-Type: text/plain; charset=utf-8');
echo "# GamingStore\n\n";
echo "> An online video game store in Dammam, Saudi Arabia. It sells console and PC games new, pre-owned, on pre-order "
   . "and as digital redeem codes, with free delivery to a Saudi National Address. Prices are in Saudi riyals (SAR).\n\n";
echo "The store has " . $games . " game versions on sale"
   . ($platforms ? ' for ' . implode(', ', $platforms) : '') . ". Each game page shows the price, stock, release date, "
   . "screenshots, trailers, critic scores from OpenCritic, Steam player reviews and reviews from the store's own buyers.\n\n";
echo "## Pages\n\n";
echo '- [Home](' . site_url() . "): new releases, best sellers and games coming soon\n";
echo '- [All games](' . site_url('frontend/customer/games.php') . "): search and filter by platform, genre, condition and price\n";
echo '- [Contact us](' . site_url('frontend/customer/contact.php') . "): address, phone, email, opening hours and a message form\n";
echo '- [Sitemap](' . site_url('sitemap.xml') . "): a link to every game page\n\n";
echo "## Common questions\n\n";
foreach (store_faq() as [$question, $answer]) {
    echo '### ' . $question . "\n\n" . $answer . "\n\n";
}
echo "## Contact\n\n";
echo '- Phone: ' . STORE_INFO['phone'] . "\n";
echo '- Email: ' . STORE_INFO['email'] . "\n";
echo '- Address: ' . STORE_INFO['address'] . "\n";
// Author: Saud Alshahrani 