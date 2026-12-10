-- Offline schema 69 -> 70 draft. Run inside the existing verified migration transaction.
-- Foreign keys stay enabled. No request or archive supplies SQL.
ALTER TABLE core_paid_uses RENAME TO core_paid_uses_v69;
ALTER TABLE core_paid_entitlements RENAME TO core_paid_entitlements_v69;
DROP TRIGGER core_paid_terms_immutable;
DROP TRIGGER core_paid_account_immutable;
DROP TRIGGER core_paid_revoke_terminal;
DROP TRIGGER core_paid_balance_no_credit;
DROP TRIGGER core_paid_use_guard;
DROP TRIGGER core_paid_use_debit;
DROP TRIGGER core_paid_use_immutable;
DROP INDEX core_paid_entitlement_scope;
DROP INDEX core_paid_entitlement_account;
DROP INDEX core_paid_uses_entitlement;
-- Common service entitlements: verified settlement or explicit owner-issued trial.
CREATE TABLE core_paid_entitlements (
 entitlement_id TEXT PRIMARY KEY CHECK(length(entitlement_id)=32 AND entitlement_id NOT GLOB '*[^0-9a-f]*'),
 receipt_sha256 TEXT UNIQUE CHECK(length(receipt_sha256)=64 AND receipt_sha256 NOT GLOB '*[^0-9a-f]*'),
 account_id INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 origin TEXT NOT NULL CHECK(length(origin)>0),
 service_id TEXT NOT NULL CHECK(length(service_id)=32 AND service_id NOT GLOB '*[^0-9a-f]*'),
 tariff_revision INTEGER CHECK(tariff_revision>0),
 quote_sha256 TEXT CHECK(length(quote_sha256)=64 AND quote_sha256 NOT GLOB '*[^0-9a-f]*'),
 resource_kind TEXT NOT NULL CHECK(length(resource_kind) BETWEEN 1 AND 96 AND resource_kind NOT GLOB '*[^a-z0-9._-]*'),
 resource_id TEXT NOT NULL CHECK(length(resource_id) BETWEEN 1 AND 128 AND resource_id NOT GLOB '*[^A-Za-z0-9._:-]*'),
 access_mode TEXT NOT NULL CHECK(access_mode IN ('once','timed','metered','unlimited')),
 starts_at INTEGER NOT NULL CHECK(starts_at>=0),
 issued_at INTEGER NOT NULL CHECK(issued_at>=starts_at),
 expires_at INTEGER CHECK(expires_at>starts_at),
 units_total INTEGER NOT NULL CHECK(units_total>=0),
 units_left INTEGER NOT NULL CHECK(units_left BETWEEN 0 AND units_total),
 revoked_at INTEGER CHECK(revoked_at>=issued_at),
 revoke_reason TEXT CHECK(revoke_reason IN ('refund','dispute','administrative')),
 revoke_receipt_sha256 TEXT UNIQUE CHECK(length(revoke_receipt_sha256)=64 AND revoke_receipt_sha256 NOT GLOB '*[^0-9a-f]*'),
 grant_source TEXT NOT NULL DEFAULT 'payment' CHECK(grant_source IN ('payment','trial')),
 trial_issuer_id INTEGER CHECK(trial_issuer_id>0),
 trial_receipt_sha256 TEXT UNIQUE CHECK(length(trial_receipt_sha256)=64 AND trial_receipt_sha256 NOT GLOB '*[^0-9a-f]*'),
 CHECK((grant_source='payment' AND receipt_sha256 IS NOT NULL AND tariff_revision IS NOT NULL AND quote_sha256 IS NOT NULL
        AND trial_issuer_id IS NULL AND trial_receipt_sha256 IS NULL) OR
       (grant_source='trial' AND receipt_sha256 IS NULL AND tariff_revision IS NULL AND quote_sha256 IS NULL
        AND trial_issuer_id IS NOT NULL AND trial_receipt_sha256 IS NOT NULL
        AND access_mode IN ('timed','metered') AND (expires_at IS NOT NULL OR units_total>0) AND (expires_at IS NULL OR expires_at>issued_at)
        AND (revoke_reason IS NULL OR revoke_reason='administrative'))),
 CHECK((access_mode='once' AND expires_at IS NULL AND units_total=1) OR
       (access_mode='timed' AND expires_at IS NOT NULL AND units_total=0) OR
       (access_mode='metered' AND units_total>0) OR
       (access_mode='unlimited' AND expires_at IS NULL AND units_total=0)),
 CHECK((revoked_at IS NULL AND revoke_reason IS NULL AND revoke_receipt_sha256 IS NULL) OR
       (revoked_at IS NOT NULL AND revoke_reason IS NOT NULL AND revoke_receipt_sha256 IS NOT NULL))
) STRICT, WITHOUT ROWID;
CREATE INDEX core_paid_entitlement_scope ON core_paid_entitlements(account_id,origin,service_id,resource_kind,resource_id,expires_at,entitlement_id) WHERE revoked_at IS NULL;
CREATE INDEX core_paid_entitlement_account ON core_paid_entitlements(account_id);
CREATE TABLE core_paid_uses (
 request_key TEXT PRIMARY KEY CHECK(length(request_key)=32 AND request_key NOT GLOB '*[^0-9a-f]*'),
 entitlement_id TEXT NOT NULL REFERENCES core_paid_entitlements(entitlement_id) ON DELETE RESTRICT,
 used_at INTEGER NOT NULL CHECK(used_at>=0)
) STRICT, WITHOUT ROWID;
CREATE INDEX core_paid_uses_entitlement ON core_paid_uses(entitlement_id,used_at,request_key);
INSERT INTO core_paid_entitlements(entitlement_id,receipt_sha256,account_id,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,expires_at,units_total,units_left,revoked_at,revoke_reason,revoke_receipt_sha256)
 SELECT entitlement_id,receipt_sha256,account_id,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,expires_at,units_total,units_left,revoked_at,revoke_reason,revoke_receipt_sha256 FROM core_paid_entitlements_v69;
