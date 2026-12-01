// critic and player scores of one game: OpenCritic (critics) and Steam (players), IGDB only gives the name and Steam id
// Name : NASSER TURKI WAHBU

const { igdbRequest } = require("./igdb");
const { hasBadWord } = require("./wordfilter");
const { loggedFetch } = require("../apilog");
const { freshSetting } = require("../env");

const OC_HOST = "opencritic-api.p.rapidapi.com";
const STEAM_REVIEWS = "https://api.steampowered.com/IUserReviewsService/GetAppReviews/v1/";
const STEAM_NEWS = "https://api.steampowered.com/ISteamNews/GetNewsForApp/v2/";
const STEAM_PLAYING = "https://api.steampowered.com/ISteamUserStats/GetNumberOfCurrentPlayers/v1/";
const STEAM_SOURCE = 1;   // IGDB external game source id of Steam
const KEY_NAME = "OPENCRITIC_KEY";

const clip = (text, max) => {
  const clean = String(text || "").replace(/\[\/?[a-z0-9*=]+[^\]]*\]/gi, " ").replace(/\s+/g, " ").trim();
  return clean.length > max ? clean.slice(0, max - 1).replace(/\s+\S*$/, "") + "…" : clean;
};

const whole = (value, min, max) => {
  const n = Math.round(Number(value));
  return Number.isFinite(n) && n >= min && n <= max ? n : null;
};

const sameName = (a, b) => String(a).toLowerCase().replace(/[^a-z0-9]/g, "") === String(b).toLowerCase().replace(/[^a-z0-9]/g, "");

// one call to the OpenCritic API on RapidAPI
const openCritic = async (path, key) => {
  const res = await loggedFetch("opencritic", "https://" + OC_HOST + path, {
    headers: { "x-rapidapi-key": key, "x-rapidapi-host": OC_HOST, Accept: "application/json" },
    signal: AbortSignal.timeout(12000),
  });
  if (res.status === 401 || res.status === 403) {
    throw new Error("RapidAPI refused " + KEY_NAME + " (HTTP " + res.status + "). Check the key in .env and that you pressed Subscribe on the OpenCritic API page.");
  }
  if (res.status === 429) throw new Error("the daily limit of " + KEY_NAME + " is used up, try again tomorrow.");
  if (!res.ok) throw new Error("OpenCritic answered HTTP " + res.status + ".");
  return res.json();
};

// the OpenCritic id of a game name, only when the name matches
const findOpenCriticId = async (name, key) => {
  const list = await openCritic("/meta/search?criteria=" + encodeURIComponent(String(name).slice(0, 100)), key);
  const games = (Array.isArray(list) ? list : []).filter((g) => g && g.id && (!g.relation || g.relation === "game"));
  const match = games.find((g) => sameName(g.name, name)) || games.find((g) => Number(g.dist) <= 0.1);
  return match ? Number(match.id) : null;
};

// "8.5 / 10", "4 / 5 stars" or a word like "Recommended"
const criticScoreText = (review) => {
  const format = review.ScoreFormat || {};
  const options = Array.isArray(format.options) ? format.options : [];
  const option = options.find((o) => Number(o.val) === Number(review.score));
  if (option && option.label) return String(option.label);
  if (format.isNumeric && Number(format.base) > 0 && Number(review.score) <= Number(format.base)) {
    return Number(Number(review.score).toFixed(1)) + " / " + Number(format.base);
  }
  return whole(review.npScore, 0, 100) !== null ? whole(review.npScore, 0, 100) + " / 100" : "";
};

