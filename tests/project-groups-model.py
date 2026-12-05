#!/usr/bin/env python3
"""Validate the project-group relationships on an isolated fixture, not a live site API."""
from pathlib import Path
import sqlite3

ROOT = Path(__file__).resolve().parents[1]
DDL = ROOT / 'system/core/project-groups.sql'
db = sqlite3.connect(':memory:', isolation_level=None)
# Focused fixture of existing account, owner and global-grant relationships.
# Full schema, access API, resource ACL, HTTP and module integration are separate.
db.executescript('''
PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF;
CREATE TABLE core_accounts(id INTEGER PRIMARY KEY,email_checked INTEGER NOT NULL DEFAULT 1,banned_until INTEGER NOT NULL DEFAULT 0) STRICT;
INSERT INTO core_accounts(id) VALUES(1),(2),(3),(4),(5),(6);
''')
db.executescript((ROOT/'system/core/access-schema.sql').read_text())
db.executescript('''
INSERT INTO core_site_owner(singleton,account_id) VALUES(1,6);
INSERT INTO core_group_records(kind,group_id,title,quota_bytes) VALUES('site','members','Members',1000);
INSERT INTO core_named_roles(scope_kind,scope_key,role_id,title) VALUES('site','','member','Member');
INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES('site','','group','members','member');
INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('site','','member','page.restricted');
INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES('site',1,'members'),('site',2,'members');
''')
db.executescript((ROOT/'system/core/schema.sql').read_text().split('-- Durable scheduler and committed operation events.\n',1)[1])
db.executescript(DDL.read_text())
a, b, c = (x*32 for x in 'abc')
n = 0

def check(ok, label):
    global n
    assert ok, label
    n += 1

def rejected(fn, label):
    try:
        db.execute('BEGIN')
        fn()
        db.execute('COMMIT')
    except sqlite3.IntegrityError:
        if db.in_transaction:
            db.execute('ROLLBACK')
        check(True, label)
        return
    raise AssertionError(label)

def group(g, owner):
    db.execute('INSERT INTO core_group_records(kind,group_id,title,owner_account_id,created_at) VALUES(\'project\',?,?,?,1)', (g, 'Project', owner))
    db.execute("INSERT INTO core_group_memberships(kind,group_id,account_id,state,joined_at) VALUES('project',?,?,'active',1)", (g, owner))

def role(g, role_id, permissions):
    db.execute('INSERT INTO core_named_roles(scope_kind,scope_key,role_id,title) VALUES(\'project\',?,?,?)', (g, role_id, role_id))
    db.executemany('INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES(\'project\',?,?,?)', [(g,role_id,p) for p in permissions])

def grants(g, actor, now=100):
    return {r[0] for r in db.execute('SELECT permission FROM core_project_grant_candidates WHERE group_id=? AND account_id=? AND banned_until<=?', (g,actor,now))}

# Creation with owner and active membership is atomic, even with cyclic FK.
db.execute('BEGIN');group(a,1);group(b,3);db.execute('COMMIT')
all_permissions = {r[0] for r in db.execute('SELECT permission FROM core_project_permissions')}
check(grants(a,1)==all_permissions and grants(b,1)==set(), 'owner authority is scoped')
check(grants(b,3)==all_permissions and grants(a,3)==set(), 'other owner authority is scoped')
rejected(lambda: db.execute('INSERT INTO core_group_records(kind,group_id,title,owner_account_id,created_at) VALUES(\'project\',?,?,2,1)',(c,'Orphan')), 'active owner must be an active member')
rejected(lambda: db.execute('DELETE FROM core_group_memberships WHERE kind=\'project\' AND group_id=? AND account_id=1',(a,)), 'cannot remove owner before transfer')
rejected(lambda: db.execute("UPDATE core_group_memberships SET state='invited',joined_at=NULL WHERE kind='project' AND group_id=? AND account_id=1",(a,)), 'owner must remain active')
role(a,'developer',['project.files.read','project.files.edit']);role(b,'developer',['project.files.read']);role(b,'reviewer',['project.content.read'])
db.execute("INSERT INTO core_group_memberships(kind,group_id,account_id,state,invited_by) VALUES('project',?,2,'invited',1)",(a,))
db.execute('INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES(\'project\',?,\'account\',2,?)',(a,'developer'))
check(grants(a,2)==set(), 'invited account has no effective project rights')
rejected(lambda: db.execute("INSERT INTO core_group_memberships(kind,group_id,account_id,state) VALUES('project',?,4,'active')",(a,)), 'active requires acceptance timestamp')
rejected(lambda: db.execute('INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES(\'project\',?,\'account\',2,?)',(a,'reviewer')), 'role from a different group rejected')
rejected(lambda: db.execute('INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES(\'project\',?,\'account\',2,?)',(b,'developer')), 'membership from a different group rejected')
for forbidden in ('files.upload','page.restricted','module.github.admin','project.create'):
    rejected(lambda p=forbidden: db.execute('INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES(\'project\',?,?,?)',(a,'developer',p)), 'site privilege not a project grant')
