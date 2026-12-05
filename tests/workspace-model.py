#!/usr/bin/env python3
"""Relational regression for the real workspace DDL, with a focused core fixture."""
from pathlib import Path
import hashlib
import sqlite3

ROOT = Path(__file__).resolve().parents[1]
DDL = ROOT / 'system/core/workspaces.sql'

db = sqlite3.connect(':memory:', isolation_level=None)
db.executescript('''
PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF;
CREATE TABLE core_accounts(id INTEGER PRIMARY KEY) STRICT;
CREATE TABLE core_group_records(site_group_id TEXT UNIQUE,project_group_id TEXT UNIQUE) STRICT;
CREATE TABLE core_project_roles(group_id TEXT NOT NULL REFERENCES core_group_records(project_group_id),role_id TEXT NOT NULL,PRIMARY KEY(group_id,role_id)) STRICT;
INSERT INTO core_accounts VALUES(1),(2),(3);
INSERT INTO core_group_records(site_group_id) VALUES('members');
''')
db.executescript((ROOT/'system/core/schema.sql').read_text().split('-- Durable scheduler and committed operation events.\n',1)[1])
db.executescript(DDL.read_text())
a,b,w,x,f,g,n,m = (c*32 for c in 'abcdef12')
checks = 0

def ck(ok, label):
    global checks
    assert ok, label
    checks += 1

def reject(fn, label):
    db.execute('BEGIN')
    try:
        fn()
        db.execute('COMMIT')
    except sqlite3.IntegrityError:
        if db.in_transaction:
            db.execute('ROLLBACK')
        ck(True,label)
        return
    raise AssertionError(label)

def folder(space,node,parent,name):
    db.execute("INSERT INTO core_workspace_nodes(workspace_id,node_id,parent_id,name,kind,created_at,updated_at) VALUES(?,?,?,?,'folder',1,1)",(space,node,parent,name))

def policy(space,scope):
    db.execute('INSERT INTO core_workspace_policies(workspace_id,scope_id) VALUES(?,?)',(space,scope))

def version(space,node,number,body):
    digest=hashlib.sha256(body).hexdigest()
    if db.execute('INSERT INTO core_file_payloads VALUES(?,?) ON CONFLICT(sha256) DO NOTHING',(digest,len(body))).rowcount:
        for ordinal,start in enumerate(range(0,len(body),262144)):
            db.execute('INSERT INTO core_file_payload_chunks VALUES(?,?,?)',(digest,ordinal,body[start:start+262144]))
    db.execute('INSERT INTO core_workspace_versions VALUES(?,?,?,?,?,?,1,1)',(space,node,number,'application/octet-stream',len(body),digest))

for group in (a,b):
    db.execute('INSERT INTO core_group_records(project_group_id) VALUES(?)',(group,))
    db.execute('INSERT INTO core_project_roles VALUES(?,?)',(group,'reader'))
for space,owner in ((w,1),(x,3)):
    db.execute('INSERT INTO core_workspaces(workspace_id,owner_account_id,created_at) VALUES(?,?,1)',(space,owner))
