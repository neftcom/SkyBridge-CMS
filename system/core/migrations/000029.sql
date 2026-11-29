-- Canonical virtual address: (origin, route_path). Internal page slug is independent.
DROP TRIGGER core_content_page_attach;
DROP TRIGGER core_content_page_section;
DROP TRIGGER core_site_section_insert;
DROP TRIGGER core_site_section_identity;
DROP TRIGGER core_site_section_host;
DROP TRIGGER core_site_section_host_home;
DROP TRIGGER core_site_section_block;
CREATE TEMP TABLE cms_route_stage AS
 SELECT s.*,CASE WHEN s.host_origin IS NULL THEN '/'||p.slug ELSE '/' END AS route_path
 FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid;
DROP TABLE core_site_sections;
CREATE TABLE cms_route_hosts_next (
 origin TEXT PRIMARY KEY,
 locale TEXT NOT NULL CHECK(instr(locale,char(0))=0 AND locale NOT GLOB '*[^a-z0-9-]*' AND (locale GLOB '[a-z][a-z]' OR locale GLOB '[a-z][a-z][a-z]' OR locale GLOB '[a-z][a-z]-*' OR locale GLOB '[a-z][a-z][a-z]-*') AND substr(locale,-1)<>'-' AND locale NOT GLOB '*--*' AND locale NOT GLOB '*-?-*' AND locale NOT GLOB '*-?' AND locale NOT GLOB '*-[a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9][a-z0-9]*'),
 home_uid TEXT REFERENCES core_pages(uid) ON DELETE RESTRICT,
 revision INTEGER NOT NULL DEFAULT 1
) STRICT;
INSERT INTO cms_route_hosts_next SELECT origin,locale,home_uid,revision FROM core_site_hosts;
DROP TABLE core_site_hosts;
ALTER TABLE cms_route_hosts_next RENAME TO core_site_hosts;
CREATE TABLE core_site_sections (
 page_uid TEXT PRIMARY KEY REFERENCES core_pages(uid) ON DELETE RESTRICT,
 block_id INTEGER NOT NULL UNIQUE REFERENCES core_page_blocks(id) ON DELETE RESTRICT,
 preset TEXT NOT NULL,
 type_key TEXT NOT NULL UNIQUE REFERENCES core_content_types(type_key) ON DELETE RESTRICT,
 set_key TEXT NOT NULL UNIQUE REFERENCES core_content_sets(set_key) ON DELETE RESTRICT,
 host_origin TEXT REFERENCES core_site_hosts(origin) ON DELETE RESTRICT,
 route_path TEXT NOT NULL CHECK(substr(route_path,1,1)='/' AND instr(route_path,'//')=0 AND (route_path='/' OR substr(route_path,-1)<>'/')),
 CHECK(host_origin IS NOT NULL OR route_path<>'/')
) STRICT, WITHOUT ROWID;
INSERT INTO core_site_sections SELECT page_uid,block_id,preset,type_key,set_key,host_origin,route_path FROM cms_route_stage;
DROP TABLE cms_route_stage;
CREATE UNIQUE INDEX core_site_section_address ON core_site_sections(coalesce(host_origin,''),route_path);
CREATE TRIGGER core_site_section_insert BEFORE INSERT ON core_site_sections
WHEN NOT EXISTS(SELECT 1 FROM core_page_blocks WHERE id=NEW.block_id AND page_uid=NEW.page_uid AND module_id='@content' AND json_valid(config_json) AND json_extract(config_json,'$.type')=NEW.type_key AND json_extract(config_json,'$.set')=NEW.set_key)
 OR (NEW.host_origin IS NOT NULL AND NEW.route_path='/' AND NOT EXISTS(SELECT 1 FROM core_site_hosts WHERE origin=NEW.host_origin AND home_uid=NEW.page_uid))
 OR (NEW.host_origin IS NULL AND EXISTS(SELECT 1 FROM core_pages p WHERE p.uid<>NEW.page_uid AND '/'||p.slug=NEW.route_path COLLATE NOCASE AND NOT EXISTS(SELECT 1 FROM core_site_sections WHERE page_uid=p.uid)))
