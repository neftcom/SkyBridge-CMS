#!/usr/bin/env python3
"""Exercise the actual scoped permission and visibility SQL on SQLite."""
from document_fixture import insert_document
import json
import sqlite3
import subprocess
from pathlib import Path

root=Path(__file__).resolve().parents[1]
q=json.loads(subprocess.check_output(['php',str(root/'tests/content-access-query.php')]))
db=sqlite3.connect(':memory:',isolation_level=None)
db.executescript('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF;')
for name in ('schema.sql','access-schema.sql','content-schema.sql','content-language.sql',
             'site-sections.sql','content-pages.sql','content-access.sql'):
    db.executescript((root/'system/core'/name).read_text())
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

for key in ('forum-a','forum-b','forum-c'):
    db.execute('INSERT INTO core_content_types(type_key,title) VALUES(?,?)',(key,key))
check(db.execute('SELECT count(*) FROM core_content_roles').fetchone()[0]==18,'six independent roles for each type')
for i,name in enumerate(('alice','bob','carol','owner'),1):
    db.execute('INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,?,1)',
               (i,name,name+'@example.test','fixture',int(name!='carol')))
db.execute('INSERT INTO core_site_owner(singleton,account_id) VALUES(1,4)')
for k in ('staff','reviewers','blocked-users'):
    db.execute('INSERT INTO core_group_records(kind,group_id,title) VALUES(\'site\',?,?)',(k,k))
db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','forum-a','account',1,'administrator')")
db.execute("UPDATE core_content_access SET visibility='registered' WHERE type_key='forum-b'")
db.execute("UPDATE core_content_access SET visibility='assigned' WHERE type_key='forum-c'")

def mask(actor,key):
    return db.execute(q['mask'],(actor,q['time'],key)).fetchone()[0]

check(mask(1,'forum-a')==63 and mask(1,'forum-b')==35 and mask(1,'forum-c')==0,'one local administrator, no implicit other privilege')
check(mask(2,'forum-a')==35 and mask(3,'forum-a')==0 and mask(4,'forum-a')==0,'verified user only, owner session isolated')
check(mask(99,'forum-a')==0 and mask(1,'missing')==0,'unknown actor or structure')
reject("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','forum-a','account',4,'administrator')")
reject("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','forum-b','account',1,'missing')")
reject("UPDATE core_scoped_roles SET permissions=63 WHERE scope_kind='type' AND scope_key='forum-b' AND role_key='member'")
reject("UPDATE core_scoped_roles SET permissions=32 WHERE scope_kind='type' AND scope_key='forum-b' AND role_key='blocked'")
reject("UPDATE core_content_access SET default_role='administrator' WHERE type_key='forum-a'")
reject("UPDATE core_content_access SET visibility='unknown' WHERE type_key='forum-a'")
reject("DELETE FROM core_scoped_roles WHERE scope_kind='type' AND scope_key='forum-b' AND role_key='reader'")
db.execute("UPDATE core_scoped_roles SET permissions=32 WHERE scope_kind='type' AND scope_key='forum-b' AND role_key='member'")
check(mask(2,'forum-b')==32 and mask(2,'forum-a')==35,'role customization local')
for g,r in (('staff','editor'),('reviewers','moderator')):
    db.execute('INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES(\'site\',?,?)',(2,g))
    db.execute('INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES(\'type\',?,\'group\',?,?)',('forum-c',g,r))
check(mask(2,'forum-c')==47,'explicit group rights combine')
db.execute("INSERT INTO core_group_memberships(kind,account_id,group_id) VALUES('site',2,'blocked-users')")
db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','forum-c','group','blocked-users','blocked')")
check(mask(2,'forum-c')==0,'blocked group denies combined grants')
db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','forum-c','account',2,'reader')")
check(mask(2,'forum-c')==32,'explicit account role overrides groups')
db.execute("UPDATE core_accounts SET banned_until=? WHERE id=2",(q['time']+100,))
check(mask(2,'forum-c')==0,'ban immediately revokes scoped permission')
db.execute('UPDATE core_accounts SET banned_until=0 WHERE id=2')
for i,k in enumerate(('forum-a','forum-b','forum-c'),1):
    entry='c-'+str(i)*32
    insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,?,?,'Body','en','published',0,1,1)",(entry,k,k))
    uid=str(i)*32
    body='{"source_html":"","page_view":"simple","layout":[],"page_blocks":[],"summary":""}'
    insert_document(db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,'','',1,1,1,0,0,?)",(uid,k,body))
    db.execute("INSERT INTO core_content_pages VALUES(?,?,'card')",(uid,entry))

def visible(actor=None):
    sql=q['anonymous'] if actor is None else q['signed']
    return [r[0] for r in db.execute('SELECT e.type_key FROM core_content_entries e WHERE '+sql+' ORDER BY e.type_key',
                                   () if actor is None else (actor,q['time'])).fetchall()]

