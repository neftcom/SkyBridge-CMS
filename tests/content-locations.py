#!/usr/bin/env python3
"""Run the actual batched PHP location resolver against the current SQLite schema.
The PDO test double forwards bound read SQL to Python SQLite, not a production connection.
"""
import json
from pathlib import Path
import runpy
import sqlite3
import subprocess

root = Path(__file__).resolve().parents[1]
schema = runpy.run_path(str(root/'tests/content-unified-chain.py'))
db = schema['fresh'](schema['target'])
db.row_factory = sqlite3.Row
n = 0

def ck(ok,label):
    global n
    assert ok,label
    n += 1

def call(mode,args,host=''):
    queries=[]
    with subprocess.Popen(['php','-d','error_reporting=-1',str(root/'tests/content-location-query.php')],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True) as proc:
        try:
            proc.stdin.write(json.dumps(dict(mode=mode,args=args,host=host))+'\n');proc.stdin.flush()
            for line in proc.stdout:
                message=json.loads(line)
                if 'sql' not in message:
                    assert not proc.stderr.read(),message
                    assert proc.wait()==0
                    return message.get('result',message),queries
                sql,bind=message['sql'],message['args'];queries.append((sql,bind))
                assert sql.lstrip().upper().startswith(('SELECT','WITH')),sql
                rows=[dict(row) for row in db.execute(sql,bind)]
                proc.stdin.write(json.dumps(rows)+'\n');proc.stdin.flush()
            raise AssertionError(proc.stderr.read())
        finally:
            if proc.poll() is None: proc.kill()

def resolve(ids,locale='de',local=False,actor=None,discussion=False,prefer=False,host=''):
    return call('location',[ids,locale,local,actor,discussion,prefer],host)

def add_type(key,comments=1,catalog=0):
    db.execute('INSERT INTO core_content_types(type_key,title,comments,catalog_required) VALUES(?,?,?,?)',(key,key,comments,catalog))

def entry(i,key='fixture',state='published',when=0,**more):
    id='c-'+format(i,'032x')
    db.execute('INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,?,?,\'\',\'en\',?,?,1,1)',(id,key,'Title '+str(i),state,when))
    return id

def page(i,slug,position,access=1,published=1):
    uid=format(i,'032x');body='{"source_html":"","page_view":"simple","layout":[],"page_blocks":[],"summary":""}'
    db.execute('INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,\'\',\'\',?,?,1,?,1,?)',(uid,slug,access,published,position,body))
    return uid

def block(uid,config,enabled=1,bad_scope=False):
    scope,_=call('scope',[config])
    return db.execute('INSERT INTO core_page_blocks(page_uid,module_id,position,config_json,enabled,scope_key) VALUES(?,\'@content\',0,?,?,?)',(uid,json.dumps(config),enabled,'0'*64 if bad_scope else scope)).lastrowid

add_type('fixture');add_type('private');add_type('closed',catalog=1);add_type('no-comments',comments=0)
items=[entry(i) for i in range(1,402)]
secret=entry(501,'private');closed=entry(502,'closed');pending=entry(503,state='draft');future=entry(504,when=4102444800);no_comment=entry(505,'no-comments');direct=entry(506)
db.execute("UPDATE core_content_access SET visibility='assigned' WHERE type_key='private'")
# Direct typed page must beat even the first eligible collection.
uid=page(1,'direct',10);db.execute("INSERT INTO core_content_pages VALUES(?,?,'card')",(uid,direct))
db.execute("INSERT INTO core_content_translations(entry_id,locale,title) VALUES(?,'de','Translated direct')",(direct,))
# A foreign placement sorts first globally. The local path must win only
# when requested. An ordinary page is available on either origin.
for key in ('fixture','closed'):
    db.execute('INSERT INTO core_content_sets(set_key,title,kind) VALUES(?,?,\'catalog\')',(key,key))
