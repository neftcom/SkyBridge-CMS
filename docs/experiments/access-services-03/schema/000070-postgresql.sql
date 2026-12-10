-- DRAFT ONLY: PostgreSQL 16+ physical candidate, NOT a production migration permit.
-- Execute only in an isolated serializable schema fixture with a recovery checkpoint.
ALTER TABLE core_paid_entitlements
 ALTER COLUMN receipt_sha256 DROP NOT NULL,
 ALTER COLUMN tariff_revision DROP NOT NULL,
 ALTER COLUMN quote_sha256 DROP NOT NULL,
 ADD COLUMN grant_source TEXT COLLATE "C" NOT NULL DEFAULT 'payment' CHECK(grant_source IN ('payment','trial')),
 ADD COLUMN trial_issuer_id BIGINT CHECK(trial_issuer_id>0),
 ADD COLUMN trial_receipt_sha256 TEXT COLLATE "C" UNIQUE CHECK(length(trial_receipt_sha256)=64 AND trial_receipt_sha256 !~ '[^0-9a-f]'),
 ADD CONSTRAINT core_paid_grant_provenance CHECK(
   (grant_source='payment' AND receipt_sha256 IS NOT NULL AND tariff_revision IS NOT NULL AND quote_sha256 IS NOT NULL
      AND trial_issuer_id IS NULL AND trial_receipt_sha256 IS NULL)
   OR (grant_source='trial' AND receipt_sha256 IS NULL AND tariff_revision IS NULL AND quote_sha256 IS NULL
      AND trial_issuer_id IS NOT NULL AND trial_receipt_sha256 IS NOT NULL
      AND access_mode IN ('timed','metered') AND (expires_at IS NOT NULL OR units_total>0) AND (expires_at IS NULL OR expires_at>issued_at)
      AND (revoke_reason IS NULL OR revoke_reason='administrative'))
 );
DROP TRIGGER core_paid_terms_immutable ON core_paid_entitlements;
CREATE TRIGGER core_paid_terms_immutable BEFORE UPDATE OF entitlement_id,receipt_sha256,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,expires_at,units_total,grant_source,trial_issuer_id,trial_receipt_sha256 ON core_paid_entitlements
FOR EACH ROW EXECUTE FUNCTION core_paid_terms_immutable_fn();
