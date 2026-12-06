#!/usr/bin/env python3
"""Run the actual batched PHP location resolver against the current SQLite schema.
The PDO test double forwards bound read SQL to Python SQLite, not a production connection.
"""
from document_fixture import insert_document
import json
from pathlib import Path
import runpy
import sqlite3
import subprocess
from native_runtime import require_native_sqlite
import sys
import tempfile
from contextlib import closing

root = Path(__file__).resolve().parents[1]
schema = runpy.run_path(str(root/'tests/content-unified-chain.py'))
db = schema['fresh'](schema['target'])
db.row_factory = sqlite3.Row
n = 0
native = '--native' in sys.argv[1:]
assert sys.argv[1:] in ([], ['--native']), 'Use --native for real target PDO SQLite.'
command=['php','-d','error_reporting=-1',str(root/'tests/content-location-query.php')]
if native:
    native_version=require_native_sqlite(root)

def ck(ok,label):
    global n
    assert ok,label
    n += 1

def call(mode,args,host=''):
    queries=[]
    if native:
        with tempfile.TemporaryDirectory() as temp:
            path=Path(temp)/'fixture.sqlite3'
            with closing(sqlite3.connect(path)) as target: db.backup(target)
            result=subprocess.run(command,input=json.dumps(dict(mode=mode,args=args,host=host,native_db=str(path)))+'\n',capture_output=True,text=True,check=True)
            assert not result.stderr,result.stderr
            message=json.loads(result.stdout)
            return message.get('result',message),message.get('queries',[])
    with subprocess.Popen(command,stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True) as proc:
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
    insert_document(db,'INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,?,?,\'\',\'en\',?,?,1,1)',(id,key,'Title '+str(i),state,when))
    return id

def page(i,slug,position,access=1,published=1):
    uid=format(i,'032x');body='{"source_html":"","page_view":"simple","layout":[],"page_blocks":[],"summary":""}'
    insert_document(db,'INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,\'\',\'\',?,?,1,?,1,?)',(uid,slug,access,published,position,body))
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
db.execute("INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'de','Translated direct')",(direct,))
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
db.execute("INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'de','Translated')",(items[0],))
# Cross-widget plan: different sizes, display flags, ordered overlapping
# sources, and unauthorized/malformed/disabled placements. Check the real
# models and SQL count, not just the callback planner.
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public) VALUES('fixture','plan-image','Image','image',1)")
for i in range(1,7):
    image=f'/files/plan-{i}.png'
    db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('fixture',?,'plan-image',?)",(items[i-1],image))
    db.execute('INSERT INTO core_media_claims VALUES(?)',(image,))
    db.execute("INSERT INTO core_media_references VALUES('@content','catalog',?,'plan-image',?,1)",(items[i-1],image))
base_plan={'source_scope':'selected','selection_sources':[lb,fb,pb],'selection_order':'oldest','size':4,'show_author':'1'}
plan=[base_plan|{'title':'One','size':2},base_plan|{'title':'Two','size':6,'show_summary':'0'},
      base_plan|{'title':'Reversed','selection_sources':[fb,lb,pb]},
      base_plan|{'record_kind':'images','size':6},base_plan|{'selection_sources':[pb]},
      {'source_scope':'selected','selection_sources':[]}, {'size':4}, {'size':8}]
args=[plan,'de',None]
models,batch=call('selection-models',args);scalar,individual=call('selection-models-scalar',args)
ck(models==scalar and len(models)==len(plan),'planned selection models equal independent reads')
ck(models[0]['title']=='One' and models[1]['title']=='Two' and models[1]['items'][0]['text']=='','different presentation retained')
ck(models[4]['items']==[] and models[5]['items']==[],'private or empty source does not widen selection')
ck(models[0]['items'][0]['href']!=models[2]['items'][0]['href'],'source order preserves first authorized placement')
ck(models[3]['items'] and all(row['image'] for row in models[3]['items']),'image authorization retained')
ck(len(batch)<len(individual),'shared source, material and media queries reduce SQL')
print(f'Page data plan {len(plan)} widgets: {len(individual)} -> {len(batch)} SELECT.')
db.execute("UPDATE core_content_access SET visibility='assigned' WHERE type_key='fixture'")
revoked,_=call('selection-models',[[plan[0],plan[1],plan[3]],'de',None]);ck(all(not m['items'] for m in revoked),'new plan observes access revocation')
db.execute("UPDATE core_content_access SET visibility='public' WHERE type_key='fixture'")
# Restore fixture for the remaining, independent SQL budgets.
db.execute("DELETE FROM core_media_references WHERE field_key='plan-image'")
db.execute("DELETE FROM core_media_claims WHERE path LIKE '/files/plan-%.png'")
db.execute("DELETE FROM core_content_values WHERE type_key='fixture' AND field_key='plan-image'")
db.execute("DELETE FROM core_content_fields WHERE type_key='fixture' AND field_key='plan-image'")

# SQL-OPT-09: exact identity uses only the authorized SELECT; an empty
# collection does not execute its item query. Full collection totals remain exact.
def page_reads(queries):
    return [q[0] for q in queries if q[0].startswith(('SELECT count(*) FROM core_content_entries e','SELECT e.entry_id,e.type_key,e.title,e.summary'))]
selection={'type':'fixture','set':'fixture','order':'title'}
result,queries=call('content-page',[selection,999,20,True,items[0],'de'])
ck(result['total']==result['pages']==result['number']==1 and result['items'][0]['title']=='Translated','localized authorized detail with clamped page')
ck(len(page_reads(queries))==1 and not page_reads(queries)[0].startswith('SELECT count(*)'),'detail no redundant count')
for target,scope in [(pending,{'type':'fixture'}),(future,{'type':'fixture'}),(secret,{'type':'private'}),(items[0],{'type':'no-comments'})]:
    result,queries=call('content-page',[scope,3,20,True,target,'de'])
    ck(result=={'items':[],'total':0,'pages':1,'number':1} and len(page_reads(queries))==1,'detail does not bypass identity, state or ACL')
result,queries=call('content-page',[{'type':'private'},5,20,True,None,'de'])
ck(result=={'items':[],'total':0,'pages':1,'number':1} and len(page_reads(queries))==1,'empty collection skips item query')
result,queries=call('content-page',[selection,999,20,True,None,'de'])
ck(result['total']==402 and result['pages']==result['number']==21 and len(result['items'])==2 and len(page_reads(queries))==2,'nonempty collection keeps exact count and clamped paging')
# Read a single sort definition even when the type has many unrelated fields.
# Both public and private definitions resolve; only the sort policy can use
# an active public date or number. Revocation must affect the very next read.
for key,kind,public,archived in [('sort-day','date',1,0),('sort-hidden','number',0,0),('sort-archived','number',1,1),('sort-text','text',1,0),('sort-choice','choice',1,0)]:
    db.execute('INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,archived) VALUES(?,?,?,?,?,?)',('fixture',key,key,kind,public,archived))
