-- Existing v1 databases: apply once. For a NEW database use schema.sql only.
BEGIN;
ALTER TABLE payments ALTER COLUMN slip_image DROP NOT NULL;
ALTER TABLE payments ADD COLUMN provider VARCHAR(10) NOT NULL DEFAULT 'manual' CHECK (provider IN ('manual','stripe'));
ALTER TABLE payments ADD COLUMN provider_reference VARCHAR(255) UNIQUE;
ALTER TABLE payments ADD CONSTRAINT payments_evidence_check CHECK (
 (provider='manual' AND slip_image IS NOT NULL) OR (provider='stripe' AND slip_image IS NULL)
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
