#!/usr/bin/env python3
"""Exercise the actual page removal writer with an isolated PHP/SQLite bridge.

The fixture implements only PDO transport and the media service boundary.
The native suite separately exercises the complete schema and media service.
"""
from pathlib import Path
import json
import shutil
import sqlite3
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
fixture = r'''
class PageRemovalStatement extends PDOStatement {
    public function __construct(private array $answer) {}
    public function fetchColumn(int $column=0): mixed {return $this->answer['rows'][0][$column]??false;}
    public function rowCount(): int {return $this->answer['changed'];}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return $mode===PDO::FETCH_COLUMN?array_column($this->answer['rows'],$args[0]??0):$this->answer['rows'];}
}
class PageRemovalPDO extends PDO {
    private bool $active=false;
    public function __construct() {}
    public static function exchange(array $msg): array {
        echo json_encode($msg,JSON_THROW_ON_ERROR)."\n";flush();
        $r=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
        if (isset($r['error'])) throw new PDOException('Fixture SQL rejected.');
        return $r;
    }
    public function exec(string $statement): int|false {return self::exchange(['sql'=>$statement,'args'=>[]])['changed'];}
    public function beginTransaction(): bool {self::exchange(['tx'=>'BEGIN']);return $this->active=true;}
    public function commit(): bool {self::exchange(['tx'=>'COMMIT']);$this->active=false;return true;}
    public function rollBack(): bool {self::exchange(['tx'=>'ROLLBACK']);$this->active=false;return true;}
    public function inTransaction(): bool {return $this->active;}
}
function cms_query(PDO $db,string $sql,array $args=[]): PDOStatement {return new PageRemovalStatement(PageRemovalPDO::exchange(compact('sql','args')));}
function cms_transaction(PDO $db,callable $fn): mixed {
    $db->beginTransaction();try {$v=$fn($db);$db->commit();return $v;}
    catch(Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
}
require $argv[1].'/page-write.php';
$n=0;function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function rejected(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException $e){ck(true,'rejected');return;}throw new RuntimeException('Invalid removal accepted.');}
$db=new PageRemovalPDO();[$a,$b,$c,$d,$e]=array_map(static fn($v)=>str_repeat($v,32),str_split('abcde'));
$remove=static fn(string $uid,int $revision)=>cms_transaction($db,static fn(PDO $db)=>cms_page_remove_inside($db,$uid,$revision));
$count=static fn(string $table,string $uid)=>(int)cms_query($db,'SELECT count(*) FROM '.$table.' WHERE page_uid=?',[$uid])->fetchColumn();
$group=static fn()=>(int)cms_query($db,"SELECT revision FROM core_navigation_groups WHERE group_id='nav'")->fetchColumn();
rejected(fn()=>cms_page_remove_inside($db,$a,2));
rejected(fn()=>$remove('bad',1));rejected(fn()=>$remove($a,0));rejected(fn()=>$remove($a,1));
foreach([$b,$c,$d] as $uid) rejected(fn()=>$remove($uid,2));
ck($group()===1&&$count('core_navigation_links',$a)===1&&$count('fixture_media',$a)===1,'rejections leave dependent data untouched');
$remove($a,2);
ck((int)cms_query($db,'SELECT count(*) FROM core_pages WHERE uid=?',[$a])->fetchColumn()===0,'page removed');
foreach(['core_content_translations','core_navigation_links','fixture_media'] as $table) ck($count($table,$a)===0,'dependent row removed');
ck($group()===2,'navigation group advances once');
ck((int)cms_query($db,'SELECT count(*) FROM core_content_pages WHERE page_uid=?',[$b])->fetchColumn()===1,'bound material retained');
$GLOBALS['fail']=true;
try {$remove($e,2);throw new LogicException('Expected media failure.');}
catch(RuntimeException $error) {ck($error->getMessage()==='Fixture media failure.','failure propagated');}
ck($group()===2&&$count('fixture_media',$e)===1&&$count('core_navigation_links',$e)===1,'cleanup rolled back');
ck((int)cms_query($db,'SELECT count(*) FROM core_pages WHERE uid=?',[$e])->fetchColumn()===1,'page survives rollback');
$GLOBALS['fail']=false;$remove($e,2);
ck($group()===3&&$count('fixture_media',$e)===0,'retry works');
echo json_encode(['passed'=>$n],JSON_THROW_ON_ERROR)."\n";
'''
media = r'''<?php
function cms_media_owner_replace_inside(PDO $db,string $module,string $scope,string $record,array $references): void {
    if (!$db->inTransaction()||$module!=='@page'||$scope!==$record||$references!==[]) throw new LogicException('Invalid cleanup contract.');
    cms_query($db,'DELETE FROM fixture_media WHERE page_uid=?',[$record]);
    if (!empty($GLOBALS['fail'])) throw new RuntimeException('Fixture media failure.');
}
'''
with tempfile.TemporaryDirectory() as work:
    p = Path(work)
    for name in ('page-write.php','revision-records.php','placement-write.php'):
        shutil.copyfile(root/'system/core'/name, p/name)
    (p/'media-references.php').write_text(media)
    db = sqlite3.connect(':memory:', isolation_level=None)
    db.executescript('''
    PRAGMA foreign_keys=ON;
    CREATE TABLE core_pages (uid TEXT PRIMARY KEY, revision INTEGER NOT NULL);
    CREATE TABLE core_page_blocks (id INTEGER PRIMARY KEY, page_uid TEXT REFERENCES core_pages(uid) ON DELETE CASCADE);
    CREATE TABLE core_content_pages (page_uid TEXT PRIMARY KEY REFERENCES core_pages(uid) ON DELETE RESTRICT);
    CREATE TABLE core_site_sections (page_uid TEXT PRIMARY KEY REFERENCES core_pages(uid) ON DELETE RESTRICT);
    CREATE TABLE core_site_hosts (home_uid TEXT PRIMARY KEY REFERENCES core_pages(uid) ON DELETE RESTRICT);
    CREATE TABLE core_content_translations (page_uid TEXT REFERENCES core_pages(uid) ON DELETE CASCADE);
    CREATE TABLE core_navigation_groups (group_id TEXT PRIMARY KEY, revision INTEGER NOT NULL);
    CREATE TABLE core_navigation_links (page_uid TEXT REFERENCES core_pages(uid) ON DELETE CASCADE, group_id TEXT REFERENCES core_navigation_groups(group_id));
    CREATE TABLE fixture_media (page_uid TEXT PRIMARY KEY);
    INSERT INTO core_navigation_groups VALUES('nav',1);
    ''')
    a,b,c,d,e = (v*32 for v in 'abcde')
    db.executemany('INSERT INTO core_pages VALUES(?,2)', [(v,) for v in (a,b,c,d,e)])
    db.execute('INSERT INTO core_content_pages VALUES(?)',(b,))
    db.execute('INSERT INTO core_site_sections VALUES(?)',(c,))
    db.execute('INSERT INTO core_site_hosts VALUES(?)',(d,))
    for uid in (a,e):
        db.execute('INSERT INTO core_content_translations VALUES(?)',(uid,))
        db.execute("INSERT INTO core_navigation_links VALUES(?,'nav')",(uid,))
        db.execute('INSERT INTO fixture_media VALUES(?)',(uid,))
    proc = subprocess.Popen(['php','-d','error_reporting=-1','-r',fixture,str(p)],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True)
    result = None
    try:
        for line in proc.stdout:
            request=json.loads(line)
            if 'passed' in request:
                result=request['passed'];break
            try:
                cur=db.execute(request['tx']) if 'tx' in request else db.execute(request['sql'],request['args'])
                reply={'rows':cur.fetchall() if cur.description else [],'changed':max(0,cur.rowcount)}
            except sqlite3.Error as error:
                reply={'error':str(error)}
            proc.stdin.write(json.dumps(reply)+'\n');proc.stdin.flush()
        assert proc.wait(timeout=10)==0 and result is not None, 'fixture failed'
        assert db.execute('PRAGMA foreign_key_check').fetchall()==[]
    finally:
        if proc.poll() is None: proc.kill();proc.wait()
    print(f'PASS: {result} page removal, dependency, cleanup and rollback checks; PHP fixture API / SQLite {sqlite3.sqlite_version}.')
