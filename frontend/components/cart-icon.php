<?php
// Author: Saud Alshahrani

// cart
if (!function_exists('cart_count')) {
    require_once __DIR__ . '/../../backend/includes/functions.php';
}
?>
<a class="cart-icon" id="cartIcon" href="/GamingStore/frontend/customer/cart.php" ref="cartIcon"
   :aria-label="cartLabel" data-riyal-icon="<?= e(RIYAL_ICON) ?>">
    <span class="cart-icon-img">
        <img src="<?= ICON_URL ?>cart.svg" alt="">
        <span class="cart-count" id="cartCount" aria-hidden="true">{{ store.cartCount }}</span>
    </span>
    <span class="cart-total" id="cartTotal" aria-hidden="true" v-html="priceHtml(store.cartTotal)"></span>
</a>
<?php // Author: Saud Alshahrani ?>
