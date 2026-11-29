CREATE TABLE core_schema_migrations (
 version INTEGER PRIMARY KEY CHECK(version>=27),
 sha256 TEXT NOT NULL CHECK(length(sha256)=64 AND sha256 NOT GLOB '*[^0-9a-f]*'),
 applied_at INTEGER NOT NULL CHECK(applied_at>0),
 checkpoint_id TEXT
) STRICT, WITHOUT ROWID;
