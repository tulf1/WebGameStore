// Author: Faisal Abdulaziz Alhajri 

const RECENT_EVERY = 20000;   // recent orders: ask the server again every 20 seconds

// the page is drawn by vue, then the charts get their tooltips and pickers
GS.mount({
  data() {
    const d = GS.data("pageData");
    // export popup: the pipeline's quarter and orders are picked when it opens
    return {
      d,
      ex: { open: false, period: d.export.period, chosen: ["orders"], error: "", busy: false },
      platPeriod: "year",   // sales by platform: month, quarter, year or all
      newIds: [],           // recent orders that just came in, shown lit for a moment
      recentTimer: 0,
    };
  },
  computed: {
    // the sales by platform numbers for the picked period
    plat() {
      return this.d.platformPeriods[this.platPeriod];
    },
    exPeriod() {
      return this.d.export.periods.find((p) => p.key === this.ex.period) || null;
    },
    // "4 orders in Quarter 4 2026" under the period
    periodNote() {
      const p = this.exPeriod;
      if (!p) return "";
      return p.count === 0 ? `No orders in ${p.label}.` : `${p.count} order${p.count === 1 ? "" : "s"} in ${p.label}.`;
    },
    allChosen() {
      return this.ex.chosen.length === this.d.export.sets.length;
    },
  },
  mounted() {
    // recent orders: ask again every 20 seconds, when the tab comes back and when the page comes back from the back button
    this.recentTimer = setInterval(() => this.loadRecent(), RECENT_EVERY);
    this.onVisible = () => { if (!document.hidden) this.loadRecent(); };
    document.addEventListener("visibilitychange", this.onVisible);
    window.addEventListener("pageshow", this.onVisible);
    this.$nextTick(() => {
      initChartTooltips();
      initPipelinePicker();
    });
  },
  beforeUnmount() {
    clearInterval(this.recentTimer);
    document.removeEventListener("visibilitychange", this.onVisible);
    window.removeEventListener("pageshow", this.onVisible);
  },
  methods: {
    // the newest orders from the server (skipped while the tab is hidden), new ones light up
    async loadRecent() {
      if (document.hidden) return;
      const { ok, data } = await GS.api(this.d.recentUrl, { method: "GET" }).catch(() => ({ ok: false }));
      if (!ok || !Array.isArray(data.recent)) return;   // try again next time
      const before = this.d.recent.map((o) => o.order_id);
      this.newIds = before.length ? data.recent.map((o) => o.order_id).filter((id) => !before.includes(id)) : [];
      this.d.recent = data.recent;
      if (this.newIds.length) setTimeout(() => (this.newIds = []), 4000);
    },
    // recent orders: click a row = the order popup (the links and the view button open it too)
    rowClick(o, e) {
      if (e.target.closest("a, button")) return;
      openOrderModal(this.d.ordersUrl + "?order_id=" + o.order_id);
    },
    openExport(e) {
      if (this.ex.open) return;
      this.ex.error = "";
      this.ex.open = true;
      this.exModal = GS.modal.open(() => this.closeExport(), e.currentTarget);
      this.$nextTick(() => this.$refs.exPeriod.focus());
    },
    closeExport() {
      const ex = this.ex;
      if (!ex.open || ex.busy) return;
      ex.open = false;
      GS.modal.close(this.exModal);
      this.exModal = null;
    },
    // tab stays inside the popup
    exportTab(e) {
      GS.trapTab(e, this.$refs.exDialog);
    },
    toggleAllSets() {
      this.ex.chosen = this.allChosen ? [] : this.d.export.sets.map((s) => s.key);
      this.ex.error = "";
    },

    // checks the choices, then gets the file with fetch so an error shows in the popup instead of a blank page
    async downloadExport() {
      const ex = this.ex;
      if (ex.busy) return;
      const period = this.exPeriod;
      if (!period) {
        ex.error = "Choose a period to export.";
        this.$refs.exPeriod.focus();
        return;
      }
      if (!ex.chosen.length) {
        ex.error = "Choose at least one kind of data to export.";
        return;
      }
      // products is the whole store, everything else needs orders in the period
      if (period.count === 0 && !ex.chosen.includes("products")) {
        ex.error = `There are no orders in ${period.label}, so there is nothing to export. Pick another period or Products & Stock.`;
        return;
      }

      const url = new URL(this.d.export.url, window.location.href);
      url.searchParams.set("period", ex.period);
      // keep the list's order, not the click order
      this.d.export.sets.filter((s) => ex.chosen.includes(s.key)).forEach((s) => url.searchParams.append("data[]", s.key));

      ex.busy = true;
      ex.error = "";
      try {
        const res = await fetch(url, { headers: { "X-Requested-With": "fetch" }, credentials: "same-origin" });
        const type = res.headers.get("Content-Type") || "";
        if (!res.ok || !type.includes("text/csv")) {
          const reply = type.includes("json") ? await res.json().catch(() => null) : null;
          if (res.status === 401) throw new Error("Your login has ended. Please log in again, then export.");
          throw new Error((reply && reply.error) || "The export failed. Please try again.");
        }
        const blob = await res.blob();
        const match = (res.headers.get("Content-Disposition") || "").match(/filename="([^"]+)"/);
        const name = match ? match[1] : "GamingStore-export.csv";

        // a hidden link starts the download with the file's name
        const link = document.createElement("a");
        link.href = URL.createObjectURL(blob);
        link.download = name;
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);

        ex.busy = false;
        this.closeExport();
        showToast(`Downloaded ${name}.`, false, 5000);
      } catch (err) {
        // fetch itself fails with a TypeError when the server can't be reached
        ex.error = err instanceof TypeError ? "Couldn't reach the server. Check your connection and try again." : err.message;
      } finally {
        ex.busy = false;
      }
    },
  },
});

