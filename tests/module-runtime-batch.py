#!/usr/bin/env python3
"""Count the actual PHP readiness SQL against a disposable SQLite database.
The bridge is test-only; --native requires the production PDO SQLite version.
"""
from contextlib import contextmanager
import hashlib
import json
from pathlib import Path
import re
import shutil
import sqlite3
import subprocess
from native_runtime import require_native_sqlite
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[1]
NATIVE = sys.argv[1:] == ['--native']
assert sys.argv[1:] in ([], ['--native'])
if NATIVE:
    require_native_sqlite(ROOT)

PHP = r'''
$root=$argv[1];define('DR',$root);require $root.'/system/core/db.php';
class BatchStatement extends PDOStatement {
    private array $args=[],$rows=[];
    public function __construct(private string $sql) {}
    public function bindValue(string|int $param,mixed $value,int $type=PDO::PARAM_STR): bool {$this->args[$param]=$value;return true;}
    public function execute(?array $params=null): bool {
        ksort($this->args);$this->rows=BatchPDO::exchange(['sql'=>$this->sql,'args'=>$params??array_values($this->args)]);return true;
    }
    public function getIterator(): Iterator {return new ArrayIterator($this->rows);}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {return array_shift($this->rows)??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return $this->rows;}
    public function fetchColumn(int $column=0): mixed {$row=$this->fetch();return $row===false?false:array_values($row)[$column];}
}
class BatchPDO extends PDO {
    private bool $active=false;
    public function __construct() {}
    public static function exchange(array $message): array {
        echo json_encode($message,JSON_THROW_ON_ERROR)."\n";flush();
        $answer=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
        if (isset($answer['error'])) throw new PDOException('Fixture SQL rejected.');
        return $answer['rows'];
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false {return new BatchStatement($query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {$q=$this->prepare($query);$q->execute();return $q;}
    public function inTransaction(): bool {return $this->active;}
    public function beginTransaction(): bool {self::exchange(['transaction'=>'BEGIN']);return $this->active=true;}
    public function commit(): bool {self::exchange(['transaction'=>'COMMIT']);$this->active=false;return true;}
    public function rollBack(): bool {self::exchange(['transaction'=>'ROLLBACK']);$this->active=false;return true;}
}
class NativeBatchPDO extends PDO {
    public array $queries=[];
    public function prepare(string $query,array $options=[]): PDOStatement|false {$this->queries[]=$query;return parent::prepare($query,$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {$this->queries[]=$query;return parent::query($query,$fetchMode,...$args);}
}
$db=isset($argv[2])?new NativeBatchPDO('sqlite:'.$argv[2],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]):new BatchPDO();
if ($db instanceof NativeBatchPDO) $db->exec('PRAGMA query_only=ON');
$registry=[];foreach(cms_module_discovery()['packages'] as $id=>$p) $registry[$id]=['optional'=>true,'requires'=>$p['requires']];
while (($line=fgets(STDIN))!==false) {
    $req=json_decode($line,true,32,JSON_THROW_ON_ERROR);$ids=$req['ids'];$state=$req['state'];
    if ($db instanceof NativeBatchPDO) $db->queries=[];
    $run=static function() use($db,$ids,$state,$registry,$req) {
        if ($req['batch']) return cms_module_runtime_enabled_many($ids,$registry,$state,$db);
        $out=[];foreach($ids as $id) $out[$id]=cms_module_runtime_enabled($id,$registry,$state,$db);return $out;
    };
    $out=!empty($req['transaction'])?cms_transaction($db,static fn(PDO $db)=>$run()):$run();
    if ($db->inTransaction()) throw new LogicException('Read transaction leaked.');
    echo json_encode(['result'=>$out,'queries'=>$db instanceof NativeBatchPDO?$db->queries:[]],JSON_THROW_ON_ERROR)."\n";flush();
}
'''


def digest(value):
    return hashlib.sha256(value.encode()).hexdigest()


