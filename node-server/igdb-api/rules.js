// which igdb games the store can sell, and their release dates
// Name : NASSER TURKI WAHBU 

const { IGDB_PLATFORM_IDS } = require("./platforms");
const { hasBadWord } = require("./wordfilter");

// hide normal game 18 true for hide
const HIDE_PEGI_18 = false;

// IGDB game_type ids that aren't a sellable game
const EXCLUDED_GAME_TYPES = [1, 5, 6, 7, 13, 14];

//IGDB remove unsafe game
const EROTIC_THEME_ID = 42;

// hide games whose age rating says sexual content or nudity
const HIDE_SEXUAL_CONTENT = false;

// the words the rating boards and IGDB tags use
const SEXUAL_TEXT = /\bsex\b|\bsexual[\s-]+(content|themes|violence)\b|\bsexy\b|\bnud(e|es|ity)\b/i;

// tags and names of games made for adults always hidden
// game like The Witcher 3 has sexual content in its rating but none of these
const ADULT_TEXT = /\b(hentai|ecchi|nsfw|porn\w*|erotic\w*|adults?[\s-]+only)\b/i;

const MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];

// True for games the store must never show
const isUnsafe = (game) => {
  for (const theme of game.themes || []) {
    const isObj = theme !== null && typeof theme === "object";
    const id = Number(isObj ? theme.id || 0 : theme) || 0;
    const name = isObj ? String(theme.name || "").toLowerCase() : "";
    if (id === EROTIC_THEME_ID || name === "erotic") return true;
  }
  for (const r of game.age_ratings || []) {
    const org = String((r.organization && r.organization.name) || "").trim().toUpperCase();
    const rating = String((r.rating_category && r.rating_category.rating) || "").trim().toUpperCase();
    if (org === "ESRB" && (rating === "AO" || rating.includes("ADULTS ONLY"))) return true;
    if (HIDE_PEGI_18 && org === "PEGI" && (rating === "EIGHTEEN" || rating.replace(/\D/g, "") === "18")) return true;
    if (HIDE_SEXUAL_CONTENT && (r.rating_content_descriptions || []).some((d) => SEXUAL_TEXT.test(String((d && d.description) || "")))) return true;
  }
  if (HIDE_SEXUAL_CONTENT && (game.keywords || []).some((k) => SEXUAL_TEXT.test(String((k && k.name) || "")))) return true;
  // made for adults the word filter finds a bad word in the name
  const name = String(game.name || "");
  if (ADULT_TEXT.test(name) || (game.keywords || []).some((k) => ADULT_TEXT.test(String((k && k.name) || "")))) return true;
  if (hasBadWord(name)) return true;
  return false;
};

// excluded game types like dlc, bundles and updates
const isExcludedType = (game) => game.game_type !== undefined && game.game_type !== null
  && EXCLUDED_GAME_TYPES.includes(Number(game.game_type));

// platform release date and pre-order flag
const platformRelease = (game, storePlatform) => {
  const ids = [...IGDB_PLATFORM_IDS].filter(([, value]) => value === storePlatform).map(([id]) => id);
  let hasEntry = false;
  const dates = [];
  for (const rd of game.release_dates || []) {
    if (ids.includes(Number(rd.platform || 0))) {
      hasEntry = true;
      if (rd.date) dates.push(Number(rd.date));
    }
  }
  let date;
  if (dates.length) date = Math.min(...dates);
  else if (hasEntry) date = null;
  else date = game.first_release_date !== undefined && game.first_release_date !== null ? Number(game.first_release_date) : null;
  return { date, preorder: date === null || date > Math.floor(Date.now() / 1000) };
};

// IGDB cover url
const coverBig = (url) => {
  if (url === null || url === undefined || url === "") return null;
  let out = String(url);
  if (out.startsWith("//")) out = "https:" + out;
  return out.replace(/\/t_[a-z0-9_]+\//, "/t_cover_big/");
};

// unix seconds as "5 Mar 2025"
const dateText = (seconds) => {
  const d = new Date(seconds * 1000);
  return d.getUTCDate() + " " + MONTHS[d.getUTCMonth()] + " " + d.getUTCFullYear();
};

// unix seconds as the utc year
const yearText = (seconds) => String(new Date(seconds * 1000).getUTCFullYear());

module.exports = { isUnsafe, isExcludedType, platformRelease, coverBig, dateText, yearText };
