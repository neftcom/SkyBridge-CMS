-- SPDX-License-Identifier: MIT
-- Explicit PostgreSQL 16+ physical schema 70 candidate. Not a site installation permit.

CREATE TABLE core_service_trials (
 grant_id TEXT COLLATE "C" PRIMARY KEY CHECK(length(grant_id)=32 AND grant_id !~ '[^0-9a-f]'),
 terms_sha256 TEXT COLLATE "C" NOT NULL UNIQUE CHECK(length(terms_sha256)=64 AND terms_sha256 !~ '[^0-9a-f]'),
 revision BIGINT NOT NULL CHECK(revision>0),
 issuer_account_id BIGINT NOT NULL CHECK(issuer_account_id>0),
 origin TEXT COLLATE "C" NOT NULL CHECK(length(origin)>0),
 principal TEXT COLLATE "C" NOT NULL CHECK(principal IN ('account','site_group')),
 principal_account_id BIGINT NOT NULL CHECK(principal_account_id>=0),
 site_group_id TEXT COLLATE "C" NOT NULL,
 live_account_id BIGINT REFERENCES core_accounts(id) ON DELETE SET NULL,
 live_group_id TEXT COLLATE "C" REFERENCES core_group_records(site_group_id) ON DELETE SET NULL,
 scope_json TEXT COLLATE "C" NOT NULL CHECK(jsonb_typeof(scope_json::jsonb)='array' AND jsonb_array_length(scope_json::jsonb)>0),
 starts_at BIGINT NOT NULL CHECK(starts_at>=0),
 expires_at BIGINT CHECK(expires_at>starts_at),
 units_total BIGINT NOT NULL CHECK(units_total>=0),
 issued_at BIGINT NOT NULL CHECK(issued_at>=0),
 revoked_at BIGINT CHECK(revoked_at>=issued_at),
 revoke_receipt_sha256 TEXT COLLATE "C" UNIQUE CHECK(length(revoke_receipt_sha256)=64 AND revoke_receipt_sha256 !~ '[^0-9a-f]'),
 CHECK(expires_at IS NOT NULL OR units_total>0),
 CHECK((principal='account' AND principal_account_id>0 AND site_group_id='' AND live_group_id IS NULL
        AND (live_account_id IS NULL OR live_account_id=principal_account_id))
    OR (principal='site_group' AND principal_account_id=0 AND length(site_group_id)>0 AND live_account_id IS NULL
        AND (live_group_id IS NULL OR live_group_id=site_group_id))),
 CHECK((revoked_at IS NULL)=(revoke_receipt_sha256 IS NULL))
);
CREATE INDEX core_service_trial_account ON core_service_trials(live_account_id,origin) WHERE revoked_at IS NULL;
CREATE INDEX core_service_trial_group ON core_service_trials(live_group_id,origin) WHERE revoked_at IS NULL;