for i in range(64):
    key='sort-extra-'+str(i)
    db.execute('INSERT INTO core_content_fields(type_key,field_key,title,field_type) VALUES(?,?,?,?)',('fixture',key,key,'text'))
for key,kind,public,archived in [('sort-day','date',1,0),('sort-hidden','number',0,0),('sort-archived','number',1,1),('sort-text','text',1,0),('sort-choice','choice',1,0)]:
    result,queries=call('sort-field',[{'type':'fixture','order':'field_asc','sort_field':key}])
    ck(result['field_key']==key and result['field_type']==kind and result['public']==public and result['archived']==archived,'exact definition including private and archived state')
    ck(len(queries)==1 and 'type_key=? AND field_key=?' in queries[0][0],'one point lookup, no unrelated choice reads')
result,queries=call('sort-field',[{'type':'fixture','order':'field_asc','sort_field':'missing'}])
ck(result is None and len(queries)==1,'missing sort definition')
result,queries=call('sort-field',[{'type':'fixture','order':'newest'}])
ck(result is None and not queries,'ordinary sort has no field lookup')
for group,expected in [('fixture',True),('missing',False)]:
    result,queries=call('group-defined',[group])
    ck(result is expected and len(queries)==1 and 'WHERE set_key=?' in queries[0][0],'point lookup of group identity')
db.execute("UPDATE core_content_fields SET public=0 WHERE type_key='fixture' AND field_key='sort-day'")
result,queries=call('sort-field',[{'type':'fixture','order':'field_asc','sort_field':'sort-day'}])
ck(result['public']==0 and len(queries)==1,'sort field revocation read live')
db.execute("DELETE FROM core_content_fields WHERE type_key='fixture' AND field_key LIKE 'sort-%'")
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
db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','private','account',1,'reader')")
out,_=resolve([secret],actor=1);ck(out[secret]['block']==pb,'assigned actor sees allowed placement')
db.execute("DELETE FROM core_scoped_role_assignments WHERE scope_kind='type' AND principal_kind='account' AND type_key='private' AND account_id=1")
out,_=resolve([secret],actor=1);ck(not out,'revocation checked by next read')
# The API reads exactly the live placement, never a request-supplied selection.
def api_catalog(actor=1, host='', windows=None):
    return call('api-placement-catalog',[actor,windows or [dict(number=1,size=200)],'de'],host)
def api_read(block_id, actor=1, host='', **kw):
    return call('api-placement-read',[actor,dict(block_id=block_id,revision=1,number=1,size=20)|kw,'de'],host)[0]

def api_check(ok,label): ck(ok,'Material API: '+label)
catalog,queries=api_catalog(windows=[dict(number=1,size=1),dict(number=99,size=2),dict(number=1,size=200)])
visible={r['block_id'] for r in catalog[2]['items']}
api_check(lb in visible and pb not in visible and fb not in visible,'only current-origin visible placements')
api_check(all(r['view']!='form' for r in catalog[2]['items']),'exclude noncollection form')
api_check(catalog[0]['items']==catalog[2]['items'][:1] and catalog[1]['number']==catalog[1]['pages'],'shared pagination and clamping')
api_check(len(queries)==len(api_catalog()[1]),'three requested catalog windows use same number of SQL queries as one')
api_check(api_catalog(host=foreign_host)[0][0]['items'][0]['block_id']==fb,'alias exposes only its placement')
api_check(api_read(fb)['available'] is False,'foreign managed placement inaccessible from primary')
api_check(api_read(lb,host=foreign_host)['available'] is False,'primary-only placement inaccessible from alias')
api_check(api_read(lb,revision=2)['available'] is False,'stale placement revision denied')
db.execute('UPDATE core_pages SET access=2 WHERE uid=?',(local,))
api_check(not api_read(lb)['available'] and lb not in {r['block_id'] for r in api_catalog()[0][0]['items']},'restricted page cannot be discovered or read without permission')
db.execute('UPDATE core_pages SET access=1 WHERE uid=?',(local,))
api_check(api_read(pb,entry_id=secret)['available'] is False,'assigned type denied without role')
db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','private','account',1,'reader')")
api_check(pb in {r['block_id'] for r in api_catalog()[0][0]['items']},'assigned placement discoverable after grant')
api_check(api_read(pb,entry_id=secret)['items'][0]['entry_id']==secret,'authorized type uses common ACL')
db.execute("DELETE FROM core_scoped_role_assignments WHERE scope_kind='type' AND principal_kind='account' AND type_key='private' AND account_id=1")
api_check(api_read(pb,entry_id=secret)['available'] is False,'type revocation effective immediately')
for target in (secret,closed,pending,future,no_comment):
    api_check(api_read(lb,entry_id=target)['available'] is False,'wrong placement, unpublished or closed record denied')
api_check(api_read(lb,entry_id=items[0],entry_revision=2)['available'] is False,'stale entry revision denied')
api_check(api_read(lb,entry_revision=1)=={'rejected':True},'revision without identity rejected')
api_check(api_read(lb,size=201)=={'rejected':True},'invalid page window rejected')
api_check(api_read(lb,entry_id='bad')=={'rejected':True},'invalid material ID rejected')
old_body=db.execute('SELECT body FROM core_material_document_rows WHERE entry_id=?',(items[0],)).fetchone()[0]
db.execute("UPDATE core_content_entries SET summary='Visible summary' WHERE entry_id=?",(items[0],))
db.execute("UPDATE core_content_documents SET body='<p>Readable &amp; text</p><script>hidden</script>' WHERE subject=?",(items[0],))
for key,kind,public in [('api-visible','text',1),('api-secret','text',0),('api-media','file',1),('api-related','reference',1)]:
    db.execute('INSERT INTO core_content_fields(type_key,field_key,title,field_type,public) VALUES(?,?,?,?,?)',('fixture',key,key,kind,public))
for key,val in [('api-visible','A < B'),('api-secret','SECRET'),('api-media','/files/private-fixture.pdf')]:
    db.execute('INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES(?,?,?,?)',('fixture',items[0],key,val))
