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
, catalog_required INTEGER NOT NULL DEFAULT 0 CHECK(catalog_required IN (0,1)), author_profile INTEGER NOT NULL DEFAULT 23 CHECK(typeof(author_profile)='integer' AND author_profile BETWEEN 0 AND 26)) STRICT, WITHOUT ROWID;

CREATE TABLE core_content_fields (
 type_key TEXT NOT NULL REFERENCES core_content_types(type_key) ON DELETE RESTRICT,
 field_key TEXT NOT NULL,
 title TEXT NOT NULL,
 title_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(title_i18n) AND json_type(title_i18n)='object'),
 field_type TEXT NOT NULL CHECK(field_type IN ('text','textarea','number','date','boolean','url','email','file','image','reference','references','choice','choices')),
 required INTEGER NOT NULL DEFAULT 0 CHECK(required IN (0,1)),
 public INTEGER NOT NULL DEFAULT 0 CHECK(public IN (0,1)),
 searchable INTEGER NOT NULL DEFAULT 0 CHECK(searchable IN (0,1) AND searchable<=public AND (searchable=0 OR field_type NOT IN ('file','image','reference','references'))),
 archived INTEGER NOT NULL DEFAULT 0 CHECK(archived IN (0,1)),
 position INTEGER NOT NULL DEFAULT 0 CHECK(position>=0),
 target_type TEXT REFERENCES core_content_types(type_key) ON DELETE RESTRICT, parameter_key TEXT REFERENCES core_content_parameters(parameter_key) ON DELETE RESTRICT, author_input INTEGER NOT NULL DEFAULT 0 CHECK(author_input IN (0,1) AND author_input<=public), reply_input INTEGER NOT NULL DEFAULT 0 CHECK(reply_input IN (0,1,2) AND (reply_input=0 OR public=1)),
 CHECK(target_type IS NULL OR field_type IN ('reference','references')),
 PRIMARY KEY(type_key,field_key)
) STRICT, WITHOUT ROWID;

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

CREATE TABLE core_content_sets (
 set_key TEXT PRIMARY KEY,
 parent_key TEXT REFERENCES core_content_sets(set_key) ON DELETE RESTRICT,
 title TEXT NOT NULL,
 title_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(title_i18n) AND json_type(title_i18n)='object'),
 kind TEXT NOT NULL CHECK(kind IN ('catalog','category')),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0), public INTEGER NOT NULL DEFAULT 1 CHECK(public IN (0,1)),
 CHECK(parent_key IS NULL OR parent_key<>set_key)
) STRICT, WITHOUT ROWID;

CREATE TABLE core_content_members (
 set_key TEXT NOT NULL REFERENCES core_content_sets(set_key) ON DELETE RESTRICT,
 entry_id TEXT NOT NULL REFERENCES core_content_entries(entry_id) ON DELETE CASCADE,
 PRIMARY KEY(set_key,entry_id)
) STRICT, WITHOUT ROWID;

