// Author: Saud Alshahrani 
// home page (release banner, shelves, platform boxes) and the all games page on the client

const HOME = GS.data("pageData");
const nameOrder = new Intl.Collator("en", { sensitivity: "base" });

// lower case without accents, like the mysql collation
const looseText = (s) => String(s).normalize("NFD").replace(/[̀-ͯ]/g, "").toLowerCase();

// one card for a game: the version it shows is the cheapest one in stock among the ones that match the filters,
//  platforms and conditions for the chips and the product page picker
function gameCard(key, found, all) {
  const pick = [...found].sort((a, b) => (b.stock > 0) - (a.stock > 0) || a.price - b.price || a.product_id - b.product_id)[0];
  const inStock = found.filter((p) => p.stock > 0);
  const prices = new Set((inStock.length ? inStock : found).map((p) => p.price));
  return {
    ...pick,
    key,
    versions: all.map((p) => ({ product_id: p.product_id, platform: p.platform, condition_type: p.condition_type, price: p.price, stock: p.stock })),
    fromPrice: prices.size > 1,   // "From" before the price when the matching versions cost different amounts
    created_at: found.reduce((max, p) => (p.created_at > max ? p.created_at : max), ""),
    release_date: found.reduce((max, p) => (p.release_date > max ? p.release_date : max), ""),   // the newest one
  };
}

