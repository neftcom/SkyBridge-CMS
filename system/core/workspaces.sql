-- Shared file tree and versions. Media is a reserved site partition, not a user workspace.
-- All payloads remain private SQLite data, never web paths.
CREATE TABLE core_workspaces (
 workspace_id TEXT PRIMARY KEY CHECK(length(workspace_id)=32 AND workspace_id NOT GLOB '*[^0-9a-f]*'),
 owner_account_id INTEGER UNIQUE REFERENCES core_accounts(id) ON DELETE RESTRICT,
 state TEXT NOT NULL DEFAULT 'active' CHECK(state IN ('active','archived','media')),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 created_at INTEGER NOT NULL CHECK(created_at>=0),
 CHECK((state='active')=(owner_account_id IS NOT NULL)),
 CHECK((state='media')=(workspace_id='00000000000000000000000000000000'))
) STRICT;
CREATE TABLE core_workspace_nodes (
 workspace_id TEXT NOT NULL REFERENCES core_workspaces(workspace_id) ON DELETE RESTRICT,
 node_id TEXT NOT NULL CHECK(length(node_id)=32 AND node_id NOT GLOB '*[^0-9a-f]*'),
 parent_id TEXT,
 name TEXT NOT NULL CHECK(length(trim(name))>0 AND name NOT IN ('.','..') AND instr(name,'/')=0 AND instr(name,char(92))=0 AND instr(name,char(0))=0),
 kind TEXT NOT NULL CHECK(kind IN ('folder','file')),
 revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0),
 head_version INTEGER CHECK(head_version>0),
 deleted_at INTEGER CHECK(deleted_at>=0),
 created_at INTEGER NOT NULL CHECK(created_at>=0),
 updated_at INTEGER NOT NULL CHECK(updated_at>=0),
 CHECK((kind='file' AND head_version IS NOT NULL) OR (kind='folder' AND head_version IS NULL)),
 PRIMARY KEY(workspace_id,node_id),
 FOREIGN KEY(workspace_id,parent_id) REFERENCES core_workspace_nodes(workspace_id,node_id) ON DELETE RESTRICT,
 FOREIGN KEY(workspace_id,node_id,head_version) REFERENCES core_workspace_versions(workspace_id,node_id,version) DEFERRABLE INITIALLY DEFERRED
) STRICT, WITHOUT ROWID;
CREATE UNIQUE INDEX core_workspace_live_name ON core_workspace_nodes(workspace_id,coalesce(parent_id,''),name) WHERE deleted_at IS NULL;
CREATE INDEX core_workspace_parent ON core_workspace_nodes(workspace_id,parent_id,deleted_at,name);
-- A payload is a site-private immutable byte object, not a file identity or ACL.
-- Versions retain their logical receipts (and logical quota charge). Identical
-- content, including empty files, has one physical representation.
CREATE TABLE core_file_payloads (
 sha256 TEXT PRIMARY KEY CHECK(length(sha256)=64 AND sha256 NOT GLOB '*[^0-9a-f]*'),
 bytes INTEGER NOT NULL CHECK(bytes>=0),
 UNIQUE(sha256,bytes)
) STRICT, WITHOUT ROWID;
CREATE TABLE core_file_payload_chunks (
 sha256 TEXT NOT NULL REFERENCES core_file_payloads(sha256) ON DELETE CASCADE,
 ordinal INTEGER NOT NULL CHECK(ordinal>=0),
 data BLOB NOT NULL CHECK(length(data)>0 AND length(data)<=262144),
 PRIMARY KEY(sha256,ordinal)
) STRICT, WITHOUT ROWID;
CREATE TABLE core_workspace_versions (
 workspace_id TEXT NOT NULL,
 node_id TEXT NOT NULL,
 version INTEGER NOT NULL CHECK(version>0),
 mime TEXT NOT NULL CHECK(mime IN ('text/plain','application/octet-stream','image/jpeg','image/png','image/webp','image/gif','application/pdf','application/zip','video/mp4')),
 bytes INTEGER NOT NULL CHECK(bytes>=0),
 sha256 TEXT NOT NULL CHECK(length(sha256)=64 AND sha256 NOT GLOB '*[^0-9a-f]*'),
 actor_id INTEGER NOT NULL CHECK(actor_id>0),
 created_at INTEGER NOT NULL CHECK(created_at>=0),
 PRIMARY KEY(workspace_id,node_id,version),
 FOREIGN KEY(workspace_id,node_id) REFERENCES core_workspace_nodes(workspace_id,node_id) ON DELETE RESTRICT,
 FOREIGN KEY(sha256,bytes) REFERENCES core_file_payloads(sha256,bytes) ON DELETE RESTRICT
) STRICT, WITHOUT ROWID;
CREATE INDEX core_workspace_version_payload ON core_workspace_versions(sha256,bytes);
-- One policy per first-level directory or root file; descendants inherit it.
-- Bits: read=1, download=2, create=4, edit=8, rename/move=16,
-- delete/restore=32, manage resource grants=64. Public is read/download only.
CREATE TABLE core_workspace_policies (
 workspace_id TEXT NOT NULL,
 scope_id TEXT NOT NULL,
 public_mask INTEGER NOT NULL DEFAULT 0 CHECK(public_mask BETWEEN 0 AND 3),
 registered_mask INTEGER NOT NULL DEFAULT 0 CHECK(registered_mask BETWEEN 0 AND 63),
 PRIMARY KEY(workspace_id,scope_id),
 FOREIGN KEY(workspace_id,scope_id) REFERENCES core_workspace_nodes(workspace_id,node_id) ON DELETE RESTRICT
) STRICT, WITHOUT ROWID;
CREATE TABLE core_workspace_grants (
 grant_id INTEGER PRIMARY KEY AUTOINCREMENT,
 workspace_id TEXT NOT NULL,
 scope_id TEXT NOT NULL,
 principal TEXT NOT NULL CHECK(principal IN ('account','site_group','project_group','project_role')),
 account_id INTEGER REFERENCES core_accounts(id) ON DELETE CASCADE,
 site_group_id TEXT REFERENCES core_group_records(site_group_id) ON DELETE CASCADE,
 project_group_id TEXT REFERENCES core_group_records(project_group_id) ON DELETE CASCADE,
 role_id TEXT,
 mask INTEGER NOT NULL CHECK(mask BETWEEN 1 AND 127),
 CHECK((principal='account' AND account_id IS NOT NULL AND site_group_id IS NULL AND project_group_id IS NULL AND role_id IS NULL)
    OR (principal='site_group' AND account_id IS NULL AND site_group_id IS NOT NULL AND project_group_id IS NULL AND role_id IS NULL)
    OR (principal='project_group' AND account_id IS NULL AND site_group_id IS NULL AND project_group_id IS NOT NULL AND role_id IS NULL)
    OR (principal='project_role' AND account_id IS NULL AND site_group_id IS NULL AND project_group_id IS NOT NULL AND role_id IS NOT NULL)),
 FOREIGN KEY(workspace_id,scope_id) REFERENCES core_workspace_policies(workspace_id,scope_id) ON DELETE CASCADE,
 FOREIGN KEY(project_group_id,role_id) REFERENCES core_named_roles(project_group_id,role_id) ON DELETE CASCADE
) STRICT;
CREATE UNIQUE INDEX core_workspace_grant_identity ON core_workspace_grants(workspace_id,scope_id,principal,coalesce(account_id,0),coalesce(site_group_id,''),coalesce(project_group_id,''),coalesce(role_id,''));
CREATE INDEX core_workspace_grant_account ON core_workspace_grants(account_id,workspace_id,scope_id);
CREATE INDEX core_workspace_grant_site_group ON core_workspace_grants(site_group_id,workspace_id,scope_id);
CREATE INDEX core_workspace_grant_project ON core_workspace_grants(project_group_id,role_id,workspace_id,scope_id);
-- Keep domain referential integrity without a separate event repository.
CREATE TRIGGER core_workspaces_event_subject BEFORE INSERT ON core_operation_events
WHEN NEW.domain='file' AND NOT EXISTS(SELECT 1 FROM core_workspaces WHERE workspace_id=NEW.subject AND revision=NEW.revision)
BEGIN SELECT RAISE(ABORT,'Invalid operation event resource or revision'); END;
CREATE TRIGGER core_workspaces_event_delete BEFORE DELETE ON core_workspaces
WHEN EXISTS(SELECT 1 FROM core_operation_events WHERE domain='file' AND subject=OLD.workspace_id)
BEGIN SELECT RAISE(ABORT,'Resource has operation history'); END;
CREATE TRIGGER core_workspace_identity BEFORE UPDATE OF workspace_id,state ON core_workspaces
WHEN OLD.workspace_id<>NEW.workspace_id OR ((OLD.state='media')<>(NEW.state='media'))
BEGIN SELECT RAISE(ABORT,'Workspace identity is immutable'); END;
CREATE TRIGGER core_workspace_node_identity BEFORE UPDATE OF workspace_id,node_id,kind ON core_workspace_nodes
WHEN OLD.workspace_id<>NEW.workspace_id OR OLD.node_id<>NEW.node_id OR OLD.kind<>NEW.kind
BEGIN SELECT RAISE(ABORT,'Workspace node identity is immutable'); END;
CREATE TRIGGER core_workspace_node_parent_insert BEFORE INSERT ON core_workspace_nodes
WHEN NEW.parent_id IS NOT NULL AND NOT EXISTS(SELECT 1 FROM core_workspace_nodes WHERE workspace_id=NEW.workspace_id AND node_id=NEW.parent_id AND kind='folder' AND deleted_at IS NULL)
BEGIN SELECT RAISE(ABORT,'Invalid workspace parent'); END;
CREATE TRIGGER core_workspace_node_parent_update BEFORE UPDATE OF parent_id ON core_workspace_nodes
WHEN NEW.parent_id IS NOT NULL AND (
 NOT EXISTS(SELECT 1 FROM core_workspace_nodes WHERE workspace_id=NEW.workspace_id AND node_id=NEW.parent_id AND kind='folder' AND deleted_at IS NULL)
 OR EXISTS(WITH RECURSIVE ancestors(id) AS (SELECT NEW.parent_id UNION SELECT n.parent_id FROM core_workspace_nodes n JOIN ancestors a ON a.id=n.node_id WHERE n.workspace_id=NEW.workspace_id AND n.parent_id IS NOT NULL) SELECT 1 FROM ancestors WHERE id=NEW.node_id)
 OR EXISTS(SELECT 1 FROM core_workspace_policies WHERE workspace_id=NEW.workspace_id AND scope_id=NEW.node_id))
