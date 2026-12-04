#!/usr/bin/env python3
"""Verify actual schema 40 -> 41 migration, canonical membership and rollback."""
from pathlib import Path
import hashlib
import json
import runpy
import sqlite3
import subprocess

root = Path(__file__).resolve().parents[1]
core = root / 'system/core'
base = ('schema.sql', 'module-store.sql', 'access-schema.sql', 'content-schema.sql',
        'content-language.sql', 'site-sections.sql', 'content-pages.sql', 'content-access.sql',
        'content-delivery.sql', 'content-import.sql', 'branding.sql')
audit = runpy.run_path(str(root / 'docs/tools/u2-placement-audit.py'))
contract = json.loads((core / 'schema-contract.json').read_text())
migration = (root / 'install/update/core/000041.sql').read_text()
digest = hashlib.sha256(migration.encode()).hexdigest()
manifest = json.loads((root / 'install/update/manifest.json').read_text())
n = 0

def ck(ok, reason):
    global n
    assert ok, reason
    n += 1

def schema(version):
    db = sqlite3.connect(':memory:', isolation_level=None)
    db.executescript('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF;')
    for name in base:
        path = root / 'tests/fixtures/site-sections-40.sql' if version == 40 and name == 'site-sections.sql' else core / name
        if name == 'content-access.sql': path = root / 'tests/fixtures/content-access-41.sql'
        text = path.read_text()
        if name == 'schema.sql': text = text.split('-- Schema 43: durable local operations',1)[0]
        db.executescript(text)
    db.execute(f'PRAGMA user_version={version}')
    if version == 41:
        db.execute('INSERT INTO core_schema_migrations VALUES(41,?,1,NULL)', (digest,))
    return db

def objects(db):
    return {name: [kind, hashlib.sha256(sql.encode()).hexdigest()] for name, kind, sql in db.execute(
        "SELECT name,type,sql FROM sqlite_schema WHERE sql IS NOT NULL AND substr(name,1,5)='core_' ORDER BY name")}

def fixture(db):
    a,b,c = ('1'*32,'2'*32,'3'*32)
    for uid, slug in ((a,'board'),(b,'other'),(c,'ordinary')):
        db.execute('INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,?,?,1,1,1,0,0,\'{}\')',(uid,slug,slug,slug))
    for key in ('main','second','third','foreign','free','future'):
        db.execute('INSERT INTO core_content_types(type_key,title) VALUES(?,?)',(key,key))
        db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES(?,?,'catalog')",(key,key))
    def block(uid,pos,key,group=None,view='forum',enabled=1,module='@content'):
        return db.execute('INSERT INTO core_page_blocks(page_uid,module_id,position,config_json,enabled) VALUES(?,?,?,?,?)',
            (uid,module,pos,json.dumps({'type':key,'set':group or key,'view':view,'title':key}),enabled)).lastrowid
    main=block(a,0,'main');second=block(a,1,'second',enabled=0);third=block(a,2,'third')
    copy=block(a,3,'main');reuse_set=block(a,4,'free','main');foreign=block(b,0,'foreign',view='gallery')
    ordinary=block(c,0,'free');other_module=block(a,5,'free',module='ai-chat')
    db.execute("INSERT INTO core_site_sections VALUES(?,?,'forum','main','main',NULL,'/board')",(a,main))
    db.execute("INSERT INTO core_site_sections VALUES(?,?,'gallery','foreign','foreign',NULL,'/other')",(b,foreign))
    db.execute("INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'fixture','fixture@example.test','hash',1,1)")
    db.execute("UPDATE core_content_access SET visibility='assigned' WHERE type_key='second'")
    db.execute("INSERT INTO core_content_account_roles VALUES('second',1,'editor')")
    for key,num in (('main','a'),('second','b')):
        eid='c-'+num*32
        db.execute("INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,author_id) VALUES(?,?,?,'body','en','published',0,1,1,1)",(eid,key,key))
        db.execute('INSERT INTO core_content_members VALUES(?,?)',(key,eid))
    return a,b,c,main,second,third,foreign,copy,reuse_set,ordinary,other_module,block

