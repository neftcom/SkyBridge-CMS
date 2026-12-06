#!/usr/bin/env python3
"""Exercise the shared page removal writer on the current DDL via a test-only PDO bridge.
Real media-reference cleanup, retained translation tombstones and private receipts
share the deletion transaction. The native page writer is tested separately.
"""
from pathlib import Path
from document_fixture import insert_document
import json
import runpy
import sqlite3
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
fixture = r'''
$source=$argv[1];define('DR',$argv[2]);
require_once $source.'/system/core/db.php';
require_once $source.'/system/core/page-write.php';
require_once $source.'/tests/sqlite-bridge.php';
$db=new CmsFixturePDO();
$n=0;function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function rejected(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException $e){ck(true,'rejected');return;}throw new RuntimeException('Invalid removal accepted.');}
[$a,$b,$c,$d,$e]=array_map(static fn($v)=>str_repeat($v,32),str_split('abcde'));
$remove=static fn(string $uid,int $revision)=>cms_transaction($db,static fn(PDO $db)=>cms_page_remove_inside($db,$uid,$revision));
$count=static fn(string $table,string $uid)=>(int)cms_query($db,'SELECT count(*) FROM '.$table.' WHERE page_uid=?',[$uid])->fetchColumn();
$media=static fn(string $uid)=>(int)cms_query($db,"SELECT count(*) FROM core_media_references WHERE module_id='@page' AND scope_key=? AND record_key=?",[$uid,$uid])->fetchColumn();
$events=static fn()=>(int)cms_query($db,"SELECT count(*) FROM core_operation_events WHERE kind GLOB 'document.*.removed'")->fetchColumn();
$group=static fn()=>(int)cms_query($db,"SELECT revision FROM core_navigation_groups WHERE group_id='nav'")->fetchColumn();
$tombstone=static fn(string $uid)=>cms_history_read_raw($db,'translation',cms_history_translation_subject($uid,'de'),2);
rejected(fn()=>cms_page_remove_inside($db,$a,2));
rejected(fn()=>$remove('bad',1));rejected(fn()=>$remove($a,0));rejected(fn()=>$remove($a,1));
foreach([$b,$c,$d] as $uid) rejected(fn()=>$remove($uid,2));
ck($group()===1&&$count('core_navigation_links',$a)===1&&$media($a)===1&&$events()===0,'rejections leave dependent data untouched');
$remove($a,2);
ck((int)cms_query($db,'SELECT count(*) FROM core_pages WHERE uid=?',[$a])->fetchColumn()===0,'page removed');
foreach(['core_content_translations','core_navigation_links'] as $table) ck($count($table,$a)===0,'dependent row removed');
ck($media($a)===0,'actual media reference removed');
ck($group()===2,'navigation group advances once');
ck((int)cms_query($db,'SELECT count(*) FROM core_content_pages WHERE page_uid=?',[$b])->fetchColumn()===1,'bound material retained');
ck($tombstone($a)!==null&&json_decode($tombstone($a),true,32,JSON_THROW_ON_ERROR)['fields']===null,'translation deletion retains tombstone');
ck($events()===2,'page and translation receipts in same transaction');
// Fail the real media cleanup after the translation and navigation writes.
// A rollback must retain both live data and the previous event sequence.
$db->exec("CREATE TRIGGER fixture_fail_media BEFORE DELETE ON core_media_references BEGIN SELECT RAISE(ABORT,'Fixture media failure'); END");
try {$remove($e,2);throw new LogicException('Expected media failure.');}
catch(PDOException $error) {ck(true,'failure propagated');}
ck($group()===2&&$media($e)===1&&$count('core_navigation_links',$e)===1&&$count('core_content_translations',$e)===1,'cleanup rolled back');
ck((int)cms_query($db,'SELECT count(*) FROM core_pages WHERE uid=?',[$e])->fetchColumn()===1,'page survives rollback');
ck($events()===2&&$tombstone($e)===null,'failed removal rolls back history and journal');
$db->exec('DROP TRIGGER fixture_fail_media');$remove($e,2);
ck($group()===3&&$media($e)===0&&$events()===4&&$tombstone($e)!==null,'retry works');
echo json_encode(['passed'=>$n],JSON_THROW_ON_ERROR)."\n";
'''

schema = runpy.run_path(str(root/'tests/content-unified-chain.py'))
db = schema['fresh'](schema['target'])
db.row_factory = sqlite3.Row
a,b,c,d,e = (v*32 for v in 'abcde')
blank='{"source_html":"","page_view":"simple","layout":[],"page_blocks":[],"summary":""}'
for i,uid in enumerate((a,b,c,d,e)):
    insert_document(db,'INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,revision,body_json) VALUES(?,?,?,?,1,1,1,?,1,2,?)',
                    (uid,'page-'+str(i),'','',i,blank))
db.execute("INSERT INTO core_content_types(type_key,title) VALUES('fixture','Fixture')")
db.execute("INSERT INTO core_content_sets(set_key,title,kind) VALUES('fixture','Fixture','catalog')")
entry='c-'+'f'*32
insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'fixture','Material','Text','en','published',0,1,1)",(entry,))
db.execute('INSERT INTO core_content_pages(page_uid,entry_id) VALUES(?,?)',(b,entry))
block=db.execute("INSERT INTO core_page_blocks(page_uid,module_id,position,config_json) VALUES(?,'@content',0,'{\"type\":\"fixture\",\"set\":\"fixture\",\"view\":\"list\"}')",(c,)).lastrowid
db.execute("INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,route_path) VALUES(?,?,'forum','fixture','fixture','/section')",(c,block))
db.execute("INSERT INTO core_site_hosts(origin,locale,home_uid) VALUES('https://fixture.example.test','en',?)",(d,))
db.execute("INSERT INTO core_navigation_groups(group_id,kind,side,position) VALUES('nav','links','top',0)")
for i,uid in enumerate((a,e)):
    db.execute("INSERT INTO core_content_translations(subject,locale,title) VALUES(?,'de','Titel')",(uid,))
    db.execute("INSERT INTO core_navigation_links(page_uid,group_id,label,position) VALUES(?,'nav','Fixture',?)",(uid,i))
    path='/files/'+uid+'.txt'
    db.execute('INSERT INTO core_media_claims(path) VALUES(?)',(path,))
    db.execute("INSERT INTO core_media_references(module_id,scope_key,record_key,field_key,path,public) VALUES('@page',?,?,'file',?,1)",(uid,uid,path))
with tempfile.TemporaryDirectory(prefix='cms-page-removal-') as work:
    proc=subprocess.Popen(['php','-d','error_reporting=-1','-r',fixture,str(root),work],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
    result=None
    try:
        for line in proc.stdout:
            request=json.loads(line)
            if 'passed' in request:
                result=request['passed'];break
            try:
                cur=db.execute(request['transaction']) if 'transaction' in request else db.execute(request['sql'],request['args'])
                reply={'rows':[dict(row) for row in cur] if cur.description else [],'changed':max(0,cur.rowcount)}
            except sqlite3.Error as error:
                reply={'error':str(error)}
            proc.stdin.write(json.dumps(reply)+'\n');proc.stdin.flush()
        err=proc.stderr.read()
        assert proc.wait(timeout=10)==0 and result is not None and not err,err
        assert not db.in_transaction and db.execute('PRAGMA foreign_key_check').fetchall()==[]
    finally:
        if proc.poll() is None: proc.kill();proc.wait()
print(f'PASS: {result} page removal, dependency, cleanup, history, journal and rollback checks; PHP fixture API / SQLite {sqlite3.sqlite_version}.')
