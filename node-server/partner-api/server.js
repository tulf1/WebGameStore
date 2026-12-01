// the partner API on port 3001 (open to the Wi-Fi), started by ../igdb-api/server.js
// Name : NASSER TURKI WAHBU

const os = require("os");
const { createApp } = require("../web");
const { setting } = require("../env");
const { logCall } = require("../apilog");
const { partnerRoutes, startRetries } = require("./partner");

let isRunning = false;

// this laptop's Wi-Fi addresses, to give the partner
const lanAddresses = () => Object.values(os.networkInterfaces()).flat()
  .filter((a) => a && a.family === "IPv4" && !a.internal).map((a) => a.address);

// starts the partner API unless it is off or not set up
const start = () => {
  if (setting("PARTNER_API", "on") === "off") {
    console.log("Partner API is off (PARTNER_API=off in .env).");
    return;
  }
  if (setting("API_SERVICE_SECRET").length < 32) {
    console.warn("Partner API not started: API_SERVICE_SECRET in .env must be at least 32 characters.");
    return;
  }
  if (setting("PARTNER_KEY").length < 16) {
    console.warn("PARTNER_KEY in .env is missing or shorter than 16 characters: every gift code from the partner gets 401.");
  }
  if (setting("PARTNER_SEND_URL") === "") {
    console.warn("PARTNER_SEND_URL is not set in .env: no gift codes are made for the partner yet.");
  }

  const port = Number(setting("API_SERVICE_PORT", "3001"));
  const host = setting("API_SERVICE_HOST", "0.0.0.0");

  // an api_log row for every outside request
  const app = createApp({
    errorText: "The partner API had an error.",
    onDone: (req, status, ms) => {
      if (req.path.startsWith("/internal/") || req.path === "/favicon.ico") return;
      logCall({ service: "partner", direction: "in", method: req.method, endpoint: req.path, status, ms,
        detail: req.log.detail, error: status >= 400 ? req.log.error || "HTTP " + status : null, ip: req.ip,
        sent: req.rawBody, got: req.log.answer });
    },
  });
  app.get("/favicon.ico", (req, res) => {
    res.status(204).end();
  });
  partnerRoutes(app);
  app.use((req, res) => {
    res.status(404).json({ error: "Not found" });
  });

  app.listen(port, host, () => {
    isRunning = true;
    console.log("Partner API running on port " + port + ".");
    for (const ip of lanAddresses()) {
      console.log("  Partner endpoint: http://" + ip + ":" + port + "/api/coupons   health: http://" + ip + ":" + port + "/api/health");
    }
    startRetries();
  }).on("error", (e) => {
    // the IGDB search keeps running
    console.error(e.code === "EADDRINUSE"
      ? "Partner API not started: port " + port + " is already in use."
      : "Partner API not started: " + e.message);
  });
};

module.exports = { start, running: () => isRunning };