// score, tier and a few reviews from OpenCritic
const openCriticRatings = async (id, key) => {
  const game = await openCritic("/game/" + id, key);
  const reviews = await openCritic("/review/game/" + id + "?sort=newest", key).catch(() => []);
  const picked = (Array.isArray(reviews) ? reviews : [])
    .filter((r) => r && r.snippet && r.Outlet && r.Outlet.name && !hasBadWord(r.snippet))
    .sort((a, b) => Number(Boolean(b.Outlet.isContributor)) - Number(Boolean(a.Outlet.isContributor)))
    .slice(0, 6)
    .map((r) => ({
      outlet: clip(r.Outlet.name, 80),
      author: clip(Array.isArray(r.Authors) && r.Authors[0] ? r.Authors[0].name : "", 80),
      score: whole(r.npScore, 0, 100),
      score_text: clip(criticScoreText(r), 30),
      snippet: clip(r.snippet, 320),
      url: /^https?:\/\//.test(String(r.externalUrl || "")) ? String(r.externalUrl).slice(0, 255) : "",
      date: String(r.publishedDate || "").slice(0, 10),
    }));
  return {
    id,
    score: whole(game.topCriticScore, 0, 100),
    percent: whole(game.percentRecommended, 0, 100),
    tier: clip(game.tier, 20),
    count: whole(game.numReviews, 0, 100000) || whole(game.numTopCriticReviews, 0, 100000),
    url: /^https:\/\/opencritic\.com\//.test(String(game.url || "")) ? String(game.url) : "https://opencritic.com/game/" + id + "/-",
    reviews: picked,
  };
};

// one call to Steam's review API (no key needed)
const steamCall = async (input) => {
  const res = await loggedFetch("steam", STEAM_REVIEWS + "?input_json=" + encodeURIComponent(JSON.stringify(input)),
    { headers: { Accept: "application/json" }, signal: AbortSignal.timeout(12000) }, { detail: "app " + input.appid });
  if (!res.ok) throw new Error("Steam answered HTTP " + res.status);
  const body = await res.json();
  return (body && body.response) || {};
};

