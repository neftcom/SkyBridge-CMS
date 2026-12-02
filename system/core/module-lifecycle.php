<?php
require_once __DIR__.'/module-catalog.php';

function cms_module_installed(PDO $db,string $id): ?array {
    return cms_query($db,'SELECT * FROM core_module_schema WHERE module_id=?',[$id])->fetch()?:null;
}
function cms_module_schema_file(string $id,int $version): string {
    $root=cms_package_directory($id);
    $path=$version===1?$root.'/schema.sql':$root.'/migrations/'.sprintf('%06d',$version).'.sql';
    if (!is_file($path)||realpath($path)!==$path||!is_readable($path)) throw new RuntimeException('Missing module migration '.$id.'/'.$version);
    $raw=file_get_contents($path);
    if ($raw===false||trim($raw)==='') throw new RuntimeException('Empty module migration.');
    return $raw;
}
function cms_module_migration_sql(array $package,int $version): string {
    $id=$package['id'];
    if ($version<1||$version>$package['schema_version']) throw new InvalidArgumentException('Invalid module migration version.');
    if ($package['storage']==='sql') return cms_module_schema_file($id,$version);
    if ($package['storage']==='records') {
        if ($version!==1) throw new RuntimeException('Unsupported record schema version.');
        $raw=file_get_contents(__DIR__.'/module-store.sql');
        if ($raw===false) throw new RuntimeException('Missing record table definition.');
        $prefix=cms_module_prefix($id);
        return str_replace(['core_record_rows','core_records','space TEXT NOT NULL,'],
            [$prefix.'record_rows',$prefix.'records',"space TEXT NOT NULL CHECK(space='module:".$id."'),"],$raw);
    }
    return '';
}
require_once __DIR__.'/module-migration-plan.php';
function cms_module_pending_steps(array $package,int $installed): array {
    $steps=[];
    for ($v=$installed+1;$v<=$package['schema_version'];++$v) {
        $sql=cms_module_migration_sql($package,$v);
        $operations=cms_module_migration_plan($sql,cms_module_prefix($package['id']),$v>1);
        $steps[$v]=['sha256'=>hash('sha256',$sql),'operations'=>array_map(
            static fn(array $op)=>['op'=>$op['op'],'name'=>$op['name']],$operations)];
    }
    return $steps;
}
function cms_module_schema_objects(PDO $db): array {
    $out=[];
    foreach($db->query("SELECT name,type,sql FROM sqlite_schema WHERE sql IS NOT NULL AND substr(name,1,7)<>'sqlite_' ORDER BY name") as $row)
        $out[$row['name']]=['type'=>$row['type'],'sha256'=>hash('sha256',$row['sql'])];
    return $out;
}
function cms_module_owned_objects(PDO $db,string $id): array {
    $out=[];
    foreach(cms_query($db,'SELECT name,object_type,sha256 FROM core_module_objects WHERE module_id=? ORDER BY name',[$id]) as $row)
        $out[$row['name']]=['type'=>$row['object_type'],'sha256'=>$row['sha256']];
    return $out;
}
function cms_module_check_receipts(PDO $db,array $p,array $installed,?array $actual=null,?array $receipts=null,?array $owned=null): void {
    $id=$p['id'];$version=(int)$installed['version'];
    if ($installed['table_prefix']!==cms_module_prefix($id)||$installed['storage']!==$p['storage']||$version>$p['schema_version'])
        throw new RuntimeException('Incompatible module storage or schema downgrade.');
    $receipts??=cms_query($db,'SELECT version,sha256 FROM core_module_migrations WHERE module_id=? ORDER BY version',[$id])->fetchAll();
    if (count($receipts)!==$version) throw new RuntimeException('Incomplete schema receipts.');
    foreach($receipts as $i=>$receipt)
        if ((int)$receipt['version']!==$i+1||!hash_equals($receipt['sha256'],hash('sha256',cms_module_migration_sql($p,$i+1))))
            throw new RuntimeException('Installed migration changed. Supply a new schema version.');
    $actual??=cms_module_schema_objects($db);$owned??=cms_module_owned_objects($db,$id);
    foreach($owned as $name=>$object) if (($actual[$name]??null)!==$object) throw new RuntimeException('Module schema object missing or changed: '.$name);
    foreach($actual as $name=>$object)
        if (str_starts_with(strtolower($name),$installed['table_prefix'])&&!isset($owned[$name]))
            throw new RuntimeException('Unregistered or wrongly owned schema object: '.$name);
}
function cms_module_prepare_one(PDO $db,array $p,bool $upgrade): void {
    if (!$db->inTransaction()) throw new LogicException('Schema transaction required.');
    $id=$p['id'];$prefix=cms_module_prefix($id);$target=$p['schema_version'];
    $installed=cms_module_installed($db,$id);$current=$installed?(int)$installed['version']:0;
    if ($installed) {
        if ($installed['table_prefix']!==$prefix||$installed['storage']!==$p['storage']||$current>$target)
            throw new RuntimeException('Incompatible module schema.');
        cms_module_check_receipts($db,$p,$installed);
        if ($current<$target&&(!$upgrade||PHP_SAPI!=='cli')) throw new RuntimeException('Module schema update requires a verified maintenance checkpoint; run system/cli/database-update.php plan.');
    }
    if ($current===$target) return;
    cms_module_migration_boundary($db,$prefix);
    if (!$installed) {
        foreach(cms_module_schema_objects($db) as $name=>$object) if (str_starts_with(strtolower($name),$prefix)) throw new DomainException('Unregistered existing module object: '.$name);
        cms_query($db,'INSERT INTO core_module_schema(module_id,table_prefix,storage,version,updated_at) VALUES(?,?,?,?,?)',[$id,$prefix,$p['storage'],1,time()]);
    }
    for($version=$current+1;$version<=$target;++$version) {
        $sql=cms_module_migration_sql($p,$version);
        $plan=cms_module_migration_plan($sql,$prefix,$version>1);
        if ($p['storage']==='sql'&&!$plan) throw new RuntimeException('Module schema is empty.');
        $before=cms_module_schema_objects($db);$owned=cms_module_owned_objects($db,$id);
        $dropped=cms_module_execute_plan($db,$plan,$owned);
        $after=cms_module_schema_objects($db);
        foreach($before as $name=>$object)
            if (($after[$name]??null)!==$object&&!isset($owned[$name])) throw new DomainException('Module schema modified an object it does not own.');
        foreach($owned as $name=>$object) if (!isset($after[$name])) {
            if ($object['type']!=='index'||!isset($dropped[$name])) throw new DomainException('Unexpected removal of module schema object.');
            if (cms_query($db,'DELETE FROM core_module_objects WHERE module_id=? AND name=?',[$id,$name])->rowCount()!==1)
                throw new DomainException('Cannot release module index ownership.');
        }
        foreach($after as $name=>$object) {
            if (($before[$name]??null)===$object) continue;
            if (!str_starts_with($name,$prefix)||!in_array($object['type'],['table','index'],true))
                throw new DomainException('Invalid module schema ownership.');
            $claim=cms_query($db,'INSERT INTO core_module_objects(name,module_id,object_type,sha256) VALUES(?,?,?,?)
                ON CONFLICT(name) DO UPDATE SET sha256=excluded.sha256 WHERE module_id=excluded.module_id',
                [$name,$id,$object['type'],$object['sha256']]);
            if ($claim->rowCount()!==1) throw new DomainException('Module object belongs to another owner.');
        }
        if ($p['storage']==='sql'&&!array_filter(cms_module_owned_objects($db,$id),static fn($o)=>$o['type']==='table'))
            throw new RuntimeException('No module tables were created.');
        cms_query($db,'INSERT INTO core_module_migrations(module_id,version,sha256,applied_at) VALUES(?,?,?,?)',[$id,$version,hash('sha256',$sql),time()]);
        cms_query($db,'UPDATE core_module_schema SET version=?,updated_at=? WHERE module_id=?',[$version,time(),$id]);
    }
    cms_module_migration_boundary($db,$prefix);
    $owned=cms_module_owned_objects($db,$id);
    foreach($owned as $name=>$object) if ($object['type']==='table') {
        if (!preg_match('/^[a-z][a-z0-9_]*$/D',$name)) throw new RuntimeException('Invalid owned table.');
        foreach($db->query('PRAGMA foreign_key_list('.$name.')') as $fk)
            if (!isset($owned[$fk['table']])&&!in_array($fk['table'],['core_accounts','core_page_blocks','core_media_claims'],true)) throw new DomainException('Foreign key target is not an owned or public core table.');
    }
    if ($db->query('PRAGMA foreign_key_check')->fetch()!==false) throw new RuntimeException('Module schema foreign-key check failed.');
}
// A package with unchanged receipts is usable; a damaged schema is not.
// Cache only within one request, invalidated by SQLite schema_version.
function cms_module_runtime_check(PDO $db,array $p,array $r): void {
    static $checked=null;
    if ((int)$r['version']!==$p['schema_version']) throw new RuntimeException('Module schema update required.');
    if ($db->inTransaction()) {cms_module_check_receipts($db,$p,$r);return;}
    $checked??=new WeakMap();
    $key=$p['id'].':'.$db->query('PRAGMA schema_version')->fetchColumn().':'.$r['version'];
    $entries=$checked[$db]??[];
    if (isset($entries[$key])) return;
    cms_module_check_receipts($db,$p,$r);$entries[$key]=true;$checked[$db]=$entries;
}
// Runtime permission is shared by the page dispatcher and early media HTTP.
// No module handler or localization code is loaded for an ACL decision.
function cms_module_raw_registry(): array {
    static $registry=null;
    if ($registry!==null) return $registry;
    $cmsRegistryRaw=true;
    return $registry=require dirname(__DIR__).'/module-registry.php';
}
// The single-action and bulk read paths use the same dependency validation.
function cms_module_runtime_dependency_ready(string $dep,array $registry,array $state,?PDO $db,?callable $verify=null): bool {
    $def=$registry[$dep]??null;
    if (!is_array($def)||!cms_module_requested_state($def,$state,$dep)) return false;
    $p=cms_module_package($dep);$dir=cms_package_directory($dep);
    if (!is_dir($dir)||realpath($dir)!==$dir) return false;
    if ($db) {
        if ($verify!==null) $verify($dep,$p);
        elseif ($row=cms_module_installed($db,$dep)) cms_module_runtime_check($db,$p,$row);
    }
    return true;
}
function cms_module_runtime_enabled(string $id,array $registry,array $state,?PDO $db): bool {
    try {
        foreach(cms_module_dependency_order($id) as $dep)
            if (!cms_module_runtime_dependency_ready($dep,$registry,$state,$db)) return false;
        // Default-active packages may initialize on first write. The media
        // service additionally requires an installed schema for owners.
        return true;
    } catch(Throwable $e) {return false;}
}
// Shared schema metadata for a single read transaction. No state survives
// the operation that created this projection; actions keep live checks.
final class CmsModuleSchemaRead {
    private ?array $installed=null,$receipts=null,$owned=null,$actual=null;
    public function __construct(private PDO $db) {
        if (!$db->inTransaction()) throw new LogicException('Schema read transaction required.');
    }
    private function requireTransaction(): void {
        if (!$this->db->inTransaction()) throw new LogicException('Schema read transaction ended.');
    }
    public function installed(string $id): ?array {
        $this->requireTransaction();
        $this->installed??=array_column($this->db->query('SELECT * FROM core_module_schema')->fetchAll(PDO::FETCH_ASSOC),null,'module_id');
        return $this->installed[$id]??null;
    }
    private function details(): void {
        $this->requireTransaction();
        if ($this->receipts!==null) return;
        $receipts=[];$owned=[];
        foreach($this->db->query('SELECT module_id,version,sha256 FROM core_module_migrations ORDER BY module_id,version') as $row)
            $receipts[$row['module_id']][]=['version'=>$row['version'],'sha256'=>$row['sha256']];
        foreach($this->db->query('SELECT module_id,name,object_type,sha256 FROM core_module_objects ORDER BY module_id,name') as $row)
            $owned[$row['module_id']][$row['name']]=['type'=>$row['object_type'],'sha256'=>$row['sha256']];
        $this->actual=cms_module_schema_objects($this->db);$this->owned=$owned;$this->receipts=$receipts;
    }
    public function owned(string $id): array {
        $this->details();return $this->owned[$id]??[];
    }
    public function verify(array $p,array $r): void {
        $this->details();$id=$p['id'];
        cms_module_check_receipts($this->db,$p,$r,$this->actual,$this->receipts[$id]??[],$this->owned[$id]??[]);
    }
}
// A short-lived read projection for catalogs. The activation state is supplied
// by the caller; all schema metadata is read from one transaction snapshot.
// Never retain the result for a later action, write or separate transaction.
function cms_module_runtime_enabled_many(array $ids,array $registry,array $state,?PDO $db): array {
    $out=array_fill_keys($ids,false);
    if (!$out) return $out;
    if ($db&&!$db->inTransaction()) {
        try {return cms_transaction($db,static fn(PDO $db)=>cms_module_runtime_enabled_many($ids,$registry,$state,$db));}
        catch(Throwable) {return $out;}
    }
    $schema=$db?new CmsModuleSchemaRead($db):null;$ready=[];
    $verify=static function(string $id,array $p) use($schema): void {
        $r=$schema->installed($id);
        if (!$r) return;
        if ((int)$r['version']!==$p['schema_version']) throw new RuntimeException('Module schema update required.');
        $schema->verify($p,$r);
    };
    foreach($out as $id=>$_) {
        try {
            foreach(cms_module_dependency_order($id) as $dep) {
                if (!array_key_exists($dep,$ready)) {
                    try {$ready[$dep]=cms_module_runtime_dependency_ready($dep,$registry,$state,$db,$verify);}
                    catch(Throwable) {$ready[$dep]=false;}
                }
                if (!$ready[$dep]) continue 2;
            }
            $out[$id]=true;
        } catch(Throwable) {}
    }
    return $out;
}
function cms_module_prepare_inside(PDO $db,string $id,bool $upgrade=false): void {
    foreach(cms_module_dependency_order($id) as $dep) cms_module_prepare_one($db,cms_module_package($dep),$upgrade);
}
function cms_module_prepare(string $id,bool $upgrade=false): PDO {
    if ($upgrade) throw new DomainException('Use the database maintenance update command.');
    $db=cms_db();
    if ($db->inTransaction()) {cms_module_prepare_inside($db,$id,$upgrade);return $db;}
    $dir=sps_private_area('core');$lock=sps_storage_lock($dir.'/schema.lock',true);
    try {cms_transaction($db,static fn(PDO $db)=>cms_module_prepare_inside($db,$id,$upgrade));return $db;}
    finally {fclose($lock);}
}
function cms_module_schema_status(string $id,?PDO $db=null): array {
    $db??=cms_db_exists()?cms_db():null;
    return cms_module_schema_status_read($id,$db);
}
function cms_module_schema_status_read(string $id,?PDO $db,?CmsModuleSchemaRead $schema=null): array {
    $p=cms_module_package($id);
    $r=$schema?$schema->installed($id):($db?cms_module_installed($db,$id):null);
    $out=['target'=>$p['schema_version'],'installed'=>$r?(int)$r['version']:0,'storage'=>$p['storage'],'tables'=>[],'status'=>'not-created'];
    if (!$r) return $out;
    $owned=$schema?$schema->owned($id):cms_module_owned_objects($db,$id);
    foreach($owned as $name=>$object) if ($object['type']==='table') $out['tables'][]=$name;
    try {
        if ($schema) $schema->verify($p,$r);
        else cms_module_check_receipts($db,$p,$r,null,null,$owned);
        $out['status']=$out['installed']===$out['target']?'ready':'update';
    } catch(Throwable $e) {$out['status']='error';}
    return $out;
}
function cms_module_schema_error(): array {
    return ['status'=>'error','target'=>0,'installed'=>0,'tables'=>[],'storage'=>'none'];
}
function cms_module_schema_status_many(array $ids,?PDO $db=null): array {
    if (!$ids) return [];
    $fallback=array_fill_keys($ids,cms_module_schema_error());
    try {
        $db??=cms_db_exists()?cms_db():null;
        if ($db&&!$db->inTransaction()) return cms_transaction($db,static fn(PDO $db)=>cms_module_schema_status_many($ids,$db));
        $schema=$db?new CmsModuleSchemaRead($db):null;$out=[];
        foreach($fallback as $id=>$error) {
            try {$out[$id]=cms_module_schema_status_read($id,$db,$schema);}
            catch(Throwable) {$out[$id]=$error;}
        }
        return $out;
    } catch(Throwable) {return $fallback;}
}
