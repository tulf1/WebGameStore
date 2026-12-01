// add prodcut page js to display etc
// Connects to the local Node IGDB service for game search/auto-fill and saves products to PHP
// Name : NASSER TURKI WAHBU 

GS.mount({
  components: { "gs-shot-viewer": GS.shotViewer },
  data() {
    return {
      data: GS.data("pageData"),
      // Search
      query: "",
      results: [],
      lastQuery: "",
      nextOffset: 0,
      searchMode: "contains",
      hasMore: false,
      showResults: false,
      resultsNote: "",
      searchStatus: "",
      searchError: "",
      busy: "",
      searchId: 0,
      batchStart: 0,
      filtersOpen: false,
      filters: { platform: "", genre: "", type: "", gmode: "", company: "", from: "", to: "", upcoming: false, sort: "best" },
      lastParams: "",
      lastFilterText: "",
      lastCompany: "",
      filterError: "",
      // Product form
      formOpen: false,
      selected: null,
      formHeading: "Selected game",
      formModeNote: "",
      formMessage: "",
      saved: null,
      ratingsMsg: null,
      platformList: [],
      shots: [],        // the IGDB game's screenshot codes
      shotsShown: [],   // the ones ticked to show
      videos: [],       // the IGDB game's trailers [{ id, name }]
      videosShown: [],  // the ids ticked to show
      platformHint: "",
      form: { name: "", platforms: [], genres: [], description: "", developer: "", publisher: "", supporting: "", modes: "", perspectives: "",
        releaseDate: "", price: "", stock: "", condition: "", age: "" },
      perPlatform: {},   // 2 or more platforms ticked: { PS5: { price, stock }, one row each
      conditionDisabled: {},
      conditionLocked: false,
      conditionHint: "",
      coverSrc: "",
      coverAlt: "No cover chosen yet",
      coverFileName: "",
      uploadUrl: null,
      dragging: false,
      saving: false,
    };
  },

  computed: {
    filterCount() {
      const f = this.filters;
      return [f.platform, f.genre, f.type, f.gmode, f.company.trim(), f.upcoming || f.from || f.to].filter(Boolean).length;
    },
    igdbDates() {
      if (!this.selected) return [];
      return this.platformList.filter((p) => this.form.platforms.includes(p.value) && p.iso).map((p) => p.value + " · " + p.release);
    },
    noDatePlatforms() {
      return this.platformList.filter((p) => this.form.platforms.includes(p.value) && !(this.selected && p.iso)).map((p) => p.value);
    },
    // a manual game always gets the box
    needsReleaseBox() {
      return !this.selected || this.noDatePlatforms.length > 0;
    },
    // the ticked platforms in the order of the buttons
    tickedNames() {
      return this.platformList.filter((p) => this.form.platforms.includes(p.value)).map((p) => p.value);
    },
    // 2 or more platforms: a price and a stock for each one instead of one for all
    multiPrice() {
      return this.tickedNames.length > 1;
    },
  },

  watch: {
    filterCount(n) {
      if (n && isBlank(this.query)) clearFieldError(this.$refs.queryInput);
    },
    "form.name"() {
      this.updateCoverAlt();
    },
    // a newly ticked platform starts with the price and stock already typed
    // going back to one platform keeps that platform's price and stock in the one box
    tickedNames(names, before) {
      const start = (before.length > 1 && this.perPlatform[before[0]]) || { price: this.form.price, stock: this.form.stock, condition: this.form.condition };
      const rows = {};
      names.forEach((p) => {
        rows[p] = { ...(this.perPlatform[p] || start) };
        rows[p].condition = this.defaultCondition(p, rows[p].condition);
      });
      if (names.length === 1 && before.length > 1 && this.perPlatform[names[0]]) {
        Object.assign(this.form, { price: this.perPlatform[names[0]].price, stock: this.perPlatform[names[0]].stock,
          condition: this.perPlatform[names[0]].condition });
      }
      this.perPlatform = rows;
      this.$nextTick(() => this.applyConditionRules());
    },
  },

  mounted() {
    this.coverSrc = this.data.placeholderCover;
    initDropdown(this.$refs.ageSelect);
    initDropdown(this.$refs.genreSelect, { multiple: true, placeholder: "Add genres…" });
    ["filterPlatform", "filterGenre", "filterType", "filterMode", "filterSort"].forEach((ref) => initDropdown(this.$refs[ref]));
  },

  methods: {

    // if an image fails to load
    coverFallback(e) {
      const img = e.target;
      if (!img.src.includes(this.data.placeholderCover.split("?")[0])) img.src = this.data.placeholderCover;
      else img.classList.add("is-missing", "is-loaded");
    },
    coverLoaded(e) {
      e.target.classList.remove("is-missing");
      e.target.classList.add("is-loaded");
    },

    // empties the search box and the results
    clearSearch() {
      Object.assign(this, { query: "", results: [], lastQuery: "", showResults: false, hasMore: false, searchError: "", resultsNote: "",
        lastParams: "", lastFilterText: "", lastCompany: "" });
      this.searchStatus = "Search cleared.";
      clearFieldError(this.$refs.queryInput);
      this.$refs.queryInput.focus();
    },
    // copies the first row's price and stock to every platform
    copyFirstRow() {
      const first = this.perPlatform[this.tickedNames[0]];
      if (!first) return;
      this.tickedNames.forEach((p) => {
        const allowed = this.conditionsFor(p);
        this.perPlatform[p] = { ...first, condition: allowed.includes(first.condition) ? first.condition : this.perPlatform[p].condition };
      });
      this.$refs.form.querySelectorAll(".ap-pp-input").forEach((el) => clearFieldError(el));
    },

    // IGDB search
    clearIfFilled(e) {
      if (!isBlank(e.target.value)) clearFieldError(e.target);
    },
    // Validates the search box
    onSearch() {
      const box = this.$refs.queryInput;
      if (isBlank(box.value) && !this.filterCount) {
        showFieldError(box, "Type a game name or choose a filter.");
        box.focus();
        return;
      }
      if (!isBlank(box.value) && !validateSearchQuery(box, 100, 2)) {
        box.focus();
        return;
      }
      clearFieldError(box);
      if (!this.checkFilters()) return;
      this.runSearch(false);
    },

    clearYearErrors() {
      clearFieldError(this.$refs.filterFrom);
      clearFieldError(this.$refs.filterTo);
    },
    clearFilters() {
      this.filters = { platform: "", genre: "", type: "", gmode: "", company: "", from: "", to: "", upcoming: false, sort: "best" };
      this.filterError = "";
      clearFieldError(this.$refs.filterCompany);
      this.clearYearErrors();
      this.$nextTick(() => {
        refreshDropdowns();
        focusField(this.$refs.filterPlatform);
      });
      this.searchStatus = "Filters cleared.";
    },
    checkFilters() {
      const f = this.filters;
      const bad = [];
      this.filterError = "";
      const company = f.company.trim();
      if (company !== "" && company.length < 2) {
        showFieldError(this.$refs.filterCompany, "Type at least 2 characters.");
        bad.push(this.$refs.filterCompany);
      }
      if (!f.upcoming) {
        const max = this.data.maxYear;
        [this.$refs.filterFrom, this.$refs.filterTo].forEach((input) => {
          const year = input.value.trim();
          if (year !== "" && (!/^\d{4}$/.test(year) || Number(year) < 1970 || Number(year) > max)) {
            showFieldError(input, "Type a year from 1970 to " + max + ".");
            bad.push(input);
          }
        });
        if (!bad.length && f.from && f.to && Number(f.from) > Number(f.to)) {
          showFieldError(this.$refs.filterTo, "This year must be the same as or after " + f.from + ".");
          bad.push(this.$refs.filterTo);
        }
      }
      if (bad.length) {
        this.filtersOpen = true;
        this.$nextTick(() => bad[0].focus());
        return false;
      }
      return true;
    },
    filterParams() {
      const f = this.filters;
      const params = new URLSearchParams();
      ["platform", "genre", "type", "gmode"].forEach((key) => f[key] && params.set(key, f[key]));
      if (f.company.trim()) params.set("company", f.company.trim());
      if (f.upcoming) params.set("upcoming", "1");
      else {
        if (f.from) params.set("from", f.from);
        if (f.to) params.set("to", f.to);
      }
      if (f.sort !== "best") params.set("sort", f.sort);
      return params.toString();
    },
    filterText() {
      const f = this.filters;
      const d = this.data;
      const parts = [];
      if (f.platform) parts.push(f.platform);
      if (f.genre) parts.push(d.searchGenres[f.genre] || d.searchThemes[f.genre]);
      if (f.type) parts.push(d.gameTypes[f.type]);
      if (f.gmode) parts.push(d.gameModes[f.gmode]);
      if (f.company.trim()) parts.push("by " + f.company.trim());
      if (f.upcoming) parts.push("not released yet");
      else if (f.from && f.to) parts.push(f.from === f.to ? f.from : f.from + "–" + f.to);
      else if (f.from) parts.push("from " + f.from);
      else if (f.to) parts.push("up to " + f.to);
      if (f.sort !== "best") parts.push(d.sorts[f.sort]);
      return parts.join(" · ");
    },

    // asks the node igdb service with the signed pass
    async igdbFetch(path, retried = false) {
      let res;
      try {
        res = await fetch(this.data.igdbUrl + path, { headers: { Authorization: "Bearer " + this.data.igdbPass } });
      } catch (e) {
        // it closes itself when idle, so ask php to start it again and try once more
        if (!retried) {
          const { ok, data } = await GS.api(this.data.startUrl);
          if (ok) return this.igdbFetch(path, true);
          // why it didn't start, from node-server/service.log
          if (data && data.log) console.error("IGDB service log:\n" + data.log);
        }
        throw Object.assign(new Error("The game search is not running. Start it with npm start in the node-server folder, or add the product manually."), { network: true });
      }
      if (res.status === 401) {
        this.searchStatus = "Your session has ended. Reloading…";
        window.location.reload();
        throw Object.assign(new Error("Your session has ended. Reloading…"), { expired: true });
      }
      return res;
    },

    // calls the igdb service search
    async runSearch(append) {
      const q = append ? this.lastQuery : this.query.trim();
      const offset = append ? this.nextOffset : 0;
      const mode = append ? this.searchMode : "contains";
      const params = append ? this.lastParams : this.filterParams();

      this.searchError = "";
      this.filterError = "";
      this.busy = append ? "more" : "search";
      this.searchStatus = append ? "Loading more results…" : `Searching for ${q || "games"}…`;

      try {
        const res = await this.igdbFetch(`/search?q=${encodeURIComponent(q)}&offset=${offset}&mode=${encodeURIComponent(mode)}` + (params ? "&" + params : ""));
        let body = null;
        try {
          body = await res.json();
        } catch (e) {
          body = null;
        }
        if (body && body.field === "filters") {
          this.filterError = body.error;
          this.filtersOpen = true;
          this.searchStatus = body.error;
          return;
        }
        if (!res.ok || !body) {
          throw new Error((body && body.error) || `The server answered with an error (HTTP ${res.status}).`);
        }
        this.searchMode = body.mode || "contains";
        const known = new Set(append ? this.results.map((g) => g.igdb_id) : []);
        const fresh = (body.results || []).filter((g) => !known.has(g.igdb_id));
        if (!append) this.results = [];
        const firstNewIndex = this.results.length;
        // a new search redraws the list, load more only animates the new cards
        if (!append) this.searchId++;
        this.batchStart = firstNewIndex;
        this.results = this.results.concat(fresh);
        this.lastQuery = body.query !== undefined ? body.query : q;
        if (!append) {
          this.lastParams = params;
          this.lastFilterText = this.filterText();
          this.lastCompany = body.no_company ? this.filters.company.trim() : "";
        }
        this.nextOffset = body.next_offset || 0;
        this.hasMore = !!body.has_more;
        this.renderResults(append ? fresh.length : null);
        // after load more
        if (append && fresh.length) {
          await this.$nextTick();
          const cards = this.$refs.resultsList.querySelectorAll(".ap-result");
          if (cards[firstNewIndex]) cards[firstNewIndex].focus();
        }
      } catch (err) {
        if (err.expired) return;
        if (!append) {
          this.results = [];
          this.showResults = false;
        }
        this.searchError = err.message;
        this.searchStatus = err.message;
      } finally {
        this.busy = "";
      }
    },

    // builds the line for a card
    cardMeta(game) {
      const platforms = game.store_platforms.map((p) => p.value).join(", ");
      return game.year ? `${platforms} · ${game.year}` : platforms;
    },

    // draws all result cards. addedCount 
    renderResults(addedCount) {
      this.showResults = true;
      const n = this.results.length;
      if (!n) {
        if (this.lastCompany) this.resultsNote = `No developer or publisher called "${this.lastCompany}" was found. Check the spelling or clear that filter.`;
        else if (this.lastFilterText) this.resultsNote = `No games found${this.lastQuery ? ` for "${this.lastQuery}"` : ""} with these filters. Try fewer filters, or add the product manually.`;
        else this.resultsNote = `No games found for "${this.lastQuery}". Check the spelling, try part of the name, or add the product manually.`;
        this.searchStatus = this.resultsNote;
        return;
      }
      this.resultsNote = `Showing ${n} game${n === 1 ? "" : "s"}.`;
      this.searchStatus =
        addedCount === null
          ? `${n} result${n === 1 ? "" : "s"}${this.lastQuery ? " for " + this.lastQuery : ""}${this.lastFilterText ? ", filters: " + this.lastFilterText : ""}.`
          : `${addedCount} more result${addedCount === 1 ? "" : "s"} loaded. ${n} in total.`;
    },

    // genres IGDB names matched to the store's genre table
    genreKeys(name) {
      const norm = (s) => String(s).toLowerCase().replace(/&/g, "and").replace(/[^a-z0-9]/g, "");
      const keys = new Set([norm(name)]);
      const outside = String(name).replace(/\(.*?\)/g, "");
      const inside = (String(name).match(/\((.*?)\)/) || [])[1];
      if (norm(outside)) keys.add(norm(outside));
      if (inside) keys.add(norm(inside));
      String(name).split("/").forEach((part) => part.trim() && keys.add(norm(part)));
      return keys;
    },

    // finds the store genre for an IGDB
    matchGenre(igdbName) {
      const wanted = this.genreKeys(igdbName);
      const exact = this.data.genres.find((g) => g.name.toLowerCase() === String(igdbName).toLowerCase());
      if (exact) return exact;
      return this.data.genres.find((g) => [...this.genreKeys(g.name)].some((k) => wanted.has(k))) || null;
    },

    // sets the chosen genres
    setGenres(ids) {
      this.form.genres = ids;
      this.$nextTick(refreshDropdowns);
    },

    // auto-picks every IGDB genre
    fillGenres(names) {
      const ids = names.map((n) => this.matchGenre(n)).filter(Boolean).map((g) => String(g.id));
      this.setGenres([...new Set(ids)]);
    },

    // filling the form                                                                    

    // draws the platform buttons
    fillPlatforms(list) {
      this.platformList = list.map((p) => ({ value: p.value, preorder: !!p.preorder, release: p.release_date || "", iso: p.release_iso || "" }));
      this.form.platforms = list.length === 1 ? [list[0].value] : [];
    },

    // The ticked platform checkboxes
    checkedPlatforms() {
      return this.platformList.filter((p) => this.form.platforms.includes(p.value));
    },

    onPlatformChange() {
      clearFieldError(this.$refs.platformGroup);
      this.updateCoverAlt();
      this.applyConditionRules();
    },

    // condition rules for an IGDB game
    applyConditionRules() {
      this.conditionDisabled = Object.fromEntries(this.data.conditions.map((c) => [c, false]));
      this.conditionLocked = false;
      this.conditionHint = "";

      const ticked = this.checkedPlatforms();
      ticked.forEach((p) => {
        const row = this.perPlatform[p.value];
        if (row) row.condition = this.defaultCondition(p.value, row.condition);
      });
      if (ticked.length !== 1) return;

      const one = ticked[0];
      const allowed = this.conditionsFor(one.value);
      this.conditionDisabled = Object.fromEntries(this.data.conditions.map((c) => [c, !allowed.includes(c)]));
      this.form.condition = this.defaultCondition(one.value, this.form.condition);
      if (allowed.length === 1) {
        this.conditionLocked = true;
        if (this.$refs.conditionGroup) clearFieldError(this.$refs.conditionGroup);
      }
      if (this.data.digitalOnly.includes(one.value)) {
        this.conditionHint = `${one.value} games are sold as Digital only, with a redeem code.`;
      } else if (this.selected && one.preorder) {
        this.conditionHint = `Not released yet (${one.release ? "releases " + one.release : "date TBA"}). Saved as Pre-order, or Digital.`;
      }
    },

    conditionsFor(name) {
      if (this.data.digitalOnly.includes(name)) return ["Digital"];
      const p = this.platformList.find((x) => x.value === name);
      if (this.selected && p && p.preorder) return ["Pre-order", "Digital"];
      if (this.selected) return this.data.conditions.filter((c) => c !== "Pre-order");
      return this.data.conditions;
    },

    defaultCondition(name, current) {
      const allowed = this.conditionsFor(name);
      if (allowed.includes(current)) return current;
      if (allowed.length === 1) return allowed[0];
      return allowed[0] === "Pre-order" && allowed.length === 2 ? "Pre-order" : "";
    },

    // keeps the cover
    updateCoverAlt() {
      const name = this.form.name.trim();
      const platform = this.form.platforms.join(", ");
      this.coverAlt = !name && !platform ? "No cover chosen yet" : `${name || "Untitled game"}${platform ? " - " + platform : ""} cover`;
    },

    // shows the IGDB cover or placeholder
    showDefaultCover() {
      this.coverSrc = (this.selected && this.selected.cover_url) || this.data.placeholderCover;
      this.updateCoverAlt();
    },

    // removes the admin's uploaded file and back to IGDB cover
    clearUpload() {
      this.$refs.coverInput.value = "";
      if (this.uploadUrl) URL.revokeObjectURL(this.uploadUrl);
      this.uploadUrl = null;
      this.coverFileName = "";
      this.showDefaultCover();
    },

    // clears error message
    clearFormErrors() {
      this.$refs.form.querySelectorAll("[aria-invalid]").forEach((el) => clearFieldError(el));
      if (this.$refs.conditionGroup) clearFieldError(this.$refs.conditionGroup);
      this.formMessage = "";
    },

    // empties the per-edition fields
    clearEditionFields() {
      Object.assign(this.form, { price: "", stock: "", age: "", condition: "" });
      this.perPlatform = {};
      this.clearUpload();
      this.$nextTick(refreshDropdowns);
      this.applyConditionRules();
    },

    // empties the whole form
    resetForm() {
      this.selected = null;
      Object.assign(this.form, { name: "", platforms: [], description: "", developer: "", publisher: "", supporting: "", modes: "", perspectives: "", releaseDate: "" });
      this.shots = [];
      this.shotsShown = [];
      this.videos = [];
      this.videosShown = [];
      this.clearFormErrors();
      this.setGenres([]);
      this.clearEditionFields();
    },

    // a screenshot IGDB couldn't load is left out, so it is never saved
    dropShot(id) {
      this.shots = this.shots.filter((s) => s !== id);
      this.shotsShown = this.shotsShown.filter((s) => s !== id);
    },

    // YouTube's small picture of a trailer
    videoThumb(id) {
      return "https://i.ytimg.com/vi/" + encodeURIComponent(id) + "/mqdefault.jpg";
    },

    // shows the form and moves focus to its heading
    async revealForm() {
      this.formOpen = true;
      await this.$nextTick();
      this.$refs.productSection.scrollIntoView({ behavior: "smooth", block: "start" });
      this.$refs.formHeading.focus({ preventScroll: true });
    },

    // opens the form for an IGDB game and auto-fills everything IGDB knows
    selectGame(game) {
      this.selected = game;
      this.clearFormErrors();
      this.saved = null;

      this.form.name = game.name;
      this.form.description = game.summary || "";
      this.form.developer = game.developer || "";
      this.form.publisher = game.publisher || "";
      this.form.supporting = game.supporting || "";
      this.form.modes = game.game_modes || "";
      this.form.perspectives = game.perspectives || "";
      this.shots = game.screenshots || [];
      this.shotsShown = [...this.shots];   // all shown until the admin hides some
      this.videos = game.videos || [];
      this.videosShown = this.videos.slice(0, 3).map((v) => v.id);   // the first 3 shown, the admin can change it
      this.fillPlatforms(game.store_platforms);
      this.fillGenres(game.genres || []);
      this.clearEditionFields();

      this.formHeading = `Selected: ${game.name}`;
      this.formModeNote = "Filled in for you - you can change any field. Add the price, stock, condition and store age rating.";
      this.platformHint =
        game.store_platforms.length > 1
          ? "Tick every platform you stock. Each one is saved as its own product with its own price, stock and condition below."
          : "";
      this.revealForm();
    },

    // opens an empty form with every console platform
    startManual() {
      this.resetForm();
      this.saved = null;
      this.fillPlatforms(this.data.platforms.map((p) => ({ value: p })));
      this.updateCoverAlt();
      this.formHeading = "Manual entry";
      this.formModeNote = "Fill in the fields yourself and upload a cover image.";
      this.platformHint = "Tick every platform you stock. Each one is saved as its own product.";
      this.revealForm();
    },

    // cancel
    cancel() {
      this.resetForm();
      this.formOpen = false;
      this.$refs.queryInput.focus();
    },

    // Cover upload 2 MB check in server agian

    // checks the chosen file
    handleCoverFile() {
      const input = this.$refs.coverInput;
      const file = input.files && input.files[0];
      if (!file) {
        this.clearUpload();
        return true;
      }
      if (!validateImageFile(input, this.data.maxCoverBytes)) return false;
      if (this.uploadUrl) URL.revokeObjectURL(this.uploadUrl);
      this.uploadUrl = URL.createObjectURL(file);
      this.coverSrc = this.uploadUrl;
      this.updateCoverAlt();
      this.coverFileName = `Using your file: ${file.name}`;
      return true;
    },
    resetCover() {
      this.clearUpload();
      this.$refs.coverInput.focus();
    },

    // drag & drop
    onDrop(e) {
      this.dragging = false;
      const files = e.dataTransfer && e.dataTransfer.files;
      if (!files || !files.length) return;
      const dt = new DataTransfer();
      dt.items.add(files[0]);
      this.$refs.coverInput.files = dt.files;
      this.handleCoverFile();
    },

    // validation
    validateProductForm() {
      const r = this.$refs;
      const invalid = [];

      if (!validateProductName(r.nameInput)) invalid.push(r.nameInput);

      const ticked = this.checkedPlatforms();
      const boxes = r.platformList.querySelectorAll(".ap-pf-input");
      if (!ticked.length) {
        showFieldError(r.platformGroup, "Tick at least one platform.");
        invalid.push(boxes[0] || r.platformGroup);
      } else if (ticked.some((p) => !this.data.platforms.includes(p.value))) {
        showFieldError(r.platformGroup, "Choose platforms from the list only.");
        invalid.push(r.platformList.querySelector(".ap-pf-input:checked"));
      } else {
        clearFieldError(r.platformGroup);
      }

      if (!validateDescription(r.descInput)) invalid.push(r.descInput);

      const hasUpload = r.coverInput.files && r.coverInput.files.length > 0;
      const hasIgdbCover = this.selected && this.selected.cover_url;
      if (!hasUpload && !hasIgdbCover) {
        showFieldError(
          r.coverInput,
          this.selected ? "There is no cover for this game - upload one." : "Upload a cover image (JPG, PNG or WebP, up to 2 MB)."
        );
        invalid.push(r.coverInput);
      } else {
        clearFieldError(r.coverInput);
      }

      // price and stock: the one pair, or a pair for each platform (row by row)
      if (this.multiPrice) {
        r.form.querySelectorAll(".ap-pp-input").forEach((el) => {
          const ok = el.classList.contains("ap-pp-price") ? validatePrice(el)
            : el.classList.contains("ap-pp-cond") ? validateChoice(el, "Choose a condition.") : validateStock(el);
          if (!ok) invalid.push(el);
        });
      } else {
        if (!validatePrice(r.priceInput)) invalid.push(r.priceInput);
        if (r.stockInput && !validateStock(r.stockInput)) invalid.push(r.stockInput);
      }

      // condition
      if (!this.multiPrice) {
        const radios = [...r.conditionGroup.querySelectorAll('input[name="condition_type"]')];
        const allowed = ticked.length === 1 ? this.conditionsFor(ticked[0].value) : this.data.conditions;
        if (!this.form.condition || !this.data.conditions.includes(this.form.condition)) {
          showFieldError(r.conditionGroup, "Choose a condition.");
          invalid.push(radios.find((x) => !x.disabled) || radios[0]);
        } else if (!allowed.includes(this.form.condition)) {
          showFieldError(r.conditionGroup, "Choose one of: " + allowed.join(", ") + ".");
          invalid.push(radios.find((x) => !x.disabled) || radios[0]);
        } else {
          clearFieldError(r.conditionGroup);
        }
      }

      if (!validateChoice(r.ageSelect, "Choose the store age rating.")) invalid.push(r.ageSelect);

      if (invalid.length) {
        this.formMessage = `Please fix ${invalid.length} field${invalid.length === 1 ? "" : "s"} before saving.`;
        focusField(invalid[0]);
        return false;
      }
      this.formMessage = "";
      return true;
    },

    // server field name element whose error line shows the message
    serverField(field) {
      const r = this.$refs;
      // prices[PS5] / stocks[PS5]: that platform's box in the table
      if (/^(prices|stocks|conditions)\[.+\]$/.test(field)) return r.form.querySelector(`[name="${CSS.escape(field)}"]`);
      return {
        name: r.nameInput,
        platform: r.platformGroup,
        platforms: r.platformGroup,
        condition_type: r.conditionGroup,
        age_rating: r.ageSelect,
        price: r.priceInput,
        stock: r.stockInput,
        description: r.descInput,
        developer: r.developerInput,
        release_date: r.releaseInput,
        publisher: r.publisherInput,
        supporting_developers: r.supportingInput,
        game_modes: r.modesInput,
        player_perspectives: r.perspectivesInput,
        genres: r.genreSelect,
        cover: r.coverInput,
      }[field];
    },

    // the igdb cover as a file, so php gets an upload like any other cover
    async igdbCoverFile(game) {
      try {
        const res = await this.igdbFetch(`/cover/${encodeURIComponent(game.igdb_id)}`);
        if (!res.ok) return null;
        const blob = await res.blob();
        const ext = { "image/jpeg": "jpg", "image/png": "png", "image/webp": "webp" }[blob.type];
        if (!ext || !blob.size) return null;
        return new File([blob], "igdb_cover." + ext, { type: blob.type });
      } catch (e) {
        if (e.expired) throw e;
        return null;
      }
    },

    // OpenCritic and Steam ratings of the saved game, the result shows under the saved message
    async fetchRatings(igdbId) {
      this.ratingsMsg = { text: "Getting the critic and player ratings…", error: false, warn: false, notes: [] };
      const { ok, data } = await GS.api(this.data.ratingsUrl, { body: { igdb_id: igdbId } });
      this.ratingsMsg = ok ? GS.ratingsMessage(data.notes)
        : { text: "Ratings: " + (data.error || "the server could not get them.") + " Try Update ratings in Manage Products.", error: true, warn: false, notes: [] };
    },

    // save
    async save() {
      this.saved = null;
      this.ratingsMsg = null;
      if (this.saving || !this.validateProductForm()) return;

      this.saving = true;
      try {
        // formdata sends multipart
        const formData = new FormData(this.$refs.form);
        if (this.selected) {
          this.checkedPlatforms().filter((p) => p.preorder).forEach((p) => formData.append("preorder_platforms[]", p.value));
        }
        const hasUpload = this.$refs.coverInput.files && this.$refs.coverInput.files.length > 0;
        if (!hasUpload && this.selected && this.selected.cover_url) {
          const file = await this.igdbCoverFile(this.selected);
          if (!file) {
            showFieldError(this.$refs.coverInput, "The cover could not be downloaded - upload one instead.");
            focusField(this.$refs.coverInput);
            return;
          }
          formData.set("cover", file);
        }
        // each ticked platform with its IGDB release date, and the screenshots
        if (this.selected) {
          this.checkedPlatforms().filter((p) => p.iso).forEach((p) => formData.append(`release_dates[${p.value}]`, p.iso));
          this.shots.forEach((id) => formData.append("screenshots[]", id));
          this.shotsShown.forEach((id) => formData.append("screenshots_shown[]", id));
          this.videos.forEach((v, i) => {
            formData.append(`videos[${i}][id]`, v.id);
            formData.append(`videos[${i}][name]`, v.name || "");
          });
          this.videosShown.forEach((id) => formData.append("videos_shown[]", id));
        }

        const { ok, status, data } = await GS.api(this.data.importUrl, { body: formData });
        if (!ok) {
          Object.entries(data.fields || {}).forEach(([field, message]) => {
            const el = this.serverField(field);
            if (el) showFieldError(el, message);
          });
          this.formMessage = data.error || `The server answered with an error (HTTP ${status}).`;
          await this.$nextTick();
          this.$refs.formMessage.focus();
          return;
        }

        // the critic and player ratings come after, the admin doesn't wait for them
        if (this.selected) this.fetchRatings(this.selected.igdb_id);

        // success keep the game filled in
        this.saved = {
          message: data.message,
          price: data.price,
          codesUrl: data.codesUrl,
          tip: this.selected
            ? "To add another condition (e.g. Pre-Owned), tick the platforms again, choose it and save."
            : "You can add another product below.",
        };
        this.clearFormErrors();
        this.form.platforms = []; // saved 
        this.clearEditionFields();
        if (!this.selected) {
          this.form.name = "";
          this.form.description = "";
          this.form.developer = "";
          this.form.publisher = "";
          this.form.supporting = "";
          this.form.modes = "";
          this.form.perspectives = "";
          this.form.releaseDate = "";
          this.setGenres([]);
        }
        this.updateCoverAlt();
        await this.$nextTick();
        this.$refs.pageMessage.focus();
        this.$refs.pageMessage.scrollIntoView({ behavior: "smooth", block: "start" });
      } catch (e) {
        if (!e.expired) throw e;
      } finally {
        this.saving = false;
      }
    },
  },
});
