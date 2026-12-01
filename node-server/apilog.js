// the api_log table: one row for every call to or from an outside service (api-log.jsonl when MySQL is down)
// Name : NASSER TURKI WAHBU

const fs = require("fs");
const path = require("path");

const FALLBACK_FILE = path.join(__dirname, "api-log.jsonl");
const FALLBACK_MAX = 5 * 1024 * 1024;   // the file starts again after 5 MB

const BODY_MAX = 4000;   // what was sent and what came back are cut to 4 KB each
const SECRET_NAME = /pass(word)?|secret|token|ticket|api[-_]?key|^key$|authorization|signature|^sig$|^pass$/i;
const EMAIL = /([A-Za-z0-9._%+-])[A-Za-z0-9._%+-]*@([A-Za-z0-9.-]+\.[A-Za-z]{2,})/g;

let pool = null;
let triedPool = false;
let warned = false;
let usedStoreUser = false;   // the log user was refused, so the store's own database user writes the log
let noBodies = false;   // the table has no body columns yet (the ALTER TABLE in the notes was not run)

// a value as text, cut to max
const cut = (value, max) => (value === null || value === undefined ? null : String(value).slice(0, max));

// a json value with every secret field hidden
const hideFields = (value) => {
  if (Array.isArray(value)) return value.map(hideFields);
  if (value && typeof value === "object") {
    return Object.fromEntries(Object.entries(value).map(([k, v]) => [k, SECRET_NAME.test(k) && v !== "" && v !== null ? "***" : hideFields(v)]));
  }
  return value;
};