-- One immutable snapshot store. Page lineages and private template drafts
-- survive their live document; material histories follow their entry FK.
CREATE TABLE core_history_snapshots (
 kind TEXT NOT NULL CHECK(kind IN ('material','page','template','translation')),
 subject TEXT NOT NULL,
 version ANY NOT NULL,
 snapshot TEXT NOT NULL CHECK(json_valid(snapshot) AND json_type(snapshot)='object'),
 created_at INTEGER NOT NULL CHECK(created_at>=0),
 material_id TEXT GENERATED ALWAYS AS (CASE WHEN kind='material' THEN subject END) VIRTUAL REFERENCES core_content_entries(entry_id) ON DELETE CASCADE,
 captured_at ANY GENERATED ALWAYS AS (CASE WHEN kind='template' THEN json_extract(snapshot,'$.updated') ELSE created_at END) VIRTUAL,
 base_token ANY GENERATED ALWAYS AS (CASE WHEN kind='template' THEN json_extract(snapshot,'$.context.base') END) VIRTUAL,
 translation_page_uid TEXT GENERATED ALWAYS AS (CASE WHEN kind='translation' THEN json_extract(snapshot,'$.uid') END) VIRTUAL,
 CHECK((kind='material' AND length(subject)=34 AND substr(subject,1,2)='c-' AND substr(subject,3) NOT GLOB '*[^0-9a-f]*' AND typeof(version)='integer' AND version>0) OR
       (kind='page' AND length(subject)=32 AND subject NOT GLOB '*[^0-9a-f]*' AND typeof(version)='text' AND length(version)=31 AND version GLOB '[0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9]-[0-9][0-9][0-9][0-9][0-9][0-9]-[0-9][0-9][0-9][0-9][0-9][0-9]-[0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f]') OR
       (kind='template' AND length(subject)=64 AND subject NOT GLOB '*[^0-9a-f]*' AND typeof(version)='text' AND length(version)=64 AND version NOT GLOB '*[^0-9a-f]*') OR
       (kind='translation' AND length(subject)=64 AND subject NOT GLOB '*[^0-9a-f]*' AND typeof(version)='integer' AND version>0
        AND json_type(snapshot,'$.uid') IS 'text' AND length(translation_page_uid)=32 AND translation_page_uid NOT GLOB '*[^0-9a-f]*'
        AND json_type(snapshot,'$.locale') IS 'text' AND json_extract(snapshot,'$.revision') IS version
        AND json_type(snapshot,'$.saved') IS 'integer' AND json_extract(snapshot,'$.saved') IS created_at
        AND (json_type(snapshot,'$.fields') IS 'null' OR (json_type(snapshot,'$.fields') IS 'object'
         AND json_type(snapshot,'$.fields.title') IS 'text' AND json_type(snapshot,'$.fields.summary') IS 'text' AND json_type(snapshot,'$.fields.body') IS 'text')))),
 PRIMARY KEY(kind,subject,version)
) STRICT, WITHOUT ROWID;
CREATE INDEX core_history_material ON core_history_snapshots(material_id) WHERE material_id IS NOT NULL;
CREATE INDEX core_history_translation_page ON core_history_snapshots(translation_page_uid,subject,version DESC) WHERE kind='translation';
CREATE INDEX core_history_template_order ON core_history_snapshots(kind,subject,captured_at DESC,version DESC,base_token) WHERE kind='template';
CREATE TRIGGER core_history_snapshot_immutable BEFORE UPDATE ON core_history_snapshots
BEGIN SELECT RAISE(ABORT,'History snapshot is immutable'); END;

CREATE TABLE "core_content_entries" (
 entry_id TEXT PRIMARY KEY CHECK(length(entry_id)=34 AND substr(entry_id,1,2)='c-' AND substr(entry_id,3) NOT GLOB '*[^0-9a-f]*')
  REFERENCES core_content_documents(subject) DEFERRABLE INITIALLY DEFERRED,
 type_key TEXT NOT NULL REFERENCES core_content_types(type_key) ON DELETE RESTRICT,
 title TEXT NOT NULL,
 summary TEXT NOT NULL DEFAULT '',
 component_json TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(component_json) AND json_type(component_json)='object'),
 locale TEXT NOT NULL CHECK(instr(locale,char(0))=0 AND locale NOT GLOB '*[^a-z0-9-]*' AND (locale GLOB '[a-z][a-z]' OR locale GLOB '[a-z][a-z][a-z]' OR locale GLOB '[a-z][a-z]-*' OR locale GLOB '[a-z][a-z][a-z]-*') AND substr(locale,-1)<>'-' AND locale NOT GLOB '*--*' AND locale NOT GLOB '*-?-*' AND locale NOT GLOB '*-?' AND locale NOT GLOB '*-[a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9]*'),
 author_id INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 state TEXT NOT NULL CHECK(state IN ('draft','pending','published','archived')),
 publish_at INTEGER NOT NULL CHECK(publish_at>=0),
 position INTEGER NOT NULL DEFAULT 0 CHECK(position>=0),
 discussion_closed INTEGER NOT NULL DEFAULT 0 CHECK(discussion_closed IN (0,1)),
 created_at INTEGER NOT NULL,
 updated_at INTEGER NOT NULL,
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0), thread_id TEXT REFERENCES core_content_entries(entry_id) ON DELETE CASCADE, reply_no INTEGER, parent_reply INTEGER REFERENCES core_content_entries(reply_no) ON DELETE CASCADE
 CHECK((thread_id IS NULL AND reply_no IS NULL AND parent_reply IS NULL)
 OR (thread_id IS NOT NULL AND reply_no IS NOT NULL AND reply_no>0
 AND (parent_reply IS NULL OR parent_reply<reply_no)
 AND state IN ('pending','published','archived')
 AND title='' AND summary='' AND component_json='{}' AND discussion_closed=0)),
 UNIQUE(type_key,entry_id)
) STRICT;