CREATE TABLE core_paid_entitlements (
 entitlement_id TEXT COLLATE "C" PRIMARY KEY CHECK(length(entitlement_id)=32 AND entitlement_id !~ '[^0-9a-f]'),
 receipt_sha256 TEXT COLLATE "C" UNIQUE CHECK(length(receipt_sha256)=64 AND receipt_sha256 !~ '[^0-9a-f]'),
 account_id BIGINT REFERENCES core_accounts(id) ON DELETE SET NULL,
 origin TEXT COLLATE "C" NOT NULL CHECK(length(origin)>0),
 service_id TEXT COLLATE "C" CHECK(length(service_id)=32 AND service_id !~ '[^0-9a-f]'),
 tariff_revision BIGINT CHECK(tariff_revision>0),
 quote_sha256 TEXT COLLATE "C" CHECK(length(quote_sha256)=64 AND quote_sha256 !~ '[^0-9a-f]'),
 resource_kind TEXT COLLATE "C" CHECK(length(resource_kind) BETWEEN 1 AND 96 AND resource_kind !~ '[^a-z0-9._-]'),
 resource_id TEXT COLLATE "C" CHECK(length(resource_id) BETWEEN 1 AND 128 AND resource_id !~ '[^A-Za-z0-9._:-]'),
 access_mode TEXT COLLATE "C" NOT NULL CHECK(access_mode IN ('once','timed','metered','unlimited')),
 starts_at BIGINT NOT NULL CHECK(starts_at>=0),
 issued_at BIGINT NOT NULL CHECK(issued_at>=starts_at),
 expires_at BIGINT CHECK(expires_at>starts_at),
 units_total BIGINT NOT NULL CHECK(units_total>=0),
 units_left BIGINT NOT NULL CHECK(units_left BETWEEN 0 AND units_total),
 revoked_at BIGINT CHECK(revoked_at>=issued_at),
 revoke_reason TEXT COLLATE "C" CHECK(revoke_reason IN ('refund','dispute','administrative')),
 revoke_receipt_sha256 TEXT COLLATE "C" UNIQUE CHECK(length(revoke_receipt_sha256)=64 AND revoke_receipt_sha256 !~ '[^0-9a-f]'),
 grant_source TEXT COLLATE "C" NOT NULL DEFAULT 'payment' CHECK(grant_source IN ('payment','trial')),
 trial_grant_id TEXT COLLATE "C" REFERENCES core_service_trials(grant_id) ON DELETE RESTRICT,
 trial_subject_id BIGINT CHECK(trial_subject_id>0),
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
);
CREATE INDEX core_paid_entitlement_scope ON core_paid_entitlements(account_id,origin,service_id,resource_kind,resource_id,expires_at,entitlement_id) WHERE revoked_at IS NULL;
CREATE INDEX core_paid_entitlement_account ON core_paid_entitlements(account_id);
CREATE TABLE core_paid_uses (
 request_key TEXT COLLATE "C" PRIMARY KEY CHECK(length(request_key)=32 AND request_key !~ '[^0-9a-f]'),
 entitlement_id TEXT COLLATE "C" NOT NULL REFERENCES core_paid_entitlements(entitlement_id) ON DELETE RESTRICT,
 used_at BIGINT NOT NULL CHECK(used_at>=0),
 service_id TEXT COLLATE "C" CHECK(length(service_id)=32 AND service_id !~ '[^0-9a-f]'),
 resource_kind TEXT COLLATE "C" CHECK(length(resource_kind) BETWEEN 1 AND 96 AND resource_kind !~ '[^a-z0-9._-]'),
 resource_id TEXT COLLATE "C" CHECK(length(resource_id) BETWEEN 1 AND 128 AND resource_id !~ '[^A-Za-z0-9._:-]'),
 CHECK((service_id IS NULL AND resource_kind IS NULL AND resource_id IS NULL)
    OR (service_id IS NOT NULL AND resource_kind IS NOT NULL AND resource_id IS NOT NULL))
);
CREATE INDEX core_paid_uses_entitlement ON core_paid_uses(entitlement_id,used_at,request_key);


CREATE FUNCTION core_service_trial_terms_immutable_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    RAISE EXCEPTION 'Immutable trial terms' USING ERRCODE='23514';
END;
$$;
CREATE TRIGGER core_service_trial_terms_immutable BEFORE UPDATE OF grant_id,terms_sha256,revision,issuer_account_id,origin,principal,principal_account_id,site_group_id,scope_json,starts_at,expires_at,units_total,issued_at ON core_service_trials
FOR EACH ROW EXECUTE FUNCTION core_service_trial_terms_immutable_fn();

CREATE FUNCTION core_service_trial_principal_immutable_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF (NEW.live_account_id IS DISTINCT FROM OLD.live_account_id AND NEW.live_account_id IS NOT NULL)
        OR (NEW.live_group_id IS DISTINCT FROM OLD.live_group_id AND NEW.live_group_id IS NOT NULL) THEN
        RAISE EXCEPTION 'Trial principal cannot be reattached' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_service_trial_principal_immutable BEFORE UPDATE OF live_account_id,live_group_id ON core_service_trials
