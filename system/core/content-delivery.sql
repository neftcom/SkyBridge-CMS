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
