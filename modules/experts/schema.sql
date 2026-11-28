CREATE TABLE mod_experts__collections (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 labels_json TEXT NOT NULL,
 revision INTEGER NOT NULL DEFAULT 1
) STRICT;
CREATE TABLE mod_experts__fields (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 collection_id INTEGER NOT NULL REFERENCES mod_experts__collections(id) ON DELETE CASCADE,
 field_key TEXT NOT NULL COLLATE NOCASE,
 labels_json TEXT NOT NULL,
 field_type TEXT NOT NULL CHECK(field_type IN ('text','textarea','number','date','boolean','email','url','file','image','select')),
 options_json TEXT NOT NULL DEFAULT '[]',
 required INTEGER NOT NULL DEFAULT 0 CHECK(required IN (0,1)),
 public INTEGER NOT NULL DEFAULT 0 CHECK(public IN (0,1)),
 archived INTEGER NOT NULL DEFAULT 0 CHECK(archived IN (0,1)),
 position INTEGER NOT NULL DEFAULT 0 CHECK(position>=0),
 revision INTEGER NOT NULL DEFAULT 1,
 UNIQUE(collection_id,field_key),
 UNIQUE(collection_id,id)
) STRICT;
CREATE INDEX mod_experts__profile_fields_order ON mod_experts__fields(collection_id,position,id);
CREATE TABLE mod_experts__profiles (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 collection_id INTEGER NOT NULL REFERENCES mod_experts__collections(id) ON DELETE CASCADE,
 title TEXT NOT NULL,
 description TEXT NOT NULL DEFAULT '',
 public INTEGER NOT NULL DEFAULT 0 CHECK(public IN (0,1)),
 revision INTEGER NOT NULL DEFAULT 1,
 created_at INTEGER NOT NULL,
 updated_at INTEGER NOT NULL,
 UNIQUE(collection_id,id)
) STRICT;
CREATE INDEX mod_experts__profiles_public ON mod_experts__profiles(collection_id,public,id);
CREATE TABLE mod_experts__values (
 collection_id INTEGER NOT NULL,
 profile_id INTEGER NOT NULL,
 field_id INTEGER NOT NULL,
 value TEXT NOT NULL,
 PRIMARY KEY(profile_id,field_id),
 FOREIGN KEY(collection_id,profile_id) REFERENCES mod_experts__profiles(collection_id,id) ON DELETE CASCADE,
 FOREIGN KEY(collection_id,field_id) REFERENCES mod_experts__fields(collection_id,id) ON DELETE CASCADE
) STRICT;
CREATE INDEX mod_experts__profile_values_ref ON mod_experts__values(field_id,value);
