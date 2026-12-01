// api log page js: the calls table with its filters, one call's popup, refresh and clean up through api_log_action.php,
// and the partner codes tab (send again, email again)
// Name : NASSER TURKI WAHBU

const AL = GS.data("pageData");

GS.mount({
  data() {
    return {
      rows: AL.rows || [],
      fileCount: AL.fileCount || 0,
      fileIsNewest: AL.fileIsNewest,
      logUser: AL.logUser || { ok: true, why: "" },
      importing: false,
      hasBodies: AL.hasBodies,
      days: AL.days || 7,
      updated: AL.updated,
      q: AL.q || "",
      service: AL.service || "",
      direction: "",
      result: "",
      loading: false,
      clearing: false,
      notice: null,
      call: null,        // the open popup: { base, loading, loadError, data }
      callModal: null,
      tab: AL.tab || "calls",
      partner: null,     // the partner tab, loaded when it opens
      periods: [{ days: 1, label: "24 hours" }, { days: 7, label: "7 days" }, { days: 30, label: "30 days" }],
    };
  },

  computed: {
    periodLabel() {
      return this.days === 1 ? "In the last 24 hours" : "In the last " + this.days + " days";
    },
    failed() {
      return this.rows.filter((r) => !r.ok).length;
    },
    averageMs() {
      return this.rows.length ? Math.round(this.rows.reduce((sum, r) => sum + r.ms, 0) / this.rows.length) : 0;
    },
    slowest() {
      return this.rows.reduce((max, r) => Math.max(max, r.ms), 0);
    },
    partnerIn() {
      return this.rows.filter((r) => r.service === "partner" && r.direction === "in").length;
    },
    partnerWaiting() {
      return this.partner ? this.partner.sent.filter((g) => g.status !== "sent" && !g.expired).length : 0;
    },
    serviceOptions() {
      const counts = { partner: 0 };   // partner always has a filter, even before its first call
      this.rows.forEach((r) => { counts[r.service] = (counts[r.service] || 0) + 1; });
      return [{ key: "", label: "All services", count: this.rows.length }]
        .concat(Object.keys(counts).sort().map((key) => ({ key, label: key, count: counts[key] })));
    },
    directionOptions() {
      const out = this.rows.filter((r) => r.direction === "out").length;
      return [
        { key: "", label: "Both ways", count: this.rows.length },
        { key: "out", label: "Sent by us", count: out },
        { key: "in", label: "Received", count: this.rows.length - out },
      ];
    },
    resultOptions() {
      return [
        { key: "", label: "All results", count: this.rows.length },
        { key: "ok", label: "OK", count: this.rows.length - this.failed },
        { key: "failed", label: "Failed", count: this.failed },
      ];
    },
    // the table after the filters and the search
    shown() {
      const words = this.q.trim().toLowerCase().split(/\s+/).filter(Boolean);
      return this.rows.filter((r) => {
        if (this.service && r.service !== this.service) return false;
        if (this.direction && r.direction !== this.direction) return false;
        if (this.result === "ok" && !r.ok) return false;
        if (this.result === "failed" && r.ok) return false;
        const text = [r.service, r.method, r.endpoint, r.detail, r.error, r.status, r.ip].join(" ").toLowerCase();
        return words.every((w) => text.includes(w));
      });
    },
  },

  mounted() {
    if (this.tab === "partner") this.loadPartner();
  },

  watch: {
    q() { this.saveUrl(); },
    service() { this.saveUrl(); },
  },

  methods: {
    // the page address keeps the period, service and search, so refresh and back keep them
    saveUrl() {
      const params = new URLSearchParams();
      if (this.tab === "partner") params.set("tab", "partner");
      if (this.days !== 7) params.set("days", this.days);
      if (this.service) params.set("service", this.service);
      if (this.q.trim()) params.set("q", this.q.trim());
      const qs = params.toString();
      history.replaceState(null, "", AL.self + (qs ? "?" + qs : ""));
    },
    pageNotice(type, text) {
      this.notice = { type, text };
      this.$nextTick(() => this.$refs.notice?.focus());
    },
    trapTab(e, ref) {
      GS.trapTab(e, this.$refs[ref]);
    },

    setTab(tab) {
      this.tab = tab;
      if (tab === "partner" && !this.partner) this.loadPartner();
      this.saveUrl();
    },
    async loadPartner() {
      this.loading = true;
      const { data } = await GS.api(AL.actionUrl + "?action=partner&days=" + this.days, { method: "GET" });
      this.loading = false;
      if (!data.ok) {
        this.pageNotice("error", data.error || "Could not load the partner codes. Please try again.");
        return;
      }
      data.sent.forEach((g) => { g.busy = ""; });
      this.partner = data;
    },
    partnerCount(status) {
      return this.partner.sent.filter((g) => g.status === status).length;
    },
    statusLabel(g) {
      if (g.expired && g.status !== "sent") return "Expired, not sent";
      return { sent: "Sent", pending: "Waiting", failed: "Failed", skipped: "Not sent (no address)" }[g.status] || g.status;
    },
    statusClass(g) {
      return g.status === "sent" ? "is-active" : g.status === "failed" || g.expired ? "is-cancelled" : "is-processing";
    },
    // send again goes through node like a new order; its answer shows after a few seconds
    async partnerAction(g, action) {
      g.busy = action;
      const { data } = await GS.api(AL.actionUrl, { body: { action, id: g.id } });
      if (!data.ok) {
        g.busy = "";
        this.pageNotice("error", data.error || "That didn't work. Please try again.");
        return;
      }
      this.pageNotice("success", data.message);
      setTimeout(() => this.loadPartner(), action === "partner_resend" ? 3000 : 0);
    },

    // loads a period again from the server
    async load(days) {
      this.loading = true;
      const { data } = await GS.api(AL.actionUrl + "?action=list&days=" + days, { method: "GET" });
      this.loading = false;
      if (!data.ok) {
        this.pageNotice("error", data.error || "Could not load the log. Please try again.");
        return;
      }
      Object.assign(this, { rows: data.rows, fileCount: data.fileCount, fileIsNewest: data.fileIsNewest, logUser: data.logUser,
        hasBodies: data.hasBodies, days: data.days, updated: data.updated });
      if (this.service && this.service !== "partner" && !this.rows.some((r) => r.service === this.service)) this.service = "";
      if (this.partner) this.loadPartner();
      this.saveUrl();
    },

    // the popup with what was sent and what came back
    async openRow(row, trigger) {
      if (this.call) return;
      this.call = { base: row, loading: true, loadError: "", data: null };
      this.callModal = GS.modal.open(() => this.closeRow(), trigger || document.activeElement);
      this.$nextTick(() => this.$refs.callTitle?.focus());
      const { data } = await GS.api(AL.actionUrl + "?action=row&id=" + encodeURIComponent(row.id), { method: "GET" });
      if (!this.call || this.call.base.id !== row.id) return;
      this.call.loading = false;
      if (!data.ok) {
        this.call.loadError = data.error || "Could not load this call.";
        return;
      }
      this.call.data = data.row;
    },
    closeRow() {
      if (!this.call) return;
      this.call = null;
      GS.modal.close(this.callModal);
      this.callModal = null;
    },

    // moves the calls node saved in api-log.jsonl into the table, then the file is empty
    async importFile() {
      this.importing = true;
      const { data } = await GS.api(AL.actionUrl, { body: { action: "import_file" } });
      this.importing = false;
      if (!data.ok) {
        this.pageNotice("error", data.error || "Could not move the calls. Please try again.");
        return;
      }
      await this.load(this.days);
      this.pageNotice("success", data.moved + " call" + (data.moved === 1 ? " was" : "s were") + " moved from api-log.jsonl into the table.");
    },

    // deletes old rows so the table doesn't grow forever
    async clearOld() {
      const sure = await confirmDialog({
        title: "Delete old calls?",
        message: "Every call older than 30 days is deleted from the api_log table. This can't be undone.",
        confirmLabel: "Delete", danger: true,
      });
      if (!sure) return;
      this.clearing = true;
      const { data } = await GS.api(AL.actionUrl, { body: { action: "clear_old" } });
      this.clearing = false;
      if (!data.ok) {
        this.pageNotice("error", data.error || "Could not delete the old calls. Please try again.");
        return;
      }
      this.pageNotice("success", data.deleted ? data.deleted + " old call" + (data.deleted === 1 ? " was" : "s were") + " deleted." : "There were no calls older than 30 days.");
      if (this.days === 30) this.load(30);
    },
  },
});
