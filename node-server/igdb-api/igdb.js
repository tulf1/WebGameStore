// twitch token, igdb requests and the cover cache
// Name : NASSER TURKI WAHBU 

const { logCall } = require("../apilog");

const IGDB_BASE_URL = "https://api.igdb.com/v4";
const TWITCH_TOKEN_URL = "https://id.twitch.tv/oauth2/token";

// the token only lives in memory
let token = null;

// error that keeps the igdb http status
const igdbError = (message, status = 0) => Object.assign(new Error(message), { status });

// Returns a valid Twitch app access token
const getToken = async (forceRefresh = false) => {
  const clientId = process.env.IGDB_CLIENT_ID || "";
  const clientSecret = process.env.IGDB_CLIENT_SECRET || "";
  if (clientId === "" || clientSecret === "" || clientId === "your_client_id_here") {
    throw igdbError("IGDB keys are missing — fill in IGDB_CLIENT_ID and IGDB_CLIENT_SECRET in .env");
  }

  // Cached token still good
  const now = Math.floor(Date.now() / 1000);
  if (!forceRefresh && token && token.expires_at > now + 86400) {
    return token.access_token;
  }

  // Otherwise request a new one
  let res;
  let body;
  const started = Date.now();
  const form = new URLSearchParams({ client_id: clientId, client_secret: clientSecret, grant_type: "client_credentials" });
  try {
    res = await fetch(TWITCH_TOKEN_URL, { method: "POST", body: form, signal: AbortSignal.timeout(15000) });
    body = await res.text();
  } catch (e) {
    logCall({ service: "twitch", direction: "out", method: "POST", endpoint: "/oauth2/token", status: null, ms: Date.now() - started, error: e.message, sent: form });
    throw igdbError("Could not reach Twitch: " + e.message);
  }
  // the client secret and the token are masked in the log
  logCall({ service: "twitch", direction: "out", method: "POST", endpoint: "/oauth2/token", status: res.status, ms: Date.now() - started,
    error: res.status === 200 ? null : "HTTP " + res.status, sent: form, got: body });
  let data = null;
  try {
    data = JSON.parse(body);
  } catch (e) {
    data = null;
  }
  if (res.status !== 200 || !data || !data.access_token) {
    // Twitch's full answer goes to service.log
    console.error("Twitch token request failed (HTTP " + res.status + "): " + body);
    throw igdbError("Twitch token request failed (HTTP " + res.status + "). Check IGDB_CLIENT_ID and IGDB_CLIENT_SECRET in .env.");
  }

  token = { access_token: data.access_token, expires_at: Math.floor(Date.now() / 1000) + Number(data.expires_in || 0) };
  return token.access_token;
};

// post api igd breturns the decoded array.
const igdbRequest = async (endpoint, body) => {
  for (let attempt = 0; attempt < 2; attempt++) {
    if (attempt === 1) await getToken(true);
    const access = await getToken();
    let res;
    let text;
    const started = Date.now();
    try {
      res = await fetch(IGDB_BASE_URL + "/" + endpoint, {
        method: "POST",
        headers: { "Client-ID": process.env.IGDB_CLIENT_ID, Authorization: "Bearer " + access, Accept: "application/json" },
        body,
        signal: AbortSignal.timeout(15000),
      });
      text = await res.text();
    } catch (e) {
      logCall({ service: "igdb", direction: "out", method: "POST", endpoint: "/v4/" + endpoint, status: null, ms: Date.now() - started, error: e.message, sent: body });
      throw igdbError("Could not reach IGDB (" + e.message + ").");
    }
    logCall({ service: "igdb", direction: "out", method: "POST", endpoint: "/v4/" + endpoint, status: res.status, ms: Date.now() - started,
      error: res.status === 200 ? null : "HTTP " + res.status, sent: body, got: text });
    if (res.status === 401) continue;
    if (res.status !== 200) throw igdbError("IGDB answered HTTP " + res.status + ".", res.status);
    let data;
    try {
      data = JSON.parse(text);
    } catch (e) {
      data = null;
    }
    if (data === null || typeof data !== "object") {
      throw igdbError("IGDB sent a response that is not valid JSON.");
    }
    return data;
  }
  throw igdbError("IGDB rejected the access token twice. Check the keys in .env.");
};

// igdb_id cover url from the last searches, 30 min, at most 1000
const COVER_LIFE = 30 * 60 * 1000;
const COVER_MAX = 1000;
const covers = new Map();

const rememberCover = (igdbId, url) => {
  if (!url) return;
  covers.delete(igdbId);
  covers.set(igdbId, { url, at: Date.now() });
  while (covers.size > COVER_MAX) covers.delete(covers.keys().next().value);
};

const cachedCover = (igdbId) => {
  const hit = covers.get(igdbId);
  if (!hit) return null;
  if (Date.now() - hit.at > COVER_LIFE) {
    covers.delete(igdbId);
    return null;
  }
  return hit.url;
};

module.exports = { igdbRequest, rememberCover, cachedCover };
