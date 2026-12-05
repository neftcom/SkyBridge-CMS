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



CREATE TRIGGER core_content_access_seed AFTER INSERT ON core_content_types
BEGIN
 INSERT INTO core_content_access(type_key) VALUES(NEW.type_key);
 INSERT INTO core_scoped_roles(scope_kind,scope_key,role_key,title,permissions)
 SELECT 'type',NEW.type_key,role_key,title,permissions FROM core_content_role_templates;
END;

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
 INSERT INTO core_scoped_roles(scope_kind,scope_key,role_key,title,permissions)
 SELECT 'placement',CAST(NEW.block_id AS TEXT),role_key,title,permissions FROM core_content_role_templates;
END;

-- Material and placement roles share the same six-bit catalog. Keep
-- policy lifecycles independent through typed, generated foreign keys.
CREATE TABLE core_scoped_roles (
 scope_kind TEXT NOT NULL CHECK(scope_kind IN ('type','placement')),
 scope_key TEXT NOT NULL CHECK(scope_key<>''),
 role_key TEXT NOT NULL,
 title TEXT NOT NULL,
 permissions INTEGER NOT NULL CHECK(permissions BETWEEN 0 AND 63),
 type_key TEXT GENERATED ALWAYS AS (CASE WHEN scope_kind='type' THEN scope_key END) STORED REFERENCES core_content_access(type_key) ON DELETE CASCADE,
 block_id INTEGER GENERATED ALWAYS AS (CASE WHEN scope_kind='placement' THEN CAST(scope_key AS INTEGER) END) STORED REFERENCES core_placement_access(block_id) ON DELETE CASCADE,
 CHECK(scope_kind<>'placement' OR (block_id>0 AND CAST(block_id AS TEXT)=scope_key)),
 CHECK(role_key<>'blocked' OR permissions=0),
 CHECK(role_key NOT IN ('member','reader') OR (permissions&28)=0),
 PRIMARY KEY(scope_kind,scope_key,role_key)
) STRICT, WITHOUT ROWID;
CREATE INDEX core_scoped_roles_type ON core_scoped_roles(type_key,role_key);
CREATE INDEX core_scoped_roles_block ON core_scoped_roles(block_id,role_key);
CREATE TRIGGER core_scoped_role_catalog_identity BEFORE UPDATE OF scope_kind,scope_key,role_key ON core_scoped_roles
WHEN OLD.scope_kind<>NEW.scope_kind OR OLD.scope_key<>NEW.scope_key OR OLD.role_key<>NEW.role_key
BEGIN SELECT RAISE(ABORT,'Role identity is immutable'); END;
-- While a policy exists, its required roles and assigned roles cannot be
-- deleted. Type assignments formerly used RESTRICT even on policy deletion;
-- preserve this restriction. Placement-policy deletion retains its cascade.
CREATE TRIGGER core_scoped_role_catalog_protect BEFORE DELETE ON core_scoped_roles
WHEN (OLD.scope_kind='type' AND EXISTS(SELECT 1 FROM core_scoped_role_assignments a WHERE a.scope_kind=OLD.scope_kind AND a.scope_key=OLD.scope_key AND a.role_key=OLD.role_key))
 OR ((EXISTS(SELECT 1 FROM core_content_access WHERE type_key=OLD.type_key) OR EXISTS(SELECT 1 FROM core_placement_access WHERE block_id=OLD.block_id))
     AND (OLD.role_key IN ('reader','member','blocked') OR EXISTS(SELECT 1 FROM core_scoped_role_assignments a WHERE a.scope_kind=OLD.scope_kind AND a.scope_key=OLD.scope_key AND a.role_key=OLD.role_key)))
BEGIN SELECT RAISE(ABORT,'Required or assigned scoped role'); END;
CREATE VIEW core_content_roles AS SELECT type_key,role_key,title,permissions FROM core_scoped_roles WHERE scope_kind='type';
CREATE VIEW core_placement_roles AS SELECT block_id,role_key,title,permissions FROM core_scoped_roles WHERE scope_kind='placement';

