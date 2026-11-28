-- The core owns records. A type is a definition, not an installed module.
CREATE TABLE core_content_types (
 type_key TEXT PRIMARY KEY,
 title TEXT NOT NULL,
 title_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(title_i18n) AND json_type(title_i18n)='object'),
 enabled INTEGER NOT NULL DEFAULT 1 CHECK(enabled IN (0,1)),
 comments INTEGER NOT NULL DEFAULT 0 CHECK(comments IN (0,1)),
 moderated INTEGER NOT NULL DEFAULT 1 CHECK(moderated IN (0,1)),
 allow_create INTEGER NOT NULL DEFAULT 0 CHECK(allow_create IN (0,1)),
 submit_moderated INTEGER NOT NULL DEFAULT 1 CHECK(submit_moderated IN (0,1)),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0)
) STRICT, WITHOUT ROWID;
CREATE TABLE core_content_fields (
 type_key TEXT NOT NULL REFERENCES core_content_types(type_key) ON DELETE RESTRICT,
 field_key TEXT NOT NULL,
 title TEXT NOT NULL,
 field_type TEXT NOT NULL CHECK(field_type IN ('text','textarea','number','date','boolean','url','email','file','image')),
 required INTEGER NOT NULL DEFAULT 0 CHECK(required IN (0,1)),
 public INTEGER NOT NULL DEFAULT 0 CHECK(public IN (0,1)),
 searchable INTEGER NOT NULL DEFAULT 0 CHECK(searchable IN (0,1) AND searchable<=public AND (searchable=0 OR field_type NOT IN ('file','image'))),
 author_input INTEGER NOT NULL DEFAULT 0 CHECK(author_input IN (0,1) AND author_input<=public AND (author_input=0 OR field_type NOT IN ('file','image'))),
 archived INTEGER NOT NULL DEFAULT 0 CHECK(archived IN (0,1)),
 position INTEGER NOT NULL DEFAULT 0 CHECK(position>=0),
 PRIMARY KEY(type_key,field_key)
) STRICT, WITHOUT ROWID;
CREATE TABLE core_content_entries (
 entry_id TEXT PRIMARY KEY CHECK(length(entry_id)=34 AND substr(entry_id,1,2)='c-' AND substr(entry_id,3) NOT GLOB '*[^0-9a-f]*'),
 type_key TEXT NOT NULL REFERENCES core_content_types(type_key) ON DELETE RESTRICT,
 title TEXT NOT NULL,
 body TEXT NOT NULL,
 summary TEXT NOT NULL DEFAULT '',
 locale TEXT NOT NULL CHECK(locale IN ('ru','en','de','fr','it','be')),
 author_id INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 state TEXT NOT NULL CHECK(state IN ('draft','pending','published','archived')),
 publish_at INTEGER NOT NULL CHECK(publish_at>=0),
 discussion_closed INTEGER NOT NULL DEFAULT 0 CHECK(discussion_closed IN (0,1)),
 created_at INTEGER NOT NULL,
 updated_at INTEGER NOT NULL,
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 UNIQUE(type_key,entry_id)
) STRICT;
CREATE INDEX core_content_entries_public ON core_content_entries(type_key,state,publish_at DESC,entry_id);
CREATE TABLE core_content_values (
 type_key TEXT NOT NULL,
 entry_id TEXT NOT NULL,
 field_key TEXT NOT NULL,
 value TEXT NOT NULL CHECK(value<>''),
 PRIMARY KEY(type_key,entry_id,field_key),
 FOREIGN KEY(type_key,entry_id) REFERENCES core_content_entries(type_key,entry_id) ON DELETE CASCADE,
 FOREIGN KEY(type_key,field_key) REFERENCES core_content_fields(type_key,field_key) ON DELETE RESTRICT
) STRICT, WITHOUT ROWID;
CREATE INDEX core_content_values_field ON core_content_values(type_key,field_key,value,entry_id);
CREATE TABLE core_content_sets (
 set_key TEXT PRIMARY KEY,
 parent_key TEXT REFERENCES core_content_sets(set_key) ON DELETE RESTRICT,
 title TEXT NOT NULL,
 kind TEXT NOT NULL CHECK(kind IN ('catalog','category')),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 CHECK(parent_key IS NULL OR parent_key<>set_key)
) STRICT, WITHOUT ROWID;
CREATE INDEX core_content_sets_parent ON core_content_sets(parent_key,set_key);
CREATE TABLE core_content_members (
 set_key TEXT NOT NULL REFERENCES core_content_sets(set_key) ON DELETE RESTRICT,
 entry_id TEXT NOT NULL REFERENCES core_content_entries(entry_id) ON DELETE CASCADE,
 PRIMARY KEY(set_key,entry_id)
) STRICT, WITHOUT ROWID;
CREATE INDEX core_content_members_entry ON core_content_members(entry_id,set_key);
CREATE TABLE core_content_history (
 entry_id TEXT NOT NULL REFERENCES core_content_entries(entry_id) ON DELETE CASCADE,
 revision INTEGER NOT NULL CHECK(revision>0),
 snapshot TEXT NOT NULL CHECK(json_valid(snapshot) AND json_type(snapshot)='object'),
 created_at INTEGER NOT NULL,
 PRIMARY KEY(entry_id,revision)
) STRICT, WITHOUT ROWID;
CREATE TABLE core_content_comments (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 entry_id TEXT NOT NULL REFERENCES core_content_entries(entry_id) ON DELETE CASCADE,
 parent_id INTEGER,
 author_id INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 body TEXT NOT NULL CHECK(length(body)>0),
 state TEXT NOT NULL CHECK(state IN ('pending','published','hidden')),
 created_at INTEGER NOT NULL,
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 UNIQUE(entry_id,id),
 CHECK(parent_id IS NULL OR parent_id<id),
 FOREIGN KEY(entry_id,parent_id) REFERENCES core_content_comments(entry_id,id) ON DELETE CASCADE
) STRICT;
CREATE INDEX core_content_comments_entry ON core_content_comments(entry_id,parent_id,state,id);
