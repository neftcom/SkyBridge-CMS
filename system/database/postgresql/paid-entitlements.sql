-- SPDX-License-Identifier: MIT
-- Explicit PostgreSQL 16+ physical schema candidate. Not a site installation permit.

-- Independent purchased rights. An unpaid order is not an entitlement.
CREATE TABLE core_paid_entitlements (
 entitlement_id TEXT COLLATE "C" PRIMARY KEY CHECK(length(entitlement_id)=32 AND entitlement_id !~ '[^0-9a-f]'),
 receipt_sha256 TEXT COLLATE "C" NOT NULL UNIQUE CHECK(length(receipt_sha256)=64 AND receipt_sha256 !~ '[^0-9a-f]'),
 account_id BIGINT REFERENCES core_accounts(id) ON DELETE SET NULL,
 origin TEXT COLLATE "C" NOT NULL CHECK(length(origin)>0),
 service_id TEXT COLLATE "C" NOT NULL CHECK(length(service_id)=32 AND service_id !~ '[^0-9a-f]'),
 tariff_revision BIGINT NOT NULL CHECK(tariff_revision>0),
 quote_sha256 TEXT COLLATE "C" NOT NULL CHECK(length(quote_sha256)=64 AND quote_sha256 !~ '[^0-9a-f]'),
 resource_kind TEXT COLLATE "C" NOT NULL CHECK(length(resource_kind) BETWEEN 1 AND 96 AND resource_kind !~ '[^a-z0-9._-]'),
 resource_id TEXT COLLATE "C" NOT NULL CHECK(length(resource_id) BETWEEN 1 AND 128 AND resource_id !~ '[^A-Za-z0-9._:-]'),
 access_mode TEXT COLLATE "C" NOT NULL CHECK(access_mode IN ('once','timed','metered','unlimited')),
 starts_at BIGINT NOT NULL CHECK(starts_at>=0),
 issued_at BIGINT NOT NULL CHECK(issued_at>=starts_at),
 expires_at BIGINT CHECK(expires_at>starts_at),
 units_total BIGINT NOT NULL CHECK(units_total>=0),
 units_left BIGINT NOT NULL CHECK(units_left BETWEEN 0 AND units_total),
 revoked_at BIGINT CHECK(revoked_at>=issued_at),
 revoke_reason TEXT COLLATE "C" CHECK(revoke_reason IN ('refund','dispute','administrative')),
 revoke_receipt_sha256 TEXT COLLATE "C" UNIQUE CHECK(length(revoke_receipt_sha256)=64 AND revoke_receipt_sha256 !~ '[^0-9a-f]'),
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
 used_at BIGINT NOT NULL CHECK(used_at>=0)
);
CREATE INDEX core_paid_uses_entitlement ON core_paid_uses(entitlement_id,used_at,request_key);

CREATE FUNCTION core_paid_terms_immutable_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    RAISE EXCEPTION 'Immutable entitlement terms' USING ERRCODE='23514';
    RETURN NEW;
END;
$$;
CREATE TRIGGER core_paid_terms_immutable BEFORE UPDATE OF entitlement_id,receipt_sha256,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,expires_at,units_total ON core_paid_entitlements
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
BEGIN
    -- The entitlement row is the debit serialization point. No stale
    -- check can authorize a second metered use after the balance changes.
    PERFORM 1 FROM cms_site.core_paid_entitlements e WHERE e.entitlement_id=NEW.entitlement_id
        AND e.account_id IS NOT NULL AND e.revoked_at IS NULL AND e.issued_at<=NEW.used_at
        AND (e.expires_at IS NULL OR e.expires_at>NEW.used_at)
        AND (e.units_total=0 OR e.units_left>0) FOR UPDATE;
    IF NOT FOUND THEN
        RAISE EXCEPTION 'Entitlement unavailable' USING ERRCODE='23514';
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

