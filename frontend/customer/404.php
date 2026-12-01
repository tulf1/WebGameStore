<?php
// Author: Rakan Tawfiq 

// the one "page not found" page: missing pages, blocked files and folders (.env, backend/includes...) and backend
// scripts opened in the browser all end here with 404, so nobody can tell a hidden file is there
// it needs no database or session, so it works for every request apache sends here
if (!function_exists('e')) {
    require_once __DIR__ . '/../../backend/includes/functions.php';
}
http_response_code(404);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="robots" content="noindex">
    <title>Page not found · GamingStore</title>
    <link rel="icon" href="/GamingStore/frontend/icons/logos/favicon.ico" sizes="48x48">
    <link rel="stylesheet" href="<?= asset_url('css/base.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/style.css') ?>">
</head>
<body class="store-page nf-page">
    <header class="site-nav">
        <div class="container nf-bar">
            <a class="nav-logo" href="/GamingStore/index.php">
                <img src="/GamingStore/frontend/icons/logos/header-logo.svg" alt="GamingStore home" width="194" height="43">
            </a>
        </div>
    </header>

    <main id="main" class="container nf-main">
        <p class="nf-code" aria-hidden="true">404</p>
        <h1 class="nf-title">This page isn't here</h1>
        <p class="nf-text">The link may be old or typed wrong, or the page was moved. Your cart and wishlist are still saved.</p>
        <div class="nf-actions">
            <a class="btn btn-primary" href="/GamingStore/index.php">Go to the home page</a>
            <a class="btn nf-btn-line" href="/GamingStore/frontend/customer/games.php">Browse all games</a>
        </div>
        <form class="nf-search" action="/GamingStore/frontend/customer/games.php" method="get" role="search">
            <label for="nfSearch">Looking for a game?</label>
            <div class="nf-search-row">
                <input class="input" id="nfSearch" name="q" type="search" maxlength="100" placeholder="Game name" autocomplete="off">
                <button type="submit" class="btn btn-primary">Search</button>
            </div>
        </form>
        <p class="nf-help">Need help? <a href="/GamingStore/frontend/customer/contact.php">Contact us</a>.</p>
    </main>
</body>
</html>
