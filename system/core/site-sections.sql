-- A section owns a page and a core content placement. Routes use the existing
-- page and host tables; records remain in the common content tables.
CREATE TABLE core_site_sections (
 page_uid TEXT PRIMARY KEY REFERENCES core_pages(uid) ON DELETE RESTRICT,
 block_id INTEGER NOT NULL UNIQUE REFERENCES core_page_blocks(id) ON DELETE RESTRICT,
 preset TEXT NOT NULL,
 type_key TEXT NOT NULL UNIQUE REFERENCES core_content_types(type_key) ON DELETE RESTRICT,
 set_key TEXT NOT NULL UNIQUE REFERENCES core_content_sets(set_key) ON DELETE RESTRICT,
 host_origin TEXT UNIQUE REFERENCES core_site_hosts(origin) ON DELETE RESTRICT
) STRICT, WITHOUT ROWID;
CREATE TRIGGER core_site_section_insert BEFORE INSERT ON core_site_sections
WHEN NOT EXISTS(SELECT 1 FROM core_page_blocks WHERE id=NEW.block_id AND page_uid=NEW.page_uid AND module_id='@content' AND json_valid(config_json) AND json_extract(config_json,'$.type')=NEW.type_key AND json_extract(config_json,'$.set')=NEW.set_key)
 OR (NEW.host_origin IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core_site_hosts WHERE origin=NEW.host_origin AND home_uid=NEW.page_uid))
BEGIN SELECT RAISE(ABORT,'Invalid site section placement'); END;
CREATE TRIGGER core_site_section_identity BEFORE UPDATE OF page_uid,block_id,preset,type_key,set_key ON core_site_sections
WHEN OLD.page_uid<>NEW.page_uid OR OLD.block_id<>NEW.block_id OR OLD.preset<>NEW.preset OR OLD.type_key<>NEW.type_key OR OLD.set_key<>NEW.set_key
BEGIN SELECT RAISE(ABORT,'Section identity is immutable'); END;
CREATE TRIGGER core_site_section_host BEFORE UPDATE OF host_origin ON core_site_sections
WHEN NEW.host_origin IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core_site_hosts WHERE origin=NEW.host_origin AND home_uid=NEW.page_uid)
BEGIN SELECT RAISE(ABORT,'Host must use the section homepage'); END;
CREATE TRIGGER core_site_section_host_home BEFORE UPDATE OF home_uid ON core_site_hosts
WHEN EXISTS(SELECT 1 FROM core_site_sections WHERE host_origin=OLD.origin AND page_uid<>NEW.home_uid)
BEGIN SELECT RAISE(ABORT,'Use site builder for managed hosts'); END;
CREATE TRIGGER core_site_section_block BEFORE UPDATE OF page_uid,module_id,config_json ON core_page_blocks
WHEN EXISTS(SELECT 1 FROM core_site_sections s WHERE s.block_id=OLD.id AND
    (NEW.page_uid<>s.page_uid OR NEW.module_id<>'@content' OR NOT json_valid(NEW.config_json)
     OR json_extract(NEW.config_json,'$.type') IS NOT s.type_key OR json_extract(NEW.config_json,'$.set') IS NOT s.set_key))
BEGIN SELECT RAISE(ABORT,'Section block identity is immutable'); END;
