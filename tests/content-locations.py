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
            result=subprocess.run(command,input=json.dumps(dict(mode=mode,args=args,host=host,native_db=str(path)))+'\n',capture_output=True,text=True)
            assert result.returncode==0,(mode,result.returncode,result.stderr)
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
standalone,_=call('direct-locations',[[direct,secret],'de',None])
ck(standalone=={direct:out[direct]},'standalone typed address uses the same snapshot and visibility')
for mode,args in [('location',[[]]),('direct-locations',[[]]),('placements',[[],False])]:
    empty,queries=call(mode,args)
    ck(empty==[] and not queries,'empty address scope does not query')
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
# These fixed scenario fragments share the same disposable fixture, helpers
# and check counter. Compile with their real filenames for failure locations.
# They are test-only source, not dynamic runtime code or input-selected paths.
for _cms_fixture_part in ('content-locations-routing.py', 'content-locations-bound.py'):
    _cms_fixture_path = root/'tests'/_cms_fixture_part
    exec(compile(_cms_fixture_path.read_bytes(), str(_cms_fixture_path), 'exec'), globals())
del _cms_fixture_part, _cms_fixture_path
