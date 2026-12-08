#!/usr/bin/env python3
"""Verify current schema on a populated SQLite fixture against retained measured VM budgets.
VM steps count SQLite instructions, not network requests or wall-clock time.
"""
from document_fixture import insert_document
import json
from pathlib import Path
import runpy
import sqlite3
import subprocess
import sys
from contextlib import closing
from concurrent.futures import ThreadPoolExecutor
import tempfile
import threading
import time
import math
import os

# Allow an operator-selected target shared library in this test process only.
# Re-exec before importing the engine again, never affect the web runtime.
lib = os.environ.get('CMS_TEST_SQLITE_LIB_DIR')
if lib and os.environ.get('CMS_TEST_SQLITE_REEXEC') != '1':
    directory = Path(lib).resolve(strict=True)
    if not directory.is_dir() or not (directory/'libsqlite3.so.0').is_file():
        raise ValueError('Invalid target SQLite library directory')
    env = dict(os.environ, LD_LIBRARY_PATH=str(directory), CMS_TEST_SQLITE_REEXEC='1')
    os.execve(sys.executable, [sys.executable, '-B', *sys.argv], env)

# VM budgets were measured on the target engine, not the distro Python's
# possibly older linked SQLite. Do not silently relax the threshold.
if sqlite3.sqlite_version_info < (3,54,1):
    print('BLOCKED: VM budgets require Python SQLite 3.54.1+; actual '+sqlite3.sqlite_version+'.')
    raise SystemExit(1)
print('Index-plan SQLite version: '+sqlite3.sqlite_version, flush=True)

assert sys.argv[1:] in ([], ['--load'])
LOAD = sys.argv[1:] == ['--load']

root = Path(__file__).resolve().parents[1]
core = root / 'system/core'
schema = runpy.run_path(str(root/'tests/content-unified-chain.py'))
db = schema['fresh'](schema['target'])
# Capture the actual runtime page queries without requiring native PDO_SQLITE.
php = r'''require $argv[1].'/content-query.php';
class PlanPDO extends PDO {
    public array $queries=[];
    public function __construct() {}
    // This probe captures statements inside a caller-owned read snapshot.
    public function inTransaction(): bool {return true;}
    public function prepare(string $query,array $options=[]): PDOStatement|false {return new PlanStatement($this,$query);}
}
class PlanStatement extends PDOStatement {
    private array $args=[];
    public function __construct(private PlanPDO $db,private string $sql) {}
    public function bindValue(string|int $param,mixed $value,int $type=PDO::PARAM_STR): bool {$this->args[$param]=$value;return true;}
    public function execute(?array $params=null): bool {ksort($this->args);$this->db->queries[]=[$this->sql,array_values($this->args)];return true;}
    public function fetchColumn(int $column=0): mixed {return 10000;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return [];}
}
$db=new PlanPDO();$out=[];
foreach(['type-1',''] as $type) foreach(['newest','oldest','position'] as $order) {
    $db->queries=[];cms_content_page($db,['type'=>$type,'order'=>$order],1,20);
    if(count($db->queries)!==2||!str_starts_with($db->queries[0][0],'SELECT count(*)'))
        throw new LogicException('Expected bounded count and row projection in one snapshot.');
    $out[($type?:'all').'-'.$order]=$db->queries[1];
    if ($order==='newest') $out[($type?:'all').'-count']=$db->queries[0];
}
$thread='c-'.str_pad('2',32,'0',STR_PAD_LEFT);
$out['admin-replies']=[cms_content_admin_replies_sql(),[$thread,10,0]];
$out['discussion']=[cms_content_comment_list_sql(),[$thread,1,10]];
[$sql,$args]=cms_content_moderation_query('pending','type-1');
$out['moderation']=['SELECT * FROM ('.$sql.') AS queue ORDER BY queue.created_at DESC,queue.kind,queue.entry_id,queue.comment_id DESC LIMIT ? OFFSET ?',[...$args,20,0]];
echo json_encode($out,JSON_THROW_ON_ERROR);'''
queries = json.loads(subprocess.check_output(['php','-d','error_reporting=-1','-r',php,str(core)],text=True))
# Preserve ordering/ties, public and private candidates, and state distributions.
ids = [f'c-{i:032x}' for i in range(1,10001)]
db.execute('BEGIN')
for k in range(10):
    t=f'type-{k}'
    db.execute('INSERT INTO core_content_types(type_key,title,comments) VALUES(?,?,1)',(t,t))
    db.execute("UPDATE core_content_access SET visibility='public' WHERE type_key=?",(t,))
