#!/usr/bin/env python3
"""Compare schema 38/39 on the same populated SQLite fixture.
VM steps count SQLite instructions, not network requests or wall-clock time.
"""
import json
from pathlib import Path
import runpy
import sqlite3
import subprocess

root = Path(__file__).resolve().parents[1]
core = root / 'system/core'
schema = runpy.run_path(str(root/'tests/content-unified-chain.py'))
db = schema['fresh'](38)
# Capture the actual runtime page queries without requiring native PDO_SQLITE.
php = r'''require $argv[1].'/content-query.php';
class PlanPDO extends PDO {
    public array $queries=[];
    public function __construct() {}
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
    db.execute('INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,position) VALUES(?,?,?,?,?,?,?,?,?,?)',
               (identity,f'type-{i%10}',f'Entry {i}','Body','en','draft' if i%7==0 else 'published',i//100,i%51,1,i%73))
for i in range(1,30001):
    k=(i-1)%1000
    db.execute("INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no,parent_reply) VALUES(?,?,'','Reply','en',?,0,1,1,?,?,NULL)",
               (f'c-{10000+i:032x}',f'type-{k%10}','pending' if (i//1000)%5==0 else 'published',ids[k],i))
for i,identity in enumerate(ids,1):
    path=f'/files/file-{i}.txt'
    db.execute('INSERT INTO core_media_claims VALUES(?)',(path,))
    for j in range(5):
        db.execute('INSERT INTO core_media_references VALUES(?,?,?,?,?,?)',('@content','catalog',identity,f'field-{j}',path,int(j==0)))
for i in range(1,4001):
    uid=f'{i:032x}'
    db.execute("INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,?,?,1,1,1,?,1,'{}')",(uid,f'page-{i}',f'page-{i}',f'page-{i}',i))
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

def measure(conn, legacy=False):
    out={}
    for name,(sql,args) in queries.items():
        if legacy and name=='discussion':
            assert 'FROM ranked v CROSS JOIN core_content_entries c' in sql
            sql=sql.replace('FROM ranked v CROSS JOIN core_content_entries c','FROM ranked v JOIN core_content_entries c')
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
            conn.execute("INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'type-1','New','Body','en','published',100,1,1)",(identity,))
            conn.execute('INSERT INTO core_media_claims VALUES(?)',(path,))
            conn.execute("INSERT INTO core_media_references VALUES('@content','catalog',?,'file',?,1)",(identity,path))
        return steps
    finally:
        conn.set_progress_handler(None,0)
        conn.rollback()


# Compare the same snapshot with and without planner statistics. Do not force indexes.
old_cold=measure(db,True)
db.execute('ANALYZE');old=measure(db,True)
old_bytes=occupied(db);old_write=write_steps(db)
raw=(core/'migrations/000039.sql').read_text()
db.executescript(raw)
# Previously existing stats are still present but new index stats are absent.
new_cold=measure(db)
db.execute('ANALYZE');new=measure(db)
print(f'Occupied SQLite bytes: {old_bytes} -> {occupied(db)}; insert workload VM steps: {old_write} -> {write_steps(db)}.')
for name in queries:
    rows,before,_=old[name];actual,after,plan=new[name]
    check(rows==actual==old_cold[name][0]==new_cold[name][0],name+' rows unchanged')
    print(f'{name}: {before} -> {after} VM steps; {len(rows)} rows; {"; ".join(p for p in plan if "ORDER BY" in p or "core_content_entries_public" in p or "core_content_reply_order" in p or "core_media_public_path" in p or "core_page_blocks_scope" in p)}')
for name,index in [('type-1-newest','core_content_entries_public'),('admin-replies','core_content_reply_order'),('media-public','core_media_public_path'),('media-picker','core_media_public_path'),('block-module','core_page_blocks_scope')]:
    check(any(index in p for p in new[name][2]),name+' expected index selected')
for name in ('type-1-newest','admin-replies','media-public','media-picker','discussion'):
    check(new[name][1]<old[name][1],name+' lower VM budget')
check(not any('ORDER BY' in p for p in new['type-1-newest'][2]),'newest no temporary ordering')
check(not any('ORDER BY' in p for p in new['admin-replies'][2]),'admin replies no temporary ordering')
check(new['media-usage'][1]<=old['media-usage'][1]*1.05,'private usage index retained')
check(new['block-module'][1]<=old['block-module'][1]*1.05,'prefix replacement budget')
check(new['moderation'][1]<=old['moderation'][1]*1.05,'moderation budget retained')
check(db.execute('PRAGMA integrity_check').fetchall()==[('ok',)],'integrity')
check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys')
print(f'PASS: {n} plan, result, budget and integrity checks; SQLite {sqlite3.sqlite_version}.')
