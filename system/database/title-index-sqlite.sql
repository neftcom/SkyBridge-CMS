-- SPDX-License-Identifier: MIT
-- Core-owned derived title projection in the consolidated development baseline.
CREATE TABLE core_title_index_state (
 entry_id TEXT PRIMARY KEY NOT NULL REFERENCES core_content_entries(entry_id) ON DELETE CASCADE,
 mark TEXT NOT NULL,
 gram_count INTEGER NOT NULL CHECK(gram_count>0)
) STRICT, WITHOUT ROWID;
CREATE TABLE core_title_index_postings (
 gram TEXT NOT NULL,
 entry_id TEXT NOT NULL REFERENCES core_title_index_state(entry_id) ON DELETE CASCADE,
 PRIMARY KEY(gram,entry_id)
) STRICT, WITHOUT ROWID;
CREATE INDEX core_title_index_postings_entry ON core_title_index_postings(entry_id,gram);

-- Missing state means unindexed, never "no matches". Invalidation, including
-- direct SQL writers and restore paths, is atomic with the source mutation.
CREATE TRIGGER core_title_index_entry_changed AFTER UPDATE OF title ON core_content_entries
WHEN OLD.title<>NEW.title
BEGIN DELETE FROM core_title_index_state WHERE entry_id=NEW.entry_id; END;
CREATE TRIGGER core_title_index_translation_insert AFTER INSERT ON core_content_translations
WHEN NEW.entry_id IS NOT NULL
BEGIN DELETE FROM core_title_index_state WHERE entry_id=NEW.entry_id; END;
CREATE TRIGGER core_title_index_translation_update AFTER UPDATE OF title ON core_content_translations
WHEN NEW.entry_id IS NOT NULL AND OLD.title<>NEW.title
BEGIN DELETE FROM core_title_index_state WHERE entry_id=NEW.entry_id; END;
CREATE TRIGGER core_title_index_translation_delete AFTER DELETE ON core_content_translations
WHEN OLD.entry_id IS NOT NULL
BEGIN DELETE FROM core_title_index_state WHERE entry_id=OLD.entry_id; END;

-- A posting changed outside the complete rebuild invalidates readiness.
-- Rebuilds insert under an empty marker, then publish the current marker
-- only after all postings have been written and verified.
CREATE TRIGGER core_title_index_posting_insert AFTER INSERT ON core_title_index_postings
BEGIN UPDATE core_title_index_state SET mark='' WHERE entry_id=NEW.entry_id AND mark<>''; END;
CREATE TRIGGER core_title_index_posting_delete AFTER DELETE ON core_title_index_postings
BEGIN UPDATE core_title_index_state SET mark='' WHERE entry_id=OLD.entry_id AND mark<>''; END;
CREATE TRIGGER core_title_index_posting_update AFTER UPDATE ON core_title_index_postings
BEGIN UPDATE core_title_index_state SET mark='' WHERE entry_id IN (OLD.entry_id,NEW.entry_id) AND mark<>''; END;
