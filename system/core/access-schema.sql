-- Site, project and authenticated chat groups share a typed identity catalog.
CREATE TABLE core_group_records (
 kind TEXT NOT NULL CHECK(kind IN ('site','project','chat')),
 group_id TEXT NOT NULL,
 title TEXT NOT NULL,
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 quota_bytes INTEGER NOT NULL DEFAULT 0 CHECK(quota_bytes>=0),
 owner_account_id INTEGER REFERENCES core_accounts(id) ON DELETE RESTRICT,
 chat_account_id INTEGER REFERENCES core_accounts(id) ON DELETE CASCADE,
 owner_member_state TEXT NOT NULL DEFAULT 'active' CHECK(owner_member_state='active'),
 state TEXT NOT NULL DEFAULT 'active' CHECK(state IN ('active','archived')),
 visibility TEXT NOT NULL DEFAULT 'private' CHECK(visibility IN ('private','public')),
 created_at INTEGER NOT NULL DEFAULT 0 CHECK(created_at>=0),
 site_group_id TEXT GENERATED ALWAYS AS (CASE WHEN kind='site' THEN group_id END) STORED UNIQUE,
 project_group_id TEXT GENERATED ALWAYS AS (CASE WHEN kind='project' THEN group_id END) STORED UNIQUE,
 chat_group_id TEXT GENERATED ALWAYS AS (CASE WHEN kind='chat' THEN group_id END) STORED UNIQUE,
 chat_private INTEGER GENERATED ALWAYS AS (CASE WHEN kind='chat' THEN chat_account_id IS NOT NULL END) STORED,
 PRIMARY KEY(kind,group_id),
 UNIQUE(chat_group_id,chat_private),
 CHECK(kind='chat' OR chat_account_id IS NULL),
 CHECK((kind='site' AND owner_account_id IS NULL AND state='active' AND visibility='private' AND created_at=0)
 OR (kind='project' AND length(group_id)=32 AND group_id NOT GLOB '*[^0-9a-f]*' AND length(trim(title))>0
 AND quota_bytes=0 AND (state='archived' OR owner_account_id IS NOT NULL))
 OR (kind='chat' AND length(group_id)=32 AND group_id NOT GLOB '*[^0-9a-f]*' AND title='' AND revision=1
 AND quota_bytes=0 AND owner_account_id IS NULL AND state='active' AND visibility='private' AND created_at=0)),
 FOREIGN KEY(kind,group_id,owner_account_id,owner_member_state)
  REFERENCES core_group_memberships(kind,group_id,account_id,state) DEFERRABLE INITIALLY DEFERRED
) STRICT, WITHOUT ROWID;
CREATE INDEX core_project_groups_owner ON core_group_records(owner_account_id) WHERE kind='project';
CREATE INDEX core_chat_account_owner ON core_group_records(chat_account_id) WHERE kind='chat' AND chat_account_id IS NOT NULL;
CREATE TRIGGER core_group_identity_immutable BEFORE UPDATE OF kind,group_id,chat_account_id ON core_group_records
WHEN OLD.kind<>NEW.kind OR OLD.group_id<>NEW.group_id OR OLD.chat_account_id IS NOT NEW.chat_account_id
BEGIN SELECT RAISE(ABORT,'Group identity is immutable'); END;
CREATE TABLE core_group_memberships (
 kind TEXT NOT NULL CHECK(kind IN ('site','project','chat')),
 group_id TEXT NOT NULL,
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 state TEXT NOT NULL DEFAULT 'active' CHECK(state IN ('invited','active','left')),
 role TEXT NOT NULL DEFAULT 'member' CHECK(role IN ('owner','member')),
 visible_after INTEGER NOT NULL DEFAULT 0 CHECK(visible_after>=0),
 read_through INTEGER NOT NULL DEFAULT 0 CHECK(read_through>=visible_after),
 invited_by INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 joined_at INTEGER CHECK(joined_at>=0),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 project_group_id TEXT GENERATED ALWAYS AS (CASE WHEN kind='project' THEN group_id END) STORED,
 CHECK((kind='site' AND state='active' AND invited_by IS NULL AND joined_at IS NULL AND revision=1)
 OR (kind='project' AND state IN ('invited','active') AND ((state='active')=(joined_at IS NOT NULL)))
 OR (kind='chat' AND joined_at IS NULL AND (state='active' OR role='member'))),
 CHECK(kind='chat' OR (role='member' AND visible_after=0 AND read_through=0)),
 PRIMARY KEY(kind,group_id,account_id),
 UNIQUE(kind,group_id,account_id,state),
 UNIQUE(project_group_id,account_id),
 FOREIGN KEY(kind,group_id) REFERENCES core_group_records(kind,group_id) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;
CREATE INDEX core_group_memberships_account ON core_group_memberships(account_id,kind,group_id);
CREATE UNIQUE INDEX core_chat_active_owner ON core_group_memberships(group_id) WHERE kind='chat' AND state='active' AND role='owner';
-- Also check deferred inserts of members before the scope (e.g. recovery).
CREATE TRIGGER core_private_chat_scope_insert BEFORE INSERT ON core_group_records
WHEN NEW.kind='chat' AND NEW.chat_account_id IS NOT NULL AND EXISTS(SELECT 1 FROM core_group_memberships m WHERE m.kind='chat' AND m.group_id=NEW.group_id
 AND (m.account_id<>NEW.chat_account_id OR m.role<>'owner' OR m.state<>'active'))
BEGIN SELECT RAISE(ABORT,'Private chat membership is restricted to its owner'); END;
CREATE TRIGGER core_private_chat_member_insert BEFORE INSERT ON core_group_memberships
WHEN NEW.kind='chat' AND EXISTS(SELECT 1 FROM core_group_records g WHERE g.kind='chat' AND g.group_id=NEW.group_id AND g.chat_account_id IS NOT NULL
 AND (NEW.account_id<>g.chat_account_id OR NEW.role<>'owner' OR NEW.state<>'active'))
BEGIN SELECT RAISE(ABORT,'Private chat membership is restricted to its owner'); END;
CREATE TRIGGER core_private_chat_member_update BEFORE UPDATE OF state,role ON core_group_memberships
WHEN NEW.kind='chat' AND EXISTS(SELECT 1 FROM core_group_records g WHERE g.kind='chat' AND g.group_id=NEW.group_id AND g.chat_account_id IS NOT NULL
 AND (NEW.account_id<>g.chat_account_id OR NEW.role<>'owner' OR NEW.state<>'active'))
BEGIN SELECT RAISE(ABORT,'Private chat membership is restricted to its owner'); END;
CREATE TRIGGER core_membership_identity_immutable BEFORE UPDATE OF kind,group_id,account_id ON core_group_memberships
WHEN OLD.kind<>NEW.kind OR OLD.group_id<>NEW.group_id OR OLD.account_id<>NEW.account_id
BEGIN SELECT RAISE(ABORT,'Membership identity is immutable'); END;
-- Policy-specific read projections, not independent data or write paths.
CREATE VIEW core_groups AS SELECT group_id,title,revision,quota_bytes FROM core_group_records WHERE kind='site';
CREATE VIEW core_project_groups AS SELECT group_id,title,owner_account_id,owner_member_state,state,visibility,revision,created_at FROM core_group_records WHERE kind='project';
CREATE VIEW core_account_groups AS SELECT account_id,group_id FROM core_group_memberships WHERE kind='site';
CREATE VIEW core_project_members AS SELECT group_id,account_id,state,invited_by,joined_at,revision FROM core_group_memberships WHERE kind='project';
CREATE VIEW core_chat_members AS SELECT m.group_id AS chat_id,m.account_id,m.invited_by,m.role,m.state,m.visible_after,m.read_through,m.revision,g.chat_account_id AS private_account
 FROM core_group_memberships m JOIN core_group_records g ON g.kind=m.kind AND g.group_id=m.group_id WHERE m.kind='chat';
CREATE TABLE core_project_permissions (
 permission TEXT PRIMARY KEY
) STRICT, WITHOUT ROWID;
INSERT INTO core_project_permissions(permission) VALUES
 ('project.members.invite'),('project.members.manage'),('project.roles.manage'),
 ('project.files.read'),('project.files.download'),('project.files.create'),
 ('project.files.edit'),('project.files.rename'),('project.files.delete'),('project.files.share'),
 ('project.content.read'),('project.content.create'),('project.content.edit'),
 ('project.content.publish'),('project.content.delete');
-- Named capabilities share a catalog; resource bitmasks remain typed policies.
CREATE TABLE core_named_roles (
 scope_kind TEXT NOT NULL CHECK(scope_kind IN ('site','project')),
 scope_key TEXT NOT NULL,
 role_id TEXT NOT NULL,
 title TEXT NOT NULL,
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 project_group_id TEXT GENERATED ALWAYS AS (CASE WHEN scope_kind='project' THEN scope_key END) STORED REFERENCES core_group_records(project_group_id) ON DELETE CASCADE,
 CHECK((scope_kind='site' AND scope_key='') OR (scope_kind='project' AND scope_key<>'' AND length(role_id)>0 AND role_id NOT GLOB '*[^a-z0-9_-]*' AND length(trim(title))>0)),
 PRIMARY KEY(scope_kind,scope_key,role_id),
 UNIQUE(project_group_id,role_id)
) STRICT, WITHOUT ROWID;
CREATE TRIGGER core_named_role_identity_immutable BEFORE UPDATE OF scope_kind,scope_key,role_id ON core_named_roles
WHEN OLD.scope_kind<>NEW.scope_kind OR OLD.scope_key<>NEW.scope_key OR OLD.role_id<>NEW.role_id
BEGIN SELECT RAISE(ABORT,'Role identity is immutable'); END;
CREATE TABLE core_named_role_permissions (
 scope_kind TEXT NOT NULL,
 scope_key TEXT NOT NULL,
 role_id TEXT NOT NULL,
 permission TEXT NOT NULL,
 project_permission TEXT GENERATED ALWAYS AS (CASE WHEN scope_kind='project' THEN permission END) STORED REFERENCES core_project_permissions(permission) ON DELETE RESTRICT,
 PRIMARY KEY(scope_kind,scope_key,role_id,permission),
 FOREIGN KEY(scope_kind,scope_key,role_id) REFERENCES core_named_roles(scope_kind,scope_key,role_id) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;
CREATE TABLE core_named_role_assignments (
 scope_kind TEXT NOT NULL CHECK(scope_kind IN ('site','project')),
 scope_key TEXT NOT NULL,
 principal_kind TEXT NOT NULL CHECK(principal_kind IN ('account','group')),
 principal_key TEXT NOT NULL,
 role_id TEXT NOT NULL,
 account_id INTEGER GENERATED ALWAYS AS (CASE WHEN principal_kind='account' THEN CAST(principal_key AS INTEGER) END) STORED REFERENCES core_accounts(id) ON DELETE CASCADE,
 site_group_id TEXT GENERATED ALWAYS AS (CASE WHEN scope_kind='site' AND principal_kind='group' THEN principal_key END) STORED REFERENCES core_group_records(site_group_id) ON DELETE CASCADE,
 project_group_id TEXT GENERATED ALWAYS AS (CASE WHEN scope_kind='project' THEN scope_key END) STORED,
 CHECK((scope_kind='site' AND scope_key='') OR (scope_kind='project' AND scope_key<>'' AND principal_kind='account')),
 CHECK(principal_kind<>'account' OR (account_id>0 AND CAST(account_id AS TEXT)=principal_key)),
 PRIMARY KEY(scope_kind,scope_key,principal_kind,principal_key,role_id),
 FOREIGN KEY(scope_kind,scope_key,role_id) REFERENCES core_named_roles(scope_kind,scope_key,role_id) ON DELETE CASCADE,
 FOREIGN KEY(project_group_id,account_id) REFERENCES core_group_memberships(project_group_id,account_id) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;
CREATE INDEX core_named_assignment_account ON core_named_role_assignments(account_id,scope_kind,scope_key);
CREATE INDEX core_named_assignment_project_member ON core_named_role_assignments(project_group_id,account_id) WHERE project_group_id IS NOT NULL;
CREATE INDEX core_named_assignment_role ON core_named_role_assignments(scope_kind,scope_key,role_id);
CREATE INDEX core_named_assignment_site_group ON core_named_role_assignments(site_group_id) WHERE site_group_id IS NOT NULL;
CREATE VIEW core_roles AS SELECT role_id,title,revision FROM core_named_roles WHERE scope_kind='site' AND scope_key='';
CREATE VIEW core_project_roles AS SELECT scope_key AS group_id,role_id,title,revision FROM core_named_roles WHERE scope_kind='project';
CREATE VIEW core_role_permissions AS SELECT role_id,permission FROM core_named_role_permissions WHERE scope_kind='site' AND scope_key='';
CREATE VIEW core_project_role_permissions AS SELECT scope_key AS group_id,role_id,permission FROM core_named_role_permissions WHERE scope_kind='project';
CREATE VIEW core_account_roles AS SELECT account_id,role_id FROM core_named_role_assignments WHERE scope_kind='site' AND scope_key='' AND principal_kind='account';
CREATE VIEW core_group_roles AS SELECT site_group_id AS group_id,role_id FROM core_named_role_assignments WHERE scope_kind='site' AND scope_key='' AND principal_kind='group';
CREATE VIEW core_project_member_roles AS SELECT scope_key AS group_id,account_id,role_id FROM core_named_role_assignments WHERE scope_kind='project' AND principal_kind='account';
CREATE TABLE core_site_owner (
 singleton INTEGER PRIMARY KEY CHECK(singleton=1),
 account_id INTEGER NOT NULL UNIQUE REFERENCES core_accounts(id) ON DELETE RESTRICT,
 recovery_hash TEXT NOT NULL DEFAULT '',
 factor_marker TEXT NOT NULL DEFAULT '',
 factor_json TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(factor_json))
) STRICT;
