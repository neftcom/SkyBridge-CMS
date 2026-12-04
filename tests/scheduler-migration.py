#!/usr/bin/env python3
"""Preserve schema-42 data and verify the exact forward step against current DDL."""
import hashlib
import json
from pathlib import Path
import runpy
import sqlite3

root=Path(__file__).resolve().parents[1]
core=root/'system/core'
base=runpy.run_path(str(root/'tests/content-unified-chain.py'))
contract=json.loads((core/'schema-contract.json').read_text())
manifest=json.loads((root/'install/update/manifest.json').read_text())
raw=(root/'install/update/core/000043.sql').read_bytes()
sha=hashlib.sha256(raw).hexdigest()
n=0
def ck(ok,label):
    global n
    assert ok,label
    n+=1
def objects(db):
    return {name:[kind,hashlib.sha256(sql.encode()).hexdigest()] for name,kind,sql in db.execute("SELECT name,type,sql FROM sqlite_schema WHERE sql IS NOT NULL AND substr(name,1,5)='core_' ORDER BY name")}
ck(sha==contract['steps']['43']==manifest['files']['core/000043.sql'],'pinned migration digest')
db=sqlite3.connect(':memory:',isolation_level=None)
db.executescript('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF;')
for name in base['base']:
    text=(core/name).read_text()
    if name=='schema.sql':
        ck(text.endswith(raw.decode()),'migration DDL matches fresh snapshot')
        text=text[:-len(raw.decode())]
    db.executescript(text)
db.execute('PRAGMA user_version=42')
for version in (41,42):
    db.execute('INSERT INTO core_schema_migrations VALUES(?,?,1,NULL)',(version,contract['steps'][str(version)]))
ck(objects(db)==contract['objects']['42'],'exact schema 42 inventory')
db.execute("INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'fixture','fixture@example.test','fixture',1,1)")
db.execute("INSERT INTO core_content_types(type_key,title) VALUES('forum','Forum')")
db.execute("INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'forum','Fixture','Body','en','published',0,1,1)",('c-'+'a'*32,))
tables=[name for name,info in objects(db).items() if info[0]=='table' and name!='core_schema_migrations']
def rows(): return {t:db.execute(f'SELECT * FROM {t}').fetchall() for t in tables}
before=rows()
def migrate():
    db.executescript('BEGIN IMMEDIATE;\n'+raw.decode())
    db.execute('INSERT INTO core_schema_migrations VALUES(43,?,1,NULL)',(sha,))
    db.execute('PRAGMA user_version=43')
migrate()
ck(rows()==before,'all old rows retained')
db.rollback()
ck(objects(db)==contract['objects']['42'] and rows()==before and db.execute('PRAGMA user_version').fetchone()==(42,),'full rollback')
migrate();db.commit()
ck(objects(db)==objects(base['fresh'](base['target'])),'fresh and migrated DDL identical')
ck(rows()==before,'committed migration does not rewrite existing data')
ck(db.execute('SELECT count(*) FROM core_scheduled_operations').fetchone()==(0,) and db.execute('SELECT count(*) FROM core_operation_events').fetchone()==(0,),'no synthetic jobs or historical events')
ck(db.execute('PRAGMA integrity_check').fetchall()==[('ok',)] and not db.execute('PRAGMA foreign_key_check').fetchall(),'integrity')
print(f'PASS: {n} scheduler schema migration and data preservation checks; SQLite {sqlite3.sqlite_version}.')
