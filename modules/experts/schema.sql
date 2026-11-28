CREATE TABLE profile_collections (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 labels_json TEXT NOT NULL,
 revision INTEGER NOT NULL DEFAULT 1
) STRICT;
CREATE TABLE profile_fields (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 collection_id INTEGER NOT NULL REFERENCES profile_collections(id) ON DELETE CASCADE,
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
CREATE INDEX profile_fields_order ON profile_fields(collection_id,position,id);
CREATE TABLE profiles (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 collection_id INTEGER NOT NULL REFERENCES profile_collections(id) ON DELETE CASCADE,
 title TEXT NOT NULL,
 description TEXT NOT NULL DEFAULT '',
 public INTEGER NOT NULL DEFAULT 0 CHECK(public IN (0,1)),
 revision INTEGER NOT NULL DEFAULT 1,
 created_at INTEGER NOT NULL,
 updated_at INTEGER NOT NULL,
 UNIQUE(collection_id,id)
) STRICT;
CREATE INDEX profiles_public ON profiles(collection_id,public,id);
CREATE TABLE profile_values (
 collection_id INTEGER NOT NULL,
 profile_id INTEGER NOT NULL,
 field_id INTEGER NOT NULL,
 value TEXT NOT NULL,
 PRIMARY KEY(profile_id,field_id),
 FOREIGN KEY(collection_id,profile_id) REFERENCES profiles(collection_id,id) ON DELETE CASCADE,
 FOREIGN KEY(collection_id,field_id) REFERENCES profile_fields(collection_id,id) ON DELETE CASCADE
) STRICT;
CREATE INDEX profile_values_ref ON profile_values(field_id,value);
