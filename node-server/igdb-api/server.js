// igdb search for the add product page, only on 127.0.0.1 (started by ../server.js)
// when it is listening it starts the partner API (../partner-api/server.js, port 3001, open to the Wi-Fi)
// Name : NASSER TURKI WAHBU 

const { createApp } = require("../web");
const { requirePass } = require("./auth");
const { igdbRequest, rememberCover } = require("./igdb");
const { IGDB_PLATFORM_IDS, ADD_PLATFORMS } = require("./platforms");
const { isUnsafe, isExcludedType, platformRelease, coverBig, dateText, yearText } = require("./rules");
const { isBlockedSearch, wordFilterReady } = require("./wordfilter");
const { coverRoute } = require("./cover");
const { gameRatings } = require("./ratings");
const { readFilters, sortClause } = require("./filters");
const { logCall } = require("../apilog");
const partnerApi = require("../partner-api/server");
const { aiChatRoute, aiStatusRoute, composeEmailRoute } = require("../ai-api/chat");

// .env was read by ../server.js

// stop when a key is missing, without printing the keys
const missing = ["IGDB_CLIENT_ID", "IGDB_CLIENT_SECRET", "IGDB_SERVICE_SECRET"].filter((k) => !process.env[k]);
if (missing.length) {
  console.error("Missing in .env: " + missing.join(", ") + ". The IGDB service did not start.");
  process.exit(1);
}
if (process.env.IGDB_SERVICE_SECRET.length < 32) {
  console.error("IGDB_SERVICE_SECRET in .env must be at least 32 characters. The IGDB service did not start.");
  process.exit(1);
}

if (!wordFilterReady()) {
  console.warn("The search word filter is not installed, run npm install in node-server. Searches are not checked.");
}

const ORIGIN = process.env.IGDB_SERVICE_ORIGIN || "http://localhost";
const PORT = Number(process.env.IGDB_SERVICE_PORT || 3000);

// closes itself after 15 minutes without a request, php starts it again when needed
// not while the partner API runs: the partner can send a gift code at any time
const IDLE_MINUTES = Number(process.env.IGDB_SERVICE_IDLE_MINUTES || 15);
let lastRequest = Date.now();
setInterval(() => {
  if (!partnerApi.running() && Date.now() - lastRequest > IDLE_MINUTES * 60 * 1000) {
    console.log("No searches for " + IDLE_MINUTES + " minutes, the IGDB service closed.");
    process.exit(0);
  }
}, 30 * 1000).unref();

// Raw IGDB rows per request
const IGDB_PAGE = 30;
const MAX_IGDB_CALLS = 3;
const MIN_VISIBLE = 12;

// the admin page's requests to this service go in api_log too, with the search and the answer (the signed pass is masked)
const app = createApp({
  errorText: "The IGDB service had an error.",
  onDone: (req, status, ms) => {
    if (req.path === "/ai/status") return;   // the admin page asks this every few seconds while the model loads
    if (req.path === "/favicon.ico" || req.method === "OPTIONS") return;
    const query = new URLSearchParams(req.query).toString();
    logCall({ service: req.path.startsWith("/ai/") ? "ai-chat" : "igdb-api", direction: "in", method: req.method, endpoint: req.path, status, ms,
      detail: req.log.detail,
      error: status >= 400 ? "HTTP " + status : null, ip: "127.0.0.1",
      sent: [query ? "query: " + query : "", req.rawBody].filter(Boolean).join("\n"), got: req.log.answer });
  },
});

// cors for the store page only
app.use((req, res, next) => {
  res.set({
    "Access-Control-Allow-Origin": ORIGIN,
    Vary: "Origin",
    "Access-Control-Allow-Headers": "Authorization",
    "Access-Control-Allow-Methods": "GET",
  });
  const origin = req.get("Origin");
  if (origin && origin !== ORIGIN) {
    res.status(403).json({ error: "This address is not allowed to use the IGDB service." });
    return;
  }
  if (req.method === "OPTIONS") {
    res.status(204).end();
    return;
  }
  next();
});