-- Current source payloads only: revisions and translations have separate lifecycles.
-- Identity namespaces are disjoint. Deferred mutual FKs prohibit missing or orphan payloads.
CREATE TABLE core_content_documents (
 subject TEXT PRIMARY KEY,
 body TEXT NOT NULL,
 page_uid TEXT GENERATED ALWAYS AS (CASE WHEN length(subject)=32 THEN subject END) VIRTUAL
  REFERENCES core_pages(uid) ON DELETE CASCADE DEFERRABLE INITIALLY DEFERRED,
 entry_id TEXT GENERATED ALWAYS AS (CASE WHEN length(subject)=34 THEN subject END) VIRTUAL
  REFERENCES core_content_entries(entry_id) ON DELETE CASCADE DEFERRABLE INITIALLY DEFERRED,
 CHECK((length(subject)=32 AND subject NOT GLOB '*[^0-9a-f]*' AND json_valid(body)) OR
       (length(subject)=34 AND substr(subject,1,2)='c-' AND substr(subject,3) NOT GLOB '*[^0-9a-f]*'))
) STRICT, WITHOUT ROWID;
CREATE INDEX core_content_documents_page ON core_content_documents(page_uid) WHERE page_uid IS NOT NULL;
CREATE INDEX core_content_documents_entry ON core_content_documents(entry_id) WHERE entry_id IS NOT NULL;
CREATE TRIGGER core_content_document_identity BEFORE UPDATE OF subject ON core_content_documents
WHEN NEW.subject<>OLD.subject BEGIN SELECT RAISE(ABORT,'Document identity is immutable'); END;
CREATE TRIGGER core_content_document_insert BEFORE INSERT ON core_content_documents
WHEN EXISTS(SELECT 1 FROM core_pages WHERE uid=NEW.subject AND document_subject IS NULL)
 OR (length(NEW.body)=0 AND EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.subject AND thread_id IS NOT NULL))
BEGIN SELECT RAISE(ABORT,'Document ownership or reply body invalid'); END;
CREATE TRIGGER core_content_document_update BEFORE UPDATE OF body ON core_content_documents
WHEN EXISTS(SELECT 1 FROM core_pages WHERE uid=NEW.subject AND document_subject IS NULL)
 OR (length(NEW.body)=0 AND EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.subject AND thread_id IS NOT NULL))
BEGIN SELECT RAISE(ABORT,'Document ownership or reply body invalid'); END;
CREATE TRIGGER core_content_document_reply BEFORE INSERT ON core_content_entries
WHEN NEW.thread_id IS NOT NULL AND EXISTS(SELECT 1 FROM core_content_documents WHERE subject=NEW.entry_id AND length(body)=0)
BEGIN SELECT RAISE(ABORT,'Reply body required'); END;
CREATE TRIGGER core_content_document_page BEFORE INSERT ON core_pages
WHEN NEW.document_subject IS NULL AND EXISTS(SELECT 1 FROM core_content_documents WHERE subject=NEW.uid)
BEGIN SELECT RAISE(ABORT,'Bound page cannot own a document'); END;
-- Read-only current-document projections. Metadata-only scans use the base tables.
CREATE VIEW core_material_document_rows AS
 SELECT e.*,d.body FROM core_content_entries e JOIN core_content_documents d ON d.subject=e.entry_id;
CREATE VIEW core_page_document_rows AS
 SELECT p.*,d.body AS body_json FROM core_pages p LEFT JOIN core_content_documents d ON d.subject=p.uid;

CREATE TABLE core_content_parameters (
 parameter_key TEXT PRIMARY KEY NOT NULL CHECK(length(parameter_key)=34 AND substr(parameter_key,1,2)='p-' AND substr(parameter_key,3) NOT GLOB '*[^0-9a-f]*'),
 suggested_key TEXT NOT NULL CHECK(length(suggested_key) BETWEEN 1 AND 63 AND substr(suggested_key,1,1) GLOB '[a-z]' AND suggested_key NOT GLOB '*[^a-z0-9_-]*'),
 title TEXT NOT NULL,
 title_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(title_i18n) AND json_type(title_i18n)='object'),
 field_type TEXT NOT NULL CHECK(field_type IN ('text','textarea','number','date','boolean','url','email','file','image','reference','references','choice','choices'))
) STRICT;

CREATE TABLE core_content_reply_counter (
 singleton INTEGER PRIMARY KEY CHECK(singleton=1),
 last_no INTEGER NOT NULL CHECK(last_no>=0)
) STRICT;

CREATE INDEX core_content_values_field ON core_content_values(type_key,field_key,value,entry_id);

