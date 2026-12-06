CREATE TABLE core_accounts (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 login TEXT NOT NULL COLLATE NOCASE UNIQUE,
 email TEXT NOT NULL COLLATE NOCASE UNIQUE,
 password_hash TEXT NOT NULL,
 email_checked INTEGER NOT NULL DEFAULT 0 CHECK(email_checked IN (0,1)),
 banned_until INTEGER NOT NULL DEFAULT 0 CHECK(banned_until>=0),
 profile_json TEXT NOT NULL DEFAULT '{}',
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 created_at INTEGER NOT NULL
) STRICT;

-- One ephemeral confirmation store, excluded from persistent backup copies.
CREATE TABLE core_account_challenges (
 email TEXT NOT NULL COLLATE NOCASE,
 purpose TEXT NOT NULL CHECK(purpose IN ('register','reset','email-change')),
 origin TEXT NOT NULL,
 token_hash TEXT PRIMARY KEY CHECK(length(token_hash)=64 AND token_hash NOT GLOB '*[^0-9a-f]*'),
 account_id INTEGER REFERENCES core_accounts(id) ON DELETE CASCADE,
 account_revision INTEGER,
 owner_context INTEGER CHECK(owner_context IN (0,1)),
 credential_hash TEXT CHECK(length(credential_hash)=64 AND credential_hash NOT GLOB '*[^0-9a-f]*'),
 issued_at INTEGER NOT NULL CHECK(issued_at>=0),
 expires_at INTEGER NOT NULL CHECK(expires_at>issued_at),
 CHECK((purpose='register' AND account_id IS NULL AND account_revision IS NULL AND owner_context IS NULL AND credential_hash IS NULL) OR
       (purpose IN ('reset','email-change') AND account_id IS NOT NULL AND account_revision IS NOT NULL AND account_revision>0 AND owner_context IS NOT NULL AND credential_hash IS NOT NULL AND (purpose='email-change' OR owner_context=0)))
) STRICT, WITHOUT ROWID;
CREATE UNIQUE INDEX core_account_challenge_public_scope ON core_account_challenges(email,purpose) WHERE purpose IN ('register','reset');
CREATE UNIQUE INDEX core_account_challenge_email_scope ON core_account_challenges(account_id) WHERE purpose='email-change';
CREATE INDEX core_account_challenge_account ON core_account_challenges(account_id);
CREATE INDEX core_account_challenge_email ON core_account_challenges(email);
CREATE INDEX core_account_challenge_origin ON core_account_challenges(origin);

CREATE TABLE core_user_sessions (
 token_hash TEXT PRIMARY KEY,
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 origin TEXT NOT NULL,
 expires_at INTEGER NOT NULL
) STRICT;


