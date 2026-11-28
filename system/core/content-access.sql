-- Per-structure roles are copied, not inherited from a global administrator.
CREATE TABLE core_content_role_templates (
 role_key TEXT PRIMARY KEY,
 title TEXT NOT NULL,
 permissions INTEGER NOT NULL CHECK(permissions BETWEEN 0 AND 63),
 CHECK(role_key<>'blocked' OR permissions=0),
 CHECK(role_key NOT IN ('member','reader') OR (permissions&28)=0)
) STRICT, WITHOUT ROWID;
INSERT INTO core_content_role_templates VALUES
 ('reader','scope_reader',32),('member','scope_member',35),('editor','scope_editor',39),
 ('moderator','scope_moderator',43),('administrator','scope_administrator',63),('blocked','scope_blocked',0);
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
CREATE INDEX core_content_account_roles_actor ON core_content_account_roles(account_id,type_key);
CREATE TABLE core_content_group_roles (
 type_key TEXT NOT NULL,
 group_id TEXT NOT NULL REFERENCES core_groups(group_id) ON DELETE CASCADE,
 role_key TEXT NOT NULL,
 PRIMARY KEY(type_key,group_id),
 FOREIGN KEY(type_key,role_key) REFERENCES core_content_roles(type_key,role_key) ON DELETE RESTRICT
) STRICT, WITHOUT ROWID;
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
