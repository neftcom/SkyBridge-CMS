-- Common material objects: a reply is an entry with a thread and a stable
-- number, not a second store of body, author, timestamps and revision.
ALTER TABLE core_content_entries ADD COLUMN thread_id TEXT REFERENCES core_content_entries(entry_id) ON DELETE CASCADE;
ALTER TABLE core_content_entries ADD COLUMN reply_no INTEGER;
CREATE UNIQUE INDEX core_content_reply_number ON core_content_entries(reply_no);
ALTER TABLE core_content_entries ADD COLUMN parent_reply INTEGER REFERENCES core_content_entries(reply_no) ON DELETE CASCADE
 CHECK((thread_id IS NULL AND reply_no IS NULL AND parent_reply IS NULL)
 OR (thread_id IS NOT NULL AND reply_no IS NOT NULL AND reply_no>0
 AND (parent_reply IS NULL OR parent_reply<reply_no)
 AND state IN ('pending','published','archived') AND length(body)>0
 AND title='' AND summary='' AND component_json='{}' AND discussion_closed=0));
CREATE INDEX core_content_reply_tree ON core_content_entries(thread_id,parent_reply,state,reply_no) WHERE thread_id IS NOT NULL;
CREATE TABLE core_content_reply_counter (
 singleton INTEGER PRIMARY KEY CHECK(singleton=1),
 last_no INTEGER NOT NULL CHECK(last_no>=0)
) STRICT;
INSERT INTO core_content_reply_counter VALUES(1,max(
 coalesce((SELECT seq FROM sqlite_sequence WHERE name='core_content_comments'),0),
 coalesce((SELECT max(id) FROM core_content_comments),0)));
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
-- Replies do not create an independent publication marker.
DROP TRIGGER core_content_publication_insert;
DROP TRIGGER core_content_publication_update;
CREATE TRIGGER core_content_publication_insert AFTER INSERT ON core_content_entries
WHEN NEW.thread_id IS NULL AND NEW.state='published'
BEGIN INSERT INTO core_content_publications(entry_id,opened_at) VALUES(NEW.entry_id,unixepoch()); END;
CREATE TRIGGER core_content_publication_update AFTER UPDATE OF state,publish_at ON core_content_entries
WHEN NEW.thread_id IS NULL AND (OLD.state<>NEW.state OR OLD.publish_at<>NEW.publish_at)
BEGIN
 DELETE FROM core_content_publications WHERE entry_id=NEW.entry_id;
 INSERT INTO core_content_publications(entry_id,opened_at) SELECT NEW.entry_id,unixepoch() WHERE NEW.state='published';
END;
INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,author_id,state,publish_at,created_at,updated_at,revision,thread_id,reply_no,parent_reply)
 SELECT 'c-'||lower(hex(randomblob(16))),e.type_key,'',c.body,c.locale,c.author_id,
 CASE c.state WHEN 'hidden' THEN 'archived' ELSE c.state END,0,c.created_at,c.created_at,c.revision,c.entry_id,c.id,c.parent_id
 FROM core_content_comments c JOIN core_content_entries e ON e.entry_id=c.entry_id ORDER BY c.id;
-- Historic replies had no revision history. Preserve the current revision as
-- the first known snapshot; never invent earlier revisions.
INSERT INTO core_content_history(entry_id,revision,snapshot,created_at)
 SELECT entry_id,revision,json_object('entry',json_object(
 'entry_id',entry_id,'type_key',type_key,'title',title,'body',body,'summary',summary,'component_json',component_json,
 'locale',locale,'author_id',author_id,'state',state,'publish_at',publish_at,'position',position,
 'discussion_closed',discussion_closed,'created_at',created_at,'updated_at',updated_at,'revision',revision,
 'thread_id',thread_id,'reply_no',reply_no,'parent_reply',parent_reply),
 'sets',json('[]'),'values',json('[]'),'translations',json('[]')),updated_at
 FROM core_content_entries WHERE thread_id IS NOT NULL;
DROP TABLE core_content_comments;
-- Thread projection retains public reply numbers and the moderation label;
-- no persisted copy and no write-through compatibility interface.
CREATE VIEW core_content_replies AS SELECT reply_no AS id,thread_id AS entry_id,parent_reply AS parent_id,
 author_id,body,locale,CASE state WHEN 'archived' THEN 'hidden' ELSE state END AS state,created_at,revision,
 core_content_entries.entry_id AS object_id,updated_at FROM core_content_entries WHERE thread_id IS NOT NULL;
-- Until reply-specific placement is explicitly modeled, root-only operations
-- must not expose a reply as a page, collection item, import or publication.
CREATE TRIGGER core_content_reply_no_page BEFORE INSERT ON core_content_pages
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply cannot own a page'); END;
CREATE TRIGGER core_content_reply_no_member BEFORE INSERT ON core_content_members
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply cannot be an independent collection item'); END;
CREATE TRIGGER core_content_reply_no_member_update BEFORE UPDATE OF entry_id ON core_content_members
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply cannot be an independent collection item'); END;
CREATE TRIGGER core_content_reply_no_link BEFORE INSERT ON core_content_links
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id IN (NEW.entry_id,NEW.target_id) AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Use thread relationships for replies'); END;
CREATE TRIGGER core_content_reply_no_value BEFORE INSERT ON core_content_values
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply has only its declared system input'); END;
CREATE TRIGGER core_content_reply_no_value_update BEFORE UPDATE OF entry_id ON core_content_values
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply has only its declared system input'); END;
CREATE TRIGGER core_content_reply_no_choice BEFORE INSERT ON core_content_choice_values
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply has only its declared system input'); END;
CREATE TRIGGER core_content_reply_no_translation BEFORE INSERT ON core_content_translations
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply translation is not a root translation'); END;
CREATE TRIGGER core_content_reply_no_publication BEFORE INSERT ON core_content_publications
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply is not an independent publication'); END;
CREATE TRIGGER core_content_reply_no_publication_update BEFORE UPDATE OF entry_id ON core_content_publications
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply is not an independent publication'); END;
CREATE TRIGGER core_content_reply_no_import BEFORE INSERT ON core_content_import_receipts
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply is not an imported root object'); END;
CREATE TRIGGER core_content_reply_no_import_update BEFORE UPDATE OF entry_id ON core_content_import_receipts
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply is not an imported root object'); END;