for id in items+[direct]: db.execute('INSERT INTO core_content_members VALUES(?,?)',('fixture',id))
foreign_host='https://foreign.example.test'
foreign=page(2,'foreign',4);fb=block(foreign,{'type':'fixture','set':'fixture','view':'list'})
db.execute('INSERT INTO core_site_hosts(origin,locale,home_uid) VALUES(?,\'en\',NULL)',(foreign_host,))
db.execute('INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,host_origin,route_path) VALUES(?,?,\'news\',\'fixture\',\'fixture\',?,\'/materials\')',(foreign,fb,foreign_host))
local=page(3,'local',5);lb=block(local,{'type':'fixture','set':'fixture','view':'list'})
# Unregistered or wrong scope/disabled placements must not win.
wrong=page(4,'wrong',0);block(wrong,{'type':'fixture','set':'fixture','view':'list'},bad_scope=True)
disabled=page(5,'disabled',1);block(disabled,{'type':'fixture','set':'fixture','view':'list'},0)
hidden=page(6,'hidden',2,published=0);block(hidden,{'type':'fixture','set':'fixture','view':'list'})
form=page(7,'form',3);block(form,{'type':'fixture','set':'fixture','view':'form'})
private=page(8,'private',6);pb=block(private,{'type':'private','set':'','view':'list'})
closedpage=page(9,'closed',7);block(closedpage,{'type':'closed','set':'','view':'list'})
no_comment_page=page(10,'no-comments',8);block(no_comment_page,{'type':'no-comments','set':'','view':'list'})
db.execute("INSERT INTO core_content_translations(entry_id,locale,title) VALUES(?,'de','Translated')",(items[0],))
for count,expected_entry_queries in [(0,0),(1,1),(20,1),(401,2)]:
    out,queries=resolve(items[:count],prefer=True)
    out=out or {};ck(len(out)==count and all(x['block']==lb for x in out.values()),f'local priority {count}')
    matched=[q for q in queries if q[0].startswith('SELECT e.entry_id,') and ' AS title FROM core_content_entries' in q[0] and q[0].endswith(')') and 'e.entry_id IN (' in q[0]]
    # Invalid or write-only placements can be checked once before the match;
    # compare whole-query budgets for 1 and 20 rather than assuming no filters.
    if count==1: q1=len(queries)
    if count==20: ck(len(queries)==q1,'no linear growth for 20 distinct targets')
    if count==0: ck(not queries,'empty target set does no SQL')
    if count==401: ck(len(queries)<q1*3,'chunked bound queries without dropping results')
    ck(sum('FROM core_page_blocks b JOIN core_pages p' in q[0] for q in queries)==int(bool(count)),'placement list loaded once')
    if count: ck(out[items[0]]['title']=='Translated','localized target title')
out,_=resolve([items[0],direct,secret,closed,pending,future,no_comment],prefer=True)
ck(out[direct]['block'] is None and out[direct]['title']=='Translated direct','canonical typed address precedence')
ck(not set(out)&{secret,closed,pending,future},'hidden ACL/catalog/state/time excluded')
ck(out[no_comment]['slug']=='no-comments','ordinary readable non-discussion')
out,_=resolve([items[0]],prefer=False);ck(out[items[0]]['block']==fb,'global order unchanged')
out,_=resolve([items[0]],local=True);ck(out[items[0]]['block']==lb,'local only')
out,_=resolve([items[0]],prefer=True,host=foreign_host);ck(out[items[0]]['block']==fb,'other host prefers local section')
out,_=resolve([direct,no_comment],discussion=True);ck(direct in out and out[direct]['block']==fb and no_comment not in out,'discussion never routes through typed direct page or disabled comments')
one,_=call('single',[items[0],'de',True,None,False]);ck(one['block']==lb,'single resolver uses same path')
db.execute("INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'fixture','fixture@example.test','fixture',1,1)")
db.execute("INSERT INTO core_content_account_roles VALUES('private',1,'reader')")
out,_=resolve([secret],actor=1);ck(out[secret]['block']==pb,'assigned actor sees allowed placement')
db.execute("DELETE FROM core_content_account_roles WHERE type_key='private' AND account_id=1")
out,_=resolve([secret],actor=1);ck(not out,'revocation checked by next read')
db.execute("UPDATE core_content_entries SET state='archived' WHERE entry_id=?",(items[0],))
out,_=resolve([items[0],items[1]],prefer=True);ck(items[0] not in out and items[1] in out,'archive revokes next read')
db.execute('UPDATE core_page_blocks SET enabled=0 WHERE id=?',(lb,))
out,_=resolve([items[1]],prefer=True);ck(out[items[1]]['block']==fb,'foreign fallback after local disable')
out,_=resolve([items[1]],local=True);ck(not out,'local-only never falls back')
out,_=resolve(['not-an-id']);ck(out=={'rejected':True},'malformed target rejected')
print(f'PASS: {n} batched location, host order, ACL and query-count checks; SQLite {sqlite3.sqlite_version}, PHP PDO test adapter.')
