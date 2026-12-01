// filters for search 
// Name : NASSER TURKI WAHBU 

const { IGDB_PLATFORM_IDS, ADD_PLATFORMS } = require("./platforms");

const GAME_TYPES = { main: [0], remake: [8, 9], expansion: [2, 4, 10], bundle: [3], port: [11] };
const GAME_MODES = [1, 2, 3, 4, 5, 6];
const EROTIC_THEME_ID = 42;
const SORTS = ["best", "popular"];
const MIN_YEAR = 1970;

const yearStart = (year) => Math.floor(Date.UTC(year, 0, 1) / 1000);

// read the filters 
const readFilters = (query) => {
  const where = [];
  const maxYear = new Date().getUTCFullYear() + 5;

  const platform = String(query.platform || "");
  if (platform !== "") {
    if (!ADD_PLATFORMS.includes(platform)) return { error: "Choose a platform from the list." };
    const ids = [...IGDB_PLATFORM_IDS].filter(([, value]) => value === platform).map(([id]) => id);
    where.push("platforms = (" + ids.join(",") + ")");
  }

  const genre = String(query.genre || "");
  if (genre !== "") {
    const m = genre.match(/^([gt])(\d{1,3})$/);
    if (!m || (m[1] === "t" && Number(m[2]) === EROTIC_THEME_ID)) return { error: "Choose a genre from the list." };
    where.push((m[1] === "g" ? "genres" : "themes") + " = (" + Number(m[2]) + ")");
  }

  const type = String(query.type || "");
  if (type !== "") {
    if (!Object.hasOwn(GAME_TYPES, type)) return { error: "Choose a game type from the list." };
    where.push("game_type = (" + GAME_TYPES[type].join(",") + ")");
  }

  const gameMode = String(query.gmode || "");
  if (gameMode !== "") {
    if (!/^\d$/.test(gameMode) || !GAME_MODES.includes(Number(gameMode))) return { error: "Choose a game mode from the list." };
    where.push("game_modes = (" + Number(gameMode) + ")");
  }

  const upcoming = query.upcoming === "1";
  const from = String(query.from || "");
  const to = String(query.to || "");
  if (!upcoming) {
    for (const year of [from, to]) {
      if (year !== "" && (!/^\d{4}$/.test(year) || Number(year) < MIN_YEAR || Number(year) > maxYear)) {
        return { error: "Years must be between " + MIN_YEAR + " and " + maxYear + "." };
      }
    }
    if (from !== "" && to !== "" && Number(from) > Number(to)) return { error: "The \"from\" year must be the same as or before the \"to\" year." };
    if (from !== "") where.push("first_release_date >= " + yearStart(Number(from)));
    if (to !== "") where.push("first_release_date < " + yearStart(Number(to) + 1));
  } else {
    where.push("first_release_date > " + Math.floor(Date.now() / 1000));
  }

  const company = String(query.company || "").replace(/\s+/g, " ").trim();
  if (company !== "" && ([...company].length < 2 || [...company].length > 60)) {
    return { error: "The developer or publisher name must be 2 to 60 characters." };
  }
  const companyText = company.replace(/[\\"*]/g, " ").replace(/\s+/g, " ").trim();
  if (company !== "" && Buffer.byteLength(companyText) < 2) {
    return { error: "Type at least 2 letters or numbers for the developer or publisher." };
  }

  const sort = SORTS.includes(query.sort) ? query.sort : "best";
  return { where, company: companyText, upcoming, sort, any: where.length > 0 || companyText !== "" };
};

// sort popular or best
const sortClause = (filters, hasName) => {
  if (filters.sort === "popular" || (filters.sort === "best" && !hasName)) {
    const field = filters.upcoming ? "hypes" : "total_rating_count";
    return { where: [field + " != null"], sort: " sort " + field + " desc;" };
  }
  return { where: [], sort: " sort first_release_date desc;" };
};

module.exports = { readFilters, sortClause };
