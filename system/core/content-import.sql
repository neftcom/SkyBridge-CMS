CREATE TABLE core_content_import_receipts (
 source_key TEXT NOT NULL CHECK(length(source_key) BETWEEN 1 AND 63 AND substr(source_key,1,1) GLOB '[a-z]' AND source_key NOT GLOB '*[^a-z0-9_-]*'),
 source_identity TEXT NOT NULL CHECK(length(source_identity)=64 AND source_identity NOT GLOB '*[^a-f0-9]*'),
 evidence_sha256 TEXT NOT NULL CHECK(length(evidence_sha256)=64 AND evidence_sha256 NOT GLOB '*[^a-f0-9]*'),
 source_url TEXT NOT NULL DEFAULT '',
 entry_id TEXT UNIQUE REFERENCES core_content_entries(entry_id) ON DELETE SET NULL,
 created_at INTEGER NOT NULL CHECK(created_at>=0),
 PRIMARY KEY(source_key,source_identity)
) STRICT, WITHOUT ROWID;

CREATE TABLE core_content_import_aliases (
 source_key TEXT NOT NULL,
 alias_hash TEXT NOT NULL CHECK(length(alias_hash)=64 AND alias_hash NOT GLOB '*[^a-f0-9]*'),
 source_identity TEXT NOT NULL,
 PRIMARY KEY(source_key,alias_hash),
 FOREIGN KEY(source_key,source_identity) REFERENCES core_content_import_receipts(source_key,source_identity) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;

CREATE INDEX core_content_import_alias_owner ON core_content_import_aliases(source_key,source_identity);

CREATE TRIGGER core_content_reply_no_import BEFORE INSERT ON core_content_import_receipts
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply is not an imported root object'); END;

CREATE TRIGGER core_content_reply_no_import_update BEFORE UPDATE OF entry_id ON core_content_import_receipts
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply is not an imported root object'); END;