db.execute("INSERT INTO core_content_links VALUES('fixture',?,'api-related',?,0)",(items[0],secret))
record=api_read(lb,entry_id=items[0],entry_revision=1)['items'][0]
api_check(record['title']=='Translated' and record['title_locale']=='de' and record['body_locale']=='en','localized title and body fallback')
api_check(record['body']=='Readable & text' and record['summary']=='Visible summary','shared plain-text projection')
api_check(record['fields']==[dict(key='api-visible',title='api-visible',kind='text',value='A < B')],'exclude private fields, binary paths, inaccessible relations; preserve plain scalar')
api_check('author_id' not in record and 'config' not in record,'no browser state or author identity')
api_check(f'pi_{lb}={items[0]}' in record['href'],'canonical bound detail link')
config_json=db.execute('SELECT config_json FROM core_page_blocks WHERE id=?',(lb,)).fetchone()[0]
# Presentation settings must apply to the API without changing the saved selection identity.
config=json.loads(config_json)|{'show_summary':'0','detail_fields':'-'}
db.execute('UPDATE core_page_blocks SET config_json=? WHERE id=?',(json.dumps(config),lb))
limited=api_read(lb,entry_id=items[0])['items'][0]
api_check(limited['summary']==limited['summary_locale']=='' and limited['fields']==[] and limited['body']==record['body'],'honor hidden summary and field layout')
db.execute('UPDATE core_page_blocks SET config_json=? WHERE id=?',(config_json,lb))
listing=api_read(lb,size=3)
api_check(listing['available'] and listing['total']==402 and len(listing['items'])==3 and all(not r['body'] for r in listing['items']),'exact paged collection without full bodies')
db.execute('INSERT INTO core_placement_access(block_id) VALUES(?)',(lb,))
api_check(lb not in {r['block_id'] for r in api_catalog()[0][0]['items']} and not api_read(lb)['available'],'local policy applies to both catalog and reads')
db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('placement',?,'account',1,'reader')",(lb,))
api_check(api_read(lb,entry_id=items[0])['available'],'local grant restores access')
db.execute("UPDATE core_scoped_role_assignments SET role_key='blocked' WHERE scope_kind='placement' AND principal_kind='account' AND block_id=? AND account_id=1",(lb,))
api_check(not api_read(lb)['available'],'local grant revocation')
db.execute('DELETE FROM core_placement_access WHERE block_id=?',(lb,))
# Restore other test fixtures exactly.
db.execute("DELETE FROM core_content_links WHERE field_key='api-related'")
db.execute("DELETE FROM core_content_values WHERE field_key LIKE 'api-%'")
db.execute("DELETE FROM core_content_fields WHERE field_key LIKE 'api-%'")
db.execute("UPDATE core_content_entries SET summary='' WHERE entry_id=?",(items[0],))
db.execute("UPDATE core_content_documents SET body=? WHERE subject=?",(old_body,items[0]))

db.execute("UPDATE core_content_entries SET state='archived' WHERE entry_id=?",(items[0],))
out,_=resolve([items[0],items[1]],prefer=True);ck(items[0] not in out and items[1] in out,'archive revokes next read')
db.execute('UPDATE core_page_blocks SET enabled=0 WHERE id=?',(lb,))
out,_=resolve([items[1]],prefer=True);ck(out[items[1]]['block']==fb,'foreign fallback after local disable')
out,_=resolve([items[1]],local=True);ck(not out,'local-only never falls back')
out,_=resolve(['not-an-id']);ck(out=={'rejected':True},'malformed target rejected')
# Follow the generated URL through the actual section resolver and ordinary
# page parser, checking UID rather than trusting a selected material ID.
from urllib.parse import urlsplit, parse_qs
# The same visible path identifies a direct primary page and a foreign section.
db.execute("UPDATE core_pages SET slug='catalog' WHERE uid=?",(uid,))
db.execute("UPDATE core_site_sections SET route_path='/catalog' WHERE page_uid=?",(foreign,))
def links(ids,host='',prefer=True):
    return call('links',[ids,'de',False,None,False,prefer],host)
def follow(url,host=''):
    return call('route',[url],host)[0]
foreign_result,_=links([direct,items[1]],foreign_host)
ck(foreign_result[direct]['href']=='https://primary.example.test/catalog?lang=de','direct page points to primary origin')
ck(follow(foreign_result[direct]['href'],foreign_host)==uid,'follow direct cross-host URL to exact UID')
ck(follow('/catalog?lang=de',foreign_host)==foreign,'reproduced old relative URL selects different section')
section_url=foreign_result[items[1]]['href']
ck(urlsplit(section_url).path=='/catalog' and not urlsplit(section_url).netloc and parse_qs(urlsplit(section_url).query)=={f'pi_{fb}':[items[1]],'lang':['de']},'managed route and parameters from snapshot')
ck(follow(section_url,foreign_host)==foreign,'follow local managed section to exact UID')
primary_result,_=links([direct,items[1]])
ck(primary_result[direct]['href']=='/catalog?lang=de' and follow(primary_result[direct]['href'])==uid,'primary relative direct page')
ck(primary_result[items[1]]['href'].startswith(foreign_host+'/catalog?') and follow(primary_result[items[1]]['href'])==foreign,'follow foreign managed section to exact UID')
# A registered host may override the homepage. That does not change the
# primary page's canonical root, even if the alias uses the same root path.
root_entry=entry(507);root_uid=page(11,'primary-home',11)
db.execute("INSERT INTO core_content_pages VALUES(?,?,'card')",(root_uid,root_entry))
alias_uid=page(12,'alias-home',12)
db.execute('UPDATE core_site_hosts SET home_uid=? WHERE origin=?',(alias_uid,foreign_host))
root_link,_=links([root_entry],foreign_host)
ck(root_link[root_entry]['href']=='https://primary.example.test/?lang=de' and follow(root_link[root_entry]['href'],foreign_host)==root_uid,'primary home unaffected by alias home')
ck(follow('/?lang=de',foreign_host)==alias_uid,'old relative root resolves different UID')
# Local-only is about the canonical destination, not an ordinary-page slug
# that happens to be visible on the requesting alias.
out,_=resolve([root_entry],local=True,host=foreign_host);ck(not out,'local-only does not return primary-only direct route')
db.execute('UPDATE core_page_blocks SET enabled=1 WHERE id=?',(lb,))
db.execute('UPDATE core_pages SET position=0 WHERE uid=?',(local,))
out,_=links([items[1]],foreign_host);ck(out[items[1]]['block']==fb,'local managed route outranks primary ordinary placement')
out,_=resolve([items[1]],local=True,host=foreign_host);ck(out[items[1]]['block']==fb,'local-only chooses canonical host')
db.execute('UPDATE core_page_blocks SET enabled=0 WHERE id=?',(fb,))
out,_=resolve([items[1]],local=True,host=foreign_host);ck(not out,'local-only cannot silently use a foreign ordinary placement')
db.execute('UPDATE core_page_blocks SET enabled=1 WHERE id=?',(fb,))
db.execute('UPDATE core_page_blocks SET enabled=0 WHERE id=?',(lb,))
# Count queries through the real public field projection, including the final
# hrefs. Use different targets, not repeated references to a single object.
add_type('reference-fixture');source=entry(601,'reference-fixture')
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public) VALUES('reference-fixture','related','Related','references',1)")
db.execute("UPDATE core_content_entries SET state='published' WHERE entry_id=?",(items[0],))
for amount in (1,20,401):
    db.execute("DELETE FROM core_content_links WHERE entry_id=?",(source,))
    db.executemany("INSERT INTO core_content_links VALUES('reference-fixture',?,'related',?,?)",[(source,target,i) for i,target in enumerate(items[:amount])])
    out,queries=call('projection',[[{'type_key':'reference-fixture','entry_id':source}],'de',None,'*'],foreign_host)
    actual=out['reference-fixture'][source]['related']['links']
    ck(len(actual)==amount and all(x['href']==f'/catalog?pi_{fb}={target}&lang=de#block-{fb}' for x,target in zip(actual,items[:amount])),'all final projected URLs preserve target and route')
    if amount==1: projection_one=len(queries)
    if amount==20: ck(len(queries)==projection_one,'no extra SQL for formatting 20 final URLs')
    if amount==401: ck(len(queries)<=projection_one+3,'bounded SQL through formatting 401 URLs')
    ck(not any('SELECT s.route_path FROM core_site_sections' in sql for sql,_ in queries),'no per-link path read')
    print(f'Projection {amount} targets: {len(queries)} SQL queries including href formatting.')
