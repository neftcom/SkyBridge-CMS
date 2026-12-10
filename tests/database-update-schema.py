#!/usr/bin/env python3
"""Verify the single core baseline and transaction boundaries independently of PDO."""
import re
import sqlite3
import json
import hashlib
import tempfile
from pathlib import Path
root = Path(__file__).resolve().parents[1] / "system/core"
base = ["schema.sql","module-store.sql","access-schema.sql","content-schema.sql","content-language.sql",
        "site-sections.sql","content-pages.sql","content-access.sql","content-delivery.sql","content-import.sql","branding.sql","project-groups.sql","workspaces.sql","paid-entitlements.sql","../database/title-index-sqlite.sql"]
baseline = int(re.search(r'const CMS_DB_BASE=(\d+);',(root/'db-migrations.php').read_text())[1])
target = int(re.search(r'const CMS_DB_SCHEMA=(\d+);',(root/'db.php').read_text())[1])
n = 0
def check(ok):
    global n
    assert ok
    n += 1
def objects(db):
    return db.execute("SELECT name,type,sql FROM sqlite_schema WHERE sql IS NOT NULL AND substr(name,1,5)='core_' ORDER BY name").fetchall()
def base_db(db):
    db.execute("PRAGMA foreign_keys=ON")
    for schema_file in base:
        db.executescript((root/schema_file).read_text())
    for v, sha in contract['steps'].items():
        db.execute('INSERT INTO core_schema_migrations VALUES(?,?,1,NULL)', (int(v),sha))
    db.execute(f"PRAGMA user_version={target}")
    db.commit()
check((baseline,target)==(69,70))
contract=json.loads((root/'schema-contract.json').read_text())
check((contract['format'],contract['base'],contract['target'])==(1,69,70))
check(set(contract['steps'])=={'70'} and set(contract['objects'])=={'69'})
updates=root.parent.parent/'install/update'
migration=updates/'core/000070.sql'
check(hashlib.sha256(migration.read_bytes()).hexdigest()==contract['steps']['70'])
check(json.loads((updates/'manifest.json').read_text())=={'format':1,'files':{'core/000070.sql':contract['steps']['70']}})
check(not (root/'content-schema-40.sql').exists())
check(list(updates.rglob('*.sql'))==[migration])
legacy=sqlite3.connect(':memory:')
legacy.execute('PRAGMA foreign_keys=ON')
fixture=root.parent.parent/'docs/experiments/access-services-03/tests/schema69-fixture.sql'
for name in base:
    legacy.executescript((fixture if name=='paid-entitlements.sql' else root/name).read_text())
