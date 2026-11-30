-- A parameter defines a reusable semantic identity and value kind.
-- A type field binds it to local captions, visibility, validation and ordering.
CREATE TABLE core_content_parameters (
 parameter_key TEXT PRIMARY KEY NOT NULL CHECK(length(parameter_key)=34 AND substr(parameter_key,1,2)='p-' AND substr(parameter_key,3) NOT GLOB '*[^0-9a-f]*'),
 suggested_key TEXT NOT NULL CHECK(length(suggested_key) BETWEEN 1 AND 63 AND substr(suggested_key,1,1) GLOB '[a-z]' AND suggested_key NOT GLOB '*[^a-z0-9_-]*'),
 title TEXT NOT NULL,
 title_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(title_i18n) AND json_type(title_i18n)='object'),
 field_type TEXT NOT NULL CHECK(field_type IN ('text','textarea','number','date','boolean','url','email','file','image','reference','references','choice','choices'))
) STRICT;
ALTER TABLE core_content_fields ADD COLUMN parameter_key TEXT REFERENCES core_content_parameters(parameter_key) ON DELETE RESTRICT;
-- Share only identical existing definitions, not merely similarly named fields.
-- Reference and choice semantics remain local; do not infer their equivalence.
CREATE TEMP TABLE cms_parameter_seed AS
 SELECT d.*,CASE WHEN d.field_key='image' AND d.field_type='image' AND EXISTS(
 SELECT 1 FROM core_content_fields f WHERE f.type_key='gallery' AND f.field_key=d.field_key AND f.field_type=d.field_type
 AND f.title=d.title AND f.title_i18n=d.title_i18n) THEN 'p-00000000000000000000000000000001'
 ELSE 'p-'||lower(hex(randomblob(16))) END AS parameter_key
 FROM (SELECT field_key,title,title_i18n,field_type,
 CASE WHEN field_type IN ('reference','references','choice','choices') THEN type_key ELSE '' END AS scope
 FROM core_content_fields GROUP BY field_key,title,title_i18n,field_type,scope) d;
INSERT INTO core_content_parameters(parameter_key,suggested_key,title,title_i18n,field_type)
 SELECT parameter_key,field_key,title,title_i18n,field_type FROM cms_parameter_seed;
UPDATE core_content_fields AS f SET parameter_key=(SELECT s.parameter_key FROM cms_parameter_seed s
 WHERE s.field_key=f.field_key AND s.title=f.title AND s.title_i18n=f.title_i18n AND s.field_type=f.field_type
 AND s.scope=CASE WHEN f.field_type IN ('reference','references','choice','choices') THEN f.type_key ELSE '' END);
DROP TABLE cms_parameter_seed;
CREATE UNIQUE INDEX core_content_field_parameter ON core_content_fields(type_key,parameter_key);
CREATE INDEX core_content_parameter_uses ON core_content_fields(parameter_key,type_key);
-- New independent fields register a parameter as part of the same statement.
-- An explicit binding reuses the existing definition, never its access policy.
CREATE TRIGGER core_content_parameter_register AFTER INSERT ON core_content_fields
WHEN NEW.parameter_key IS NULL
BEGIN
 INSERT INTO core_content_parameters(parameter_key,suggested_key,title,title_i18n,field_type)
 VALUES('p-'||lower(hex(randomblob(16))),NEW.field_key,NEW.title,NEW.title_i18n,NEW.field_type);
 UPDATE core_content_fields SET parameter_key=(SELECT parameter_key FROM core_content_parameters WHERE rowid=last_insert_rowid())
 WHERE type_key=NEW.type_key AND field_key=NEW.field_key;
END;
CREATE TRIGGER core_content_parameter_bind BEFORE INSERT ON core_content_fields
WHEN NEW.parameter_key IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core_content_parameters p WHERE p.parameter_key=NEW.parameter_key AND p.field_type=NEW.field_type)
BEGIN SELECT RAISE(ABORT,'Invalid parameter binding'); END;
CREATE TRIGGER core_content_parameter_binding_identity BEFORE UPDATE OF parameter_key,field_type ON core_content_fields
WHEN NEW.parameter_key IS NULL OR (OLD.parameter_key IS NOT NULL AND OLD.parameter_key IS NOT NEW.parameter_key)
 OR NOT EXISTS(SELECT 1 FROM core_content_parameters p WHERE p.parameter_key=NEW.parameter_key AND p.field_type=NEW.field_type)
BEGIN SELECT RAISE(ABORT,'Parameter identity and kind are immutable'); END;
CREATE TRIGGER core_content_parameter_identity BEFORE UPDATE OF parameter_key,field_type ON core_content_parameters
WHEN OLD.parameter_key<>NEW.parameter_key OR OLD.field_type<>NEW.field_type
BEGIN SELECT RAISE(ABORT,'Parameter identity and kind are immutable'); END;