for i,identity in enumerate(ids):
    insert_document(db,'INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,position) VALUES(?,?,?,?,?,?,?,?,?,?)',
               (identity,f'type-{i%10}',f'Entry {i}','Body','en','draft' if i%7==0 else 'published',i//100,i%51,1,i%73))
for i in range(1,30001):
    k=(i-1)%1000
    insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no,parent_reply) VALUES(?,?,'','Reply','en',?,0,1,1,?,?,NULL)",
               (f'c-{10000+i:032x}',f'type-{k%10}','pending' if (i//1000)%5==0 else 'published',ids[k],i))
for i,identity in enumerate(ids,1):
    path=f'/files/file-{i}.txt'
    db.execute('INSERT INTO core_media_claims VALUES(?)',(path,))
    for j in range(5):
        db.execute('INSERT INTO core_media_references VALUES(?,?,?,?,?,?)',('@content','catalog',identity,f'field-{j}',path,int(j==0)))
for i in range(1,4001):
    uid=f'{i:032x}'
    insert_document(db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,?,?,1,1,1,?,1,'{}')",(uid,f'page-{i}',f'page-{i}',f'page-{i}',i))
    db.execute('INSERT INTO core_page_blocks(page_uid,module_id,scope_key,position,enabled,config_json) VALUES(?,?,?,?,?,?)',
               (uid,'@content' if i%2 else 'ai-chat',f'scope-{i%100}',0,i%3!=0,json.dumps({'i':i})))
db.execute('COMMIT')
paths=[f'/files/file-{i}.txt' for i in range(1,101)]
bind=','.join('?' for _ in paths)
# Isolate the candidate lookup from the separate live authorization joins.
queries.update({'media-public':(f'SELECT r.module_id,r.scope_key,r.record_key,r.path FROM core_media_references r WHERE r.public=1 AND r.path IN ({bind})',paths),
    'media-picker':("SELECT DISTINCT path FROM core_media_references WHERE public=1 AND path>? ORDER BY path LIMIT 64",['/files/file-1.txt']),
    'media-usage':(f'SELECT path,module_id,scope_key,record_key,field_key FROM core_media_references WHERE path IN ({bind})',paths),
    'block-module':("SELECT config_json FROM core_page_blocks WHERE module_id='@content' AND id<>?",[1]),
    'block-scope':('SELECT 1 FROM core_page_blocks WHERE module_id=? AND scope_key=? AND enabled=1 LIMIT 1',['@content','scope-1'])})
unordered={'media-public','media-usage','block-module'}

def measure(conn):
    out={}
    for name,(sql,args) in queries.items():
        plan=[r[3] for r in conn.execute('EXPLAIN QUERY PLAN '+sql,args)]
        steps=0
        def tick():
            nonlocal steps
            steps+=1
            return 0
        conn.set_progress_handler(tick,1)
        try: rows=conn.execute(sql,args).fetchall()
        finally: conn.set_progress_handler(None,0)
        if name in unordered: rows.sort()
        out[name]=(rows,steps,plan)
    return out

n=0
def check(ok,label):
    global n
    assert ok,label
    n+=1

def occupied(conn):
    return (conn.execute('PRAGMA page_count').fetchone()[0]-conn.execute('PRAGMA freelist_count').fetchone()[0])*conn.execute('PRAGMA page_size').fetchone()[0]


def write_steps(conn):
    # The same 100 new roots and 100 public file claims; never persist test writes.
    steps=0
    def tick():
        nonlocal steps
        steps+=1
        return 0
    conn.execute('BEGIN')
    conn.set_progress_handler(tick,1)
    try:
        for i in range(50001,50101):
            identity=f'c-{i:032x}';path=f'/files/new-{i}.txt'
            insert_document(conn,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'type-1','New','Body','en','published',100,1,1)",(identity,))
            conn.execute('INSERT INTO core_media_claims VALUES(?)',(path,))
            conn.execute("INSERT INTO core_media_references VALUES('@content','catalog',?,'file',?,1)",(identity,path))
        return steps
    finally:
        conn.set_progress_handler(None,0)
        conn.rollback()


# Workload measurement on isolated file-backed copies of the current schema.
# Never open a real CMS database. Python SQLite timings
# exclude PHP, the web server, and the network. DELETE is the default journal
# for a new CMS database; WAL is a separate diagnostic, not a deployment change.
def load_trial(source, expected, readers, writers, journal):
    with tempfile.TemporaryDirectory(prefix='cms-sql-load-') as tmp:
        path = Path(tmp)/'fixture.sqlite3'
        with closing(sqlite3.connect(path,isolation_level=None)) as target:
            source.backup(target)
            assert target.execute('PRAGMA journal_mode='+journal).fetchone()[0]==journal.lower()
        path.chmod(0o600)
        barrier=threading.Barrier(readers+writers)
        read_names=('all-newest','type-1-newest','discussion','media-public')
        def connection():
            c=sqlite3.connect(path,isolation_level=None,timeout=5)
            c.executescript('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF;PRAGMA synchronous=FULL;PRAGMA busy_timeout=5000;')
            return c
        def reader(index):
            times=[]
            with closing(connection()) as c:
                c.execute('PRAGMA query_only=ON')
                barrier.wait(timeout=15)
                for i in range(24):
                    name=read_names[(i+index)%len(read_names)];sql,args=queries[name]
                    start=time.perf_counter_ns();c.execute('BEGIN')
                    try:
                        if name.endswith('-newest'):
                            count=name.replace('-newest','-count');q,a=queries[count]
                            assert c.execute(q,a).fetchall()==expected[count][0],count
                        rows=c.execute(sql,args).fetchall()
                        if name in unordered: rows.sort()
                        assert rows==expected[name][0],name+' inconsistent read'
                        c.execute('COMMIT')
                    except BaseException:
                        if c.in_transaction:c.rollback()
                        raise
                    times.append((time.perf_counter_ns()-start)/1e6)
            return times
        def writer(index):
            times=[]
            with closing(connection()) as c:
                barrier.wait(timeout=15)
                for i in range(30):
                    identity=f'c-{100000+index*1000+i:032x}';file=f'/files/load-{index}-{i}.txt'
                    start=time.perf_counter_ns();c.execute('BEGIN IMMEDIATE')
                    try:
                        # Draft entries and fresh private claims cannot affect the
                        # public selection of the concurrent readers.
                        insert_document(c,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'type-1','Draft','Body','en','draft',0,1,1)",(identity,))
                        c.execute('INSERT INTO core_media_claims VALUES(?)',(file,))
                        c.execute("INSERT INTO core_media_references VALUES('@content','catalog',?,'file',?,0)",(identity,file))
                        c.execute('COMMIT')
                    except BaseException:
                        if c.in_transaction:c.rollback()
                        raise
                    times.append((time.perf_counter_ns()-start)/1e6)
            return times
        start=time.perf_counter_ns()
        with ThreadPoolExecutor(max_workers=readers+writers) as pool:
            rf=[pool.submit(reader,i) for i in range(readers)];wf=[pool.submit(writer,i) for i in range(writers)]
            rt=[v for f in rf for v in f.result()];wt=[v for f in wf for v in f.result()]
        seconds=(time.perf_counter_ns()-start)/1e9
        with closing(connection()) as c:
            assert c.execute('SELECT count(*) FROM core_content_entries').fetchone()==(40000+30*writers,)
            assert c.execute('SELECT count(*) FROM core_media_references').fetchone()==(50000+30*writers,)
            assert c.execute('PRAGMA integrity_check').fetchall()==[('ok',)]
            assert not c.execute('PRAGMA foreign_key_check').fetchall()
        def stats(samples):
            samples=sorted(samples)
            return {'n':len(samples),'p50_ms':round(samples[math.ceil(len(samples)*.5)-1],3),'p95_ms':round(samples[math.ceil(len(samples)*.95)-1],3),'max_ms':round(samples[-1],3)}
        return {'journal':journal,'schema':schema['target'],'readers':readers,'writers':writers,
                'reads':stats(rt),'writes':stats(wt),'transactions_per_second':round((len(rt)+len(wt))/seconds,2),'errors':0}

# Historical comparison evidence stays in docs/database-scaling.md and Git.
# These measured schema-40 ceilings keep the regression gate without old DDL.
budgets={"type-1-newest":1622,"type-1-count":28456,"type-1-oldest":2396,"type-1-position":36908,"all-newest":6143,"all-count":360341,"all-oldest":470466,"all-position":434645,"admin-replies":270,"discussion":3533,"moderation":20994,"media-public":1511,"media-picker":1252,"media-usage":5312,"block-module":14007,"block-scope":16}
cold=measure(db)
db.execute('ANALYZE');new=measure(db)
check(db.execute("SELECT sql FROM sqlite_schema WHERE name='core_page_blocks_module'").fetchone()==
      ('CREATE INDEX core_page_blocks_module ON core_page_blocks(module_id)',),'narrow index')
print(f'Occupied SQLite bytes: {occupied(db)}; insert workload VM steps: {write_steps(db)}.')
for name in queries:
    actual,steps,plan=new[name]
    check(actual==cold[name][0],name+' rows unchanged by ANALYZE')
    # Allow modest instruction-count changes between SQLite versions.
    check(steps<=math.ceil(budgets[name]*1.25),f'{name} schema-40 VM budget: {steps} > {math.ceil(budgets[name]*1.25)}; {plan}')
    print(f'{name}: {steps} VM steps; {len(actual)} rows; {"; ".join(p for p in plan if "ORDER BY" in p or "core_content_entries_public" in p or "core_content_reply_order" in p or "core_media_public_path" in p or "core_page_blocks_scope" in p or "core_page_blocks_module" in p)}')
for name,index in [('type-1-newest','core_content_entries_public'),('admin-replies','core_content_reply_order'),('media-public','core_media_public_path'),('media-picker','core_media_public_path'),('block-scope','core_page_blocks_scope')]:
    check(any(index in p for p in new[name][2]),name+' expected index selected')
check(not any('ORDER BY' in p for p in new['type-1-newest'][2]),'newest no temporary ordering')
check(not any('ORDER BY' in p for p in new['admin-replies'][2]),'admin replies no temporary ordering')
check(db.execute('PRAGMA integrity_check').fetchall()==[('ok',)],'integrity')
check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys')
print(f'PASS: {n} plan, result, budget and integrity checks; SQLite {sqlite3.sqlite_version}.')
if LOAD:
    for journal in ('DELETE','WAL'):
        for readers,writers in ((1,1),(4,2)):
            print(json.dumps(load_trial(db,new,readers,writers,journal)),flush=True)
    print('PASS: four isolated concurrent trials on the current schema; all read results, committed rows and FK/integrity checks verified.')