check({name:[kind,hashlib.sha256(sql.encode()).hexdigest()] for name,kind,sql in objects(legacy)}==contract['objects']['69'])
legacy.execute('PRAGMA user_version=69')
legacy.executescript('BEGIN IMMEDIATE;\n'+migration.read_text()+'\nCOMMIT;')
expected70=sqlite3.connect(':memory:')
base_db(expected70)
check(objects(legacy)==objects(expected70))
check(legacy.execute('PRAGMA foreign_key_check').fetchall()==[])
legacy.close();expected70.close()
with tempfile.TemporaryDirectory() as temp:
    path = Path(temp)/"site.sqlite3"
    db = sqlite3.connect(path)
    base_db(db)
    expected = sqlite3.connect(":memory:")
    base_db(expected)
    check(objects(db)==objects(expected))
    check(db.execute("PRAGMA user_version").fetchone()==(target,))
    check(db.execute("SELECT count(*) FROM core_schema_migrations").fetchone()==(target-baseline,))
    indexes={r[0] for r in db.execute("SELECT name FROM sqlite_schema WHERE type='index'")}
    check({'core_content_entries_public','core_content_reply_order','core_media_public_path','core_content_entries_moderation_type','core_page_blocks_module'}<=indexes)
    check(db.execute("SELECT sql FROM sqlite_schema WHERE name='core_content_entries_public'").fetchone()==
          ("CREATE INDEX core_content_entries_public ON core_content_entries(type_key,state,publish_at DESC,created_at DESC,entry_id) WHERE thread_id IS NULL",))
    db.execute("INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES('fixture','fixture@example.test','hash',1,1)")
    db.execute("INSERT INTO core_user_sessions VALUES(?,?,?,?)",("a"*64,1,"https://example.test",2000000000))
    db.executemany("INSERT INTO core_account_challenges(email,purpose,origin,token_hash,account_id,account_revision,owner_context,credential_hash,issued_at,expires_at) VALUES(?,?,?,?,?,?,?,?,?,?)",[
        ("new@example.test","register","https://example.test","b"*64,None,None,None,None,1,1801),
        ("fixture@example.test","reset","https://example.test","c"*64,1,1,0,"e"*64,1,1801),
        ("changed@example.test","email-change","https://example.test","d"*64,1,1,0,"e"*64,1,1801),
    ])
    db.execute("INSERT INTO core_native_device_requests VALUES(?,?,?,?,?,?,?,?,?,?,?,?)",("f"*64,"1"*64,"skybridge-android","https://example.test","account.read",1,601,6,5,"pending",None,None))
    db.execute("INSERT INTO core_native_grants VALUES(?,?,?,?,?,?,?,?,?,?,?)",("2"*32,1,"3"*64,"skybridge-android","https://example.test","account.read","4"*64,"5"*64,1,901,2592001))
    db.execute("INSERT INTO core_native_refresh_spent VALUES(?,?)",("6"*64,"2"*32))
    db.commit()
    db.execute("VACUUM INTO ?",(str(Path(temp)/"checkpoint.sqlite3"),))
    copy=sqlite3.connect(Path(temp)/"checkpoint.sqlite3")
    copy.execute("PRAGMA foreign_keys=ON")
    copy.execute("DELETE FROM core_account_challenges")
    copy.execute("DELETE FROM core_user_sessions")
    copy.execute("DELETE FROM core_native_device_requests")
    copy.execute("DELETE FROM core_native_grants")
    copy.commit()
    copy.execute("VACUUM")
    check(objects(copy)==objects(expected))
    check(copy.execute("PRAGMA user_version").fetchone()==(target,))
    check(copy.execute("SELECT count(*) FROM core_user_sessions").fetchone()==(0,))
    check(db.execute("SELECT count(*) FROM core_user_sessions").fetchone()==(1,))
    check(copy.execute("SELECT count(*) FROM core_account_challenges").fetchone()==(0,))
    check(db.execute("SELECT count(*) FROM core_account_challenges").fetchone()==(3,))
    check(all(token.encode() not in (Path(temp)/"checkpoint.sqlite3").read_bytes() for token in ("b"*64,"c"*64,"d"*64)))
    for table in ("core_native_device_requests","core_native_grants","core_native_refresh_spent"):
        check(copy.execute(f"SELECT count(*) FROM {table}").fetchone()==(0,))
        check(db.execute(f"SELECT count(*) FROM {table}").fetchone()==(1,))
    check(all(token.encode() not in (Path(temp)/"checkpoint.sqlite3").read_bytes() for token in ("f"*64,"1"*64,"2"*32,"3"*64,"4"*64,"5"*64,"6"*64)))
    check(copy.execute("PRAGMA integrity_check").fetchall()==[("ok",)])
    # Exercise generic transactional DDL using an isolated prospective step,
    # never ship a synthetic next migration in the actual package.
    db.execute("BEGIN IMMEDIATE")
    db.execute("CREATE INDEX core_fixture_future ON core_accounts(created_at)")
    db.execute(f"PRAGMA user_version={target+1}")
    db.execute("INSERT INTO core_schema_migrations VALUES(?,?,1,'checkpoint')",(target+1,"a"*64))
    db.rollback()
    check(objects(db)==objects(expected))
    check(db.execute("PRAGMA user_version").fetchone()==(target,))
    check(db.execute("SELECT count(*) FROM core_schema_migrations").fetchone()==(target-baseline,))
    check(db.execute("SELECT login FROM core_accounts").fetchone()==("fixture",))
    check(db.execute("PRAGMA integrity_check").fetchall()==[("ok",)])
    check(db.execute("PRAGMA foreign_key_check").fetchall()==[])
    # A writer on a different connection invalidates a prepared snapshot.
    other=sqlite3.connect(path)
    epoch=db.execute("PRAGMA data_version").fetchone()[0]
    other.execute("UPDATE core_accounts SET login='changed'")
    other.commit()
    db.execute("BEGIN")
    db.execute("UPDATE core_module_schema SET updated_at=updated_at WHERE 0")
    check(db.execute("PRAGMA data_version").fetchone()[0]!=epoch)
    db.rollback()
    other.close();copy.close();db.close();expected.close()
print(f"PASS: {n} baseline DDL, rollback, snapshot and concurrent-change checks; SQLite {sqlite3.sqlite_version}.")