// no tab icon for this server (prevents a 401 error when testing in a browser)
app.get("/favicon.ico", (req, res) => {
  res.status(204).end();
});

// the AI assistant: php signs each call itself, so it doesn't use the admin page's pass
app.post("/ai/chat", (req, res) => {
  lastRequest = Date.now();
  return aiChatRoute(req, res);
});
app.post("/ai/status", aiStatusRoute);
app.post("/ai/compose", composeEmailRoute);

app.use(requirePass);

app.use((req, res, next) => {
  lastRequest = Date.now();
  next();
});

// admin logout closes the service (it keeps running while the partner API is on)
app.get("/shutdown", (req, res) => {
  if (partnerApi.running()) {
    res.json({ ok: true, still_running: "partner API" });
    return;
  }
  res.json({ ok: true });
  console.log("Admin logged out, the IGDB service closed.");
  setTimeout(() => process.exit(0), 100);
});

// IGDB for games on a platform the store sells
const platformIds = [...IGDB_PLATFORM_IDS].filter(([, value]) => ADD_PLATFORMS.includes(value)).map(([id]) => id);
const platformWhere = "platforms = (" + platformIds.join(",") + ")";

// query for one page
const buildQuery = (mode, text, fields, offset, filters = null) => {
  const page = " limit " + (IGDB_PAGE + 1) + "; offset " + offset + ";";
  const where = [platformWhere].concat(filters ? filters.where : []);
  if (mode === "search") {
    return 'search "' + text + '"; ' + fields + " where " + where.join(" & ") + ";" + page;
  }
  const order = filters ? sortClause(filters, text !== "") : { where: [], sort: " sort first_release_date desc;" };
  const name = text !== "" ? ['name ~ *"' + text + '"*'] : [];
  return fields + " where " + name.concat(where, order.where).join(" & ") + ";" + order.sort + page;
};

const companyCache = new Map();
const companyIds = async (text) => {
  const key = text.toLowerCase();
  if (companyCache.has(key)) return companyCache.get(key);
  const rows = await igdbRequest("companies", 'fields id; where name ~ *"' + text + '"*; limit 50;');
  const ids = (Array.isArray(rows) ? rows : []).map((row) => Number(row.id)).filter((id) => Number.isInteger(id) && id > 0);
  if (companyCache.size > 200) companyCache.clear();
  companyCache.set(key, ids);
  return ids;
};

// IGDB a page at a time
const FIELDS = "fields name, first_release_date, summary, cover.url, genres.name,"
  + " platforms.name, release_dates.platform, release_dates.date,"
  + " themes.name, game_type, keywords.name, game_modes.name, player_perspectives.name,"
  + " age_ratings.organization.name, age_ratings.rating_category.rating, age_ratings.rating_content_descriptions.description,"
  + " involved_companies.company.name, involved_companies.developer, involved_companies.publisher, involved_companies.supporting,"
  + " screenshots.image_id, videos.video_id, videos.name;";

// Same list without the newest IGDB fields
const BASIC_FIELDS = "fields name, first_release_date, summary, cover.url, genres.name,"
  + " platforms.name, release_dates.platform, release_dates.date, themes.name, keywords.name, game_modes.name, player_perspectives.name,"
  + " involved_companies.company.name, involved_companies.developer, involved_companies.publisher, involved_companies.supporting,"
  + " screenshots.image_id, videos.video_id, videos.name;";

// the codes of the game's screenshots ("sc6kzm"), 12 at most
const screenshotIds = (game) => [...new Set((game.screenshots || []).map((s) => String(s.image_id || "")).filter((id) => /^[a-z0-9]{1,20}$/.test(id)))].slice(0, 12);

// the game's YouTube trailers [{ id, name }], 8 at most
const videoList = (game) => {
  const seen = new Set();
  return (game.videos || [])
    .map((v) => ({ id: String((v && v.video_id) || ""), name: String((v && v.name) || "").slice(0, 150) }))
    .filter((v) => /^[A-Za-z0-9_-]{6,20}$/.test(v.id) && !seen.has(v.id) && seen.add(v.id))
    .slice(0, 8);
};

