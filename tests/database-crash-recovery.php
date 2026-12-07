<?php
// SPDX-License-Identifier: MIT
// Native, disposable SQLite and local PostgreSQL fixtures. Kill exclusively a child
// created by this fixture; never open a site's database or kill its process.
if(PHP_SAPI!=='cli') exit(2);
require_once dirname(__DIR__).'/system/core/db.php';

const CRASH_ID='c-00000000000000000000000000000001';
function crash_check(bool $ok,string $label): void {
    if(!$ok) throw new LogicException('Crash fixture: '.$label);
}
function crash_path(string $file): void {
    $tmp=realpath(sys_get_temp_dir());
    $dir=dirname($file);
    if($tmp===false||dirname($dir)!==$tmp||!preg_match('/^cms-db-crash-[a-f0-9]{24}$/D',basename($dir))||
        basename($file)!=='site.sqlite3'||realpath($dir)!==$dir||realpath($file)!==$file||
        !is_file($file)||(fileperms($dir)&0077)!==0||(fileperms($file)&0077)!==0)
        throw new LogicException('Disposable private fixture path required.');
}
function crash_body(string $value): string {return str_repeat($value,196608);}
function crash_write(PDO $db,string $value): void {
    cms_database_reserve_writer($db,'material');
    crash_check(cms_query($db,'UPDATE core_content_entries SET title=?,revision=revision+1 WHERE entry_id=?',[$value,CRASH_ID])->rowCount()===1,'material update');
    crash_check(cms_query($db,'UPDATE core_content_documents SET body=? WHERE subject=?',[crash_body($value),CRASH_ID])->rowCount()===1,'document update');
}
function crash_read(PDO $db,string $value,int $rev): void {
    $row=cms_query($db,'SELECT e.title,e.revision,d.body FROM core_content_entries e JOIN core_content_documents d ON d.subject=e.entry_id WHERE e.entry_id=?',[CRASH_ID])->fetch();
    crash_check($row!==false&&$row['title']===$value&&(int)$row['revision']===$rev&&
        hash_equals(hash('sha256',crash_body($value)),hash('sha256',$row['body'])),'consistent material and body');
}
function crash_wait(): never {
    echo "READY\n";fflush(STDOUT);
    // Parent kills this exact process while the chosen state is held.
    fgets(STDIN);exit(3);
}
// Use exactly the disposable local database provisioned by native CI. The
// worker additionally proves the freshly created fixture marker before writing.
function crash_pg_connect(): PDO {
    $host=getenv('CMS_TEST_PG_SOCKET');$port=getenv('CMS_TEST_PG_PORT');$user=getenv('CMS_TEST_PG_USER');
    if(!is_string($host)||!str_starts_with($host,'/')||!is_dir($host)||!is_string($port)||
        !ctype_digit($port)||!is_string($user)||!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,62}$/D',$user))
        throw new LogicException('Disposable local PostgreSQL configuration required.');
    $db=cms_database_adapter('postgresql')->connect(['host'=>$host,'port'=>(int)$port,'database'=>'cms_adapter_fixture','user'=>$user]);
    $db->exec('SET synchronous_commit TO on');
    return $db;
}
function crash_pg_marker(PDO $db,string $marker): void {
    if(!preg_match('/^[a-f0-9]{32}$/D',$marker)||
        cms_query($db,"SELECT title FROM core_content_types WHERE type_key='fixture-crash'")->fetchColumn()!==$marker)
        throw new LogicException('PostgreSQL interruption fixture marker mismatch.');
}
if(($argv[1]??'')==='--pg-worker') {
    if(count($argv)!==4||!in_array($argv[3],['rollback','commit'],true)) exit(2);
    $db=crash_pg_connect();$db->exec('SET search_path TO cms_site,pg_catalog,pg_temp');crash_pg_marker($db,$argv[2]);
    if($argv[3]==='rollback') {
        cms_transaction($db,static function(PDO $db): void {crash_write($db,'B');crash_wait();});
    } else {
        cms_transaction($db,static fn(PDO $db)=>crash_write($db,'C'));
        crash_wait();
    }
    exit(4);
}
if(($argv[1]??'')==='--worker') {
    if(count($argv)!==4||!in_array($argv[3],['rollback','commit'],true)) exit(2);
    crash_path($argv[2]);$db=cms_db_connect($argv[2]);cms_db_require_version($db);
    $db->exec('PRAGMA synchronous=FULL; PRAGMA cache_size=-64');
    if($argv[3]==='rollback') {
        cms_transaction($db,static function(PDO $db): void {crash_write($db,'B');crash_wait();});
    } else {
        cms_transaction($db,static fn(PDO $db)=>crash_write($db,'C'));
        crash_wait();
    }
    exit(4);
}
if(!function_exists('proc_open')||!function_exists('proc_terminate'))
    throw new LogicException('Native child process support required.');