// "Very Positive", the totals and 3 helpful English reviews from Steam players
const steamRatings = async (appid) => {
  const all = await steamCall({ appid, filter: 0, languages: ["all"], day_range: 0, review_type: 0, num_per_page: 1 });
  const summary = all.query_summary || {};
  if (!whole(summary.total_reviews, 1, 1e9)) return null;
  const english = await steamCall({ appid, filter: 0, languages: ["english"], day_range: 0, review_type: 0, num_per_page: 20 }).catch(() => ({}));
  const reviews = (english.reviews || [])
    .filter((r) => r && typeof r.review === "string" && r.review.length >= 60 && !/https?:\/\//i.test(r.review) && !hasBadWord(r.review))
    .slice(0, 3)
    .map((r) => ({
      positive: r.voted_up === true,
      text: clip(r.review, 280),
      hours: Math.round(Number((r.author && r.author.playtime_at_review) || 0) / 60),
      helpful: whole(r.votes_up, 0, 1e9) || 0,
      date: r.timestamp_created ? new Date(r.timestamp_created * 1000).toISOString().slice(0, 10) : "",
    }));
  return {
    appid,
    desc: clip(summary.review_score_desc, 40),
    positive: whole(summary.total_positive, 0, 1e9) || 0,
    total: whole(summary.total_reviews, 0, 1e9),
    url: "https://store.steampowered.com/app/" + appid + "/",
    reviews,
  };
};

// Steam news text without BBCode, HTML and image tokens
const plainText = (text) => String(text || "")
  .replace(/\{STEAM_CLAN_IMAGE\}\S*/g, " ")
  .replace(/\[\/?[a-z0-9*]+(=[^\]]*)?\]/gi, " ")
  .replace(/<[^>]*>/g, " ")
  .replace(/&nbsp;/g, " ").replace(/&amp;/g, "&").replace(/&quot;/g, '"').replace(/&#39;/g, "'").replace(/&lt;/g, "<").replace(/&gt;/g, ">")
  .replace(/https?:\/\/\S+/g, " ")
  .replace(/\s+/g, " ")
  .trim();

// the game's Steam community: players in game now and the latest announcements from its developers
const steamCommunity = async (appid) => {
  const get = async (url, detail) => {
    const res = await loggedFetch("steam", url, { headers: { Accept: "application/json" }, signal: AbortSignal.timeout(12000) }, { detail });
    if (!res.ok) throw new Error("Steam answered HTTP " + res.status);
    return res.json();
  };
  const [news, playing] = await Promise.all([
    get(STEAM_NEWS + "?appid=" + appid + "&count=15&maxlength=600&format=json", "news app " + appid).catch(() => ({})),
    get(STEAM_PLAYING + "?appid=" + appid, "players app " + appid).catch(() => ({})),
  ]);
  const items = ((news.appnews && news.appnews.newsitems) || [])
    .filter((n) => n && n.feedname === "steam_community_announcements" && n.title)
    .map((n) => ({
      title: clip(plainText(n.title), 120),
      text: clip(plainText(n.contents), 260),
      url: /^https:\/\//.test(String(n.url || "")) ? String(n.url).slice(0, 255) : "",
      date: n.date ? new Date(n.date * 1000).toISOString().slice(0, 10) : "",
    }))
    .filter((n) => n.title && !hasBadWord(n.title + " " + n.text))
    .slice(0, 3);
  const now = playing.response && playing.response.result === 1 ? whole(playing.response.player_count, 0, 1e8) : null;
  return { appid, playersNow: now, news: items };
};

// the game's name and its Steam app id from IGDB
const igdbGame = async (igdbId) => {
  const fields = "fields name, external_games.uid, external_games.";
  let rows;
  try {
    rows = await igdbRequest("games", fields + "external_game_source; where id = " + igdbId + ";");
  } catch (e) {
    rows = await igdbRequest("games", fields + "category; where id = " + igdbId + ";");   // older IGDB field name
  }
  const game = Array.isArray(rows) && rows[0] ? rows[0] : null;
  if (!game) return null;
  const steam = (game.external_games || []).find((x) => Number(x.external_game_source || x.category) === STEAM_SOURCE);
  return {
    name: String(game.name || ""),
    steam: steam && /^\d{1,10}$/.test(String(steam.uid)) ? Number(steam.uid) : null,
  };
};

// everything for one game; ocId and steamId replace the automatic match when the admin fixed it
// notes say why something is missing, problem: true when the admin has to fix something
const gameRatings = async (igdbId, ocId = null, steamId = null) => {
  const game = await igdbGame(igdbId);
  if (!game) throw new Error("IGDB has no game " + igdbId);
  const result = { game, opencritic: null, steam: null, community: null, notes: [] };
  const note = (text, problem = false) => result.notes.push({ text, problem });

  const key = freshSetting(KEY_NAME);
  if (!key) {
    note("No critic reviews: " + KEY_NAME + " is empty in .env. Put your RapidAPI key for the OpenCritic API there, like " + KEY_NAME + "=your-key.", true);
  } else {
    try {
      const id = ocId || (await findOpenCriticId(game.name, key));
      if (id) result.opencritic = await openCriticRatings(id, key);
      else note("OpenCritic has no game called " + game.name + ". Paste its OpenCritic link if it has another name there.", true);
      if (result.opencritic && result.opencritic.score === null) note("OpenCritic has no critic score for this game yet.");
    } catch (e) {
      note("OpenCritic: " + e.message, true);
    }
  }

  const appid = steamId || game.steam;
  if (appid) {
    try {
      result.steam = await steamRatings(appid);
      if (!result.steam) note("Steam has no player reviews for this game yet.");
    } catch (e) {
      note("Steam: " + e.message, true);
    }
    result.community = await steamCommunity(appid).catch(() => null);
    if (result.community && !result.community.news.length) note("Steam has no news from the developers of this game.");
  } else {
    note("This game is not on Steam, so there are no player reviews.");
  }
  return result;
};

module.exports = { gameRatings, plainText, steamCommunity };
