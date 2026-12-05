CREATE TABLE core_content_pages (
 page_uid TEXT PRIMARY KEY REFERENCES core_pages(uid) ON DELETE RESTRICT,
 entry_id TEXT NOT NULL UNIQUE REFERENCES core_content_entries(entry_id) ON DELETE RESTRICT,
 presentation TEXT NOT NULL DEFAULT 'standard' CHECK(presentation IN ('standard','card'))
) STRICT, WITHOUT ROWID;

CREATE TRIGGER core_content_page_identity BEFORE UPDATE OF page_uid,entry_id ON core_content_pages
WHEN NEW.page_uid<>OLD.page_uid OR NEW.entry_id<>OLD.entry_id
BEGIN SELECT RAISE(ABORT,'Typed page identity is immutable'); END;

CREATE TRIGGER core_content_page_metadata BEFORE UPDATE OF name,title,description,body_json,module ON core_pages
WHEN EXISTS(SELECT 1 FROM core_content_pages WHERE page_uid=OLD.uid)
 AND (NEW.name<>OLD.name OR NEW.title<>OLD.title OR NEW.description<>OLD.description OR NEW.body_json<>OLD.body_json OR NEW.module<>OLD.module)
BEGIN SELECT RAISE(ABORT,'Edit the linked content object'); END;

CREATE TRIGGER core_content_page_detach BEFORE DELETE ON core_content_pages
WHEN EXISTS(SELECT 1 FROM core_content_entries e WHERE e.entry_id=OLD.entry_id AND e.state='published')
BEGIN SELECT RAISE(ABORT,'Archive the object before removing its page'); END;

CREATE TRIGGER core_content_page_translation BEFORE INSERT ON core_content_translations
WHEN NEW.page_uid IS NOT NULL AND EXISTS(SELECT 1 FROM core_content_pages WHERE page_uid=NEW.page_uid)
BEGIN SELECT RAISE(ABORT,'Use content translations'); END;

CREATE TRIGGER core_content_page_attach BEFORE INSERT ON core_content_pages
WHEN NOT EXISTS(
 SELECT 1 FROM core_pages p WHERE p.uid=NEW.page_uid AND p.module='no/module'
 AND p.name='' AND p.title='' AND p.description=''
 AND json_extract(p.body_json,'$.source_html')='' AND json_extract(p.body_json,'$.page_view')='simple'
 AND json_array_length(p.body_json,'$.layout')=0 AND json_array_length(p.body_json,'$.page_blocks')=0
 AND json_extract(p.body_json,'$.summary')=''
 AND NOT EXISTS(SELECT 1 FROM core_site_sections s WHERE s.page_uid=p.uid)
 AND NOT EXISTS(SELECT 1 FROM core_content_translations tr WHERE tr.subject=p.uid)
)
BEGIN SELECT RAISE(ABORT,'Typed pages cannot own a second content record'); END;

CREATE TRIGGER core_content_page_section BEFORE INSERT ON core_site_sections
WHEN EXISTS(SELECT 1 FROM core_content_pages WHERE page_uid=NEW.page_uid)
BEGIN SELECT RAISE(ABORT,'A section landing page and a typed page have different identities'); END;

CREATE TRIGGER core_content_reply_no_page BEFORE INSERT ON core_content_pages
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply cannot own a page'); END;
