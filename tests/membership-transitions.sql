PRAGMA foreign_keys=ON;
CREATE TABLE accounts(id INTEGER PRIMARY KEY);INSERT INTO accounts VALUES(1),(2),(3);
CREATE TABLE groups(group_id TEXT PRIMARY KEY);INSERT INTO groups VALUES('a'),('b');
CREATE TABLE core_group_memberships(kind TEXT NOT NULL CHECK(kind='project'),group_id TEXT REFERENCES groups, account_id INTEGER REFERENCES accounts,state TEXT NOT NULL CHECK(state IN ('active','invited')),invited_by INTEGER REFERENCES accounts,joined_at INTEGER CHECK(joined_at>=0),revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),CHECK((state='active')=(joined_at IS NOT NULL)),PRIMARY KEY(kind,group_id,account_id)) STRICT, WITHOUT ROWID;
CREATE TABLE mod_ai_chat__members(chat_id TEXT REFERENCES groups(group_id),account_id INTEGER REFERENCES accounts,invited_by INTEGER REFERENCES accounts,role TEXT NOT NULL CHECK(role IN ('owner','member')),state TEXT NOT NULL CHECK(state IN ('invited','active','left')),visible_after INTEGER NOT NULL DEFAULT 0 CHECK(visible_after>=0),read_through INTEGER NOT NULL DEFAULT 0 CHECK(read_through>=visible_after),PRIMARY KEY(chat_id,account_id)) STRICT, WITHOUT ROWID;
CREATE UNIQUE INDEX active_owner ON mod_ai_chat__members(chat_id) WHERE role='owner' AND state='active';

CREATE VIEW core_project_members AS SELECT group_id,account_id,state,invited_by,joined_at,revision FROM core_group_memberships WHERE kind='project';
