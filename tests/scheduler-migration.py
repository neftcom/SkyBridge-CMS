#!/usr/bin/env python3
"""Verify the forward scheduler steps 42 -> 43 -> 44, preserving live jobs."""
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
raw44=(root/'install/update/core/000044.sql').read_bytes()
sha44=hashlib.sha256(raw44).hexdigest()
n=0
def ck(ok,label):
    global n
    assert ok,label
    n+=1
def objects(db):
    return {name:[kind,hashlib.sha256(sql.encode()).hexdigest()] for name,kind,sql in db.execute("SELECT name,type,sql FROM sqlite_schema WHERE sql IS NOT NULL AND substr(name,1,5)='core_' ORDER BY name")}
ck(sha==contract['steps']['43']==manifest['files']['core/000043.sql'],'pinned migration digest')
ck(sha44==contract['steps']['44']==manifest['files']['core/000044.sql'],'pinned control migration digest')
db=sqlite3.connect(':memory:',isolation_level=None)
db.executescript('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF;')
for name in base['base']:
    text=(core/name).read_text()
    if name=='schema.sql':
        suffix=(raw+raw44).decode()
        ck(text.endswith(suffix),'both forward DDL steps match fresh snapshot')
        text=text[:-len(suffix)]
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
ck(objects(db)==contract['objects']['43'],'exact schema 43 inventory')
ck(rows()==before,'committed migration does not rewrite existing data')
ck(db.execute('SELECT count(*) FROM core_scheduled_operations').fetchone()==(0,) and db.execute('SELECT count(*) FROM core_operation_events').fetchone()==(0,),'no synthetic jobs or historical events')
ck(db.execute('PRAGMA integrity_check').fetchall()==[('ok',)] and not db.execute('PRAGMA foreign_key_check').fetchall(),'integrity')
# Carry queued, leased, retrying and terminal jobs plus committed events across
# schema 44. New columns may not reinterpret any existing state.
states=[('queued',None,None,None),('queued','retry',None,None),('leased',None,'f'*32,50),
        ('completed',None,None,None),('denied','denied',None,None),('cancelled','cancelled',None,None)]
for i,(state,failure,token,until) in enumerate(states,1):
    job=f'{i:032x}'
    db.execute("""INSERT INTO core_scheduled_operations(job_id,actor_id,request_key,operation,input_json,execute_at,available_at,created_at,updated_at,state,attempts,revision,lease_token,lease_until,failure)
        VALUES(?,1,?,'content.archive','{}',10,10,1,1,?,2,3,?,?,?)""",(job,job,state,token,until,failure))
    db.execute("INSERT INTO core_operation_events(kind,actor_id,subject,revision,occurred_at) VALUES('scheduler.created',1,?,1,1)",(job,))
tables=[name for name,info in objects(db).items() if info[0]=='table' and name!='core_schema_migrations']
columns={t:[r[1] for r in db.execute(f'PRAGMA table_info({t})')] for t in tables}
def old_rows():
    return {t:db.execute('SELECT '+','.join('"'+c+'"' for c in columns[t])+' FROM '+t).fetchall() for t in tables}
before44=old_rows()
def migrate44():
    db.executescript('BEGIN IMMEDIATE;\n'+raw44.decode())
    db.execute('INSERT INTO core_schema_migrations VALUES(44,?,1,NULL)',(sha44,))
    db.execute('PRAGMA user_version=44')
migrate44()
ck(old_rows()==before44,'existing queue, receipts and domain rows unchanged inside 44')
db.rollback()
ck(objects(db)==contract['objects']['43'] and old_rows()==before44 and db.execute('PRAGMA user_version').fetchone()==(43,),'schema 44 rollback')
migrate44();db.commit()
ck(old_rows()==before44,'existing states, leases, attempts and events preserved')
ck(objects(db)==objects(base['fresh'](base['target'])),'fresh and migrated schema 44 DDL identical')
ck(db.execute('SELECT DISTINCT paused,repeat_seconds,occurrence_at,last_result_json FROM core_scheduled_operations').fetchall()==[(0,0,None,None)],'no implicit pause, repeat or result')
def rejects(statement,args=()):
    try: db.execute(statement,args)
    except sqlite3.IntegrityError: return True
    return False
ck(rejects("UPDATE core_scheduled_operations SET paused=1 WHERE state='leased'"),'leased job cannot be marked paused without revoking lease')
ck(rejects("UPDATE core_scheduled_operations SET repeat_seconds=1 WHERE job_id=?",('0'*31+'1',)),'recurring job must have occurrence')
ck(rejects("UPDATE core_scheduled_operations SET last_result_json='[]' WHERE job_id=?",('0'*31+'1',)),'result must be an object')
ck(db.execute('PRAGMA integrity_check').fetchall()==[('ok',)] and not db.execute('PRAGMA foreign_key_check').fetchall(),'schema 44 integrity')
print(f'PASS: {n} scheduler schema migration and data preservation checks; SQLite {sqlite3.sqlite_version}.')
