ALTER TABLE core_catalogs ADD COLUMN title_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(title_i18n) AND json_type(title_i18n)='object');
CREATE TABLE core_material_categories (
 category_key TEXT PRIMARY KEY,
 parent_key TEXT REFERENCES core_material_categories(category_key) ON DELETE RESTRICT,
 title TEXT NOT NULL,
 title_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(title_i18n) AND json_type(title_i18n)='object'),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 CHECK(parent_key IS NULL OR parent_key<>category_key)
) STRICT, WITHOUT ROWID;
CREATE INDEX core_material_category_parent ON core_material_categories(parent_key,category_key);
CREATE TABLE core_material_category_links (
 category_key TEXT NOT NULL REFERENCES core_material_categories(category_key) ON DELETE RESTRICT,
 space TEXT NOT NULL,
 record_key TEXT NOT NULL CHECK(record_key='list.dat'),
 item_id TEXT NOT NULL,
 PRIMARY KEY(category_key,item_id),
 FOREIGN KEY(space,record_key,item_id) REFERENCES core_record_rows(space,record_key,item_id) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;
CREATE INDEX core_material_categories_by_item ON core_material_category_links(item_id,category_key);
CREATE TABLE core_material_fields (
 field_key TEXT PRIMARY KEY,
 title TEXT NOT NULL,
 title_i18n TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(title_i18n) AND json_type(title_i18n)='object'),
 field_type TEXT NOT NULL CHECK(field_type IN ('text','textarea','number','date','boolean','url','email')),
 public INTEGER NOT NULL DEFAULT 0 CHECK(public IN (0,1)),
 filterable INTEGER NOT NULL DEFAULT 0 CHECK(filterable IN (0,1) AND filterable<=public),
 archived INTEGER NOT NULL DEFAULT 0 CHECK(archived IN (0,1)),
 position INTEGER NOT NULL DEFAULT 0 CHECK(position>=0),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0)
) STRICT, WITHOUT ROWID;
CREATE TABLE core_material_values (
 field_key TEXT NOT NULL REFERENCES core_material_fields(field_key) ON DELETE RESTRICT,
 space TEXT NOT NULL,
 record_key TEXT NOT NULL CHECK(record_key='list.dat'),
 item_id TEXT NOT NULL,
 value TEXT NOT NULL CHECK(value<>''),
 PRIMARY KEY(field_key,item_id),
 FOREIGN KEY(space,record_key,item_id) REFERENCES core_record_rows(space,record_key,item_id) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;
CREATE INDEX core_material_values_by_item ON core_material_values(item_id,field_key);