-- Ephemeral native authorization credentials. No browser session token is
-- accepted here. Requests, grants and spent refresh hashes are never backed up.
CREATE TABLE core_native_device_requests (
 device_hash TEXT PRIMARY KEY CHECK(length(device_hash)=64 AND device_hash NOT GLOB '*[^0-9a-f]*'),
 user_hash TEXT NOT NULL UNIQUE CHECK(length(user_hash)=64 AND user_hash NOT GLOB '*[^0-9a-f]*'),
 client_id TEXT NOT NULL,
 origin TEXT NOT NULL,
 scope TEXT NOT NULL,
 issued_at INTEGER NOT NULL CHECK(issued_at>=0),
 expires_at INTEGER NOT NULL CHECK(expires_at>issued_at),
 next_poll_at INTEGER NOT NULL CHECK(next_poll_at>=issued_at),
 poll_interval INTEGER NOT NULL CHECK(poll_interval>=5 AND poll_interval<=600),
 state TEXT NOT NULL CHECK(state IN ('pending','approved','denied')),
 account_id INTEGER REFERENCES core_accounts(id) ON DELETE CASCADE,
 credential_stamp TEXT CHECK(length(credential_stamp)=64 AND credential_stamp NOT GLOB '*[^0-9a-f]*'),
 CHECK((state='approved' AND account_id IS NOT NULL AND credential_stamp IS NOT NULL) OR
       (state IN ('pending','denied') AND account_id IS NULL AND credential_stamp IS NULL))
) STRICT, WITHOUT ROWID;
CREATE INDEX core_native_device_expiry ON core_native_device_requests(expires_at);
CREATE INDEX core_native_device_account ON core_native_device_requests(account_id);
CREATE TABLE core_native_grants (
 grant_id TEXT PRIMARY KEY CHECK(length(grant_id)=32 AND grant_id NOT GLOB '*[^0-9a-f]*'),
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 credential_stamp TEXT NOT NULL CHECK(length(credential_stamp)=64 AND credential_stamp NOT GLOB '*[^0-9a-f]*'),
 client_id TEXT NOT NULL,
 origin TEXT NOT NULL,
 scope TEXT NOT NULL,
 access_hash TEXT NOT NULL UNIQUE CHECK(length(access_hash)=64 AND access_hash NOT GLOB '*[^0-9a-f]*'),
 refresh_hash TEXT NOT NULL UNIQUE CHECK(length(refresh_hash)=64 AND refresh_hash NOT GLOB '*[^0-9a-f]*'),
 issued_at INTEGER NOT NULL CHECK(issued_at>=0),
 access_expires_at INTEGER NOT NULL CHECK(access_expires_at>issued_at),
 refresh_expires_at INTEGER NOT NULL CHECK(refresh_expires_at>=access_expires_at)
) STRICT, WITHOUT ROWID;
CREATE INDEX core_native_grant_account ON core_native_grants(account_id,origin);
CREATE INDEX core_native_grant_expiry ON core_native_grants(refresh_expires_at);
CREATE TABLE core_native_refresh_spent (
 token_hash TEXT PRIMARY KEY CHECK(length(token_hash)=64 AND token_hash NOT GLOB '*[^0-9a-f]*'),
 grant_id TEXT NOT NULL REFERENCES core_native_grants(grant_id) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;
CREATE INDEX core_native_spent_grant ON core_native_refresh_spent(grant_id);

CREATE TABLE core_pages (
 uid TEXT PRIMARY KEY CHECK(length(uid)=32 AND uid NOT GLOB '*[^0-9a-f]*'),
 slug TEXT NOT NULL UNIQUE,
 name TEXT NOT NULL,
 title TEXT NOT NULL,
 keywords TEXT NOT NULL DEFAULT '',
 description TEXT NOT NULL DEFAULT '',
 access INTEGER NOT NULL CHECK(access IN (0,1,2)),
 published INTEGER NOT NULL CHECK(published IN (0,1)),
 module TEXT NOT NULL DEFAULT 'no/module',
 layout TEXT NOT NULL DEFAULT 'def/template',
 sitemap INTEGER NOT NULL CHECK(sitemap IN (0,1)),
 position INTEGER NOT NULL CHECK(position>=0),
 modified INTEGER NOT NULL CHECK(modified>=0),
 -- Ordinary pages own a document; bound pages resolve the material's document.
 document_subject TEXT UNIQUE REFERENCES core_content_documents(subject) DEFERRABLE INITIALLY DEFERRED,
 binding_uid TEXT GENERATED ALWAYS AS (CASE WHEN document_subject IS NULL THEN uid END) VIRTUAL
  REFERENCES core_content_pages(page_uid) DEFERRABLE INITIALLY DEFERRED,
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 CHECK((document_subject IS NOT NULL AND document_subject=uid) OR
       (document_subject IS NULL AND name='' AND title='' AND description='' AND module='no/module'))
) STRICT;

CREATE TABLE core_navigation_groups (
 group_id TEXT PRIMARY KEY,
 kind TEXT NOT NULL CHECK(kind IN ('links','html','module')),
 side TEXT NOT NULL CHECK(side IN ('top','left','right')),
 title TEXT NOT NULL DEFAULT '',
 position INTEGER NOT NULL CHECK(position>=0),
 content TEXT NOT NULL DEFAULT '',
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0)
) STRICT;

CREATE TABLE core_navigation_links (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 group_id TEXT NOT NULL REFERENCES core_navigation_groups(group_id) ON DELETE CASCADE,
 page_uid TEXT REFERENCES core_pages(uid) ON DELETE CASCADE,
 url TEXT,
 label TEXT NOT NULL,
 position INTEGER NOT NULL CHECK(position>=0),
 CHECK((page_uid IS NULL)<>(url IS NULL)),
 UNIQUE(group_id,position)
) STRICT;

