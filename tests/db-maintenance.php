<?php
if (PHP_SAPI!=='cli') exit;
$root=sys_get_temp_dir().'/cms-db-maint-'.bin2hex(random_bytes(6));
define('DR',$root);mkdir(DR.'/data/private/core',0700,true);
register_shutdown_function(static function() use($root) {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir($root);
});
require dirname(__DIR__).'/system/core/db-maintenance.php';
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();}catch(RuntimeException|InvalidArgumentException|LogicException $e){ck(true,'rejected');return;}throw new LogicException('Expected rejection');}
class MaintenanceRows extends PDOStatement {
    public function __construct(private array $rows) {}
    public function fetchColumn(int $column=0): mixed {return array_shift($this->rows)??false;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {return array_shift($this->rows)??false;}
    public function closeCursor(): bool {$this->rows=[];return true;}
}
class MaintenanceConnection extends PDO {
    public bool $transaction=false;public array $queries=[];
    public function __construct(public array $answers) {}
    public function beginTransaction(): bool {$this->transaction=true;return true;}
    public function rollBack(): bool {$this->transaction=false;return true;}
    public function inTransaction(): bool {return $this->transaction;}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false {
        $this->queries[]=$query;
        if (!array_key_exists($query,$this->answers)) throw new LogicException('Unexpected SQL: '.$query);
        return new MaintenanceRows($this->answers[$query]);
    }
}
$answers=['PRAGMA user_version'=>[0],'PRAGMA quick_check'=>['ok'],'PRAGMA integrity_check'=>['ok'],
    'PRAGMA foreign_key_check'=>[],'PRAGMA page_size'=>[4096],'PRAGMA page_count'=>[10],
    'PRAGMA freelist_count'=>[2],'PRAGMA journal_mode'=>['delete']];
$db=new MaintenanceConnection($answers);$r=cms_db_maintenance_report($db);
ck($r===['integrity'=>true,'foreign_keys'=>true,'full'=>false,'schema'=>null,'version'=>0,'bytes'=>40960,'reusable_bytes'=>8192,'journal'=>'delete'],'quick report and page metrics');
ck(!$db->inTransaction()&&!in_array('PRAGMA integrity_check',$db->queries,true),'quick path and transaction cleanup');
$db=new MaintenanceConnection(array_replace($answers,['PRAGMA foreign_key_check'=>[['table'=>'secret']]]));
$r=cms_db_maintenance_report($db,true);
ck($r['integrity']&&!$r['foreign_keys']&&$r['full']&&$r['schema']===null,'full check detects FK errors');
ck(!str_contains(json_encode($r),'secret')&&in_array('PRAGMA integrity_check',$db->queries,true),'no private error rows');
reject(fn()=>cms_db_integrity($db,true));
$db=new MaintenanceConnection(array_replace($answers,['PRAGMA quick_check'=>['ok','unexpected']]));
ck(!cms_db_checks($db)['integrity'],'only exactly one ok is success');
$db=new MaintenanceConnection(array_replace($answers,['PRAGMA quick_check'=>['broken page']]));
ck(!cms_db_checks($db)['integrity'],'reported corruption rejected');
$db=new MaintenanceConnection(array_replace($answers,['PRAGMA freelist_count'=>[11]]));
reject(fn()=>cms_db_maintenance_report($db));ck(!$db->inTransaction(),'bad metrics leave idle connection');
$db->beginTransaction();reject(fn()=>cms_db_maintenance_report($db));ck($db->inTransaction(),'do not take over caller transaction');$db->rollBack();
foreach([false,[],[INF],[-1],['bad'],[1.1]] as $load) ck(!cms_db_maintenance_load_ok(1,$load),'load unavailable or too high');
ck(cms_db_maintenance_load_ok(1,[0.5])&&cms_db_maintenance_load_ok(1,[1]),'load ceiling inclusive');
ck(!cms_db_maintenance_load_ok(0,[0])&&!cms_db_maintenance_load_ok(INF,[0]),'invalid load ceiling');
$e=new PDOException('private');foreach([11,267,26] as $code) {$e->errorInfo=['HY000',$code,'private'];ck(cms_db_maintenance_corrupt($e),'SQLite corruption');}
foreach([5,6,10] as $code) {$e->errorInfo=['HY000',$code,'private'];ck(!cms_db_maintenance_corrupt($e),'not proof of corruption');}
reject(fn()=>cms_db_maintenance_read(true));ck(!cms_db_exists(),'read does not initialize database');
echo "PASS: $n maintenance control, metrics and failure-isolation checks (PDO fixtures).\n";
if (!in_array('sqlite',PDO::getAvailableDrivers(),true)) {echo "NOT_RUN: real PDO_SQLITE checks unavailable.\n";exit;}
$db=new PDO('sqlite:'.cms_db_path());chmod(cms_db_path(),0600);
$db->exec('CREATE TABLE parent(id INTEGER PRIMARY KEY); CREATE TABLE child(pid INTEGER REFERENCES parent(id)); INSERT INTO child VALUES(42)');$db=null;
$hash=hash_file('sha256',cms_db_path());$r=cms_db_maintenance_read(true);
ck($r['integrity']&&!$r['foreign_keys']&&$r['schema']===null,'real foreign key check');
ck(hash_file('sha256',cms_db_path())===$hash,'read-only database unchanged');
$db=cms_db_open_readonly();reject(fn()=>$db->exec('CREATE TABLE forbidden(id)'));$db=null;
$db=new PDO('sqlite:'.cms_db_path());$db->exec('INSERT INTO parent VALUES(42)');$db=null;
ck(cms_db_maintenance_read()['foreign_keys'],'fixed relation recognized');
echo "PASS: real PDO_SQLITE read-only, integrity and foreign-key checks.\n";
