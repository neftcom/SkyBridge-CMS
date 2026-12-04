#!/usr/bin/env python3
"""Exercise the proposed project DDL against the complete deployed core schema.

Checks full baseline inventory, forward migration and fresh schema equivalence; not a live upgrade.
Run with the project's qualified SQLite runtime for acceptance.
"""
from pathlib import Path
import re
import sqlite3
import hashlib
import json

ROOT = Path(__file__).resolve().parents[1]
CORE = ROOT / 'system/core'
CANDIDATE = CORE / 'project-groups.sql'
STEP = ROOT / 'install/update/core/000048.sql'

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
    assert files[-1] == 'project-groups.sql'
    for name in files[:-1]:
        db.executescript((CORE / name).read_text())
    before = objects(db)
    assert 'core_project_groups' not in before
    contract = json.loads((CORE/'schema-contract.json').read_text())
    old = {name:[kind,hashlib.sha256(sql.encode()).hexdigest()] for name,kind,sql in db.execute("SELECT name,type,sql FROM sqlite_schema WHERE name LIKE 'core_%' AND sql IS NOT NULL")}
    assert old == contract['objects']['47'], 'Baseline schema inventory differs from SQLite runtime'
    assert STEP.read_bytes() == CANDIDATE.read_bytes()
    assert hashlib.sha256(STEP.read_bytes()).hexdigest() == contract['steps']['48']
    assert json.loads((ROOT/'install/update/manifest.json').read_text())['files']['core/000048.sql'] == contract['steps']['48']
    db.executemany("INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)",
                   [(i, f'user{i}', f'user{i}@example.invalid', 'fixture') for i in range(1,5)])
    db.execute("INSERT INTO core_roles(role_id,title) VALUES('member','Member')")
    db.execute("INSERT INTO core_groups(group_id,title,quota_bytes) VALUES('members','Members',1000)")
    db.execute("INSERT INTO core_role_permissions VALUES('member','page.restricted')")
    db.execute("INSERT INTO core_group_roles VALUES('members','member')")
    db.execute("INSERT INTO core_account_groups VALUES(1,'members')")
    db.execute("INSERT INTO core_site_owner(singleton,account_id) VALUES(1,4)")
    accounts = db.execute('SELECT * FROM core_accounts ORDER BY id').fetchall()
    db.execute('PRAGMA user_version=47')
    db.executescript('BEGIN;\n' + STEP.read_text() + '\nPRAGMA user_version=48;\nCOMMIT;')
    fresh = connect()
    for name in files:
        fresh.executescript((CORE/name).read_text())
    assert objects(fresh) == objects(db), 'Fresh install and migration must be identical'
    fresh.close()
    after = objects(db)
    assert all(after.get(name) == sql for name, sql in before.items())
    assert db.execute('SELECT * FROM core_accounts ORDER BY id').fetchall() == accounts
    a, b = 'a'*32, 'b'*32
    for group, owner in ((a,1),(b,3)):
        db.execute('BEGIN')
        db.execute('INSERT INTO core_project_groups(group_id,title,owner_account_id,created_at) VALUES(?,?,?,1)', (group,'Project',owner))
        db.execute("INSERT INTO core_project_members(group_id,account_id,state,joined_at) VALUES(?,?,'active',1)", (group,owner))
        db.execute('COMMIT')
    db.execute("INSERT INTO core_project_roles(group_id,role_id,title) VALUES(?,'dev','Developer')", (a,))
    db.execute("INSERT INTO core_project_role_permissions VALUES(?,'dev','project.files.read')", (a,))
    db.execute("INSERT INTO core_project_members(group_id,account_id,state,invited_by) VALUES(?,2,'invited',1)", (a,))
    db.execute("INSERT INTO core_project_member_roles VALUES(?,2,'dev')", (a,))
    def grants(group, actor):
        return db.execute('SELECT permission FROM core_project_grant_candidates WHERE group_id=? AND account_id=? AND banned_until<=100', (group,actor)).fetchall()
    assert not grants(a,2)
    db.execute("UPDATE core_project_members SET state='active',joined_at=2 WHERE group_id=? AND account_id=2", (a,))
    assert grants(a,2) == [('project.files.read',)] and not grants(b,2)
    rejected(db, "INSERT INTO core_project_role_permissions VALUES(?,'dev','page.restricted')", (a,))
    rejected(db, 'INSERT INTO core_account_groups VALUES(2,?)', (a,))
    rejected(db, 'DELETE FROM core_accounts WHERE id=1')
    db.execute('UPDATE core_accounts SET banned_until=101 WHERE id=2')
    assert not grants(a,2)
    db.execute('UPDATE core_accounts SET banned_until=0 WHERE id=2')
    assert grants(a,2)
    assert db.execute('SELECT * FROM core_account_groups').fetchall() == [(1,'members')]
    assert db.execute('SELECT quota_bytes FROM core_groups').fetchall() == [(1000,)]
    # Retain an auditable history and pending transfer through snapshot/restore.
    db.execute("INSERT INTO core_project_events(group_id,actor_account_id,group_revision,action,detail_json,created_at) VALUES(?,1,1,'create','{}',1)", (a,))
    db.execute("INSERT INTO core_project_owner_offers VALUES(?,1,2,1,1)", (a,))
    rejected(db, 'DELETE FROM core_project_groups WHERE group_id=?', (a,))
    rejected(db, "INSERT INTO core_project_events(group_id,actor_account_id,group_revision,action,detail_json,created_at) VALUES(?,1,1,'duplicate','{}',1)", (a,))
    rejected(db, 'INSERT INTO core_project_owner_offers VALUES(?,3,2,1,1)', (b,))
    check(db)
    backup = connect()
    db.backup(backup)
    check(backup)
    assert objects(backup) == objects(db)
    for table in ('core_project_groups','core_project_members','core_project_roles','core_project_member_roles','core_project_role_permissions','core_project_permissions','core_project_events','core_project_owner_offers'):
        # Compare complete rows independently of physical row order.
        assert sorted(backup.execute('SELECT * FROM '+table).fetchall(), key=repr) == sorted(db.execute('SELECT * FROM '+table).fetchall(), key=repr)
    backup.close()
    db.close()
    print('PASS: full core DDL coexistence, scoped grants, owner deletion guard and SQLite backup roundtrip; SQLite '+sqlite3.sqlite_version)

if __name__ == '__main__':
    main()