BEGIN SELECT RAISE(ABORT,'Invalid parent, cycle or retained root policy'); END;
CREATE TRIGGER core_workspace_policy_root BEFORE INSERT ON core_workspace_policies
WHEN NEW.workspace_id='00000000000000000000000000000000' OR NOT EXISTS(SELECT 1 FROM core_workspace_nodes WHERE workspace_id=NEW.workspace_id AND node_id=NEW.scope_id AND parent_id IS NULL)
BEGIN SELECT RAISE(ABORT,'Resource policy must belong to a top-level node'); END;
CREATE TRIGGER core_workspace_policy_identity BEFORE UPDATE OF workspace_id,scope_id ON core_workspace_policies
WHEN OLD.workspace_id<>NEW.workspace_id OR OLD.scope_id<>NEW.scope_id
BEGIN SELECT RAISE(ABORT,'Resource policy identity is immutable'); END;
CREATE TRIGGER core_workspace_version_file BEFORE INSERT ON core_workspace_versions
WHEN NOT EXISTS(SELECT 1 FROM core_workspace_nodes WHERE workspace_id=NEW.workspace_id AND node_id=NEW.node_id AND kind='file')
 OR (NEW.workspace_id<>'00000000000000000000000000000000' AND NEW.mime NOT IN ('text/plain','application/octet-stream'))
 OR (NEW.workspace_id='00000000000000000000000000000000' AND NEW.mime='application/octet-stream')
