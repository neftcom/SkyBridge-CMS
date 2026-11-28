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
 title_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(title_i18n) AND json_type(title_i18n)='object'),
 field_type TEXT NOT NULL CHECK(field_type IN ('text','textarea','number','date','boolean','url','email','file','image','reference','references','choice','choices')),
 required INTEGER NOT NULL DEFAULT 0 CHECK(required IN (0,1)),
 public INTEGER NOT NULL DEFAULT 0 CHECK(public IN (0,1)),
 searchable INTEGER NOT NULL DEFAULT 0 CHECK(searchable IN (0,1) AND searchable<=public AND (searchable=0 OR field_type NOT IN ('file','image','reference','references'))),
 author_input INTEGER NOT NULL DEFAULT 0 CHECK(author_input IN (0,1) AND author_input<=public AND (author_input=0 OR field_type NOT IN ('file','image','reference','references'))),
 archived INTEGER NOT NULL DEFAULT 0 CHECK(archived IN (0,1)),
 position INTEGER NOT NULL DEFAULT 0 CHECK(position>=0),
 target_type TEXT REFERENCES core_content_types(type_key) ON DELETE RESTRICT,
 CHECK(target_type IS NULL OR field_type IN ('reference','references')),
 PRIMARY KEY(type_key,field_key)
) STRICT, WITHOUT ROWID;
CREATE TABLE core_content_entries (
 entry_id TEXT PRIMARY KEY CHECK(length(entry_id)=34 AND substr(entry_id,1,2)='c-' AND substr(entry_id,3) NOT GLOB '*[^0-9a-f]*'),
 type_key TEXT NOT NULL REFERENCES core_content_types(type_key) ON DELETE RESTRICT,
 title TEXT NOT NULL,
 body TEXT NOT NULL,
 summary TEXT NOT NULL DEFAULT '',
 component_json TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(component_json) AND json_type(component_json)='object'),
 locale TEXT NOT NULL CHECK(locale IN ('ru','en','de','fr','it','be')),
 author_id INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 state TEXT NOT NULL CHECK(state IN ('draft','pending','published','archived')),
 publish_at INTEGER NOT NULL CHECK(publish_at>=0),
 position INTEGER NOT NULL DEFAULT 0 CHECK(position>=0),
 discussion_closed INTEGER NOT NULL DEFAULT 0 CHECK(discussion_closed IN (0,1)),
 created_at INTEGER NOT NULL,
 updated_at INTEGER NOT NULL,
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 UNIQUE(type_key,entry_id)
) STRICT;
CREATE INDEX core_content_entries_public ON core_content_entries(type_key,state,publish_at DESC,entry_id);
CREATE INDEX core_content_entries_position ON core_content_entries(type_key,position,entry_id);
CREATE TABLE core_content_values (
 type_key TEXT NOT NULL,
 entry_id TEXT NOT NULL,
 field_key TEXT NOT NULL,
 value TEXT NOT NULL CHECK(value<>''),
 order_key TEXT,
 PRIMARY KEY(type_key,entry_id,field_key),
 FOREIGN KEY(type_key,entry_id) REFERENCES core_content_entries(type_key,entry_id) ON DELETE CASCADE,
 FOREIGN KEY(type_key,field_key) REFERENCES core_content_fields(type_key,field_key) ON DELETE RESTRICT
) STRICT, WITHOUT ROWID;
CREATE INDEX core_content_values_field ON core_content_values(type_key,field_key,value,entry_id);
CREATE INDEX core_content_values_order ON core_content_values(type_key,field_key,order_key,entry_id) WHERE order_key IS NOT NULL;
-- Scalar values and relationships have distinct storage, not two versions of
-- the relationship model. Both single and multiple fields use one edge table.
CREATE TRIGGER core_content_value_insert BEFORE INSERT ON core_content_values
WHEN NOT EXISTS (
 SELECT 1 FROM core_content_fields f WHERE f.type_key=NEW.type_key AND f.field_key=NEW.field_key
 AND (f.field_type IN ('number','date'))=(NEW.order_key IS NOT NULL)
 AND f.field_type NOT IN ('reference','references','choice','choices')
) BEGIN SELECT RAISE(ABORT,'Invalid typed content value'); END;
CREATE TRIGGER core_content_value_update BEFORE UPDATE ON core_content_values
WHEN NOT EXISTS (
 SELECT 1 FROM core_content_fields f WHERE f.type_key=NEW.type_key AND f.field_key=NEW.field_key
 AND (f.field_type IN ('number','date'))=(NEW.order_key IS NOT NULL)
 AND f.field_type NOT IN ('reference','references','choice','choices')
) BEGIN SELECT RAISE(ABORT,'Invalid typed content value'); END;
CREATE TABLE core_content_links (
 type_key TEXT NOT NULL,
 entry_id TEXT NOT NULL,
 field_key TEXT NOT NULL,
 target_id TEXT NOT NULL REFERENCES core_content_entries(entry_id) ON DELETE RESTRICT,
 position INTEGER NOT NULL CHECK(position>=0),
 CHECK(entry_id<>target_id),
 PRIMARY KEY(type_key,entry_id,field_key,target_id),
 UNIQUE(type_key,entry_id,field_key,position),
 FOREIGN KEY(type_key,entry_id) REFERENCES core_content_entries(type_key,entry_id) ON DELETE CASCADE,
 FOREIGN KEY(type_key,field_key) REFERENCES core_content_fields(type_key,field_key) ON DELETE RESTRICT
) STRICT, WITHOUT ROWID;
CREATE INDEX core_content_links_target ON core_content_links(target_id,type_key,field_key,entry_id);
CREATE TRIGGER core_content_link_insert BEFORE INSERT ON core_content_links
WHEN NOT EXISTS (
 SELECT 1 FROM core_content_fields f JOIN core_content_entries e ON e.entry_id=NEW.target_id
 WHERE f.type_key=NEW.type_key AND f.field_key=NEW.field_key AND f.field_type IN ('reference','references')
 AND (f.field_type='references' OR NEW.position=0)
 AND (f.target_type IS NULL OR f.target_type=e.type_key)
) BEGIN SELECT RAISE(ABORT,'Invalid content link'); END;
-- Link replacement is an atomic delete/insert, never an identity update.
CREATE TRIGGER core_content_link_update BEFORE UPDATE ON core_content_links
BEGIN SELECT RAISE(ABORT,'Replace content links transactionally'); END;
CREATE TRIGGER core_content_field_target BEFORE UPDATE OF target_type ON core_content_fields
WHEN NEW.target_type IS NOT NULL AND EXISTS (
 SELECT 1 FROM core_content_links v JOIN core_content_entries e ON e.entry_id=v.target_id
 WHERE v.type_key=NEW.type_key AND v.field_key=NEW.field_key AND e.type_key<>NEW.target_type
) BEGIN SELECT RAISE(ABORT,'Existing reference has another type'); END;
CREATE TRIGGER core_content_link_target_type BEFORE UPDATE OF type_key ON core_content_entries
WHEN OLD.type_key<>NEW.type_key AND EXISTS (
 SELECT 1 FROM core_content_links l JOIN core_content_fields f USING(type_key,field_key)
 WHERE l.target_id=OLD.entry_id AND f.target_type IS NOT NULL AND f.target_type<>NEW.type_key
) BEGIN SELECT RAISE(ABORT,'Target type conflicts with content link'); END;
CREATE TRIGGER core_content_field_kind BEFORE UPDATE OF field_type ON core_content_fields
WHEN OLD.field_type<>NEW.field_type BEGIN SELECT RAISE(ABORT,'Field type is immutable'); END;
-- Choice definitions and selected stable keys, shared by single/multiple fields.
CREATE TABLE core_content_choice_options (
 type_key TEXT NOT NULL,
 field_key TEXT NOT NULL,
 option_key TEXT NOT NULL CHECK(length(option_key) BETWEEN 1 AND 63 AND substr(option_key,1,1) GLOB '[a-z]' AND option_key NOT GLOB '*[^a-z0-9_-]*'),
 title TEXT NOT NULL CHECK(length(title)>0),
 title_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(title_i18n) AND json_type(title_i18n)='object'),
 position INTEGER NOT NULL CHECK(position>=0),
 PRIMARY KEY(type_key,field_key,option_key),
 FOREIGN KEY(type_key,field_key) REFERENCES core_content_fields(type_key,field_key) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;
