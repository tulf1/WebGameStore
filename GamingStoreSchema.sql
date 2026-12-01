-- The DataBase Schema for gamingstore project name: game_store

DROP DATABASE IF EXISTS gamestore_db;

CREATE DATABASE IF NOT EXISTS gamestore_db
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gamestore_db;

-- ADMIN
CREATE TABLE admin (
    admin_id    INT AUTO_INCREMENT PRIMARY KEY,
    email       VARCHAR(100) NOT NULL UNIQUE,
    password    VARCHAR(255) NOT NULL,   
    last_login  DATETIME NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE = InnoDB;

-- GENRES
CREATE TABLE genres (
    genre_id    INT AUTO_INCREMENT PRIMARY KEY,
    genre_name  VARCHAR(50) NOT NULL UNIQUE
) ENGINE = InnoDB;

-- genres list
INSERT INTO genres (genre_name) VALUES
    ('Adventure'),
    ('Arcade'),
    ('Card & Board Game'),
    ('Fighting'),
    ('Hack and slash/Beat ''em up'),
    ('Indie'),
    ('MOBA'),
    ('Music'),
    ('Pinball'),
    ('Platform'),
    ('Point-and-click'),
    ('Puzzle'),
    ('Quiz/Trivia'),
    ('Racing'),
    ('Real Time Strategy (RTS)'),
    ('Role-playing (RPG)'),
    ('Shooter'),
    ('Simulator'),
    ('Sport'),
    ('Strategy'),
    ('Tactical'),
    ('Turn-based strategy (TBS)'),
    ('Visual Novel');

INSERT INTO genres (genre_name) VALUES
    ('4X (explore, expand, exploit, and exterminate)'),
    ('Action'),
    ('Business'),
    ('Comedy'),
    ('Drama'),
    ('Educational'),
    ('Fantasy'),
    ('Historical'),
    ('Horror'),
    ('Kids'),
    ('Mystery'),
    ('Non-fiction'),
    ('Open world'),
    ('Party'),
    ('Romance'),
    ('Sandbox'),
    ('Science fiction'),
    ('Stealth'),
    ('Survival'),
    ('Thriller'),
    ('Warfare');

-- PRODUCTS
-- the products is soft deleted by is_deleted
CREATE TABLE products (
    product_id      INT AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(150) NOT NULL,                 -- same limit as the PHP + JS validation (150)
    platform        VARCHAR(50)   NOT NULL,               
    condition_type  ENUM('New','Pre-Owned','Pre-order', 'Digital') NOT NULL DEFAULT 'New',
    picture         VARCHAR(150)  NOT NULL,                -- LOCAL FILENAME ONLY
    description     TEXT,
    price           DECIMAL(6,2)  NOT NULL,
    stock           INT           NOT NULL DEFAULT 0,
    age_rating      ENUM('+3','+7','+12','+16','+18','+21'), -- list of (+3,+7,+12,+16,+18,+21)                            
    is_deleted      TINYINT(1)    NOT NULL DEFAULT 0,   -- for remove the link to the prodcut instet of delete it    
    igdb_id         INT,                                -- IGDB's game id
    developer       VARCHAR(150),                          
    publisher       VARCHAR(150),
    supporting_developers VARCHAR(150),  
    game_modes      VARCHAR(150),
    player_perspectives VARCHAR(150),
    release_date    DATE,                               
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_game_platform_condition (igdb_id, platform, condition_type)
) ENGINE = InnoDB;


-- PRODUCT_GENRES
CREATE TABLE product_genres (
    product_id  INT NOT NULL,
    genre_id    INT NOT NULL,
    PRIMARY KEY (product_id, genre_id),
    FOREIGN KEY (product_id) REFERENCES products(product_id) ON DELETE CASCADE,
    FOREIGN KEY (genre_id)   REFERENCES genres(genre_id)     ON DELETE CASCADE
) ENGINE = InnoDB;

-- CUSTOMERS
CREATE TABLE customers (
    customer_id          INT AUTO_INCREMENT PRIMARY KEY,
    customer_identifier  VARCHAR(100) NOT NULL UNIQUE,
    name                 VARCHAR(50),                     
    email                VARCHAR(100),                    
    phone                VARCHAR(9),                     
    address              VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin,                    
    password_hash        VARCHAR(255),
    is_active            TINYINT(1) NOT NULL DEFAULT 1,
    reset_code_hash      VARCHAR(255) NULL,
    reset_expires        DATETIME NULL,
    reset_tries          TINYINT NOT NULL DEFAULT 0,      
    created_at           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_customer_address CHECK (address REGEXP '^[A-Z]{4}[0-9]{4}$')
) ENGINE = InnoDB;

-- ORDERS
CREATE TABLE orders (
    order_id          INT AUTO_INCREMENT PRIMARY KEY,
    customer_id       INT NOT NULL,
    order_date        DATETIME DEFAULT CURRENT_TIMESTAMP,
    total             DECIMAL(8,2) NOT NULL,
    subtotal          DECIMAL(8,2) NULL,                 -- before the discount, NULL = same as total
    discount_code     VARCHAR(20)  NULL,                 -- partner gift code used on this order
    discount_percent  TINYINT UNSIGNED NULL,
    discount_amount   DECIMAL(8,2) NOT NULL DEFAULT 0,
    shipping_address  CHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    phone             VARCHAR(9)  NOT NULL,
    status            ENUM('Processing','Shipped','Delivered','Cancelled') NOT NULL DEFAULT 'Processing',
    FOREIGN KEY (customer_id) REFERENCES customers(customer_id),
    CONSTRAINT chk_order_address CHECK (shipping_address REGEXP '^[A-Z]{4}[0-9]{4}$')
) ENGINE = InnoDB;


-- ORDER_ITEMS
CREATE TABLE order_items (
    order_item_id       INT AUTO_INCREMENT PRIMARY KEY,
    order_id             INT NOT NULL,
    product_id           INT NOT NULL,
    quantity              INT NOT NULL,
    price_at_purchase    DECIMAL(6,2) NOT NULL,
    FOREIGN KEY (order_id)   REFERENCES orders(order_id)     ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(product_id)
) ENGINE = InnoDB;

-- REDEEM code
CREATE TABLE redeem_codes (
    code_id         INT AUTO_INCREMENT PRIMARY KEY,
    product_id      INT          NOT NULL,
    code            VARCHAR(100) NOT NULL,
    order_item_id   INT          NULL,
    added_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sold_at         DATETIME     NULL,
    UNIQUE KEY unique_code (code),
    INDEX idx_code_product (product_id, order_item_id),
    FOREIGN KEY (product_id)    REFERENCES products(product_id)       ON DELETE CASCADE,
    FOREIGN KEY (order_item_id) REFERENCES order_items(order_item_id) ON DELETE SET NULL
) ENGINE = InnoDB;

-- WISHLIST
CREATE TABLE wishlist (
    customer_id   INT NOT NULL,
    product_id    INT NOT NULL,
    added_date    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (customer_id, product_id),
    FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id)  REFERENCES products(product_id)  ON DELETE CASCADE
) ENGINE = InnoDB;

