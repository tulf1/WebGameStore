// coupons: the gift codes received from the partner store and the ones sent to it (read only)

const CP = GS.data("pageData");

GS.mount({
  data() {
    return {
      updated: CP.updated,
      partner: CP.partner,
      ordersUrl: CP.ordersUrl,
      received: CP.received || [],
      sent: CP.sent || [],
      tab: CP.tab === "sent" ? "sent" : "received",
      show: CP.show || "all",
      q: CP.q || "",
      receivedLabel: { active: "Active", used: "Used", expired: "Expired" },
      receivedBadge: { active: "is-active", used: "is-shipped", expired: "is-cancelled" },
      sentLabel: { pending: "Waiting to send", sent: "Sent", failed: "Failed", skipped: "Skipped" },
      sentBadge: { pending: "is-processing", sent: "is-active", failed: "is-cancelled", skipped: "is-shipped" },
    };
  },

  computed: {
    rc() {
      const n = (s) => this.received.filter((c) => c.state === s).length;
      return { active: n("active"), used: n("used"), expired: n("expired") };
    },
    sc() {
      const n = (s) => this.sent.filter((c) => c.state === s).length;
      return { sent: n("sent"), failed: n("failed"), pending: n("pending"), skipped: n("skipped") };
    },
    tabs() {
      return [
        { key: "received", label: "Received", count: this.received.length },
        { key: "sent", label: "Sent", count: this.sent.length },
      ];
    },
    rows() {
      return this.tab === "sent" ? this.sent : this.received;
    },
    showOptions() {
      const keys = this.tab === "sent"
        ? [["pending", "Waiting"], ["sent", "Sent"], ["failed", "Failed"], ["skipped", "Skipped"]]
        : [["active", "Active"], ["used", "Used"], ["expired", "Expired"]];
      return [{ key: "all", label: "All", count: this.rows.length }].concat(
        keys.map(([key, label]) => ({ key, label, count: this.rows.filter((c) => c.state === key).length }))
      );
    },
    shown() {
      const words = this.q.trim().toLowerCase().split(/\s+/).filter(Boolean);
      return this.rows.filter((c) => {
        if (this.show !== "all" && c.state !== this.show) return false;
        const text = [c.code, c.customer, c.email, c.order_ref, c.items, c.from].join(" ").toLowerCase();
        return words.every((w) => text.includes(w));
      });
    },
  },

  watch: {
    show() { this.saveUrl(); },
    q() { this.saveUrl(); },
  },

  methods: {
    setTab(key) {
      this.tab = key;
      this.show = "all";
      this.saveUrl();
    },
    // the page address with the tab, the filter and the search, so refresh and back keep them
    pageUrl() {
      const params = new URLSearchParams();
      if (this.tab !== "received") params.set("tab", this.tab);
      if (this.show !== "all") params.set("show", this.show);
      if (this.q.trim()) params.set("q", this.q.trim());
      const qs = params.toString();
      return CP.self + (qs ? "?" + qs : "");
    },
    saveUrl() {
      history.replaceState(null, "", this.pageUrl());
    },
  },
});
