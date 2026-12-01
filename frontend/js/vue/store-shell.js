// Author: all team shared
// store shell: navbar, popups, cart badge, wishlist, product card and stars

const STORE_URL = {
  cartAdd: "/GamingStore/backend/customer/cart_add.php",
  wishlist: "/GamingStore/backend/customer/wishlist_toggle.php",
  account: "/GamingStore/backend/customer/customer_account.php",
  orderDetails: "/GamingStore/backend/customer/order_details.php",
};
const ICON_DIR = "/GamingStore/frontend/icons/icon/";

// notes per row state, same as cart_line_note()
const CART_NOTES = {
  gone: () => "No longer sold. It will be skipped at checkout and is not in your total.",
  out: () => "Out of stock now. Remove it to check out.",
  short: (row) => "Only " + row.stock + " left. Lower the quantity to check out.",
  ok: () => "",
};

const SHELL = GS.data("shellData");
GS.store.cartCount = Number((SHELL.cart && SHELL.cart.count) || 0);
GS.store.cartTotal = Number((SHELL.cart && SHELL.cart.total) || 0);
GS.store.wishlist = SHELL.wishlist || [];

GS.shell = {
  data() {
    const c = SHELL.customer || null;
    return {
      store: GS.store,
      customer: c,
      navQuery: SHELL.navQuery || "",
      activeNav: SHELL.activeNav || "",
      platMenuOpen: false,   // the header's Platforms list
      icon: ICON_DIR,
      openPopup: "",
      accMenuOpen: false,
      accMenuCurrent: -1,
      accTab: "signIn",
      account: { name: c ? c.name : "", email: c ? c.email : "", phone: c ? c.phone : "", address: c ? c.address : "" },
      signIn: { email: "", password: "" },
      register: { name: "", email: "", password: "" },
      // forgot password and my account's change password: checked = the 6 boxes hold a right code, the new password boxes show
      reset: { email: "", code: "", password: "", password2: "", sent: "", checked: false, checking: false },
      changePass: { code: "", password: "", password2: "", sent: "", checked: false, checking: false },
      passOpen: false,   // my account: the change password part is open
      formMsg: {
        update: { text: "", cls: "" }, login: { text: "", cls: "" }, register: { text: "", cls: "" },
        forgot: { text: "", cls: "" }, reset: { text: "", cls: "" }, password: { text: "", cls: "" }, passcode: { text: "", cls: "" },
      },
      formBusy: { update: false, login: false, register: false, forgot: false, reset: false, password: false, passcode: false },
      passShown: {
        signInPassword: false, regPassword: false, resetPassword: false, resetPassword2: false,
        accNewPassword: false, accNewPassword2: false,
      },
      heartBusy: {},
      adding: {},
      history: { loading: false, error: "", orders: [] },
      orderDetail: { loading: false, error: "", html: "", fromHistory: false },
    };
  },

  computed: {
    savedIds() {
      return new Set(this.store.wishlist.map((it) => Number(it.id)));
    },
    cartLabel() {
      const n = this.store.cartCount;
      return "Cart: " + n + (n === 1 ? " item, " : " items, ") + formatCurrency(this.store.cartTotal);
    },
  },

  created() {
    GS.vm = this;
  },

  mounted() {
    document.addEventListener("click", (e) => {
      const menu = this.$refs.accountMenu;
      const btn = this.$refs.accountMenuBtn;
      if (this.accMenuOpen && menu && !menu.contains(e.target) && !btn.contains(e.target)) this.closeAccMenu(false);
      // a click outside the Platforms list closes it
      const plat = this.$refs.platMenuWrap;
      if (this.platMenuOpen && plat && !plat.contains(e.target)) this.platMenuOpen = false;
    });
  },

  watch: {
    // a changed code or email has to be checked again before the new password
    "reset.code"(code) { if (code.length < 6) this.reset.checked = false; },
    "reset.email"() { this.reset.checked = false; },
    "changePass.code"(code) { if (code.length < 6) this.changePass.checked = false; },
  },
  methods: {
    isSaved(id) {
      return this.savedIds.has(Number(id));
    },

    // popups
    showPopup(id, trigger) {
      return GS.popup.open(id, trigger);
    },
    hidePopup(returnFocus = true) {
      GS.popup.close(returnFocus);
    },

    // short message at the bottom of the screen
    showStoreToast(message, isError) {
      showToast(message, isError);
    },

    // refreshes the navbar badge without a page reload
    updateCartBadge(count, total) {
      this.store.cartCount = count;
      this.store.cartTotal = total;
      const icon = this.$refs.cartIcon;
      if (!icon) return;
      icon.classList.remove("is-bumped");
      void icon.offsetWidth; // restart the animation
      icon.classList.add("is-bumped");
    },

    // updates the badge when count/total come back
    handleCartResponse(data) {
      if (data && data.count !== undefined && data.total !== undefined) {
        this.updateCartBadge(Number(data.count), Number(data.total));
      }
    },

    // adds a product
    async addToCart(productId, quantity) {
      const result = await GS.api(STORE_URL.cartAdd, { body: { product_id: productId, quantity } });
      this.handleCartResponse(result.data);
      return result;
    },

    // add to cart buttons on product cards
    async cardAddToCart(productId, e) {
      const inPopup = !!e.currentTarget.closest("#wishlistPopup");
      if (this.adding[productId]) return;
      this.adding[productId] = true;
      const result = await this.addToCart(productId, 1);
      delete this.adding[productId];
      const message = result.data.message || (result.ok ? "Added to your cart." : "Could not add to cart.");
      this.showStoreToast(message, !result.ok);
      if (result.ok && inPopup) this.moveWishlistItemToCart(productId, message);
    },

    // heart save or remove, then refresh hearts and list
    async toggleWishlist(productId, e) {
      const inPopup = !!e.currentTarget.closest("#wishlistPopup");
      if (this.heartBusy[productId]) return;
      this.heartBusy[productId] = true;
      const result = await GS.api(STORE_URL.wishlist, { body: { product_id: productId } });
      delete this.heartBusy[productId];
      if (!result.ok) {
        this.showStoreToast(result.data.error || "Could not update your wishlist.", true);
        return;
      }
      this.store.wishlist = result.data.items || [];
      this.showStoreToast(result.data.saved ? "Saved to your wishlist." : "Removed from your wishlist.");
      if (inPopup) {
        await this.$nextTick();
        const next = document.querySelector("#wishlistItems [data-wishlist-toggle]");
        (next || document.querySelector("#wishlistPopup .popup-close")).focus();
      }
    },

    // add to cart from the wishlist popup
    async moveWishlistItemToCart(productId, cartMessage) {
      const result = await GS.api(STORE_URL.wishlist, { body: { product_id: productId, action: "remove" } });
      if (!result.ok) return;
      this.store.wishlist = result.data.items || [];
      this.showStoreToast((cartMessage ? cartMessage + " " : "") + "Removed from your wishlist.");
      await this.$nextTick();
      const next = document.querySelector("#wishlistItems [data-add-to-cart], #wishlistItems [data-wishlist-toggle]");
      (next || document.querySelector("#wishlistPopup .popup-close")).focus();
    },

    // header Platforms list: closes when the focus leaves it, esc gives the focus back to the button
    platMenuBlur(e) {
      if (!this.$refs.platMenuWrap.contains(e.relatedTarget)) this.platMenuOpen = false;
    },
    closePlatMenu() {
      this.platMenuOpen = false;
      this.$refs.platMenuWrap.querySelector("button").focus();
    },

    // navbar search
    onNavSearch(e) {
      const input = this.$refs.navSearch;
      if (!validateSearchQuery(input, 100)) {
        e.preventDefault();
        input.focus();
      }
    },

    // account menu, keyboard like initAccountMenu
    menuItems() {
      return this.$refs.accountMenu ? [...this.$refs.accountMenu.querySelectorAll('[role="menuitem"]')] : [];
    },
    openAccMenu(focusIndex) {
      this.accMenuOpen = true;
      this.$refs.accountMenuBtn.setAttribute("aria-expanded", "true");
      if (this.releaseMenuEsc) this.releaseMenuEsc();
      this.releaseMenuEsc = onEscape(() => this.closeAccMenu(true));
      this.$nextTick(() => {
        const items = this.menuItems();
        items[(focusIndex + items.length) % items.length].focus();
      });
    },
    closeAccMenu(returnFocus) {
      if (!this.accMenuOpen) return;
      this.accMenuOpen = false;
      this.accMenuCurrent = -1;
      this.$refs.accountMenuBtn.setAttribute("aria-expanded", "false");
      if (this.releaseMenuEsc) this.releaseMenuEsc();
      this.releaseMenuEsc = null;
      if (returnFocus) this.$refs.accountMenuBtn.focus();
    },
    toggleAccMenu() {
      if (this.accMenuOpen) this.closeAccMenu(true);
      else this.openAccMenu(0);
    },
    menuBtnKey(e) {
      if (e.key === "ArrowDown" || e.key === "ArrowUp") {
        e.preventDefault();
        this.openAccMenu(e.key === "ArrowDown" ? 0 : -1);
      }
    },
    menuKey(e) {
      const items = this.menuItems();
      const i = items.indexOf(document.activeElement);
      const moves = { ArrowDown: i + 1, ArrowUp: i - 1, Home: 0, End: items.length - 1 };
      if (e.key in moves) {
        e.preventDefault();
        items[(moves[e.key] + items.length) % items.length].focus();
      } else if (e.key === "Tab") {
        this.closeAccMenu(false);
      }
    },
    // one highlight for mouse and keyboard item
    hoverMenuItem(e) {
      if (document.activeElement !== e.currentTarget) e.currentTarget.focus({ preventScroll: true });
    },
    // my account and order history
    openAccountPopup(id) {
      this.closeAccMenu(false);
      this.showPopup(id, this.$refs.accountMenuBtn);
      if (id === "orderHistoryPopup") this.loadOrderHistory();
    },

    // sign in and create account tabs
    selectTab(tab) {
      this.accTab = tab;
      this.$nextTick(() => this.$refs[tab === "signIn" ? "tabSignIn" : "tabRegister"].focus());
    },
    tabKey(e) {
      if (e.key === "ArrowRight" || e.key === "ArrowLeft") {
        e.preventDefault();
        this.selectTab(this.accTab === "signIn" ? "register" : "signIn");
      }
    },
    togglePass(id) {
      this.passShown[id] = !this.passShown[id];
    },
    // forgot password ask for a code and type it with the new password
    openForgot() {
      if (!this.reset.email) this.reset.email = this.signIn.email;
      this.formMsg.forgot.text = "";
      this.accTab = "forgot";
      this.$nextTick(() => document.getElementById("forgotEmail")?.focus());
    },
    openReset() {
      this.formMsg.reset.text = "";
      this.accTab = "reset";
      this.$nextTick(() => document.getElementById(this.reset.email ? "resetCode" : "resetEmail")?.focus());
    },
    // my account, change password emails a 6-digit code to the account
    async sendPassCode() {
      const msg = this.formMsg.passcode;
      this.formMsg.password.text = "";
      this.formBusy.passcode = true;
      const { data } = await GS.api(STORE_URL.account, { body: { action: "password_code" } });
      this.formBusy.passcode = false;
      Object.assign(msg, data.ok ? { text: "", cls: "" } : { text: data.error || "The code wasn’t sent.", cls: "is-error" });
      if (data.ok) {
        Object.assign(this.changePass, { sent: data.message, code: "", checked: false });
        this.$nextTick(() => document.getElementById("accPassCode")?.focus());
      } else {
        this.$nextTick(() => this.$refs.passCodeMsg?.focus());
      }
    },
    // asks if the code is right, then the new password boxes show
    async checkCode(which) {
      const state = which === "reset" ? this.reset : this.changePass;
      const form = document.getElementById(which === "reset" ? "resetForm" : "passwordForm");
      const body = { action: "code_check", code: state.code };
      if (which === "reset") {
        const email = form.elements.email;
        if (!(validateRequired(email, "Please enter your email.") && validateEmail(email))) return email.focus();
        body.email = state.email;
      }
      state.checking = true;
      const { data } = await GS.api(STORE_URL.account, { body });
      state.checking = false;
      if (data.ok) {
        state.checked = true;
        this.$nextTick(() => document.getElementById(which === "reset" ? "resetPassword" : "accNewPassword")?.focus());
        return;
      }
      this.showAccountError(form, which, data);
    },
    // a problem with one box shows under that box
    showAccountError(form, action, data) {
      const field = data.field && form.elements[data.field];
      if (field) {
        showFieldError(field, data.error);
        if (data.field === "code") {
          const state = action === "reset" ? this.reset : this.changePass;
          Object.assign(state, { code: "", checked: false });
        }
        this.$nextTick(() => this.focusField(field));
      } else {
        this.formMsg[action].text = data.error || "Something went wrong.";
        this.formMsg[action].cls = "is-error";
      }
    },
    // the code's hidden input can't take focus, its first box does
    focusField(field) {
      if (!field) return;
      if (field.type === "hidden") field.closest(".code-boxes")?.querySelector(".code-box")?.focus();
      else field.focus();
    },

    // checks one account form with validation.js
    validateAccountForm(form) {
      const action = form.dataset.accountAction;
      const f = (name) => form.elements[name];
      let ok = true;
      if (f("name")) {
        ok = validateRequired(f("name"), "Please enter your name.") && ok;
        if (f("name").value.length > 50) { showFieldError(f("name"), "Name must be 50 characters or fewer."); ok = false; }
      }
      if (f("email")) ok = (validateRequired(f("email"), "Please enter your email.") && validateEmail(f("email"))) && ok;
      // a new password (create account, forgot password, change password): 8 or more, typed the same twice
      const isNew = action === "register" || action === "reset" || action === "password";
      if (f("code") && !/^\d{6}$/.test(f("code").value)) {
        showFieldError(f("code"), "The code is the 6 numbers in the email.");
        ok = false;
      }
      if (f("password")) {
        ok = validateRequired(f("password"), isNew && action !== "register" ? "Please enter a new password." : "Please enter your password.") && ok;
        if (isNew && f("password").value && !validateMinLength(f("password"), 8, "Password must be at least 8 characters.")) ok = false;
        else if (isNew && f("password").value && !/[A-Z]/.test(f("password").value)) {
          showFieldError(f("password"), "Password needs at least one capital letter (A–Z).");
          ok = false;
        } else if (isNew && f("password").value && !/[^A-Za-z0-9\s]/.test(f("password").value)) {
          showFieldError(f("password"), "Password needs at least one symbol, like ! @ # $ or %.");
          ok = false;
        }
      }
      if (f("password2")) {
        if (isBlank(f("password2").value)) {
          showFieldError(f("password2"), "Please type the new password again.");
          ok = false;
        } else if (f("password2").value !== f("password").value) {
          showFieldError(f("password2"), "The two passwords are not the same.");
          ok = false;
        } else clearFieldError(f("password2"));
      }
      // saved national address is optional, but must be 4 letters then 4 numbers
      if (f("address") && !validateShortAddress(f("address"), false)) ok = false;
      // phone is optional on my account
      if (f("phone")) {
        if (isBlank(f("phone").value)) clearFieldError(f("phone"));
        else if (!validatePhone(f("phone"))) ok = false;
        this.account.phone = f("phone").value;
      }
      if (!ok) this.focusField(form.querySelector('[aria-invalid="true"]'));
      return ok;
    },

    // sends sign in and register and update to customer_account.php
    async submitAccount(e) {
      const form = e.currentTarget;
      const action = form.dataset.accountAction;
      const msg = this.formMsg[action];
      msg.text = "";
      msg.cls = "";
      if (!this.validateAccountForm(form)) return;
      const body = new URLSearchParams(new FormData(form));
      body.set("action", action);
      this.formBusy[action] = true;
      const { data } = await GS.api(STORE_URL.account, { body });
      this.formBusy[action] = false;
      if (!data.ok) return this.showAccountError(form, action, data);
      if (action === "update") {
        if (data.customer) this.account.phone = data.customer.phone || "";
        msg.text = "Your details were saved.";
        msg.cls = "is-ok";
      } else if (action === "forgot") {
        Object.assign(this.reset, { sent: data.message, code: "", checked: false });
        this.openReset();
      } else if (action === "password") {
        Object.assign(this.changePass, { code: "", password: "", password2: "", sent: "", checked: false });
        Object.assign(this.formMsg.passcode, { text: "Your password was changed. We sent you an email about it.", cls: "is-ok" });
        this.$nextTick(() => this.$refs.passCodeMsg?.focus());
      } else {
        window.location.reload();
      }
    },
    async logout() {
      await GS.api(STORE_URL.account, { body: { action: "logout" } });
      window.location.reload();
    },

    // asks customer_account.php for every order newest first
    async loadOrderHistory() {
      Object.assign(this.history, { loading: true, error: "", orders: [] });
      const { data } = await GS.api(STORE_URL.account, { body: { action: "orders" } });
      this.history.loading = false;
      if (!data.ok) {
        this.history.error = data.error || "Could not load your orders.";
        return;
      }
      this.history.orders = data.orders || [];
    },

    // order details popup and printed receipt

    // opens the order details popup
    async openOrderDetails(orderId, trigger) {
      const fromHistory = !!trigger.closest("#orderHistoryPopup");
      Object.assign(this.orderDetail, { loading: true, error: "", html: "", fromHistory });
      this.showPopup("orderDetailPopup", fromHistory ? this.$refs.accountMenuBtn : trigger);
      const { data } = await GS.api(STORE_URL.orderDetails + "?order_id=" + encodeURIComponent(orderId), { method: "GET" });
      this.orderDetail.loading = false;
      if (!data.ok) {
        this.orderDetail.error = data.error || "Could not load the order.";
        return;
      }
      this.orderDetail.html = data.html;
    },
    orderDetailBack() {
      this.showPopup("orderHistoryPopup", this.$refs.accountMenuBtn);
      this.loadOrderHistory();
    },

    // prints the receipt card of the popup the button is in
    printFromPopup(e) {
      this.printReceipt(e.currentTarget.closest(".popup").querySelector(".confirm-card"));
    },
    // prints one receipt card
    printReceipt(card) {
      if (!card) return;
      this.cleanUpReceiptPrint();
      const area = document.createElement("div");
      area.id = "printArea";
      // the paper receipt (logo, table, totals) when the card has one, the card itself otherwise
      const paper = card.querySelector(".receipt-paper");
      if (paper) {
        const copy = paper.cloneNode(true);
        copy.hidden = false;
        area.appendChild(copy);
      } else {
        area.innerHTML = '<p class="print-store">GamingStore · Receipt</p>';
        area.appendChild(card.cloneNode(true));
      }
      document.body.appendChild(area);
      document.body.classList.add("is-printing-receipt");
      this.printTitle = document.title;
      document.title = card.dataset.printName || "GamingStore_Receipt";
      window.addEventListener("afterprint", () => this.cleanUpReceiptPrint(), { once: true });
      // the browser names the saved pdf after the tab title
      // waits for the logo so it is on the paper, at most 2 seconds
      const images = [...area.querySelectorAll("img")].filter((img) => !img.complete);
      const loaded = images.map((img) => new Promise((done) => { img.onload = img.onerror = done; }));
      Promise.race([Promise.all(loaded), new Promise((done) => setTimeout(done, 2000))]).then(() => setTimeout(() => window.print(), 150));
    },
    // puts the page back after printing
    cleanUpReceiptPrint() {
      const area = document.getElementById("printArea");
      if (area) area.remove();
      document.body.classList.remove("is-printing-receipt");
      if (this.printTitle) document.title = this.printTitle;
      this.printTitle = "";
    },
  },
};

