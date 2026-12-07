<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/module-schema-apply.php';
// A package with unchanged receipts is usable; a damaged schema is not.
// Cache only within one request, invalidated by SQLite schema_version.
function cms_module_runtime_check(PDO $db,array $p,array $r): void {
    static $checked=null;
    if ((int)$r['version']!==$p['schema_version']) throw new RuntimeException('Module schema update required.');
    if ($db->inTransaction()||CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter) {
        cms_module_check_receipts($db,$p,$r);return;
    }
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
    if (cms_module_package_pending($dep)) return false;
    $def=$registry[$dep]??null;
    if (!is_array($def)||!cms_module_requested_state($def,$state,$dep)) return false;
    $p=cms_module_package($dep);$dir=cms_package_directory($dep);
    if (!empty($p['core_blocks'])&&!cms_core_module_blocks_ready($p,array_values(array_intersect(cms_core_site_block_selection($db),cms_core_service_block_selection())))) return false;
    if (!is_dir($dir)||realpath($dir)!==$dir) return false;
    if ($db) {
        $pg=CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter;
        if($pg) {
            require_once dirname(__DIR__).'/database/postgresql/runtime-candidate.php';
            CmsPostgresqlRuntimeCandidate::current($db);
        }
        if ($verify!==null) $verify($dep,$p);
        elseif ($row=cms_module_installed($db,$dep)) cms_module_runtime_check($db,$p,$row);
        elseif($pg) return false; // no lazy schema creation on PostgreSQL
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
    private ?string $pgNonce=null;
    public function __construct(private PDO $db) {
        if(CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter) {
            require_once dirname(__DIR__).'/database/postgresql/runtime-candidate.php';
            $this->pgNonce=CmsPostgresqlRuntimeCandidate::current($db)['nonce'];
        }
        $this->requireTransaction();
    }
    private function requireTransaction(): void {
        if (!$this->db->inTransaction()) throw new LogicException('Schema read transaction ended.');
        if(CmsDatabaseConnections::adapter($this->db) instanceof CmsPostgresqlAdapter) {
            require_once dirname(__DIR__).'/database/postgresql/runtime-candidate.php';
            if(CmsPostgresqlRuntimeCandidate::current($this->db)['nonce']!==$this->pgNonce)
                throw new DomainException('Schema read belongs to an earlier PostgreSQL transaction.');
        }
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
    try {$schema=$db?new CmsModuleSchemaRead($db):null;}
    catch(Throwable) {return $out;}
    $ready=[];
    $verify=static function(string $id,array $p) use($schema,$db): void {
        $r=$schema->installed($id);
        if (!$r) {
            if(CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter)
                throw new DomainException('Module schema is not in the verified PostgreSQL composition.');
            return;
        }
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
    if($db&&CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter) {
        require_once dirname(__DIR__).'/database/postgresql/runtime-candidate.php';
        try {CmsPostgresqlRuntimeCandidate::current($db);}
        catch(Throwable) {return cms_module_schema_error();}
    }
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