FOR EACH ROW EXECUTE FUNCTION core_service_trial_principal_immutable_fn();

CREATE FUNCTION core_service_trial_revoke_terminal_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.revoked_at IS NOT NULL AND (NEW.revoked_at IS DISTINCT FROM OLD.revoked_at OR NEW.revoke_receipt_sha256 IS DISTINCT FROM OLD.revoke_receipt_sha256) THEN
        RAISE EXCEPTION 'Trial revocation is terminal' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_service_trial_revoke_terminal BEFORE UPDATE OF revoked_at,revoke_receipt_sha256 ON core_service_trials
FOR EACH ROW EXECUTE FUNCTION core_service_trial_revoke_terminal_fn();

CREATE FUNCTION core_service_trial_no_delete_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    RAISE EXCEPTION 'Trial history is immutable' USING ERRCODE='23514';
END;
$$;
CREATE TRIGGER core_service_trial_no_delete BEFORE DELETE ON core_service_trials
FOR EACH ROW EXECUTE FUNCTION core_service_trial_no_delete_fn();

CREATE FUNCTION core_paid_trial_materialize_guard_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.grant_source='trial' THEN
        PERFORM 1 FROM cms_site.core_service_trials p
        WHERE p.grant_id=NEW.trial_grant_id AND p.origin=NEW.origin AND p.revoked_at IS NULL
          AND p.starts_at=NEW.starts_at AND p.expires_at IS NOT DISTINCT FROM NEW.expires_at
          AND p.units_total=NEW.units_total AND p.issued_at<=NEW.issued_at
          AND NEW.account_id IS NOT NULL AND NEW.units_left=NEW.units_total
          AND ((p.principal='account' AND p.live_account_id=NEW.account_id) OR
               (p.principal='site_group' AND p.live_group_id IS NOT NULL AND EXISTS(
                 SELECT 1 FROM cms_site.core_group_memberships m WHERE m.kind='site' AND m.state='active'
                   AND m.group_id=p.live_group_id AND m.account_id=NEW.account_id))) FOR UPDATE;
        IF NOT FOUND THEN
            RAISE EXCEPTION 'Trial allowance unavailable' USING ERRCODE='23514';
        END IF;
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_paid_trial_materialize_guard BEFORE INSERT ON core_paid_entitlements
FOR EACH ROW EXECUTE FUNCTION core_paid_trial_materialize_guard_fn();

CREATE FUNCTION core_paid_trial_no_delete_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.grant_source='trial' THEN
        RAISE EXCEPTION 'Trial allowance history is immutable' USING ERRCODE='23514';
    END IF;
    RETURN OLD;
END;
$$;
CREATE TRIGGER core_paid_trial_no_delete BEFORE DELETE ON core_paid_entitlements
FOR EACH ROW EXECUTE FUNCTION core_paid_trial_no_delete_fn();
CREATE FUNCTION core_paid_terms_immutable_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    RAISE EXCEPTION 'Immutable entitlement terms' USING ERRCODE='23514';
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_paid_terms_immutable BEFORE UPDATE OF entitlement_id,receipt_sha256,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,expires_at,units_total,grant_source,trial_grant_id,trial_subject_id ON core_paid_entitlements
FOR EACH ROW EXECUTE FUNCTION core_paid_terms_immutable_fn();

CREATE FUNCTION core_paid_account_immutable_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.account_id IS DISTINCT FROM OLD.account_id AND NEW.account_id IS NOT NULL THEN
        RAISE EXCEPTION 'Immutable entitlement account' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_paid_account_immutable BEFORE UPDATE OF account_id ON core_paid_entitlements
FOR EACH ROW EXECUTE FUNCTION core_paid_account_immutable_fn();

