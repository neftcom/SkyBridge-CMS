-- SPDX-License-Identifier: MIT
-- Explicit PostgreSQL 16+ physical schema candidate. Not a site installation permit.

-- Orders are local, unpaid requests; no capture or entitlement state exists yet.
CREATE TABLE mod_payments__services (
 service_id TEXT COLLATE "C" PRIMARY KEY CHECK(length(service_id)=32 AND service_id !~ '[^0-9a-f]'),
 origin TEXT COLLATE "C" NOT NULL CHECK(length(origin)>0),
 revision BIGINT NOT NULL CHECK(revision>0),
 title TEXT COLLATE "C" NOT NULL CHECK(length(title)>0),
 currency TEXT COLLATE "C" NOT NULL CHECK(length(currency)=3 AND currency !~ '[^A-Z]'),
 amount_minor BIGINT NOT NULL CHECK(amount_minor>0),
 access_mode TEXT COLLATE "C" NOT NULL CHECK(access_mode IN ('once','timed','metered','unlimited')),
 duration_seconds BIGINT NOT NULL CHECK(duration_seconds>=0),
 units BIGINT NOT NULL CHECK(units>=0),
 state TEXT COLLATE "C" NOT NULL CHECK(state IN ('draft','available','withdrawn')),
 updated_at BIGINT NOT NULL CHECK(updated_at>=0),
 UNIQUE(service_id,origin),
 CHECK((access_mode='once' AND duration_seconds=0 AND units=1) OR
       (access_mode='timed' AND duration_seconds>0 AND units=0) OR
       (access_mode='metered' AND units>0) OR
       (access_mode='unlimited' AND duration_seconds=0 AND units=0))
);
-- A tariff title can exceed the physical btree tuple size. Filter the
-- bounded origin/state range and sort the canonical title in the query.
CREATE INDEX mod_payments__catalog ON mod_payments__services(origin,state,service_id);
CREATE TABLE mod_payments__orders (
 order_id TEXT COLLATE "C" PRIMARY KEY CHECK(length(order_id)=32 AND order_id !~ '[^0-9a-f]'),
 account_id BIGINT REFERENCES core_accounts(id) ON DELETE SET NULL,
 origin TEXT COLLATE "C" NOT NULL,
 service_id TEXT COLLATE "C" NOT NULL,
 revision BIGINT NOT NULL CHECK(revision>0),
 title TEXT COLLATE "C" NOT NULL CHECK(length(title)>0),
 currency TEXT COLLATE "C" NOT NULL CHECK(length(currency)=3 AND currency !~ '[^A-Z]'),
 amount_minor BIGINT NOT NULL CHECK(amount_minor>0),
 access_mode TEXT COLLATE "C" NOT NULL CHECK(access_mode IN ('once','timed','metered','unlimited')),
 duration_seconds BIGINT NOT NULL CHECK(duration_seconds>=0),
 units BIGINT NOT NULL CHECK(units>=0),
 request_key TEXT COLLATE "C" NOT NULL CHECK(length(request_key)=32 AND request_key !~ '[^0-9a-f]'),
 quote_sha256 TEXT COLLATE "C" NOT NULL CHECK(length(quote_sha256)=64 AND quote_sha256 !~ '[^0-9a-f]'),
 state TEXT COLLATE "C" NOT NULL DEFAULT 'unpaid' CHECK(state IN ('unpaid','cancelled')),
 created_at BIGINT NOT NULL CHECK(created_at>=0),
 cancelled_at BIGINT,
 UNIQUE(account_id,origin,request_key),
 FOREIGN KEY(service_id,origin) REFERENCES mod_payments__services(service_id,origin) ON DELETE RESTRICT,
 CHECK((access_mode='once' AND duration_seconds=0 AND units=1) OR
       (access_mode='timed' AND duration_seconds>0 AND units=0) OR
       (access_mode='metered' AND units>0) OR
       (access_mode='unlimited' AND duration_seconds=0 AND units=0)),
 CHECK((state='unpaid' AND cancelled_at IS NULL) OR
       (state='cancelled' AND cancelled_at IS NOT NULL AND cancelled_at>=created_at))
);
CREATE INDEX mod_payments__own_orders ON mod_payments__orders(account_id,origin,created_at DESC,order_id);
CREATE INDEX mod_payments__origin_orders ON mod_payments__orders(origin,created_at DESC,order_id);

CREATE FUNCTION mod_payments__order_terms_immutable_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    RAISE EXCEPTION 'Immutable order terms' USING ERRCODE='23514';
    RETURN NEW;
END;
$$;
CREATE TRIGGER mod_payments__order_terms_immutable BEFORE UPDATE OF order_id,origin,service_id,revision,title,currency,amount_minor,access_mode,duration_seconds,units,request_key,quote_sha256,created_at ON mod_payments__orders
FOR EACH ROW EXECUTE FUNCTION mod_payments__order_terms_immutable_fn();

CREATE FUNCTION mod_payments__order_actor_immutable_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF NEW.account_id IS DISTINCT FROM OLD.account_id AND NEW.account_id IS NOT NULL THEN
        RAISE EXCEPTION 'Immutable order actor' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER mod_payments__order_actor_immutable BEFORE UPDATE OF account_id ON mod_payments__orders
FOR EACH ROW EXECUTE FUNCTION mod_payments__order_actor_immutable_fn();

CREATE FUNCTION mod_payments__order_cancelled_immutable_fn() RETURNS trigger
LANGUAGE plpgsql SET search_path = pg_catalog, cms_site, pg_temp AS $$
BEGIN
    IF OLD.state='cancelled' AND (NEW.state<>OLD.state OR NEW.cancelled_at IS DISTINCT FROM OLD.cancelled_at) THEN
        RAISE EXCEPTION 'Cancelled order is terminal' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END;
$$;
CREATE TRIGGER mod_payments__order_cancelled_immutable BEFORE UPDATE OF state,cancelled_at ON mod_payments__orders
FOR EACH ROW EXECUTE FUNCTION mod_payments__order_cancelled_immutable_fn();