CREATE TABLE core_page_blocks (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 page_uid TEXT NOT NULL REFERENCES core_pages(uid) ON DELETE CASCADE,
 module_id TEXT NOT NULL,
 scope_key TEXT NOT NULL DEFAULT '',
 position INTEGER NOT NULL CHECK(position>=0),
 config_json TEXT NOT NULL DEFAULT '{}',
 enabled INTEGER NOT NULL DEFAULT 1 CHECK(enabled IN (0,1)),
 revision INTEGER NOT NULL DEFAULT 1,
 UNIQUE(page_uid,position)
) STRICT;

CREATE TABLE core_module_schema (
 module_id TEXT PRIMARY KEY,
 table_prefix TEXT NOT NULL UNIQUE,
 storage TEXT NOT NULL CHECK(storage IN ('records','sql','none','core')),
 version INTEGER NOT NULL CHECK(version>0),
 updated_at INTEGER NOT NULL
) STRICT;

CREATE TABLE core_module_migrations (
 module_id TEXT NOT NULL REFERENCES core_module_schema(module_id) ON DELETE CASCADE,
 version INTEGER NOT NULL CHECK(version>0),
 sha256 TEXT NOT NULL CHECK(length(sha256)=64),
 applied_at INTEGER NOT NULL,
 PRIMARY KEY(module_id,version)
) STRICT, WITHOUT ROWID;

CREATE TABLE core_module_objects (
 name TEXT PRIMARY KEY COLLATE NOCASE,
 module_id TEXT NOT NULL REFERENCES core_module_schema(module_id) ON DELETE CASCADE,
 object_type TEXT NOT NULL CHECK(object_type IN ('table','index')),
 sha256 TEXT NOT NULL CHECK(length(sha256)=64)
) STRICT;

CREATE TABLE core_rate_events (
 scope TEXT NOT NULL,
 actor TEXT NOT NULL,
 bucket INTEGER NOT NULL,
 count INTEGER NOT NULL CHECK(count>0),
 PRIMARY KEY(scope,actor,bucket)
) STRICT;

CREATE TABLE core_media_claims (
 path TEXT PRIMARY KEY
) STRICT;

CREATE TABLE core_media_references (
 module_id TEXT NOT NULL,
 scope_key TEXT NOT NULL,
 record_key TEXT NOT NULL,
 field_key TEXT NOT NULL,
 path TEXT NOT NULL REFERENCES core_media_claims(path),
 public INTEGER NOT NULL CHECK(public IN (0,1)),
 PRIMARY KEY(module_id,scope_key,record_key,field_key)
) STRICT;

CREATE TABLE core_schema_migrations (
 version INTEGER PRIMARY KEY CHECK(version>=27),
 sha256 TEXT NOT NULL CHECK(length(sha256)=64 AND sha256 NOT GLOB '*[^0-9a-f]*'),
 applied_at INTEGER NOT NULL CHECK(applied_at>0),
 checkpoint_id TEXT
) STRICT, WITHOUT ROWID;

CREATE TABLE core_database_updates (
 checkpoint_id TEXT PRIMARY KEY,
 plan_id TEXT NOT NULL CHECK(length(plan_id)=64 AND plan_id NOT GLOB '*[^0-9a-f]*'),
 source_schema INTEGER NOT NULL CHECK(source_schema>=26),
 target_schema INTEGER NOT NULL CHECK(target_schema>=source_schema),
 completed_at INTEGER NOT NULL CHECK(completed_at>0)
) STRICT, WITHOUT ROWID;

CREATE TABLE "core_site_hosts" (
 origin TEXT PRIMARY KEY,
 locale TEXT NOT NULL CHECK(instr(locale,char(0))=0 AND locale NOT GLOB '*[^a-z0-9-]*' AND (locale GLOB '[a-z][a-z]' OR locale GLOB '[a-z][a-z][a-z]' OR locale GLOB '[a-z][a-z]-*' OR locale GLOB '[a-z][a-z][a-z]-*') AND substr(locale,-1)<>'-' AND locale NOT GLOB '*--*' AND locale NOT GLOB '*-?-*' AND locale NOT GLOB '*-?' AND locale NOT GLOB '*-[a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9]*'),
 home_uid TEXT REFERENCES core_pages(uid) ON DELETE RESTRICT,
 revision INTEGER NOT NULL DEFAULT 1
) STRICT;

CREATE INDEX core_account_challenges_expiry ON core_account_challenges(expires_at);

CREATE INDEX core_user_sessions_expiry ON core_user_sessions(expires_at);

