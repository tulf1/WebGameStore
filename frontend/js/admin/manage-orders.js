// Author: Faisal Abdulaziz Alhajri 

const MO = GS.data("pageData");

// "ORD-00012", the same as order_ref() in functions.php
const orderRef = (id) => "ORD-" + String(id).padStart(5, "0");

// json reply -> the same notice texts as the old php switch
const moNotice = (r) => {
  const ref = r.order > 0 ? orderRef(r.order) : "The order";
  switch (r.msg) {
    case "updated":
      if (r.to === "Cancelled") {
        const n = Math.max(0, Number(r.n || 0));
        return ["success", `${ref} was cancelled. ${n} item${n === 1 ? "" : "s"} went back into stock.`];
      }
      return r.to ? ["success", `${ref} is now ${r.to}.`] : null;
    case "nochange": return ["success", `${ref} already had that status - nothing changed.`];
    case "illegal":
      return ["error", r.from && r.to
        ? `${ref} can’t go from ${r.from} to ${r.to}. Allowed: Processing -> Shipped or Cancelled, Shipped -> Delivered.`
        : "That status change isn’t allowed."];
    case "badstatus": return ["error", "That isn’t a valid order status. Nothing was changed."];
    case "notfound": return ["error", "That order doesn’t exist."];
    case "error": return ["error", "The status couldn’t be saved because of a server error. Nothing was changed."];
    default: return null;
  }
};

