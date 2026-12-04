-- Structural projection fixture; malformed ancestry is deliberate to test fail-closed reads.
CREATE TABLE core_workspace_nodes(workspace_id TEXT NOT NULL,node_id TEXT NOT NULL,parent_id TEXT,name TEXT NOT NULL,kind TEXT NOT NULL,deleted_at INTEGER,PRIMARY KEY(workspace_id,node_id)) STRICT, WITHOUT ROWID;
INSERT INTO core_workspace_nodes VALUES
 ('one','root',NULL,'Alpha','folder',NULL),('one','sub','root','sub','folder',NULL),('one','file','sub','a.txt','file',NULL),
 ('one','deep','sub','deep','folder',NULL),('one','trash','root','trash','folder',3),('one','hidden','trash','hidden','folder',NULL),
 ('one','other',NULL,'Beta','folder',NULL),('one','other-file','other','b.txt','file',NULL),
 ('two','root',NULL,'Private','folder',NULL),('two','sub','root','private sub','folder',NULL),('two','secret','sub','secret.txt','file',NULL),
 ('broken','cycle-a','cycle-b','a','folder',NULL),('broken','cycle-b','cycle-a','b','folder',NULL),
 ('broken','missing','absent','missing','file',NULL),('broken','bad-parent',NULL,'not folder','file',NULL),('broken','bad-child','bad-parent','child','file',NULL);
