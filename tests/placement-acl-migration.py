#!/usr/bin/env python3
"""Schema 41 -> 42 adds optional policy without changing any old data/grants."""
from pathlib import Path
import hashlib,json,sqlite3,runpy
root=Path(__file__).resolve().parents[1]
core=root/'system/core'
base=runpy.run_path(str(root/'tests/content-unified-chain.py'))
contract=json.loads((core/'schema-contract.json').read_text())
manifest=json.loads((root/'install/update/manifest.json').read_text())
raw=(root/'install/update/core/000042.sql').read_bytes();sha=hashlib.sha256(raw).hexdigest()
n=0
def ck(ok,label):
    global n
    assert ok,label
    n+=1
def objects(db):
    return {name:[kind,hashlib.sha256(sql.encode()).hexdigest()] for name,kind,sql in db.execute("SELECT name,type,sql FROM sqlite_schema WHERE sql IS NOT NULL AND substr(name,1,5)='core_' ORDER BY name")}
ck(contract['steps']['42']==manifest['files']['core/000042.sql']==sha,'pinned migration digest')
db=sqlite3.connect(':memory:',isolation_level=None);db.executescript('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF;')
for f in base['base']:
    path=root/'tests/fixtures/content-access-41.sql' if f=='content-access.sql' else core/f
    text=path.read_text()
    if f=='schema.sql': text=text.split('-- Schema 43: durable local operations',1)[0]
    db.executescript(text)
db.execute('PRAGMA user_version=41')
db.execute('INSERT INTO core_schema_migrations VALUES(41,?,1,NULL)',(contract['steps']['41'],))
ck(objects(db)==contract['objects']['41'],'exact source inventory')
uid='1'*32
db.execute("INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,'forum','','',1,1,1,0,1,'{}')",(uid,))
db.execute("INSERT INTO core_content_types(type_key,title) VALUES('forum','Forum')")
db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES('forum','Forum','catalog')")
db.execute("INSERT INTO core_page_blocks(id,page_uid,module_id,position,config_json) VALUES(1,?,'@content',0,?)",(uid,json.dumps(dict(type='forum',set='forum',view='forum'))))
db.execute("INSERT INTO core_site_sections VALUES(?,1,'forum','forum','forum',NULL,'/forum')",(uid,))
db.execute("INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'alice','a@example.test','fixture',1,1)")
db.execute("UPDATE core_content_access SET visibility='assigned' WHERE type_key='forum'")
db.execute("INSERT INTO core_content_account_roles VALUES('forum',1,'editor')")
eid='c-'+'a'*32
db.execute("INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'forum','title','body','en','published',0,1,1)",(eid,))
db.execute("INSERT INTO core_content_members VALUES('forum',?)",(eid,))
tables=[name for name,info in objects(db).items() if info[0]=='table' and name!='core_schema_migrations']
def rows():return {t:db.execute(f'SELECT * FROM {t}').fetchall() for t in tables}
before=rows()
def migrate():
    db.executescript('BEGIN IMMEDIATE;\n'+raw.decode());db.execute('INSERT INTO core_schema_migrations VALUES(42,?,1,NULL)',(sha,));db.execute('PRAGMA user_version=42')
migrate();ck(rows()==before,'old rows preserved inside migration');db.rollback()
ck(objects(db)==contract['objects']['41'] and rows()==before and db.execute('PRAGMA user_version').fetchone()==(41,),'migration rollback preserves DDL and data')
migrate();db.commit();ck(objects(db)==contract['objects']['42'],'fresh and migrated DDL identical')
ck(rows()==before,'all old table rows unchanged')
ck(db.execute('SELECT count(*) FROM core_placement_access').fetchone()==(0,),'old blocks inherit, no implicit policy copies')
ck(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys after migration')
db.execute('INSERT INTO core_placement_access(block_id) VALUES(1)')
ck(db.execute('SELECT count(*) FROM core_placement_roles WHERE block_id=1').fetchone()==(6,),'common templates seed local roles')
ck(db.execute("SELECT permissions FROM core_content_roles WHERE type_key='forum' AND role_key='editor'").fetchone()==(39,),'type roles unchanged')
print(f'PASS: {n} local ACL migration and preservation checks; SQLite {sqlite3.sqlite_version}.')