// trailers missing from the games answer: IGDB's game_videos list, then the parent game's (an edition or port has none of its own)
const addMissingVideos = async (games, report = false) => {
  const lacking = () => games.filter((g) => g && g.id && !(Array.isArray(g.videos) && g.videos.some((v) => v && v.video_id)));
  const videosOf = async (ids) => {
    const byGame = new Map();
    if (!ids.length) return byGame;
    const rows = await igdbRequest("game_videos", "fields game, video_id, name; where game = (" + ids.join(",") + "); limit 500;");
    for (const row of Array.isArray(rows) ? rows : []) {
      const id = Number(row.game && row.game.id ? row.game.id : row.game);
      if (!byGame.has(id)) byGame.set(id, []);
      byGame.get(id).push(row);
    }
    return byGame;
  };
  try {
    let missing = lacking();
    if (!missing.length) return;
    const own = await videosOf(missing.map((g) => g.id));
    missing.forEach((g) => { if (own.has(g.id)) g.videos = own.get(g.id); });

    missing = lacking();
    if (!missing.length) return;
    const links = await igdbRequest("games", "fields version_parent, parent_game; where id = (" + missing.map((g) => g.id).join(",") + "); limit 500;");
    const parentOf = new Map();
    for (const row of Array.isArray(links) ? links : []) {
      const parent = Number(row.version_parent || row.parent_game || 0);
      if (parent > 0) parentOf.set(row.id, parent);
    }
    const parents = await videosOf([...new Set(parentOf.values())]);
    missing.forEach((g) => { if (parents.has(parentOf.get(g.id))) g.videos = parents.get(parentOf.get(g.id)); });

    if (report) {
      lacking().forEach((g) => console.log("videos: IGDB has no trailers for game " + g.id
        + (parentOf.has(g.id) ? " or its parent game " + parentOf.get(g.id) : " (no parent game)")));
    }
  } catch (e) {
    console.error("videos: " + e.message);
  }
};

// unix seconds 
const isoDate = (seconds) => (seconds === null || seconds === undefined ? null : new Date(seconds * 1000).toISOString().slice(0, 10));

// "Single player, Co-op": names with commas, 150 letters 
const namesText = (list) => {
  const names = [];
  for (const raw of list) {
    const name = String(raw || "").replace(/\s+/g, " ").trim();
    if (name !== "" && !names.includes(name)) names.push(name);
  }
  let text = "";
  for (const name of names) {
    const next = text === "" ? name : text + ", " + name;
    if ([...next].length > 150) break;
    text = next;
  }
  return text;
};

// "Valve, Nightdive Studios": the developers (or publishers) of a game
const companyNames = (game, role) => namesText((game.involved_companies || []).filter((ic) => ic[role] === true).map((ic) => ic.company && ic.company.name));

// the names of a list like game_modes or player_perspectives
const listNames = (list) => namesText((list || []).map((item) => item && item.name));

// IGDB themes 
const themeNames = (game) => (game.themes || []).map((t) => String((t && t.name) || "")).filter((name) => name !== "" && name.toLowerCase() !== "erotic");