rejected(lambda: db.execute('INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES(\'site\',2,?)',(a,)), 'project group is not a global group')
rejected(lambda: db.execute('INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES(\'site\',\'\',\'group\',?,?)',(a,'member')), 'project group cannot receive site role')
rejected(lambda: db.execute('INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES(\'project\',?,\'account\',2,?)',(a,'member')), 'site role is not a project role')
db.execute("UPDATE core_group_memberships SET state='active',joined_at=2,revision=revision+1 WHERE kind='project' AND group_id=? AND account_id=2",(a,))
check(grants(a,2)=={'project.files.read','project.files.edit'} and not grants(b,2), 'accepted role is local')
db.execute("UPDATE core_group_records SET visibility='public' WHERE kind='project' AND group_id=?",(a,))
check(grants(a,4)==set(), 'public project metadata does not grant workspace access')
db.execute('UPDATE core_accounts SET banned_until=200 WHERE id=2')
check(grants(a,2)==set(), 'current ban denies project grant')
check(grants(a,2,200)=={'project.files.read','project.files.edit'}, 'expired ban is evaluated on request')
db.execute('UPDATE core_accounts SET banned_until=0,email_checked=0 WHERE id=2')
check(grants(a,2)==set(), 'unverified account denied')
db.execute('UPDATE core_accounts SET email_checked=1 WHERE id=2')
db.execute("INSERT INTO core_group_memberships(kind,group_id,account_id,state,joined_at) VALUES('project',?,6,'active',1)",(a,))
db.execute('INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES(\'project\',?,\'account\',6,?)',(a,'developer'))
check(grants(a,6)==set(), 'protected site owner excluded from public actor grants')
db.execute("DELETE FROM core_named_role_permissions WHERE scope_kind='project' AND scope_key=? AND role_id='developer' AND permission='project.files.edit'",(a,))
check(grants(a,2)=={'project.files.read'}, 'role revocation effective immediately')
# Transfer first; deletion of a former owner's membership cannot remove the group.
db.execute('BEGIN')
db.execute('UPDATE core_group_records SET owner_account_id=2,revision=revision+1 WHERE kind=\'project\' AND group_id=?',(a,))
db.execute('DELETE FROM core_group_memberships WHERE kind=\'project\' AND group_id=? AND account_id=1',(a,))
db.execute('COMMIT')
check(grants(a,2)==all_permissions and grants(a,1)==set(), 'transfer preserves project and changes owner only')
rejected(lambda: db.execute('DELETE FROM core_accounts WHERE id=2'), 'owning account requires explicit lifecycle resolution')
# Archival and detachment of owner preserve the project for explicit recovery.
db.execute('BEGIN')
db.execute("UPDATE core_group_records SET state='archived',owner_account_id=NULL,revision=revision+1 WHERE kind='project' AND group_id=?",(a,))
db.execute('COMMIT')
check(grants(a,2)==set() and grants(b,3)==all_permissions, 'archival revokes only local capabilities')
rejected(lambda: db.execute("UPDATE core_group_records SET state='active' WHERE kind='project' AND group_id=?",(a,)), 'orphan archive cannot activate')
check(db.execute('SELECT * FROM core_account_groups ORDER BY account_id').fetchall()==[(1,'members'),(2,'members')], 'site memberships unchanged')
check(db.execute('SELECT * FROM core_role_permissions').fetchall()==[('member','page.restricted')], 'site role permissions unchanged')
check(db.execute('SELECT quota_bytes FROM core_groups').fetchall()==[(1000,)], 'site quotas unchanged')
# Group removal cascades local relations; deleting a group does not delete accounts.
db.execute('DELETE FROM core_group_records WHERE kind=\'project\' AND group_id=?',(b,))
check(db.execute('SELECT count(*) FROM core_project_roles WHERE group_id=?',(b,)).fetchone()==(0,), 'local roles cascade')
check(db.execute('SELECT count(*) FROM core_accounts').fetchone()==(6,), 'accounts retained')
check(db.execute('PRAGMA foreign_key_check').fetchall()==[] and db.execute('PRAGMA quick_check').fetchall()==[('ok',)], 'relational integrity')
print(f'PASS: {n} proposed scoped-group identity, isolation, lifecycle and grant checks; SQLite {sqlite3.sqlite_version}.')