// one product card, same markup as the old product-card.php
const productCard = {
  props: { product: { type: Object, required: true }, heading: { type: String, default: "h3" }, flag: { type: String, default: "" } },
  data() {
    return { loaded: false, timer: null };
  },
  // the cover fades in when it has loaded: checked when the card appears too (a cached cover can be ready
  mounted() {
    this.watchCover();
  },
  beforeUnmount() {
    clearTimeout(this.timer);
  },
  watch: {
    // another version of the game is shown (filters): wait for its cover again
    "product.cover"() {
      this.loaded = false;
      this.$nextTick(() => this.watchCover());
    },
  },
  computed: {
    id() {
      return Number(this.product.product_id);
    },
    tag() {
      return ["h2", "h3", "h4"].includes(this.heading) ? this.heading : "h3";
    },
    full() {
      return this.product.name + " (" + this.product.platform + ")";
    },
    cond() {
      return String(this.product.condition_type).replace(/ /g, "-").toLowerCase();
    },
    saved() {
      return this.$root.isSaved(this.id);
    },
    // a game with more than one platform or condition: one card, the product page has the picker
    many() {
      return (this.product.versions || []).length > 1;
    },
    // the card's platform first, then the others, 3 at most and "+2" for the rest
    platforms() {
      const all = [...new Set([this.product.platform, ...(this.product.versions || []).map((v) => v.platform)])];
      return { shown: all.slice(0, 3), more: all.length - 3, all };
    },
    conditions() {
      return [...new Set([this.product.condition_type, ...(this.product.versions || []).map((v) => v.condition_type)])];
    },
    anyStock() {
      return this.many ? this.product.versions.some((v) => v.stock > 0) : this.product.stock > 0;
    },
    link() {
      return "/GamingStore/frontend/customer/product-detail.php?id=" + this.id;
    },
  },
  methods: {
    watchCover() {
      clearTimeout(this.timer);
      const img = this.$refs.cover;
      if (img && img.complete) {
        this.loaded = true;   // already loaded before the card listened
        return;
      }
      this.timer = setTimeout(() => (this.loaded = true), 3000);
    },
  },
  template: `<article class="product-card">
    <div :class="['pc-media', { 'is-loaded': loaded }]" :style="{ '--cover': 'url(\\'' + product.cover + '\\')' }">
        <img ref="cover" :src="product.cover" :alt="product.name + ' - ' + product.platform + ' cover'" @load="loaded = true" @error="loaded = true">
        <span class="pc-flag is-date" v-if="flag">{{ flag }}</span>
        <span class="pc-flag" v-else-if="!anyStock">Out of stock</span>
        <span class="pc-flag is-low" v-else-if="!many && product.stock <= 3">Only {{ product.stock }} left</span>
        <span class="pc-flag is-many" v-else-if="many">{{ platforms.all.length > 1 ? platforms.all.length + ' platforms' : conditions.length + ' conditions' }}</span>
    </div>
    <div class="pc-body">
        <div class="tag-row" v-if="many">
            <span class="tag tag-platform" v-for="p in platforms.shown" :key="p">{{ p }}</span>
            <span class="tag tag-more" v-if="platforms.more > 0" :title="platforms.all.slice(3).join(', ')">+{{ platforms.more }}</span>
            <span :class="'tag tag-cond tag-' + c.replace(/ /g, '-').toLowerCase()" v-for="c in conditions" :key="c">{{ c }}</span>
        </div>
        <div class="tag-row" v-else>
            <span class="tag tag-platform">{{ product.platform }}</span>
            <span :class="'tag tag-cond tag-' + cond">{{ product.condition_type }}</span>
        </div>
        <component :is="tag" class="pc-title">
            <a class="pc-link" :href="link">{{ product.name }}</a>
        </component>
        <div class="pc-foot">
            <span class="pc-price"><span class="pc-from" v-if="product.fromPrice">From</span><span v-html="$root.priceHtml(product.price)"></span></span>
            <div class="pc-actions">
                <button type="button" :class="['heart-btn', { 'is-saved': saved }]" data-wishlist-toggle
                        :data-product-id="id" :aria-pressed="saved ? 'true' : 'false'" :disabled="!!$root.heartBusy[id]"
                        :aria-label="'Save ' + full + ' to wishlist'" @click="$root.toggleWishlist(id, $event)">
                    <img :src="$root.icon + (saved ? 'heart-red' : 'heart-white') + '.svg'" alt="">
                </button>
                <a class="btn btn-primary btn-sm" v-if="many && anyStock" :href="link"
                   :aria-label="'Choose a platform for ' + product.name">{{ platforms.all.length > 1 ? 'Choose Platform' : 'See Options' }}</a>
                <button type="button" class="btn btn-primary btn-sm" data-add-to-cart v-else-if="product.stock > 0"
                        :data-product-id="id" :disabled="!!$root.adding[id]" :aria-label="'Add ' + full + ' to cart'"
                        @click="$root.cardAddToCart(id, $event)">{{ $root.adding[id] ? 'Adding…' : 'Add to Cart' }}</button>
                <button type="button" class="btn btn-primary btn-sm" disabled v-else
                        :aria-label="full + ' is out of stock'">Sold Out</button>
            </div>
        </div>
    </div>
</article>`,
};

