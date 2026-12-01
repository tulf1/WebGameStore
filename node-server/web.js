// tiny web server on node's built-in http, so the service
// needs no express. Used by igdb-api/server.js and partner-api/server.js
// Name : NASSER TURKI WAHBU

const http = require("http");

const MAX_BODY = 32 * 1024;   // a POST body (a partner gift code is a few hundred bytes)

// same calls the service used from express: use, get, post, listen
// onDone(req, status, ms) runs after each answer is sent (the api_log row)
const createApp = ({ onDone = null, errorText = "The service had an error." } = {}) => {
  const stack = [];

  // "/cover/:id" against "/cover/12" gives { id: "12" }, or null when it doesn't match
  const matchPath = (pattern, pathname) => {
    const want = pattern.split("/");
    const got = pathname.split("/");
    if (want.length !== got.length) return null;
    const params = {};
    for (let i = 0; i < want.length; i++) {
      if (want[i].startsWith(":")) {
        try {
          params[want[i].slice(1)] = decodeURIComponent(got[i]);
        } catch (e) {
          return null;
        }
      } else if (want[i] !== got[i]) {
        return null;
      }
    }
    return params;
  };

  // reads a POST body, at most MAX_BODY bytes
  const readBody = (rawReq) => new Promise((resolve) => {
    if (rawReq.method === "GET" || rawReq.method === "HEAD" || rawReq.method === "OPTIONS") {
      resolve({ text: "", tooBig: false });
      return;
    }
    const chunks = [];
    let size = 0;
    let tooBig = false;
    rawReq.on("data", (chunk) => {
      size += chunk.length;
      if (size > MAX_BODY) tooBig = true;
      else chunks.push(chunk);
    });
    rawReq.on("end", () => resolve({ text: tooBig ? "" : Buffer.concat(chunks).toString("utf8"), tooBig }));
    rawReq.on("error", () => resolve({ text: "", tooBig: false }));
  });

  // one request through the middleware and routes in order
  const handle = async (rawReq, rawRes) => {
    const started = Date.now();
    const url = new URL(rawReq.url, "http://127.0.0.1");
    const body = await readBody(rawReq);
    let json;
    let jsonError = false;
    if (body.text !== "") {
      try {
        json = JSON.parse(body.text);
      } catch (e) {
        jsonError = true;
      }
    }
    // "::ffff:192.168.43.5" -> "192.168.43.5"
    const ip = String(rawReq.socket.remoteAddress || "").replace(/^::ffff:/, "");

    const req = {
      method: rawReq.method,
      path: url.pathname,
      query: Object.fromEntries(url.searchParams),
      params: {},
      ip,
      isLocal: ip === "127.0.0.1" || ip === "::1",
      rawBody: body.text,
      body: json,
      bodyTooBig: body.tooBig,
      jsonError,
      log: {},   // routes put a detail or an error here for the api_log row
      get: (name) => rawReq.headers[String(name).toLowerCase()],
    };
    const res = {
      set(name, value) {
        if (typeof name === "object") Object.entries(name).forEach(([k, v]) => rawRes.setHeader(k, v));
        else rawRes.setHeader(name, value);
        return res;
      },
      status(code) {
        rawRes.statusCode = code;
        return res;
      },
      json(data) {
        const text = JSON.stringify(data);
        req.log.answer = text;   // what we answered, for the api_log row
        rawRes.setHeader("Content-Type", "application/json; charset=utf-8");
        rawRes.end(text);
      },
      send(text) {
        req.log.answer = text;
        rawRes.end(text);
      },
      end() {
        rawRes.end();
      },
    };

    if (onDone) {
      rawRes.on("finish", () => {
        try {
          onDone(req, rawRes.statusCode, Date.now() - started);
        } catch (e) {
          console.error("server: " + e.message);
        }
      });
    }

    let i = 0;
    const next = () => {
      const layer = stack[i++];
      if (!layer) return;
      if (layer.method) {
        if (layer.method !== req.method) return next();
        const params = matchPath(layer.path, req.path);
        if (!params) return next();
        req.params = params;
      }
      Promise.resolve()
        .then(() => layer.fn(req, res, next))
        .catch((e) => {
          console.error("server: " + e.message);
          req.log.error = e.message;
          if (!rawRes.headersSent) res.status(500).json({ error: errorText });
        });
    };
    next();
  };

  return {
    use(fn) {
      stack.push({ fn });
    },
    get(path, fn) {
      stack.push({ method: "GET", path, fn });
    },
    post(path, fn) {
      stack.push({ method: "POST", path, fn });
    },
    listen(port, host, done) {
      const server = http.createServer((rq, rs) => {
        handle(rq, rs).catch((e) => {
          console.error("server: " + e.message);
          if (!rs.headersSent) {
            rs.statusCode = 500;
            rs.end();
          }
        });
      });
      server.requestTimeout = 30000;   // a stuck caller can't hold a connection
      return server.listen(port, host, done);
    },
  };
};

module.exports = { createApp };
