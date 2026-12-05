-- Minimal foreign-key dependencies for the actual workspace DDL.
CREATE TABLE core_accounts(id INTEGER PRIMARY KEY);
INSERT INTO core_accounts VALUES(1),(2);
CREATE TABLE core_group_records(site_group_id TEXT UNIQUE,project_group_id TEXT UNIQUE) STRICT;
CREATE TABLE core_named_roles(project_group_id TEXT NOT NULL,role_id TEXT NOT NULL,PRIMARY KEY(project_group_id,role_id));
CREATE TABLE core_operation_events(domain TEXT,subject TEXT,revision INTEGER);