CREATE TRIGGER core_content_choice_option_insert BEFORE INSERT ON core_content_choice_options
WHEN NOT EXISTS(SELECT 1 FROM core_content_fields f WHERE f.type_key=NEW.type_key AND f.field_key=NEW.field_key AND f.field_type IN ('choice','choices'))
BEGIN SELECT RAISE(ABORT,'Options require a choice field'); END;
CREATE TRIGGER core_content_choice_option_identity BEFORE UPDATE OF type_key,field_key,option_key ON core_content_choice_options
WHEN OLD.type_key<>NEW.type_key OR OLD.field_key<>NEW.field_key OR OLD.option_key<>NEW.option_key
BEGIN SELECT RAISE(ABORT,'Choice option identity is immutable'); END;
CREATE TABLE core_content_choice_values (
 type_key TEXT NOT NULL,
 entry_id TEXT NOT NULL,
 field_key TEXT NOT NULL,
 option_key TEXT NOT NULL,
 position INTEGER NOT NULL CHECK(position>=0),
 PRIMARY KEY(type_key,entry_id,field_key,option_key),
 UNIQUE(type_key,entry_id,field_key,position),
 FOREIGN KEY(type_key,entry_id) REFERENCES core_content_entries(type_key,entry_id) ON DELETE CASCADE,
 FOREIGN KEY(type_key,field_key,option_key) REFERENCES core_content_choice_options(type_key,field_key,option_key) ON DELETE RESTRICT
) STRICT, WITHOUT ROWID;
CREATE INDEX core_content_choice_values_option ON core_content_choice_values(type_key,field_key,option_key,entry_id);
CREATE TRIGGER core_content_choice_value_insert BEFORE INSERT ON core_content_choice_values
WHEN NOT EXISTS(SELECT 1 FROM core_content_fields f WHERE f.type_key=NEW.type_key AND f.field_key=NEW.field_key
 AND (f.field_type='choices' OR (f.field_type='choice' AND NEW.position=0)))
