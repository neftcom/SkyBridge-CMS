CREATE TABLE core_content_publications (
 seq INTEGER PRIMARY KEY AUTOINCREMENT,
 entry_id TEXT NOT NULL UNIQUE REFERENCES core_content_entries(entry_id) ON DELETE CASCADE,
 opened_at INTEGER NOT NULL CHECK(opened_at>=0)
) STRICT;

CREATE TABLE "core_content_delivery_receipts" (
 service TEXT NOT NULL CHECK(instr(service,char(0))=0 AND service GLOB '[a-z]*' AND service NOT GLOB '*[^a-z0-9._-]*' AND substr(service,-1) GLOB '[a-z0-9]' AND service NOT GLOB '*[._-][._-]*'),
 channel TEXT NOT NULL CHECK(length(channel)>0),
 entry_id TEXT NOT NULL CHECK(length(entry_id)=34 AND substr(entry_id,1,2)='c-' AND substr(entry_id,3) NOT GLOB '*[^0-9a-f]*'),
 source TEXT NOT NULL,
 locale TEXT NOT NULL CHECK(instr(locale,char(0))=0 AND locale NOT GLOB '*[^a-z0-9-]*' AND (locale GLOB '[a-z][a-z]' OR locale GLOB '[a-z][a-z][a-z]' OR locale GLOB '[a-z][a-z]-*' OR locale GLOB '[a-z][a-z][a-z]-*') AND substr(locale,-1)<>'-' AND locale NOT GLOB '*--*' AND locale NOT GLOB '*-?-*' AND locale NOT GLOB '*-?' AND locale NOT GLOB '*-[a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9]*'),
 entry_revision INTEGER NOT NULL CHECK(entry_revision>0),
 proof TEXT NOT NULL CHECK(length(proof)=64 AND proof NOT GLOB '*[^0-9a-f]*'),
 status TEXT NOT NULL CHECK(status IN ('pending','sent','rejected')),
 attempt TEXT NOT NULL CHECK(length(attempt)=32 AND attempt NOT GLOB '*[^0-9a-f]*'),
 message_id TEXT,
 updated_at INTEGER NOT NULL,
 PRIMARY KEY(service,channel,entry_id)
) STRICT, WITHOUT ROWID;

CREATE INDEX core_delivery_status ON core_content_delivery_receipts(service,channel,status,updated_at);

CREATE TRIGGER core_content_publication_insert AFTER INSERT ON core_content_entries
WHEN NEW.thread_id IS NULL AND NEW.state='published'
BEGIN INSERT INTO core_content_publications(entry_id,opened_at) VALUES(NEW.entry_id,unixepoch()); END;

CREATE TRIGGER core_content_publication_update AFTER UPDATE OF state,publish_at ON core_content_entries
WHEN NEW.thread_id IS NULL AND (OLD.state<>NEW.state OR OLD.publish_at<>NEW.publish_at)
BEGIN
 DELETE FROM core_content_publications WHERE entry_id=NEW.entry_id;
 INSERT INTO core_content_publications(entry_id,opened_at) SELECT NEW.entry_id,unixepoch() WHERE NEW.state='published';
END;

CREATE TRIGGER core_content_reply_no_publication BEFORE INSERT ON core_content_publications
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply is not an independent publication'); END;

CREATE TRIGGER core_content_reply_no_publication_update BEFORE UPDATE OF entry_id ON core_content_publications
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.entry_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Reply is not an independent publication'); END;
