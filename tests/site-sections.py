#!/usr/bin/env python3
"""Exercise managed section relational invariants on the real SQL schemas."""
from document_fixture import insert_document
import json
import sqlite3
from pathlib import Path

root = Path(__file__).resolve().parents[1] / 'system/core'
db = sqlite3.connect(':memory:', isolation_level=None)
db.executescript('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF;')
for name in ('schema.sql','content-schema.sql','content-language.sql','site-sections.sql','content-pages.sql'):
    db.executescript((root/name).read_text())
n = 0

def check(ok, label):
    global n
    assert ok, label
    n += 1

def reject(sql, args=()):
    try:
        db.execute(sql,args)
    except sqlite3.IntegrityError:
        check(True,'constraint')
        return
    raise AssertionError(sql)

a,b,c = ('1'*32,'2'*32,'3'*32)
for uid,slug in ((a,'forum'),(b,'gallery'),(c,'index')):
    insert_document(db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,?,?,1,1,1,0,0,'{}')",(uid,slug,slug,slug))
for uid,key in ((a,'forum-one'),(b,'gallery-one')):
    db.execute('INSERT INTO core_content_types(type_key,title) VALUES(?,?)',(key,key))
    db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES(?,?,'catalog')",(key,key))
    db.execute("INSERT INTO core_page_blocks(page_uid,module_id,position,config_json) VALUES(?,'@content',0,?)",(uid,json.dumps({'type':key,'set':key})))
db.execute("INSERT INTO core_site_hosts(origin,locale,home_uid) VALUES('https://images.test','de',?)",(b,))
db.execute("INSERT INTO core_site_sections VALUES(?,1,'forum','forum-one','forum-one',NULL,'/forum')",(a,))
reject("INSERT INTO core_site_sections VALUES(?,2,'gallery','gallery-one','gallery-one',NULL,'/gallery')",(c,))
reject("INSERT INTO core_site_sections VALUES(?,2,'gallery','forum-one','gallery-one',NULL,'/gallery')",(b,))
db.execute("INSERT INTO core_site_sections VALUES(?,2,'gallery','gallery-one','gallery-one','https://images.test','/')",(b,))
reject('DELETE FROM core_page_blocks WHERE id=2')
reject('DELETE FROM core_pages WHERE uid=?',(a,))
reject("DELETE FROM core_site_hosts WHERE origin='https://images.test'")
reject("UPDATE core_site_hosts SET home_uid=? WHERE origin='https://images.test'",(a,))
reject("UPDATE core_site_sections SET block_id=1 WHERE page_uid=?",(b,))
reject("UPDATE core_page_blocks SET module_id='gallery' WHERE id=2")
reject("UPDATE core_page_blocks SET config_json='{}' WHERE id=2")
reject("UPDATE core_page_blocks SET config_json=? WHERE id=2",(json.dumps({'type':'gallery-one','set':'forum-one'}),))
reject("UPDATE core_site_sections SET host_origin='https://images.test',route_path='/' WHERE page_uid=?",(a,))
query="""SELECT p.slug FROM core_pages p WHERE p.published=1 AND NOT EXISTS (
SELECT 1 FROM core_site_sections s JOIN core_page_blocks sb ON sb.id=s.block_id
JOIN core_content_types st ON st.type_key=s.type_key WHERE s.page_uid=p.uid
AND (sb.enabled=0 OR st.enabled=0 OR coalesce(s.host_origin,'')<>?)) ORDER BY p.slug"""
check(db.execute(query,('',)).fetchall()==[('forum',),('index',)],'primary visibility')
check(db.execute(query,('https://images.test',)).fetchall()==[('gallery',),('index',)],'domain visibility')
db.execute("UPDATE core_content_types SET enabled=0 WHERE type_key='gallery-one'")
check(db.execute(query,('https://images.test',)).fetchall()==[('index',)],'disabled type')
db.execute("UPDATE core_content_types SET enabled=1 WHERE type_key='gallery-one'")
db.execute("UPDATE core_page_blocks SET enabled=0 WHERE id=2")
check(db.execute(query,('https://images.test',)).fetchall()==[('index',)],'disabled placement')
db.execute("UPDATE core_page_blocks SET enabled=1 WHERE id=2")
db.execute("UPDATE core_site_sections SET host_origin=NULL,route_path='/gallery' WHERE page_uid=?",(b,))
db.execute("DELETE FROM core_site_hosts WHERE origin='https://images.test'")
check(db.execute(query,('',)).fetchall()==[('forum',),('gallery',),('index',)],'move section to primary path')
check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys')
print(f'PASS: {n} managed section SQL checks; SQLite {sqlite3.sqlite_version}')

# Validate canonical routes on a populated current schema.
db.execute("INSERT INTO core_site_hosts(origin,locale,home_uid) VALUES('https://images.test','de',?)",(b,))
db.execute("UPDATE core_site_sections SET host_origin='https://images.test',route_path='/' WHERE page_uid=?",(b,))
check(db.execute('SELECT route_path FROM core_site_sections WHERE page_uid=?',(a,)).fetchone()==('/forum',),'existing primary path preserved')
check(db.execute('SELECT host_origin,route_path FROM core_site_sections WHERE page_uid=?',(b,)).fetchone()==('https://images.test','/'),'existing host root preserved')
db.execute("INSERT INTO core_site_hosts(origin,locale,home_uid) VALUES('https://shared.test','en',NULL)")
db.execute("UPDATE core_site_sections SET host_origin='https://shared.test',route_path='/community/forum' WHERE page_uid=?",(a,))
db.execute("UPDATE core_site_sections SET host_origin='https://shared.test',route_path='/community/gallery.html' WHERE page_uid=?",(b,))
check(db.execute("SELECT count(*) FROM core_site_sections WHERE host_origin='https://shared.test'").fetchone()==(2,),'shared additional domain')
reject("UPDATE core_site_sections SET route_path='/community/forum' WHERE page_uid=?",(b,))
reject("UPDATE core_site_sections SET route_path='/' WHERE page_uid=?",(a,))
db.execute("UPDATE core_site_hosts SET home_uid=? WHERE origin='https://shared.test'",(a,))
db.execute("UPDATE core_site_sections SET route_path='/' WHERE page_uid=?",(a,))
reject("UPDATE core_site_hosts SET home_uid=NULL WHERE origin='https://shared.test'")
check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'canonical route foreign keys')
print(f'PASS: {n} total managed section checks')