// one igdb game to the result the add product page uses
const toResult = (game) => {
  if (!game.id || !game.name) return null;
  if (isUnsafe(game) || isExcludedType(game)) return null;

  // Console platforms in STORE_PLATFORMS order
  const found = new Set();
  for (const platform of game.platforms || []) {
    const mapped = IGDB_PLATFORM_IDS.get(Number(platform.id || 0));
    if (mapped && ADD_PLATFORMS.includes(mapped)) found.add(mapped);
  }
  if (!found.size) return null;

  const storePlatforms = [];
  let anyPreorder = false;
  for (const p of ADD_PLATFORMS) {
    if (!found.has(p)) continue;
    const release = platformRelease(game, p);
    anyPreorder = anyPreorder || release.preorder;
    storePlatforms.push({
      value: p,
      release_date: release.date !== null ? dateText(release.date) : null,
      release_iso: isoDate(release.date),   // "2011-04-19" for the database
      preorder: release.preorder,
    });
  }

  return {
    igdb_id: Number(game.id),
    name: String(game.name),
    year: game.first_release_date !== undefined && game.first_release_date !== null ? yearText(Number(game.first_release_date)) : null,
    summary: String(game.summary || ""),
    cover_url: coverBig(game.cover && game.cover.url),
    genres: [...new Set((game.genres || []).map((g) => String(g.name || "")).filter(Boolean).concat(themeNames(game)))],
    developer: companyNames(game, "developer"),
    publisher: companyNames(game, "publisher"),
    supporting: companyNames(game, "supporting"),
    game_modes: listNames(game.game_modes),
    perspectives: listNames(game.player_perspectives),
    screenshots: screenshotIds(game),
    videos: videoList(game),
    store_platforms: storePlatforms,
    preorder: anyPreorder,
  };
};

