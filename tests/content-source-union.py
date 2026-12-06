#!/usr/bin/env python3
"""Compare actual source-union SQL against the previous scalar query shape.
The same fixture and authorization predicates are used for both. --native
uses the production PDO driver; default executes real SQL through the adapter.
"""
from document_fixture import insert_document
import hashlib,json,runpy,sqlite3,subprocess,sys,tempfile
from pathlib import Path
from contextlib import closing
from native_runtime import require_native_sqlite

root=Path(__file__).resolve().parents[1]
schema=runpy.run_path(str(root/'tests/content-unified-chain.py'))
db=schema['fresh'](schema['target']);db.row_factory=sqlite3.Row
native=sys.argv[1:]==['--native'];assert sys.argv[1:] in ([],['--native'])
if native: require_native_sqlite(root)
db.create_function('cms_selection_rank',1,lambda x:hashlib.sha256(('fixture-'+x).encode()).hexdigest(),deterministic=True)
command=['php','-d','error_reporting=-1',str(root/'tests/content-location-query.php')]
n=0

def ck(ok,label):
    global n
    assert ok,label
    n+=1

def call(mode,sources,kind='both',order='newest',size=19,policy=None,measure=False):
    args=[sources,dict(record_kind=kind,selection_order=order,selection_text='full',size=size),'de',policy or {}]
    req=dict(mode=mode,args=args,host='');queries=[];steps=0
    if native:
        with tempfile.TemporaryDirectory() as d:
            path=Path(d)/'fixture.sqlite3'
            with closing(sqlite3.connect(path)) as target: db.backup(target)
            result=subprocess.run(command,input=json.dumps(req|{'native_db':str(path)})+'\n',capture_output=True,text=True,check=False)
            assert result.returncode==0 and not result.stderr,result.stderr or result.stdout
            message=json.loads(result.stdout)
            return message['result'],len(message['queries']),None
    def tick():
        nonlocal steps
        steps+=100
        return 0
    with subprocess.Popen(command,stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True) as proc:
        try:
            proc.stdin.write(json.dumps(req)+'\n');proc.stdin.flush()
            for line in proc.stdout:
                message=json.loads(line)
                if 'sql' not in message:
                    assert not proc.stderr.read(),message
                    assert proc.wait()==0
                    return message['result'],len(queries),steps
                sql,bind=message['sql'],message['args'];queries.append(sql)
                assert sql.lstrip().upper().startswith(('SELECT','WITH')),sql
                if measure: db.set_progress_handler(tick,100)
                try: rows=[dict(row) for row in db.execute(sql,bind)]
                finally: db.set_progress_handler(None,0)
                proc.stdin.write(json.dumps(rows)+'\n');proc.stdin.flush()
            raise AssertionError(proc.stderr.read())
        finally:
            if proc.poll() is None: proc.kill()

def same(sources,kind='both',order='newest',size=19,policy=None,measure=False):
    old,before,vm0=call('selection-reference',sources,kind,order,size,policy,measure)
    new,after,vm1=call('selection-rows',sources,kind,order,size,policy,measure)
    ck(new==old,f'exact projection: {kind}/{order}/{len(sources)}/{size}')
    return new,before,after,vm0,vm1

def oid(i): return 'c-'+format(i,'032x')
def source(i,type='fixture',set='',actor=None,**config):
    return {'id':i,'actor':actor,'config':{'type':type,'set':set,'view':'list','title':f'Source {i}',**config}}
for key,comments in [('fixture',1),('private',1),('no-comments',0)]:
    db.execute('INSERT INTO core_content_types(type_key,title,comments) VALUES(?,?,?)',(key,key,comments))
for key in ('one','two','closed'):
    db.execute('INSERT INTO core_content_sets(set_key,title,kind,public) VALUES(?,?,\'catalog\',?)',(key,key,int(key!='closed')))
for i in range(1,101):
    key='private' if i in (97,98) else ('no-comments' if i==99 else 'fixture')
    state='draft' if i==96 else 'published';when=4102444800 if i==100 else i%19
    insert_document(db,'INSERT INTO core_content_entries(entry_id,type_key,title,body,summary,locale,state,publish_at,created_at,updated_at) VALUES(?,?,?,?,?,\'en\',?,?,?,?)',
        (oid(i),key,f'Title {i%7}',f'Body {i}',f'Summary {i}',state,when,10+i%13,20+i%17))
    db.execute('INSERT INTO core_content_members VALUES(?,?)',('one' if i%2 else 'two',oid(i)))
    if i%3==0: db.execute('INSERT OR IGNORE INTO core_content_members VALUES(?,?)',('two',oid(i)))
    if i%4==0: db.execute('INSERT INTO core_content_translations(subject,locale,title,summary,body) VALUES(?,\'de\',?,?,?)',(oid(i),f'Titel {i%9}',f'Zusammenfassung {i}',f'Text {i}'))
db.execute("UPDATE core_content_access SET visibility='assigned' WHERE type_key='private'")
db.execute("INSERT INTO core_accounts(id,login,email,password_hash,email_checked,created_at) VALUES(1,'fixture','fixture@example.test','fixture',1,1)")
db.execute("INSERT INTO core_scoped_role_assignments(scope_kind,scope_key,principal_kind,principal_key,role_key) VALUES('type','private','account',1,'reader')")
for i,parent,state in [(1,None,'published'),(2,1,'published'),(3,None,'archived'),(4,3,'published'),(5,None,'published')]:
    thread=oid(1 if i<5 else 2)
    insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no,parent_reply) VALUES(?,'fixture','',?,'en',?,0,?,?,?, ?,?)",(oid(1000+i),f'Reply {i}',state,50+i,60+i,thread,i,parent))
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public) VALUES('fixture','image','Image','image',1)")
for i in (1,2,3,4,5):
    db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('fixture',?,'image',?)",(oid(i),f'/files/{i}.png'))