-- A scoped assignment is a single named role per typed scope/principal.
-- Keep type and placement FKs separate, and never turn a scope ceiling into
-- effective access. Generated keys are non-writable and excluded from backup.
CREATE TABLE core_scoped_role_assignments (
 scope_kind TEXT NOT NULL CHECK(scope_kind IN ('type','placement')),
 scope_key TEXT NOT NULL CHECK(scope_key<>''),
 principal_kind TEXT NOT NULL CHECK(principal_kind IN ('account','group')),
 principal_key TEXT NOT NULL CHECK(principal_key<>''),
 role_key TEXT NOT NULL,
 type_key TEXT GENERATED ALWAYS AS (CASE WHEN scope_kind='type' THEN scope_key END) STORED,
 block_id INTEGER GENERATED ALWAYS AS (CASE WHEN scope_kind='placement' THEN CAST(scope_key AS INTEGER) END) STORED,
 account_id INTEGER GENERATED ALWAYS AS (CASE WHEN principal_kind='account' THEN CAST(principal_key AS INTEGER) END) STORED REFERENCES core_accounts(id) ON DELETE CASCADE,
 group_id TEXT GENERATED ALWAYS AS (CASE WHEN principal_kind='group' THEN principal_key END) STORED REFERENCES core_group_records(site_group_id) ON DELETE CASCADE,
 CHECK(scope_kind<>'placement' OR (block_id>0 AND CAST(block_id AS TEXT)=scope_key)),
 CHECK(principal_kind<>'account' OR (account_id>0 AND CAST(account_id AS TEXT)=principal_key)),
 PRIMARY KEY(scope_kind,scope_key,principal_kind,principal_key),
 FOREIGN KEY(scope_kind,scope_key,role_key) REFERENCES core_scoped_roles(scope_kind,scope_key,role_key) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;
-- These indexes also support the account/group FK cascade and the role
-- deletion guard. Scope reads use the physical key or the role index.
CREATE INDEX core_scoped_role_actor ON core_scoped_role_assignments(account_id,scope_kind,scope_key);
CREATE INDEX core_scoped_role_group ON core_scoped_role_assignments(group_id,scope_kind,scope_key);
CREATE INDEX core_scoped_role_catalog ON core_scoped_role_assignments(scope_kind,scope_key,role_key);
CREATE INDEX core_scoped_role_type ON core_scoped_role_assignments(type_key,role_key,principal_kind);
CREATE INDEX core_scoped_role_block ON core_scoped_role_assignments(block_id,role_key,principal_kind);
CREATE TRIGGER core_scoped_role_no_owner BEFORE INSERT ON core_scoped_role_assignments
WHEN NEW.account_id IS NOT NULL AND EXISTS(SELECT 1 FROM core_site_owner WHERE account_id=NEW.account_id)
BEGIN SELECT RAISE(ABORT,'The owner uses a separate session'); END;
CREATE TRIGGER core_scoped_role_identity BEFORE UPDATE OF scope_kind,scope_key,principal_kind,principal_key ON core_scoped_role_assignments
WHEN OLD.scope_kind<>NEW.scope_kind OR OLD.scope_key<>NEW.scope_key OR OLD.principal_kind<>NEW.principal_kind OR OLD.principal_key<>NEW.principal_key
BEGIN SELECT RAISE(ABORT,'Scoped role assignment identity is immutable'); END;
-- Current typed read projections, not separate stores or writable aliases.
CREATE VIEW core_content_account_roles AS SELECT type_key,account_id,role_key FROM core_scoped_role_assignments WHERE scope_kind='type' AND principal_kind='account';
CREATE VIEW core_content_group_roles AS SELECT type_key,group_id,role_key FROM core_scoped_role_assignments WHERE scope_kind='type' AND principal_kind='group';
CREATE VIEW core_placement_account_roles AS SELECT block_id,account_id,role_key FROM core_scoped_role_assignments WHERE scope_kind='placement' AND principal_kind='account';
CREATE VIEW core_placement_group_roles AS SELECT block_id,group_id,role_key FROM core_scoped_role_assignments WHERE scope_kind='placement' AND principal_kind='group';
