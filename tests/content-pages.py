#!/usr/bin/env python3
"""Verify canonical typed pages on the actual SQLite schema."""
from document_fixture import insert_document
from pathlib import Path
import sqlite3

root = Path(__file__).resolve().parents[1] / 'system/core'
db = sqlite3.connect(':memory:', isolation_level=None)
db.executescript('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF;')
for name in ('schema.sql','content-schema.sql','content-language.sql','site-sections.sql','content-pages.sql'):
    db.executescript((root/name).read_text())
n=0

def check(ok,label):
    global n
    assert ok,label
    n+=1

def reject(sql,args=()):
    try:
        db.execute(sql,args)
    except sqlite3.IntegrityError:
        check(True,'constraint')
        return
    raise AssertionError(sql)

a,b,c,d=('c-'+ch*32 for ch in 'abcd')
p,q,r,s=('1'*32,'2'*32,'3'*32,'4'*32)
db.execute("INSERT INTO core_content_types(type_key,title) VALUES('profiles','Profiles')")
for id_ in (a,b,c,d):
    insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'profiles','Person','Body','en','published',0,1,1)",(id_,))
body='{"source_html":"","page_view":"simple","layout":[],"page_blocks":[],"summary":""}'
for uid,slug in ((p,'person'),(q,'person-two'),(r,'ordinary'),(s,'section')):
    insert_document(db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,'','',1,1,1,0,0,?)",(uid,slug,body))
db.execute("INSERT INTO core_content_pages VALUES(?,?,'card')",(p,a))
reject("INSERT INTO core_content_pages VALUES(?,?,'standard')",(q,a))
reject("INSERT INTO core_content_pages VALUES(?,?,'other')",(q,b))
reject("UPDATE core_content_pages SET entry_id=? WHERE page_uid=?",(b,p))
reject("UPDATE core_pages SET title='Copied title' WHERE uid=?",(p,))
reject("INSERT INTO core_content_documents(subject,body) VALUES(?,'{}')",(p,))
reject("UPDATE core_pages SET module='profiles' WHERE uid=?",(p,))
reject("INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'de','Duplicate')",(p,))
reject("DELETE FROM core_content_entries WHERE entry_id=?",(a,))
reject("DELETE FROM core_pages WHERE uid=?",(p,))
reject("DELETE FROM core_content_pages WHERE page_uid=?",(p,))
db.execute("UPDATE core_pages SET title='Existing content' WHERE uid=?",(r,))
reject("INSERT INTO core_content_pages VALUES(?,?,'standard')",(r,c))
db.execute("INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'de','Text')",(q,))
reject("INSERT INTO core_content_pages VALUES(?,?,'standard')",(q,b))
db.execute("DELETE FROM core_content_translations WHERE page_uid=?",(q,))
# No inactive authored tabs, SEO or lineage may be silently replaced by a binding.
import json
for extra in ({'page_tabs':[{'html':'retained'}]}, {'page_tabs':None},
              {'seo':{'title':'SEO'}}, {'history_id':'a'*32}, {'history_version':'retained'}):
    db.execute('UPDATE core_content_documents SET body=? WHERE subject=?',(json.dumps(dict(json.loads(body),**extra)),q))
    reject("INSERT INTO core_content_pages VALUES(?,?,'standard')",(q,b))
db.execute('UPDATE core_content_documents SET body=? WHERE subject=?',(body,q))

db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES('profiles','Profiles','catalog')")
db.execute("INSERT INTO core_page_blocks(page_uid,module_id,position,config_json) VALUES(?,'@content',0,'{\"type\":\"profiles\",\"set\":\"profiles\"}')",(s,))
db.execute("INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,route_path) VALUES(?,1,'profiles','profiles','profiles','/profiles')",(s,))
reject("INSERT INTO core_content_pages VALUES(?,?,'standard')",(s,d))
db.execute("INSERT INTO core_content_pages VALUES(?,?,'standard')",(q,b))
# Public catalog and page routes have independent gates with common object state.
query="""SELECT e.entry_id FROM core_content_entries e JOIN core_content_types t ON t.type_key=e.type_key
WHERE t.enabled=1 AND e.state='published' AND e.publish_at<=?
AND NOT EXISTS(SELECT 1 FROM core_content_pages cp JOIN core_pages pg ON pg.uid=cp.page_uid
WHERE cp.entry_id=e.entry_id AND (pg.access<>1 OR pg.published=0)) ORDER BY e.entry_id"""
check(db.execute(query,(10,)).fetchall()==[(a,),(b,),(c,),(d,)],'public typed entries')
db.execute("UPDATE core_pages SET access=2 WHERE uid=?",(p,))
check(db.execute(query,(10,)).fetchall()==[(b,),(c,),(d,)],'restricted typed page not in public catalog')
db.execute("UPDATE core_pages SET access=1,published=0 WHERE uid=?",(p,))
check(db.execute(query,(10,)).fetchall()==[(b,),(c,),(d,)],'hidden page not in public catalog')
db.execute("UPDATE core_pages SET published=1,slug='renamed' WHERE uid=?",(p,))
check(db.execute("SELECT e.entry_id,e.title,p.slug,p.title FROM core_content_pages cp JOIN core_pages p ON p.uid=cp.page_uid JOIN core_content_entries e ON e.entry_id=cp.entry_id WHERE cp.page_uid=?",(p,)).fetchone()==(a,'Person','renamed',''),'stable identity, no duplicate title')
db.execute("INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'de','Person DE')",(a,))
check(db.execute("SELECT tr.title FROM core_content_pages cp JOIN core_content_translations tr ON tr.entry_id=cp.entry_id WHERE cp.page_uid=? AND tr.locale='de'",(p,)).fetchone()[0]=='Person DE','translation from one object')
db.execute("UPDATE core_content_entries SET state='archived' WHERE entry_id=?",(a,))
db.execute("DELETE FROM core_content_pages WHERE page_uid=?",(p,))
db.execute("DELETE FROM core_pages WHERE uid=?",(p,))
check(db.execute("SELECT state FROM core_content_entries WHERE entry_id=?",(a,)).fetchone()[0]=='archived','address removed, object retained')
check(db.execute(query,(10,)).fetchall()==[(b,),(c,),(d,)],'no unintended publication after detachment')
check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys')
check(db.execute('PRAGMA quick_check').fetchone()[0]=='ok','quick check')
print(f'PASS: {n} typed page SQL checks; SQLite {sqlite3.sqlite_version}')
