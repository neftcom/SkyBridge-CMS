#!/usr/bin/env python3
"""Compare module diagnostic and navigation projections with individual reads.
A disposable real SQLite DB and test-only PDO bridge allow the SQL budget to be
measured without the PHP SQLite extension. --native enforces the target driver.
"""
import hashlib
import json
from pathlib import Path
import re
import shutil
import sqlite3
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[1]
NATIVE = sys.argv[1:] == ['--native']
assert sys.argv[1:] in ([], ['--native'])
if NATIVE:
    subprocess.run(['php', '-r', 'require $argv[1]; if(!cms_sqlite_supported(cms_sqlite_version())) exit(1);', str(ROOT/'system/core/db.php')], check=True)

PHP = r'''
$root=$argv[1];define('DR',$root);$_GET=['lang'=>'en'];$_COOKIE=[];
require $root.'/system/core/db.php';
class HealthStatement extends PDOStatement {
    private array $args=[],$rows=[];
    public function __construct(private string $sql) {}
    public function bindValue(string|int $param,mixed $value,int $type=PDO::PARAM_STR): bool {$this->args[$param]=$value;return true;}
    public function execute(?array $params=null): bool {
        ksort($this->args);$this->rows=HealthPDO::exchange(['sql'=>$this->sql,'args'=>$params??array_values($this->args)]);return true;
    }
    public function getIterator(): Iterator {return new ArrayIterator($this->rows);}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {return array_shift($this->rows)??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return $this->rows;}
    public function fetchColumn(int $column=0): mixed {$row=$this->fetch();return $row===false?false:array_values($row)[$column];}
}
class HealthPDO extends PDO {
    private bool $active=false;
    public function __construct() {}
    public static function exchange(array $message): array {
        echo json_encode($message,JSON_THROW_ON_ERROR)."\n";flush();
        $answer=json_decode(fgets(STDIN),true,32,JSON_THROW_ON_ERROR);
        if (isset($answer['error'])) throw new PDOException('Fixture SQL rejected.');
        return $answer['rows'];
    }
    public function prepare(string $query,array $options=[]): PDOStatement|false {return new HealthStatement($query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {$q=$this->prepare($query);$q->execute();return $q;}
    public function inTransaction(): bool {return $this->active;}
    public function beginTransaction(): bool {self::exchange(['transaction'=>'BEGIN']);return $this->active=true;}
    public function commit(): bool {self::exchange(['transaction'=>'COMMIT']);$this->active=false;return true;}
    public function rollBack(): bool {self::exchange(['transaction'=>'ROLLBACK']);$this->active=false;return true;}
}
class HealthNativePDO extends PDO {
    public array $queries=[];
    public function prepare(string $query,array $options=[]): PDOStatement|false {$this->queries[]=$query;return parent::prepare($query,$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false {$this->queries[]=$query;return parent::query($query,$fetchMode,...$args);}
}
$db=isset($argv[2])?new HealthNativePDO('sqlite:'.$argv[2],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]):new HealthPDO();
$GLOBALS['healthFixtureDb']=$db;
require $root.'/system/classes/Module.dat';require $root.'/system/module-health.php';
$registry=Module::registry();
function individual_health(array $registry,PDO $db): array {
    $rows=[];
    foreach($registry as $id=>$def) {
        $row=sps_module_health_one($id,$def,[Module::class,'exists'],[Module::class,'requested'],[Module::class,'missingHandlers'],
            static fn($relative)=>is_file(DR.'/'.$relative)&&realpath(DR.'/'.$relative)===DR.'/'.$relative&&is_readable(DR.'/'.$relative),'extension_loaded');
        try {$row['schema']=cms_module_schema_status($id,$db);}
        catch(Throwable) {$row['schema']=cms_module_schema_error();}
        if ($row['requested']===true&&in_array($row['schema']['status'],['error','update'],true)) $row['state']='schema-error';
        $rows[$id]=$row;
    }
    return ['modules'=>sps_module_dependency_health($registry,$rows),'registry_errors'=>sps_module_registry_errors($registry)];
}
while (($line=fgets(STDIN))!==false) {
    $req=json_decode($line,true,32,JSON_THROW_ON_ERROR);$ids=$req['ids'];$subset=array_intersect_key($registry,array_fill_keys($ids,true));
    if ($db instanceof HealthNativePDO) $db->queries=[];
    $run=static function() use($db,$ids,$subset,$req) {
        return match($req['mode']) {
            'individual'=>individual_health($subset,$db),
            'batch'=>sps_module_health_projection($subset,$db),
            'single-schema'=>array_combine($ids,array_map(static fn($id)=>cms_module_schema_status($id,$db),$ids)),
            'schema'=>cms_module_schema_status_many($ids,$db),
            'requested'=>Module::requestedMany($ids),
            'nav'=>Module::adminPages($ids),
            'nav-single'=>array_combine($ids,array_map([Module::class,'isAdminPage'],$ids)),
            'runtime'=>cms_module_runtime_enabled_many($ids,$GLOBALS['registry'],array_fill_keys($ids,true),$db)
        };
    };
    $out=!empty($req['transaction'])?cms_transaction($db,static fn(PDO $db)=>$run()):$run();
    if ($db->inTransaction()) throw new LogicException('Read transaction leaked.');
    echo json_encode(['result'=>$out,'queries'=>$db instanceof HealthNativePDO?$db->queries:[]],JSON_THROW_ON_ERROR)."\n";flush();
}
'''