BEGIN SELECT RAISE(ABORT,'Version requires a file of the correct storage domain'); END;
CREATE TRIGGER core_workspace_version_immutable BEFORE UPDATE ON core_workspace_versions
BEGIN SELECT RAISE(ABORT,'File version is immutable'); END;
CREATE TRIGGER core_file_payload_immutable BEFORE UPDATE ON core_file_payloads
BEGIN SELECT RAISE(ABORT,'File payload is immutable'); END;
CREATE TRIGGER core_file_payload_chunk_immutable BEFORE UPDATE ON core_file_payload_chunks
BEGIN SELECT RAISE(ABORT,'File bytes are immutable'); END;
CREATE TRIGGER core_file_payload_chunk_sealed_insert BEFORE INSERT ON core_file_payload_chunks
WHEN EXISTS(SELECT 1 FROM core_workspace_versions WHERE sha256=NEW.sha256)
BEGIN SELECT RAISE(ABORT,'File payload is sealed'); END;
CREATE TRIGGER core_file_payload_chunk_sealed_delete BEFORE DELETE ON core_file_payload_chunks
WHEN EXISTS(SELECT 1 FROM core_workspace_versions WHERE sha256=OLD.sha256)
BEGIN SELECT RAISE(ABORT,'File payload is sealed'); END;
-- Purge only the last logical reference. Cascades remove its byte blocks.
CREATE TRIGGER core_workspace_payload_release AFTER DELETE ON core_workspace_versions
WHEN NOT EXISTS(SELECT 1 FROM core_workspace_versions WHERE sha256=OLD.sha256)
BEGIN DELETE FROM core_file_payloads WHERE sha256=OLD.sha256; END;