GS.mount({
  data() {
    return {
      view: MO.view,
      embed: !!MO.embed,
      clock: MO.clock,
      stats: MO.stats,
      counts: MO.counts || {},
      statuses: MO.statuses || [],
      orders: MO.orders || [],
      order: MO.order,
      receiptBusy: false,
      items: MO.items || [],
      statusFilter: MO.statusFilter || "All",
      notice: null,
      highlightId: 0,
    };
  },

  computed: {
    shown() {
      return this.statusFilter === "All" ? this.orders : this.orders.filter((o) => o.status === this.statusFilter);
    },
    allCount() {
      return Object.values(this.counts).reduce((a, b) => a + b, 0);
    },
    revenueTrend() {
      const now = this.stats.revenue_month;
      const before = this.stats.revenue_last;
      if (before <= 0) return { text: "No sales last month to compare", cls: "" };
      // a month without sales yet would always show −100%
      if (now <= 0) return { text: "No sales yet this month", cls: "" };
      const pct = ((now - before) / before) * 100;
      const text = (pct >= 0 ? "+" : "−") + Math.abs(pct).toLocaleString("en-US", { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + "%";
      return { text: text + " vs last month", cls: now >= before ? "is-up" : "is-down" };
    },
  },

  mounted() {
    // message from a no-js save
    const url = new URL(window.location.href);
    const p = Object.fromEntries(url.searchParams);
    const fromUrl = moNotice({ ...p, order: Number(p.order || 0), to: MO.statuses.includes(p.to) ? p.to : "", from: MO.statuses.includes(p.from) ? p.from : "" });
    if (fromUrl) this.notice = { type: fromUrl[0], text: fromUrl[1], order: Number(p.order || 0) };
    else if (MO.missing) this.notice = { type: "error", text: MO.missing, order: 0 };
    this.highlightId = Number(p.order || 0);
    if (this.notice) this.$nextTick(() => this.$refs.notice.focus({ preventScroll: true }));

    if (this.embed && window.parent !== window) {
      if (this.notice && this.notice.type === "success") this.tell("orders-changed");
      onEscape(() => this.tell("orders-close"));
    }
    this.initStatusSelects();
  },

  methods: {
    refOf(id) {
      return orderRef(id);
    },
    nextStatuses(o) {
      return MO.transitions[o.status] || [];
    },
    tell(type) {
      window.parent.postMessage({ type }, window.location.origin);
    },

    // keep embed in links
    moUrl(params = {}) {
      const all = { ...params };
      if (this.embed) all.embed = 1;
      const query = new URLSearchParams(all).toString();
      return MO.self + (query ? "?" + query : "");
    },

    setFilter(status) {
      this.statusFilter = status;
      window.history.replaceState(null, "", this.moUrl(status === "All" ? {} : { status }));
      this.$nextTick(() => this.initStatusSelects());
    },

    // the status selects stay plain <select>s: Vue re-renders them after each change, which the tom select dropdown couldn't follow
    initStatusSelects() {},

    // the select shows the saved status (or the old one when the save failed)
    syncStatusSelect(select, value) {
      if (select.isConnected) select.value = value;
    },

    // click a row = order details popup
    rowClick(o, e) {
      if (e.target.closest("a, button, form, select")) return;
      openOrderModal(this.moUrl({ order_id: o.order_id }));
    },

    // status change
    async statusChange(o, e) {
      const select = e.target;
      if (select.dataset.busy) return;   // the last change is still being saved
      const current = o.status;
      const chosen = select.value;
      if (chosen === current) return;
      const reset = () => {
        select.value = current;
        refreshDropdowns();
      };
      if (!this.nextStatuses(o).includes(chosen)) {
        reset();
        return;
      }

      const ref = o.ref;
      const items = Number(o.item_count || 0);
      let ok = true;
      // ask first
      if (chosen === "Cancelled") {
        ok = await confirmDialog({
          title: `Cancel ${ref}?`,
          message: `${items} item${items === 1 ? "" : "s"} will go back into stock. A cancelled order can't be reopened.`,
          confirmLabel: "Cancel order",
          cancelLabel: "Keep order",
          danger: true,
        });
      } else if (chosen === "Delivered") {
        ok = await confirmDialog({
          title: `Mark ${ref} as delivered?`,
          message: "Delivered is final - the status can't be changed afterwards.",
          confirmLabel: "Mark delivered",
          cancelLabel: "Not yet",
        });
      }
      if (!ok) {
        reset();
        return;
      }

      // one change at a time for this order; the dropdown keeps the chosen value while the server answers
      select.dataset.busy = "1";
      const { data } = await GS.api(MO.updateUrl, {
        body: { order_id: o.order_id, status: chosen, view: this.view, filter: this.statusFilter === "All" ? "" : this.statusFilter },
      });

      const text = moNotice(data) || moNotice({ msg: "error", order: o.order_id });
      this.notice = { type: text[0], text: text[1], order: this.view === "list" ? o.order_id : 0 };
      const updated = data.ok && data.msg === "updated";
      if (updated) {
        this.applyStatus(o, current, chosen);
        if (this.embed && window.parent !== window) this.tell("orders-changed");
      } else {
        reset();
      }
      this.highlightId = o.order_id;
      await this.$nextTick();
      delete select.dataset.busy;
      this.syncStatusSelect(select, updated ? chosen : current);
      this.$refs.notice.focus({ preventScroll: true });
    },

    async downloadReceipt() {
      if (this.receiptBusy) return;
      this.receiptBusy = true;
      const url = MO.receiptUrl + "?order_id=" + this.order.order_id;
      if (MO.pdfReady) {
        const res = await fetch(url + "&pdf=1", { headers: { "X-Requested-With": "fetch" }, credentials: "same-origin" }).catch(() => null);
        if (res && res.ok && (res.headers.get("Content-Type") || "").includes("application/pdf")) {
          const link = document.createElement("a");
          link.href = URL.createObjectURL(await res.blob());
          link.download = "GamingStore_" + this.order.ref + ".pdf";
          document.body.appendChild(link);
          link.click();
          link.remove();
          setTimeout(() => URL.revokeObjectURL(link.href), 1000);
          this.receiptBusy = false;
          return;
        }
      }
      const { data } = await GS.api(url, { method: "GET" });
      if (!data.ok) {
        this.receiptBusy = false;
        this.notice = { type: "error", text: data.error || "The receipt couldn’t be made. Please try again." };
        await this.$nextTick();
        this.$refs.notice.focus();
        return;
      }
      if (!document.getElementById("receiptCss")) {
        const css = document.createElement("link");
        css.id = "receiptCss";
        css.rel = "stylesheet";
        css.media = "print";
        css.href = MO.receiptCss;
        const ready = new Promise((done) => { css.onload = css.onerror = done; });
        document.head.appendChild(css);
        await ready;
      }
      document.getElementById("printArea")?.remove();
      const area = document.createElement("div");
      area.id = "printArea";
      area.innerHTML = data.html;
      area.querySelector(".receipt-paper").hidden = false;
      document.body.appendChild(area);
      document.body.classList.add("is-printing-receipt");
      const title = document.title;
      document.title = data.name;
      window.addEventListener("afterprint", () => {
        area.remove();
        document.body.classList.remove("is-printing-receipt");
        document.title = title;
        this.receiptBusy = false;
      }, { once: true });
      const images = [...area.querySelectorAll("img")].filter((img) => !img.complete);
      const loaded = images.map((img) => new Promise((done) => { img.onload = img.onerror = done; }));
      await Promise.race([Promise.all(loaded), new Promise((done) => setTimeout(done, 2000))]);
      window.print();
    },

    // the row, pill counts, processing and revenue after a change
    applyStatus(o, from, to) {
      o.status = to;
      if (this.view !== "list") return;
      this.counts[from] = Math.max(0, (this.counts[from] || 0) - 1);
      this.counts[to] = (this.counts[to] || 0) + 1;
      const inMonth = o.order_date >= this.clock.month_start && o.order_date < this.clock.month_end;
      if (to === "Cancelled" && from !== "Cancelled" && inMonth) {
        this.stats.revenue_month = Math.max(0, Math.round((this.stats.revenue_month - o.total) * 100) / 100);
      }
    },
  },
});

// Author: Faisal Abdulaziz Alhajri 
