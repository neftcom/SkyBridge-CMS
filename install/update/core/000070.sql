-- Reviewed SQLite 69 -> 70 service-entitlement migration.
-- Must run inside the verified offline migration transaction; no FK disable.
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
-- Administrative service trial: one immutable scoped policy, one allowance
-- per account, one common usage receipt table for paid and trial rights.
CREATE TABLE core_service_trials (
 grant_id TEXT PRIMARY KEY CHECK(length(grant_id)=32 AND grant_id NOT GLOB '*[^0-9a-f]*'),
 terms_sha256 TEXT NOT NULL UNIQUE CHECK(length(terms_sha256)=64 AND terms_sha256 NOT GLOB '*[^0-9a-f]*'),
 revision INTEGER NOT NULL CHECK(revision>0),
 issuer_account_id INTEGER NOT NULL CHECK(issuer_account_id>0),
 origin TEXT NOT NULL CHECK(length(origin)>0),
 principal TEXT NOT NULL CHECK(principal IN ('account','site_group')),
 principal_account_id INTEGER NOT NULL CHECK(principal_account_id>=0),
 site_group_id TEXT NOT NULL,
 live_account_id INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 live_group_id TEXT REFERENCES core_group_records(site_group_id) ON DELETE SET NULL,
 scope_json TEXT NOT NULL CHECK(json_valid(scope_json) AND json_type(scope_json)='array' AND json_array_length(scope_json)>0),
 starts_at INTEGER NOT NULL CHECK(starts_at>=0),
 expires_at INTEGER CHECK(expires_at>starts_at),
 units_total INTEGER NOT NULL CHECK(units_total>=0),
 issued_at INTEGER NOT NULL CHECK(issued_at>=0),
 revoked_at INTEGER CHECK(revoked_at>=issued_at),
 revoke_receipt_sha256 TEXT UNIQUE CHECK(length(revoke_receipt_sha256)=64 AND revoke_receipt_sha256 NOT GLOB '*[^0-9a-f]*'),
 CHECK(expires_at IS NOT NULL OR units_total>0),
 CHECK((principal='account' AND principal_account_id>0 AND site_group_id='' AND live_group_id IS NULL
        AND (live_account_id IS NULL OR live_account_id=principal_account_id))
    OR (principal='site_group' AND principal_account_id=0 AND length(site_group_id)>0 AND live_account_id IS NULL
        AND (live_group_id IS NULL OR live_group_id=site_group_id))),
 CHECK((revoked_at IS NULL)=(revoke_receipt_sha256 IS NULL))
) STRICT, WITHOUT ROWID;
CREATE INDEX core_service_trial_account ON core_service_trials(live_account_id,origin) WHERE revoked_at IS NULL;
CREATE INDEX core_service_trial_group ON core_service_trials(live_group_id,origin) WHERE revoked_at IS NULL;
CREATE TRIGGER core_service_trial_terms_immutable BEFORE UPDATE OF grant_id,terms_sha256,revision,issuer_account_id,origin,principal,principal_account_id,site_group_id,scope_json,starts_at,expires_at,units_total,issued_at ON core_service_trials
BEGIN SELECT RAISE(ABORT,'Immutable trial terms'); END;
CREATE TRIGGER core_service_trial_principal_immutable BEFORE UPDATE OF live_account_id,live_group_id ON core_service_trials
WHEN (NEW.live_account_id IS NOT OLD.live_account_id AND NEW.live_account_id IS NOT NULL)
 OR (NEW.live_group_id IS NOT OLD.live_group_id AND NEW.live_group_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Trial principal cannot be reattached'); END;
CREATE TRIGGER core_service_trial_revoke_terminal BEFORE UPDATE OF revoked_at,revoke_receipt_sha256 ON core_service_trials
WHEN OLD.revoked_at IS NOT NULL AND (NEW.revoked_at IS NOT OLD.revoked_at OR NEW.revoke_receipt_sha256 IS NOT OLD.revoke_receipt_sha256)
BEGIN SELECT RAISE(ABORT,'Trial revocation is terminal'); END;
CREATE TRIGGER core_service_trial_no_delete BEFORE DELETE ON core_service_trials
BEGIN SELECT RAISE(ABORT,'Trial history is immutable'); END;

-- Common paid and materialized trial rights. Payment evidence is never fabricated.
CREATE TABLE core_paid_entitlements (
 entitlement_id TEXT PRIMARY KEY CHECK(length(entitlement_id)=32 AND entitlement_id NOT GLOB '*[^0-9a-f]*'),
 receipt_sha256 TEXT UNIQUE CHECK(length(receipt_sha256)=64 AND receipt_sha256 NOT GLOB '*[^0-9a-f]*'),
 account_id INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 origin TEXT NOT NULL CHECK(length(origin)>0),
 service_id TEXT CHECK(length(service_id)=32 AND service_id NOT GLOB '*[^0-9a-f]*'),
 tariff_revision INTEGER CHECK(tariff_revision>0),
 quote_sha256 TEXT CHECK(length(quote_sha256)=64 AND quote_sha256 NOT GLOB '*[^0-9a-f]*'),
 resource_kind TEXT CHECK(length(resource_kind) BETWEEN 1 AND 96 AND resource_kind NOT GLOB '*[^a-z0-9._-]*'),
 resource_id TEXT CHECK(length(resource_id) BETWEEN 1 AND 128 AND resource_id NOT GLOB '*[^A-Za-z0-9._:-]*'),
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
 trial_grant_id TEXT REFERENCES core_service_trials(grant_id) ON DELETE RESTRICT,
 trial_subject_id INTEGER CHECK(trial_subject_id>0),
 UNIQUE(trial_grant_id,trial_subject_id),
 CHECK((grant_source='payment' AND receipt_sha256 IS NOT NULL AND service_id IS NOT NULL AND tariff_revision IS NOT NULL
       AND quote_sha256 IS NOT NULL AND resource_kind IS NOT NULL AND resource_id IS NOT NULL
       AND trial_grant_id IS NULL AND trial_subject_id IS NULL)
    OR (grant_source='trial' AND receipt_sha256 IS NULL AND service_id IS NULL AND tariff_revision IS NULL
       AND quote_sha256 IS NULL AND resource_kind IS NULL AND resource_id IS NULL
       AND trial_grant_id IS NOT NULL AND trial_subject_id IS NOT NULL
       AND (account_id IS NULL OR account_id=trial_subject_id) AND access_mode IN ('timed','metered')
       AND (expires_at IS NULL OR expires_at>issued_at) AND (revoke_reason IS NULL OR revoke_reason='administrative'))),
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
 used_at INTEGER NOT NULL CHECK(used_at>=0),
 service_id TEXT CHECK(length(service_id)=32 AND service_id NOT GLOB '*[^0-9a-f]*'),
 resource_kind TEXT CHECK(length(resource_kind) BETWEEN 1 AND 96 AND resource_kind NOT GLOB '*[^a-z0-9._-]*'),
 resource_id TEXT CHECK(length(resource_id) BETWEEN 1 AND 128 AND resource_id NOT GLOB '*[^A-Za-z0-9._:-]*'),
 CHECK((service_id IS NULL AND resource_kind IS NULL AND resource_id IS NULL)
    OR (service_id IS NOT NULL AND resource_kind IS NOT NULL AND resource_id IS NOT NULL))
) STRICT, WITHOUT ROWID;
CREATE INDEX core_paid_uses_entitlement ON core_paid_uses(entitlement_id,used_at,request_key);
INSERT INTO core_paid_entitlements(entitlement_id,receipt_sha256,account_id,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,expires_at,units_total,units_left,revoked_at,revoke_reason,revoke_receipt_sha256)
 SELECT entitlement_id,receipt_sha256,account_id,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,expires_at,units_total,units_left,revoked_at,revoke_reason,revoke_receipt_sha256 FROM core_paid_entitlements_v69;
INSERT INTO core_paid_uses(request_key,entitlement_id,used_at)
 SELECT request_key,entitlement_id,used_at FROM core_paid_uses_v69;
DROP TABLE core_paid_uses_v69;
DROP TABLE core_paid_entitlements_v69;
CREATE TRIGGER core_paid_terms_immutable BEFORE UPDATE OF entitlement_id,receipt_sha256,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,expires_at,units_total,grant_source,trial_grant_id,trial_subject_id ON core_paid_entitlements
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
CREATE TRIGGER core_paid_trial_materialize_guard BEFORE INSERT ON core_paid_entitlements
WHEN NEW.grant_source='trial' AND NOT EXISTS(SELECT 1 FROM core_service_trials p
 WHERE p.grant_id=NEW.trial_grant_id AND p.origin=NEW.origin AND p.revoked_at IS NULL
 AND p.starts_at=NEW.starts_at AND p.expires_at IS NEW.expires_at AND p.units_total=NEW.units_total
 AND p.issued_at<=NEW.issued_at AND NEW.account_id IS NOT NULL AND NEW.units_left=NEW.units_total
 AND ((p.principal='account' AND p.live_account_id=NEW.account_id) OR
   (p.principal='site_group' AND p.live_group_id IS NOT NULL AND EXISTS(
     SELECT 1 FROM core_group_memberships m WHERE m.kind='site' AND m.state='active'
       AND m.group_id=p.live_group_id AND m.account_id=NEW.account_id))))
BEGIN SELECT RAISE(ABORT,'Trial allowance unavailable'); END;
CREATE TRIGGER core_paid_trial_no_delete BEFORE DELETE ON core_paid_entitlements
WHEN OLD.grant_source='trial'
BEGIN SELECT RAISE(ABORT,'Trial allowance history is immutable'); END;
CREATE TRIGGER core_paid_use_guard BEFORE INSERT ON core_paid_uses
WHEN NOT EXISTS(SELECT 1 FROM core_paid_entitlements e WHERE e.entitlement_id=NEW.entitlement_id
 AND e.account_id IS NOT NULL AND e.revoked_at IS NULL AND e.issued_at<=NEW.used_at
 AND (e.expires_at IS NULL OR e.expires_at>NEW.used_at)
 AND (e.units_total=0 OR e.units_left>0)
 AND ((e.grant_source='payment' AND (NEW.service_id IS NULL OR
      (NEW.service_id=e.service_id AND NEW.resource_kind=e.resource_kind AND NEW.resource_id=e.resource_id)))
 OR (e.grant_source='trial' AND EXISTS(SELECT 1 FROM core_service_trials p
     WHERE p.grant_id=e.trial_grant_id AND p.revoked_at IS NULL AND ((p.principal='account' AND p.live_account_id=e.account_id) OR
   (p.principal='site_group' AND p.live_group_id IS NOT NULL AND EXISTS(
     SELECT 1 FROM core_group_memberships m WHERE m.kind='site' AND m.state='active'
       AND m.group_id=p.live_group_id AND m.account_id=e.account_id)))
       AND EXISTS(SELECT 1 FROM json_each(p.scope_json) s
          WHERE json_extract(s.value,'$.service_id')=NEW.service_id
            AND json_extract(s.value,'$.resource.kind')=NEW.resource_kind
            AND json_extract(s.value,'$.resource.id')=NEW.resource_id)))))
BEGIN SELECT RAISE(ABORT,'Entitlement unavailable'); END;
CREATE TRIGGER core_paid_use_debit AFTER INSERT ON core_paid_uses
BEGIN UPDATE core_paid_entitlements SET units_left=units_left-1 WHERE entitlement_id=NEW.entitlement_id AND units_total>0; END;
CREATE TRIGGER core_paid_use_immutable BEFORE UPDATE ON core_paid_uses
BEGIN SELECT RAISE(ABORT,'Immutable usage receipt'); END;
