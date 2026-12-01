// Author: <FAHAD ALGHAMDI> 

// checkout page checks the shipping form with validation.js before it is sent to

const CHECKOUT = GS.data("pageData");
const CHECKOUT_URL = "/GamingStore/backend/customer/checkout_buy.php";
const COUPON_URL = "/GamingStore/backend/customer/coupon_check.php";

GS.mount({
  data() {
    return {
      mode: CHECKOUT.mode,
      cart: CHECKOUT.cart || { lines: [], count: 0, total: 0, problems: 0 },
      values: CHECKOUT.values || { name: "", email: "", phone: "", address: "" },
      map: { src: "", code: "", note: "", timer: 0 },   // google maps preview of the national address
      buyable: !!CHECKOUT.buyable,
      message: CHECKOUT.message || "",
      order: CHECKOUT.order,
      sending: false,
      // gift code box, applied = coupon_check.php's answer
      coupon: { code: CHECKOUT.coupon || "", applied: null, busy: false, message: "" },
    };
  },

  mounted() {
    // after a buy show the order confirmation
    if (this.mode === "order" && this.order) this.showPopup("orderConfirmPopup", this.$refs.viewOrderBtn);
    // field errors from a no-js post
    this.showServerErrors(CHECKOUT.errors || {});
    // a saved national address goes straight on the map
    if (this.mode === "form" && SHORT_ADDRESS.test(this.values.address)) this.showMap(true);
    // a code from the partner's link is checked right away
    if (this.mode === "form" && this.coupon.code !== "" && this.cart.lines.length) this.applyCoupon();
  },

  methods: {
    lineNote(line) {
      return CART_NOTES[line.state](line);
    },
    showServerErrors(errors) {
      const form = this.$refs.form;
      if (!form) return;
      Object.entries(errors).forEach(([field, message]) => form.elements[field] && showFieldError(form.elements[field], message));
    },

    // checks every checkout field
    validateCheckoutForm(form) {
      const f = (name) => form.elements[name];
      let ok = true;

      if (validateRequired(f("name"), "Please enter your full name.")) {
        ok = validateMaxLength(f("name"), 50, "Name must be 50 characters or fewer.") && ok;
      } else ok = false;

      const email = f("email");
      if (validateRequired(email, "Please enter your email.") && validateEmail(email)) {
        ok = validateMaxLength(email, 100, "Email must be 100 characters or fewer.") && ok;
      } else ok = false;

      if (!validateShortAddress(f("address"), true)) ok = false;

      const phone = f("phone");
      if (validateRequired(phone, "Please enter your mobile number.")) {
        ok = validatePhone(phone) && ok;
      } else ok = false;
      this.values.phone = phone.value;

      if (!ok) focusFirstInvalid(form);
      return ok;
    },

    // national address box: a new code clears the old map, a full code goes on the map by itself
    addressInput(e) {
      clearFieldError(e.target);
      clearTimeout(this.map.timer);
      this.map.note = "";
      if (this.map.src && this.values.address !== this.map.code) this.map.src = "";
      if (SHORT_ADDRESS.test(this.values.address)) this.map.timer = setTimeout(() => this.showMap(true), 500);
    },

    // show on map: google maps searches the national address
    // the page can't read the result back
    // auto = started by typing or a saved address
    showMap(auto) {
      const input = this.$refs.addressInput;
      const code = this.values.address;
      if (code === "" || !SHORT_ADDRESS.test(code)) {
        if (!auto) {
          showFieldError(input, code === "" ? "Type your national address first." : SHORT_ADDRESS_MSG);
          input.focus();
        }
        return;
      }
      if (!navigator.onLine) {
        if (!auto) this.map.note = "You're offline, so the map can't load. You can still place the order.";
        return;
      }
      clearFieldError(input);
      this.map.note = "";
      this.map.code = code;
      this.map.src = "https://www.google.com/maps?q=" + encodeURIComponent(code + ", Saudi Arabia") + "&z=16&output=embed";
    },

    // checks the gift code for this cart, it is used only when the order is placed
    async applyCoupon() {
      const code = this.coupon.code.trim().toUpperCase();
      if (code === "" || this.coupon.busy) return;
      this.coupon.busy = true;
      this.coupon.message = "";
      const { ok, data } = await GS.api(COUPON_URL, { body: { coupon: code } });
      this.coupon.busy = false;
      if (ok) {
        this.coupon.applied = data;
        this.coupon.code = data.code;
      } else {
        this.coupon.applied = null;
        this.coupon.message = data.message || data.error || "Could not check the code. Try again.";
      }
    },
    async removeCoupon() {
      this.coupon.applied = null;
      this.coupon.code = "";
      this.coupon.message = "";
      await GS.api(COUPON_URL, { body: { remove: 1 } });
    },

    //  shipping  validate send once
    async placeOrder() {
      const form = this.$refs.form;
      if (this.sending || !this.validateCheckoutForm(form)) return;
      this.sending = true;
      this.message = "";
      const { data } = await GS.api(CHECKOUT_URL, { body: new FormData(form) });
      if (data.redirect) {
        window.location.href = data.redirect;
        return;
      }
      this.sending = false;
      this.message = data.error || data.message || "Something went wrong and nothing was charged. Please try again.";
      this.showServerErrors(data.fields || {});
      if (form.querySelector('[aria-invalid="true"]')) focusFirstInvalid(form);
    },
  },
});

// Author: <FAHAD ALGHAMDI> 