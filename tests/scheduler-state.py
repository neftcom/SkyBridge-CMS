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
# Use the production DDL from the direct 0.2a installation.
sql = (root / 'system/core/schema.sql').read_text().split('-- Durable scheduler and committed operation events.\n', 1)[1]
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
    function fetchColumn(int $column=0): mixed {$row=$this->fetch();return $row===false?false:array_values($row)[$column];}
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
class CmsCoreApiContext {static function background(PDO $db): self {return new self();}}
function cms_core_api_definitions(): array {return ['content.archive'=>['transport'=>'background_db','effect'=>'write','access'=>'account','authorize'=>'cms_scheduler_archive_authorize','handler'=>'cms_scheduler_archive'],'content.publish'=>['transport'=>'background_db','effect'=>'write','access'=>'account','authorize'=>'cms_scheduler_publish_authorize','handler'=>'cms_scheduler_publish'],'events.observe'=>['transport'=>'background_db','effect'=>'write','access'=>'account','authorize'=>'cms_scheduler_observe_authorize','handler'=>'cms_scheduler_observe','repeatable'=>true,'retain_result'=>true]];}
function cms_core_api_input(string $operation,array $input): array {
    if ($operation==='events.observe'&&count($input)===1&&is_string($input['kind']??null)) return $input;
    if (!in_array($operation,['content.archive','content.publish'],true)||count($input)!==3||!is_string($input['entry_id']??null)||!is_string($input['type_key']??null)||!is_int($input['revision']??null)||$input['revision']<1)
        throw new InvalidArgumentException('Invalid fixture operation.');return $input;
}
function cms_core_api_dispatch(array $def,array $inputs,CmsCoreApiContext $context,?PDO $db,?int $actor): array {return [($def['handler'])($db,$actor,$inputs[0])];}
function cms_access_current(PDO $db,int $actor): bool {return cms_query($db,'SELECT 1 FROM core_accounts WHERE id=?',[$actor])->fetchColumn()!==false&&!empty($GLOBALS['active']);}
function cms_access_owner(PDO $db,int $actor): bool {return false;}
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
with tempfile.TemporaryDirectory() as work:
    p = Path(work)
    core=p/'system/core'
    core.mkdir(parents=True)
    for name in ('scheduler.php','operation-events.php','scheduler-system.php','scheduler-title-audit.php','scheduler-title-repair.php','scheduler-title-repair-worker.php','external-receipts.php','delivery-scheduler.php'):
        shutil.copyfile(root/'system/core'/name,core/name)
    (p/'system/database').mkdir()
    for name in ('adapter.php','sqlite.php'):
        shutil.copyfile(root/'system/database'/name,p/'system/database'/name)
    (core/'module-catalog.php').write_text('<?php\n')
    (core/'api.php').write_text(api)
    for name in ('login-policy.php','content-management.php','access.php'):
        (core/name).write_text('<?php\n')
    db = sqlite3.connect(':memory:', isolation_level=None)
    db.row_factory = sqlite3.Row
    db.executescript('''PRAGMA foreign_keys=ON;PRAGMA trusted_schema=OFF;
        CREATE TABLE core_accounts(id INTEGER PRIMARY KEY);INSERT INTO core_accounts VALUES(1),(2);
        CREATE TABLE fixture_grants(actor INTEGER,type_key TEXT);INSERT INTO fixture_grants VALUES(1,'forum');
        CREATE TABLE fixture_entries(entry_id TEXT PRIMARY KEY,type_key TEXT,state TEXT,revision INTEGER,discussion_closed INTEGER,author_id INTEGER,publish_at INTEGER NOT NULL DEFAULT 0);''')
    db.execute('INSERT INTO fixture_entries VALUES(?,?,?,?,?,?,?)',('c-'+'a'*32,'forum','published',1,1,1,0))
    db.executescript(sql)
    proc=subprocess.Popen(['php','-d','error_reporting=-1',str(root/'tests/scheduler-state-fixture.php'),str(p)],stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True)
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
        stderr=proc.stderr.read().splitlines()
        assert proc.wait(timeout=10)==0 and result is not None, stderr or 'fixture failed'
        assert stderr==['CMS: scheduled operation failed: '+kind for kind in (
            'RuntimeException','DomainException','DomainException','DomainException',
            'RuntimeException','DomainException','PDOException','DomainException')], stderr
        assert db.execute('PRAGMA foreign_key_check').fetchall()==[]
    finally:
        if proc.poll() is None: proc.kill();proc.wait()
    print(f'PASS: {result} scheduler transitions, rollback, access and receipt checks; PHP fixture API / SQLite {sqlite3.sqlite_version}.')
