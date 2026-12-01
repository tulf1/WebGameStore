// Author: Rakan Tawfiq 

const RC = GS.data("pageData");

GS.mount({
  data() {
    return {
      products: RC.products || [],
      addUrl: RC.addUrl,
      ordersUrl: RC.ordersUrl,
      maxAdd: RC.maxAdd,
      selectedId: 0,
      codes: [],
      newCodes: "",
      show: "all",
      loading: false,
      busy: false,
      notice: null,
    };
  },

  computed: {
    selected() {
      return this.products.find((p) => p.product_id === this.selectedId) || null;
    },
    totals() {
      return this.products.reduce((t, p) => ({ available: t.available + p.available, sold: t.sold + p.sold }), { available: 0, sold: 0 });
    },
    outOfCodes() {
      return this.products.filter((p) => !p.is_deleted && p.available === 0).length;
    },
    showOptions() {
      const sold = this.codes.filter((c) => c.sold).length;
      return [
        { key: "all", label: "All", count: this.codes.length },
        { key: "sale", label: "For sale", count: this.codes.length - sold },
        { key: "sold", label: "Sold", count: sold },
      ];
    },
    shownCodes() {
      if (this.show === "sale") return this.codes.filter((c) => !c.sold);
      if (this.show === "sold") return this.codes.filter((c) => c.sold);
      return this.codes;
    },
  },

  mounted() {
    const first = this.products.find((p) => p.product_id === RC.selected);
    if (first) this.open(first);
  },

  methods: {
    pageNotice(type, text) {
      this.notice = { type, text };
      this.$nextTick(() => this.$refs.notice?.focus());
    },
    shortDate(value) {
      if (!value) return "-";
      const d = new Date(String(value).replace(" ", "T"));
      return isNaN(d) ? value : d.toLocaleDateString("en-GB", { day: "numeric", month: "short", year: "numeric" });
    },
    useReply(data) {
      this.codes = data.codes || [];
      const p = this.selected;
      if (p) Object.assign(p, { available: data.available, sold: data.sold });
    },
    async send(body) {
      this.busy = true;
      const { data } = await GS.api(RC.actionUrl, { body: { product_id: this.selectedId, ...body } });
      this.busy = false;
      return data;
    },

    async open(product) {
      this.selectedId = product.product_id;
      this.codes = [];
      this.newCodes = "";
      this.show = "all";
      this.notice = null;
      history.replaceState(null, "", RC.self + "?product=" + product.product_id);
      this.loading = true;
      const data = await this.send({ action: "list" });
      this.loading = false;
      if (!data.ok) {
        this.pageNotice("error", data.error || "The codes could not be loaded.");
        return;
      }
      this.useReply(data);
      this.$nextTick(() => {
        this.$refs.panel?.scrollIntoView({ behavior: "smooth", block: "start" });
        this.$refs.panelTitle?.focus({ preventScroll: true });
      });
    },

    randomCode(platform) {
      const letters = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
      const shape = platform === "PC" ? [5, 3] : platform.startsWith("Xbox") ? [5, 5] : platform.startsWith("PS") ? [4, 3] : [4, 4];
      const bytes = crypto.getRandomValues(new Uint8Array(shape[0] * shape[1]));
      const chars = [...bytes].map((b) => letters[b % letters.length]).join("");
      return Array.from({ length: shape[1] }, (_, i) => chars.slice(i * shape[0], (i + 1) * shape[0])).join("-");
    },
    fillTestCodes() {
      const made = Array.from({ length: 5 }, () => this.randomCode(this.selected.platform));
      this.newCodes = (this.newCodes.trim() ? this.newCodes.trim() + "\n" : "") + made.join("\n");
      clearFieldError(this.$refs.newCodes);
      this.$refs.newCodes.focus();
    },

    async addCodes() {
      const box = this.$refs.newCodes;
      if (!validateRequired(box, "Paste at least one code, one per line.")) {
        box.focus();
        return;
      }
      const data = await this.send({ action: "add", codes: this.newCodes });
      if (!data.ok) {
        if (data.field === "codes") {
          showFieldError(box, data.error);
          box.focus();
        } else {
          this.pageNotice("error", data.error || "Nothing was added.");
        }
        return;
      }
      this.useReply(data);
      this.newCodes = "";
      this.show = "all";
      showToast(data.message);
    },

    async removeCode(code) {
      const yes = await confirmDialog({
        title: "Remove this code?",
        message: code.code + " is removed from " + this.selected.name + " (" + this.selected.platform + ") and can't be sold.",
        confirmLabel: "Remove code",
        danger: true,
      });
      if (!yes) return;
      const data = await this.send({ action: "delete", code_id: code.id });
      if (!data.ok) {
        this.pageNotice("error", data.error || "Nothing was changed.");
        return;
      }
      this.useReply(data);
      showToast(data.message);
    },
  },
});