# Multiple routes may reuse the same type and catalog. Only route/anchor IDs
# are unique; no material definition or membership is copied.
db.execute("INSERT INTO core_page_blocks(page_uid,module_id,position,config_json) VALUES(?,'@content',0,?)",(c,json.dumps({'type':'forum-one','set':'forum-one'})))
peer=db.execute('SELECT id FROM core_page_blocks WHERE page_uid=?',(c,)).fetchone()[0]
old=db.execute('SELECT count(*) FROM core_content_types').fetchone()
db.execute("INSERT INTO core_site_sections VALUES(?,?,'forum','forum-one','forum-one',NULL,'/shared-forum')",(c,peer))
check(db.execute("SELECT count(*) FROM core_site_sections WHERE type_key='forum-one' AND set_key='forum-one'").fetchone()==(2,), 'shared source allowed')
check(db.execute('SELECT count(*) FROM core_content_types').fetchone()==old,'no copied type')
check(db.execute('SELECT page_uid FROM core_site_instances WHERE block_id=?',(peer,)).fetchone()==(c,), 'new identity registered')
reject("UPDATE core_site_sections SET route_path='/shared-forum',host_origin=NULL WHERE page_uid=?",(b,))
reject("DELETE FROM core_content_types WHERE type_key='forum-one'")
reject("DELETE FROM core_content_sets WHERE set_key='forum-one'")
db.execute('BEGIN')
db.execute('DELETE FROM core_site_sections WHERE page_uid=?',(c,));db.execute('DELETE FROM core_pages WHERE uid=?',(c,));db.commit()
check(db.execute("SELECT count(*) FROM core_site_sections WHERE type_key='forum-one' AND set_key='forum-one'").fetchone()==(1,), 'removing placement preserves shared definition')
check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'shared source foreign keys')
print(f'PASS: {n} managed section and shared source SQL checks.')

# A managed source change is a revisioned update of the block, not deletion
# and recreation. The primary projection follows atomically.
old=db.execute('SELECT * FROM core_site_sections WHERE page_uid=?',(a,)).fetchone()
old_config=db.execute('SELECT config_json FROM core_page_blocks WHERE id=1').fetchone()[0]
new=json.dumps({'type':'gallery-one','set':'gallery-one','view':'forum'})
reject("UPDATE core_site_sections SET type_key='gallery-one',set_key='gallery-one' WHERE page_uid=?",(a,))
reject('UPDATE core_page_blocks SET config_json=?,revision=revision+1 WHERE id=1',(new,))
reject('UPDATE core_page_blocks SET config_json=?,scope_key=?,revision=revision+1 WHERE id=1',(json.dumps({'type':'absent','set':'gallery-one','view':'forum'}),'a'*64))
reject('UPDATE core_page_blocks SET config_json=?,scope_key=?,revision=revision+1,enabled=0 WHERE id=1',(new,'a'*64))
db.execute('BEGIN')
db.execute('UPDATE core_page_blocks SET config_json=?,scope_key=?,revision=revision+1 WHERE id=1',(new,'a'*64))
check(db.execute('SELECT type_key,set_key,route_path FROM core_site_sections WHERE page_uid=?',(a,)).fetchone()==('gallery-one','gallery-one',old[-1]),'primary projection follows revised block')
check(db.execute('SELECT page_uid FROM core_site_instances WHERE block_id=1').fetchone()==(a,),'identity unchanged')
db.rollback()
check(db.execute('SELECT * FROM core_site_sections WHERE page_uid=?',(a,)).fetchone()==old and db.execute('SELECT config_json FROM core_page_blocks WHERE id=1').fetchone()==(old_config,),'rollback restores both source projections')
secondary=db.execute("INSERT INTO core_page_blocks(page_uid,module_id,position,config_json) VALUES(?,'@content',1,?)",(a,json.dumps({'type':'forum-one','set':'forum-one','view':'forum'}))).lastrowid
db.execute('INSERT INTO core_site_instances VALUES(?,?)',(secondary,a))
db.execute('UPDATE core_page_blocks SET config_json=?,scope_key=?,revision=revision+1 WHERE id=?',(new,'b'*64,secondary))
check(db.execute('SELECT * FROM core_site_sections WHERE page_uid=?',(a,)).fetchone()==old,'secondary rebind does not change primary')
check(db.execute('SELECT page_uid FROM core_site_instances WHERE block_id=?',(secondary,)).fetchone()==(a,),'secondary identity unchanged')
db.execute('UPDATE core_page_blocks SET config_json=?,scope_key=?,revision=revision+1 WHERE id=1',(new,'c'*64))
check(db.execute('SELECT type_key,set_key FROM core_site_sections WHERE page_uid=?',(a,)).fetchone()==('gallery-one','gallery-one'),'committed rebind')
check(db.execute("SELECT count(*) FROM core_content_types WHERE type_key='forum-one'").fetchone()==(1,),'previous type retained')
check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'rebind referential integrity')
print(f'PASS: {n} managed section, shared source and rebind SQL checks.')
