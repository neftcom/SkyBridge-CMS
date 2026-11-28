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
-- Email challenges are transient credentials; never include them in a backup.
CREATE TABLE core_account_challenges (
 email TEXT NOT NULL COLLATE NOCASE,
 purpose TEXT NOT NULL CHECK(purpose IN ('register','reset')),
 origin TEXT NOT NULL,
 token_hash TEXT NOT NULL UNIQUE CHECK(length(token_hash)=64 AND token_hash NOT GLOB '*[^0-9a-f]*'),
 account_id INTEGER REFERENCES core_accounts(id) ON DELETE CASCADE,
 account_revision INTEGER,
 issued_at INTEGER NOT NULL,
 expires_at INTEGER NOT NULL CHECK(expires_at>issued_at),
 CHECK((purpose='register' AND account_id IS NULL AND account_revision IS NULL) OR
       (purpose='reset' AND account_id IS NOT NULL AND account_revision IS NOT NULL AND account_revision>0)),
 PRIMARY KEY(email,purpose)
) STRICT, WITHOUT ROWID;
CREATE INDEX core_account_challenges_expiry ON core_account_challenges(expires_at);
CREATE TABLE core_user_sessions (
 token_hash TEXT PRIMARY KEY,
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 origin TEXT NOT NULL,
 expires_at INTEGER NOT NULL
) STRICT;
CREATE INDEX core_user_sessions_expiry ON core_user_sessions(expires_at);
CREATE INDEX core_user_sessions_account ON core_user_sessions(account_id);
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
 body_json TEXT NOT NULL CHECK(json_valid(body_json)),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0)
) STRICT;
CREATE INDEX core_pages_order ON core_pages(position,uid);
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
CREATE INDEX core_navigation_links_page ON core_navigation_links(page_uid);
CREATE TABLE core_site_hosts (
 origin TEXT PRIMARY KEY,
 locale TEXT NOT NULL CHECK(locale IN ('ru','en','de','fr','it','be')),
 home_uid TEXT NOT NULL REFERENCES core_pages(uid) ON DELETE RESTRICT,
 revision INTEGER NOT NULL DEFAULT 1
) STRICT;
CREATE TABLE core_page_translations (
 page_uid TEXT NOT NULL REFERENCES core_pages(uid) ON DELETE CASCADE,
 locale TEXT NOT NULL CHECK(locale IN ('ru','en','de','fr','it','be')),
 title TEXT NOT NULL,
 description TEXT NOT NULL DEFAULT '',
 body TEXT NOT NULL DEFAULT '',
 revision INTEGER NOT NULL DEFAULT 1,
 PRIMARY KEY(page_uid,locale)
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
CREATE INDEX core_page_blocks_module ON core_page_blocks(module_id);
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
CREATE INDEX core_module_objects_owner ON core_module_objects(module_id);
CREATE TABLE core_rate_events (
 scope TEXT NOT NULL,
 actor TEXT NOT NULL,
 bucket INTEGER NOT NULL,
 count INTEGER NOT NULL CHECK(count>0),
 PRIMARY KEY(scope,actor,bucket)
) STRICT;
CREATE INDEX core_rate_events_expiry ON core_rate_events(scope,bucket);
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
CREATE INDEX core_media_references_path ON core_media_references(path);
CREATE INDEX core_page_blocks_scope ON core_page_blocks(module_id,scope_key,enabled);