GS.mount({
  data() {
    const f = HOME.filters || {};
    return {
      products: HOME.products || [],
      options: HOME.options,
      banner: { index: 0, timer: 0, paused: false },   // the release banner at the top of the home page
      filters: {
        q: f.q || "",
        platform: f.platform || "",
        condition: f.condition || "",
        genre: f.genre ? String(f.genre) : "",
        price: f.price || "",
        company: f.company || "",
        sort: f.sort || "featured",
        show: Number(f.show) || HOME.options.pageSize,
      },
    };
  },

  computed: {
    hasFilters() {
      const f = this.filters;
      return f.platform !== "" || f.condition !== "" || f.genre !== "" || f.price !== "" || f.company !== "";
    },
    filtering() {
      return this.filters.q !== "" || this.hasFilters;
    },
    sortValue: {
      get() {
        return this.filters.sort === "featured" ? "" : this.filters.sort;
      },
      set(v) {
        this.filters.sort = v || "featured";
      },
    },
    priceRange() {
      return this.options.prices.find((r) => r.key === this.filters.price) || null;
    },

    // every version of a game, by its group key
    versionsOf() {
      const map = {};
      this.products.forEach((p) => (map[p.group] = map[p.group] || []).push(p));
      return map;
    },

    // same where and order by as the old sql
    list() {
      const f = this.filters;
      const q = looseText(f.q);
      const range = this.priceRange;
      const company = looseText(f.company);
      // the search box finds a developer or publisher
      const found = this.products.filter((p) =>
        (q === "" || looseText(p.name).includes(q) || p.companies.some((c) => looseText(c).includes(q)))
        && (company === "" || p.companies.some((c) => looseText(c) === company))
        && (f.platform === "" || p.platform === f.platform || (f.platform === "retro" && this.options.retro.includes(p.platform)))
        && (f.condition === "" || p.condition_type === f.condition)
        && (f.genre === "" || p.genre_ids.includes(Number(f.genre)))
        && (!range || (p.price >= range.min && p.price <= range.max)));
      // a game shows when any of its versions matches, as one card
      const groups = new Map();
      found.forEach((p) => groups.set(p.group, [...(groups.get(p.group) || []), p]));
      const rows = [...groups].map(([key, versions]) => gameCard(key, versions, this.versionsOf[key]));
      const sorts = {
        featured: (a, b) => (b.stock > 0) - (a.stock > 0) || (a.created_at < b.created_at ? 1 : a.created_at > b.created_at ? -1 : 0) || b.product_id - a.product_id,
        "price-asc": (a, b) => a.price - b.price || nameOrder.compare(a.name, b.name),
        "price-desc": (a, b) => b.price - a.price || nameOrder.compare(a.name, b.name),
        name: (a, b) => nameOrder.compare(a.name, b.name) || nameOrder.compare(a.platform, b.platform),
        // newest release first, games without a date at the end
        release: (a, b) => (b.release_date !== "") - (a.release_date !== "") || (a.release_date < b.release_date ? 1 : a.release_date > b.release_date ? -1 : 0)
          || nameOrder.compare(a.name, b.name),
      };
      return rows.sort(sorts[f.sort] || sorts.featured);
    },
    visible() {
      return this.list.slice(0, this.filters.show);
    },

    // the shelves above all games 8 games each one card per game
    newReleases() {
      return this.shelf((p) => p.release_date !== "" && p.release_date <= this.options.today, (a, b) => (a.release_date < b.release_date ? 1 : -1));
    },
    // best sellers the order comes from the server one card per game
    bestSellers() {
      return (HOME.bestSellers || []).filter((key) => this.versionsOf[key])
        .map((key) => gameCard(key, this.versionsOf[key], this.versionsOf[key]));
    },
    // the 5 newest games out, for the big banner
    bannerGames() {
      return this.newReleases.slice(0, 5);
    },
    // the platform boxes: how many games each has 
    platformBoxes() {
      const url = (value) => this.options.gamesUrl + "?platform=" + encodeURIComponent(value);
      const logo = (key) => this.options.platformLogos[key] || "";   // empty = no picture added yet
      const boxes = this.options.platformBoxes.map((name) => ({ key: name, name, url: url(name), logo: logo(name) }));
      boxes.push({ key: "retro", name: "Retro", url: url("retro"), logo: logo("retro"), retro: true });
      return boxes;
    },
    comingSoon() {
      return this.shelf((p) => p.release_date > this.options.today, (a, b) => (a.release_date > b.release_date ? 1 : -1));
    },
    // a new key when the search, filters or sort change
    gridKey() {
      const f = this.filters;
      return [f.q, f.platform, f.condition, f.genre, f.price, f.company, f.sort].join("|");
    },

    listTitle() {
      const f = this.filters;
      if (f.q !== "") return "Results for “" + f.q + "”";
      if (this.filtering) {
        const genre = this.options.genres.find((g) => String(g.id) === f.genre);
        const platform = f.platform === "retro" ? "Retro" : f.platform;
        return ([f.condition, platform, genre ? genre.name : ""].filter(Boolean).join(" ") + " Games").trim()
          + (f.company ? " by " + f.company : "")
          + (this.priceRange ? " · " + this.priceRange.label : "");
      }
      return "All Games";
    },
  },

  mounted() {
    // the filter pills are only on the all games page
    ["fPlatform", "fGenre", "fCondition", "fPrice", "fSort"].forEach((ref) => {
      const select = this.$refs[ref];
      if (select) initDropdown(select, { prefix: select.dataset.prefix, variant: "filter" });
    });
    this.startBanner();
  },
  beforeUnmount() {
    clearInterval(this.banner.timer);
  },

  methods: {
    // all games page url keeping the current filters
    listUrl(change = {}) {
      const f = this.filters;
      const all = {
        q: f.q, platform: f.platform, condition: f.condition, genre: f.genre, price: f.price, company: f.company,
        sort: f.sort === "featured" ? "" : f.sort, ...change,
      };
      const params = new URLSearchParams();
      Object.entries(all).forEach(([k, v]) => v !== "" && v !== null && v !== undefined && params.set(k, v));
      const query = params.toString();
      return this.options.gamesUrl + (query ? "?" + query : "");
    },
    syncUrl() {
      const show = this.filters.show > this.options.pageSize ? { show: this.filters.show } : {};
      window.history.replaceState(null, "", this.listUrl(show) + window.location.hash);
    },
    jumpToGames() {
      this.$nextTick(() => document.getElementById("games").scrollIntoView({ block: "start" }));
    },

    // a filter pill changed, the navbar search box counts too
    filterChanged() {
      this.filters.q = this.navQuery.trim().slice(0, 100);
      this.filters.show = this.options.pageSize;
      this.syncUrl();
      this.jumpToGames();
    },

    seeMore() {
      const first = this.filters.show;
      this.filters.show += this.options.pageSize;
      this.syncUrl();
      this.$nextTick(() => {
        const link = this.$refs.grid && this.$refs.grid.querySelectorAll(".pc-link")[first];
        if (link) link.focus();
      });
    },

    // the versions that match, as game cards, in that order
    shelf(match, order) {
      const groups = new Map();
      this.products.filter(match).forEach((p) => groups.set(p.group, [...(groups.get(p.group) || []), p]));
      return [...groups].map(([key, versions]) => gameCard(key, versions, this.versionsOf[key]))
        .sort((a, b) => order(a, b) || nameOrder.compare(a.name, b.name)).slice(0, 8);
    },
    // "25 Sep 2026"
    releaseText(iso) {
      const d = new Date(iso + "T00:00:00");
      return d.getDate() + " " + d.toLocaleString("en-US", { month: "short" }) + " " + d.getFullYear();
    },
    // release banner the next game every 6 seconds stopped while the mouse or keyboard is on it
    startBanner() {
      clearInterval(this.banner.timer);
      if (this.bannerGames.length < 2 || window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
      this.banner.timer = setInterval(() => {
        if (!this.banner.paused && !document.hidden) this.moveBanner(1, false);
      }, 6000);
    },
    moveBanner(step, byHand = true) {
      const n = this.bannerGames.length;
      if (!n) return;
      this.banner.index = (this.banner.index + step + n) % n;
      if (byHand) this.startBanner();   // a click starts the 6 seconds again
    },
    goBanner(i) {
      this.banner.index = i;
      this.startBanner();
    },
    platformList(game) {
      return [...new Set([game.platform, ...(game.versions || []).map((v) => v.platform)])].join(" · ");
    },

    clearCompany() {
      this.filters.company = "";
      this.filters.show = this.options.pageSize;
      this.syncUrl();
    },

    clearAll() {
      Object.assign(this.filters, { q: "", platform: "", condition: "", genre: "", price: "", company: "", sort: "featured", show: this.options.pageSize });
      this.navQuery = "";
      window.history.replaceState(null, "", this.options.gamesUrl);
      this.$nextTick(refreshDropdowns);
      this.jumpToGames();
    },
  },
});

// Author: Saud Alshahrani 