// five star icons for a rating, same as stars_html()
const starRating = {
  props: { rating: { type: Number, default: 0 } },
  computed: {
    rounded() {
      return Math.round(this.rating * 2) / 2;
    },
    icons() {
      return [1, 2, 3, 4, 5].map((i) => (this.rounded >= i ? "star-full" : this.rounded >= i - 0.5 ? "star-half" : "star-empty"));
    },
  },
  template: `<span class="rv-stars" role="img" :aria-label="'Rated ' + String(Number(rounded.toFixed(1))) + ' out of 5'"><img v-for="(name, i) in icons" :key="i" :src="$root.icon + name + '.svg'" alt=""></span>`,
};

GS.installShell = (app) => {
  app.component("gs-product-card", productCard);
  app.component("gs-code-boxes", GS.codeBoxes);
  app.component("gs-stars", starRating);
  // national address boxes capitals, letters and numbers only, 8 at most, a pasted "raaa 2919" becomes RAAA2919
  app.directive("short-address", {
    mounted(el) {
      el.addEventListener("input", () => {
        const code = el.value.toUpperCase().replace(/[^A-Z0-9]/g, "").slice(0, 8);
        if (code !== el.value) {
          el.value = code;
          el.dispatchEvent(new Event("input"));
        }
      });
    },
  });
  // phone boxes marked 
  app.directive("digits-only", {
    mounted(el) {
      el.addEventListener("input", () => {
        // only the 9 digits after +966, a pasted 05… or +966… loses its start
        const digits = el.value.replace(/\D+/g, "").replace(/^(966|0)/, "").slice(0, 9);
        if (digits !== el.value) {
          el.value = digits;
          el.dispatchEvent(new Event("input"));
        }
      });
    },
  });
};

// pages without a page script (contact) still get the shell
document.addEventListener("DOMContentLoaded", () => GS.mounted || GS.mount({}));

// Author: all team shared