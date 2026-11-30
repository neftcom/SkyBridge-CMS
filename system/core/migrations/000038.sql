-- Author input can reference existing public materials and public library files.
-- Keep field identities and all values; change only the two input declarations.
CREATE TEMP TABLE author_modes AS SELECT type_key,field_key,author_input,reply_input FROM core_content_fields;
ALTER TABLE core_content_fields DROP COLUMN author_input;
ALTER TABLE core_content_fields DROP COLUMN reply_input;
ALTER TABLE core_content_fields ADD COLUMN author_input INTEGER NOT NULL DEFAULT 0 CHECK(author_input IN (0,1) AND author_input<=public);
ALTER TABLE core_content_fields ADD COLUMN reply_input INTEGER NOT NULL DEFAULT 0 CHECK(reply_input IN (0,1,2) AND (reply_input=0 OR public=1));
UPDATE core_content_fields SET author_input=(SELECT m.author_input FROM author_modes m WHERE m.type_key=core_content_fields.type_key AND m.field_key=core_content_fields.field_key),
 reply_input=(SELECT m.reply_input FROM author_modes m WHERE m.type_key=core_content_fields.type_key AND m.field_key=core_content_fields.field_key);
DROP TABLE author_modes;
UPDATE core_content_types SET revision=revision+1;
-- Replies own normal typed values and outgoing links, but are never link targets.
DROP TRIGGER core_content_reply_no_link;
CREATE TRIGGER core_content_reply_no_link BEFORE INSERT ON core_content_links
WHEN EXISTS(SELECT 1 FROM core_content_entries WHERE entry_id=NEW.target_id AND thread_id IS NOT NULL)
BEGIN SELECT RAISE(ABORT,'Use thread relationships for reply targets'); END;
DROP TRIGGER core_content_reply_value_insert;
DROP TRIGGER core_content_reply_value_update;
