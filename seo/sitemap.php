<?php
// Author: Saud Alshahrani 

// sitemap.xml for search engines: the store pages and every game on sale (opened as /GamingStore/sitemap.xml)
require_once __DIR__ . '/../backend/config/db_connect.php';

$pages = [
    ['loc' => site_url(), 'freq' => 'daily'],
    ['loc' => site_url('frontend/customer/games.php'), 'freq' => 'daily'],
    ['loc' => site_url('frontend/customer/contact.php'), 'freq' => 'monthly'],
];
$rows = $pdo->query('SELECT product_id, created_at FROM products WHERE is_deleted = 0 ORDER BY product_id')->fetchAll();
foreach ($rows as $row) {
    $pages[] = ['loc' => site_url('frontend/customer/product-detail.php?id=' . (int) $row['product_id']),
                'mod' => $row['created_at'] ? date('Y-m-d', strtotime($row['created_at'])) : '', 'freq' => 'weekly'];
}

header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($pages as $page) {
    echo '  <url><loc>' . htmlspecialchars($page['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>'
       . (!empty($page['mod']) ? '<lastmod>' . $page['mod'] . '</lastmod>' : '')
       . '<changefreq>' . $page['freq'] . "</changefreq></url>\n";
}
echo "</urlset>\n";
// Author: Saud Alshahrani 