def rejected(db,sql,args=()):
    try:
        db.execute(sql,args)
    except sqlite3.IntegrityError:
        ck(True,'invalid relationship rejected')
    else:
        raise AssertionError('Invalid relationship accepted')

def migrate(db,commit):
    # sqlite3.executescript otherwise commits an existing transaction. BEGIN
    # belongs to this test script so the real migration is tested atomically.
    db.executescript('BEGIN IMMEDIATE;\n'+migration)
    db.execute('INSERT INTO core_schema_migrations VALUES(41,?,1,?)',(digest,'fixture-checkpoint'))
    db.execute('PRAGMA user_version=41')
    if commit:
        db.commit()

ck(contract['base']==40 and contract['target']>=41 and contract['steps']['41']==digest==manifest['files']['core/000041.sql'],'pinned migration digest')
db=schema(40);current=schema(41)
ck(objects(db)==contract['objects']['40'],'exact schema 40 object receipt')
a,b,c,main,second,third,foreign,copy,reuse_set,ordinary,other_module,block=fixture(db)
old=audit['audit'](db,audit['relation'](40))
ck(old['status']=='BASELINE_OK' and old['placements']=={'primary':2,'secondary':2,'other_content_blocks':3},'source memberships include disabled independent instance')
migrate(db,False)
ck(db.execute('PRAGMA user_version').fetchone()==(41,),'migration inside transaction')
db.rollback()
ck(db.execute('PRAGMA user_version').fetchone()==(40,) and objects(db)==contract['objects']['40'],'full DDL and data rollback')
ck(audit['audit'](db,audit['relation'](40))==old,'rollback preserves all checksummed data')
migrate(db,True)
new=audit['audit'](db,audit['relation'](41))
ck(objects(db)==objects(current),'clean DDL exactly equals upgraded DDL')
ck(new['status']=='BASELINE_OK' and new['placements']==old['placements'],'classification preserved')
ck(new['membership_sha256']==old['membership_sha256'],'stable membership identities')
ck(new['receipts']==old['receipts'],'all material, placement and ACL table hashes unchanged')
ck(db.execute('SELECT version,sha256,checkpoint_id FROM core_schema_migrations').fetchone()==(41,digest,'fixture-checkpoint'),'real migration receipt')
ck(db.execute('SELECT block_id FROM core_site_instances ORDER BY block_id').fetchall()==[(main,),(second,),(third,),(foreign,)],'no implicit ordinary instances')
# A new independent-looking ordinary block must not become a managed placement.
late=block(a,6,'future')
relation=audit['relation'](41)
ck(db.execute(f'SELECT block_id FROM ({relation}) WHERE block_id=?',(late,)).fetchone() is None,'ordinary block not inferred')
rejected(db,'INSERT INTO core_site_instances VALUES(?,?)',(late,b))
rejected(db,'INSERT INTO core_site_instances VALUES(?,?)',(other_module,a))
rejected(db,'INSERT INTO core_site_instances VALUES(?,?)',(ordinary,c))
db.execute('INSERT INTO core_site_instances VALUES(?,?)',(late,a))
ck(db.execute(f'SELECT block_id FROM ({relation}) WHERE block_id=?',(late,)).fetchone()==(late,),'explicit registration')
rejected(db,'DELETE FROM core_site_instances WHERE block_id=?',(main,))
rejected(db,'UPDATE core_site_instances SET page_uid=? WHERE block_id=?',(b,second))
rejected(db,"UPDATE core_page_blocks SET module_id='ai-chat' WHERE id=?",(second,))
rejected(db,'UPDATE core_page_blocks SET page_uid=?,position=20 WHERE id=?',(b,second))
rejected(db,"UPDATE core_page_blocks SET config_json=json_set(config_json,'$.type','main') WHERE id=?",(second,))
rejected(db,"UPDATE core_page_blocks SET config_json=json_set(config_json,'$.set','main') WHERE id=?",(second,))
rejected(db,"DELETE FROM core_content_types WHERE type_key='third'")
rejected(db,"DELETE FROM core_content_sets WHERE set_key='third'")
# Presentation changes and enabling do not change managed membership.
db.execute("UPDATE core_page_blocks SET config_json=json_set(config_json,'$.view','list'),enabled=1,revision=revision+1 WHERE id=?",(second,))
ck(db.execute(f'SELECT block_id FROM ({relation}) WHERE block_id=?',(second,)).fetchone()==(second,),'view and state do not redefine identity')
# A shared route cannot disappear while instances still reference it.
rejected(db,'DELETE FROM core_site_sections WHERE page_uid=?',(a,))
# The production promotion path transfers the route, not the membership.
db.execute('BEGIN')
db.execute('DELETE FROM core_site_sections WHERE page_uid=?',(a,))
db.execute("INSERT INTO core_site_sections VALUES(?,?,'forum','second','second',NULL,'/board')",(a,second))
db.execute('DELETE FROM core_page_blocks WHERE id=?',(main,))
db.commit()
ck(db.execute('SELECT block_id FROM core_site_sections WHERE page_uid=?',(a,)).fetchone()==(second,),'routing anchor promoted')
ck(db.execute('SELECT block_id FROM core_site_instances WHERE page_uid=? ORDER BY block_id',(a,)).fetchall()==[(second,),(third,),(late,)],'all other identities preserved')
ck(db.execute('SELECT count(*) FROM core_content_entries').fetchone()==(2,),'promotion does not remove data')
db.execute('DELETE FROM core_page_blocks WHERE id=?',(late,))
ck(db.execute('SELECT 1 FROM core_site_instances WHERE block_id=?',(late,)).fetchone() is None,'secondary deletion cascades membership')
ck(db.execute('PRAGMA foreign_key_check').fetchall()==[] and db.execute('PRAGMA integrity_check').fetchone()==('ok',),'new referential integrity')
# Selecting a secondary for a portable content backup carries its anchor.
import re
specs=json.loads(subprocess.check_output(['php','-r',
    'require $argv[1]; echo json_encode(cms_backup_table_specs(),JSON_THROW_ON_ERROR);',
    str(core/'backup-selection.php')],text=True))