INSERT INTO core_paid_uses(request_key,entitlement_id,used_at)
 SELECT request_key,entitlement_id,used_at FROM core_paid_uses_v69;
DROP TABLE core_paid_uses_v69;
DROP TABLE core_paid_entitlements_v69;
CREATE TRIGGER core_paid_terms_immutable BEFORE UPDATE OF entitlement_id,receipt_sha256,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,expires_at,units_total,grant_source,trial_issuer_id,trial_receipt_sha256 ON core_paid_entitlements
BEGIN SELECT RAISE(ABORT,'Immutable entitlement terms'); END;
CREATE TRIGGER core_paid_account_immutable BEFORE UPDATE OF account_id ON core_paid_entitlements
WHEN NEW.account_id IS NOT OLD.account_id AND NEW.account_id IS NOT NULL
BEGIN SELECT RAISE(ABORT,'Immutable entitlement account'); END;
CREATE TRIGGER core_paid_revoke_terminal BEFORE UPDATE OF revoked_at,revoke_reason,revoke_receipt_sha256 ON core_paid_entitlements
WHEN OLD.revoked_at IS NOT NULL AND (NEW.revoked_at IS NOT OLD.revoked_at OR NEW.revoke_reason IS NOT OLD.revoke_reason OR NEW.revoke_receipt_sha256 IS NOT OLD.revoke_receipt_sha256)
BEGIN SELECT RAISE(ABORT,'Revocation is terminal'); END;
CREATE TRIGGER core_paid_balance_no_credit BEFORE UPDATE OF units_left ON core_paid_entitlements
WHEN NEW.units_left>OLD.units_left
BEGIN SELECT RAISE(ABORT,'Cannot credit existing entitlement'); END;
CREATE TRIGGER core_paid_use_guard BEFORE INSERT ON core_paid_uses
WHEN NOT EXISTS(SELECT 1 FROM core_paid_entitlements e WHERE e.entitlement_id=NEW.entitlement_id
 AND e.account_id IS NOT NULL AND e.revoked_at IS NULL AND e.issued_at<=NEW.used_at
 AND (e.expires_at IS NULL OR e.expires_at>NEW.used_at)
 AND (e.units_total=0 OR e.units_left>0))
BEGIN SELECT RAISE(ABORT,'Entitlement unavailable'); END;
CREATE TRIGGER core_paid_use_debit AFTER INSERT ON core_paid_uses
BEGIN UPDATE core_paid_entitlements SET units_left=units_left-1 WHERE entitlement_id=NEW.entitlement_id AND units_total>0; END;
CREATE TRIGGER core_paid_use_immutable BEFORE UPDATE ON core_paid_uses
BEGIN SELECT RAISE(ABORT,'Immutable usage receipt'); END;
