// Author: Faisal Abdulaziz Alhajri 

const ROWS_STEP = 10;   // product rows shown at a time
const LOW_STOCK = 3;    // 3 copies or fewer is low stock

const MP = GS.data("pageData");
const MP_URL = "/GamingStore/frontend/admin/manage-products.php";
const COVER_HINT = "JPG, PNG or WebP, up to 2 MB. Leave empty to keep the current cover.";

// messages after save
const MP_MESSAGES = {
  updated: ["success", (label) => label + " was updated."],
  deleted: ["success", (label) => label + " was deleted. It no longer shows in the store; past orders still list it. Choose Status: Deleted to restore it."],
  restored: ["success", (label) => label + " was restored and is back in the store."],
  notfound: ["error", () => "That product doesn’t exist or was already deleted."],
  badaction: ["error", () => "That action isn’t allowed. Nothing was changed."],
  error: ["error", () => "Something went wrong on the server. Nothing was changed - please try again."],
};

// a dropdown that is about to leave the page
const dropDropdown = (select) => {
  if (!select || !select.tomselect) return;
  const ts = select.tomselect;
  ts.destroy();
  const i = dropdowns.indexOf(ts);
  if (i !== -1) dropdowns.splice(i, 1);
};

GS.mount({
  components: { "gs-shot-viewer": GS.shotViewer },
  data() {
    const f = MP.filters || {};
    return {
      data: MP,
      products: MP.products || [],
      filters: { q: f.q || "", platform: f.platform || "", genre: f.genre || "", condition: f.condition || "", stock: f.stock || "", status: f.status || "" },
      searchText: f.q || "",
      notice: null,
      highlightId: 0,
      edit: null,
      editNotice: "",
      coverPreview: null,
      coverHint: COVER_HINT,
      saving: false,
      filling: false,   // "Fill from IGDB" is running
      brokenShots: [],  // screenshots IGDB couldn't load, hidden in the edit popup
      shotsLoading: false,                  // "Get from IGDB" is running
      shotsMsg: { text: "", error: false }, // what it found
      videosLoading: false,
      videosMsg: { text: "", error: false },
      ratingsBusy: false,
      ratingsMsg: { text: "", error: false, warn: false, notes: [] },
      limit: ROWS_STEP,  // rows in the table, "Show more" adds 10
      restock: {},       // low stock rows: { id: { add, busy, error } }
      restockMsg: "",
    };
  },

  computed: {
    anyFilter() {
      return Object.values(this.filters).some((v) => v !== "");
    },
    catalogCount() {
      return this.products.filter((p) => !p.is_deleted).length;
    },
    // IGDB games without a developer or publisher, for the "Fill from IGDB" button
    missingCompanies() {
      return new Set(this.products.filter((p) => p.igdb_id && (!p.developer || !p.publisher || !p.release_date || !this.shotsOf(p).length
          || p.game_modes === null || p.player_perspectives === null || p.supporting_developers === null))
        .map((p) => p.igdb_id)).size;
    },
    // same where as the old sql
    shown() {
      const f = this.filters;
      const q = f.q.toLowerCase();
      return this.products.filter((p) =>
        (f.status === "all" || (f.status === "deleted" ? p.is_deleted : !p.is_deleted))
        && (q === "" || p.name.toLowerCase().includes(q) || p.platform.toLowerCase().includes(q)
            || (p.developer || "").toLowerCase().includes(q) || (p.publisher || "").toLowerCase().includes(q))
        && (f.platform === "" || p.platform === f.platform)
        && (f.genre === "" || p.genre_ids.includes(Number(f.genre)))
        && (f.condition === "" || p.condition_type === f.condition)
        && (f.stock !== "in" || p.stock > LOW_STOCK)
        && (f.stock !== "low" || (p.stock >= 1 && p.stock <= LOW_STOCK))
        && (f.stock !== "out" || p.stock === 0));
    },
    // the table shows the first rows, "Show more" the next ones
    tableRows() {
      return this.shown.slice(0, this.limit);
    },
    // games with 3 or fewer copies, sold out first
    lowStock() {
      return this.products.filter((p) => !p.is_deleted && p.stock <= LOW_STOCK)
        .sort((a, b) => a.stock - b.stock || a.name.localeCompare(b.name) || a.platform.localeCompare(b.platform));
    },
    returnQuery() {
      return new URLSearchParams(Object.entries(this.filters).filter(([, v]) => v !== "")).toString();
    },
  },

  watch: {
    // each low stock game gets its "add" box (5 copies by default)
    lowStock: {
      immediate: true,
      handler(list) {
        list.forEach((g) => {
          if (!this.restock[g.product_id]) this.restock[g.product_id] = { add: 5, busy: false, error: "" };
        });
      },
    },
    // a new search or filter starts at the first 10 rows again
    filters: {
      deep: true,
      handler() {
        this.limit = ROWS_STEP;
      },
    },
  },

  mounted() {
    document.querySelectorAll("#main select.mp-filter").forEach((select) => {
      initDropdown(select, { prefix: select.dataset.prefix, variant: "filter" });
    });

    // message from a no-js save, then the edit popup from ?edit=
    const url = new URL(window.location.href);
    const msgId = Number(url.searchParams.get("id") || 0);
    if (MP_MESSAGES[url.searchParams.get("msg")]) this.showNotice(url.searchParams.get("msg"), this.products.find((p) => p.product_id === msgId));
    const editRow = this.products.find((p) => p.product_id === Number(url.searchParams.get("edit") || 0) && !p.is_deleted);
    if (url.searchParams.has("edit") && !editRow && !this.notice) this.showNotice("notfound");
    if (url.searchParams.has("edit")) this.syncUrl();
    if (editRow) this.openEdit(editRow, null);
    else if (msgId) this.focusNotice(msgId);
  },

  methods: {
    label(row) {
      return row.name + " (" + row.platform + ", " + row.condition_type + ")";
    },

    showNotice(msg, row) {
      const [type, text] = MP_MESSAGES[msg] || MP_MESSAGES.error;
      this.notice = { type, text: text(row ? "“" + row.name + "” (" + row.platform + ")" : "The product") };
    },
    // notice first, then the changed row in the middle of the screen
    async focusNotice(id) {
      this.highlightId = id || 0;
      // the changed row is further down: show the table up to it
      const at = this.shown.findIndex((p) => p.product_id === id);
      if (at >= this.limit) this.limit = Math.ceil((at + 1) / ROWS_STEP) * ROWS_STEP;
      await this.$nextTick();
      if (this.$refs.notice) this.$refs.notice.focus({ preventScroll: true });
      const row = document.getElementById("product-" + id);
      if (row) row.scrollIntoView({ block: "center" });
    },

    // the next 10 rows, the focus goes to the first new one
    showMoreRows() {
      const first = this.limit;
      this.limit += ROWS_STEP;
      this.$nextTick(() => {
        const row = this.$refs.table && this.$refs.table.querySelectorAll("tbody tr")[first];
        const target = row && row.querySelector("a, button");
        if (target) target.focus();
      });
    },

    // low stock: adds copies, the game leaves the list once it has more than 3
    async addStock(g) {
      const r = this.restock[g.product_id];
      if (r.busy) return;
      const amount = Number(r.add);
      if (!Number.isInteger(amount) || amount < 1 || amount > 1000) {
        r.error = "Add between 1 and 1,000 copies.";
        return;
      }
      r.busy = true;
      r.error = "";
      const { ok, data } = await GS.api(this.data.restockUrl, { body: { product_id: g.product_id, amount } });
      r.busy = false;
      if (!ok) {
        r.error = data.error || "Something went wrong on the server. Please try again.";
        return;
      }
      g.stock = data.stock;   
      this.restockMsg = data.message;
    },

    // search + filters
    listUrl() {
      return MP_URL + (this.returnQuery ? "?" + this.returnQuery : "");
    },
    syncUrl() {
      window.history.replaceState(null, "", this.listUrl());
    },
    applyFilters() {
      const input = this.$refs.searchInput;
      if (!validateSearchQuery(input, 100, 0)) {
        input.focus();
        return;
      }
      this.filters.q = this.searchText.trim();
      this.syncUrl();
    },
    clearFilters() {
      Object.assign(this.filters, { q: "", platform: "", genre: "", condition: "", stock: "", status: "" });
      this.searchText = "";
      clearFieldError(this.$refs.searchInput);
      this.syncUrl();
      this.$nextTick(refreshDropdowns);
    },

    // delete or restore after the confirm popup
    async changeStatus(row, action) {
      const ask = action === "delete"
        ? { title: "Delete this product?", message: "“" + this.label(row) + "” will be hidden from the store. Past orders keep it, and you can restore it later from Status: Deleted.", confirmLabel: "Delete", danger: true }
        : { title: "Restore this product?", message: "“" + this.label(row) + "” will show in the store again.", confirmLabel: "Restore" };
      if (!(await confirmDialog(ask))) return;
      const { ok, data } = await GS.api(MP.actionUrl, { body: { action, product_id: row.product_id, return: this.returnQuery } });
      if (ok) row.is_deleted = action === "delete" ? 1 : 0;
      this.showNotice(data.msg || "error", row);
      this.focusNotice(ok ? row.product_id : 0);
    },

    // gets the developer and publisher from IGDB for the games that miss them
    async fillCompanies() {
      if (this.filling) return;
      this.filling = true;
      const { ok, data } = await GS.api(this.data.companiesUrl, { body: new URLSearchParams() });
      this.filling = false;
      // rows that changed, even when a later batch failed
      (data.updated || []).forEach((u) => {
        const row = this.products.find((p) => p.product_id === u.product_id);
        if (row) Object.assign(row, { developer: u.developer, publisher: u.publisher, release_date: u.release_date,
          supporting_developers: u.supporting_developers, game_modes: u.game_modes, player_perspectives: u.player_perspectives });
      });
      Object.assign(this.data.screenshots, data.screenshots || {});   // new screenshots for the edit popup
      this.notice = { type: ok ? "success" : "error", text: data.message || data.error || "Something went wrong on the server. Please try again." };
      this.$nextTick(() => this.$refs.notice && this.$refs.notice.focus());
    },

    // the game's screenshots on IGDB now: old choices stay, new ones come in shown, saved with Save
    async loadShotsFromIgdb() {
      if (this.shotsLoading || !this.edit.igdb_id) return;
      const igdbId = this.edit.igdb_id;
      this.shotsLoading = true;
      this.shotsMsg = { text: "", error: false };
      const { ok, data } = await GS.api(this.data.shotsUrl + "?igdb_id=" + encodeURIComponent(igdbId), { method: "GET" });
      this.shotsLoading = false;
      if (!this.edit || this.edit.igdb_id !== igdbId) return;   // the popup was closed or changed meanwhile
      if (!ok) {
        this.shotsMsg = { text: data.error || "Something went wrong on the server. Please try again.", error: true };
        return;
      }
      const list = data.screenshots || [];
      if (!list.length) {
        this.shotsMsg = { text: data.message || "IGDB has no screenshots for this game.", error: false };
        return;
      }
      const before = this.edit.shots;
      const added = list.filter((id) => !before.includes(id)).length;
      const removed = before.filter((id) => !list.includes(id)).length;
      this.edit.shotsShown = list.filter((id) => !before.includes(id) || this.edit.shotsShown.includes(id));
      this.edit.shots = list;
      this.edit.shotsDirty = true;
      this.brokenShots = [];
      this.shotsMsg = {
        text: `${list.length} screenshot${list.length === 1 ? "" : "s"} from IGDB` + (added ? `, ${added} new` : "")
          + (removed ? `, ${removed} no longer on IGDB` : "") + ". Press Save to keep them.",
        error: false,
      };
    },
    // the game's trailers on IGDB now: old choices stay, new ones come in hidden, saved with Save
    async loadVideosFromIgdb() {
      if (this.videosLoading || !this.edit.igdb_id) return;
      const igdbId = this.edit.igdb_id;
      this.videosLoading = true;
      this.videosMsg = { text: "", error: false };
      const { ok, data } = await GS.api(this.data.shotsUrl + "?igdb_id=" + encodeURIComponent(igdbId), { method: "GET" });
      this.videosLoading = false;
      if (!this.edit || this.edit.igdb_id !== igdbId) return;
      if (!ok) {
        this.videosMsg = { text: data.error || "Something went wrong on the server. Please try again.", error: true };
        return;
      }
      const list = data.videos || [];
      if (!list.length) {
        this.videosMsg = { text: data.videos_note || "IGDB has no trailers for this game.", error: Boolean(data.videos_note) };
        return;
      }
      const before = this.edit.videos.map((v) => v.id);
      this.edit.videosShown = this.edit.videosShown.filter((id) => list.some((v) => v.id === id));
      if (!before.length) this.edit.videosShown = list.slice(0, 3).map((v) => v.id);
      this.edit.videos = list;
      this.edit.videosDirty = true;
      this.videosMsg = { text: `${list.length} trailer${list.length === 1 ? "" : "s"} from IGDB. Press Save to keep them.`, error: false };
    },
    toggleAllVideos() {
      this.edit.videosShown = this.edit.videosShown.length === this.edit.videos.length ? [] : this.edit.videos.map((v) => v.id);
      this.edit.videosDirty = true;
    },

    // "https://opencritic.com/game/1548/god-of-war" or "1548" -> "1548"
    idFromLink(text, pattern) {
      const match = String(text || "").match(pattern) || String(text || "").match(/^(\d{1,10})$/);
      return match ? match[1] : "";
    },

    // gets the critic and player ratings again, saved at once
    async refreshRatings() {
      if (this.ratingsBusy || !this.edit.igdb_id) return;
      const igdbId = this.edit.igdb_id;
      const body = { igdb_id: igdbId };
      const oc = this.idFromLink(this.edit.ocInput, /opencritic\.com\/game\/(\d+)/);
      const steam = this.idFromLink(this.edit.steamInput, /steampowered\.com\/app\/(\d+)/);
      if ((this.edit.ocInput && !oc) || (this.edit.steamInput && !steam)) {
        this.ratingsMsg = { text: "Paste the game's OpenCritic or Steam link, or only its number.", error: true, warn: false, notes: [] };
        return;
      }
      if (oc) body.opencritic_id = oc;
      if (steam) body.steam_appid = steam;
      this.ratingsBusy = true;
      this.ratingsMsg = { text: "", error: false, warn: false, notes: [] };
      const { ok, data } = await GS.api(this.data.ratingsUrl, { body });
      this.ratingsBusy = false;
      if (!ok) {
        this.ratingsMsg = { text: data.error || "Something went wrong on the server. Please try again.", error: true, warn: false, notes: [] };
        return;
      }
      this.data.ratings[igdbId] = data.ratings;
      if (this.edit && this.edit.igdb_id === igdbId) {
        this.edit.ratings = data.ratings;
        this.edit.ocInput = "";
        this.edit.steamInput = "";
      }
      this.ratingsMsg = GS.ratingsMessage(data.notes);
    },

    toggleAllShots() {
      this.edit.shotsShown = this.edit.shotsShown.length === this.edit.shots.length ? [] : [...this.edit.shots];
      this.edit.shotsDirty = true;
    },

    // a game's IGDB screenshots ([] for a game added by hand)
    shotsOf(row) {
      return (row && row.igdb_id && this.data.screenshots[row.igdb_id]) || [];
    },

    // edit popup
    openEdit(row, trigger) {
      this.edit = {
        ...row,
        price: String(row.price),
        stock: String(row.stock),
        age_rating: row.age_rating || "",
        genres: row.genre_ids.map(String),
        originalName: row.name,
        originalPlatform: row.platform,
        shots: this.shotsOf(row).map((s) => s.id),                              // the screenshot codes in the popup
        shotsShown: this.shotsOf(row).filter((s) => s.shown).map((s) => s.id),   // the ticked ones
        shotsDirty: false,                                                      // sent with Save only when changed
        videos: ((row.igdb_id && this.data.videos[row.igdb_id]) || []).map((v) => ({ id: v.id, name: v.name })),
        videosShown: ((row.igdb_id && this.data.videos[row.igdb_id]) || []).filter((v) => v.shown).map((v) => v.id),
        videosDirty: false,
        ratings: (row.igdb_id && this.data.ratings[row.igdb_id]) || null,
        ocInput: "",
        steamInput: "",
      };
      this.videosMsg = { text: "", error: false };
      this.ratingsMsg = { text: "", error: false, warn: false, notes: [] };
      this.brokenShots = [];
      this.shotsMsg = { text: "", error: false };
      this.editNotice = "";
      this.coverPreview = null;
      this.coverHint = COVER_HINT;
      if (this.editModal) GS.modal.close(this.editModal, false);
      this.editModal = GS.modal.open(() => this.closeEdit(), trigger);
      this.$nextTick(() => {
        initDropdown(this.$refs.editPlatform);
        initDropdown(this.$refs.editAge);
        this.$refs.editTitle.focus();
      });
    },
    closeEdit() {
      if (!this.edit) return;
      dropDropdown(this.$refs.editPlatform);
      dropDropdown(this.$refs.editAge);
      if (this.coverPreview) URL.revokeObjectURL(this.coverPreview);
      this.coverPreview = null;
      this.edit = null;
      GS.modal.close(this.editModal);
      this.editModal = null;
    },
    trapTab(e) {
      if (e.key !== "Tab") return;
      const dialog = this.$refs.editDialog;
      const focusable = [...dialog.querySelectorAll('a[href], button:not([disabled]), input:not([type="hidden"]):not([tabindex="-1"]), textarea, [tabindex="0"]')]
        .filter((el) => el.offsetParent !== null || el.classList.contains("ap-file"));
      GS.trapTab(e, dialog, focusable);
    },

    handleCover() {
      const input = this.$refs.editCover;
      const file = input.files && input.files[0];
      if (!file) {
        this.resetCover();
        return true;
      }
      if (!validateImageFile(input)) {
        this.resetCover(false);
        return false;
      }
      if (this.coverPreview) URL.revokeObjectURL(this.coverPreview);
      this.coverPreview = URL.createObjectURL(file);
      this.coverHint = `New cover: ${file.name} - saved when you press Save changes.`;
      return true;
    },
    resetCover(clearError = true) {
      if (this.coverPreview) URL.revokeObjectURL(this.coverPreview);
      this.coverPreview = null;
      this.coverHint = COVER_HINT;
      if (clearError) clearFieldError(this.$refs.editCover);
    },
    keepCover() {
      this.$refs.editCover.value = "";
      this.resetCover();
      this.$refs.editCover.focus();
    },

    // check form
    validateEdit() {
      const r = this.$refs;
      const invalid = [];

      if (!validateProductName(r.editName)) invalid.push(r.editName);

      if (!validateChoice(r.editPlatform, "Choose a platform.")) invalid.push(r.editPlatform);

      if (!validateChoice(r.editAge, "Choose the store age rating.")) invalid.push(r.editAge);

      if (!this.edit.condition_type) {
        showFieldError(r.editConditionGroup, "Choose a condition.");
        invalid.push(r.editConditionGroup.querySelector("input"));
      } else clearFieldError(r.editConditionGroup);

      if (!validatePrice(r.editPrice)) invalid.push(r.editPrice);
      if (this.edit.condition_type !== "Digital" && !validateStock(r.editStock)) invalid.push(r.editStock);

      if (!validateDescription(r.editDescription)) invalid.push(r.editDescription);

      if (!this.handleCover()) invalid.push(r.editCover);

      if (invalid.length) {
        this.editNotice = `Please fix ${invalid.length} field${invalid.length === 1 ? "" : "s"} before saving.`;
        focusField(invalid[0]);
        return false;
      }
      this.editNotice = "";
      return true;
    },

    async saveEdit() {
      if (this.saving || !this.validateEdit()) return;
      this.saving = true;
      const { ok, status, data } = await GS.api(MP.actionUrl, { body: new FormData(this.$refs.editForm) });
      this.saving = false;

      if (ok && data.product) {
        // the screenshot choice is shared by the game's other platforms too
        if (this.edit.shotsDirty && this.edit.igdb_id) {
          this.data.screenshots[this.edit.igdb_id] = this.edit.shots.map((id) => ({ id, shown: this.edit.shotsShown.includes(id) }));
        }
        if (this.edit.videosDirty && this.edit.igdb_id) {
          this.data.videos[this.edit.igdb_id] = this.edit.videos.map((v) => ({ ...v, shown: this.edit.videosShown.includes(v.id) }));
        }
        const i = this.products.findIndex((p) => p.product_id === data.product.product_id);
        if (i !== -1) this.products.splice(i, 1, data.product);
        this.closeEdit();
        this.showNotice("updated", data.product);
        this.focusNotice(data.product.product_id);
        return;
      }
      if (status === 422) {
        const r = this.$refs;
        const fields = data.fields || {};
        const map = {
          name: r.editName, platform: r.editPlatform, age_rating: r.editAge, condition_type: r.editConditionGroup,
          price: r.editPrice, stock: r.editStock, genres: r.editGenreGroup, description: r.editDescription, cover: r.editCover,
          developer: r.editDeveloper, publisher: r.editPublisher, release_date: r.editReleaseDate,
          supporting_developers: r.editSupporting, game_modes: r.editModes, player_perspectives: r.editPerspectives,
        };
        Object.entries(fields).forEach(([field, message]) => map[field] && showFieldError(map[field], message));
        const count = Object.keys(fields).filter((k) => k !== "_form").length;
        this.editNotice = fields._form || `Please fix ${count} field${count === 1 ? "" : "s"} before saving.`;
        const first = this.$refs.editForm.querySelector('[aria-invalid="true"]');
        if (first) focusField(first.tagName === "FIELDSET" ? first.querySelector("input") : first);
        return;
      }
      this.closeEdit();
      this.showNotice(data.msg || "error");
      this.focusNotice(0);
    },
  },
});

// Author: Faisal Abdulaziz Alhajri 
