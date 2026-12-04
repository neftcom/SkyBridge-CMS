CREATE TABLE core_content_role_templates (
 role_key TEXT PRIMARY KEY,
 title TEXT NOT NULL,
 permissions INTEGER NOT NULL CHECK(permissions BETWEEN 0 AND 63),
 CHECK(role_key<>'blocked' OR permissions=0),
 CHECK(role_key NOT IN ('member','reader') OR (permissions&28)=0)
) STRICT, WITHOUT ROWID;

CREATE TABLE core_content_access (
 type_key TEXT PRIMARY KEY REFERENCES core_content_types(type_key) ON DELETE CASCADE,
 visibility TEXT NOT NULL DEFAULT 'public' CHECK(visibility IN ('public','registered','assigned')),
 default_role TEXT NOT NULL DEFAULT 'member' CHECK(default_role IN ('reader','member','blocked')),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0)
) STRICT, WITHOUT ROWID;

CREATE TABLE core_content_roles (
 type_key TEXT NOT NULL REFERENCES core_content_access(type_key) ON DELETE CASCADE,
 role_key TEXT NOT NULL,
 title TEXT NOT NULL,
 permissions INTEGER NOT NULL CHECK(permissions BETWEEN 0 AND 63),
 CHECK(role_key<>'blocked' OR permissions=0),
 CHECK(role_key NOT IN ('member','reader') OR (permissions&28)=0),
 PRIMARY KEY(type_key,role_key)
) STRICT, WITHOUT ROWID;

CREATE TABLE core_content_account_roles (
 type_key TEXT NOT NULL,
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 role_key TEXT NOT NULL,
 PRIMARY KEY(type_key,account_id),
 FOREIGN KEY(type_key,role_key) REFERENCES core_content_roles(type_key,role_key) ON DELETE RESTRICT
) STRICT, WITHOUT ROWID;

CREATE TABLE core_content_group_roles (
 type_key TEXT NOT NULL,
 group_id TEXT NOT NULL REFERENCES core_groups(group_id) ON DELETE CASCADE,
 role_key TEXT NOT NULL,
 PRIMARY KEY(type_key,group_id),
 FOREIGN KEY(type_key,role_key) REFERENCES core_content_roles(type_key,role_key) ON DELETE RESTRICT
) STRICT, WITHOUT ROWID;

CREATE TABLE core_account_individual (
 account_id INTEGER PRIMARY KEY REFERENCES core_accounts(id) ON DELETE CASCADE
) STRICT;

CREATE TABLE core_account_individual_permissions (
 account_id INTEGER NOT NULL REFERENCES core_account_individual(account_id) ON DELETE CASCADE,
 permission TEXT NOT NULL CHECK(permission<>''),
 PRIMARY KEY(account_id,permission)
) STRICT, WITHOUT ROWID;

CREATE TABLE core_account_individual_scopes (
 account_id INTEGER NOT NULL REFERENCES core_account_individual(account_id) ON DELETE CASCADE,
 type_key TEXT NOT NULL REFERENCES core_content_access(type_key) ON DELETE CASCADE,
 permissions INTEGER NOT NULL CHECK(permissions BETWEEN 0 AND 63 AND (permissions=0 OR (permissions&32)<>0)),
 PRIMARY KEY(account_id,type_key)
) STRICT, WITHOUT ROWID;

CREATE INDEX core_content_account_roles_actor ON core_content_account_roles(account_id,type_key);

CREATE INDEX core_content_group_roles_group ON core_content_group_roles(group_id,type_key);

CREATE TRIGGER core_content_access_seed AFTER INSERT ON core_content_types
BEGIN
 INSERT INTO core_content_access(type_key) VALUES(NEW.type_key);
 INSERT INTO core_content_roles(type_key,role_key,title,permissions)
 SELECT NEW.type_key,role_key,title,permissions FROM core_content_role_templates;
END;

CREATE TRIGGER core_content_access_role_protect BEFORE DELETE ON core_content_roles
WHEN OLD.role_key IN ('reader','member','blocked') AND EXISTS(SELECT 1 FROM core_content_access WHERE type_key=OLD.type_key)
BEGIN SELECT RAISE(ABORT,'Default roles cannot be deleted'); END;

CREATE TRIGGER core_content_access_role_identity BEFORE UPDATE OF type_key,role_key ON core_content_roles
WHEN OLD.type_key<>NEW.type_key OR OLD.role_key<>NEW.role_key
BEGIN SELECT RAISE(ABORT,'Role identity is immutable'); END;

CREATE TRIGGER core_content_access_no_owner BEFORE INSERT ON core_content_account_roles
WHEN EXISTS(SELECT 1 FROM core_site_owner WHERE account_id=NEW.account_id)
BEGIN SELECT RAISE(ABORT,'The owner uses a separate session'); END;

CREATE TRIGGER core_content_access_no_owner_update BEFORE UPDATE OF account_id ON core_content_account_roles
WHEN EXISTS(SELECT 1 FROM core_site_owner WHERE account_id=NEW.account_id)
BEGIN SELECT RAISE(ABORT,'The owner uses a separate session'); END;

CREATE TRIGGER core_content_template_protect BEFORE DELETE ON core_content_role_templates
WHEN OLD.role_key IN ('reader','member','blocked')
BEGIN SELECT RAISE(ABORT,'Default role templates cannot be deleted'); END;

CREATE TRIGGER core_account_individual_no_owner BEFORE INSERT ON core_account_individual
WHEN EXISTS(SELECT 1 FROM core_site_owner WHERE account_id=NEW.account_id)
BEGIN SELECT RAISE(ABORT,'Owner uses a separate session'); END;