# Field projection must keep ACL and current route state at the next read.
db.execute("INSERT INTO core_content_links VALUES('reference-fixture',?,'related',?,401)",(source,secret))
out,_=call('projection',[[{'type_key':'reference-fixture','entry_id':source}],'de',None,'*'],foreign_host)
ck(len(out['reference-fixture'][source]['related']['links'])==401,'private target removed from final links')
db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','private','account',1,'reader')")
out,_=call('projection',[[{'type_key':'reference-fixture','entry_id':source}],'de',1,'*'],foreign_host)
private_link=out['reference-fixture'][source]['related']['links'][-1]['href']
ck(len(out['reference-fixture'][source]['related']['links'])==402 and private_link.startswith('https://primary.example.test/private?') and follow(private_link,foreign_host)==private,'authorized foreign reference keeps canonical destination')
db.execute("DELETE FROM core_scoped_role_assignments WHERE scope_kind='type' AND principal_kind='account' AND type_key='private' AND account_id=1")
out,_=call('projection',[[{'type_key':'reference-fixture','entry_id':source}],'de',1,'*'],foreign_host)
ck(len(out['reference-fixture'][source]['related']['links'])==401,'revoked rights disappear from actual href projection')
db.execute("UPDATE core_site_sections SET route_path='/renamed-catalog' WHERE page_uid=?",(foreign,))
out,_=call('projection',[[{'type_key':'reference-fixture','entry_id':source}],'de',None,'*'],foreign_host)
ck(all(x['href'].startswith('/renamed-catalog?') for x in out['reference-fixture'][source]['related']['links']),'route changes visible without persistent cache')
# Independently sized fixtures: the batch and scalar projections must agree,
# including live state changes, not merely return the expected row count.
db = schema['fresh'](schema['target']); db.row_factory = sqlite3.Row
add_type('fixture')
config={'type':'fixture','set':'fixture','view':'list'}
db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES('fixture','Fixture','catalog')")
scope,_=call('scope',[config])
ids=[entry(i+1) for i in range(100)]
uids=[]; blocks=[]
for i,id in enumerate(ids):
    uid=page(i+1,'item-'+str(i+1),i+1);uids.append(uid)
    blocks.append(db.execute("INSERT INTO core_page_blocks(page_uid,module_id,position,config_json,enabled,scope_key) VALUES(?,'@content',0,?,1,?)",(uid,json.dumps(config),scope)).lastrowid)
    db.execute("INSERT INTO core_content_members VALUES('fixture',?)",(id,))
    db.execute('UPDATE core_content_documents SET body=? WHERE subject=?',(f'<a href="/files/body-{i}.txt">File</a>',id))
    db.execute("INSERT INTO core_content_translations(subject,locale,title,body) VALUES(?,'de','Translated',?)",(id,f'<a href="/files/de-{i}.txt">File</a>'))
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,searchable) VALUES('fixture','label','Label','text',1,1)")
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public) VALUES('fixture','file','File','file',1)")
for i,id in enumerate(ids):
    db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('fixture',?,'label',?)",(id,'Search '+str(i)))
    db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('fixture',?,'file',?)",(id,f'/files/field-{i}.txt'))
    db.execute("INSERT INTO core_media_claims(path) VALUES(?)",(f'/files/field-{i}.txt',))
    db.execute("INSERT INTO core_media_references(module_id,scope_key,record_key,field_key,path,public) VALUES('@content','catalog',?,'file',?,1)",(id,f'/files/field-{i}.txt'))
for count in (1,20,100):
    selected=blocks[:count][::-1]
    result,new=call('placements',[selected,True]); old,scalar=call('placements-single',[selected,True])
    ck(result==old and [r['id'] for r in result]==selected,'placement projection and priority')
    ck(len(new)==3 and len(scalar)==3*count,'placement query budget')
    result,new_media=call('media',[ids[:count],None]);old,scalar_media=call('media-single',[ids[:count],None])
    ck(result==old and len(result)==count,'authorized current media projection')
    ck(all(len(v)==3 for v in result.values()),'localized, base and field file references')
    if count==1: media_one=len(new_media);media_scalar_one=len(scalar_media)
    ck(len(new_media)==media_one and len(scalar_media)==media_scalar_one*count,'media query budget')
    print(f'SQL-OPT-05 {count} owners/sources: placements {len(scalar)} -> {len(new)}; media {len(scalar_media)} -> {len(new_media)}.')