CREATE INDEX core_user_sessions_account ON core_user_sessions(account_id);

CREATE INDEX core_pages_order ON core_pages(position,uid);

CREATE INDEX core_navigation_links_page ON core_navigation_links(page_uid);

CREATE INDEX core_page_blocks_module ON core_page_blocks(module_id);

CREATE INDEX core_module_objects_owner ON core_module_objects(module_id);

CREATE INDEX core_rate_events_expiry ON core_rate_events(scope,bucket);

CREATE INDEX core_media_references_path ON core_media_references(path);

CREATE INDEX core_page_blocks_scope ON core_page_blocks(module_id,scope_key,enabled);

CREATE TRIGGER core_site_section_page_slug_insert BEFORE INSERT ON core_pages
WHEN EXISTS(SELECT 1 FROM core_site_sections WHERE host_origin IS NULL AND route_path='/'||NEW.slug COLLATE NOCASE)
BEGIN SELECT RAISE(ABORT,'Public address already assigned to a section'); END;

CREATE TRIGGER core_site_section_page_slug_update BEFORE UPDATE OF slug ON core_pages
WHEN OLD.slug<>NEW.slug AND EXISTS(SELECT 1 FROM core_site_sections WHERE host_origin IS NULL AND page_uid<>NEW.uid AND route_path='/'||NEW.slug COLLATE NOCASE)
BEGIN SELECT RAISE(ABORT,'Public address already assigned to a section'); END;

-- Durable scheduler and committed operation events.
CREATE TABLE core_operation_events (
 event_id INTEGER PRIMARY KEY AUTOINCREMENT,
 kind TEXT NOT NULL CHECK(length(kind)>0 AND kind NOT GLOB '*[^a-z0-9._-]*'),
 actor_id INTEGER CHECK(actor_id IS NULL OR actor_id>0),
 subject TEXT NOT NULL CHECK(length(subject)>0),
 revision INTEGER NOT NULL CHECK(revision>0),
 occurred_at INTEGER NOT NULL CHECK(occurred_at>=0),
 detail_json TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(detail_json) AND json_type(detail_json)='object'),
 domain TEXT GENERATED ALWAYS AS (CASE WHEN kind GLOB 'project.*' THEN 'project' WHEN kind GLOB 'file.*' THEN 'file' ELSE 'core' END) VIRTUAL,
 CHECK(domain='core' OR (actor_id IS NOT NULL AND length(subject)=32 AND subject NOT GLOB '*[^0-9a-f]*')),
 CHECK(domain<>'core' OR detail_json='{}')
) STRICT;
CREATE UNIQUE INDEX core_operation_events_resource_revision ON core_operation_events(domain,subject,revision) WHERE domain IN ('project','file');
-- Do not allow INSERT OR REPLACE to erase a receipt. A historical actor
-- survives account deletion; every newly attributed event names a live row.
CREATE TRIGGER core_operation_event_append_guard BEFORE INSERT ON core_operation_events
WHEN (NEW.actor_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core_accounts WHERE id=NEW.actor_id))
 OR EXISTS(SELECT 1 FROM core_operation_events WHERE event_id=NEW.event_id)
 OR (NEW.domain IN ('project','file') AND EXISTS(SELECT 1 FROM core_operation_events WHERE domain=NEW.domain AND subject=NEW.subject AND revision=NEW.revision))
BEGIN SELECT RAISE(ABORT,'Invalid or duplicate operation event'); END;
CREATE TRIGGER core_operation_event_immutable_update BEFORE UPDATE ON core_operation_events
BEGIN SELECT RAISE(ABORT,'Operation event is immutable'); END;
CREATE TRIGGER core_operation_event_immutable_delete BEFORE DELETE ON core_operation_events
BEGIN SELECT RAISE(ABORT,'Operation event is immutable'); END;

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
 paused INTEGER NOT NULL DEFAULT 0 CHECK(paused IN (0,1) AND (paused=0 OR state='queued')),
 repeat_seconds INTEGER NOT NULL DEFAULT 0 CHECK(repeat_seconds>=0),
 occurrence_at INTEGER CHECK((repeat_seconds=0 AND occurrence_at IS NULL) OR (repeat_seconds>0 AND occurrence_at IS NOT NULL AND occurrence_at>=execute_at AND available_at>=occurrence_at)),
 last_result_json TEXT CHECK(last_result_json IS NULL OR (json_valid(last_result_json) AND json_type(last_result_json)='object')),
 UNIQUE(actor_id,request_key),
 CHECK((state='leased' AND lease_token IS NOT NULL AND lease_until IS NOT NULL AND lease_until>0) OR (state<>'leased' AND lease_token IS NULL AND lease_until IS NULL)),
 CHECK((state='denied' AND failure IS 'denied') OR (state='cancelled' AND failure IS 'cancelled') OR (state='queued' AND (failure IS NULL OR failure='retry')) OR (state IN ('leased','completed') AND failure IS NULL))
) STRICT, WITHOUT ROWID;

