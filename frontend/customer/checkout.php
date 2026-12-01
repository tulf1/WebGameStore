<?php
// Author: <FAHAD ALGHAMDI> 

// checkout

require_once __DIR__ . '/../../backend/includes/customer_identity.php';
require_once __DIR__ . '/../../backend/includes/cart_lines.php';
require_once __DIR__ . '/../../backend/includes/order_receipt.php';

$orderId = (int) ($_GET['order'] ?? 0);
$order   = null;
$justPlaced = false;
$skipped    = [];
$cart       = ['lines' => [], 'count' => 0, 'total' => 0.0, 'problems' => 0];
$buyable    = [];
$flash      = null;
$errors     = [];
$values     = ['name' => '', 'email' => '', 'phone' => '', 'address' => ''];

if ($orderId > 0) {
    // confirmation order
    $order      = order_load($pdo, $orderId, (int) $customer_id);
    $justPlaced = ($_SESSION['last_order_id'] ?? 0) === $orderId;
    unset($_SESSION['last_order_id']);
    $skipped = $_SESSION['checkout_skipped'] ?? [];
    unset($_SESSION['checkout_skipped']);
} else {
    $cart = cart_lines($pdo);
    cart_sync_prices($cart['lines']);
    $buyable = array_filter($cart['lines'], fn ($l) => $l['state'] !== 'gone');

    // what checkout_buy.php sent back after
    $flash = $_SESSION['checkout_flash'] ?? null;
    unset($_SESSION['checkout_flash']);
    $errors = $flash['errors'] ?? [];

    // pre-fill from the customers row
    $stmt = $pdo->prepare('SELECT name, email, phone, address FROM customers WHERE customer_id = ?');
    $stmt->execute([$customer_id]);
    $saved  = $stmt->fetch() ?: [];
    $values = [];
    foreach (['name', 'email', 'phone', 'address'] as $field) {
        $values[$field] = (string) ($flash['values'][$field] ?? ($saved[$field] ?? ''));
    }
    if (empty($errors['phone'])) {
        $values['phone'] = valid_ksa_phone($values['phone']) ?: $values['phone'];
    }
    // an old saved address that isn't a national address isn't filled in
    if (empty($errors['address']) && !valid_short_address($values['address'])) {
        $values['address'] = '';
    }
}

$pageTitle  = $order ? ($justPlaced ? 'Order Confirmed' : 'Order ' . order_ref($orderId)) : 'Checkout';
$pageType   = 'customer';
$pageNoindex = true;   // personal page, kept out of search results
$pageScript = 'checkout';
$activeNav  = '';

