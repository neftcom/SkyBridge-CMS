-- Schema 43: durable local operations and committed event identities.
CREATE TABLE core_scheduled_operations (
 job_id TEXT PRIMARY KEY CHECK(length(job_id)=32 AND job_id NOT GLOB '*[^0-9a-f]*'),
 actor_id INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 request_key TEXT NOT NULL CHECK(length(request_key)=32 AND request_key NOT GLOB '*[^0-9a-f]*'),
 operation TEXT NOT NULL,
 input_json TEXT NOT NULL CHECK(json_valid(input_json) AND json_type(input_json)='object'),
 execute_at INTEGER NOT NULL CHECK(execute_at>0),
 available_at INTEGER NOT NULL CHECK(available_at>=execute_at),
 created_at INTEGER NOT NULL CHECK(created_at>=0),
 updated_at INTEGER NOT NULL CHECK(updated_at>=created_at),
 state TEXT NOT NULL DEFAULT 'queued' CHECK(state IN ('queued','leased','completed','denied','cancelled')),
 attempts INTEGER NOT NULL DEFAULT 0 CHECK(attempts>=0),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 lease_token TEXT CHECK(length(lease_token)=32 AND lease_token NOT GLOB '*[^0-9a-f]*'),
 lease_until INTEGER,
 failure TEXT CHECK(failure IN ('retry','denied','cancelled')),
 UNIQUE(actor_id,request_key),
 CHECK((state='leased' AND lease_token IS NOT NULL AND lease_until IS NOT NULL AND lease_until>0) OR (state<>'leased' AND lease_token IS NULL AND lease_until IS NULL)),
 CHECK((state='denied' AND failure IS 'denied') OR (state='cancelled' AND failure IS 'cancelled') OR (state='queued' AND (failure IS NULL OR failure='retry')) OR (state IN ('leased','completed') AND failure IS NULL))
) STRICT, WITHOUT ROWID;

CREATE INDEX core_scheduled_operations_due ON core_scheduled_operations(available_at,created_at,job_id) WHERE state='queued';
CREATE INDEX core_scheduled_operations_lease ON core_scheduled_operations(lease_until,job_id) WHERE state='leased';
CREATE INDEX core_scheduled_operations_actor ON core_scheduled_operations(actor_id,created_at,job_id);

CREATE TABLE core_operation_events (
 event_id INTEGER PRIMARY KEY AUTOINCREMENT,
 kind TEXT NOT NULL CHECK(length(kind)>0 AND kind NOT GLOB '*[^a-z0-9._-]*'),
 actor_id INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 subject TEXT NOT NULL CHECK(length(subject)>0),
 revision INTEGER NOT NULL CHECK(revision>0),
 occurred_at INTEGER NOT NULL CHECK(occurred_at>=0)
) STRICT;

CREATE INDEX core_operation_events_kind ON core_operation_events(kind,event_id);