// tooltips
function initChartTooltips() {
  const targets = document.querySelectorAll(".db-bar-col[data-tip], .db-hit[data-tip]");
  if (!targets.length) return;

  const tip = document.createElement("div");
  tip.className = "db-tooltip";
  tip.id = "chartTooltip";
  tip.setAttribute("role", "tooltip");
  tip.hidden = true;
  document.body.append(tip);
  let current = null;
  let releaseEsc = null;

  function fill(text) {
    tip.replaceChildren();
    text.split("\n").forEach((line, i) => {
      const el = document.createElement(i === 0 ? "strong" : "span");
      el.textContent = line;
      tip.append(el);
    });
  }

  function place(el) {
    const box = el.getBoundingClientRect();
    const tw = tip.offsetWidth;
    const th = tip.offsetHeight;
    let left = box.left + box.width / 2 - tw / 2;
    left = Math.max(8, Math.min(left, window.innerWidth - tw - 8));
    let top = box.top - th - 10;
    if (top < 8) top = box.bottom + 10;
    tip.style.left = left + window.scrollX + "px";
    tip.style.top = top + window.scrollY + "px";
  }

  function show(el) {
    if (current && current !== el) current.classList.remove("is-hover");
    current = el;
    el.classList.add("is-hover");
    fill(el.dataset.tip);
    tip.hidden = false;
    if (!releaseEsc) releaseEsc = onEscape(() => hide());
    place(el);
    el.setAttribute("aria-describedby", tip.id);
  }

  function hide(el) {
    if (el && el !== current) return;
    tip.hidden = true;
    if (releaseEsc) releaseEsc();
    releaseEsc = null;
    if (current) {
      current.classList.remove("is-hover");
      current.removeAttribute("aria-describedby");
    }
    current = null;
  }

  targets.forEach((el) => {
    el.addEventListener("mouseenter", () => show(el));
    el.addEventListener("mouseleave", () => hide(el));
    el.addEventListener("focus", () => show(el));
    el.addEventListener("blur", () => hide(el));
    el.addEventListener("click", () => show(el));
  });
  document.addEventListener("click", (e) => {
    if (current && !current.contains(e.target)) hide();
  });
  window.addEventListener("resize", () => current && place(current));
}

// quarter button
function initPipelinePicker() {
  const form = document.getElementById("pipeForm");
  const select = document.getElementById("pipePeriod");
  if (!form || !select) return;
  initDropdown(select, { variant: "period" });
  select.addEventListener("change", () => {
    const url = new URL(form.action, window.location.href);
    new FormData(form).forEach((value, key) => url.searchParams.set(key, value));
    url.hash = "pipeHeading";
    window.location.href = url.toString();
  });
}

// Author: Faisal Abdulaziz Alhajri 
