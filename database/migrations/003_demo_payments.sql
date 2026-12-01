-- Enable local demo payments on an existing automatic-payment database. Apply once.
BEGIN;

ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_provider_check;
ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_evidence_check;

ALTER TABLE payments
  ADD CONSTRAINT payments_provider_check
  CHECK (provider IN ('manual','stripe','demo'));

ALTER TABLE payments
  ADD CONSTRAINT payments_evidence_check CHECK (
    (provider='manual' AND slip_image IS NOT NULL)
    OR
    (provider IN ('stripe','demo') AND slip_image IS NULL)
  );

COMMIT;