// GET /search?q=&offset=&mode=
app.get("/search", async (req, res) => {
  // Validate input server-side re-check
  const q = String(req.query.q || "").trim();
  const length = [...q].length;
  const filters = readFilters(req.query);
  if (filters.error) {
    res.status(422).json({ error: filters.error, field: "filters" });
    return;
  }
  if (length === 0 && !filters.any) {
    res.status(422).json({ error: "Type a game name or choose a filter to search." });
    return;
  }
  if (length === 1) {
    res.status(422).json({ error: "Type at least 2 characters to search." });
    return;
  }
  if (length > 100) {
    res.status(422).json({ error: "Search text must be 100 characters or fewer." });
    return;
  }

  // a bad word gets no results, without asking IGDB
  if ((q !== "" && isBlockedSearch(q)) || (filters.company !== "" && isBlockedSearch(filters.company))) {
    res.json({ query: q, results: [], has_more: false, next_offset: 0, mode: "contains" });
    return;
  }

  const offsetRaw = req.query.offset === undefined ? "0" : String(req.query.offset);
  if (!/^\d+$/.test(offsetRaw) || Number(offsetRaw) > 450) {
    res.status(422).json({ error: "No more results can be loaded for this search. Try a more specific name." });
    return;
  }
  let offset = Number(offsetRaw);

  let mode = req.query.mode === "search" && q !== "" ? "search" : "contains";

  const safeQuery = q.replace(/[\\"*]/g, " ").replace(/\s+/g, " ").trim();
  if (q !== "" && Buffer.byteLength(safeQuery) < 2) {
    res.status(422).json({ error: "Type at least 2 letters or numbers to search." });
    return;
  }

  let fields = FIELDS;
  const results = [];
  let hasMore = false;
  let calls = 0;

  try {
    if (filters.company !== "") {
      const ids = await companyIds(filters.company);
      if (!ids.length) {
        res.json({ query: q, results: [], has_more: false, next_offset: 0, mode, no_company: true });
        return;
      }
      filters.where.push("involved_companies.company = (" + ids.join(",") + ")");
    }
    const query = filters.any || filters.sort !== "best" ? filters : null;
    do {
      let page;
      try {
        page = await igdbRequest("games", buildQuery(mode, safeQuery, fields, offset, query));
      } catch (e) {
        if (e.status !== 400 || fields === BASIC_FIELDS) throw e;
        console.error("search: IGDB rejected the full field list, retrying with basic fields.");
        fields = BASIC_FIELDS;
        page = await igdbRequest("games", buildQuery(mode, safeQuery, fields, offset, query));
      }
      calls++;
      if (!Array.isArray(page)) page = [];

      if (!page.length && mode === "contains" && offset === 0 && safeQuery !== "") {
        mode = "search";
        page = await igdbRequest("games", buildQuery(mode, safeQuery, fields, offset, query));
        if (!Array.isArray(page)) page = [];
      }

      hasMore = page.length > IGDB_PAGE;
      page = page.slice(0, IGDB_PAGE);
      offset += page.length;
      await addMissingVideos(page);

      for (const game of page) {
        const result = toResult(game);
        if (!result) continue;
        rememberCover(result.igdb_id, result.cover_url);
        results.push(result);
      }
    } while (hasMore && results.length < MIN_VISIBLE && calls < MAX_IGDB_CALLS);
  } catch (e) {
    console.error("search: " + e.message);
    res.status(502).json({
      error: "The game search is not available right now. Check the internet connection and try again, or add the product manually.",
      igdb_down: true,
    });
    return;
  }

  res.json({
    query: q,
    results,
    has_more: hasMore && offset <= 450,
    next_offset: offset,
    mode,
  });
});

app.get("/cover/:id", coverRoute);

// GET /companies?ids=1,2,3 -> the developer, publisher and release dates
app.get("/companies", async (req, res) => {
  const ids = [...new Set(String(req.query.ids || "").split(",").map((s) => s.trim()).filter((s) => /^\d{1,10}$/.test(s)))];
  if (!ids.length || ids.length > 50) {
    res.status(422).json({ error: "Send between 1 and 50 IGDB ids." });
    return;
  }
  try {
    const games = await igdbRequest("games", "fields involved_companies.company.name, involved_companies.developer,"
      + " involved_companies.publisher, involved_companies.supporting, game_modes.name, player_perspectives.name,"
      + " first_release_date, release_dates.platform, release_dates.date, screenshots.image_id, videos.video_id, videos.name;"
      + " where id = (" + ids.join(",") + "); limit 50;");
    const companies = {};
    if (Array.isArray(games)) await addMissingVideos(games, true);
    for (const game of Array.isArray(games) ? games : []) {
      if (!game.id) continue;
      // the release date on each store platform, like the add product page
      const releases = {};
      for (const p of ADD_PLATFORMS) {
        const iso = isoDate(platformRelease(game, p).date);
        if (iso) releases[p] = iso;
      }
      companies[game.id] = { developer: companyNames(game, "developer"), publisher: companyNames(game, "publisher"), releases,
        screenshots: screenshotIds(game), videos: videoList(game), supporting: companyNames(game, "supporting"),
        game_modes: listNames(game.game_modes), perspectives: listNames(game.player_perspectives) };
    }
    res.json({ companies });
  } catch (e) {
    console.error("companies: " + e.message);
    res.status(502).json({ error: "IGDB is not available right now: " + e.message });
  }
});

// GET /ratings?igdb_id=72&oc=1548&steam=620 -> OpenCritic and Steam scores (oc and steam only to fix a wrong match)
app.get("/ratings", async (req, res) => {
  const id = (key) => (/^\d{1,10}$/.test(String(req.query[key] || "")) ? Number(req.query[key]) : null);
  if (!id("igdb_id")) {
    res.status(422).json({ error: "Send the IGDB id of the game." });
    return;
  }
  try {
    res.json(await gameRatings(id("igdb_id"), id("oc"), id("steam")));
  } catch (e) {
    console.error("ratings: " + e.message);
    res.status(502).json({ error: "IGDB is not available right now: " + e.message });
  }
});

app.use((req, res) => {
  res.status(404).json({ error: "Not found" });
});
// port 
// 127.0.0.1 = this laptop only; Docker sets IGDB_SERVICE_HOST=0.0.0.0 so the browser can reach it through the published port
const HOST = process.env.IGDB_SERVICE_HOST || "127.0.0.1";
app.listen(PORT, HOST, () => {
  console.log("IGDB service running on http://" + HOST + ":" + PORT + " for " + ORIGIN);
  partnerApi.start();
}).on("error", (e) => {
  // port taken usually means the service is already running
  console.error(e.code === "EADDRINUSE"
    ? "Port " + PORT + " is already in use. The IGDB service is probably running already."
    : "The IGDB service did not start: " + e.message);
  process.exit(1);
});
