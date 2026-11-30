-- A field binding defines independent root and reply author input.
ALTER TABLE core_content_fields ADD COLUMN reply_input INTEGER NOT NULL DEFAULT 0
 CHECK(reply_input IN (0,1,2) AND (reply_input=0 OR (public=1 AND field_type NOT IN ('file','image','reference','references'))));
DROP TRIGGER core_content_reply_no_value;
DROP TRIGGER core_content_reply_no_value_update;
DROP TRIGGER core_content_reply_no_choice;
-- Values remain restorable even if input is disabled or archived later.
-- Media/reference authoring still requires the separate authorized picker.
CREATE TRIGGER core_content_reply_value_insert BEFORE INSERT ON core_content_values
WHEN EXISTS(SELECT 1 FROM core_content_entries e JOIN core_content_fields f ON f.type_key=NEW.type_key AND f.field_key=NEW.field_key
 WHERE e.entry_id=NEW.entry_id AND e.thread_id IS NOT NULL AND f.field_type IN ('file','image'))
BEGIN SELECT RAISE(ABORT,'Reply media requires an authorized attachment operation'); END;
CREATE TRIGGER core_content_reply_value_update BEFORE UPDATE ON core_content_values
WHEN EXISTS(SELECT 1 FROM core_content_entries e JOIN core_content_fields f ON f.type_key=NEW.type_key AND f.field_key=NEW.field_key
 WHERE e.entry_id=NEW.entry_id AND e.thread_id IS NOT NULL AND f.field_type IN ('file','image'))
BEGIN SELECT RAISE(ABORT,'Reply media requires an authorized attachment operation'); END;
