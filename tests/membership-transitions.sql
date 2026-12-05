PRAGMA foreign_keys=ON;
CREATE TABLE accounts(id INTEGER PRIMARY KEY);INSERT INTO accounts VALUES(1),(2),(3);
CREATE TABLE groups(kind TEXT NOT NULL,group_id TEXT NOT NULL,PRIMARY KEY(kind,group_id)) WITHOUT ROWID;
INSERT INTO groups VALUES('project','a'),('project','b'),('chat','a'),('chat','b');
CREATE TABLE core_group_memberships(kind TEXT NOT NULL CHECK(kind IN ('project','chat')),group_id TEXT NOT NULL,
 account_id INTEGER REFERENCES accounts,state TEXT NOT NULL CHECK(state IN ('active','invited','left')),invited_by INTEGER REFERENCES accounts,
 joined_at INTEGER CHECK(joined_at>=0),revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),role TEXT NOT NULL DEFAULT 'member' CHECK(role IN ('owner','member')),
 visible_after INTEGER NOT NULL DEFAULT 0 CHECK(visible_after>=0),read_through INTEGER NOT NULL DEFAULT 0 CHECK(read_through>=visible_after),
 CHECK((kind='project' AND ((state='active')=(joined_at IS NOT NULL)) AND state<>'left' AND role='member' AND visible_after=0 AND read_through=0) OR (kind='chat' AND joined_at IS NULL AND (state='active' OR role='member'))),
 PRIMARY KEY(kind,group_id,account_id),FOREIGN KEY(kind,group_id) REFERENCES groups(kind,group_id)) STRICT, WITHOUT ROWID;
CREATE UNIQUE INDEX active_owner ON core_group_memberships(group_id) WHERE kind='chat' AND role='owner' AND state='active';
CREATE VIEW core_project_members AS SELECT group_id,account_id,state,invited_by,joined_at,revision FROM core_group_memberships WHERE kind='project';
CREATE VIEW core_chat_members AS SELECT group_id AS chat_id,account_id,role,state,invited_by,visible_after,read_through,revision FROM core_group_memberships WHERE kind='chat';