for count in (1,20,100):
    db.execute('DELETE FROM core_content_members')
    db.executemany("INSERT INTO core_content_members VALUES('fixture',?)",[(x,) for x in ids[:count]])
    row=dict(db.execute('SELECT * FROM core_page_blocks WHERE id=?',(blocks[0],)).fetchone());row['config']=config
    out,queries=call('search',[row]);ck(len(out)==count,'search returns all selected records')
    ck(all('Search '+str(i) in row['text'] and '/files/field-'+str(i)+'.txt' in [f['url'] for f in row['files']] for i,row in enumerate(out)),'search keeps text and attachment projection')
    ck(len(queries)==1+2*((count+31)//32),'search grows by batch, not by record')
    marks,queries=call('marks',[[f'field-{i}.txt' for i in range(count)]]);ck(len(marks)==count and all(marks.values()),'live delivery marks all authorized files')
    if count==1: marks_one=len(queries)
    ck(len(queries)==marks_one,'file authorization budget')
    print(f'SQL-OPT-05 {count} search records: {1+2*count} scalar -> {1+2*((count+31)//32)} SQL; file marks: {len(queries)} SQL.')
db.execute("UPDATE core_content_fields SET public=0 WHERE type_key='fixture' AND field_key='file'")
marks,_=call('marks',[['field-0.txt']]);ck(marks=={'/files/field-0.txt':False},'historical public claim cannot override private field')
db.execute("UPDATE core_content_fields SET public=1 WHERE type_key='fixture' AND field_key='file'")
db.execute('UPDATE core_page_blocks SET enabled=0 WHERE id=?',(blocks[0],))
out,_=call('placements',[blocks[:2],True]);ck([r['id'] for r in out]==blocks[1:2],'disabled source revoked')
db.execute("UPDATE core_content_access SET visibility='assigned' WHERE type_key='fixture'")
out,_=call('placements',[blocks[:2],True]);ck(not out,'private source excluded')
out,_=call('media',[ids[:2],None]);ck(not out,'media revoked with type access')
db.execute("UPDATE core_content_access SET visibility='public' WHERE type_key='fixture'")
db.execute("UPDATE core_content_entries SET state='archived' WHERE entry_id=?",(ids[0],))
out,_=call('media',[ids[:2],None]);ck(ids[0] not in out and ids[1] in out,'media revoked with archive')
db.execute("UPDATE core_content_entries SET state='published' WHERE entry_id=?",(ids[0],))
# Nested reply files are visible only through a live root and visible ancestry.
reply_ids=['c-'+format(i,'032x') for i in (1001,1002)]
for i,r in enumerate(reply_ids):
    insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no,parent_reply) VALUES(?,'fixture','','Reply','en','published',0,1,1,?,?,?)",(r,ids[0],i+1,i or None))
    db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('fixture',?,'file',?)",(r,f'/files/reply-{i}.txt'))
out,_=call('media',[reply_ids,None]);old,_=call('media-single',[reply_ids,None]);ck(out==old and len(out)==2,'visible nested reply attachments')
db.execute("UPDATE core_content_entries SET state='archived' WHERE entry_id=?",(reply_ids[0],))
out,_=call('media',[reply_ids,None]);ck(not out,'hidden ancestor revokes all reply media')
for uid,id in zip(uids,ids): db.execute("INSERT INTO core_content_pages VALUES(?,?,'card')",(uid,id))
for count in (1,20,100):
    args=[uids[:count],'de',None];out,new=call('page-entries',args);old,scalar=call('page-entries-single',args)
    ck(out==old and len(out)==count and all(x['title']=='Translated' for x in out.values()),'typed page translation projection')
    ck(len(new)==1 and len(scalar)==count,'typed page query budget')
    print(f'SQL-OPT-05 {count} typed pages: {len(scalar)} -> {len(new)}.')
out,queries=call('discussion',[ids[0],1,10,True]);ck(out=={'items':[],'total':0,'pages':1,'number':1} and len(queries)==1,'public discussion empty result and one query')
# VM counts are sampled in steps of 100 on exactly the SQL emitted by PHP.
# Native tests separately check counts and results on target PDO SQLite.
def vm_budget(queries):
    if native: return 'native (VM not measured)'
    steps=0
    def tick():
        nonlocal steps
        steps+=100
        return 0
    db.set_progress_handler(tick,100)
    try:
        for sql,args in queries: db.execute(sql,args).fetchall()
    finally: db.set_progress_handler(None,0)
    return steps

# U2: stable managed placement identity; reuse of a data definition in an
# ordinary view does not create an independent route or hide the definition.
db = schema['fresh'](schema['target']); db.row_factory = sqlite3.Row
for key in ('forum','root','secondary','ordinary','private','gallery'):
    add_type(key)
    db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES(?,?,'catalog')",(key,key))
uid=page(1,'managed',1); gallery=page(2,'photos',2); ordinary=page(3,'ordinary-page',3)
def place(uid,pos,kind,group,view='forum',enabled=1):
    c={'type':kind,'set':group,'view':view,'title':kind}
    return db.execute("INSERT INTO core_page_blocks(page_uid,module_id,position,config_json,enabled) VALUES(?,'@content',?,?,?)",(uid,pos,json.dumps(c),enabled)).lastrowid
primary=place(uid,0,'root','root');g=place(gallery,0,'gallery','gallery','gallery')
db.execute("INSERT INTO core_site_sections VALUES(?,?, 'forum','root','root',NULL,'/managed')",(uid,primary))
db.execute("INSERT INTO core_site_sections VALUES(?,?, 'gallery','gallery','gallery',NULL,'/photos')",(gallery,g))
second=place(uid,1,'secondary','secondary')
db.execute('INSERT INTO core_site_instances VALUES(?,?)',(second,uid))
for i in range(2,101):
    key=f'instance-{i}'
    add_type(key);db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES(?,?,'catalog')",(key,key));instance=place(uid,i,key,key)
    db.execute('INSERT INTO core_site_instances VALUES(?,?)',(instance,uid))
# Independent instances are shown by the same classifier used by route ACL.
rows,new=call('place-catalog',['forum']);old,scalar=call('place-catalog-reference',[])
normalized=[{k:r[k] for k in ('id','available','public_route')} for r in rows]
ck(normalized==old and len(rows)==100 and all(r['instance_block'] for r in rows),'canonical secondary instance list equals previous valid list')
ck(len(new)==1 and len(scalar)==401,'100 secondary catalog rows read in one SQL')
print(f'SQL-OPT-14 100 valid secondary instances: {len(scalar)} -> {len(new)} SELECT; VM {vm_budget(scalar)} -> {vm_budget(new)}.')
# Batch recursive trees keep independent roots, visible branches and translations.
for row in rows:
    key=json.loads(row['config_json'])['set']
    db.execute("INSERT INTO core_content_sets(set_key,parent_key,title,kind) VALUES(?,?,?,'catalog')",(key+'-child',key,'Child'))
    db.execute("INSERT INTO core_content_sets(set_key,parent_key,title,kind,public) VALUES(?,?,?,'category',0)",(key+'-hidden',key,'Hidden'))
    db.execute("INSERT INTO core_content_sets(set_key,parent_key,title,kind) VALUES(?,?,?,'category')",(key+'-desc',key+'-hidden','Hidden descendant'))
ids=[r['id'] for r in rows]
for count in (1,20,100):
    for public in (False,True):
        args=[ids[:count],'de',public];out,batch=call('place-groups',args);old,scalar=call('place-groups-reference',args)
        ck(out==old and len(out)==count,'batch group projection identical to scalar')
        ck(len(batch)==1 and len(scalar)==count,'group tree SQL budget')
        ck(all(len(tree)==(2 if public else 4) for tree in out.values()),'closed ancestors stay closed')
    print(f'SQL-OPT-14 {count} public group trees: {len(scalar)} -> {len(batch)} SELECT; VM {vm_budget(scalar)} -> {vm_budget(batch)}.')
ck(call('place-groups',[[],'de',True])==([],[]),'empty group tree list reads nothing')
# A copy of the primary's source and a forum view on a non-forum route
# remain ordinary blocks. They must not acquire independent route identity.
copy=place(uid,101,'root','root');sameSet=place(uid,102,'ordinary','root');foreignType=place(uid,103,'gallery','gallery');wrongRoute=place(gallery,1,'ordinary','ordinary');freeView=place(ordinary,0,'private','private');db.execute("UPDATE core_content_access SET visibility='assigned' WHERE type_key='private'")
rows,new=call('place-catalog',['forum']);ck(len(rows)==100 and not set([copy,sameSet,foreignType,wrongRoute,freeView])&{r['id'] for r in rows},'ordinary view cannot be classified as independent instance')
ordinaryRows,_=call('place-catalog',[None]);ck({r['id'] for r in ordinaryRows}=={copy,sameSet,foreignType,wrongRoute,freeView},'all reused views remain accessible from block catalog')
ck(next(r for r in ordinaryRows if r['id']==freeView)['visibility']=='assigned','private type remains private in ordinary catalog')
definitions,_=call('place-definitions',[]);ck('ordinary' in definitions and 'secondary' not in definitions and 'root' not in definitions,'only actual managed instances consume definitions')
# Live route and scoped gate have the same meaning as the two previous
# checks; unknown identities fail closed. No rights are stored in the list.
for target,host,actor in [(uid,'',None),(gallery,'',None),(ordinary,'',None),(uid,'https://wrong.test',None)]:
    args=[target,actor,host];new,nq=call('place-scope',args);old,oq=call('place-gate-reference',args)
    ck(new==old and len(nq)==1,'combined route and scope agrees with previous checks')
    if target==uid and host=='': print(f'SQL-OPT-14 combined route/scope: {len(oq)} -> {len(nq)} SELECT; VM {vm_budget(oq)} -> {vm_budget(nq)}.')
    result,nq=call('place-route',[target,host]);old,oq=call('place-route-reference',[target,host]);ck(result==old and len(nq)==1,'single route gate agrees with previous route check')
db.execute('UPDATE core_page_blocks SET enabled=0 WHERE page_uid=?',(uid,));ck(call('place-scope',[uid,None,''])[0] is False,'all managed instances disabled close the route')
db.execute('UPDATE core_page_blocks SET enabled=1 WHERE id=?',(copy,));ck(call('place-scope',[uid,None,''])[0] is False,'reused view cannot reopen disabled route')
db.execute('UPDATE core_page_blocks SET enabled=1 WHERE id=?',(second,));ck(call('place-scope',[uid,None,''])[0] is True,'enabled independent instance restores route')
db.execute("UPDATE core_content_access SET visibility='assigned' WHERE type_key='secondary'");ck(call('place-scope',[uid,None,''])[0] is False,'private surviving instance does not open anonymous route')
ck(call('place-scope',['f'*32,None,''])[0] is False,'unknown page denies')
# Live target + policy uses one indexed query without reading record body.
rootRecord=entry(1,'root');secondaryRecord=entry(2,'secondary');reply='c-'+'3'*32
insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no) VALUES(?,'root','','reply','en','published',0,1,1,?,1)",(reply,rootRecord))
db.execute("INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'actor','actor@example.test','fixture',1,1),(2,'banned','banned@example.test','fixture',1,1)")
db.execute('UPDATE core_accounts SET banned_until=4102444800 WHERE id=2')
def bound_row(block_id):
    row=dict(db.execute('SELECT * FROM core_page_blocks WHERE id=?',(block_id,)).fetchone())
    row['config']=json.loads(row['config_json']);return row