with tempfile.TemporaryDirectory(prefix='cms-module-query-') as tmp:
    root = Path(tmp)/'site'
    shutil.copytree(ROOT/'system', root/'system')
    (root/'modules').mkdir()
    ids = ['fixture-independent'] + [f'fixture-m{i:03}' for i in range(100)]
    path = Path(tmp)/'fixture.sqlite3'
    db = sqlite3.connect(path, isolation_level=None)
    db.row_factory = sqlite3.Row
    db.execute('PRAGMA foreign_keys=ON')
    schema = (ROOT/'system/core/schema.sql').read_text()
    for table in ('core_module_schema', 'core_module_migrations', 'core_module_objects'):
        db.executescript(re.search(r'CREATE TABLE '+table+r' \(.*?;', schema, re.S)[0])
    for name in ids:
        folder = root/'modules'/name
        folder.mkdir()
        prefix = 'mod_'+name.replace('-', '_')+'__'
        sql = f'CREATE TABLE {prefix}items(id INTEGER PRIMARY KEY);\n'
        (folder/'module.json').write_text(json.dumps(dict(id=name, api=1, schema_version=1, storage='sql', requires=[], group='other', purpose='library', title=name, description='Independent readiness fixture')))
        (folder/'schema.sql').write_text(sql)
        db.executescript(sql)
        obj = db.execute('SELECT sql FROM sqlite_schema WHERE name=?', (prefix+'items',)).fetchone()[0]
        db.execute('INSERT INTO core_module_schema VALUES(?,?,?,?,?)', (name,prefix,'sql',1,1))
        db.execute('INSERT INTO core_module_migrations VALUES(?,?,?,?)', (name,1,digest(sql),1))
        db.execute('INSERT INTO core_module_objects VALUES(?,?,?,?)', (prefix+'items',name,'table',digest(obj)))
    state = dict.fromkeys(ids, True)
    n = 0

    @contextmanager
    def process():
        cmd = ['php', '-d', 'error_reporting=-1', '-r', PHP, str(root)]
        if NATIVE:
            cmd.append(str(path))
        with subprocess.Popen(cmd, stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True) as proc:
            def call(targets, active, batch, transaction=False):
                queries = []
                proc.stdin.write(json.dumps(dict(ids=targets,state=active,batch=batch,transaction=transaction))+'\n')
                proc.stdin.flush()
                for line in proc.stdout:
                    msg = json.loads(line)
                    if 'result' in msg:
                        return msg['result'], msg['queries'] if NATIVE else queries
                    assert not NATIVE, msg
                    if 'transaction' in msg:
                        sql = msg['transaction']
                        assert sql in ('BEGIN','COMMIT','ROLLBACK'), sql
                        db.execute(sql)
                        reply = dict(rows=[])
                    else:
                        sql = msg['sql']
                        assert sql.startswith('SELECT ') or sql=='PRAGMA schema_version', sql
                        queries.append(sql)
                        try:
                            reply = dict(rows=[dict(r) for r in db.execute(sql,msg['args'])])
                        except sqlite3.Error:
                            reply = dict(error=True)
                    proc.stdin.write(json.dumps(reply)+'\n')
                    proc.stdin.flush()
                raise AssertionError(proc.stderr.read())
            try:
                yield call
            finally:
                proc.stdin.close()
                assert proc.wait()==0, proc.stderr.read()
                assert not proc.stderr.read()

    def once(targets, active, batch, transaction=False):
        with process() as call:
            return call(targets,active,batch,transaction)

    def check(ok, label):
        global n
        assert ok, label
        n += 1

    for count in (1,20,100):
        targets = ids[1:count+1]
        old, old_sql = once(targets,state,False)
        new, new_sql = once(targets,state,True)
        check(old==new==dict.fromkeys(targets,True),'same effective module readiness')
        check(len(new_sql)==4 and len(old_sql)>=len(new_sql) and (count==1 or len(old_sql)>len(new_sql)),'one four-query schema projection')
        inside, inside_sql = once(targets,state,True,True)
        check(inside==new and len(inside_sql)==4,'existing transaction preserved')
        print(f'{count} independent providers: {len(old_sql)} -> {len(new_sql)} SQL reads')
    targets = ids[1:4]
    check(once([],state,True)[1]==[],'empty list reads nothing')
    check(once(targets,dict.fromkeys(ids,False),True)[1]==[],'disabled providers require no SQL')
    with process() as call:
        check(all(call(targets,state,True)[0].values()),'initial state')
        disabled = dict(state, **{ids[0]:False})
        check(all(call(targets,disabled,True)[0].values()),'unrelated disabled package has no effect')
        disabled = dict(state, **{targets[0]:False})
        check(call(targets,disabled,True)[0]=={targets[0]:False,targets[1]:True,targets[2]:True},'own activation revoked without affecting peers')
        name = targets[0]
        db.execute('UPDATE core_module_migrations SET sha256=? WHERE module_id=?', ('0'*64,name))
        result, _ = call(targets,state,True)
        check(result=={name:False,targets[1]:True,targets[2]:True},'corrupt receipt isolated on next call')
        db.execute('UPDATE core_module_migrations SET sha256=? WHERE module_id=?', (digest((root/'modules'/name/'schema.sql').read_text()),name))
        check(all(call(targets,state,True)[0].values()),'receipt repaired, no stale failure')
        prefix = 'mod_'+name.replace('-', '_')+'__'
        db.execute(f'CREATE TABLE {prefix}unclaimed(id INTEGER)')
        check(not call(targets,state,True)[0][name],'unregistered owned-prefix object denied')
        db.execute(f'DROP TABLE {prefix}unclaimed')
        db.execute('UPDATE core_module_schema SET version=2 WHERE module_id=?', (name,))
        check(not call(targets,state,True)[0][name],'schema mismatch denied')
        db.execute('UPDATE core_module_schema SET version=1 WHERE module_id=?', (name,))
        check(all(call(targets,state,True)[0].values()),'current metadata restored')
        db.execute('DELETE FROM core_module_schema WHERE module_id=?',(name,))
        check(call(targets,state,True)[0][name], 'uninitialized requested package keeps first-write behavior')
    # Metadata discovery for offline maintenance must not rely on an earlier
    # HTTP/dispatch snapshot. Exercise real manifests without executing PHP
    # from a newly attached module. All mutations stay in this fixture tree.
    scanner = r'''
    require $argv[1].'/system/core/module-catalog.php';
    $cached=cms_module_discovery();$id='fixture-new';$dir=cms_module_code_root().'/'.$id;
    function check($ok): void {if (!$ok) throw new LogicException('Current package scan mismatch.');}
    check(!isset($cached['packages'][$id]));
    mkdir($dir,0700);
    $manifest=['id'=>$id,'api'=>1,'schema_version'=>1,'storage'=>'none','requires'=>[],
        'title'=>'Fixture','description'=>'Fixture','group'=>'other','admin'=>true,'version'=>'1.0.0'];
    $path=$dir.'/module.json';file_put_contents($path,json_encode($manifest,JSON_THROW_ON_ERROR));
    file_put_contents($dir.'/admin.php','<?php throw new LogicException("Executable module was loaded during discovery");');
    $live=cms_module_scan_packages();check($live['packages'][$id]['version']==='1.0.0');
    check(cms_module_discovery()===$cached);
    $manifest['version']='1.1.0';file_put_contents($path,json_encode($manifest,JSON_THROW_ON_ERROR));
    check(cms_module_scan_packages()['packages'][$id]['version']==='1.1.0');
    file_put_contents($path,'{}');$bad=cms_module_scan_packages();
    check(!isset($bad['packages'][$id])&&isset($bad['errors'][$id]));
    unlink($path);unlink($dir.'/admin.php');rmdir($dir);
    $absent=cms_module_scan_packages();check(!isset($absent['packages'][$id],$absent['errors'][$id]));
    check(cms_module_discovery()===$cached);
    echo "PASS: 7 independent fresh package scan and request snapshot checks.\n";
    '''
    result=subprocess.run(['php','-d','error_reporting=-1','-r',scanner,str(root)],capture_output=True,text=True,check=True)
    assert result.stderr=='' and result.stdout.startswith('PASS:'),(result.stdout,result.stderr)
    print(result.stdout.strip())
    print(f'PASS: {n} batch readiness, query count, revocation and schema checks; '+('native PDO' if NATIVE else 'PHP bridge / Python SQLite '+sqlite3.sqlite_version))
    db.close()
