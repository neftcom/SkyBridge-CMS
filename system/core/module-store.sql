CREATE TABLE core_records (
 space TEXT NOT NULL CHECK(space<>'history'),
 record_key TEXT NOT NULL,
 format TEXT NOT NULL CHECK(format IN ('json','text','rows','digest')),
 payload TEXT NOT NULL,
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 updated_at INTEGER NOT NULL,
 PRIMARY KEY(space,record_key)
) STRICT, WITHOUT ROWID;
CREATE TABLE core_record_rows (
 space TEXT NOT NULL,
 record_key TEXT NOT NULL,
 item_id TEXT NOT NULL,
 position INTEGER NOT NULL CHECK(position>=0),
 fields_json TEXT NOT NULL,
 PRIMARY KEY(space,record_key,item_id),
 UNIQUE(space,record_key,position),
 FOREIGN KEY(space,record_key) REFERENCES core_records(space,record_key) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;