def bound_block(config,seq):
    place_uid=page(1000+seq,'bound-'+str(seq),1000+seq)
    return bound_row(block(place_uid,config))
mask_blocks={key:bound_block({'type':key,'set':'','view':'list'},i) for i,key in enumerate(('root','secondary',''))}
for actor,kind,target,permission in [(1,'root',rootRecord,'view'),(1,'root',rootRecord,'comment'),(1,'root',rootRecord,'edit'),(1,'root',secondaryRecord,'view'),(1,'',secondaryRecord,'view'),(1,'',reply,'view'),(2,'root',rootRecord,'comment'),(1,'root','c-'+'4'*32,'view')]:
    args=[actor,mask_blocks[kind],permission,target]
    new,nq=call('place-mask',args);old,oq=call('place-mask-reference',args)
    ck(new==old and len(nq)==1,'target ACL agrees with original type policy')
    if kind=='root' and target==rootRecord and actor==1 and permission=='view': print(f'SQL-OPT-14 record-target ACL: {len(oq)} -> {len(nq)} SELECT; VM {vm_budget(oq)} -> {vm_budget(nq)}.')
db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','secondary','account',1,'editor')")
ck(call('place-mask',[1,mask_blocks['secondary'],'edit',secondaryRecord])[0] is True,'new grant observed immediately')
ck(call('place-scope',[uid,1,''])[0] is True,'assigned private place readable by allowed user')
db.execute("UPDATE core_scoped_role_assignments SET role_key='blocked' WHERE scope_kind='type' AND principal_kind='account' AND type_key='secondary' AND account_id=1")
ck(call('place-mask',[1,mask_blocks['secondary'],'edit',secondaryRecord])[0] is False,'live grant revocation')
ck(call('place-scope',[uid,1,''])[0] is False,'revoked place access closes route')
# The same material definition can be displayed by independent live blocks.
# Identity, scope hash and revision are verified inside the actual SELECT,
# including the page's current access; no user-supplied context is accepted.
left=mask_blocks['root'];right=bound_block(left['config'],3)
ck(left['scope_key']==right['scope_key'] and left['id']!=right['id'],'identical definition, independent placement identity')
ck(call('bound-scope',[left])[0]==left['scope_key'],'runtime context is not persisted in the definition hash')
plans,_=call('bound-plan',[[left,right]])
ck(len(plans)==2 and plans[0][0]==plans[1][0] and plans[0][1]!=plans[1][1],'compiled sources distinguish the two placements')
def bound_total(row,actor=None,extra=None):
    return call('bound-page',[row,extra or {},actor])[0]['total']
def found(row):
    return bool(call('search',[row])[0])