-- CART
CREATE TABLE cart (
    customer_id   INT NOT NULL,
    product_id    INT NOT NULL,
    quantity      INT NOT NULL,
    added_date    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (customer_id, product_id),
    FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id)  REFERENCES products(product_id)  ON DELETE CASCADE,
    CHECK (quantity >= 1)
) ENGINE = InnoDB;

-- REVIEWS
CREATE TABLE reviews (
    review_id       INT AUTO_INCREMENT PRIMARY KEY,
    order_item_id   INT NOT NULL UNIQUE,
    reviewer_name   VARCHAR(50) NOT NULL,
    rating          TINYINT NOT NULL,
    comment         TEXT,
    is_hidden       TINYINT(1) NOT NULL DEFAULT 0,
    review_date     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (order_item_id) REFERENCES order_items(order_item_id) ON DELETE CASCADE,
    CHECK (rating BETWEEN 1 AND 5)
) ENGINE = InnoDB;

-- row pear pitcure to able to hide
CREATE TABLE IF NOT EXISTS game_screenshots (
    igdb_id     INT NOT NULL,                                        -- IGDB's game id (products.igdb_id)
    image_id    VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,   -- IGDB's code for the picture
    position    TINYINT UNSIGNED NOT NULL DEFAULT 0,                 -- order on the product page
    is_shown    TINYINT(1) NOT NULL DEFAULT 1,                       -- 0 = the admin hid it
    PRIMARY KEY (igdb_id, image_id),
    CHECK (image_id REGEXP '^[a-z0-9]+$')
) ENGINE = InnoDB;