check(visible()==['forum-a'],'anonymous cannot read restricted content')
check(visible(1)==['forum-a','forum-b'],'assigned mode never uses default role')
check(visible(2)==['forum-a','forum-b','forum-c'],'explicit read permission')
check(visible(3)==['forum-a'] and visible(4)==['forum-a'],'unverified and owner-as-visitor not privileged')
db.execute("UPDATE core_scoped_role_assignments SET role_key='blocked' WHERE scope_kind='type' AND principal_kind='account' AND type_key='forum-c' AND account_id=2")
check(visible(2)==['forum-a','forum-b'],'explicit deny removes restricted content')
db.execute("DELETE FROM core_scoped_role_assignments WHERE scope_kind='type' AND principal_kind='account' AND type_key='forum-c' AND account_id=2")
check(visible(2)==['forum-a','forum-b'],'revocation and group deny')
db.execute("DELETE FROM core_scoped_role_assignments WHERE scope_kind='type' AND principal_kind='group' AND group_id='blocked-users'")
check(visible(2)==['forum-a','forum-b','forum-c'],'group assignment re-evaluated')
for sql,args in ((q['pages'],()),(q['active'],()),(q['visible'],('',))):
    check(db.execute('SELECT slug FROM core_pages p WHERE '+sql+' ORDER BY slug',args).fetchall()==[('forum-a',)],'public page discovery excludes protected typed pages')
# A managed section landing page must also be excluded independently of its entries.
uid='9'*32
insert_document(db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,'closed','Closed','Closed',1,1,1,0,0,'{}')",(uid,))
db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES('closed','Closed','catalog')")
db.execute("INSERT INTO core_page_blocks(page_uid,module_id,position,config_json) VALUES(?,'@content',0,?)",(uid,json.dumps({'type':'forum-c','set':'closed'})))
db.execute("INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,route_path) VALUES(?,1,'forum','forum-c','closed','/forum')",(uid,))
check(db.execute('SELECT slug FROM core_pages p WHERE '+q['pages']+' ORDER BY slug').fetchall()==[('forum-a',)],'private landing page excluded')
# One independently configured public sibling keeps a shared address available.
db.execute("INSERT INTO core_content_types(type_key,title) VALUES('forum-sibling','Sibling')")
db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES('sibling','Sibling','catalog')")
db.execute("INSERT INTO core_page_blocks(page_uid,module_id,position,config_json,enabled) VALUES(?,'@content',1,?,1)",(uid,json.dumps({'type':'forum-sibling','set':'sibling','view':'forum'})))
db.execute("INSERT INTO core_site_instances(block_id,page_uid) SELECT id,page_uid FROM core_page_blocks WHERE page_uid=? AND position=1",(uid,))
def shared_visible():
    return db.execute('SELECT slug FROM core_pages p WHERE slug=\'closed\' AND '+q['pages']).fetchone() is not None
check(shared_visible(),'public sibling keeps private primary address available')
db.execute("UPDATE core_page_blocks SET enabled=0 WHERE id=1")
check(shared_visible(),'disabled primary does not close public sibling')
db.execute("UPDATE core_content_types SET enabled=0 WHERE type_key='forum-sibling'")
check(not shared_visible(),'disabled sibling type does not open the address')
db.execute("UPDATE core_content_types SET enabled=1 WHERE type_key='forum-sibling'")
db.execute("UPDATE core_content_access SET visibility='assigned' WHERE type_key='forum-sibling'")
check(not shared_visible(),'all active instances restricted')
db.execute("DELETE FROM core_page_blocks WHERE page_uid=? AND id<>1",(uid,))
db.execute("DELETE FROM core_content_types WHERE type_key='forum-sibling'")
db.execute("DELETE FROM core_content_sets WHERE set_key='sibling'")
db.execute("UPDATE core_page_blocks SET enabled=1 WHERE id=1")
# Explicit individual allow/deny has precedence over role assignments.
db.execute("INSERT INTO core_account_individual VALUES(2)")
db.execute("INSERT INTO core_account_individual_scopes VALUES(2,'forum-a',32)")
db.execute("INSERT INTO core_account_individual_scopes VALUES(2,'forum-c',43)")
check(mask(2,'forum-a')==32 and mask(2,'forum-b')==0 and mask(2,'forum-c')==43,'individual allow and deny')
check(visible(2)==['forum-a','forum-c'],'restricted discovery follows individual permission')
reject("INSERT INTO core_account_individual VALUES(4)")
reject("INSERT INTO core_account_individual_scopes VALUES(2,'forum-b',8)")
db.execute("UPDATE core_accounts SET banned_until=? WHERE id=2",(q['time']+100,))
check(mask(2,'forum-c')==0,'individual grants do not bypass ban')
db.execute("UPDATE core_accounts SET banned_until=0 WHERE id=2")
db.execute("DELETE FROM core_account_individual WHERE account_id=2")
check(mask(2,'forum-b')==32 and mask(2,'forum-c')==47,'disabling restores inherited roles')
check(db.execute('SELECT count(*) FROM core_account_individual_scopes').fetchone()[0]==0,'individual masks removed')
check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys')
print(f'PASS: {n} scoped permission and visibility SQL checks; SQLite {sqlite3.sqlite_version}')
