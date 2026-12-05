CREATE TABLE core_content_value_translations (
 type_key TEXT NOT NULL,
 entry_id TEXT NOT NULL,
 field_key TEXT NOT NULL,
 locale TEXT NOT NULL,
 value TEXT NOT NULL CHECK(value<>''),
 PRIMARY KEY(type_key,entry_id,field_key,locale),
 FOREIGN KEY(type_key,entry_id,field_key) REFERENCES core_content_values(type_key,entry_id,field_key) ON DELETE CASCADE,
 FOREIGN KEY(entry_id,locale) REFERENCES core_content_translations(entry_id,locale) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;

-- One translation header for authored pages and materials. Canonical IDs
-- are disjoint; derived parent keys preserve both cascades and field FKs.
CREATE TABLE core_content_translations (
 subject TEXT NOT NULL,
 locale TEXT NOT NULL CHECK(instr(locale,char(0))=0 AND locale NOT GLOB '*[^a-z0-9-]*' AND (locale GLOB '[a-z][a-z]' OR locale GLOB '[a-z][a-z][a-z]' OR locale GLOB '[a-z][a-z]-*' OR locale GLOB '[a-z][a-z][a-z]-*') AND substr(locale,-1)<>'-' AND locale NOT GLOB '*--*' AND locale NOT GLOB '*-?-*' AND locale NOT GLOB '*-?' AND locale NOT GLOB '*-[a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9]*'),
 title TEXT NOT NULL DEFAULT '',
 summary TEXT NOT NULL DEFAULT '',
 body TEXT NOT NULL DEFAULT '',
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 entry_id TEXT GENERATED ALWAYS AS (CASE WHEN length(subject)=34 THEN subject END) VIRTUAL REFERENCES core_content_entries(entry_id) ON DELETE CASCADE,
 page_uid TEXT GENERATED ALWAYS AS (CASE WHEN length(subject)=32 THEN subject END) VIRTUAL REFERENCES core_pages(uid) ON DELETE CASCADE,
 CHECK((length(subject)=34 AND substr(subject,1,2)='c-' AND substr(subject,3) NOT GLOB '*[^0-9a-f]*') OR
       (length(subject)=32 AND subject NOT GLOB '*[^0-9a-f]*')),
 CHECK(entry_id IS NULL OR revision=1),
 PRIMARY KEY(subject,locale),
 UNIQUE(entry_id,locale)
) STRICT, WITHOUT ROWID;
CREATE INDEX core_translation_page_parent ON core_content_translations(page_uid) WHERE page_uid IS NOT NULL;

CREATE INDEX core_content_value_translations_locale ON core_content_value_translations(entry_id,locale,field_key);

CREATE TRIGGER core_content_value_translation_insert BEFORE INSERT ON core_content_value_translations
WHEN NOT EXISTS(SELECT 1 FROM core_content_fields WHERE type_key=NEW.type_key AND field_key=NEW.field_key AND field_type IN ('text','textarea'))
BEGIN SELECT RAISE(ABORT,'Field is not translatable'); END;

CREATE TRIGGER core_content_value_translation_key BEFORE UPDATE OF type_key,entry_id,field_key,locale ON core_content_value_translations
WHEN OLD.type_key<>NEW.type_key OR OLD.entry_id<>NEW.entry_id OR OLD.field_key<>NEW.field_key OR OLD.locale<>NEW.locale
BEGIN SELECT RAISE(ABORT,'Translation identity is immutable'); END;

CREATE TRIGGER core_content_source_language BEFORE UPDATE OF locale ON core_content_entries
WHEN OLD.locale<>NEW.locale AND EXISTS(SELECT 1 FROM core_content_translations WHERE entry_id=NEW.entry_id AND locale=NEW.locale)
BEGIN SELECT RAISE(ABORT,'Translation already exists for new source language'); END;

CREATE TRIGGER core_content_translation_insert BEFORE INSERT ON core_content_translations
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND locale=NEW.locale)
BEGIN SELECT RAISE(ABORT,'Cannot translate into source language'); END;

CREATE TRIGGER core_content_translation_key BEFORE UPDATE OF subject,locale ON core_content_translations
WHEN OLD.subject<>NEW.subject OR OLD.locale<>NEW.locale
BEGIN SELECT RAISE(ABORT,'Translation identity is immutable'); END;

CREATE TRIGGER core_content_reply_no_translation BEFORE INSERT ON core_content_translations
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply translation is not a root translation'); END;
