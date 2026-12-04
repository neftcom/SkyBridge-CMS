-- Minimal foreign-key dependencies for the actual workspace DDL.
CREATE TABLE core_accounts(id INTEGER PRIMARY KEY);
INSERT INTO core_accounts VALUES(1),(2);
CREATE TABLE core_groups(group_id TEXT PRIMARY KEY);
CREATE TABLE core_project_groups(group_id TEXT PRIMARY KEY);
CREATE TABLE core_project_roles(group_id TEXT,role_id TEXT,PRIMARY KEY(group_id,role_id));
CREATE TABLE core_operation_events(domain TEXT,subject TEXT,revision INTEGER);
