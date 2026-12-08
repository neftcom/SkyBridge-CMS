CREATE TABLE mod_astro_calculations__charts (
 id TEXT PRIMARY KEY CHECK(length(id)=32 AND id NOT GLOB '*[^0-9a-f]*'),
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 label TEXT NOT NULL CHECK(length(label)<=256),
 chart_sha256 TEXT NOT NULL CHECK(length(chart_sha256)=64 AND chart_sha256 NOT GLOB '*[^0-9a-f]*'),
 snapshot_json TEXT NOT NULL CHECK(json_valid(snapshot_json)),
 facts_version INTEGER NOT NULL CHECK(facts_version=1),
 created_at INTEGER NOT NULL CHECK(created_at>=0),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 UNIQUE(account_id,chart_sha256)
) STRICT, WITHOUT ROWID;
CREATE INDEX mod_astro_calculations__mine ON mod_astro_calculations__charts(account_id,created_at DESC,id);