CREATE INDEX core_content_values_order ON core_content_values(type_key,field_key,order_key,entry_id) WHERE order_key IS NOT NULL;

CREATE INDEX core_content_links_target ON core_content_links(target_id,type_key,field_key,entry_id);

CREATE INDEX core_content_choice_values_option ON core_content_choice_values(type_key,field_key,option_key,entry_id);

CREATE INDEX core_content_sets_parent ON core_content_sets(parent_key,set_key);

CREATE INDEX core_content_members_entry ON core_content_members(entry_id,set_key);

CREATE INDEX core_content_entries_moderation ON core_content_entries(state,created_at,entry_id);

CREATE INDEX core_content_entries_position ON core_content_entries(type_key,position,entry_id);

CREATE INDEX core_content_entries_public ON core_content_entries(type_key,state,publish_at DESC,created_at DESC,entry_id) WHERE thread_id IS NULL;
CREATE INDEX core_content_reply_order ON core_content_entries(thread_id,reply_no DESC) WHERE thread_id IS NOT NULL;
CREATE INDEX core_media_public_path ON core_media_references(path,module_id,scope_key,record_key) WHERE public=1;
CREATE INDEX core_content_entries_moderation_type ON core_content_entries(type_key,state);

CREATE UNIQUE INDEX core_content_field_parameter ON core_content_fields(type_key,parameter_key);

CREATE INDEX core_content_parameter_uses ON core_content_fields(parameter_key,type_key);

CREATE UNIQUE INDEX core_content_reply_number ON core_content_entries(reply_no);

CREATE INDEX core_content_reply_tree ON core_content_entries(thread_id,parent_reply,state,reply_no) WHERE thread_id IS NOT NULL;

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

CREATE TRIGGER core_content_link_insert BEFORE INSERT ON core_content_links
WHEN NOT EXISTS (
 SELECT 1 FROM core_content_fields f JOIN core_content_entries e ON e.entry_id=NEW.target_id
 WHERE f.type_key=NEW.type_key AND f.field_key=NEW.field_key AND f.field_type IN ('reference','references')
 AND (f.field_type='references' OR NEW.position=0)
 AND (f.target_type IS NULL OR f.target_type=e.type_key)
) BEGIN SELECT RAISE(ABORT,'Invalid content link'); END;

CREATE TRIGGER core_content_link_update BEFORE UPDATE ON core_content_links
BEGIN SELECT RAISE(ABORT,'Replace content links transactionally'); END;

CREATE TRIGGER core_content_field_target BEFORE UPDATE OF target_type ON core_content_fields
WHEN NEW.target_type IS NOT NULL AND EXISTS (
 SELECT 1 FROM core_content_links v JOIN core_content_entries e ON e.entry_id=v.target_id
 WHERE v.type_key=NEW.type_key AND v.field_key=NEW.field_key AND e.type_key<>NEW.target_type
) BEGIN SELECT RAISE(ABORT,'Existing reference has another type'); END;

CREATE TRIGGER core_content_field_kind BEFORE UPDATE OF field_type ON core_content_fields
WHEN OLD.field_type<>NEW.field_type BEGIN SELECT RAISE(ABORT,'Field type is immutable'); END;

CREATE TRIGGER core_content_choice_option_insert BEFORE INSERT ON core_content_choice_options
WHEN NOT EXISTS(SELECT 1 FROM core_content_fields f WHERE f.type_key=NEW.type_key AND f.field_key=NEW.field_key AND f.field_type IN ('choice','choices'))
BEGIN SELECT RAISE(ABORT,'Options require a choice field'); END;

CREATE TRIGGER core_content_choice_option_identity BEFORE UPDATE OF type_key,field_key,option_key ON core_content_choice_options
WHEN OLD.type_key<>NEW.type_key OR OLD.field_key<>NEW.field_key OR OLD.option_key<>NEW.option_key
BEGIN SELECT RAISE(ABORT,'Choice option identity is immutable'); END;

CREATE TRIGGER core_content_choice_value_insert BEFORE INSERT ON core_content_choice_values
WHEN NOT EXISTS(SELECT 1 FROM core_content_fields f WHERE f.type_key=NEW.type_key AND f.field_key=NEW.field_key
 AND (f.field_type='choices' OR (f.field_type='choice' AND NEW.position=0)))
BEGIN SELECT RAISE(ABORT,'Invalid choice cardinality'); END;

