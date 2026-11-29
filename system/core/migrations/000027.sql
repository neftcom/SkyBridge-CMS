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