ck(bound_total(left)==bound_total(right)==1,'both active placements read the same object')
ck(found(left) and found(right),'search reads live placement')
ck(len(call('feed-bound',[left,rootRecord])[0])==1,'feed source reads live placement')
ck(call('delivery-bound',[left,rootRecord])[0]==rootRecord,'delivery source reads live placement')
ck(call('content-page',[{'type':'root','_placement':{'id':left['id']}},1,10])[0]=={'rejected':True},'JSON cannot forge a placement context')
ck(call('bound-page',[left|{'scope_key':'0'*64}])[0]=={'rejected':True},'invalid definition hash rejected before reading')
ck(call('bound-page',[left|{'config':left['config']|{'_placement':None}}])[0]=={'rejected':True},'configuration cannot inject runtime placement identity')
db.execute('UPDATE core_page_blocks SET enabled=0 WHERE id=?',(left['id'],))
ck(bound_total(left)==0 and bound_total(right)==1,'disabled placement does not suppress independent identical source')
ck(not found(left) and found(right),'search rejects stale disabled source')
ck(not call('feed-bound',[left,rootRecord])[0],'feed rejects stale disabled source')
ck(call('delivery-bound',[left,rootRecord])[0] is False,'delivery rejects stale disabled source')
ck(call('place-mask',[1,left,'comment',rootRecord])[0] is False,'action rejects stale disabled placement')
ck(call('place-mask',[1,right,'comment',rootRecord])[0] is True,'other placement still allows action')
db.execute('UPDATE core_page_blocks SET enabled=1,revision=revision+1 WHERE id=?',(left['id'],))
ck(bound_total(left)==0 and bound_total(bound_row(left['id']))==1,'stale revision denied, current revision reads')
ck(call('place-mask',[1,left,'comment',rootRecord])[0] is False,'stale revision cannot authorize action')
left=bound_row(left['id'])
db.execute('UPDATE core_pages SET published=0 WHERE uid=?',(left['page_uid'],))
ck(bound_total(left)==0 and bound_total(right)==1,'unpublished page invalidates only its placement')
ck(call('place-mask',[1,left,'comment',rootRecord])[0] is False,'unpublished page cannot authorize action')
db.execute('UPDATE core_pages SET published=1,access=2 WHERE uid=?',(left['page_uid'],))
ck(bound_total(left)==0 and bound_total(left,1)==0,'type grant cannot bypass restricted page')
db.execute("INSERT INTO core_named_roles(scope_kind,scope_key,role_id,title) VALUES('site','','bound-role','Bound role')")
db.execute("INSERT INTO core_named_role_permissions(scope_kind,scope_key,role_id,permission) VALUES('site','','bound-role','page.restricted')")
db.execute("INSERT INTO core_named_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_id) VALUES('site','','account',1,'bound-role')")
ck(bound_total(left,1)==1 and bound_total(left)==0,'live site permission admits only authorized user')
ck(call('place-mask',[1,left,'comment',rootRecord])[0] is True,'same page permission allows action')
db.execute("DELETE FROM core_named_role_assignments WHERE scope_kind='site' AND scope_key='' AND principal_kind='account' AND account_id=1 AND role_id='bound-role'")
ck(bound_total(left,1)==0 and call('place-mask',[1,left,'comment',rootRecord])[0] is False,'page grant revocation immediate')
db.execute('UPDATE core_pages SET access=1 WHERE uid=?',(left['page_uid'],))
db.execute('UPDATE core_page_blocks SET page_uid=?,position=1 WHERE id=?',(right['page_uid'],left['id']))
ck(bound_total(left)==0 and bound_total(bound_row(left['id']))==1,'old page binding rejected after moving ordinary block')
left=bound_row(left['id'])
db.execute('DELETE FROM core_page_blocks WHERE id=?',(left['id'],))
ck(bound_total(left)==0 and bound_total(right)==1,'deleted placement cannot read while surviving source still works')
ck(call('place-mask',[1,left,'comment',rootRecord])[0] is False,'deleted placement cannot authorize action')
# A material query without a page-bound context remains a distinct domain
# operation; it is not falsely associated with some arbitrary placement.
ck(call('content-page',[{'type':'root'},1,10])[0]['total']==1,'standalone material query retains type-based contract')
# Local policy is independent of the reusable definition, without changing
# the type grant. All public and signed source paths must agree.
peer=bound_block(right['config'],4)
place_id=right['id']; peer_id=peer['id']
ck(bound_total(right)==bound_total(peer)==1,'both placements inherit existing rights')
db.execute("INSERT INTO core_placement_access(block_id) VALUES(?)",(place_id,))
ck(bound_total(right)==0 and bound_total(peer)==1,'assigned policy closes only selected block')
ck(not found(right) and found(peer),'search does not disclose closed placement')
ck(not call('feed-bound',[right,rootRecord])[0],'feed excludes closed local source')
ck(call('delivery-bound',[right,rootRecord])[0] is False,'delivery excludes closed local source')
ck(bound_total(right,1)==0 and call('place-mask',[1,right,'comment',rootRecord])[0] is False,'missing local assignment denies even type grant')
db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('placement',?,'account',1,'reader')",(place_id,))
ck(bound_total(right,1)==1 and bound_total(right)==0,'local reader sees assigned placement')
ck(call('place-mask',[1,right,'view',rootRecord])[0] is True and call('place-mask',[1,right,'comment',rootRecord])[0] is False,'reader cannot comment')
db.execute("UPDATE core_scoped_role_assignments SET role_key='administrator' WHERE scope_kind='placement' AND principal_kind='account' AND block_id=? AND account_id=1",(place_id,))
ck(call('place-mask',[1,right,'comment',rootRecord])[0] is True,'local grant within type cap')
ck(call('place-mask',[1,right,'settings',rootRecord])[0] == call('place-mask',[1,peer,'settings',rootRecord])[0],'local administrator cannot exceed material cap')
db.execute("UPDATE core_scoped_role_assignments SET role_key='blocked' WHERE scope_kind='placement' AND principal_kind='account' AND block_id=? AND account_id=1",(place_id,))
ck(bound_total(right,1)==0 and bound_total(peer,1)==1,'revocation affects only target placement')
db.execute("UPDATE core_placement_access SET mode='inherit',revision=revision+1 WHERE block_id=?",(place_id,))
ck(bound_total(right)==1 and call('place-mask',[1,right,'comment',rootRecord])[0] is True,'inherit ignores stored local assignments')
db.execute("UPDATE core_placement_access SET mode='local',revision=revision+1 WHERE block_id=?",(place_id,))
ck(bound_total(right,1)==0,'reactivated local policy retains assignment')
db.execute('DELETE FROM core_page_blocks WHERE id=?',(place_id,))
ck(db.execute('SELECT count(*) FROM core_placement_access WHERE block_id=?',(place_id,)).fetchone()[0]==0,'deletion cascades local policy')
ck(db.execute('SELECT count(*) FROM core_placement_account_roles WHERE block_id=?',(place_id,)).fetchone()[0]==0,'deletion cascades local assignments')
ck(bound_total(peer)==1,'surviving placement unaffected by local deletion')

