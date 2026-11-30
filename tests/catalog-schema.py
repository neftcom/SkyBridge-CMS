#!/usr/bin/env python3
"""Exercise the shipped module SQL contracts independently of PHP PDO."""
import json
from pathlib import Path
import sqlite3
import subprocess

core = Path(__file__).resolve().parents[1] / 'system/core'
db = sqlite3.connect(':memory:', isolation_level=None)
db.execute('PRAGMA foreign_keys=ON')
db.execute('PRAGMA trusted_schema=OFF')
db.executescript((core / 'schema.sql').read_text())

def check(value, label):
    if not value:
        raise AssertionError(label)

def rejected(sql, args=()):
    try:
        db.execute(sql, args)
    except sqlite3.IntegrityError:
        return
    raise AssertionError('Invalid record accepted: ' + sql)

def schema(module, file):
    prefix = 'mod_' + module + '__'
    sql = (core / file).read_text()
    for key in ('record_rows', 'records', 'catalog_members', 'catalogs', 'catalog_by_item'):
        sql = sql.replace('core_' + key, prefix + key)
    return sql.replace('space TEXT NOT NULL,', "space TEXT NOT NULL CHECK(space='module:" + module + "'),")

for module in ('fixturea', 'fixtureb'):
    db.executescript(schema(module, 'module-store.sql'))
    db.execute(f"INSERT INTO mod_{module}__records(space,record_key,format,payload,updated_at) VALUES(?,'list.dat','rows','',1)", ('module:'+module,))
    db.execute(f"INSERT INTO mod_{module}__record_rows VALUES(?,'list.dat','same',0,?)", ('module:'+module,json.dumps(['same','Title'])))
    db.executescript(schema(module, 'catalog-store.sql'))
    db.execute(f"INSERT INTO mod_{module}__catalogs(scope_key) VALUES('catalog')")
    db.execute(f"INSERT INTO mod_{module}__catalog_members SELECT 'catalog',space,record_key,item_id FROM mod_{module}__record_rows WHERE record_key='list.dat'")

p = 'mod_fixturea__'
public_from = subprocess.check_output(['php','-r',"require $argv[1]; echo cms_catalog_public_from($argv[2]);",str(core/'catalogs.php'),p],text=True)
space = 'module:fixturea'
a, b = 'c-'+'a'*32, 'c-'+'b'*32
for scope, public in ((a,1),(b,0)):
    db.execute(f'INSERT INTO {p}catalogs(scope_key,public) VALUES(?,?)',(scope,public))
    db.execute(f"INSERT INTO {p}catalog_members VALUES(?,?,'list.dat','same')",(scope,space))
check(db.execute(f'SELECT count(*) FROM {p}catalog_members').fetchone()[0]==3,'many-to-many')
check(db.execute('SELECT m.item_id'+public_from+' WHERE m.scope_key=?',(a,)).fetchall()==[('same',)],'actual shared public query')
check(db.execute('SELECT m.item_id'+public_from+' WHERE m.scope_key=?',(b,)).fetchall()==[],'actual shared query excludes private catalog')
check(db.execute('SELECT count(*) FROM mod_fixtureb__catalog_members').fetchone()[0]==1,'module isolation')
rejected(f"INSERT INTO {p}catalog_members VALUES(?,?,'list.dat','same')",(a,space))
rejected(f"INSERT INTO {p}catalog_members VALUES('missing',?,'list.dat','same')",(space,))
rejected(f"INSERT INTO {p}catalog_members VALUES(?,?,'list.dat','absent')",(a,space))
rejected(f"INSERT INTO {p}catalog_members VALUES(?,?,'other.dat','same')",(a,space))
rejected(f"INSERT INTO {p}catalog_members VALUES(?,?,'list.dat','same')",(a,'module:fixtureb'))
rejected(f"UPDATE {p}catalogs SET public=2 WHERE scope_key=?",(a,))
uid = '1'*32
db.execute("INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,'test','Test','Test',1,1,1,0,0,'{}')",(uid,))
for pos, scope in enumerate((a,b,'catalog')):
    db.execute("INSERT INTO core_page_blocks(page_uid,module_id,scope_key,position,config_json,enabled) VALUES(?,'fixturea',?,?,?,1)",(uid,scope,pos,json.dumps({'catalog':scope})))
select = f'''SELECT 1 FROM {p}catalog_members m JOIN {p}catalogs c ON c.scope_key=m.scope_key
          JOIN core_page_blocks b ON b.module_id=? AND b.scope_key=m.scope_key AND b.enabled=1
          JOIN core_pages p ON p.uid=b.page_uid AND p.access=1 AND p.published=1 AND p.module='no/module'
          WHERE m.item_id=? AND c.public=1 LIMIT 1'''
visible = lambda item='same': db.execute(select,('fixturea',item)).fetchone() is not None
check(visible(),'public membership')
db.execute(f"DELETE FROM {p}catalog_members WHERE scope_key='catalog'")
db.execute(f'UPDATE {p}catalogs SET public=0 WHERE scope_key=?',(a,))
check(not visible(),'private catalog cannot leak through unrelated public placement')
check(db.execute('SELECT m.item_id'+public_from+' WHERE m.scope_key=?',(a,)).fetchall()==[],'common join revokes visibility immediately')
db.execute(f'UPDATE {p}catalogs SET public=1 WHERE scope_key=?',(a,))
db.execute('UPDATE core_page_blocks SET enabled=0 WHERE scope_key=?',(a,))
check(not visible(),'disabled placement')
db.execute('UPDATE core_page_blocks SET enabled=1 WHERE scope_key=?',(a,))
db.execute('UPDATE core_pages SET published=0 WHERE uid=?',(uid,))
check(not visible(),'unpublished page')
db.execute('UPDATE core_pages SET published=1 WHERE uid=?',(uid,))
check(visible(),'restored placement')
db.execute('BEGIN')
db.execute(f"DELETE FROM {p}record_rows WHERE item_id='same'")
check(not visible(),'row removal revokes memberships')
check(db.execute(f'SELECT count(*) FROM {p}catalog_members').fetchone()[0]==0,'cascading removal')
db.execute('ROLLBACK')
check(visible(),'rollback restores memberships')
db.execute('BEGIN')
scopes = db.execute(f"SELECT scope_key FROM {p}catalog_members WHERE item_id='same'").fetchall()
db.execute(f"DELETE FROM {p}record_rows WHERE item_id='same'")
db.execute(f"INSERT INTO {p}record_rows VALUES(?,'list.dat','renamed',0,?)",(space,json.dumps(['renamed','Title'])))
for (scope,) in scopes:
    db.execute(f"INSERT INTO {p}catalog_members VALUES(?,?,'list.dat','renamed')",(scope,space))
db.execute('COMMIT')
check(not visible() and visible('renamed'),'rename preserves membership and revokes old identity')
check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys')
print('PASS: catalog SQL isolation, membership, visibility, rollback and rename; SQLite '+sqlite3.sqlite_version)