BEGIN SELECT RAISE(ABORT,'Invalid choice cardinality'); END;
CREATE TRIGGER core_content_choice_value_update BEFORE UPDATE ON core_content_choice_values
BEGIN SELECT RAISE(ABORT,'Replace choice values transactionally'); END;
CREATE TABLE core_content_sets (
 set_key TEXT PRIMARY KEY,
 parent_key TEXT REFERENCES core_content_sets(set_key) ON DELETE RESTRICT,
 title TEXT NOT NULL,
 title_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(title_i18n) AND json_type(title_i18n)='object'),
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
 locale TEXT NOT NULL DEFAULT 'ru' CHECK(locale IN ('ru','en','de','fr','it','be')),
 state TEXT NOT NULL CHECK(state IN ('pending','published','hidden')),
 created_at INTEGER NOT NULL,
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 UNIQUE(entry_id,id),
 CHECK(parent_id IS NULL OR parent_id<id),
 FOREIGN KEY(entry_id,parent_id) REFERENCES core_content_comments(entry_id,id) ON DELETE CASCADE
) STRICT;
CREATE INDEX core_content_comments_entry ON core_content_comments(entry_id,parent_id,state,id);
CREATE INDEX core_content_comments_moderation ON core_content_comments(state,created_at,id);
CREATE INDEX core_content_entries_moderation ON core_content_entries(state,created_at,entry_id);

