// reads the GamingStore .env the same way as load_env() in functions.php
// Name : NASSER TURKI WAHBU

const fs = require("fs");
const path = require("path");

const ENV_FILE = path.join(__dirname, "..", ".env");

// puts the .env settings in process.env
const loadEnv = (file = ENV_FILE) => {
  let text = "";
  try {
    text = fs.readFileSync(file, "utf8");
  } catch (e) {
    return false;
  }
  for (const raw of text.replace(/^﻿/, "").split(/\r?\n/)) {
    const line = raw.trim();
    if (line === "" || line[0] === "#" || !line.includes("=")) continue;
    const i = line.indexOf("=");
    const key = line.slice(0, i).trim();
    const value = line.slice(i + 1).trim().replace(/^["']+|["']+$/g, "");
    // a value set in the terminal wins
    if (key && process.env[key] === undefined) process.env[key] = value;
  }
  return true;
};

// one setting, or fallback when it is empty
const setting = (key, fallback = "") => {
  const value = process.env[key];
  return value === undefined || String(value).trim() === "" ? fallback : String(value).trim();
};

// one setting read from .env now, so a key added later works without restarting node
const freshSetting = (key, file = ENV_FILE) => {
  try {
    const line = fs.readFileSync(file, "utf8").split(/\r?\n/).map((l) => l.trim()).find((l) => new RegExp("^" + key + "\\s*=").test(l));
    const value = line ? line.slice(line.indexOf("=") + 1).trim().replace(/^["']+|["']+$/g, "") : "";
    if (value) return value;
  } catch (e) {}
  return setting(key);
};

module.exports = { loadEnv, setting, freshSetting, ENV_FILE };
