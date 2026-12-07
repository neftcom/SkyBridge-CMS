#!/usr/bin/env python3
"""Exercise the actual core event service with a PHP/Python SQLite bridge.

Module readiness and the logical-record writer are fixture adapters. The
native scheduler and module gates exercise the full application separately.
"""
from pathlib import Path
import json
import shutil
import sqlite3
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
api = r'''<?php
class EventStatement extends PDOStatement {
    private array $rows=[];private int $changed=0;
    function __construct(private string $sql) {}
    function execute(?array $params=null): bool {
        $answer=EventPDO::exchange(['sql'=>$this->sql,'args'=>$params??[]]);
        $this->rows=$answer['rows'];$this->changed=$answer['changed'];return true;
    }
    function fetchColumn(int $column=0): mixed {$row=array_shift($this->rows);return $row===null?false:array_values($row)[$column];}
    function rowCount(): int {return $this->changed;}
}
class EventPDO extends PDO {
    private bool $active=false;
    function __construct() {}
    static function exchange(array $msg): array {
        echo json_encode($msg,JSON_THROW_ON_ERROR)."\n";flush();
        $r=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
        if (isset($r['error'])) throw new PDOException('Fixture SQL rejected.');
        return $r;
    }
    function prepare(string $query,array $options=[]): PDOStatement|false {return new EventStatement($query);}
    function exec(string $statement): int|false {return self::exchange(['sql'=>$statement,'args'=>[]])['changed'];}
    function beginTransaction(): bool {self::exchange(['tx'=>'BEGIN']);return $this->active=true;}
    function commit(): bool {self::exchange(['tx'=>'COMMIT']);$this->active=false;return true;}
    function rollBack(): bool {self::exchange(['tx'=>'ROLLBACK']);$this->active=false;return true;}
    function inTransaction(): bool {return $this->active;}
}
function cms_query(PDO $db,string $sql,array $args=[]): PDOStatement {$q=$db->prepare($sql);$q->execute($args);return $q;}
function cms_transaction(PDO $db,callable $fn): mixed {
    $db->beginTransaction();try {$v=$fn($db);$db->commit();return $v;}
    catch(Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
}
function cms_module_id_valid($id): bool {return is_string($id)&&preg_match('/^[a-z][a-z0-9-]*$/D',$id)===1;}
function cms_module_package(string $id): array {
    if (!in_array($id,['alpha','beta','other'],true)) throw new InvalidArgumentException('Unknown module.');
    return $id==='other'?['uses'=>[]]:['uses'=>['events'],'event_subscriptions'=>['public.catalog.changed'=>1]];
}
function cms_module_raw_registry(): array {return [];}
function cms_module_runtime_enabled(string $id,array $registry,array $state,?PDO $db): bool {return ($state[$id]??false)===true&&!empty($GLOBALS['ready']);}
function cms_store_defaults(): array {return ['@core/module-state.dat'=>'{"alpha":true,"beta":true,"other":true}'];}
function cms_store_address(string $path): ?array {return ['space'=>'private','key'=>substr($path,strlen(DR.'/data/private/'))];}
function cms_store_write_inside(PDO $db,array $a,string $bytes): void {
    cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES(?,?,'json',?,?) ON CONFLICT(space,record_key) DO UPDATE SET payload=excluded.payload,revision=revision+1",[$a['space'],$a['key'],$bytes,time()]);
    if (!empty($GLOBALS['fail'])) throw new RuntimeException('Fixture write failure.');
}
'''
fixture = r'''
require $argv[1].'/api.php';require $argv[1].'/system/core/operation-events.php';define('DR',$argv[1]);
$db=new EventPDO();$GLOBALS['ready']=true;$n=0;$kind='public.catalog.changed';
function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException|LogicException $e){ck(true,'rejected');return;}throw new RuntimeException('Accepted invalid event operation.');}
$emit=static fn()=>cms_transaction($db,static fn(PDO $db)=>cms_core_public_catalog_changed($db));
$view=static fn(string $id='alpha')=>cms_module_event_inbox($db,$id)[$kind];
$ack=static fn(int $expected,int $through,string $id='alpha')=>cms_module_event_ack($db,$id,$kind,$expected,$through);
ck(cms_core_event_subscriptions(['events'],[$kind=>1])===[$kind=>1],'valid declaration');
foreach([[],[$kind=>2],[$kind=>'1'],['scheduler.completed'=>1],['unknown'=>null],[$kind],null] as $bad) reject(fn()=>cms_core_event_subscriptions(['events'],$bad));
reject(fn()=>cms_core_event_subscriptions([],[$kind=>1]));
reject(fn()=>cms_core_public_catalog_changed($db));
reject(fn()=>cms_module_event_inbox($db,'other'));
ck($view()===['generation'=>0,'acknowledged'=>0,'pending'=>0],'empty feed');
$emit();cms_transaction($db,static fn(PDO $db)=>cms_core_event_append($db,'content.archived',1,'c-'.str_repeat('a',32),9,time()));$emit();
ck($view()===['generation'=>2,'acknowledged'=>0,'pending'=>2],'private events do not change public sequence');
$db->beginTransaction();cms_core_public_catalog_changed($db);ck($view()['generation']===3,'own transaction sees event');$db->rollBack();
ck($view()['generation']===2,'event rollback');
$seen=$view();$emit();
ck($ack($seen['acknowledged'],$seen['generation'])===['generation'=>3,'acknowledged'=>2,'pending'=>1],'new event remains pending');
ck($ack(0,2)['acknowledged']===2,'idempotent acknowledgement');
ck($view('beta')['pending']===3,'independent subscriber');
reject(fn()=>$ack(0,1));reject(fn()=>$ack(2,4));reject(fn()=>$ack(2,2));
reject(fn()=>cms_module_event_ack($db,'alpha','content.archived',0,1));
$GLOBALS['fail']=true;try {$ack(2,3);throw new LogicException('Failure ignored.');}catch(RuntimeException $e){ck($e->getMessage()==='Fixture write failure.','failure propagated');}
ck($view()['acknowledged']===2,'cursor write rolled back');$GLOBALS['fail']=false;
ck($ack(2,3)['pending']===0,'retry works');
cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('core','module-state.dat','json',?,1)",['{"alpha":false,"beta":true}']);
reject(fn()=>$view());reject(fn()=>$ack(2,3));$emit();
ck($view('beta')['pending']===4,'disabled subscriber does not block others');
cms_query($db,"UPDATE core_records SET payload=? WHERE space='core' AND record_key='module-state.dat'",['{"alpha":true,"beta":true}']);
ck($view()['pending']===1,'disabled subscriber catches up after re-enable');
$GLOBALS['ready']=false;reject(fn()=>$view());$GLOBALS['ready']=true;
ck($ack(3,4)['pending']===0,'catch up');
echo json_encode(['passed'=>$n],JSON_THROW_ON_ERROR)."\n";
'''
with tempfile.TemporaryDirectory() as work:
    p = Path(work)
    for name in ('system/core/operation-events.php','system/database/adapter.php','system/database/sqlite.php'):
        dest=p/name
        dest.parent.mkdir(parents=True,exist_ok=True)
        shutil.copyfile(root/name,dest)
    (p/'api.php').write_text(api)
    for name in ('module-lifecycle.php','module-store.php'):
        (p/'system/core'/name).write_text('<?php\n')
    db = sqlite3.connect(':memory:', isolation_level=None)
    db.row_factory = sqlite3.Row
    db.executescript('PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF;CREATE TABLE core_accounts(id INTEGER PRIMARY KEY);INSERT INTO core_accounts VALUES(1);')
    db.executescript((root/'system/core/module-store.sql').read_text())
    db.executescript((root/'system/core/schema.sql').read_text().split('-- Durable scheduler and committed operation events.\n',1)[1])
    proc=subprocess.Popen(['php','-d','error_reporting=-1','-r',fixture,str(p)],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True)
    result=None
    try:
        for line in proc.stdout:
            request=json.loads(line)
            if 'passed' in request:
                result=request['passed'];break
            try:
                cur=db.execute(request['tx']) if 'tx' in request else db.execute(request['sql'],request['args'])
                rows=[dict(row) for row in cur.fetchall()] if cur.description else []
                reply={'rows':rows,'changed':max(0,cur.rowcount)}
            except sqlite3.Error as error:
                reply={'error':str(error)}
            proc.stdin.write(json.dumps(reply)+'\n');proc.stdin.flush()
        assert proc.wait(timeout=10)==0 and result is not None, 'fixture failed'
        assert db.execute('PRAGMA foreign_key_check').fetchall()==[]
    finally:
        if proc.poll() is None: proc.kill();proc.wait()
    print(f'PASS: {result} event subscription, isolation, acknowledgement and rollback checks; PHP fixture API / SQLite {sqlite3.sqlite_version}.')