folder(w,f,None,'src');policy(w,f)
folder(x,g,None,'src');policy(x,g)
folder(w,g,f,'nested')
ck(db.execute('SELECT public_mask,registered_mask FROM core_workspace_policies WHERE workspace_id=? AND scope_id=?',(w,f)).fetchone()==(0,0),'closed defaults')
reject(lambda:folder(w,n,g,'../escape'),'path traversal name')
reject(lambda:folder(w,n,g,'a\\b'),'backslash name')
reject(lambda:folder(w,n,f,'nested'),'duplicate sibling name')
reject(lambda:folder(w,n,m,'missing'),'missing parent')
reject(lambda:policy(w,g),'no child policy override')
reject(lambda:db.execute('UPDATE core_workspace_nodes SET parent_id=? WHERE workspace_id=? AND node_id=?',(g,w,f)),'retained policy / cycle')
reject(lambda:db.execute('UPDATE core_workspace_nodes SET parent_id=? WHERE workspace_id=? AND node_id=?',(g,w,g)),'self cycle')
reject(lambda:db.execute('UPDATE core_workspaces SET owner_account_id=3 WHERE workspace_id=?',(w,)),'one active namespace per owner')
reject(lambda:db.execute('UPDATE core_workspaces SET owner_account_id=NULL WHERE workspace_id=?',(w,)),'active tree must retain owner')
reject(lambda:db.execute('DELETE FROM core_accounts WHERE id=1'),'ownership must be resolved')
reject(lambda:db.execute("UPDATE core_workspace_policies SET public_mask=4 WHERE workspace_id=? AND scope_id=?",(w,f)),'guest cannot write')
reject(lambda:db.execute("UPDATE core_workspace_policies SET registered_mask=64 WHERE workspace_id=? AND scope_id=?",(w,f)),'registered audience cannot delegate sharing')
db.execute('INSERT INTO core_workspace_grants(workspace_id,scope_id,principal,account_id,mask) VALUES(?,?,\'account\',2,3)',(w,f))
db.execute('INSERT INTO core_workspace_grants(workspace_id,scope_id,principal,project_group_id,role_id,mask) VALUES(?,?,\'project_role\',?,\'reader\',1)',(w,f,b))
reject(lambda:db.execute('INSERT INTO core_workspace_grants(workspace_id,scope_id,principal,account_id,mask) VALUES(?,?,\'account\',2,1)',(w,f)),'duplicate principal')
reject(lambda:db.execute('INSERT INTO core_workspace_grants(workspace_id,scope_id,principal,project_group_id,role_id,mask) VALUES(?,?,\'project_role\',?,\'missing\',1)',(w,f,b)),'role must exist in named project')
reject(lambda:db.execute('INSERT INTO core_workspace_grants(workspace_id,scope_id,principal,account_id,site_group_id,mask) VALUES(?,?,\'account\',2,\'members\',1)',(w,f)),'ambiguous principal rejected')
reject(lambda:db.execute('INSERT INTO core_workspace_grants(workspace_id,scope_id,principal,account_id,mask) VALUES(?,?,\'account\',2,1)',(x,f)),'cross-workspace policy reference rejected')
body=(b'\x00<?php echo "stored data";?>\xff'*10000)
db.execute('BEGIN')
db.execute("INSERT INTO core_workspace_nodes(workspace_id,node_id,parent_id,name,kind,head_version,created_at,updated_at) VALUES(?,?,?,'main.php','file',1,1,1)",(w,n,g))
version(w,n,1,body)
db.execute('COMMIT')
ck(db.execute('SELECT count(*) FROM core_file_payload_chunks').fetchone()[0]>1,'chunked binary data')
reject(lambda:folder(w,m,n,'child'),'file cannot be a parent')
reject(lambda:version(w,g,1,b'bad'),'folder cannot have file version')
reject(lambda:db.execute('UPDATE core_workspace_versions SET bytes=0 WHERE workspace_id=? AND node_id=?',(w,n)),'immutable version')
reject(lambda:db.execute('UPDATE core_file_payload_chunks SET data=? WHERE sha256=?',(b'x',hashlib.sha256(body).hexdigest())),'immutable bytes')
reject(lambda:db.execute('UPDATE core_workspace_nodes SET head_version=99 WHERE workspace_id=? AND node_id=?',(w,n)),'missing head rejected at commit')
db.execute('BEGIN');version(w,n,2,b'new');db.execute('UPDATE core_workspace_nodes SET head_version=2,revision=2 WHERE workspace_id=? AND node_id=?',(w,n));db.execute('COMMIT')
ck(db.execute('SELECT version FROM core_workspace_versions WHERE workspace_id=? AND node_id=? ORDER BY version',(w,n)).fetchall()==[(1,),(2,)],'versions retained')
db.execute('UPDATE core_workspace_nodes SET deleted_at=5 WHERE workspace_id=? AND node_id=?',(w,f))
ck(db.execute('SELECT count(*) FROM core_workspace_nodes WHERE workspace_id=?',(w,)).fetchone()==(3,),'soft-delete preserves children')
folder(w,m,None,'src');policy(w,m)
reject(lambda:db.execute('UPDATE core_workspace_nodes SET deleted_at=NULL WHERE workspace_id=? AND node_id=?',(w,f)),'restore name conflict rejected')
db.execute('UPDATE core_workspace_nodes SET name=\'replacement\' WHERE workspace_id=? AND node_id=?',(w,m))
db.execute('UPDATE core_workspace_nodes SET deleted_at=NULL WHERE workspace_id=? AND node_id=?',(w,f))
# A policy can move with a promoted scope; demotion must remove the old one.
db.execute('BEGIN');db.execute('UPDATE core_workspace_nodes SET parent_id=NULL WHERE workspace_id=? AND node_id=?',(w,g));policy(w,g);db.execute('COMMIT')
reject(lambda:db.execute('UPDATE core_workspace_nodes SET parent_id=? WHERE workspace_id=? AND node_id=?',(f,w,g)),'cannot retain ACL below root')
db.execute('BEGIN');db.execute('DELETE FROM core_workspace_policies WHERE workspace_id=? AND scope_id=?',(w,g));db.execute('UPDATE core_workspace_nodes SET parent_id=? WHERE workspace_id=? AND node_id=?',(f,w,g));db.execute('COMMIT')
ck(db.execute('SELECT parent_id FROM core_workspace_nodes WHERE workspace_id=? AND node_id=?',(w,g)).fetchone()==(f,),'atomic scope demotion')
db.execute('DELETE FROM core_project_roles WHERE group_id=? AND role_id=\'reader\'',(b,))
ck(db.execute('SELECT count(*) FROM core_workspace_grants WHERE principal=\'project_role\'').fetchone()==(0,),'role deletion revokes grant')
db.execute('DELETE FROM core_accounts WHERE id=2')
ck(db.execute('SELECT count(*) FROM core_workspace_grants WHERE principal=\'account\'').fetchone()==(0,),'account deletion revokes grant')
ck(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys')
ck(db.execute('PRAGMA integrity_check').fetchall()==[('ok',)],'database integrity')
backup=sqlite3.connect(':memory:');db.backup(backup)
for v,expected in ((1,body),(2,b'new')):
    parts=backup.execute('SELECT c.data FROM core_workspace_versions v JOIN core_file_payload_chunks c USING(sha256) WHERE v.workspace_id=? AND v.node_id=? AND v.version=? ORDER BY c.ordinal',(w,n,v)).fetchall()
    restored=b''.join(r[0] for r in parts)
    record=backup.execute('SELECT bytes,sha256 FROM core_workspace_versions WHERE workspace_id=? AND node_id=? AND version=?',(w,n,v)).fetchone()
    ck(restored==expected and record==(len(restored),hashlib.sha256(restored).hexdigest()),'verified version in backup')
backup.close();db.close()
print(f'PASS: {checks} workspace DDL, isolation, lifecycle and backup checks; SQLite {sqlite3.sqlite_version}.')
