// downloads the igdb cover so the browser can upload it to php
// Name : NASSER TURKI WAHBU 

const { igdbRequest, cachedCover } = require("./igdb");
const { coverBig } = require("./rules");
const { logCall } = require("../apilog");

const MAX_BYTES = 2 * 1024 * 1024;
const IMAGE_TYPES = ["image/jpeg", "image/png", "image/webp"];

// GET /cover/:id
const coverRoute = async (req, res) => {
  const raw = String(req.params.id || "");
  const id = /^\d+$/.test(raw) ? Number(raw) : 0;
  if (id < 1 || id > 2147483647) {
    res.status(422).json({ error: "The selected IGDB game is not valid. Search for it again." });
    return;
  }

  // the cover from the last search, or ask igdb once
  let url = cachedCover(id);
  if (!url) {
    let found;
    try {
      found = await igdbRequest("games", "fields cover.url; where id = " + id + "; limit 1;");
    } catch (e) {
      console.error("cover: " + e.message);
      res.status(502).json({ error: "Could not download the cover from IGDB (" + e.message + "). Upload a cover yourself and save again." });
      return;
    }
    if (!Array.isArray(found) || !found.length) {
      res.status(404).json({ error: "IGDB has no game with id " + id + ". Search for it again." });
      return;
    }
    url = found[0].cover && found[0].cover.url;
    if (!url) {
      res.status(404).json({ error: "IGDB has no cover for this game - upload one." });
      return;
    }
  }

  const big = coverBig(url);
  let parsed = null;
  try {
    parsed = new URL(big);
  } catch (e) {
    parsed = null;
  }
  if (!parsed || parsed.protocol !== "https:" || parsed.hostname !== "images.igdb.com") {
    res.status(502).json({ error: "Unexpected cover address from IGDB." });
    return;
  }

  const started = Date.now();
  let imgStatus = null;
  try {
    const img = await fetch(parsed.href, { redirect: "error", signal: AbortSignal.timeout(20000) });
    imgStatus = img.status;
    if (img.status !== 200) throw new Error("HTTP " + img.status);
    const type = String(img.headers.get("content-type") || "").split(";")[0].trim().toLowerCase();
    if (!IMAGE_TYPES.includes(type)) throw new Error("not an image");
    if (Number(img.headers.get("content-length") || 0) > MAX_BYTES) throw new Error("larger than 2 MB");
    const bytes = Buffer.from(await img.arrayBuffer());
    if (!bytes.length) throw new Error("empty file");
    if (bytes.length > MAX_BYTES) throw new Error("larger than 2 MB");
    logCall({ service: "igdb-image", direction: "out", method: "GET", endpoint: parsed.pathname, status: imgStatus, ms: Date.now() - started,
      detail: "cover " + id });
    res.set("Content-Type", type);
    res.set("Cache-Control", "no-store");
    res.send(bytes);
  } catch (e) {
    logCall({ service: "igdb-image", direction: "out", method: "GET", endpoint: parsed.pathname, status: imgStatus, ms: Date.now() - started,
      ok: false, detail: "cover " + id, error: e.message });
    console.error("cover: " + e.message);
    res.status(502).json({ error: "Could not download the cover from IGDB (" + e.message + "). Upload a cover yourself and save again." });
  }
};

module.exports = { coverRoute };