CREATE FUNCTION core_paid_revoke_terminal_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.revoked_at IS NOT NULL AND (NEW.revoked_at IS DISTINCT FROM OLD.revoked_at OR NEW.revoke_reason IS DISTINCT FROM OLD.revoke_reason OR NEW.revoke_receipt_sha256 IS DISTINCT FROM OLD.revoke_receipt_sha256) THEN
        RAISE EXCEPTION 'Revocation is terminal' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_paid_revoke_terminal BEFORE UPDATE OF revoked_at,revoke_reason,revoke_receipt_sha256 ON core_paid_entitlements
FOR EACH ROW EXECUTE FUNCTION core_paid_revoke_terminal_fn();

CREATE FUNCTION core_paid_balance_no_credit_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.units_left>OLD.units_left THEN
        RAISE EXCEPTION 'Cannot credit existing entitlement' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_paid_balance_no_credit BEFORE UPDATE OF units_left ON core_paid_entitlements
FOR EACH ROW EXECUTE FUNCTION core_paid_balance_no_credit_fn();

CREATE FUNCTION core_paid_use_guard_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
DECLARE
    e cms_site.core_paid_entitlements%ROWTYPE;
BEGIN
    -- Lock the common balance before any metered debit. Trial policy
    -- revocation shares the policy row lock; runtime calls are serializable.
    SELECT * INTO e FROM cms_site.core_paid_entitlements r WHERE r.entitlement_id=NEW.entitlement_id
        AND r.account_id IS NOT NULL AND r.revoked_at IS NULL AND r.issued_at<=NEW.used_at
        AND (r.expires_at IS NULL OR r.expires_at>NEW.used_at)
        AND (r.units_total=0 OR r.units_left>0) FOR UPDATE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Entitlement unavailable' USING ERRCODE='23514';
    END IF;
    IF e.grant_source='payment' THEN
        IF NEW.service_id IS NOT NULL AND (NEW.service_id IS DISTINCT FROM e.service_id OR
            NEW.resource_kind IS DISTINCT FROM e.resource_kind OR NEW.resource_id IS DISTINCT FROM e.resource_id) THEN
            RAISE EXCEPTION 'Entitlement target differs' USING ERRCODE='23514';
        END IF;
    ELSE
        PERFORM 1 FROM cms_site.core_service_trials p
        WHERE p.grant_id=e.trial_grant_id AND p.revoked_at IS NULL
          AND ((p.principal='account' AND p.live_account_id=e.account_id) OR
               (p.principal='site_group' AND p.live_group_id IS NOT NULL AND EXISTS(
                 SELECT 1 FROM cms_site.core_group_memberships m WHERE m.kind='site' AND m.state='active'
                   AND m.group_id=p.live_group_id AND m.account_id=e.account_id)))
          AND EXISTS(SELECT 1 FROM jsonb_array_elements(p.scope_json::jsonb) AS s(value)
            WHERE s.value->>'service_id'=NEW.service_id
              AND s.value->'resource'->>'kind'=NEW.resource_kind
              AND s.value->'resource'->>'id'=NEW.resource_id) FOR UPDATE;
        IF NOT FOUND THEN
            RAISE EXCEPTION 'Trial scope unavailable' USING ERRCODE='23514';
        END IF;
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_paid_use_guard BEFORE INSERT ON core_paid_uses
FOR EACH ROW EXECUTE FUNCTION core_paid_use_guard_fn();

CREATE FUNCTION core_paid_use_debit_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    UPDATE core_paid_entitlements SET units_left=units_left-1 WHERE entitlement_id=NEW.entitlement_id AND units_total>0;
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_paid_use_debit AFTER INSERT ON core_paid_uses
FOR EACH ROW EXECUTE FUNCTION core_paid_use_debit_fn();

CREATE FUNCTION core_paid_use_immutable_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    RAISE EXCEPTION 'Immutable usage receipt' USING ERRCODE='23514';
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_paid_use_immutable BEFORE UPDATE ON core_paid_uses
FOR EACH ROW EXECUTE FUNCTION core_paid_use_immutable_fn();