CREATE TRIGGER core_content_choice_value_update BEFORE UPDATE ON core_content_choice_values
BEGIN SELECT RAISE(ABORT,'Replace choice values transactionally'); END;

CREATE TRIGGER core_content_link_target_type BEFORE UPDATE OF type_key ON core_content_entries
WHEN OLD.type_key<>NEW.type_key AND EXISTS (
 SELECT 1 FROM core_content_links l JOIN core_content_fields f USING(type_key,field_key)
 WHERE l.target_id=OLD.entry_id AND f.target_type IS NOT NULL AND f.target_type<>NEW.type_key
) BEGIN SELECT RAISE(ABORT,'Target type conflicts with content link'); END;

CREATE TRIGGER core_content_parameter_register AFTER INSERT ON core_content_fields
WHEN NEW.parameter_key IS NULL
BEGIN
 INSERT INTO core_content_parameters(parameter_key,suggested_key,title,title_i18n,field_type)
 VALUES('p-'||lower(hex(randomblob(16))),NEW.field_key,NEW.title,NEW.title_i18n,NEW.field_type);
 UPDATE core_content_fields SET parameter_key=(SELECT parameter_key FROM core_content_parameters WHERE rowid=last_insert_rowid())
 WHERE type_key=NEW.type_key AND field_key=NEW.field_key;
END;

CREATE TRIGGER core_content_parameter_bind BEFORE INSERT ON core_content_fields
WHEN NEW.parameter_key IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core_content_parameters p WHERE p.parameter_key=NEW.parameter_key AND p.field_type=NEW.field_type)
BEGIN SELECT RAISE(ABORT,'Invalid parameter binding'); END;

CREATE TRIGGER core_content_parameter_binding_identity BEFORE UPDATE OF parameter_key,field_type ON core_content_fields
WHEN NEW.parameter_key IS NULL OR (OLD.parameter_key IS NOT NULL AND OLD.parameter_key IS NOT NEW.parameter_key)
 OR NOT EXISTS(SELECT 1 FROM core_content_parameters p WHERE p.parameter_key=NEW.parameter_key AND p.field_type=NEW.field_type)
BEGIN SELECT RAISE(ABORT,'Parameter identity and kind are immutable'); END;

CREATE TRIGGER core_content_parameter_identity BEFORE UPDATE OF parameter_key,field_type ON core_content_parameters
WHEN OLD.parameter_key<>NEW.parameter_key OR OLD.field_type<>NEW.field_type
BEGIN SELECT RAISE(ABORT,'Parameter identity and kind are immutable'); END;

CREATE TRIGGER core_content_reply_scope BEFORE INSERT ON core_content_entries
WHEN NEW.thread_id IS NOT NULL AND (
 NOT EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.thread_id AND thread_id IS NULL AND type_key=NEW.type_key)
 OR (NEW.parent_reply IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core_content_entries
 WHERE reply_no=NEW.parent_reply AND thread_id=NEW.thread_id)))
BEGIN SELECT RAISE(ABORT,'Invalid reply relationship'); END;

CREATE TRIGGER core_content_reply_identity BEFORE UPDATE OF entry_id,type_key,thread_id,reply_no,parent_reply ON core_content_entries
WHEN OLD.entry_id IS NOT NEW.entry_id OR OLD.thread_id IS NOT NEW.thread_id OR OLD.reply_no IS NOT NEW.reply_no
 OR OLD.parent_reply IS NOT NEW.parent_reply OR (OLD.type_key IS NOT NEW.type_key AND
 (OLD.thread_id IS NOT NULL OR EXISTS(SELECT 1 FROM core_content_entries WHERE thread_id=OLD.entry_id)))
BEGIN SELECT RAISE(ABORT,'Material identity or reply relationship is immutable'); END;

CREATE TRIGGER core_content_reply_counter_insert AFTER INSERT ON core_content_entries
WHEN NEW.thread_id IS NOT NULL
BEGIN UPDATE core_content_reply_counter SET last_no=max(last_no,NEW.reply_no) WHERE singleton=1; END;

CREATE TRIGGER core_content_reply_no_member BEFORE INSERT ON core_content_members
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply cannot be an independent collection item'); END;

CREATE TRIGGER core_content_reply_no_member_update BEFORE UPDATE OF entry_id ON core_content_members
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply cannot be an independent collection item'); END;

CREATE TRIGGER core_content_reply_no_link BEFORE INSERT ON core_content_links
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.target_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Use thread relationships for reply targets'); END;

INSERT INTO core_content_reply_counter(singleton,last_no) VALUES(1,0);