def digest(value):
    return hashlib.sha256(value.encode()).hexdigest()


with tempfile.TemporaryDirectory(prefix='cms-module-health-') as tmp:
    root = Path(tmp)/'site'
    shutil.copytree(ROOT/'system', root/'system')
    shutil.copytree(ROOT/'templates', root/'templates')
    (root/'modules').mkdir()
    (root/'data/config').mkdir(parents=True)
    path = root/'data/private/core/site.sqlite3'
    path.parent.mkdir(parents=True)
    db = sqlite3.connect(path, isolation_level=None)
    db.row_factory = sqlite3.Row
    db.execute('PRAGMA foreign_keys=ON')
    schema = (ROOT/'system/core/schema.sql').read_text()
    for table in ('core_module_schema','core_module_migrations','core_module_objects'):
        db.executescript(re.search(r'CREATE TABLE '+table+r' \(.*?;',schema,re.S)[0])
    db.executescript((ROOT/'system/core/module-store.sql').read_text())
    ids = [f'fixture-m{i:03}' for i in range(100)]
    for name in ids:
        folder = root/'modules'/name
        folder.mkdir()
        prefix = 'mod_'+name.replace('-', '_')+'__'
        sql = f'CREATE TABLE {prefix}items(id INTEGER PRIMARY KEY);\n'
        (folder/'module.json').write_text(json.dumps(dict(id=name,api=1,schema_version=1,storage='sql',requires=[],title=name,description='Fixture',group='services',admin=True)))
        (folder/'admin.php').write_text('<?php /* fixture */')
        (folder/'schema.sql').write_text(sql)
        db.executescript(sql)
        obj = db.execute('SELECT sql FROM sqlite_schema WHERE name=?',(prefix+'items',)).fetchone()[0]
        db.execute('INSERT INTO core_module_schema VALUES(?,?,?,?,?)',(name,prefix,'sql',1,1))
        db.execute('INSERT INTO core_module_migrations VALUES(?,?,?,?)',(name,1,digest(sql),1))
        db.execute('INSERT INTO core_module_objects VALUES(?,?,?,?)',(prefix+'items',name,'table',digest(obj)))
    state = dict.fromkeys(ids,True)
    db.execute('INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES(?,?,?,?,?)',('core','module-state.dat','json',json.dumps(state),1))
    path.chmod(0o600)
    # Only replace connection acquisition, not registry, store, SQL or validators.
    source=root/'system/core/db.php'
    code=source.read_text();start=code.index('function cms_db(): PDO {');end=code.index('function cms_query(',start)
    source.write_text(code[:start]+"function cms_db(): PDO {return $GLOBALS['healthFixtureDb'];}\n"+code[end:])
    cmd=['php','-d','error_reporting=-1','-r',PHP,str(root)]
    if NATIVE: cmd.append(str(path))
    checks=0
    with subprocess.Popen(cmd,stdin=subprocess.PIPE,stdout=subprocess.PIPE,stderr=subprocess.PIPE,text=True) as proc:
        def call(targets,mode,transaction=True):
            queries=[]
            proc.stdin.write(json.dumps(dict(ids=targets,mode=mode,transaction=transaction))+'\n');proc.stdin.flush()
            for line in proc.stdout:
                msg=json.loads(line)
                if 'result' in msg: return msg['result'], msg['queries'] if NATIVE else queries
                assert not NATIVE,msg
                if 'transaction' in msg:
                    sql=msg['transaction'];assert sql in ('BEGIN','COMMIT','ROLLBACK');db.execute(sql);reply=dict(rows=[])
                else:
                    sql=msg['sql'];assert sql.startswith('SELECT ') or sql=='PRAGMA schema_version',sql
                    queries.append(sql)
                    try: reply=dict(rows=[dict(r) for r in db.execute(sql,msg['args'])])
                    except sqlite3.Error: reply=dict(error=True)
                proc.stdin.write(json.dumps(reply)+'\n');proc.stdin.flush()
            raise AssertionError(proc.stderr.read())
        def check(ok,label):
            global checks
            assert ok,label
            checks+=1
        try:
            for count in (1,20,100):
                targets=ids[:count]
                old,oq=call(targets,'individual');new,nq=call(targets,'batch')
                check(old==new and len(new['modules'])==count,'identical full health projection')
                check(len(oq)==5*count and len(nq)==5,(count,len(oq),len(nq),oq,nq))
                print(f'{count} modules: {len(oq)} -> {len(nq)} health SELECTs')
            targets=ids[:3]
            check(call([], 'schema',False)==([],[]),'empty schema projection')
            check(call(targets,'schema',False)[0]==call(targets,'single-schema')[0],'standalone transaction and individual schema agree')
            old,oq=call(targets,'nav-single');new,nq=call(targets,'nav')
            check(old==new==dict.fromkeys(targets,True),'same admin-hook availability')
            check(len(nq)==5 and len(oq)>len(nq),(oq,nq))
            print(f'3 admin hooks: {len(oq)} -> {len(nq)} SELECTs')
            state[targets[0]]=False
            db.execute("UPDATE core_records SET payload=? WHERE record_key='module-state.dat'",(json.dumps(state),))
            check(call(targets,'requested')[0]=={targets[0]:False,targets[1]:True,targets[2]:True},'fresh activation state')
            check(call(targets,'nav')[0][targets[0]] is False,'revoked admin hook disappears')
            db.execute("UPDATE core_records SET payload='invalid' WHERE record_key='module-state.dat'")
            check(call(targets,'requested')[0]==dict.fromkeys(targets,None),'corrupt optional state stays unknown')
            check(call(targets,'nav')[0]==dict.fromkeys(targets,False),'corrupt state fails closed')
            state[targets[0]]=True
            db.execute("UPDATE core_records SET payload=? WHERE record_key='module-state.dat'",(json.dumps(state),))
            db.execute('UPDATE core_module_migrations SET sha256=? WHERE module_id=?',('0'*64,targets[0]))
            status=call(targets,'schema')[0]
            check(status[targets[0]]['status']=='error' and status[targets[1]]['status']=='ready','corrupt receipt isolated')
            check(call(targets,'nav')[0][targets[0]] is False,'corrupt receipt cannot advertise admin hook')
            db.execute('UPDATE core_module_migrations SET sha256=? WHERE module_id=?',(digest((root/'modules'/targets[0]/'schema.sql').read_text()),targets[0]))
            check(call(targets,'schema')[0][targets[0]]['status']=='ready','restored receipt observed')
            prefix='mod_'+targets[0].replace('-','_')+'__'
            db.execute(f'CREATE TABLE {prefix}unclaimed(id INTEGER)')
            check(call(targets,'schema')[0][targets[0]]['status']=='error','unclaimed object rejected')
            db.execute(f'DROP TABLE {prefix}unclaimed')
            db.execute('DELETE FROM core_module_schema WHERE module_id=?',(targets[0],))
            check(call(targets,'schema')[0][targets[0]]['status']=='not-created','uninitialized schema status retained')
            check(call(targets,'schema')[0][targets[1]]['status']=='ready','peer unaffected')
        finally:
            proc.stdin.close();err=proc.stderr.read();assert proc.wait()==0,err;assert not err,err
    print(f'PASS: {checks} module health, navigation, schema and SQL budget checks; '+('native PDO' if NATIVE else 'PHP bridge / Python SQLite '+sqlite3.sqlite_version))
    db.close()
