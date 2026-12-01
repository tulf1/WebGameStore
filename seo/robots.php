<?php
// Author: Saud Alshahrani 

// robots.txt (opened as /GamingStore/robots.txt): search engines skip the admin, the backend and personal pages
require_once __DIR__ . '/../backend/includes/functions.php';
load_env(__DIR__ . '/../.env');

$base = parse_url(site_url(), PHP_URL_PATH) ?: '/GamingStore/';
header('Content-Type: text/plain; charset=utf-8');
echo "User-agent: *\n";
foreach (['backend/', 'node-server/', 'frontend/admin/', 'frontend/customer/cart.php', 'frontend/customer/checkout.php'] as $path) {
    echo 'Disallow: ' . $base . $path . "\n";
}
echo 'Allow: ' . $base . "\n\n";
echo 'Sitemap: ' . site_url('sitemap.xml') . "\n";
// Author: Saud Alshahrani 