# Mixed source, overlapping groups, localized titles, stable first source and
# separately authorized discussion scope. No hidden replies or private data.
mixed=[source(1,set='one',display_discussion='0'),source(2,set='two'),source(3),source(4,'private'),source(5,'no-comments'),source(6,set='closed')]
for kind in ('materials','replies','both','images'):
    for order in ('newest','oldest','updated','title','random'):
        rows,*_=same(mixed,kind,order)
        ck(not {oid(96),oid(97),oid(98),oid(100),oid(1003),oid(1004)}&{x['identity'] for x in rows},'hidden content excluded')
rows,*_=same(mixed,'both','newest',200)
byid={x['identity']:x for x in rows}
ck(byid[oid(1)]['source']['id']==1,'first material placement')
ck(byid[oid(1001)]['source']['id']==3 and byid[oid(1005)]['source']['id']==2,'first discussion-enabled placement')
ck(byid[oid(1002)]['reply_position']==2,'visible reply ordinal')
ck(byid[oid(4)]['title']=='Titel 4' and byid[oid(4)]['body']=='Text 4','translation preserved')
rows,*_=same(mixed,'replies',policy={'display_discussion':'deny'})
ck(not rows,'site denial removes all reply sources')
rows,*_=same([source(1,'private'),source(2,'private',actor=1)],'materials')
ck({x['identity'] for x in rows}=={oid(97),oid(98)} and all(x['source']['id']==2 for x in rows),'actor and provenance not conflated')
db.execute("DELETE FROM core_scoped_role_assignments WHERE scope_kind='type' AND principal_kind='account' AND type_key='private' AND account_id=1")
rows,*_=same([source(1,'private'),source(2,'private',actor=1)],'materials')
ck(not rows,'fresh access after revocation')
# More unique sources than the bounded SQL batch, and repeated source after it.
unique=[source(i,entry=oid(i)) for i in range(1,42)]+[source(42,entry=oid(1))]
for order in ('oldest','newest','updated','title','random'):
    rows,before,after,*_=same(unique,'materials',order,200)
    ck(len(rows)==41 and next(x for x in rows if x['identity']==oid(1))['source']['id']==1,'no truncation and first source across batches')
    ck(after==1 and before==42,'one indexed point-source group')
# The point batches do not cap source counts. Distinct predicate groups can
# interleave with point groups; priority always comes from the source order.
many=[source(i,entry=oid(i)) for i in range(1,430)]
rows,before,after,*_=same(many,'materials','oldest',200)
ck(len(rows)==95 and after==2 and before==429,'point batching retains all available materials')
for i in range(1,35):
    key=f'group-{i}'
    db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES(?,?,'catalog')",(key,key))
    db.execute('INSERT INTO core_content_members VALUES(?,?)',(key,oid((i%8)+1)))
# First point and later point of the same compiled group bracket other scopes.
interleaved=[source(1,entry=oid(99),type='no-comments'),source(2,set='one')]+[source(i+3,set=f'group-{i}') for i in range(1,35)]+[source(38,entry=oid(1)),source(39,entry=oid(2)),source(40)]
rows,before,after,*_=same(interleaved,'both','newest',200)
ck(next(x for x in rows if x['identity']==oid(1))['source']['id']==2,'source priority retained across regrouping and batches')
ck(after<before,'multi-predicate batch reduces SQL')
print(f'40 interleaved sources: SQL {before} -> {after}; exact first-source identity')
# Target SQLite 3.54.1 rejected the former 16-way compound query on this
# data. Exercise many independently compiled predicates, not just point IDs.
for i in range(35,101):
    key=f'group-{i}'
    db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES(?,?,'catalog')",(key,key))
    db.execute('INSERT INTO core_content_members VALUES(?,?)',(key,oid((i%8)+1)))
wide=[source(i,set=f'group-{i}') for i in range(1,101)]
wide.insert(45,source(101,entry=oid(1)))
for order in ('newest','title','random'):
    rows,before,after,*_=same(wide,'both',order,200)
    ck(after<before and len(rows)==11,'all distinct predicates retained; bounded compound statements')
print(f'101 interleaved sources: SQL {before} -> {after}; no truncated source list')
# Measured load with the old actual per-source SQL, not just a theoretical count.
for amount in (1,20,100):
    identical=[source(i) for i in range(amount)]
    _,before,after,vm0,vm1=same(identical,'both','newest',19,measure=True)
    ck(before==2*amount and after==2,'identical selection evaluated once per kind')
    print(f'{amount} equivalent sources: SQL {before} -> {after}; VM steps (100-instruction sample) {vm0} -> {vm1}')
_,before,after,vm0,vm1=same(unique,'both','newest',19,measure=True)
print(f'{len(unique)} distinct/overlapping sources: SQL {before} -> {after}; VM steps (100-instruction sample) {vm0} -> {vm1}')
ck(after==2 and before==2*len(unique),'point-source SQL budget')
rows,before,after,*_=same([])
ck(rows==[] and before==after==0,'empty source plan')
print(f'PASS: {n} source union equivalence, provenance, ACL, batching and query-budget checks; SQLite {sqlite3.sqlite_version}.')
