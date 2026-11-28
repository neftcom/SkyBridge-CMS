CREATE TABLE accounts (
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
CREATE TABLE user_sessions (
 token_hash TEXT PRIMARY KEY,
 account_id INTEGER NOT NULL REFERENCES accounts(id) ON DELETE CASCADE,
 origin TEXT NOT NULL,
 expires_at INTEGER NOT NULL
) STRICT;
CREATE INDEX user_sessions_expiry ON user_sessions(expires_at);
CREATE INDEX user_sessions_account ON user_sessions(account_id);
CREATE TABLE site_hosts (
 origin TEXT PRIMARY KEY,
 locale TEXT NOT NULL CHECK(locale IN ('ru','en','de','fr','it','be')),
 home_uid TEXT NOT NULL DEFAULT '',
 revision INTEGER NOT NULL DEFAULT 1
) STRICT;
CREATE TABLE page_translations (
 page_uid TEXT NOT NULL,
 locale TEXT NOT NULL CHECK(locale IN ('ru','en','de','fr','it','be')),
 title TEXT NOT NULL,
 description TEXT NOT NULL DEFAULT '',
 body TEXT NOT NULL DEFAULT '',
 revision INTEGER NOT NULL DEFAULT 1,
 PRIMARY KEY(page_uid,locale)
) STRICT;
CREATE TABLE page_blocks (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 page_uid TEXT NOT NULL,
 module_id TEXT NOT NULL,
 scope_key TEXT NOT NULL DEFAULT '',
 position INTEGER NOT NULL CHECK(position>=0),
 config_json TEXT NOT NULL DEFAULT '{}',
 enabled INTEGER NOT NULL DEFAULT 1 CHECK(enabled IN (0,1)),
 revision INTEGER NOT NULL DEFAULT 1,
 UNIQUE(page_uid,position)
) STRICT;
CREATE INDEX page_blocks_module ON page_blocks(module_id);
CREATE TABLE module_schema (
 module_id TEXT PRIMARY KEY,
 version INTEGER NOT NULL CHECK(version>0)
) STRICT;
CREATE TABLE rate_events (
 scope TEXT NOT NULL,
 actor TEXT NOT NULL,
 bucket INTEGER NOT NULL,
 count INTEGER NOT NULL CHECK(count>0),
 PRIMARY KEY(scope,actor,bucket)
) STRICT;
CREATE INDEX rate_events_expiry ON rate_events(scope,bucket);
CREATE TABLE media_claims (
 path TEXT PRIMARY KEY
) STRICT;
CREATE TABLE media_references (
 module_id TEXT NOT NULL,
 scope_key TEXT NOT NULL,
 record_key TEXT NOT NULL,
 field_key TEXT NOT NULL,
 path TEXT NOT NULL REFERENCES media_claims(path),
 public INTEGER NOT NULL CHECK(public IN (0,1)),
 PRIMARY KEY(module_id,record_key,field_key)
) STRICT;
CREATE INDEX media_references_path ON media_references(path);
CREATE INDEX page_blocks_scope ON page_blocks(module_id,scope_key,enabled);