// what was sent or came back, safe to keep: secrets and emails masked, cut to BODY_MAX
const safeBody = (body) => {
  if (body === null || body === undefined || body === "") return null;
  if (Buffer.isBuffer(body)) return "(" + body.length + " bytes of binary data)";
  let text = typeof body === "string" ? body : body instanceof URLSearchParams ? body.toString() : JSON.stringify(body);
  // each line on its own: json gets its secret fields hidden, form or query text its secret name=value pairs
  const maskLine = (line) => {
    try {
      return JSON.stringify(hideFields(JSON.parse(line)), null, 1);
    } catch (e) {
      return line.replace(/([?&]|^)([^=&?\s]+)=([^&\s]*)/g, (all, start, name, value) => (SECRET_NAME.test(name) && value ? start + name + "=***" : all));
    }
  };
  try {
    text = JSON.stringify(hideFields(JSON.parse(text)), null, 1);
  } catch (e) {
    text = text.split("\n").map(maskLine).join("\n");
  }
  // anything still left: "password": "..." inside text that isn't valid json, bearer tokens, emails
  text = text.replace(/"([^"]{1,40})"(\s*:\s*)"((?:[^"\\]|\\.)*)"/g, (all, name, colon, value) => (SECRET_NAME.test(name) && value ? '"' + name + '"' + colon + '"***"' : all))
    .replace(/Bearer\s+[A-Za-z0-9._~+\/-]+=*/g, "Bearer ***").replace(EMAIL, "$1***@$2");
  return text.length > BODY_MAX ? text.slice(0, BODY_MAX) + "\n... (cut, " + text.length + " characters in all)" : text;
};

// the query part of a url, for the request column (the endpoint column keeps the path only)
const queryOf = (url) => {
  try {
    const q = new URL(url).search;
    return q ? "query: " + decodeURIComponent(q.slice(1)) : "";
  } catch (e) {
    return "";
  }
};

// the MySQL pool with the insert-only user, made once
const getPool = () => {
  if (triedPool) return pool;
  triedPool = true;
  const user = process.env.LOG_DB_USER || "";
  if (user === "") {
    console.warn("LOG_DB_USER is not set in .env, the API log is written to api-log.jsonl.");
    return null;
  }
  try {
    const mysql = require("mysql2/promise");
    pool = mysql.createPool({
      host: process.env.DB_HOST || "localhost",
      port: Number(process.env.DB_PORT || 3306),
      user,
      password: process.env.LOG_DB_PASS || "",
      database: process.env.DB_NAME || "gamestore_db",
      connectionLimit: 2,
      connectTimeout: 3000,
      timezone: "local",
    });
  } catch (e) {
    console.warn("mysql2 is not installed (run npm install in node-server), the API log is written to api-log.jsonl.");
    pool = null;
  }
  return pool;
};

// a row in api-log.jsonl
const toFile = (row) => {
  try {
    const stat = fs.existsSync(FALLBACK_FILE) ? fs.statSync(FALLBACK_FILE) : null;
    if (stat && stat.size > FALLBACK_MAX) fs.writeFileSync(FALLBACK_FILE, "");
    fs.appendFileSync(FALLBACK_FILE, JSON.stringify({ ...row, created_at: new Date().toISOString() }) + "\n");
  } catch (e) {
    // the log must never break a request
  }
};

// writes one row, never throws and never waits for MySQL
const logCall = (call) => {
  const row = {
    service: cut(call.service || "unknown", 30),
    direction: call.direction === "in" ? "in" : "out",
    method: cut(call.method || "GET", 8),
    endpoint: cut(call.endpoint || "/", 200),
    status: Number.isInteger(call.status) ? call.status : null,
    ok: call.ok !== undefined ? (call.ok ? 1 : 0) : (Number.isInteger(call.status) && call.status >= 200 && call.status < 400 ? 1 : 0),
    duration_ms: Math.max(0, Math.round(Number(call.ms) || 0)),
    detail: cut(call.detail, 255),
    error: cut(call.error, 255),
    ip: cut(call.ip, 45),
    request_body: safeBody(call.sent),
    response_body: safeBody(call.got),
  };
  const db = getPool();
  if (!db) {
    toFile(row);
    return;
  }
  const cols = [row.service, row.direction, row.method, row.endpoint, row.status, row.ok, row.duration_ms, row.detail, row.error, row.ip];
  const insert = noBodies
    ? db.execute("INSERT INTO api_log (service, direction, method, endpoint, status, ok, duration_ms, detail, error, ip) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", cols)
    : db.execute("INSERT INTO api_log (service, direction, method, endpoint, status, ok, duration_ms, detail, error, ip, request_body, response_body) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
      [...cols, row.request_body, row.response_body]);
  insert.catch((e) => {
    if (!noBodies && e.code === "ER_BAD_FIELD_ERROR") {   // old table: keep the summary, say once how to add the columns
      noBodies = true;
      console.warn("api_log: the table has no request_body / response_body yet, run the ALTER TABLE from the notes. Saving the summary only.");
      logCall(call);
      return;
    }
    if (!usedStoreUser && e.code === "ER_ACCESS_DENIED_ERROR" && process.env.DB_USER) {   // no log user here (Docker): use the store's own user
      usedStoreUser = true;
      try {
        pool = require("mysql2/promise").createPool({
          host: process.env.DB_HOST || "localhost", port: Number(process.env.DB_PORT || 3306), user: process.env.DB_USER,
          password: process.env.DB_PASS || "", database: process.env.DB_NAME || "gamestore_db", connectionLimit: 2, connectTimeout: 3000, timezone: "local",
        });
        console.warn("api_log: " + (process.env.LOG_DB_USER || "the log user") + " was refused, using " + process.env.DB_USER + " to write the log.");
        logCall(call);
        return;
      } catch (err) {
        // fall through to the file
      }
    }
    if (!warned) {
      warned = true;
      console.warn("api_log: MySQL refused the row (" + e.message + "), writing to api-log.jsonl until restart.");
    }
    toFile(row);
  });
};

// the path without the query, so no key reaches the log
const endpointOf = (url) => {
  try {
    return new URL(url).pathname;
  } catch (e) {
    return String(url).split("?")[0];
  }
};

// fetch() that writes its own api_log row, with what was sent and what came back
const loggedFetch = async (service, url, options = {}, extra = {}) => {
  const started = Date.now();
  const method = (options.method || "GET").toUpperCase();
  const sent = [queryOf(url), options.body ? String(options.body instanceof URLSearchParams ? options.body.toString() : options.body) : ""]
    .filter(Boolean).join("\n");
  const row = { service, direction: "out", method, endpoint: extra.endpoint || endpointOf(url), detail: extra.detail, sent };
  try {
    const res = await fetch(url, options);
    const done = { ...row, status: res.status, ms: Date.now() - started, error: res.ok ? null : "HTTP " + res.status };
    const type = String(res.headers.get("content-type") || "");
    if (/json|text|xml/i.test(type) || type === "") {
      res.clone().text().then((got) => logCall({ ...done, got }), () => logCall(done));   // the caller still reads the answer
    } else {
      logCall({ ...done, got: "(" + (res.headers.get("content-length") || "?") + " bytes of " + type + ")" });
    }
    return res;
  } catch (e) {
    const why = e.name === "TimeoutError" ? "no answer in time" : e.message;
    logCall({ ...row, status: null, ms: Date.now() - started, error: why });
    throw e;
  }
};

module.exports = { logCall, loggedFetch, endpointOf, safeBody, queryOf };
