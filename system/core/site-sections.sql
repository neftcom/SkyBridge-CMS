CREATE TABLE core_site_sections (
 page_uid TEXT PRIMARY KEY REFERENCES core_pages(uid) ON DELETE RESTRICT,
 block_id INTEGER NOT NULL UNIQUE REFERENCES core_page_blocks(id) ON DELETE RESTRICT,
 preset TEXT NOT NULL,
 type_key TEXT NOT NULL REFERENCES core_content_types(type_key) ON DELETE RESTRICT,
 set_key TEXT NOT NULL REFERENCES core_content_sets(set_key) ON DELETE RESTRICT,
 host_origin TEXT REFERENCES core_site_hosts(origin) ON DELETE RESTRICT,
 route_path TEXT NOT NULL CHECK(substr(route_path,1,1)='/' AND instr(route_path,'//')=0 AND (route_path='/' OR substr(route_path,-1)<>'/')),
 CHECK(host_origin IS NOT NULL OR route_path<>'/')
) STRICT, WITHOUT ROWID;

CREATE UNIQUE INDEX core_site_section_address ON core_site_sections(coalesce(host_origin,''),route_path);
-- Route ownership is unique; source definitions are reusable.
CREATE INDEX core_site_section_type ON core_site_sections(type_key);
CREATE INDEX core_site_section_set ON core_site_sections(set_key);
CREATE INDEX core_page_blocks_content_type ON core_page_blocks(CASE WHEN json_valid(config_json) THEN json_extract(config_json,'$.type') END) WHERE module_id='@content';

CREATE TRIGGER core_site_section_insert BEFORE INSERT ON core_site_sections
WHEN NOT EXISTS(SELECT 1 FROM core_page_blocks WHERE id=NEW.block_id AND page_uid=NEW.page_uid AND module_id='@content' AND json_valid(config_json) AND json_extract(config_json,'$.type')=NEW.type_key AND json_extract(config_json,'$.set')=NEW.set_key)
 OR (NEW.host_origin IS NOT NULL AND NEW.route_path='/' AND NOT EXISTS(SELECT 1 FROM core_site_hosts WHERE origin=NEW.host_origin AND home_uid=NEW.page_uid))
 OR (NEW.host_origin IS NULL AND EXISTS(SELECT 1 FROM core_pages p WHERE p.uid<>NEW.page_uid AND '/'||p.slug=NEW.route_path COLLATE NOCASE AND NOT EXISTS(SELECT 1 FROM core_site_sections WHERE page_uid=p.uid)))
BEGIN SELECT RAISE(ABORT,'Invalid site section placement'); END;

CREATE TRIGGER core_site_section_identity BEFORE UPDATE OF page_uid,block_id,preset,type_key,set_key ON core_site_sections
WHEN OLD.page_uid<>NEW.page_uid OR OLD.block_id<>NEW.block_id OR OLD.preset<>NEW.preset
 OR NOT EXISTS(SELECT 1 FROM core_page_blocks b WHERE b.id=NEW.block_id AND b.page_uid=NEW.page_uid
     AND b.module_id='@content' AND json_extract(b.config_json,'$.type')=NEW.type_key AND json_extract(b.config_json,'$.set')=NEW.set_key)
BEGIN SELECT RAISE(ABORT,'Invalid section identity or source projection'); END;

CREATE TRIGGER core_site_section_host BEFORE UPDATE OF host_origin,route_path ON core_site_sections
WHEN (NEW.host_origin IS NOT NULL AND NEW.route_path='/' AND NOT EXISTS(SELECT 1 FROM core_site_hosts WHERE origin=NEW.host_origin AND home_uid=NEW.page_uid))
 OR (NEW.host_origin IS NULL AND EXISTS(SELECT 1 FROM core_pages p WHERE p.uid<>NEW.page_uid AND '/'||p.slug=NEW.route_path COLLATE NOCASE AND NOT EXISTS(SELECT 1 FROM core_site_sections WHERE page_uid=p.uid)))
BEGIN SELECT RAISE(ABORT,'Invalid section address'); END;

CREATE TRIGGER core_site_section_host_home BEFORE UPDATE OF home_uid ON core_site_hosts
WHEN EXISTS(SELECT 1 FROM core_site_sections WHERE host_origin=OLD.origin AND route_path='/' AND page_uid IS NOT NEW.home_uid)
BEGIN SELECT RAISE(ABORT,'Use site builder for managed root'); END;

-- Explicit managed membership. The primary block is also registered here;
-- core_site_sections.block_id identifies the routing anchor only.
CREATE TABLE core_site_instances (
 block_id INTEGER PRIMARY KEY REFERENCES core_page_blocks(id) ON DELETE CASCADE,
 page_uid TEXT NOT NULL REFERENCES core_site_sections(page_uid) DEFERRABLE INITIALLY DEFERRED
) STRICT, WITHOUT ROWID;

CREATE INDEX core_site_instances_page ON core_site_instances(page_uid,block_id);

