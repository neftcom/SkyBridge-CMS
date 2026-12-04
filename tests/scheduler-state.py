#!/usr/bin/env python3
"""Exercise the actual scheduler service through a PHP/Python SQLite bridge.

The API registry and material domain are small fixtures here. Native CMS
integration is covered separately; this is not a target-PDO acceptance test.
"""
from pathlib import Path
import json
import re
import shutil
import sqlite3
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
# The production DDL is also the exact forward migration.
sql = (root / 'install/update/core/000043.sql').read_text()
assert (root / 'system/core/schema.sql').read_text().endswith(sql)
api = r'''<?php
class FixtureStatement extends PDOStatement {
    private array $rows=[];private int $changed=0;
    function __construct(private string $sql) {}
    function execute(?array $params=null): bool {
        $answer=FixturePDO::exchange(['sql'=>$this->sql,'args'=>$params??[]]);
        $this->rows=$answer['rows'];$this->changed=$answer['changed'];return true;
    }
    function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {return array_shift($this->rows)??false;}
    function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return $this->rows;}
    function rowCount(): int {return $this->changed;}
    function closeCursor(): bool {$this->rows=[];return true;}
}
class FixturePDO extends PDO {
    private bool $active=false;
    function __construct() {}
    static function exchange(array $msg): array {
        echo json_encode($msg,JSON_THROW_ON_ERROR)."\n";flush();
        $r=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
        if (isset($r['error'])) throw new PDOException('Fixture SQL rejected.');
        return $r;
    }
    function prepare(string $query,array $options=[]): PDOStatement|false {return new FixtureStatement($query);}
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
class CmsCoreApiContext {static function background(PDO $db): self {return new self();}}
function cms_core_api_definitions(): array {return ['content.archive'=>['transport'=>'background_db','effect'=>'write','access'=>'account','authorize'=>'cms_scheduler_archive_authorize','handler'=>'cms_scheduler_archive'],'content.publish'=>['transport'=>'background_db','effect'=>'write','access'=>'account','authorize'=>'cms_scheduler_publish_authorize','handler'=>'cms_scheduler_publish']];}
function cms_core_api_input(string $operation,array $input): array {
    if (!in_array($operation,['content.archive','content.publish'],true)||count($input)!==3||!is_string($input['entry_id']??null)||!is_string($input['type_key']??null)||!is_int($input['revision']??null)||$input['revision']<1)
        throw new InvalidArgumentException('Invalid fixture operation.');return $input;
}
function cms_core_api_dispatch(array $def,array $inputs,CmsCoreApiContext $context,?PDO $db,?int $actor): array {return [($def['handler'])($db,$actor,$inputs[0])];}
function cms_content_key($key): string {return $key;}
function cms_content_access_require(PDO $db,int $actor,string $type,string $permission): void {
    if (!cms_query($db,'SELECT 1 FROM fixture_grants WHERE actor=? AND type_key=?',[$actor,$type])->fetch()) throw new DomainException('Fixture denied.');
}
function cms_content_manage_entry(PDO $db,string $type,string $id): array {
    return cms_query($db,'SELECT * FROM fixture_entries WHERE entry_id=? AND type_key=?',[$id,$type])->fetch()?:throw new DomainException('Fixture missing.');
}
function cms_site_config(PDO $db): array {return ['publicAccounts'=>1];}
function cms_login_public_accounts(?object $config=null): bool {return true;}
function cms_content_moderate(PDO $db,string $kind,array $post): void {
    cms_query($db,"UPDATE fixture_entries SET state=?,revision=revision+1,discussion_closed=? WHERE entry_id=? AND revision=?",
        [$post['state']==='hidden'?'archived':$post['state'],isset($post['discussion_closed'])?1:0,$post['entry_id'],$post['revision']]);
    if (!empty($GLOBALS['fixture_failure'])) throw new RuntimeException('Fixture write failure.');
}
'''
fixture = r'''
require $argv[1].'/scheduler.php';$db=new FixturePDO();$n=0;
function ck(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();}catch(DomainException|InvalidArgumentException|LogicException $e){ck(true,'rejected');return;}throw new RuntimeException('Accepted invalid operation.');}
$now=time();$type='forum';$id='c-'.str_repeat('a',32);
$input=['type_key'=>$type,'entry_id'=>$id,'revision'=>1];
$enqueue=static fn(string $key,int $at,int $actor=1)=>cms_transaction($db,static fn(PDO $db)=>cms_scheduler_enqueue($db,$actor,$key,'content.archive',$input,$at,$now-100));
$claim=static fn(int $at,int $lease=60)=>cms_transaction($db,static fn(PDO $db)=>cms_scheduler_claim($db,$at,$lease));
$row=static fn(string $job)=>cms_query($db,'SELECT * FROM core_scheduled_operations WHERE job_id=?',[$job])->fetch();
$events=static fn(string $kind)=>count(cms_query($db,'SELECT * FROM core_operation_events WHERE kind=?',[$kind])->fetchAll());
$key=str_repeat('1',32);$first=$enqueue($key,$now-10);$job=$first['job_id'];
ck($first['state']==='queued'&&$events('scheduler.created')===1,'durable enqueue and event');
ck($enqueue($key,$now-10)===$first&&$events('scheduler.created')===1,'idempotent repeat');
reject(fn()=>$enqueue($key,$now-9));
reject(fn()=>$enqueue(str_repeat('2',32),$now-10,2));
reject(fn()=>cms_scheduler_enqueue($db,1,$key,'content.archive',$input,$now+60,$now));
reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_scheduler_enqueue($db,1,str_repeat('3',32),'raw.sql',[],$now+60,$now)));
ck($claim($now-11)===null,'not before due time');
$a=$claim($now-5,1);ck($a['job_id']===$job&&(int)$a['attempts']===1,'first lease');
$b=$claim($now,60);ck($b['job_id']===$job&&$a['lease_token']!==$b['lease_token']&&(int)$b['attempts']===2,'expired lease reclaimed');
ck(cms_scheduler_run_claim($db,$job,$a['lease_token'])==='stale','old worker denied');
$GLOBALS['fixture_failure']=true;
ck(cms_scheduler_run_claim($db,$job,$b['lease_token'])==='retry','failed transaction requeued');
ck(cms_content_manage_entry($db,$type,$id)['state']==='published'&&$events('content.archived')===0&&$events('scheduler.retry')===1,'rollback includes event and domain mutation');
ck($row($job)['state']==='queued'&&$claim($now)===null,'retry delayed');
$GLOBALS['fixture_failure']=false;
cms_query($db,'UPDATE core_scheduled_operations SET available_at=execute_at WHERE job_id=?',[$job]);
$c=$claim(time());ck(cms_scheduler_run_claim($db,$job,$c['lease_token'])==='completed','retry completes');
$entry=cms_content_manage_entry($db,$type,$id);ck($entry['state']==='archived'&&(int)$entry['revision']===2&&(int)$entry['discussion_closed']===1,'archive preserves closed discussion');
ck($events('content.archived')===1&&$events('scheduler.completed')===1&&$claim(time())===null,'one mutation and receipt');
ck(cms_scheduler_run_claim($db,$job,$c['lease_token'])==='stale','completed lease cannot repeat');
ck(cms_scheduler_list($db,2)===[]&&!isset(cms_scheduler_list($db,1)[0]['lease_token']),'job metadata isolated');
// A new target revision, then revoke permissions after scheduling.
cms_query($db,"UPDATE fixture_entries SET state='published',revision=1 WHERE entry_id=?",[$id]);
$denied=$enqueue(str_repeat('4',32),$now-10);$d=$claim(time());
cms_query($db,'DELETE FROM fixture_grants WHERE actor=1');
ck(cms_scheduler_run_claim($db,$d['job_id'],$d['lease_token'])==='denied','revoke before execution');
ck($row($d['job_id'])['state']==='denied'&&cms_content_manage_entry($db,$type,$id)['state']==='published','revoked task cannot write');
cms_query($db,"INSERT INTO fixture_grants VALUES(1,'forum')");
$cancel=$enqueue(str_repeat('5',32),$now-10);$e=$claim(time());
reject(fn()=>cms_transaction($db,static fn(PDO $db)=>cms_scheduler_cancel($db,2,$e['job_id'],(int)$e['revision'],time())));
$cancelled=cms_transaction($db,static fn(PDO $db)=>cms_scheduler_cancel($db,1,$e['job_id'],(int)$e['revision'],time()));
ck($cancelled['state']==='cancelled'&&cms_scheduler_run_claim($db,$e['job_id'],$e['lease_token'])==='stale','cancellation invalidates worker');
ck(cms_transaction($db,static fn(PDO $db)=>cms_scheduler_cancel($db,1,$e['job_id'],(int)$e['revision'],time()))===$cancelled&&$events('scheduler.cancelled')===1,'cancel retry idempotent');
$db->beginTransaction();$tmp=cms_scheduler_enqueue($db,1,str_repeat('6',32),'content.archive',$input,$now+10,$now);$db->rollBack();
ck(!$row($tmp['job_id'])&&$events('scheduler.created')===3,'enqueue rollback leaves no event or job');
$stale=$enqueue(str_repeat('7',32),$now-10);$f=$claim(time());cms_query($db,'UPDATE fixture_entries SET revision=revision+1 WHERE entry_id=?',[$id]);
ck(cms_scheduler_run_claim($db,$f['job_id'],$f['lease_token'])==='denied','changed target revision denied');
cms_query($db,'UPDATE fixture_entries SET revision=1 WHERE entry_id=?',[$id]);
$deleted=$enqueue(str_repeat('8',32),$now-10);$g=$claim(time());cms_query($db,'DELETE FROM core_accounts WHERE id=1');
ck(cms_scheduler_run_claim($db,$g['job_id'],$g['lease_token'])==='denied'&&$row($g['job_id'])['actor_id']===null,'deleted account cannot execute');
ck($events('scheduler.denied')===3,'terminal denials journaled');
// A new account, with its own unpublished material and moderation grant.
cms_query($db,"INSERT INTO core_accounts VALUES(3)");
cms_query($db,"INSERT INTO fixture_grants VALUES(3,'forum'),(2,'forum')");
cms_query($db,"UPDATE fixture_entries SET state='draft',revision=1,author_id=3,publish_at=? WHERE entry_id=?",[time()+300,$id]);
$publication=static fn(string $key,int $at,int $actor=3)=>cms_transaction($db,static fn(PDO $db)=>cms_scheduler_enqueue($db,$actor,$key,'content.publish',$input,$at,$now-100));
reject(fn()=>$publication(str_repeat('9',32),time()+600,2)); // foreign draft even with type grant
reject(fn()=>$publication(str_repeat('9',32),time()+60)); // existing embargo
$future=$publication(str_repeat('9',32),time()+600);
ck($future['state']==='queued'&&$claim(time())===null,'future publication is not executed early');
cms_transaction($db,static fn(PDO $db)=>cms_scheduler_cancel($db,3,$future['job_id'],$future['revision'],time()));
cms_query($db,"UPDATE fixture_entries SET publish_at=0 WHERE entry_id=?",[$id]);
$pub=$publication(str_repeat('a',32),$now-10);$p=$claim(time());
ck($p['job_id']===$pub['job_id'],'own draft can be scheduled with moderation rights');
$GLOBALS['fixture_failure']=true;
ck(cms_scheduler_run_claim($db,$p['job_id'],$p['lease_token'])==='retry','publication failure retries');
ck(cms_content_manage_entry($db,$type,$id)['state']==='draft'&&$events('content.published')===0,'publication and event roll back together');
$GLOBALS['fixture_failure']=false;
cms_query($db,'UPDATE core_scheduled_operations SET available_at=execute_at WHERE job_id=?',[$pub['job_id']]);
$p=$claim(time());ck(cms_scheduler_run_claim($db,$p['job_id'],$p['lease_token'])==='completed','publication retry completes');
$published=cms_content_manage_entry($db,$type,$id);
ck($published['state']==='published'&&(int)$published['revision']===2&&(int)$published['discussion_closed']===1,'publication preserves discussion state and increments revision');
ck($events('content.published')===1&&cms_scheduler_run_claim($db,$p['job_id'],$p['lease_token'])==='stale','one committed publication event');
reject(fn()=>$publication(str_repeat('b',32),$now+100)); // published material cannot be published twice
cms_query($db,"UPDATE fixture_entries SET state='pending',revision=1 WHERE entry_id=?",[$id]);
$deniedPub=$publication(str_repeat('c',32),$now-10);
$p=$claim(time());cms_query($db,'DELETE FROM fixture_grants WHERE actor=3');
ck(cms_scheduler_run_claim($db,$p['job_id'],$p['lease_token'])==='denied'&&cms_content_manage_entry($db,$type,$id)['state']==='pending','publication denied after grant revocation');
echo json_encode(['passed'=>$n],JSON_THROW_ON_ERROR)."\n";
'''
with tempfile.TemporaryDirectory() as work:
    p = Path(work)
    shutil.copyfile(root/'system/core/scheduler.php', p/'scheduler.php')
    shutil.copyfile(root/'system/core/operation-events.php', p/'operation-events.php')
    (p/'api.php').write_text(api)
    for name in ('login-policy.php','content-management.php'):
        (p/name).write_text('<?php\n')
    db = sqlite3.connect(':memory:', isolation_level=None)
    db.row_factory = sqlite3.Row
    db.executescript('''PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF;
        CREATE TABLE core_accounts(id INTEGER PRIMARY KEY);INSERT INTO core_accounts VALUES(1),(2);
        CREATE TABLE fixture_grants(actor INTEGER,type_key TEXT);INSERT INTO fixture_grants VALUES(1,'forum');
        CREATE TABLE fixture_entries(entry_id TEXT PRIMARY KEY,type_key TEXT,state TEXT,revision INTEGER,discussion_closed INTEGER,author_id INTEGER,publish_at INTEGER NOT NULL DEFAULT 0);''')
    db.execute('INSERT INTO fixture_entries VALUES(?,?,?,?,?,?,?)',('c-'+'a'*32,'forum','published',1,1,1,0))
    db.executescript(sql)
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
    print(f'PASS: {result} scheduler transitions, rollback, access and receipt checks; PHP fixture API / SQLite {sqlite3.sqlite_version}.')
