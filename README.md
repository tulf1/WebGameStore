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

[Overview](#-overview) &nbsp;·&nbsp; [Features](#-features) &nbsp;·&nbsp; [Database](#-database) &nbsp;·&nbsp; [Run on XAMPP](#-run-it-on-xampp) &nbsp;·&nbsp; [Run on Docker](#-run-it-on-docker) &nbsp;·&nbsp; [Settings](#-settings-env) &nbsp;·&nbsp; [Troubleshooting](#-troubleshooting)

</div>

---

## 🖼 Overview

<p align="center">
  <img src="docs/img/screenshot-home.png" alt="GamingStore home page" width="100%">
</p>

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


## 🗄 Database

The schema in `GamingStoreSchema.sql` has **20 tables** and **169 columns** in `gamestore_db` (InnoDB, utf8mb4). `seed_db.sql` fills it with demo data.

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

| # | Table | What it holds | Columns |
|---|---|---|---|
| 1 | `admin` | Admin accounts: email, password hash and login settings | 5 |
| 2 | `genres` | The genre list (44 genres, filled by the schema) | 2 |
| 3 | `products` | Games for sale: platform, condition, price, stock and IGDB details | 18 |
| 4 | `product_genres` | Which genres each game has | 2 |
| 5 | `customers` | Customer accounts and guests, one row per person | 12 |
| 6 | `orders` | Each order with totals, discount, address and status | 11 |
| 7 | `order_items` | The games inside each order | 5 |
| 8 | `redeem_codes` | Digital game codes, one per sold copy | 6 |
| 9 | `wishlist` | Games a customer saved | 3 |
| 10 | `cart` | Games in a customer's cart | 4 |
| 11 | `reviews` | Reviews written by people who bought the game | 7 |
| 12 | `game_screenshots` | Screenshots from IGDB for each game | 4 |
| 13 | `email_log` | Every email the store sent or saved (login codes, receipts, messages) | 9 |
| 14 | `api_log` | Every call to and from outside services | 14 |
| 15 | `partner_coupons` | Gift codes received from the partner store | 15 |
| 16 | `partner_outbox` | Our gift codes sent to the partner store, with retries | 13 |
| 17 | `game_videos` | Trailers for each game | 5 |
| 18 | `game_ratings` | OpenCritic and Steam scores for each game | 16 |
| 19 | `ai_chats` | One row per AI chat (customer or admin) | 10 |
| 20 | `ai_messages` | The messages inside each AI chat | 8 |
| | **Total** | **20 tables** | **169** |

<details>
<summary><b>Every table, column by column</b></summary>


#### `admin`

| Column | Type | Notes |
|---|---|---|
| `admin_id` | `INT` | **PK**, auto |
| `email` | `VARCHAR(100)` | unique, required |
| `password` | `VARCHAR(255)` | required |
| `last_login` | `DATETIME` |  |
| `created_at` | `TIMESTAMP` | default CURRENT_TIMESTAMP |

#### `genres`

| Column | Type | Notes |
|---|---|---|
| `genre_id` | `INT` | **PK**, auto |
| `genre_name` | `VARCHAR(50)` | unique, required |

#### `products`

| Column | Type | Notes |
|---|---|---|
| `product_id` | `INT` | **PK**, auto |
| `name` | `VARCHAR(150)` | required, same limit as the PHP + JS validation (150) |
| `platform` | `VARCHAR(50)` | required |
| `condition_type` | `ENUM('New','Pre-Owned','Pre-order', 'Digital')` | required, default 'New' |
| `picture` | `VARCHAR(150)` | required, LOCAL FILENAME ONLY |
| `description` | `TEXT` |  |
| `price` | `DECIMAL(6,2)` | required |
| `stock` | `INT` | required, default 0 |
| `age_rating` | `ENUM('+3','+7','+12','+16','+18','+21')` | list of (+3,+7,+12,+16,+18,+21) |
| `is_deleted` | `TINYINT(1)` | required, default 0, for remove the link to the prodcut instet of delete it |
| `igdb_id` | `INT` | IGDB's game id |
| `developer` | `VARCHAR(150)` |  |
| `publisher` | `VARCHAR(150)` |  |
| `supporting_developers` | `VARCHAR(150)` |  |
| `game_modes` | `VARCHAR(150)` |  |
| `player_perspectives` | `VARCHAR(150)` |  |
| `release_date` | `DATE` |  |
| `created_at` | `TIMESTAMP` | default CURRENT_TIMESTAMP |

`UNIQUE KEY unique_game_platform_condition (igdb_id, platform, condition_type)`

#### `product_genres`

| Column | Type | Notes |
|---|---|---|
| `product_id` | `INT` | **PK**, required, → `products.product_id` (on delete cascade) |
| `genre_id` | `INT` | **PK**, required, → `genres.genre_id` (on delete cascade) |

#### `customers`

| Column | Type | Notes |
|---|---|---|
| `customer_id` | `INT` | **PK**, auto |
| `customer_identifier` | `VARCHAR(100)` | unique, required |
| `name` | `VARCHAR(50)` |  |
| `email` | `VARCHAR(100)` |  |
| `phone` | `VARCHAR(9)` |  |
| `address` | `VARCHAR(8)` |  |
| `password_hash` | `VARCHAR(255)` |  |
| `is_active` | `TINYINT(1)` | required, default 1 |
| `reset_code_hash` | `VARCHAR(255)` |  |
| `reset_expires` | `DATETIME` |  |
| `reset_tries` | `TINYINT` | required, default 0 |
| `created_at` | `TIMESTAMP` | default CURRENT_TIMESTAMP |

`CONSTRAINT chk_customer_address CHECK (address REGEXP '^[A-Z]{4}[0-9]{4}$')`

#### `orders`

| Column | Type | Notes |
|---|---|---|
| `order_id` | `INT` | **PK**, auto |
| `customer_id` | `INT` | required, → `customers.customer_id` |
| `order_date` | `DATETIME` | default CURRENT_TIMESTAMP |
| `total` | `DECIMAL(8,2)` | required |
| `subtotal` | `DECIMAL(8,2)` | before the discount, NULL = same as total |
| `discount_code` | `VARCHAR(20)` | partner gift code used on this order |
| `discount_percent` | `TINYINT UNSIGNED` |  |
| `discount_amount` | `DECIMAL(8,2)` | required, default 0 |
| `shipping_address` | `CHAR(8)` | required |
| `phone` | `VARCHAR(9)` | required |
| `status` | `ENUM('Processing','Shipped','Delivered','Cancelled')` | required, default 'Processing' |

`CONSTRAINT chk_order_address CHECK (shipping_address REGEXP '^[A-Z]{4}[0-9]{4}$')`

#### `order_items`

| Column | Type | Notes |
|---|---|---|
| `order_item_id` | `INT` | **PK**, auto |
| `order_id` | `INT` | required, → `orders.order_id` (on delete cascade) |
| `product_id` | `INT` | required, → `products.product_id` |
| `quantity` | `INT` | required |
| `price_at_purchase` | `DECIMAL(6,2)` | required |

#### `redeem_codes`

| Column | Type | Notes |
|---|---|---|
| `code_id` | `INT` | **PK**, auto |
| `product_id` | `INT` | required, → `products.product_id` (on delete cascade) |
| `code` | `VARCHAR(100)` | required |
| `order_item_id` | `INT` | → `order_items.order_item_id` (on delete set null) |
| `added_at` | `DATETIME` | required, default CURRENT_TIMESTAMP |
| `sold_at` | `DATETIME` |  |

`UNIQUE KEY unique_code (code)`; `INDEX idx_code_product (product_id, order_item_id)`

#### `wishlist`

| Column | Type | Notes |
|---|---|---|
| `customer_id` | `INT` | **PK**, required, → `customers.customer_id` (on delete cascade) |
| `product_id` | `INT` | **PK**, required, → `products.product_id` (on delete cascade) |
| `added_date` | `TIMESTAMP` | default CURRENT_TIMESTAMP |

#### `cart`

| Column | Type | Notes |
|---|---|---|
| `customer_id` | `INT` | **PK**, required, → `customers.customer_id` (on delete cascade) |
| `product_id` | `INT` | **PK**, required, → `products.product_id` (on delete cascade) |
| `quantity` | `INT` | required |
| `added_date` | `TIMESTAMP` | default CURRENT_TIMESTAMP |

`CHECK (quantity >= 1)`

#### `reviews`

| Column | Type | Notes |
|---|---|---|
| `review_id` | `INT` | **PK**, auto |
| `order_item_id` | `INT` | unique, required, → `order_items.order_item_id` (on delete cascade) |
| `reviewer_name` | `VARCHAR(50)` | required |
| `rating` | `TINYINT` | required |
| `comment` | `TEXT` |  |
| `is_hidden` | `TINYINT(1)` | required, default 0 |
| `review_date` | `TIMESTAMP` | default CURRENT_TIMESTAMP |

`CHECK (rating BETWEEN 1 AND 5)`

#### `game_screenshots`

| Column | Type | Notes |
|---|---|---|
| `igdb_id` | `INT` | **PK**, required, IGDB's game id (products.igdb_id) |
| `image_id` | `VARCHAR(20)` | **PK**, required, IGDB's code for the picture |
| `position` | `TINYINT UNSIGNED` | required, default 0, order on the product page |
| `is_shown` | `TINYINT(1)` | required, default 1, 0 = the admin hid it |

`CHECK (image_id REGEXP '^[a-z0-9]+$')`

#### `email_log`

| Column | Type | Notes |
|---|---|---|
| `email_id` | `INT` | **PK**, auto |
| `customer_id` | `INT` | → `customers.customer_id` (on delete set null) |
| `to_email` | `VARCHAR(100)` | required |
| `subject` | `VARCHAR(150)` | required |
| `body_html` | `MEDIUMTEXT` | required |
| `kind` | `VARCHAR(20)` | required, reset_code, password_changed, order_placed, order_status, admin_message, contac |
| `status` | `ENUM('sent', 'logged', 'failed')` | required, logged: MAIL_MODE=log, saved here only |
| `error` | `VARCHAR(255)` |  |
| `created_at` | `DATETIME` | required, default CURRENT_TIMESTAMP |

`INDEX idx_email_customer (customer_id)`; `INDEX idx_email_date (created_at)`

#### `api_log`

| Column | Type | Notes |
|---|---|---|
| `log_id` | `BIGINT` | **PK**, auto |
| `service` | `VARCHAR(30)` | required, partner, igdb, twitch, igdb-image, ... |
| `direction` | `ENUM('in', 'out')` | required, in: someone called us, out: we called them |
| `method` | `VARCHAR(8)` | required |
| `endpoint` | `VARCHAR(200)` | required, the path only, never a key or a password |
| `status` | `SMALLINT` | HTTP status, NULL = no answer (timeout, offline) |
| `ok` | `TINYINT(1)` | required |
| `duration_ms` | `INT` | required, default 0 |
| `detail` | `VARCHAR(255)` | short note, like the coupon code |
| `error` | `VARCHAR(255)` |  |
| `ip` | `VARCHAR(45)` | who called us (direction in) |
| `request_body` | `TEXT` | what was sent, cut to 4 KB, keys, passwords and emails masked |
| `response_body` | `TEXT` | what came back, cut and masked the same way |
| `created_at` | `DATETIME(3)` | required, default CURRENT_TIMESTAMP(3) |

`INDEX idx_api_date (created_at)`; `INDEX idx_api_service (service, created_at)`

#### `partner_coupons`

| Column | Type | Notes |
|---|---|---|
| `coupon_id` | `INT` | **PK**, auto |
| `code` | `VARCHAR(20)` | unique, required |
| `discount_percent` | `TINYINT UNSIGNED` | required |
| `expires_at` | `DATETIME` | required, UTC, compared with UTC_TIMESTAMP() |
| `platforms` | `VARCHAR(150)` | "PS5,Switch": the cart needs a game for one of them, NULL = any order |
| `customer_name` | `VARCHAR(100)` |  |
| `customer_email` | `VARCHAR(150)` |  |
| `partner_order_id` | `INT` |  |
| `partner_items` | `VARCHAR(500)` | what was bought at the partner, as text |
| `issued_by` | `VARCHAR(100)` |  |
| `received_at` | `DATETIME` | required, default CURRENT_TIMESTAMP |
| `times_received` | `INT` | required, default 1, the partner resends a code when our server was off |
| `emailed_at` | `DATETIME` | our email to the customer, sent once |
| `used_at` | `DATETIME` |  |
| `used_order_id` | `INT` | → `orders.order_id` (on delete set null) |

`CHECK (discount_percent BETWEEN 1 AND 100)`

#### `partner_outbox`

| Column | Type | Notes |
|---|---|---|
| `outbox_id` | `INT` | **PK**, auto |
| `order_id` | `INT` | unique, required, → `orders.order_id` (on delete cascade), one gift code per order |
| `code` | `VARCHAR(20)` | unique, required |
| `discount_percent` | `TINYINT UNSIGNED` | required |
| `expires_at` | `DATETIME` | required, UTC |
| `status` | `ENUM('pending', 'sent', 'failed', 'skipped')` | required, default 'pending' |
| `tries` | `INT` | required, default 0 |
| `last_status` | `SMALLINT` | the partner's HTTP answer |
| `last_error` | `VARCHAR(255)` |  |
| `last_try_at` | `DATETIME` |  |
| `sent_at` | `DATETIME` |  |
| `emailed_at` | `DATETIME` | our email with the code, only after the partner has it |
| `created_at` | `DATETIME` | required, default CURRENT_TIMESTAMP |

`INDEX idx_outbox_status (status)`

#### `game_videos`

| Column | Type | Notes |
|---|---|---|
| `igdb_id` | `INT` | **PK**, required |
| `video_id` | `VARCHAR(20)` | **PK**, required, YouTube id |
| `name` | `VARCHAR(150)` |  |
| `position` | `TINYINT` | required, default 0 |
| `is_shown` | `TINYINT(1)` | required, default 1 |

#### `game_ratings`

| Column | Type | Notes |
|---|---|---|
| `igdb_id` | `INT` | **PK** |
| `opencritic_id` | `INT` |  |
| `critic_score` | `TINYINT` | OpenCritic top critic average 0-100 |
| `critic_percent` | `TINYINT` | % of critics who recommend it |
| `critic_tier` | `VARCHAR(20)` | Mighty, Strong, Fair, Weak |
| `critic_count` | `INT` | all critic reviews on OpenCritic |
| `critic_url` | `VARCHAR(255)` |  |
| `critic_reviews` | `TEXT` | JSON: a few critic reviews (outlet, score, snippet, link) |
| `steam_appid` | `INT` |  |
| `steam_desc` | `VARCHAR(40)` | "Very Positive" |
| `steam_positive` | `INT` |  |
| `steam_total` | `INT` |  |
| `steam_reviews` | `TEXT` | JSON: a few helpful player reviews |
| `steam_news` | `TEXT` | JSON: latest announcements from the developers on Steam |
| `steam_players_now` | `INT` | players in game on Steam when the ratings were updated |
| `updated_at` | `DATETIME` |  |

#### `ai_chats`

| Column | Type | Notes |
|---|---|---|
| `chat_id` | `INT` | **PK**, auto |
| `role` | `ENUM('customer', 'admin')` | required |
| `customer_id` | `INT` | → `customers.customer_id` (on delete set null), the visitor's customer row (guest or account) |
| `admin_id` | `INT` |  |
| `ip` | `VARCHAR(45)` |  |
| `title` | `VARCHAR(120)` | required, default '', the first question, for the list |
| `messages` | `INT` | required, default 0 |
| `refused` | `INT` | required, default 0, questions refused (off topic, prompt injection, bad words) |
| `started_at` | `DATETIME` | required, default CURRENT_TIMESTAMP |
| `last_at` | `DATETIME` | required, default CURRENT_TIMESTAMP |

`INDEX idx_ai_chat_last (last_at)`; `INDEX idx_ai_chat_customer (customer_id)`

#### `ai_messages`

| Column | Type | Notes |
|---|---|---|
| `message_id` | `INT` | **PK**, auto |
| `chat_id` | `INT` | required, → `ai_chats.chat_id` (on delete cascade) |
| `sender` | `ENUM('user', 'assistant')` | required |
| `body` | `TEXT` | required |
| `tools` | `VARCHAR(255)` | the data the answer used, like "best_sellers, game_info" |
| `blocked` | `TINYINT(1)` | required, default 0, 1 = refused or the answer was unsafe |
| `duration_ms` | `INT` |  |
| `created_at` | `DATETIME` | required, default CURRENT_TIMESTAMP |

`INDEX idx_ai_message_chat (chat_id)`; `INDEX idx_ai_message_date (created_at)`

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

## 🔑 First admin and demo customers

**The first admin.** The database has no admin account, so you create yours the first time:

1. Open http://localhost/GamingStore/frontend/admin/login.php
2. The page asks you to set up the admin: enter your email and a password.
3. A 6-digit code is emailed to you. Enter it to finish. From then on you sign in with your email, your password and a new code each time.

With the default `MAIL_MODE=log`, no email is sent. Open phpMyAdmin → `gamestore_db` → `email_log`, open the newest row and read the code in the message. To get real emails, set `MAIL_MODE=smtp` and fill in the `MAIL_*` keys.

**Demo customers.** `seed_db.sql` adds four demo customers, all with the password `Demo@12345`:

| Email | Notes |
|---|---|
| `test@example.com` | Two delivered orders |
| `test1@example.com` | Shipped and delivered orders |
| `test2@example.com` | Delivered and processing orders |
| `test3@example.com` | Switched off, with one processing order |

You can also create a new customer from the store's sign-in window.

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
├── docs/img/            README images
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
| Admin login code never arrives | With `MAIL_MODE=log` read it in `email_log` (see [First admin](#-first-admin-and-demo-customers)) |
| API Log shows a red box | The log user can't sign in. The store's own database user is used instead after Node restarts |

## 🔒 Security notes

- `.env` and `.env.docker` hold real secrets and are never committed. Rotate a key if it was ever pushed.
- The demo customers all share one known password. Delete them before going public.
- Node's internal endpoints answer only to signed requests from this computer.

## 🙏 Credits

- Game data: [IGDB](https://www.igdb.com/) (Twitch), [OpenCritic](https://opencritic.com/) and [Steam](https://store.steampowered.com/)
- AI: [Ollama](https://ollama.com/) and [Qwen3](https://ollama.com/library/qwen3)
- Built for a university Web-Based Programming course
