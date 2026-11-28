CREATE TABLE core_catalogs (
 scope_key TEXT PRIMARY KEY,
 title TEXT NOT NULL DEFAULT '',
 public INTEGER NOT NULL DEFAULT 1 CHECK(public IN (0,1)),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0)
) STRICT, WITHOUT ROWID;
CREATE TABLE core_catalog_members (
 scope_key TEXT NOT NULL REFERENCES core_catalogs(scope_key) ON DELETE CASCADE,
 space TEXT NOT NULL,
 record_key TEXT NOT NULL CHECK(record_key='list.dat'),
 item_id TEXT NOT NULL,
 PRIMARY KEY(scope_key,item_id),
 FOREIGN KEY(space,record_key,item_id) REFERENCES core_record_rows(space,record_key,item_id) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;
CREATE INDEX core_catalog_by_item ON core_catalog_members(item_id,scope_key);
