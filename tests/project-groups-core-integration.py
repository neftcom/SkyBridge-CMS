#!/usr/bin/env python3
"""Exercise project groups against the complete current installation schema.

Checks the consolidated installation DDL, clean receipts and full-schema coexistence.
Run with the project's qualified SQLite runtime for acceptance.
"""
from pathlib import Path
import re
import sqlite3
import json

ROOT = Path(__file__).resolve().parents[1]
CORE = ROOT / 'system/core'

def connect():
    db = sqlite3.connect(':memory:', isolation_level=None)
    db.execute('PRAGMA foreign_keys=ON')
    db.execute('PRAGMA trusted_schema=OFF')
    return db

def objects(db):
    return dict(db.execute("SELECT name,sql FROM sqlite_schema WHERE name LIKE 'core_%' AND sql IS NOT NULL"))

def check(db):
    assert db.execute('PRAGMA foreign_key_check').fetchall() == []
    assert db.execute('PRAGMA integrity_check').fetchall() == [('ok',)]

def rejected(db, sql, args=()):
    try:
        db.execute(sql, args)
    except sqlite3.IntegrityError:
        return
    raise AssertionError('Expected integrity rejection: ' + sql)

def main():
    # Use the actual ordered installation inputs, not a second hand-written schema.
    source = (CORE / 'db-migrations.php').read_text()
    match = re.search(r'function cms_core_base_sql\(\): array\s*\{\s*\$files=\[(.*?)\];', source, re.S)
    assert match, 'Installation schema declaration changed; review integration'
    files = re.findall(r"'([^']+\.sql)'", match.group(1))
    assert files and 'access-schema.sql' in files
    db = connect()
    assert 'project-groups.sql' in files
    for name in files:
        db.executescript((CORE/name).read_text())
    target = int(re.search(r'const CMS_DB_SCHEMA=(\d+);',(CORE/'db.php').read_text())[1])
    baseline = int(re.search(r'const CMS_DB_BASE=(\d+);',source)[1])
    assert (baseline,target)==(69,70)
    db.execute(f'PRAGMA user_version={target}')
    before = objects(db)
    assert 'core_project_groups' in before
    contract=json.loads((CORE/'schema-contract.json').read_text())
    assert (contract['base'],contract['target'])==(baseline,target)
    assert json.loads((ROOT/'install/update/manifest.json').read_text()) == {'format':1,'files':{'core/000070.sql':contract['steps']['70']}}
    for v,sha in contract['steps'].items():
        db.execute('INSERT INTO core_schema_migrations VALUES(?,?,1,NULL)',(int(v),sha))
    assert db.execute('SELECT count(*) FROM core_schema_migrations').fetchone() == (target-baseline,)
    db.executemany("INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)",
                   [(i, f'user{i}', f'user{i}@example.invalid', 'fixture') for i in range(1,5)])
    db.execute("INSERT INTO core_named_roles(scope_kind,scope_key,role_id,title) VALUES('site','','member','Member')")
    db.execute("INSERT INTO core_group_records(kind,group_id,title,quota_bytes) VALUES('site','members','Members',1000)")
    db.execute("INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('site','','member','page.restricted')")
    db.execute("INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES('site','','group','members','member')")
    db.execute("INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES('site',1,'members')")
    db.execute("INSERT INTO core_site_owner(singleton,account_id) VALUES(1,4)")
    accounts = db.execute('SELECT * FROM core_accounts ORDER BY id').fetchall()
    fresh = connect()
    for name in files:
        fresh.executescript((CORE/name).read_text())
    assert objects(fresh) == before
    fresh.close()
    assert db.execute('SELECT * FROM core_accounts ORDER BY id').fetchall() == accounts
    a, b = 'a'*32, 'b'*32
    for group, owner in ((a,1),(b,3)):
        db.execute('BEGIN')
        db.execute('INSERT INTO core_group_records(kind,group_id,title,owner_account_id,created_at) VALUES(\'project\',?,?,?,1)', (group,'Project',owner))
        db.execute("INSERT INTO core_group_memberships(kind,group_id,account_id,state,joined_at) VALUES('project',?,?,'active',1)", (group,owner))
        db.execute('COMMIT')
    db.execute("INSERT INTO core_named_roles(scope_kind,scope_key,role_id,title) VALUES('project',?,'dev','Developer')", (a,))
    db.execute("INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('project',?,'dev','project.files.read')", (a,))
    db.execute("INSERT INTO core_group_memberships(kind,group_id,account_id,state,invited_by) VALUES('project',?,2,'invited',1)", (a,))
    db.execute("INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES('project',?,'account',2,'dev')", (a,))
    def grants(group, actor):
        return db.execute('SELECT permission FROM core_project_grant_candidates WHERE group_id=? AND account_id=? AND banned_until<=100', (group,actor)).fetchall()
    assert not grants(a,2)
    db.execute("UPDATE core_group_memberships SET state='active',joined_at=2 WHERE kind='project' AND group_id=? AND account_id=2", (a,))
    assert grants(a,2) == [('project.files.read',)] and not grants(b,2)
    rejected(db, "INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('project',?,'dev','page.restricted')", (a,))
    rejected(db, 'INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES(\'site\',2,?)', (a,))
    rejected(db, 'DELETE FROM core_accounts WHERE id=1')
    db.execute('UPDATE core_accounts SET banned_until=101 WHERE id=2')
    assert not grants(a,2)
    db.execute('UPDATE core_accounts SET banned_until=0 WHERE id=2')
    assert grants(a,2)
    assert db.execute('SELECT * FROM core_account_groups').fetchall() == [(1,'members')]
    assert db.execute('SELECT quota_bytes FROM core_groups').fetchall() == [(1000,)]
    # Retain an auditable history and pending transfer through snapshot/restore.
    db.execute("INSERT INTO core_operation_events(subject,actor_id,revision,kind,detail_json,occurred_at) VALUES(?,1,1,'project.create','{}',1)", (a,))
    db.execute("INSERT INTO core_project_owner_offers VALUES(?,1,2,1,1)", (a,))
    rejected(db, 'DELETE FROM core_group_records WHERE kind=\'project\' AND group_id=?', (a,))
    rejected(db, "INSERT INTO core_operation_events(subject,actor_id,revision,kind,detail_json,occurred_at) VALUES(?,1,1,'project.metadata','{}',1)", (a,))
    rejected(db, 'INSERT INTO core_project_owner_offers VALUES(?,3,2,1,1)', (b,))
    check(db)
    backup = connect()
    db.backup(backup)
    check(backup)
    assert objects(backup) == objects(db)
    for table in ('core_project_groups','core_project_members','core_project_roles','core_project_member_roles','core_project_role_permissions','core_project_permissions','core_operation_events','core_project_owner_offers'):
        # Compare complete rows independently of physical row order.
        assert sorted(backup.execute('SELECT * FROM '+table).fetchall(), key=repr) == sorted(db.execute('SELECT * FROM '+table).fetchall(), key=repr)
    backup.close()
    db.close()
    print('PASS: full core DDL coexistence, scoped grants, owner deletion guard and SQLite backup roundtrip; SQLite '+sqlite3.sqlite_version)

if __name__ == '__main__':
    main()