CREATE TRIGGER core_account_individual_identity BEFORE UPDATE OF account_id ON core_account_individual
WHEN OLD.account_id<>NEW.account_id
BEGIN SELECT RAISE(ABORT,'Individual permission identity is immutable'); END;

INSERT INTO core_content_role_templates(role_key,title,permissions) VALUES('administrator','scope_administrator',63);

INSERT INTO core_content_role_templates(role_key,title,permissions) VALUES('blocked','scope_blocked',0);

INSERT INTO core_content_role_templates(role_key,title,permissions) VALUES('editor','scope_editor',39);

INSERT INTO core_content_role_templates(role_key,title,permissions) VALUES('member','scope_member',35);

INSERT INTO core_content_role_templates(role_key,title,permissions) VALUES('moderator','scope_moderator',43);

INSERT INTO core_content_role_templates(role_key,title,permissions) VALUES('reader','scope_reader',32);

-- Optional placement policy narrows the material policy. No local policy means
-- inheritance, including for all placements migrated from earlier schemas.
CREATE TABLE core_placement_access (
 block_id INTEGER PRIMARY KEY REFERENCES core_page_blocks(id) ON DELETE CASCADE,
 mode TEXT NOT NULL DEFAULT 'local' CHECK(mode IN ('inherit','local')),
 visibility TEXT NOT NULL DEFAULT 'assigned' CHECK(visibility IN ('public','registered','assigned')),
 default_role TEXT NOT NULL DEFAULT 'blocked' CHECK(default_role IN ('reader','member','blocked')),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0)
) STRICT, WITHOUT ROWID;

CREATE TABLE core_placement_roles (
 block_id INTEGER NOT NULL REFERENCES core_placement_access(block_id) ON DELETE CASCADE,
 role_key TEXT NOT NULL,
 title TEXT NOT NULL,
 permissions INTEGER NOT NULL CHECK(permissions BETWEEN 0 AND 63),
 CHECK(role_key<>'blocked' OR permissions=0),
 CHECK(role_key NOT IN ('member','reader') OR (permissions&28)=0),
 PRIMARY KEY(block_id,role_key)
) STRICT, WITHOUT ROWID;

CREATE TABLE core_placement_account_roles (
 block_id INTEGER NOT NULL,
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 role_key TEXT NOT NULL,
 PRIMARY KEY(block_id,account_id),
 FOREIGN KEY(block_id,role_key) REFERENCES core_placement_roles(block_id,role_key) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;

CREATE TABLE core_placement_group_roles (
 block_id INTEGER NOT NULL,
 group_id TEXT NOT NULL REFERENCES core_groups(group_id) ON DELETE CASCADE,
 role_key TEXT NOT NULL,
 PRIMARY KEY(block_id,group_id),
 FOREIGN KEY(block_id,role_key) REFERENCES core_placement_roles(block_id,role_key) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;

CREATE INDEX core_placement_account_roles_actor ON core_placement_account_roles(account_id,block_id);
CREATE INDEX core_placement_group_roles_group ON core_placement_group_roles(group_id,block_id);

CREATE TRIGGER core_placement_access_target BEFORE INSERT ON core_placement_access
WHEN NOT EXISTS(SELECT 1 FROM core_page_blocks WHERE id=NEW.block_id AND module_id='@content')
BEGIN SELECT RAISE(ABORT,'Invalid placement policy target'); END;

CREATE TRIGGER core_placement_access_identity BEFORE UPDATE OF block_id ON core_placement_access
WHEN OLD.block_id<>NEW.block_id
BEGIN SELECT RAISE(ABORT,'Placement policy identity is immutable'); END;

CREATE TRIGGER core_placement_access_block BEFORE UPDATE OF module_id ON core_page_blocks
WHEN NEW.module_id<>'@content' AND EXISTS(SELECT 1 FROM core_placement_access WHERE block_id=OLD.id)
BEGIN SELECT RAISE(ABORT,'Remove placement policy before changing provider'); END;

CREATE TRIGGER core_placement_access_seed AFTER INSERT ON core_placement_access
BEGIN
 INSERT INTO core_placement_roles(block_id,role_key,title,permissions)
 SELECT NEW.block_id,role_key,title,permissions FROM core_content_role_templates;
END;

CREATE TRIGGER core_placement_access_role_protect BEFORE DELETE ON core_placement_roles
WHEN EXISTS(SELECT 1 FROM core_placement_access WHERE block_id=OLD.block_id) AND
 (OLD.role_key IN ('reader','member','blocked') OR EXISTS(SELECT 1 FROM core_placement_account_roles WHERE block_id=OLD.block_id AND role_key=OLD.role_key)
 OR EXISTS(SELECT 1 FROM core_placement_group_roles WHERE block_id=OLD.block_id AND role_key=OLD.role_key))
BEGIN SELECT RAISE(ABORT,'Required or assigned placement role'); END;

CREATE TRIGGER core_placement_access_role_identity BEFORE UPDATE OF block_id,role_key ON core_placement_roles
WHEN OLD.block_id<>NEW.block_id OR OLD.role_key<>NEW.role_key
BEGIN SELECT RAISE(ABORT,'Role identity is immutable'); END;

CREATE TRIGGER core_placement_access_no_owner BEFORE INSERT ON core_placement_account_roles
WHEN EXISTS(SELECT 1 FROM core_site_owner WHERE account_id=NEW.account_id)
BEGIN SELECT RAISE(ABORT,'The owner uses a separate session'); END;

CREATE TRIGGER core_placement_access_no_owner_update BEFORE UPDATE OF account_id ON core_placement_account_roles
WHEN EXISTS(SELECT 1 FROM core_site_owner WHERE account_id=NEW.account_id)
BEGIN SELECT RAISE(ABORT,'The owner uses a separate session'); END;
