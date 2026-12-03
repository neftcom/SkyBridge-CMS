-- Schema 41: persist every U2.1 managed instance without altering records,
-- grants, routes, block revisions or data definitions.
DROP TRIGGER core_site_section_block;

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
     OR json_extract(NEW.config_json,'$.type') IS NOT json_extract(OLD.config_json,'$.type')
     OR json_extract(NEW.config_json,'$.set') IS NOT json_extract(OLD.config_json,'$.set')))
BEGIN SELECT RAISE(ABORT,'Managed placement definition is immutable'); END;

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

INSERT INTO core_site_instances(block_id,page_uid)
SELECT block_id,page_uid FROM (
-- BEGIN SCHEMA 40 MEMBERSHIP
SELECT s.page_uid,s.preset,s.block_id AS primary_id,ib.id AS block_id,ib.revision,
        ib.config_json,ib.position,ib.enabled,it.type_key,it.enabled AS type_enabled,ia.visibility,
        json_extract(ib.config_json,'$.set') AS set_key
        FROM core_site_sections s CROSS JOIN core_page_blocks ib JOIN core_content_types it ON it.type_key=json_extract(ib.config_json,'$.type')
        JOIN core_content_access ia ON ia.type_key=it.type_key WHERE ib.page_uid=s.page_uid AND ib.module_id='@content' AND
        (ib.id=s.block_id OR (s.preset IN ('forum') AND ib.id<>s.block_id
        AND json_extract(ib.config_json,'$.view') IN ('forum')
        AND it.type_key<>s.type_key AND json_extract(ib.config_json,'$.set')<>s.set_key
        AND EXISTS(SELECT 1 FROM core_content_sets g WHERE g.set_key=json_extract(ib.config_json,'$.set') AND g.kind='catalog')
        AND NOT EXISTS(SELECT 1 FROM core_site_sections other WHERE other.type_key=it.type_key OR other.set_key=json_extract(ib.config_json,'$.set'))))
-- END SCHEMA 40 MEMBERSHIP
);

-- A damaged source primary must not silently disappear. This assertion
-- belongs only to the transaction, not to the persistent schema.
CREATE TEMP TABLE u2_membership_check(missing_primary INTEGER NOT NULL CHECK(missing_primary=0)) STRICT;
INSERT INTO u2_membership_check
SELECT count(*) FROM core_site_sections s
WHERE NOT EXISTS(SELECT 1 FROM core_site_instances i WHERE i.block_id=s.block_id);
DROP TABLE u2_membership_check;
