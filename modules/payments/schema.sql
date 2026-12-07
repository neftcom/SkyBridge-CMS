-- Orders are local, unpaid requests; no capture or entitlement state exists yet.
CREATE TABLE mod_payments__services (
 service_id TEXT PRIMARY KEY CHECK(length(service_id)=32 AND service_id NOT GLOB '*[^0-9a-f]*'),
 origin TEXT NOT NULL CHECK(length(origin)>0),
 revision INTEGER NOT NULL CHECK(revision>0),
 title TEXT NOT NULL CHECK(length(title)>0),
 currency TEXT NOT NULL CHECK(length(currency)=3 AND currency NOT GLOB '*[^A-Z]*'),
 amount_minor INTEGER NOT NULL CHECK(amount_minor>0),
 access_mode TEXT NOT NULL CHECK(access_mode IN ('once','timed','metered','unlimited')),
 duration_seconds INTEGER NOT NULL CHECK(duration_seconds>=0),
 units INTEGER NOT NULL CHECK(units>=0),
 state TEXT NOT NULL CHECK(state IN ('draft','available','withdrawn')),
 updated_at INTEGER NOT NULL CHECK(updated_at>=0),
 UNIQUE(service_id,origin),
 CHECK((access_mode='once' AND duration_seconds=0 AND units=1) OR
       (access_mode='timed' AND duration_seconds>0 AND units=0) OR
       (access_mode='metered' AND units>0) OR
       (access_mode='unlimited' AND duration_seconds=0 AND units=0))
) STRICT, WITHOUT ROWID;
CREATE INDEX mod_payments__catalog ON mod_payments__services(origin,state,title,service_id);
CREATE TABLE mod_payments__orders (
 order_id TEXT PRIMARY KEY CHECK(length(order_id)=32 AND order_id NOT GLOB '*[^0-9a-f]*'),
 account_id INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 origin TEXT NOT NULL,
 service_id TEXT NOT NULL,
 revision INTEGER NOT NULL CHECK(revision>0),
 title TEXT NOT NULL CHECK(length(title)>0),
 currency TEXT NOT NULL CHECK(length(currency)=3 AND currency NOT GLOB '*[^A-Z]*'),
 amount_minor INTEGER NOT NULL CHECK(amount_minor>0),
 access_mode TEXT NOT NULL CHECK(access_mode IN ('once','timed','metered','unlimited')),
 duration_seconds INTEGER NOT NULL CHECK(duration_seconds>=0),
 units INTEGER NOT NULL CHECK(units>=0),
 request_key TEXT NOT NULL CHECK(length(request_key)=32 AND request_key NOT GLOB '*[^0-9a-f]*'),
 quote_sha256 TEXT NOT NULL CHECK(length(quote_sha256)=64 AND quote_sha256 NOT GLOB '*[^0-9a-f]*'),
 state TEXT NOT NULL DEFAULT 'unpaid' CHECK(state IN ('unpaid','cancelled')),
 created_at INTEGER NOT NULL CHECK(created_at>=0),
 cancelled_at INTEGER,
 UNIQUE(account_id,origin,request_key),
 FOREIGN KEY(service_id,origin) REFERENCES mod_payments__services(service_id,origin) ON DELETE RESTRICT,
 CHECK((access_mode='once' AND duration_seconds=0 AND units=1) OR
       (access_mode='timed' AND duration_seconds>0 AND units=0) OR
       (access_mode='metered' AND units>0) OR
       (access_mode='unlimited' AND duration_seconds=0 AND units=0)),
 CHECK((state='unpaid' AND cancelled_at IS NULL) OR
       (state='cancelled' AND cancelled_at IS NOT NULL AND cancelled_at>=created_at))
) STRICT, WITHOUT ROWID;
CREATE INDEX mod_payments__own_orders ON mod_payments__orders(account_id,origin,created_at DESC,order_id);
CREATE INDEX mod_payments__origin_orders ON mod_payments__orders(origin,created_at DESC,order_id);
CREATE TRIGGER mod_payments__order_terms_immutable BEFORE UPDATE OF order_id,origin,service_id,revision,title,currency,amount_minor,access_mode,duration_seconds,units,request_key,quote_sha256,created_at ON mod_payments__orders
BEGIN SELECT RAISE(ABORT,'Immutable order terms'); END;
CREATE TRIGGER mod_payments__order_actor_immutable BEFORE UPDATE OF account_id ON mod_payments__orders
WHEN NEW.account_id IS NOT OLD.account_id AND NEW.account_id IS NOT NULL
BEGIN SELECT RAISE(ABORT,'Immutable order actor'); END;
CREATE TRIGGER mod_payments__order_cancelled_immutable BEFORE UPDATE OF state,cancelled_at ON mod_payments__orders
WHEN OLD.state='cancelled' AND (NEW.state<>OLD.state OR NEW.cancelled_at IS NOT OLD.cancelled_at)
BEGIN SELECT RAISE(ABORT,'Cancelled order is terminal'); END;