-- email log for store email data
CREATE TABLE IF NOT EXISTS email_log (
    email_id      INT AUTO_INCREMENT PRIMARY KEY,
    customer_id   INT          NULL,                           
    to_email      VARCHAR(100) NOT NULL,
    subject       VARCHAR(150) NOT NULL,
    body_html     MEDIUMTEXT   NOT NULL,
    kind          VARCHAR(20)  NOT NULL, -- reset_code, password_changed, order_placed, order_status, admin_message, contac
    status        ENUM('sent', 'logged', 'failed') NOT NULL,   -- logged: MAIL_MODE=log, saved here only
    error         VARCHAR(255) NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_email_customer FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON DELETE SET NULL,
    INDEX idx_email_customer (customer_id),
    INDEX idx_email_date (created_at)
) ENGINE = InnoDB;

-- every call to or from an outside service (partner, IGDB, Twitch, ...), written by the node services
CREATE TABLE IF NOT EXISTS api_log (
    log_id       BIGINT AUTO_INCREMENT PRIMARY KEY,
    service      VARCHAR(30)  NOT NULL,                -- partner, igdb, twitch, igdb-image, ...
    direction    ENUM('in', 'out') NOT NULL,           -- in: someone called us, out: we called them
    method       VARCHAR(8)   NOT NULL,
    endpoint     VARCHAR(200) NOT NULL,                -- the path only, never a key or a password
    status       SMALLINT     NULL,                    -- HTTP status, NULL = no answer (timeout, offline)
    ok           TINYINT(1)   NOT NULL,
    duration_ms  INT          NOT NULL DEFAULT 0,
    detail       VARCHAR(255) NULL,                    -- short note, like the coupon code
    error        VARCHAR(255) NULL,
    ip           VARCHAR(45)  NULL,                    -- who called us (direction in)
    request_body  TEXT        NULL,                    -- what was sent, cut to 4 KB, keys, passwords and emails masked
    response_body TEXT        NULL,                    -- what came back, cut and masked the same way
    created_at   DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    INDEX idx_api_date (created_at),
    INDEX idx_api_service (service, created_at)
) ENGINE = InnoDB;

-- gift codes the partner store sent us: a discount at our checkout
CREATE TABLE IF NOT EXISTS partner_coupons (
    coupon_id         INT AUTO_INCREMENT PRIMARY KEY,
    code              VARCHAR(20)  NOT NULL UNIQUE,
    discount_percent  TINYINT UNSIGNED NOT NULL,
    expires_at        DATETIME     NOT NULL,           -- UTC, compared with UTC_TIMESTAMP()
    platforms         VARCHAR(150) NULL,               -- "PS5,Switch": the cart needs a game for one of them, NULL = any order
    customer_name     VARCHAR(100) NULL,
    customer_email    VARCHAR(150) NULL,
    partner_order_id  INT          NULL,
    partner_items     VARCHAR(500) NULL,               -- what was bought at the partner, as text
    issued_by         VARCHAR(100) NULL,
    received_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    times_received    INT          NOT NULL DEFAULT 1, -- the partner resends a code when our server was off
    emailed_at        DATETIME     NULL,               -- our email to the customer, sent once
    used_at           DATETIME     NULL,
    used_order_id     INT          NULL,
    CHECK (discount_percent BETWEEN 1 AND 100),
    CONSTRAINT fk_coupon_order FOREIGN KEY (used_order_id) REFERENCES orders(order_id) ON DELETE SET NULL
) ENGINE = InnoDB;

-- gift codes we send to the partner store when a customer buys from us
CREATE TABLE IF NOT EXISTS partner_outbox (
    outbox_id         INT AUTO_INCREMENT PRIMARY KEY,
    order_id          INT          NOT NULL UNIQUE,    -- one gift code per order
    code              VARCHAR(20)  NOT NULL UNIQUE,
    discount_percent  TINYINT UNSIGNED NOT NULL,
    expires_at        DATETIME     NOT NULL,           -- UTC
    status            ENUM('pending', 'sent', 'failed', 'skipped') NOT NULL DEFAULT 'pending',
    tries             INT          NOT NULL DEFAULT 0,
    last_status       SMALLINT     NULL,               -- the partner's HTTP answer
    last_error        VARCHAR(255) NULL,
    last_try_at       DATETIME     NULL,
    sent_at           DATETIME     NULL,
    emailed_at        DATETIME     NULL,               -- our email with the code, only after the partner has it
    created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_outbox_order FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
    INDEX idx_outbox_status (status)
) ENGINE = InnoDB;

