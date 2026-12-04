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
CREATE TABLE core_groups (
 group_id TEXT PRIMARY KEY,
 title TEXT NOT NULL,
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 quota_bytes INTEGER NOT NULL DEFAULT 0 CHECK(quota_bytes>=0)
) STRICT;
CREATE TABLE core_group_roles (
 group_id TEXT NOT NULL REFERENCES core_groups(group_id) ON DELETE CASCADE,
 role_id TEXT NOT NULL REFERENCES core_roles(role_id) ON DELETE CASCADE,
 PRIMARY KEY(group_id,role_id)
) STRICT, WITHOUT ROWID;
CREATE TABLE core_account_groups (
 account_id INTEGER NOT NULL REFERENCES core_accounts(id) ON DELETE CASCADE,
 group_id TEXT NOT NULL REFERENCES core_groups(group_id) ON DELETE CASCADE,
 PRIMARY KEY(account_id,group_id)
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