-- Durable import identity, independent of title, locale, placement and type.
-- A removed entry leaves a receipt; a retry cannot resurrect it.
CREATE TABLE core_content_import_receipts (
 source_key TEXT NOT NULL CHECK(length(source_key) BETWEEN 1 AND 63 AND substr(source_key,1,1) GLOB '[a-z]' AND source_key NOT GLOB '*[^a-z0-9_-]*'),
 source_identity TEXT NOT NULL CHECK(length(source_identity)=64 AND source_identity NOT GLOB '*[^a-f0-9]*'),
 evidence_sha256 TEXT NOT NULL CHECK(length(evidence_sha256)=64 AND evidence_sha256 NOT GLOB '*[^a-f0-9]*'),
 source_url TEXT NOT NULL DEFAULT '',
 entry_id TEXT UNIQUE REFERENCES core_content_entries(entry_id) ON DELETE SET NULL,
 created_at INTEGER NOT NULL CHECK(created_at>=0),
 PRIMARY KEY(source_key,source_identity)
) STRICT, WITHOUT ROWID;

-- A monotonic publication marker is independent of ordinary edits. Scheduling
-- and reactivation get a new marker; repeated sends retain a durable receipt.
CREATE TABLE core_content_publications (
 seq INTEGER PRIMARY KEY AUTOINCREMENT,
 entry_id TEXT NOT NULL UNIQUE REFERENCES core_content_entries(entry_id) ON DELETE CASCADE,
 opened_at INTEGER NOT NULL CHECK(opened_at>=0)
) STRICT;
CREATE TRIGGER core_content_publication_insert AFTER INSERT ON core_content_entries
WHEN NEW.state='published'
BEGIN
 INSERT INTO core_content_publications(entry_id,opened_at) VALUES(NEW.entry_id,unixepoch());
END;
CREATE TRIGGER core_content_publication_update AFTER UPDATE OF state,publish_at ON core_content_entries
WHEN OLD.state<>NEW.state OR OLD.publish_at<>NEW.publish_at
BEGIN
 DELETE FROM core_content_publications WHERE entry_id=NEW.entry_id;
 INSERT INTO core_content_publications(entry_id,opened_at)
 SELECT NEW.entry_id,unixepoch() WHERE NEW.state='published';
END;
-- Do not cascade delete receipts: an uncertain send remains reconcilable
-- even if the entry is later archived or removed.
CREATE TABLE core_content_delivery_receipts (
 service TEXT NOT NULL CHECK(service IN ('telegram','max')),
 channel TEXT NOT NULL CHECK(length(channel)>0),
 entry_id TEXT NOT NULL CHECK(length(entry_id)=34 AND substr(entry_id,1,2)='c-' AND substr(entry_id,3) NOT GLOB '*[^0-9a-f]*'),
 source TEXT NOT NULL,
 locale TEXT NOT NULL CHECK(locale IN ('ru','en','de','fr','it','be')),
 entry_revision INTEGER NOT NULL CHECK(entry_revision>0),
 proof TEXT NOT NULL CHECK(length(proof)=64 AND proof NOT GLOB '*[^0-9a-f]*'),
 status TEXT NOT NULL CHECK(status IN ('pending','sent','rejected')),
 attempt TEXT NOT NULL CHECK(length(attempt)=32 AND attempt NOT GLOB '*[^0-9a-f]*'),
 message_id TEXT,
 updated_at INTEGER NOT NULL,
 PRIMARY KEY(service,channel,entry_id)
) STRICT, WITHOUT ROWID;
CREATE INDEX core_delivery_status ON core_content_delivery_receipts(service,channel,status,updated_at);