BEGIN SELECT RAISE(ABORT,'Invalid site section placement'); END;
CREATE TRIGGER core_site_section_identity BEFORE UPDATE OF page_uid,block_id,preset,type_key,set_key ON core_site_sections
WHEN OLD.page_uid<>NEW.page_uid OR OLD.block_id<>NEW.block_id OR OLD.preset<>NEW.preset OR OLD.type_key<>NEW.type_key OR OLD.set_key<>NEW.set_key
BEGIN SELECT RAISE(ABORT,'Section identity is immutable'); END;
CREATE TRIGGER core_site_section_host BEFORE UPDATE OF host_origin,route_path ON core_site_sections
WHEN (NEW.host_origin IS NOT NULL AND NEW.route_path='/' AND NOT EXISTS(SELECT 1 FROM core_site_hosts WHERE origin=NEW.host_origin AND home_uid=NEW.page_uid))
 OR (NEW.host_origin IS NULL AND EXISTS(SELECT 1 FROM core_pages p WHERE p.uid<>NEW.page_uid AND '/'||p.slug=NEW.route_path COLLATE NOCASE AND NOT EXISTS(SELECT 1 FROM core_site_sections WHERE page_uid=p.uid)))
BEGIN SELECT RAISE(ABORT,'Invalid section address'); END;
CREATE TRIGGER core_site_section_host_home BEFORE UPDATE OF home_uid ON core_site_hosts
WHEN EXISTS(SELECT 1 FROM core_site_sections WHERE host_origin=OLD.origin AND route_path='/' AND page_uid IS NOT NEW.home_uid)
BEGIN SELECT RAISE(ABORT,'Use site builder for managed root'); END;
CREATE TRIGGER core_site_section_block BEFORE UPDATE OF page_uid,module_id,config_json ON core_page_blocks
WHEN EXISTS(SELECT 1 FROM core_site_sections s WHERE s.block_id=OLD.id AND
    (NEW.page_uid<>s.page_uid OR NEW.module_id<>'@content' OR NOT json_valid(NEW.config_json)
     OR json_extract(NEW.config_json,'$.type') IS NOT s.type_key OR json_extract(NEW.config_json,'$.set') IS NOT s.set_key))
BEGIN SELECT RAISE(ABORT,'Section block identity is immutable'); END;
CREATE TRIGGER core_site_section_page_slug_insert BEFORE INSERT ON core_pages
WHEN EXISTS(SELECT 1 FROM core_site_sections WHERE host_origin IS NULL AND route_path='/'||NEW.slug COLLATE NOCASE)
BEGIN SELECT RAISE(ABORT,'Public address already assigned to a section'); END;
CREATE TRIGGER core_site_section_page_slug_update BEFORE UPDATE OF slug ON core_pages
WHEN OLD.slug<>NEW.slug AND EXISTS(SELECT 1 FROM core_site_sections WHERE host_origin IS NULL AND page_uid<>NEW.uid AND route_path='/'||NEW.slug COLLATE NOCASE)
BEGIN SELECT RAISE(ABORT,'Public address already assigned to a section'); END;
CREATE TRIGGER core_content_page_attach BEFORE INSERT ON core_content_pages
WHEN NOT EXISTS(
 SELECT 1 FROM core_pages p WHERE p.uid=NEW.page_uid AND p.module='no/module'
 AND p.name='' AND p.title='' AND p.description=''
 AND json_extract(p.body_json,'$.source_html')='' AND json_extract(p.body_json,'$.page_view')='simple'
 AND json_array_length(p.body_json,'$.layout')=0 AND json_array_length(p.body_json,'$.page_blocks')=0
 AND json_extract(p.body_json,'$.summary')=''
 AND NOT EXISTS(SELECT 1 FROM core_site_sections s WHERE s.page_uid=p.uid)
 AND NOT EXISTS(SELECT 1 FROM core_page_translations tr WHERE tr.page_uid=p.uid)
)
BEGIN SELECT RAISE(ABORT,'Typed pages cannot own a second content record'); END;
CREATE TRIGGER core_content_page_section BEFORE INSERT ON core_site_sections
WHEN EXISTS(SELECT 1 FROM core_content_pages WHERE page_uid=NEW.page_uid)
BEGIN SELECT RAISE(ABORT,'A section landing page and a typed page have different identities'); END;