CREATE TRIGGER core_site_instance_insert BEFORE INSERT ON core_site_instances
WHEN NOT EXISTS(SELECT 1 FROM core_page_blocks b JOIN core_site_sections s ON s.page_uid=b.page_uid
    JOIN core_content_types t ON t.type_key=json_extract(b.config_json,'$.type')
    JOIN core_content_sets g ON g.set_key=json_extract(b.config_json,'$.set')
    WHERE b.id=NEW.block_id AND b.page_uid=NEW.page_uid AND b.module_id='@content')
BEGIN SELECT RAISE(ABORT,'Invalid managed placement'); END;

CREATE TRIGGER core_site_instance_identity BEFORE UPDATE ON core_site_instances
WHEN OLD.block_id<>NEW.block_id OR OLD.page_uid<>NEW.page_uid
BEGIN SELECT RAISE(ABORT,'Managed placement identity is immutable'); END;

CREATE TRIGGER core_site_instance_primary AFTER INSERT ON core_site_sections
BEGIN
    INSERT INTO core_site_instances(block_id,page_uid) VALUES(NEW.block_id,NEW.page_uid)
    ON CONFLICT(block_id) DO NOTHING;
END;

CREATE TRIGGER core_site_instance_primary_delete BEFORE DELETE ON core_site_instances
WHEN EXISTS(SELECT 1 FROM core_site_sections WHERE block_id=OLD.block_id)
BEGIN SELECT RAISE(ABORT,'Primary placement must remain registered'); END;

CREATE TRIGGER core_site_instance_block BEFORE UPDATE OF page_uid,module_id,config_json ON core_page_blocks
WHEN EXISTS(SELECT 1 FROM core_site_instances i WHERE i.block_id=OLD.id AND
    (NEW.page_uid<>i.page_uid OR NEW.module_id<>'@content' OR NOT json_valid(NEW.config_json)
     OR ((json_extract(NEW.config_json,'$.type') IS NOT json_extract(OLD.config_json,'$.type')
       OR json_extract(NEW.config_json,'$.set') IS NOT json_extract(OLD.config_json,'$.set'))
      AND (NEW.revision<>OLD.revision+1 OR NEW.scope_key=OLD.scope_key
       OR length(NEW.scope_key)<>64 OR NEW.scope_key GLOB '*[^0-9a-f]*'
       OR NEW.position<>OLD.position OR NEW.enabled<>OLD.enabled
       OR coalesce(json_extract(NEW.config_json,'$.entry'),'')<>''
       OR coalesce(json_extract(NEW.config_json,'$.view'),'') IN ('','component','form')
       OR NOT EXISTS(SELECT 1 FROM core_content_types WHERE type_key=json_extract(NEW.config_json,'$.type') AND enabled=1)
       OR NOT EXISTS(SELECT 1 FROM core_content_sets WHERE set_key=json_extract(NEW.config_json,'$.set') AND kind='catalog')))))
BEGIN SELECT RAISE(ABORT,'Invalid managed placement update'); END;

-- The registered block owns the selection. Its route row mirrors the primary
-- source in the same statement; secondary source changes never change it.
CREATE TRIGGER core_site_instance_source_sync AFTER UPDATE OF config_json ON core_page_blocks
WHEN EXISTS(SELECT 1 FROM core_site_sections WHERE block_id=NEW.id)
 AND (json_extract(NEW.config_json,'$.type') IS NOT json_extract(OLD.config_json,'$.type')
 OR json_extract(NEW.config_json,'$.set') IS NOT json_extract(OLD.config_json,'$.set'))
BEGIN
 UPDATE core_site_sections SET type_key=json_extract(NEW.config_json,'$.type'),set_key=json_extract(NEW.config_json,'$.set') WHERE block_id=NEW.id;
END;

CREATE TRIGGER core_site_instance_type_delete BEFORE DELETE ON core_content_types
WHEN EXISTS(SELECT 1 FROM core_site_instances i JOIN core_page_blocks b ON b.id=i.block_id WHERE json_extract(b.config_json,'$.type')=OLD.type_key)
BEGIN SELECT RAISE(ABORT,'Material type is used by a managed placement'); END;

CREATE TRIGGER core_site_instance_type_key BEFORE UPDATE OF type_key ON core_content_types
WHEN OLD.type_key<>NEW.type_key AND EXISTS(SELECT 1 FROM core_site_instances i JOIN core_page_blocks b ON b.id=i.block_id WHERE json_extract(b.config_json,'$.type')=OLD.type_key)
BEGIN SELECT RAISE(ABORT,'Material type is used by a managed placement'); END;

CREATE TRIGGER core_site_instance_set_delete BEFORE DELETE ON core_content_sets
WHEN EXISTS(SELECT 1 FROM core_site_instances i JOIN core_page_blocks b ON b.id=i.block_id WHERE json_extract(b.config_json,'$.set')=OLD.set_key)
BEGIN SELECT RAISE(ABORT,'Catalog is used by a managed placement'); END;

CREATE TRIGGER core_site_instance_set_key BEFORE UPDATE OF set_key ON core_content_sets
WHEN OLD.set_key<>NEW.set_key AND EXISTS(SELECT 1 FROM core_site_instances i JOIN core_page_blocks b ON b.id=i.block_id WHERE json_extract(b.config_json,'$.set')=OLD.set_key)
BEGIN SELECT RAISE(ABORT,'Catalog is used by a managed placement'); END;
