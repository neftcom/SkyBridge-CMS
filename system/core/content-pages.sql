CREATE TABLE core_content_pages (
 page_uid TEXT PRIMARY KEY REFERENCES core_pages(uid) ON DELETE RESTRICT,
 entry_id TEXT NOT NULL UNIQUE REFERENCES core_content_entries(entry_id) ON DELETE RESTRICT,
 presentation TEXT NOT NULL DEFAULT 'standard' CHECK(presentation IN ('standard','card'))
) STRICT, WITHOUT ROWID;

CREATE INDEX core_pages_binding ON core_pages(binding_uid) WHERE binding_uid IS NOT NULL;

CREATE TRIGGER core_content_page_identity BEFORE UPDATE OF page_uid,entry_id ON core_content_pages
WHEN NEW.page_uid<>OLD.page_uid OR NEW.entry_id<>OLD.entry_id
BEGIN SELECT RAISE(ABORT,'Typed page identity is immutable'); END;

CREATE TRIGGER core_content_page_metadata BEFORE UPDATE OF name,title,description,module ON core_pages
WHEN EXISTS(SELECT 1 FROM core_content_pages WHERE page_uid=OLD.uid)
 AND (NEW.name<>OLD.name OR NEW.title<>OLD.title OR NEW.description<>OLD.description OR NEW.module<>OLD.module)
BEGIN SELECT RAISE(ABORT,'Edit the linked content object'); END;

CREATE TRIGGER core_content_page_detach BEFORE DELETE ON core_content_pages
WHEN EXISTS(SELECT 1 FROM core_content_entries e WHERE e.entry_id=OLD.entry_id AND e.state='published')
BEGIN SELECT RAISE(ABORT,'Archive the object before removing its page'); END;

CREATE TRIGGER core_content_page_translation BEFORE INSERT ON core_content_translations
WHEN NEW.page_uid IS NOT NULL AND EXISTS(SELECT 1 FROM core_content_pages WHERE page_uid=NEW.page_uid)
BEGIN SELECT RAISE(ABORT,'Use content translations'); END;

CREATE TRIGGER core_content_page_attach BEFORE INSERT ON core_content_pages
WHEN EXISTS(SELECT 1 FROM core_content_pages WHERE page_uid=NEW.page_uid OR entry_id=NEW.entry_id) OR NOT EXISTS(
 SELECT 1 FROM core_pages p LEFT JOIN core_content_documents doc ON doc.subject=p.uid
 WHERE p.uid=NEW.page_uid AND p.module='no/module'
 AND p.name='' AND p.title='' AND p.description=''
 AND ((p.document_subject IS NULL AND doc.subject IS NULL) OR (p.document_subject=p.uid
 AND json_extract(doc.body,'$.source_html')='' AND json_extract(doc.body,'$.page_view')='simple'
 AND json_array_length(doc.body,'$.layout')=0 AND json_array_length(doc.body,'$.page_blocks')=0
 AND json_extract(doc.body,'$.summary')=''
 -- A simple view can retain inactive authored tabs. Never silently hide them.
 AND (json_type(doc.body,'$.page_tabs') IS NULL OR
      (json_type(doc.body,'$.page_tabs')='array' AND json_array_length(doc.body,'$.page_tabs')=0))
 AND NOT EXISTS(SELECT 1 FROM json_each(doc.body,'$.seo') WHERE value IS NOT '')
 AND json_type(doc.body,'$.history_id') IS NULL
 AND json_type(doc.body,'$.history_version') IS NULL))
 AND NOT EXISTS(SELECT 1 FROM core_history_snapshots h WHERE h.kind='page' AND h.subject=p.uid)
 AND NOT EXISTS(SELECT 1 FROM core_history_snapshots h WHERE h.kind='translation' AND h.translation_page_uid=p.uid)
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

CREATE TRIGGER core_content_page_document_link BEFORE UPDATE OF document_subject ON core_pages
WHEN (NEW.document_subject IS NULL) <> EXISTS(SELECT 1 FROM core_content_pages WHERE page_uid=OLD.uid)
BEGIN SELECT RAISE(ABORT,'Page document ownership must follow binding'); END;
CREATE TRIGGER core_content_page_document_attach AFTER INSERT ON core_content_pages
BEGIN
 UPDATE core_pages SET document_subject=NULL WHERE uid=NEW.page_uid AND document_subject IS NOT NULL;
 DELETE FROM core_content_documents WHERE subject=NEW.page_uid;
END;
CREATE TRIGGER core_content_page_document_detach AFTER DELETE ON core_content_pages
BEGIN
 UPDATE core_pages SET document_subject=uid WHERE uid=OLD.page_uid;
 INSERT INTO core_content_documents(subject,body) VALUES(OLD.page_uid,'{"schema":"sps.article","version":1,"source_html":"","layout":[],"summary":"","seo":{"phrase":"","title":"","description":""},"composition_version":1,"page_view":"simple","page_blocks":[]}');
END;