# The bound batch is not a limit on the number of placements. Reuse an
# existing data definition and catalog in ordinary views without copies.
extra=[place(ordinary,i,'secondary','secondary') for i in range(1,402)]
out,queries=call('place-groups',[extra+[extra[0]],'de',True]);ck(len(out)==401 and all(len(tree)==2 for tree in out.values()) and len(queries)==2,'401 group trees without truncation or duplicate request work')
ck(db.execute('PRAGMA foreign_key_check').fetchall()==[],'context fixture foreign keys intact')
# Two managed routes with an identical type/catalog and a descendant route.
# Neither route registration nor a local ACL can mutate the shared source.
db=schema['fresh'](schema['target']);db.row_factory=sqlite3.Row
add_type('shared');db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES('shared','Shared','catalog')")
db.execute("INSERT INTO core_content_sets(set_key,parent_key,title,kind) VALUES('child','shared','Child','catalog')")
for i in (1,2,3): db.execute('INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,1,1)',(i,f'reuse{i}',f'reuse{i}@example.test','fixture'))
a=page(1,'reuse-a',1);b=page(2,'reuse-b',2);c=page(3,'reuse-c',3)
pa=place(a,0,'shared','shared');pb=place(b,0,'shared','shared');pc=place(c,0,'shared','child')
for uid,block,cat,path in [(a,pa,'shared','/reuse-a'),(b,pb,'shared','/reuse-b'),(c,pc,'child','/reuse-c')]:
    config=json.loads(db.execute('SELECT config_json FROM core_page_blocks WHERE id=?',(block,)).fetchone()[0])
    config|=dict(size=20,comment_size=30,show_fields=0,order='activity')
    scope,_=call('scope',[config])
    db.execute('UPDATE core_page_blocks SET config_json=?,scope_key=? WHERE id=?',(json.dumps(config),scope,block))
    db.execute("INSERT INTO core_site_sections VALUES(?,?,'forum','shared',?,NULL,?)",(uid,block,cat,path))
# Both placements keep a complete catalog tree, even when a child has its own route.
trees,_=call('place-groups',[[pa,pb,pc],'en',True]);ck(trees[str(pa)]==trees[str(pb)] and 'child' in trees[str(pa)] and set(trees[str(pc)])=={'child'},'route registration no longer owns catalog hierarchy')
rows,queries=call('place-builder-rows',[])
ck(len(rows)==3 and all(row['shared_type']==1 for row in rows.values()) and len(queries)==1,'shared definition detection in one query')
sources,_=call('place-builder-sources',[]);ck('shared' in sources['types'] and set(sources['catalogs'])=={'shared','child'},'reusable definitions available even if managed')
# The ordinary and delegated AI APIs see the same material ID, not copies.
material=entry(1,'shared');db.execute('INSERT INTO core_content_members VALUES(?,?)',('child',material))
read=lambda ident,actor: call('api-placement-read',[actor,dict(block_id=ident,revision=1,number=1,size=20,entry_id=material),'en'])[0]
ck(all(read(ident,1)['items'][0]['entry_id']==material for ident in (pa,pb,pc)),'three managed placements read one material identity through API')
# Apply separate local rights to two routes that share the same source.
db.execute('INSERT INTO core_placement_access(block_id) VALUES(?)',(pa,))
ck(not call('place-scope',[a,None,''])[0] and call('place-scope',[b,None,''])[0],'local policy closes only selected managed route')
ck(not read(pa,1)['available'] and read(pb,1)['available'],'API enforces independent shared-placement ACL')
db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('placement',?,'account',1,'reader')",(pa,))
ck(call('place-scope',[a,1,''])[0] and not call('place-scope',[a,2,''])[0],'independent account rights on shared route')
ck(read(pa,1)['available'] and not read(pa,2)['available'],'shared-source API honors local account grant')
db.execute('BEGIN');db.execute('DELETE FROM core_site_sections WHERE page_uid=?',(a,));db.execute('DELETE FROM core_pages WHERE uid=?',(a,));db.commit()
ck(call('place-scope',[b,None,''])[0] and db.execute("SELECT count(*) FROM core_content_types WHERE type_key='shared'").fetchone()[0]==1,'removal preserves common source and sibling route')
ck(db.execute('PRAGMA foreign_key_check').fetchall()==[],'shared route integrity')
# Personal views use an actual, revision-bound managed placement, not a
# synthetic block containing only type and catalog. The current ACL still
# revokes the route even if the personal view was previously authorized.
for number,preset,view in ((4,'blog','feed'),(5,'gallery','cards')):
    uid=page(number,'personal-'+preset,number)
    ident=place(uid,0,'shared','shared',view)
    scope,_=call('scope',[bound_row(ident)['config']])
    db.execute('UPDATE core_page_blocks SET scope_key=? WHERE id=?',(scope,ident))
    db.execute("INSERT INTO core_site_sections VALUES(?,?,?,'shared','shared',NULL,?)",(uid,ident,preset,'/personal-'+preset))
    row=bound_row(ident)
    ck(call('personal-kind',[row,1])[0]==preset,'actual managed personal route '+preset)
    ck(call('personal-kind',[row,None])[0] is None,'anonymous personal route denied')
    incomplete={k:v for k,v in row.items() if k not in ('revision','scope_key')}
    ck(call('personal-kind',[incomplete,1])[0] is None,'incomplete placement denied')
    ck(call('personal-kind',[row|{'revision':row['revision']+1},1])[0] is None,'stale placement denied')
    db.execute('INSERT INTO core_placement_access(block_id) VALUES(?)',(ident,))
    ck(call('personal-kind',[row,1])[0] is None,'local access revocation denies personal route')
    db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('placement',?,'account',1,'reader')",(ident,))
    ck(call('personal-kind',[row,1])[0]==preset and call('personal-kind',[row,2])[0] is None,'restored scoped reader, other actor denied')
    db.execute('UPDATE core_page_blocks SET enabled=0 WHERE id=?',(ident,))
    ck(call('personal-kind',[row,1])[0] is None,'disabled placement denied')
    db.execute('UPDATE core_page_blocks SET enabled=1 WHERE id=?',(ident,))
ck(db.execute('PRAGMA foreign_key_check').fetchall()==[],'personal route fixture integrity')
environment=f'native PDO SQLite {native_version}' if native else f'SQLite {sqlite3.sqlite_version}, PHP PDO test adapter'
print(f'PASS: {n} batched location, final URLs, UID routing, ACL and query-count checks; {environment}.')