-- the game's YouTube trailers from IGDB, the admin ticks the ones the product page shows
CREATE TABLE IF NOT EXISTS game_videos (
    igdb_id     INT          NOT NULL,
    video_id    VARCHAR(20)  NOT NULL,   -- YouTube id
    name        VARCHAR(150) NULL,
    position    TINYINT      NOT NULL DEFAULT 0,
    is_shown    TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (igdb_id, video_id)
) ENGINE = InnoDB;

-- one row per game: OpenCritic (critics) and Steam (players), saved so the product page never calls the APIs
CREATE TABLE IF NOT EXISTS game_ratings (
    igdb_id           INT          NOT NULL PRIMARY KEY,
    opencritic_id     INT          NULL,
    critic_score      TINYINT      NULL,   -- OpenCritic top critic average 0-100
    critic_percent    TINYINT      NULL,   -- % of critics who recommend it
    critic_tier       VARCHAR(20)  NULL,   -- Mighty, Strong, Fair, Weak
    critic_count      INT          NULL,   -- all critic reviews on OpenCritic
    critic_url        VARCHAR(255) NULL,
    critic_reviews    TEXT         NULL,   -- JSON: a few critic reviews (outlet, score, snippet, link)
    steam_appid       INT          NULL,
    steam_desc        VARCHAR(40)  NULL,   -- "Very Positive"
    steam_positive    INT          NULL,
    steam_total       INT          NULL,
    steam_reviews     TEXT         NULL,   -- JSON: a few helpful player reviews
    steam_news        TEXT         NULL,   -- JSON: latest announcements from the developers on Steam
    steam_players_now INT          NULL,   -- players in game on Steam when the ratings were updated
    updated_at        DATETIME     NULL
) ENGINE = InnoDB;

-- AI assistant chats (customer chat on the store, admin assistant), kept 30 days so the admin can read what people ask
CREATE TABLE IF NOT EXISTS ai_chats (
    chat_id      INT AUTO_INCREMENT PRIMARY KEY,
    role         ENUM('customer', 'admin') NOT NULL,
    customer_id  INT          NULL,                    -- the visitor's customer row (guest or account)
    admin_id     INT          NULL,
    ip           VARCHAR(45)  NULL,
    title        VARCHAR(120) NOT NULL DEFAULT '',     -- the first question, for the list
    messages     INT          NOT NULL DEFAULT 0,
    refused      INT          NOT NULL DEFAULT 0,      -- questions refused (off topic, prompt injection, bad words)
    started_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ai_chat_customer FOREIGN KEY (customer_id) REFERENCES customers(customer_id) ON DELETE SET NULL,
    INDEX idx_ai_chat_last (last_at),
    INDEX idx_ai_chat_customer (customer_id)
) ENGINE = InnoDB;

CREATE TABLE IF NOT EXISTS ai_messages (
    message_id   INT AUTO_INCREMENT PRIMARY KEY,
    chat_id      INT          NOT NULL,
    sender       ENUM('user', 'assistant') NOT NULL,
    body         TEXT         NOT NULL,
    tools        VARCHAR(255) NULL,                    -- the data the answer used, like "best_sellers, game_info"
    blocked      TINYINT(1)   NOT NULL DEFAULT 0,      -- 1 = refused or the answer was unsafe
    duration_ms  INT          NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ai_message_chat FOREIGN KEY (chat_id) REFERENCES ai_chats(chat_id) ON DELETE CASCADE,
    INDEX idx_ai_message_chat (chat_id),
    INDEX idx_ai_message_date (created_at)
) ENGINE = InnoDB;

-- create DB user 
CREATE USER IF NOT EXISTS 'GameStore'@'localhost' IDENTIFIED BY 'Game@123';
GRANT ALL PRIVILEGES ON gamestore_db.* TO 'GameStore'@'localhost';

-- the node services may only add rows to api_log, nothing else (change the password, and put it in .env as LOG_DB_PASS)
CREATE USER IF NOT EXISTS 'GameStoreLog'@'localhost' IDENTIFIED BY 'Log@123';
GRANT INSERT ON gamestore_db.api_log TO 'GameStoreLog'@'localhost';
FLUSH PRIVILEGES;