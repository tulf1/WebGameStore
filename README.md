<div align="center">

<img src="docs/img/logo-wide.png" alt="GamingStore" width="460">

### A full-stack game store with a built-in local AI assistant

Browse games, check out, and manage the whole shop from one admin panel.<br>
Built with PHP, MySQL, Vue 3 and Node. Runs on XAMPP or Docker.

<br>

![PHP](https://img.shields.io/badge/PHP-8.x-777BB4?style=for-the-badge&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL%20%2F%20MariaDB-4479A1?style=for-the-badge&logo=mysql&logoColor=white)
![Vue](https://img.shields.io/badge/Vue-3-4FC08D?style=for-the-badge&logo=vuedotjs&logoColor=white)
![Node](https://img.shields.io/badge/Node.js-18+-339933?style=for-the-badge&logo=nodedotjs&logoColor=white)
![Docker](https://img.shields.io/badge/Docker-ready-2496ED?style=for-the-badge&logo=docker&logoColor=white)
![Ollama](https://img.shields.io/badge/AI-Ollama%20%C2%B7%20Qwen3-000000?style=for-the-badge)

[Demo](#-demo) &nbsp;·&nbsp; [Features](#-features) &nbsp;·&nbsp; [Run on XAMPP](#-run-it-on-xampp) &nbsp;·&nbsp; [Run on Docker](#-run-it-on-docker) &nbsp;·&nbsp; [Settings](#-settings-env) &nbsp;·&nbsp; [Troubleshooting](#-troubleshooting)

</div>

---

## 🎬 Demo

<p align="center">
  <img src="docs/img/demo-placeholder.png" alt="GamingStore demo" width="100%">
</p>

<!-- Recorded with Recordly. How to add the real demo: docs/RECORD_DEMO.md -->

## ✨ Features

**For customers**

- Browse and search the catalog, filter by genre and platform
- Game pages with trailers, screenshots, **OpenCritic** scores and **Steam** reviews and player counts
- Cart, wishlist, checkout and a printable PDF receipt
- Digital games: a redeem code is delivered with the order
- Reviews from people who bought the game
- **"Ask us" AI assistant**: asks about games, trends and your own orders, answered by a local model
- Sign in with email, password reset by email code
- Contact page, FAQ, and a custom 404 page
- SEO and AEO: sitemap, robots.txt, `llms.txt` and structured data

**For the admin**

- Dashboard with revenue, orders, sales by platform, recent orders and data export
- Add products by searching **IGDB** (cover, description, genres and screenshots are filled in)
- Manage products, orders (status flow with final states), customers, reviews, redeem codes and admins
- **Admin AI assistant**: "Who are our top 5 customers?", "How many copies of GTA did we sell?"
- Email customers, or press **Write with AI** and edit the draft before sending
- **API Log**: every call to IGDB, Twitch, OpenCritic, Steam, the AI model and the partner store
- Partner store gift codes, with retries and a log of codes sent and received
- Admin login with a password and an emailed 6-digit code

**Under the hood**

- The AI model runs on your own computer (Ollama), so no chat data leaves it
- The assistant only reads store data through fixed read-only tools, and answers are checked before they are shown
- Signed calls between PHP and Node, rate limits on logins and on the AI, and prepared SQL statements everywhere

## 🧰 Tech stack

| Layer | What it uses |
|---|---|
| Pages | HTML, CSS, JavaScript, **Vue 3** |
| Back end | **PHP 8** with PDO |
| Database | **MySQL / MariaDB** (20 tables) |
| Services | **Node.js** (IGDB search, partner API, AI chat) |
| AI | **Ollama** with `qwen3:8b` |
| Email | PHPMailer (SMTP), Dompdf (receipts) |
| Run it with | **XAMPP** or **Docker Compose** |

## 🏗 How it fits together

```mermaid
flowchart LR
    B["Browser<br/>Vue 3 pages"] -->|pages and fetch| P["Apache + PHP 8"]
    P -->|PDO| D[("MySQL / MariaDB")]
    P <-->|signed calls| N["Node service<br/>ports 3000 and 3001"]
    N -->|api_log| D
    N --> IGDB["IGDB / Twitch"]
    N --> OC["OpenCritic"]
    N --> ST["Steam"]
    N --> O["Ollama<br/>qwen3:8b"]
    N <-->|gift codes| PS["Partner store"]
```

<details>
<summary>Database relations</summary>

```mermaid
erDiagram
    customers ||--o{ orders : places
    orders ||--|{ order_items : contains
    products ||--o{ order_items : "sold in"
    products ||--o{ product_genres : "tagged with"
    genres ||--o{ product_genres : groups
    order_items ||--o{ reviews : "reviewed in"
    products ||--o{ redeem_codes : has
    order_items |o--o{ redeem_codes : "delivered as"
    customers ||--o{ wishlist : saves
    customers ||--o{ cart : fills
    products ||--o{ wishlist : "in"
    products ||--o{ cart : "in"
    customers |o--o{ email_log : receives
    orders ||--o{ partner_outbox : "gift code for"
    orders |o--o{ partner_coupons : "used in"
    customers |o--o{ ai_chats : starts
    ai_chats ||--o{ ai_messages : holds
```

Also in the database: `admin`, `game_screenshots`, `game_videos`, `game_ratings` and `api_log`.

</details>

---

## 📦 What you need

| Tool | For | Get it |
|---|---|---|
| XAMPP (PHP 8+, Apache, MySQL) | running on XAMPP | https://www.apachefriends.org/ |
| Docker Desktop | running on Docker | https://www.docker.com/products/docker-desktop/ |
| Node.js 18+ | the Node service | https://nodejs.org/ |
| Composer | PHP packages (XAMPP only) | https://getcomposer.org/ |
| Ollama | the AI assistant (optional) | https://ollama.com/download |
| Git | cloning | https://git-scm.com/ |

You also need a few free keys: see [Settings](#-settings-env).

## 🟠 Run it on XAMPP

1. **Clone the project into XAMPP's web folder.** The folder must be called `GamingStore`, because the pages use `/GamingStore/` in their links.
   ```
   cd C:\xampp\htdocs
   git clone https://github.com/<your-name>/GamingStore.git
   ```
2. **Start Apache and MySQL** in the XAMPP Control Panel.
3. **Create the database.** Open http://localhost/phpmyadmin → **Import** → choose `GamingStoreSchema.sql`.
   It creates `gamestore_db`, all the tables and the two database users.
   > ⚠️ The schema starts with `DROP DATABASE IF EXISTS gamestore_db`. Importing it again erases the data.
4. **Add the demo data.** Select `gamestore_db` → **Import** → choose `seed_db.sql`. Import it once.
   If phpMyAdmin says the file is too big, use the command line instead:
   ```
   C:\xampp\mysql\bin\mysql -u root gamestore_db < seed_db.sql
   ```
5. **Make your settings file.**
   ```
   copy .env.example .env
   ```
   Open `.env` and fill in the keys. The database user and password already match the schema. See [Settings](#-settings-env).
6. **Install the packages** (once):
   ```
   cd backend\lib
   composer install
   cd ..\..\node-server
   npm install
   ```
7. **Open the store:** http://localhost/GamingStore/
   The Node service starts by itself the first time a page needs it.
8. **AI assistant (optional).** Install Ollama, then:
   ```
   ollama pull qwen3:8b
   ```
   Keep `AI_CHAT=on` in `.env`.

## 🐳 Run it on Docker

Docker starts three containers: `web` (Apache, PHP 8.2 and Node), `db` (MariaDB 10.11) and `phpmyadmin`. The tables and the demo data are imported the first time the database starts.

1. **Clone the project** anywhere.
   ```
   git clone https://github.com/<your-name>/GamingStore.git
   cd GamingStore
   ```
2. **Stop XAMPP and any Node process.** Docker uses the same ports (80, 3000, 3001).
3. **Make the Docker settings file.**
   ```
   copy .env.docker.example .env.docker
   ```
   (macOS / Linux: `cp .env.docker.example .env.docker`)
   Open `.env.docker` and:
   - set the same password in `DB_PASS`, `LOG_DB_PASS` and `MARIADB_PASSWORD`
   - set another password in `MARIADB_ROOT_PASSWORD`
   - fill in the keys from [Settings](#-settings-env)
4. **Build and start.**
   ```
   docker compose up -d --build
   ```
   The first start takes a few minutes. After you change the Docker files, run this command again.
5. **Open it.**

   | What | Address |
   |---|---|
   | Store | http://localhost/GamingStore/ |
   | Admin | http://localhost/GamingStore/frontend/admin/login.php |
   | phpMyAdmin | http://localhost:8081 (server `db`, user `GameStore`) |

6. **AI assistant (optional).** Ollama runs on your computer, not in Docker. Install it, then:
   ```
   ollama pull qwen3:8b
   ```
   If the container can't reach it (common on Linux), start Ollama with `OLLAMA_HOST=0.0.0.0`.

**Start over with fresh demo data:** `docker compose down -v` then `docker compose up -d --build`.
**Start with an empty store:** remove the `02-seed.sql` line from the `db` volumes in `docker-compose.yml` first.

## 🔑 Demo admin

Open the admin page: http://localhost/GamingStore/frontend/admin/login.php

| Email | Password |
|---|---|
| `demo.admin@gamingstore.dev` | `GameStore@2026` |

After the password, the admin asks for a 6-digit code that is emailed. With the default `MAIL_MODE=log`, no email is sent. Open phpMyAdmin → `gamestore_db` → `email_log`, open the newest row and read the code in the message.

To receive real emails, set `MAIL_MODE=smtp` and fill in the `MAIL_*` keys.

> ⚠️ This account is only for trying the project. Change it in **Manage Admins**, or delete it, before you put the store anywhere public.

Customers can create an account from the store's sign-in window.

## ⚙️ Settings (.env)

Never commit `.env` or `.env.docker`. They are in `.gitignore`.

| Key | What it is | Where to get it |
|---|---|---|
| `IGDB_CLIENT_ID`, `IGDB_CLIENT_SECRET` | Game search for Add Product | Sign in at the [Twitch Developer Console](https://dev.twitch.tv/console), register an application, copy the Client ID and make a Client Secret. Twitch needs two-factor sign-in turned on. How it works: [IGDB API docs](https://api-docs.igdb.com/#account-creation) |
| `OPENCRITIC_KEY` | Critic scores and reviews | A free **X-RapidAPI-Key**: make an account on [RapidAPI](https://rapidapi.com/), open the [OpenCritic API](https://rapidapi.com/opencritic-opencritic-default/api/opencritic-api) and subscribe to the Basic plan. About the API: [opencritic.com/api](https://opencritic.com/api) |
| `IGDB_SERVICE_SECRET`, `API_SERVICE_SECRET` | Signs calls between PHP and Node. Use two different values, at least 32 characters | Make them yourself: `node -e "console.log(require('crypto').randomBytes(32).toString('hex'))"` |
| `MAIL_MODE` | `log` saves emails in the `email_log` table, `smtp` sends them | |
| `MAIL_USER`, `MAIL_PASS`, `MAIL_FROM` | Gmail address and **app password** (not your normal password) | [Google app passwords](https://myaccount.google.com/apppasswords) (needs 2-Step Verification) |
| `STORE_URL` | The store's address on your Wi-Fi, used in emails | Run `ipconfig` and use your IPv4 address |
| `AI_CHAT`, `OLLAMA_URL`, `AI_MODEL` | The AI assistant. `AI_CHAT=off` hides it | [Ollama](https://ollama.com/download), model [qwen3](https://ollama.com/library/qwen3) |
| `PARTNER_*` | Gift codes with the partner store. Leave `PARTNER_SEND_URL` empty and no gift codes are made | Agree the key with the partner |
| `GAME_VIDEOS` | `off` hides trailers | |

## 🤖 The AI assistant

- **Customers** ("Ask us" button): games, trends, stock, prices and their own orders when signed in. It can't see other customers or sales numbers.
- **Admin** (AI Assistant page): sales, best sellers, top customers, stock, reviews and messages. It can write an email draft, but only you can send it.
- It runs on your computer. The first answer after a restart is slow while the model loads.
- Off-topic questions and prompt-injection tries are refused, and every answer is checked before it is shown.

## 🗂 Project structure

```
GamingStore/
├── frontend/            pages, CSS, JavaScript (Vue 3), images
│   ├── customer/        store pages
│   └── admin/           admin pages
├── backend/
│   ├── customer/        store actions (cart, checkout, reviews, AI chat)
│   ├── admin/           admin actions
│   ├── includes/        shared PHP (database, mail, AI tools, partner)
│   ├── internal/        loopback-only endpoints for Node
│   └── lib/             Composer packages
├── node-server/         igdb-api, partner-api, ai-api, API log writer
├── seo/                 sitemap, robots, llms.txt
├── docker/              Dockerfile, Apache and PHP settings, entrypoint
├── docs/                README images and the demo guide
├── GamingStoreSchema.sql   empty tables
└── seed_db.sql             demo data
```

## 🩹 Troubleshooting

| Problem | Fix |
|---|---|
| `docker compose` says "env file not found" | Make `.env.docker` from `.env.docker.example` (step 3 of Docker) |
| Page opens but the database fails | XAMPP: check `DB_USER` and `DB_PASS` in `.env` and that you imported the schema. Docker: the three passwords in `.env.docker` must be the same |
| Port 80, 3000 or 3001 is busy | Stop XAMPP's Apache or any other Node process (`taskkill /F /IM node.exe`) |
| Changes to Node files don't show | XAMPP: `taskkill /F /IM node.exe`, then open any admin page. Docker: `docker compose up -d --build` |
| The AI says it is not ready | Start Ollama and run `ollama pull qwen3:8b`. Check `AI_CHAT=on` and `OLLAMA_URL` |
| The AI works only on the first try, then times out | The model is loading. Wait a minute and try again |
| Admin login code never arrives | With `MAIL_MODE=log` read it in `email_log` (see [Demo admin](#-demo-admin)) |
| API Log shows a red box | The log user can't sign in. The store's own database user is used instead after Node restarts |

## 🔒 Security notes

- `.env` and `.env.docker` hold real secrets and are never committed. Rotate a key if it was ever pushed.
- Change or delete the demo admin before going public.
- Node's internal endpoints answer only to signed requests from this computer.

## 🙏 Credits

- Game data: [IGDB](https://www.igdb.com/) (Twitch), [OpenCritic](https://opencritic.com/) and [Steam](https://store.steampowered.com/)
- AI: [Ollama](https://ollama.com/) and [Qwen3](https://ollama.com/library/qwen3)
- Demo recorded with [Recordly](https://github.com/webadderallorg/Recordly)
- Built for a university Web-Based Programming course