CREATE INDEX core_operation_events_kind ON core_operation_events(kind,event_id);

CREATE INDEX core_operation_events_subject ON core_operation_events(subject,revision,kind);

CREATE INDEX core_scheduled_operations_actor ON core_scheduled_operations(actor_id,created_at,job_id);

CREATE INDEX core_scheduled_operations_due ON core_scheduled_operations(available_at,created_at,job_id) WHERE state='queued' AND paused=0;

CREATE INDEX core_scheduled_operations_lease ON core_scheduled_operations(lease_until,job_id) WHERE state='leased';


-- Pure calculation batch payload and checkpoints. The common scheduler owns
-- run identity, account, lifecycle, lease and receipt. No second queue.
CREATE TABLE core_calculation_items (
 job_id TEXT NOT NULL REFERENCES core_scheduled_operations(job_id) ON DELETE CASCADE,
 position INTEGER NOT NULL CHECK(position>=0),
 input_json TEXT NOT NULL CHECK(json_valid(input_json) AND json_type(input_json) IN ('object','array')),
 result_json TEXT CHECK(result_json IS NULL OR (json_valid(result_json) AND json_type(result_json)='object')),
 result_sha256 TEXT CHECK(result_sha256 IS NULL OR (length(result_sha256)=64 AND result_sha256 NOT GLOB '*[^0-9a-f]*')),
 checkpoint_json TEXT CHECK(checkpoint_json IS NULL OR (json_valid(checkpoint_json) AND json_type(checkpoint_json)='object')),
 checkpoint_sha256 TEXT CHECK(checkpoint_sha256 IS NULL OR (length(checkpoint_sha256)=64 AND checkpoint_sha256 NOT GLOB '*[^0-9a-f]*')),
 steps INTEGER NOT NULL DEFAULT 0 CHECK(steps>=0),
 payload_bytes INTEGER GENERATED ALWAYS AS (length(CAST(input_json AS BLOB))+
     coalesce(length(CAST(result_json AS BLOB)),0)+coalesce(length(CAST(checkpoint_json AS BLOB)),0)) VIRTUAL,
 PRIMARY KEY(job_id,position),
 CHECK((checkpoint_json IS NULL AND checkpoint_sha256 IS NULL) OR (checkpoint_json IS NOT NULL AND checkpoint_sha256 IS NOT NULL AND steps>0 AND result_json IS NULL)),
 CHECK((result_json IS NULL AND result_sha256 IS NULL) OR (result_json IS NOT NULL AND result_sha256 IS NOT NULL))
) STRICT, WITHOUT ROWID;
CREATE INDEX core_calculation_pending ON core_calculation_items(job_id,position) WHERE result_json IS NULL;
CREATE INDEX core_calculation_payload ON core_calculation_items(job_id,payload_bytes);
CREATE INDEX core_calculation_active ON core_scheduled_operations(actor_id,job_id)
 WHERE operation='calculation.batch' AND state IN ('queued','leased');
-- Account deletion already detaches scheduler audit identities; erase only
-- this account's private calculation inputs/results when that happens.
CREATE TRIGGER core_calculation_account_removed AFTER UPDATE OF actor_id ON core_scheduled_operations
 WHEN OLD.actor_id IS NOT NULL AND NEW.actor_id IS NULL AND OLD.operation='calculation.batch'
 BEGIN
 DELETE FROM core_calculation_items WHERE job_id=OLD.job_id;
 UPDATE core_scheduled_operations SET input_json='{}',last_result_json=NULL,state='cancelled',paused=0,
     failure='cancelled',lease_token=NULL,lease_until=NULL,revision=revision+1 WHERE job_id=OLD.job_id;
 END;
