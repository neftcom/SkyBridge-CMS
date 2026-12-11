CREATE TABLE mod_astro_jyotish__inputs (
 account_id INTEGER PRIMARY KEY REFERENCES core_accounts(id) ON DELETE CASCADE,
 data_json TEXT NOT NULL CHECK(json_valid(data_json)),
 revision INTEGER NOT NULL CHECK(revision>0)
) STRICT;
CREATE TABLE mod_astro_jyotish__history (
 id TEXT PRIMARY KEY CHECK(length(id)=32),
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 digest TEXT NOT NULL CHECK(length(digest)=64),
 created_at INTEGER NOT NULL,
 moment TEXT NOT NULL,
 snapshot_json TEXT NOT NULL CHECK(json_valid(snapshot_json)),
 UNIQUE(account_id,digest)
) STRICT, WITHOUT ROWID;
CREATE INDEX mod_astro_jyotish__mine ON mod_astro_jyotish__history(account_id,created_at DESC,id);
