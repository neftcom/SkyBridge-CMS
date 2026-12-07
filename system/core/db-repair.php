<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/db-update.php';
// Reviewed module-owned projection repair. No model output, command, SQL or
// callback name may enter from HTTP. The module supplies a fixed closure.
function cms_db_repair_owner(PDO $db,string $module): void {
    if(!cms_module_owner_session($db)) throw new DomainException('Owner session required.');
    $p=cms_module_package($module);
    if(!in_array('database',$p['uses'],true)||!in_array('backups',$p['uses'],true))
        throw new DomainException('Module repair services not declared.');
    $state=sps_storage_json_read(sps_data_path('config/module-state.dat'),[],$db->inTransaction()?$db:null);
    foreach($state as $enabled) if(!is_bool($enabled)) throw new RuntimeException('Invalid module state.');
    if(!cms_module_runtime_enabled($module,cms_module_raw_registry(),$state,$db)||!cms_module_installed($db,$module))
        throw new DomainException('Installed module unavailable.');
}
// Closed executable catalogue: diagnostic advice never grants repair rights.
function cms_db_repair_catalog(): array {
    return ['text-library'=>['search-reindex'=>[
        'target'=>'published-edition','backend'=>'sqlite','checkpoint'=>true
    ]]];
}
function cms_db_repair_target(string $module,string $action,int $id,int $revision): array {
    if(!cms_module_id_valid($module)||!preg_match('/^[a-z][a-z0-9-]{0,47}$/D',$action)||$id<1||$revision<1)
        throw new InvalidArgumentException('Invalid projection repair identity.');
    if(!isset(cms_db_repair_catalog()[$module][$action]))
        throw new DomainException('Repair operation is not in the reviewed catalogue.');
    return ['module'=>$module,'action'=>$action,'id'=>$id,'revision'=>$revision];
}
function cms_db_repair_receipt(string $directory,string $kind,array $data): void {
    if(!in_array($kind,['plan','result'],true)||realpath($directory)!==$directory||!is_dir($directory)||
        (fileperms($directory)&0077)!==0) throw new RuntimeException('Invalid repair receipt directory.');
    $file=$directory.'/repair-'.$kind.'.json';$raw=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
    if(is_link($file)) throw new RuntimeException('Invalid repair receipt path.');
    $mask=umask(0077);
    try {$fp=fopen($file,'xb');} finally {umask($mask);}
    if(!$fp) throw new RuntimeException('Cannot create repair receipt.');
    try {
        if(fwrite($fp,$raw)!==strlen($raw)||!fflush($fp)||!fsync($fp)) throw new RuntimeException('Repair receipt not durable.');
    } finally {fclose($fp);}
}
// Caller already holds the common backup read lock (as all library writes do).
// A checkpoint is prepared before the writer transaction. The original source
// and package plan are rechecked under the writer reservation, with no network
// calls. A failure retains the checkpoint and never retries unknown commits.
function cms_db_repair_projection(PDO $db,string $module,string $action,int $id,int $revision,Closure $write,Closure $verify): array {
    $caller=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['file']??'';
    if(cms_module_api_caller($caller,dirname(__DIR__,2))!==$module||$db->inTransaction()||
        !cms_module_id_valid($module)||!(CmsDatabaseConnections::adapter($db) instanceof CmsSqliteAdapter))
        throw new DomainException('Reviewed module and qualified idle backend required.');
    $target=cms_db_repair_target($module,$action,$id,$revision);
    cms_db_repair_owner($db,$module);
    $lock=sps_storage_lock(sps_private_area('core').'/schema.lock',true,false,true);
    $checkpoint=null;$dir=null;$prepared=false;
    try {
        $dataVersion=(int)$db->query('PRAGMA data_version')->fetchColumn();
        $plan=cms_rollback_snapshot($db,static fn(PDO $db)=>cms_db_update_plan($db));
        if($plan['changed']||$plan['from']!==CMS_DB_SCHEMA) throw new DomainException('Current schema required.');
        $checkpoint=cms_db_checkpoint_create($db,$plan);$dir=cms_db_checkpoint_directory($checkpoint['id']);
        cms_db_repair_receipt($dir,'plan',['format'=>1,'target'=>$target,'checkpoint'=>$checkpoint['id'],
            'schema_plan'=>$plan['id'],'created_at'=>time(),'state'=>'prepared']);$prepared=true;
        cms_transaction($db,static function(PDO $db) use($module,$plan,$dataVersion,$write,$verify): void {
            cms_database_reserve_writer($db,'records');
            if((int)$db->query('PRAGMA data_version')->fetchColumn()!==$dataVersion||
                !hash_equals($plan['id'],cms_db_update_plan($db)['id'])) throw new DomainException('Database changed after checkpoint.');
            cms_db_repair_owner($db,$module);
            $write($db);
            $verify($db);
            cms_db_integrity($db,true);
            if(!hash_equals($plan['id'],cms_db_update_plan($db)['id'])) throw new RuntimeException('Schema changed during projection repair.');
        });
    } catch(Throwable $e) {
        if($prepared) {
            try {cms_db_repair_receipt($dir,'result',['format'=>1,'state'=>'not-confirmed','finished_at'=>time()]);}
            catch(Throwable) {error_log('CMS: projection repair receipt unavailable.');}
        }
        if($checkpoint!==null) error_log('CMS: projection repair not confirmed; checkpoint '.$checkpoint['id']);
        throw $e;
    } finally {fclose($lock);}
    // COMMIT has succeeded. Failure of the separate filesystem receipt must
    // not be reported as a rollback or trigger an automatic repair replay.
    $receipt=true;
    try {cms_db_repair_receipt($dir,'result',['format'=>1,'state'=>'committed','finished_at'=>time()]);}
    catch(Throwable) {$receipt=false;error_log('CMS: committed projection repair lacks completion receipt.');}
    return ['checkpoint'=>$checkpoint['id'],'receipt'=>$receipt];
}