source=(core/'backup-selection.php').read_text()
expand=re.search(r'INSERT OR IGNORE INTO backup_blocks SELECT s.block_id FROM core_site_instances .*?;',source)[0]
db.execute('CREATE TEMP TABLE backup_blocks(id INTEGER PRIMARY KEY)')
db.execute('INSERT INTO backup_blocks VALUES(?)',(third,))
db.execute(expand)
ck(db.execute('SELECT id FROM backup_blocks ORDER BY id').fetchall()==[(second,),(third,)],'selected secondary includes routing anchor')
ck(db.execute('SELECT block_id FROM core_site_instances WHERE '+specs['core_site_instances']+' ORDER BY block_id').fetchall()==[(second,),(third,)],'backup exports exactly selected membership plus anchor')
ck(db.execute('SELECT block_id FROM core_site_sections WHERE '+specs['core_site_sections']).fetchall()==[(second,)],'backup exports route dependency')
# A malformed source cannot claim a successful migration with an omitted primary.
bad=schema(40);fixture(bad)
bad.execute("DELETE FROM core_content_access WHERE type_key='main'")
try:
    migrate(bad,True)
except sqlite3.IntegrityError:
    bad.rollback()
    ck(bad.execute('PRAGMA user_version').fetchone()==(40,) and objects(bad)==contract['objects']['40'],'invalid source rejects and rolls back migration')
else:
    raise AssertionError('Damaged source accepted')
print(f'PASS: {n} explicit placement identity, migration, preservation and rollback checks; SQLite {sqlite3.sqlite_version}.')