$pageData = [
    'mode'    => $orderId > 0 ? 'order' : 'form',
    'cart'    => $cart,
    'values'  => $values,
    'buyable' => (bool) $buyable,
    'message' => (string) ($flash['message'] ?? ''),
    // the gift code from the partner's link or typed before, checkout.js checks it on load
    'coupon'  => $orderId > 0 ? '' : (string) ($_SESSION[PARTNER_SESSION_KEY] ?? ''),
    'errors'  => (object) $errors,
    'order'   => $order ? [
        'ref'         => order_ref($orderId),
        'justPlaced'  => $justPlaced,
        'firstName'   => $order['name'] ? (string) strtok($order['name'], ' ') : '',
        'receiptHtml' => order_receipt($order),
        'skipped'     => array_values($skipped),
    ] : null,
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
<template v-if="mode === 'order'">
    <template v-if="order">
        <h1 class="page-title">Checkout</h1>
        <div class="empty-state confirm-behind">
            <p class="empty-title">{{ order.justPlaced ? 'Your order was placed' : 'Order ' + order.ref }}</p>
            <p>{{ order.justPlaced ? 'Thank you! Your cart is empty again.' : 'Open the order to see its details or print the receipt.' }}</p>
            <button type="button" class="btn btn-outline" ref="viewOrderBtn" @click="showPopup('orderConfirmPopup', $event.currentTarget)">View order {{ order.ref }}</button>
            <a class="btn btn-primary" href="/GamingStore/index.php">Continue Shopping</a>
        </div>

        <!-- the confirmation popup: checkout.js opens it as soon as the page loads -->
        <div class="popup-backdrop is-blur" id="orderConfirmPopup" :hidden="openPopup !== 'orderConfirmPopup'" @click.self="hidePopup()">
            <div class="popup popup-receipt" role="dialog" aria-modal="true" aria-labelledby="confirmTitle">
                <button type="button" class="popup-close" data-popup-close aria-label="Close" @click="hidePopup()">
                    <img src="<?= ICON_URL ?>close.svg" alt="">
                </button>
                <div class="confirm-head">
                    <template v-if="order.justPlaced">
                        <span class="confirm-check"><img src="<?= ICON_URL ?>check.svg" alt=""></span>
                        <h2 class="popup-title" id="confirmTitle">Order Confirmed!</h2>
                        <p class="popup-sub">Thank you for your purchase{{ order.firstName ? ', ' + order.firstName : '' }}. We'll start packing your games now.</p>
                    </template>
                    <template v-else>
                        <h2 class="popup-title" id="confirmTitle">Order details</h2>
                    </template>
                </div>

                <p class="page-flash is-error" role="alert" v-if="order.skipped.length">
                        These games were no longer sold, so they were left out and not charged: {{ order.skipped.join(', ') }}.
                    </p>

                <div v-html="order.receiptHtml"></div>

                <div class="confirm-actions">
                    <button type="button" class="btn btn-outline" data-print-receipt @click="printFromPopup">
                        <img src="<?= ICON_URL ?>receipt.svg" alt=""> Print Receipt
                    </button>
                    <a class="btn btn-primary" href="/GamingStore/index.php">Continue Shopping</a>
                </div>
            </div>
        </div>
    </template>
    <template v-else>
        <h1 class="page-title">Order not found</h1>
        <div class="empty-state">
            <p class="empty-title">We couldn't find that order</p>
            <p>It may belong to another browser or account.</p>
            <a class="btn btn-primary" href="/GamingStore/index.php">Back to the store</a>
        </div>
    </template>

</template>
<template v-else>
    <h1 class="page-title">Checkout</h1>

    <p class="page-flash is-error" role="alert" v-if="message">{{ message }}</p>

    <div class="empty-state" v-if="!cart.lines.length">
            <p class="empty-title">Your cart is empty</p>
            <p>Add a game to your cart, then come back here to check out.</p>
            <a class="btn btn-primary" href="/GamingStore/index.php">Back to the store</a>
        </div>
    <div class="checkout-layout" v-else>
        <form class="checkout-form" id="checkoutForm" method="post" action="/GamingStore/backend/customer/checkout_buy.php" novalidate
              ref="form" @submit.prevent="placeOrder">
            <?= csrf_field() ?>
            <input type="hidden" name="expected_total" :value="cart.total.toFixed(2)">
            <input type="hidden" name="coupon" :value="coupon.applied ? coupon.applied.code : ''">
            <h2 class="summary-title">Shipping Details</h2>
            <p class="form-note"><span class="req" aria-hidden="true">*</span> Required field</p>
            <div class="field">
                <label for="coName">Full Name <span class="req" aria-hidden="true">*</span></label>
                <input class="input" id="coName" name="name" maxlength="50" autocomplete="name" required
                       v-model="values.name" aria-describedby="coNameError" @input="clearError">
                <p class="field-error" id="coNameError" role="alert"></p>
            </div>
            <div class="field">
                <label for="coEmail">Email <span class="req" aria-hidden="true">*</span></label>
                <input class="input" id="coEmail" name="email" type="email" maxlength="100" autocomplete="email" required
                       v-model="values.email" aria-describedby="coEmailError" @input="clearError">
                <p class="field-error" id="coEmailError" role="alert"></p>
            </div>
            <!-- shipping address: the saudi national address the map shows its area -->
            <div class="field">
                <label for="coAddress">National Address <span class="req" aria-hidden="true">*</span></label>
                <div class="na-find">
                    <input class="input na-short" id="coAddress" name="address" maxlength="12" autocomplete="off" spellcheck="false" required
                           placeholder="RAAA2919" v-short-address v-model="values.address" ref="addressInput"
                           aria-describedby="coAddressError coAddressHint" @input="addressInput" @keydown.enter.prevent="showMap(false)">
                    <button type="button" class="btn btn-outline na-find-btn" @click="showMap(false)">
                        <img src="<?= ICON_URL ?>address-blue.svg" alt="">Show on map
                    </button>
                </div>
                <p class="field-error" id="coAddressError" role="alert"></p>
                <p class="na-status is-error" role="status" v-if="map.note">{{ map.note }}</p>
                <p class="field-hint" id="coAddressHint">Your short address, 4 letters and 4 numbers. Find it on your National Address in Absher or the SPL app.</p>
                <figure class="na-map" v-if="map.src">
                    <iframe :src="map.src" title="Map of the national address area" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                    <figcaption class="field-hint">Google Maps search for {{ map.code }}. Check it shows your place.</figcaption>
                </figure>
            </div>
            <div class="field">
                <label for="coPhone">Phone Number <span class="req" aria-hidden="true">*</span></label>
                <div class="phone-wrap">
                    <span class="phone-code" aria-hidden="true">+966</span>
                    <input class="input" id="coPhone" name="phone" type="tel" inputmode="numeric" maxlength="16" autocomplete="tel-national" v-digits-only
                           placeholder="5XXXXXXXX" required v-model="values.phone"
                           aria-describedby="coPhoneError coPhoneHint" @input="clearError">
                </div>
                <p class="field-error" id="coPhoneError" role="alert"></p>
                <p class="field-hint" id="coPhoneHint">Saudi mobile number after +966, 9 digits starting with 5, e.g. 512345678</p>
            </div>
        </form>

        <aside class="cart-summary" aria-labelledby="reviewTitle">
            <h2 class="summary-title" id="reviewTitle">Order Review</h2>
            <ul class="review-list">
                <li :class="'is-' + line.state" v-for="line in cart.lines" :key="line.id">
                        <span class="review-name">{{ line.name }} <span class="whitespace-nowrap">&times;{{ line.quantity }}</span>
                            <small>{{ line.platform + (line.condition !== '' ? ' · ' + line.condition : '') }}</small>
                            <small class="review-note" v-if="lineNote(line) !== ''">{{ lineNote(line) }}</small>
                        </span>
                        <span class="review-price" v-if="line.state === 'gone'">Not charged</span>
                        <span class="review-price" v-else v-html="priceHtml(line.line_total)"></span>
                    </li>
            </ul>
            <!-- a gift code from the partner store: checked now, used only when the order is placed -->
            <div class="coupon-box">
                <label class="coupon-label" for="coCoupon">Gift code</label>
                <div class="coupon-row" v-if="!coupon.applied">
                    <input class="input" id="coCoupon" maxlength="20" autocomplete="off" spellcheck="false" placeholder="GAME-7KQ2X9"
                           v-model="coupon.code" aria-describedby="coCouponMsg" @input="coupon.message = ''" @keydown.enter.prevent="applyCoupon">
                    <button type="button" class="btn btn-outline" :disabled="coupon.busy || coupon.code.trim() === ''" @click="applyCoupon">
                        {{ coupon.busy ? 'Checking…' : 'Apply' }}
                    </button>
                </div>
                <div class="coupon-applied" v-else>
                    <span><strong>{{ coupon.applied.code }}</strong> · {{ coupon.applied.note }}</span>
                    <button type="button" class="link-btn" @click="removeCoupon">Remove</button>
                </div>
                <p class="coupon-msg is-error" id="coCouponMsg" role="alert" v-if="coupon.message">{{ coupon.message }}</p>
            </div>
            <dl class="summary-list">
                <div v-if="coupon.applied"><dt>Subtotal</dt><dd v-html="priceHtml(cart.total)"></dd></div>
                <div class="summary-discount" v-if="coupon.applied"><dt>Discount ({{ coupon.applied.percent }}%)</dt><dd>−<span v-html="priceHtml(coupon.applied.amount)"></span></dd></div>
                <div><dt>Shipping</dt><dd>Free</dd></div>
                <div class="summary-total"><dt>Total</dt><dd v-html="priceHtml(coupon.applied ? coupon.applied.total : cart.total)"></dd></div>
            </dl>
            <p class="summary-warn" role="alert" v-if="cart.problems">Some games don't have enough stock.
                    <a href="/GamingStore/frontend/customer/cart.php">Change them in your cart</a> to place the order.</p>
            <p class="summary-warn" role="alert" v-else-if="!buyable">None of these games are sold any more.
                    <a href="/GamingStore/frontend/customer/cart.php">Remove them in your cart</a>.</p>
            <button type="submit" form="checkoutForm" class="btn btn-primary btn-block" id="placeOrderBtn" :disabled="cart.problems > 0 || !buyable || sending">
                {{ sending ? 'Placing order…' : 'Place Order' }}
            </button>
            <a class="summary-back" href="/GamingStore/frontend/customer/cart.php">Back to cart</a>
        </aside>
    </div>
</template>
</main>

<?php require __DIR__ . '/../components/footer.php'; ?>
</div>
<?php require __DIR__ . '/../components/page-data.php'; ?>
</body>
</html>
<?php // Author: <FAHAD ALGHAMDI> ?>
