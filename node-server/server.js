// starts the node server: igdb-api (127.0.0.1:3000), which then starts partner-api (port 3001)
// Name : NASSER TURKI WAHBU

const { loadEnv, ENV_FILE } = require("./env");

if (!loadEnv()) {
  console.error("No .env found at " + ENV_FILE + ". Copy .env.example to .env and fill it in. The node server did not start.");
  process.exit(1);
}

require("./igdb-api/server");
