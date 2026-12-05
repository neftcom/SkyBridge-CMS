CREATE TABLE core_roles (
 role_id TEXT PRIMARY KEY,
 title TEXT NOT NULL,
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0)
) STRICT;
CREATE TABLE core_role_permissions (
 role_id TEXT NOT NULL REFERENCES core_roles(role_id) ON DELETE CASCADE,
 permission TEXT NOT NULL,
 PRIMARY KEY(role_id,permission)
) STRICT, WITHOUT ROWID;
-- Site and project group identities occupy disjoint namespaces in one catalog.
CREATE TABLE core_group_records (
 kind TEXT NOT NULL CHECK(kind IN ('site','project')),
 group_id TEXT NOT NULL,
 title TEXT NOT NULL,
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 quota_bytes INTEGER NOT NULL DEFAULT 0 CHECK(quota_bytes>=0),
 owner_account_id INTEGER REFERENCES core_accounts(id) ON DELETE RESTRICT,
 owner_member_state TEXT NOT NULL DEFAULT 'active' CHECK(owner_member_state='active'),
 state TEXT NOT NULL DEFAULT 'active' CHECK(state IN ('active','archived')),
 visibility TEXT NOT NULL DEFAULT 'private' CHECK(visibility IN ('private','public')),
 created_at INTEGER NOT NULL DEFAULT 0 CHECK(created_at>=0),
 site_group_id TEXT GENERATED ALWAYS AS (CASE WHEN kind='site' THEN group_id END) STORED UNIQUE,
 project_group_id TEXT GENERATED ALWAYS AS (CASE WHEN kind='project' THEN group_id END) STORED UNIQUE,
 PRIMARY KEY(kind,group_id),
 CHECK((kind='site' AND owner_account_id IS NULL AND state='active' AND visibility='private' AND created_at=0)
 OR (kind='project' AND length(group_id)=32 AND group_id NOT GLOB '*[^0-9a-f]*' AND length(trim(title))>0
 AND quota_bytes=0 AND (state='archived' OR owner_account_id IS NOT NULL))),
 FOREIGN KEY(kind,group_id,owner_account_id,owner_member_state)
  REFERENCES core_group_memberships(kind,group_id,account_id,state) DEFERRABLE INITIALLY DEFERRED
) STRICT, WITHOUT ROWID;
CREATE INDEX core_project_groups_owner ON core_group_records(owner_account_id) WHERE kind='project';
CREATE TRIGGER core_group_identity_immutable BEFORE UPDATE OF kind,group_id ON core_group_records
WHEN OLD.kind<>NEW.kind OR OLD.group_id<>NEW.group_id
BEGIN SELECT RAISE(ABORT,'Group identity is immutable'); END;
CREATE TABLE core_group_memberships (
 kind TEXT NOT NULL CHECK(kind IN ('site','project')),
 group_id TEXT NOT NULL,
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 state TEXT NOT NULL DEFAULT 'active' CHECK(state IN ('invited','active')),
 invited_by INTEGER REFERENCES core_accounts(id) ON DELETE SET NULL,
 joined_at INTEGER CHECK(joined_at>=0),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 project_group_id TEXT GENERATED ALWAYS AS (CASE WHEN kind='project' THEN group_id END) STORED,
 CHECK((kind='site' AND state='active' AND invited_by IS NULL AND joined_at IS NULL AND revision=1)
 OR (kind='project' AND ((state='active')=(joined_at IS NOT NULL)))),
 PRIMARY KEY(kind,group_id,account_id),
 UNIQUE(kind,group_id,account_id,state),
 UNIQUE(project_group_id,account_id),
 FOREIGN KEY(kind,group_id) REFERENCES core_group_records(kind,group_id) ON DELETE CASCADE
) STRICT, WITHOUT ROWID;
CREATE INDEX core_group_memberships_account ON core_group_memberships(account_id,kind,group_id);
CREATE TRIGGER core_membership_identity_immutable BEFORE UPDATE OF kind,group_id,account_id ON core_group_memberships
WHEN OLD.kind<>NEW.kind OR OLD.group_id<>NEW.group_id OR OLD.account_id<>NEW.account_id
BEGIN SELECT RAISE(ABORT,'Membership identity is immutable'); END;
-- Policy-specific read projections, not independent data or write paths.
CREATE VIEW core_groups AS SELECT group_id,title,revision,quota_bytes FROM core_group_records WHERE kind='site';
CREATE VIEW core_project_groups AS SELECT group_id,title,owner_account_id,owner_member_state,state,visibility,revision,created_at FROM core_group_records WHERE kind='project';
CREATE VIEW core_account_groups AS SELECT account_id,group_id FROM core_group_memberships WHERE kind='site';
CREATE VIEW core_project_members AS SELECT group_id,account_id,state,invited_by,joined_at,revision FROM core_group_memberships WHERE kind='project';
CREATE TABLE core_group_roles (
 group_id TEXT NOT NULL REFERENCES core_group_records(site_group_id) ON DELETE CASCADE,
 role_id TEXT NOT NULL REFERENCES core_roles(role_id) ON DELETE CASCADE,
 PRIMARY KEY(group_id,role_id)
) STRICT, WITHOUT ROWID;
CREATE TABLE core_account_roles (
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 role_id TEXT NOT NULL REFERENCES core_roles(role_id) ON DELETE CASCADE,
 PRIMARY KEY(account_id,role_id)
) STRICT, WITHOUT ROWID;
CREATE TABLE core_site_owner (
 singleton INTEGER PRIMARY KEY CHECK(singleton=1),
 account_id INTEGER NOT NULL UNIQUE REFERENCES core_accounts(id) ON DELETE RESTRICT,
 recovery_hash TEXT NOT NULL DEFAULT '',
 factor_marker TEXT NOT NULL DEFAULT '',
 factor_json TEXT NOT NULL DEFAULT '{}' CHECK(json_valid(factor_json))
) STRICT;
