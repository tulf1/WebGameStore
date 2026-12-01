// Author: Saud Alshahrani 

const CART_ACTION_URL = "/GamingStore/backend/customer/cart_action.php";
const CART = GS.data("pageData");

GS.mount({
  data() {
    return {
      rows: (CART.lines || []).map((line) => ({ ...line, qtyInput: String(line.quantity), busy: false })),
      flash: null,
      emptying: false,
    };
  },

  computed: {
    // recounts the summary from the rows
    summary() {
      let count = 0;
      let total = 0;
      let problems = 0;
      this.rows.forEach((row) => {
        const state = this.rowState(row);
        if (state === "gone") return;
        count += row.quantity;
        total += row.price * row.quantity;
        if (state === "out" || state === "short") problems++;
      });
      return { count, total: Math.round(total * 100) / 100, problems };
    },
  },

  mounted() {
    // message after a no-js cart change
    const url = new URL(window.location.href);
    const flashes = {
      updated: { text: "Your cart was updated.", isError: false },
      stock: { text: "Not enough stock for that quantity. Check the notes below.", isError: true },
      error: { text: "That change could not be made. Please try again.", isError: true },
    };
    if (url.searchParams.has("cart")) {
      this.flash = flashes[url.searchParams.get("cart")] || null;
      url.searchParams.delete("cart");
      window.history.replaceState(null, "", url.pathname + url.search + url.hash);
    }
  },

  methods: {
    fullName(row) {
      return row.name + " (" + row.platform + ")";
    },

    // marks a row ok, short, out or gone
    rowState(row) {
      if (row.state === "gone") return "gone";
      return row.stock <= 0 ? "out" : row.quantity > row.stock ? "short" : "ok";
    },
    rowNote(row) {
      return CART_NOTES[this.rowState(row)](row);
    },

    async postCartAction(action, fields) {
      const result = await GS.api(CART_ACTION_URL, { body: Object.assign({ action }, fields || {}) });
      this.handleCartResponse(result.data);
      return result;
    },

    // buttons next to the quantity box
    stepRow(row, step) {
      const now = isWholeNumber(row.qtyInput) ? parseInt(row.qtyInput, 10) : 1;
      const stock = Math.max(1, row.stock);
      row.qtyInput = String(Math.min(stock, Math.max(1, now + step)));
      clearFieldError(document.getElementById("qty" + row.id));
      this.saveRowQuantity(row);
    },

    // validates and saves the quantity
    async saveRowQuantity(row) {
      if (row.busy) return;
      await this.$nextTick();
      const input = document.getElementById("qty" + row.id);
      const tooMany = row.stock <= 0 ? "Sorry, this game is out of stock now." : "Only " + row.stock + " left.";
      if (!validateQuantity(input, row.stock, tooMany)) {
        input.focus();
        return;
      }
      const qty = parseInt(row.qtyInput, 10);
      row.busy = true;
      const result = await this.postCartAction("update", { product_id: row.id, quantity: qty });
      row.busy = false;

      if (result.data.available !== undefined) row.stock = Number(result.data.available);
      const saved = result.data.quantity !== undefined ? Number(result.data.quantity) : qty;
      row.quantity = saved;
      row.qtyInput = String(saved);
      if (!result.ok) showFieldError(input, result.data.message || "That quantity could not be saved.");
    },

    // removes a row after the server agreed
    async removeRow(row) {
      if (row.busy) return;
      row.busy = true;
      const result = await this.postCartAction("remove", { product_id: row.id });
      row.busy = false;
      if (!result.ok && result.status !== 400) {
        this.showStoreToast(result.data.message || "Could not remove that game.", true);
        return;
      }
      const i = this.rows.indexOf(row);
      const next = this.rows[i + 1] || this.rows[i - 1];
      this.rows.splice(i, 1);
      this.showStoreToast("Removed " + this.fullName(row) + " from your cart.");
      await this.$nextTick();
      if (!this.rows.length) {
        this.$refs.cartEmptyLink.focus();
        return;
      }
      const btn = document.querySelector('.cart-row[data-product-id="' + next.id + '"] .cart-remove');
      if (btn) btn.focus();
    },

    // empty cart from the confirm popup
    async confirmEmpty() {
      this.emptying = true;
      const result = await this.postCartAction("empty");
      this.emptying = false;
      if (!result.ok) {
        this.showStoreToast(result.data.message || "Could not empty your cart.", true);
        return;
      }
      this.hidePopup(false);
      this.showStoreToast("Your cart is empty now.");
      this.rows = [];
      await this.$nextTick();
      this.$refs.cartEmptyLink.focus();
    },
  },
});

// Author: Saud Alshahrani 