function crash_kill_child(array $command,?callable $during=null): void {
    $pipes=[];$proc=proc_open($command,
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
    if(!is_resource($proc)) throw new RuntimeException('Cannot start crash fixture child.');
    try {
        $read=[$pipes[1]];$write=$except=null;
        if(stream_select($read,$write,$except,15)!==1||fgets($pipes[1])!=="READY\n")
            throw new RuntimeException('Crash fixture child did not reach transaction barrier.');
        if($during!==null) $during();
        crash_check(proc_terminate($proc,9),'terminate exact child');
        $deadline=hrtime(true)+5000000000;
        do {
            $status=proc_get_status($proc);
            if(!$status['running']) break;
            usleep(10000);
        } while(hrtime(true)<$deadline);
        crash_check(!$status['running']&&$status['signaled']&&(int)$status['termsig']===9,'child killed at barrier');
    } finally {
        if(proc_get_status($proc)['running']) proc_terminate($proc,9);
        foreach($pipes as $pipe) fclose($pipe);
        proc_close($proc);
    }
}
function crash_kill_writer(string $file,string $phase,string $journal): void {
    $during=$phase==='rollback'?static function()use($file,$journal): void {
        $other=cms_database_adapter('sqlite')->connect(['path'=>$file,'busy_timeout'=>100]);
        if($journal==='wal') crash_read($other,'A',1);
        $denied=false;
        try {cms_transaction($other,static fn(PDO $db)=>crash_write($db,'X'));}
        catch(PDOException $error) {
            $denied=in_array(cms_database_failure_class($error,$other),['busy','locked'],true);
        }
        crash_check($denied&&!$other->inTransaction(),'competing writer refused and rolled back');
    }:null;
    crash_kill_child([PHP_BINARY,__FILE__,'--worker',$file,$phase],$during);
}
function crash_pg_run(): void {
    require_once dirname(__DIR__).'/system/database/postgresql/plan.php';
    $db=crash_pg_connect();$plan=CmsPostgresqlSchemaPlan::create([]);
    $reference=$plan->reference($db);$created=false;$marker=bin2hex(random_bytes(16));
    try {
        cms_transaction($db,static fn(PDO $db)=>$plan->applyFixtureInside($db));$created=true;
        $db->exec('SET search_path TO cms_site,pg_catalog,pg_temp');
        cms_transaction($db,static function(PDO $db)use($marker): void {
            cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('fixture-crash',?)",[$marker]);
            cms_query($db,"INSERT INTO core_content_entries(entry_id,type_key,title,locale,state,publish_at,created_at,updated_at) VALUES(?,'fixture-crash','A','en','draft',0,1,1)",[CRASH_ID]);
            cms_query($db,'INSERT INTO core_content_documents(subject,body) VALUES(?,?)',[CRASH_ID,crash_body('A')]);
        });
        crash_pg_marker($db,$marker);crash_read($db,'A',1);
        $generation=static fn(PDO $db): int=>(int)cms_query($db,"SELECT generation FROM cms_site.core_write_scopes WHERE scope_key='legacy'")->fetchColumn();
        $before=$generation($db);
        crash_kill_child([PHP_BINARY,__FILE__,'--pg-worker',$marker,'rollback'],static function()use($marker): void {
            $other=crash_pg_connect();$other->exec("SET search_path TO cms_site,pg_catalog,pg_temp; SET lock_timeout TO '150ms'");
            crash_pg_marker($other,$marker);crash_read($other,'A',1);
            $denied=false;
            try {cms_transaction($other,static fn(PDO $db)=>crash_write($db,'X'));}
            catch(PDOException $error) {$denied=cms_database_failure_class($error,$other)==='locked';}
            crash_check($denied&&!$other->inTransaction(),'PostgreSQL competing writer refused and rolled back');
        });
        crash_read($db,'A',1);crash_check($generation($db)===$before,'uncommitted writer generation rolled back');
        crash_kill_child([PHP_BINARY,__FILE__,'--pg-worker',$marker,'commit']);
        crash_read($db,'C',2);crash_check($generation($db)===$before+2,'committed writer and index invalidation generations preserved');
        cms_transaction($db,static fn(PDO $db)=>crash_write($db,'D'));
        crash_read($db,'D',3);crash_check($generation($db)===$before+4,'recovered writer and index invalidation usable');
        cms_transaction($db,static fn(PDO $db)=>$plan->verifyInside($db,$reference));
        require_once __DIR__.'/database-title-index-concurrency.php';
        crash_pg_title_index_checks($db,$marker);
        echo "DATABASE_CRASH_FIXTURE=PASS backend=postgresql client_interruption=verified rollback=verified commit=verified contention=verified\n";
    } finally {
        if($db->inTransaction()) $db->rollBack();
        if($created) $db->exec('DROP SCHEMA cms_site CASCADE');
    }
}
if(($argv[1]??'')==='--postgresql'&&count($argv)===2) {crash_pg_run();exit;}
if(count($argv)!==1) exit(2);
require_once __DIR__.'/database-title-index-sqlite.php';
require_once __DIR__.'/database-title-index-scheduler.php';
crash_title_audit_scheduler_checks();
foreach(['delete','wal'] as $journal) {
    crash_sqlite_title_index_checks($journal);
    $root=realpath(sys_get_temp_dir()).'/cms-db-crash-'.bin2hex(random_bytes(12));
    if(!mkdir($root,0700)) throw new RuntimeException('Cannot create crash fixture directory.');
    $file=$root.'/site.sqlite3';
    try {
        $db=cms_db_connect($file);chmod($file,0600);cms_db_require_version($db);
        crash_check(strtolower((string)$db->query('PRAGMA journal_mode='.$journal)->fetchColumn())===$journal,'journal mode');
        $db->exec('PRAGMA synchronous=FULL');
        cms_transaction($db,static function(PDO $db): void {
            cms_core_install_inside($db);
            cms_query($db,"INSERT INTO core_content_types(type_key,title) VALUES('fixture-crash','Crash fixture')");
            cms_query($db,"INSERT INTO core_content_entries(entry_id,type_key,title,locale,state,publish_at,created_at,updated_at) VALUES(?,'fixture-crash','A','en','draft',0,1,1)",[CRASH_ID]);
            cms_query($db,'INSERT INTO core_content_documents(subject,body) VALUES(?,?)',[CRASH_ID,crash_body('A')]);
        });
        crash_read($db,'A',1);unset($db);
        crash_kill_writer($file,'rollback',$journal);
        $db=cms_db_connect($file);cms_db_integrity($db,true);cms_core_verify_schema($db,CMS_DB_SCHEMA);
        crash_read($db,'A',1);unset($db);
        crash_kill_writer($file,'commit',$journal);
        $db=cms_db_connect($file);cms_db_integrity($db,true);cms_core_verify_schema($db,CMS_DB_SCHEMA);
        crash_read($db,'C',2);
        // The recovered database must still accept a new complete write.
        cms_transaction($db,static fn(PDO $db)=>crash_write($db,'D'));
        crash_read($db,'D',3);cms_db_integrity($db,true);
        unset($db);
        echo 'DATABASE_CRASH_FIXTURE=PASS journal='.$journal.' rollback=verified commit=verified contention=verified'.PHP_EOL;
    } finally {
        unset($db);
        foreach(glob($root.'/*')?:[] as $path) unlink($path);
        rmdir($root);
    }
}
