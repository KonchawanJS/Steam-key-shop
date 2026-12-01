BEGIN;
CREATE TABLE users (
 id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 username VARCHAR(40) NOT NULL UNIQUE,
 email VARCHAR(254) NOT NULL,
 password_hash VARCHAR(255) NOT NULL,
 role VARCHAR(10) NOT NULL DEFAULT 'user' CHECK (role IN ('user','admin')),
 created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX users_email_unique ON users (lower(email));
CREATE TABLE games (
 id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 title VARCHAR(160) NOT NULL,
 description TEXT NOT NULL DEFAULT '',
 price NUMERIC(12,2) NOT NULL CHECK (price > 0 AND price <= 9999999.99),
 cover_image VARCHAR(100),
 is_active BOOLEAN NOT NULL DEFAULT TRUE,
 created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE TABLE orders (
 id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
 total_price NUMERIC(14,2) NOT NULL CHECK (total_price > 0),
 status VARCHAR(12) NOT NULL DEFAULT 'Pending' CHECK (status IN ('Pending','Completed','Cancelled')),
 checkout_token VARCHAR(64) NOT NULL UNIQUE,
 expires_at TIMESTAMPTZ DEFAULT (now() + interval '30 minutes'),
 created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
 completed_at TIMESTAMPTZ
);
CREATE TABLE game_keys (
 id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 game_id BIGINT NOT NULL REFERENCES games(id) ON DELETE RESTRICT,
 key_code VARCHAR(255) NOT NULL UNIQUE,
 status VARCHAR(10) NOT NULL DEFAULT 'Available' CHECK (status IN ('Available','Sold')),
 created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
-- Quantity and price snapshots before a key is allocated on approval.
CREATE TABLE order_lines (
 id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 order_id BIGINT NOT NULL REFERENCES orders(id) ON DELETE RESTRICT,
 game_id BIGINT NOT NULL REFERENCES games(id) ON DELETE RESTRICT,
 title VARCHAR(160) NOT NULL,
 quantity INTEGER NOT NULL CHECK (quantity BETWEEN 1 AND 10),
 price NUMERIC(12,2) NOT NULL CHECK (price > 0),
 UNIQUE (order_id, game_id)
);
CREATE TABLE order_items (
 id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 order_id BIGINT NOT NULL REFERENCES orders(id) ON DELETE RESTRICT,
 game_key_id BIGINT NOT NULL UNIQUE REFERENCES game_keys(id) ON DELETE RESTRICT,
 price NUMERIC(12,2) NOT NULL CHECK (price > 0)
);
CREATE TABLE payments (
 id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 order_id BIGINT NOT NULL UNIQUE REFERENCES orders(id) ON DELETE RESTRICT,
 payment_method VARCHAR(20) NOT NULL DEFAULT 'PromptPay' CHECK (payment_method = 'PromptPay'),
 slip_image VARCHAR(100) NOT NULL,
 status VARCHAR(10) NOT NULL DEFAULT 'Pending' CHECK (status IN ('Pending','Approved','Rejected')),
 paid_at TIMESTAMPTZ NOT NULL DEFAULT now(),
 reviewed_by BIGINT REFERENCES users(id) ON DELETE RESTRICT,
 reviewed_at TIMESTAMPTZ,
 review_note VARCHAR(500)
);
CREATE TABLE reviews (
 id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
 user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
 game_id BIGINT NOT NULL REFERENCES games(id) ON DELETE RESTRICT,
 rating SMALLINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
 comment VARCHAR(2000) NOT NULL,
 created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
 UNIQUE (user_id, game_id)
);
CREATE TABLE login_attempts (
 bucket VARCHAR(64) PRIMARY KEY,
 attempts INTEGER NOT NULL DEFAULT 1,
 window_start TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX game_keys_stock ON game_keys(game_id, id) WHERE status = 'Available';
CREATE INDEX game_keys_game ON game_keys(game_id);
CREATE INDEX orders_user_date ON orders(user_id, created_at DESC);
CREATE INDEX orders_pending_expiry ON orders(expires_at) WHERE status = 'Pending';
CREATE INDEX order_lines_game ON order_lines(game_id);
CREATE INDEX order_items_order ON order_items(order_id);
CREATE INDEX payments_review ON payments(status, paid_at);
CREATE INDEX payments_reviewer ON payments(reviewed_by);
CREATE INDEX reviews_game_date ON reviews(game_id, created_at DESC);
CREATE INDEX games_catalog ON games(is_active, created_at DESC);
ALTER TABLE payments ALTER COLUMN slip_image DROP NOT NULL;
ALTER TABLE payments ADD COLUMN provider VARCHAR(10) NOT NULL DEFAULT 'manual' CHECK (provider IN ('manual','stripe','demo'));
ALTER TABLE payments ADD COLUMN provider_reference VARCHAR(255) UNIQUE;
ALTER TABLE payments ADD CONSTRAINT payments_evidence_check CHECK (
 (provider='manual' AND slip_image IS NOT NULL) OR (provider IN ('stripe','demo') AND slip_image IS NULL)
);
CREATE TABLE gateway_checkouts (
 order_id BIGINT PRIMARY KEY REFERENCES orders(id) ON DELETE RESTRICT,
 payment_id BIGINT NOT NULL UNIQUE REFERENCES payments(id) ON DELETE RESTRICT,
 idempotency_key VARCHAR(64) NOT NULL UNIQUE,
 request_payload JSONB NOT NULL,
 livemode BOOLEAN NOT NULL,
 stripe_session_id VARCHAR(255) UNIQUE,
 checkout_url TEXT,
 status VARCHAR(12) NOT NULL DEFAULT 'Creating' CHECK (status IN ('Creating','Open','Processing','Paid','Expired','Failed','NeedsReview')),
 created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
 last_checked_at TIMESTAMPTZ,
 last_error VARCHAR(160)
);
CREATE INDEX gateway_pending ON gateway_checkouts(last_checked_at NULLS FIRST) WHERE status NOT IN ('Paid','Expired','Failed');
CREATE TABLE gateway_events (
 event_id VARCHAR(255) PRIMARY KEY,
 event_type VARCHAR(100) NOT NULL,
 stripe_session_id VARCHAR(255) NOT NULL,
 processed_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
COMMIT;
