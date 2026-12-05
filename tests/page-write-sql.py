#!/usr/bin/env python3
"""Exercise the exact SQL plans emitted by the common PHP page writer."""
import json
from pathlib import Path
import sqlite3
import subprocess

root = Path(__file__).resolve().parents[1]
# Focused SQL fixture: the real page row columns and the route namespace
# used by the writer. The native suite separately loads the complete DDL.
db = sqlite3.connect(':memory:', isolation_level=None)
db.executescript('''
CREATE TABLE core_pages (
 uid TEXT PRIMARY KEY, slug TEXT NOT NULL UNIQUE,
 name TEXT NOT NULL, title TEXT NOT NULL, keywords TEXT NOT NULL DEFAULT '',
 description TEXT NOT NULL DEFAULT '', access INTEGER NOT NULL CHECK(access IN (0,1,2)),
 published INTEGER NOT NULL CHECK(published IN (0,1)), module TEXT NOT NULL DEFAULT 'no/module',
 layout TEXT NOT NULL DEFAULT 'def/template', sitemap INTEGER NOT NULL CHECK(sitemap IN (0,1)),
 position INTEGER NOT NULL CHECK(position>=0), modified INTEGER NOT NULL CHECK(modified>=0),
 document_subject TEXT, revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0)
) STRICT;
CREATE TABLE core_content_documents(subject TEXT PRIMARY KEY,body TEXT NOT NULL CHECK(json_valid(body)));
CREATE VIEW core_page_document_rows AS SELECT p.*,d.body AS body_json FROM core_pages p LEFT JOIN core_content_documents d ON d.subject=p.uid;
CREATE TABLE core_site_sections (page_uid TEXT PRIMARY KEY, host_origin TEXT, route_path TEXT NOT NULL) STRICT;
CREATE TABLE core_content_translations (page_uid TEXT, locale TEXT, title TEXT, PRIMARY KEY(page_uid,locale)) STRICT;
CREATE TABLE core_navigation_links (id INTEGER PRIMARY KEY, page_uid TEXT, label TEXT) STRICT;
''')
n = 0

def check(ok, label):
    global n
    assert ok, label
    n += 1

# Execute PHP's exact plan; never reimplement the SQL in Python.
def plan(kind, uid, value, fields=None):
    program = '''require $argv[1]; $v=json_decode($argv[2],true,32,JSON_THROW_ON_ERROR);
    echo json_encode($v[0]==='address'?cms_page_address_plan($v[1],$v[2]):cms_page_write_plan($v[1],$v[2],$v[3]),JSON_THROW_ON_ERROR);'''
    data = json.loads(subprocess.check_output(['php','-r',program,str(root/'system/core/page-write.php'),json.dumps([kind,uid,value,fields])],text=True))
    q=db.execute(data['sql'],data['args'])
    if q.rowcount==1 and 'document' in data:
        d=data['document']
        if d['create']: db.execute('INSERT INTO core_content_documents(subject,body) VALUES(?,?)',(d['subject'],d['body']))
        else: db.execute('UPDATE core_content_documents SET body=? WHERE subject=?',(d['body'],d['subject']))
    return q

def create(uid, slug, name='Title', **extra):
    fields = {'slug':slug,'name':name,'title':name,'access':1,'published':1,'sitemap':1,'modified':0,'body_json':'{}'}
    fields.update(extra)
    return plan('write',uid,0,fields)

def collision(uid, slug):
    return plan('address',uid,slug).fetchone() is not None

a,b,c,d,e = (x*32 for x in 'abcde')
body = json.dumps({'source_html':'<p>Text</p>','seo':{'title':'SEO'},'page_tabs':[{'id':'one','html':'Text'}]})
db.execute('BEGIN')
check(not collision(a,'first'),'available initial address')
check(create(a,'first',keywords='words',description='description',body_json=body).rowcount==1,'ordinary create')
check(create(b,'section-internal').rowcount==1,'managed page create')
db.execute("INSERT INTO core_site_sections VALUES(?,NULL,'/news')",(b,))
check(create(c,'alias-internal').rowcount==1,'alias page create')
db.execute("INSERT INTO core_site_sections VALUES(?,'https://alias.example','/alias')",(c,))
check(collision(d,'FIRST'),'case-insensitive ordinary conflict')
check(collision(d,'NEWS'),'managed public route conflict')
check(not collision(b,'news'),'own route not a conflict')
check(not collision(d,'alias'),'different origin not a conflict')
check(collision(d,'section-internal'),'internal slug uniqueness')
check(create(d,'alias','').rowcount==1,'ordinary route on primary')
db.execute("INSERT INTO core_content_translations VALUES(?,'de','Titel')",(a,))
db.execute("INSERT INTO core_navigation_links VALUES(1,?,'Title')",(a,))
check(plan('write',a,1,{'slug':'renamed','published':0,'modified':1}).rowcount==1,'revision-checked route update')
row=db.execute('SELECT uid,slug,name,title,keywords,description,body_json,position,revision,published FROM core_page_document_rows WHERE uid=?',(a,)).fetchone()
check(row==(a,'renamed','Title','Title','words','description',body,0,2,0),'route-only write preserves content/SEO/identity/order')
check(db.execute('SELECT title FROM core_content_translations WHERE page_uid=?',(a,)).fetchone()==('Titel',),'translation survives route change')
check(db.execute('SELECT page_uid FROM core_navigation_links WHERE id=1').fetchone()==(a,),'navigation survives route change')
check(plan('write',a,1,{'name':'stale'}).rowcount==0,'stale CAS refuses write')
check(plan('write',a,2,{'body_json':'{"source_html":"new"}','modified':2}).rowcount==1,'body update through same plan')
check(db.execute('SELECT slug,keywords,revision FROM core_pages WHERE uid=?',(a,)).fetchone()==('renamed','words',3),'body write preserves route and SEO')
check(db.execute('SELECT position FROM core_pages ORDER BY position').fetchall()==[(0,),(1,),(2,),(3,)],'creation positions')
db.execute('COMMIT')
db.execute('BEGIN')
create(e,'rollback')
db.execute('ROLLBACK')
check(db.execute('SELECT 1 FROM core_pages WHERE uid=?',(e,)).fetchone() is None,'transaction rollback')
print(f'PASS: {n} common PHP page writer SQL checks; SQLite {sqlite3.sqlite_version}.')
