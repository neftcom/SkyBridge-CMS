<?php
// SPDX-License-Identifier: MIT
// One reviewed physical plan for a selected distribution. Only the deployed
// catalogue, core SQL and existing module manifests supply schema bytes.
// The plan can be qualified in a disposable native fixture, never installed
// as a site while PostgreSQL remains an unqualified backend.
require_once dirname(__DIR__,2).'/core/db.php';
require_once __DIR__.'/roles.php';

final class CmsPostgresqlSchemaPlan {
    private function __construct(
        public readonly int $version,
        public readonly array $modules,
        public readonly array $ddl,
        public readonly array $tables,
        public readonly array $sources,
        public readonly string $sha256
    ) {}
    public function __serialize(): array {throw new LogicException('Physical plan is not a serialized installation source.');}
    public function __unserialize(array $data): void {throw new LogicException('Physical plan is not a serialized installation source.');}

    private static function read(string $path): string {
        if(!is_file($path)||realpath($path)!==$path||!is_readable($path))
            throw new RuntimeException('Reviewed physical schema source unavailable.');
        $raw=file_get_contents($path);
        if(!is_string($raw)||trim($raw)==='') throw new RuntimeException('Empty physical schema source.');
        return $raw;
    }
    private static function blob(string $raw): string {return sha1('blob '.strlen($raw)."\0".$raw);}
    // Clean current physical fixture only. This is not a PostgreSQL
    // forward migrator or an installed-site admission.
    public static function create(array $ids,int $version=CMS_DB_SCHEMA): self {
        if($version!==CMS_DB_SCHEMA)
            throw new DomainException('Historical PostgreSQL schema is not qualified.');
        if(!array_is_list($ids)) throw new InvalidArgumentException('Invalid physical module composition.');
        $root=dirname(__DIR__,3);
        $catalogue=json_decode(self::read(__DIR__.'/catalogue.json'),true,32,JSON_THROW_ON_ERROR);
        if(!is_array($catalogue)||($catalogue['format']??null)!==1||
            ($catalogue['logical_core_schema']??null)!==$version||($catalogue['site_installable']??null)!==false||
            !is_array($catalogue['logical_sources']??null)||!is_array($catalogue['core']??null)||!array_is_list($catalogue['core'])||
            !is_string($catalogue['record_template']??null)||cms_database_backends()['postgresql']['installable'])
            throw new RuntimeException('Invalid PostgreSQL candidate catalogue.');
        $sources=[];$ddl=[];$tables=[];$modules=[];$prefixes=[];$logical=[];
        foreach($catalogue['logical_sources'] as $path=>$digest) {
            if(!is_string($path)||(!preg_match('~^system/core/[a-z][a-z0-9-]*\.(sql|php)$~D',$path)&&$path!=='system/database/title-index-sqlite.sql')||
                !is_string($digest)||!preg_match('/^[a-f0-9]{40}$/D',$digest))
                throw new RuntimeException('Invalid logical source identity.');
            $raw=self::read($root.'/'.$path);
            if(!hash_equals($digest,self::blob($raw))) throw new RuntimeException('Logical core schema source changed.');
            $sources[$path]=hash('sha256',$raw);
            if(str_ends_with($path,'.sql')) $logical[]=$sources[$path];
        }
        $baseline=array_map(static fn(string $sql)=>hash('sha256',$sql),cms_core_base_sql());
        sort($baseline,SORT_STRING);sort($logical,SORT_STRING);
        if($baseline!==$logical) throw new RuntimeException('Incomplete logical core schema source pins.');
        $claim=static function(array $names,string $prefix,string $owner) use(&$tables): void {
            if(!array_is_list($names)) throw new RuntimeException('Invalid physical relation list.');
            foreach($names as $name) {
                if(!is_string($name)||strlen($name)>63||!preg_match('/^[a-z][a-z0-9_]*$/D',$name)||
                    !str_starts_with($name,$prefix)||strlen($name)<=strlen($prefix)||isset($tables[$name]))
                    throw new RuntimeException('Invalid or overlapping physical relation ownership.');
                $tables[$name]=$owner;
            }
        };
        foreach($catalogue['core'] as $part) {
            if(!is_array($part)||!is_string($part['path']??null)||
                (!preg_match('~^system/database/postgresql/[a-z][a-z0-9-]*\.sql$~D',$part['path'])&&$part['path']!=='system/database/title-index-postgresql.sql')||
                !is_array($part['tables']??null)||isset($ddl[$part['path']]))
                throw new RuntimeException('Invalid physical core schema part.');
            $path=$part['path'];$claim($part['tables'],'core_','@core');
            $ddl[$path]=self::read($root.'/'.$path);
        }
        $template=$ddl[$catalogue['record_template']]??throw new RuntimeException('Missing shared physical record template.');
        $packages=cms_module_installation_packages();
        foreach($ids as $id) {
            if(!cms_module_id_valid($id)||isset($modules[$id])||!isset($packages[$id])||$packages[$id]['storage']==='core')
                throw new InvalidArgumentException('Unknown or repeated physical module selection.');
            $p=$packages[$id];$prefix=cms_module_prefix($id);
            if(isset($prefixes[$prefix])) throw new DomainException('Module physical namespace collision.');
            $prefixes[$prefix]=$id;
            $modules[$id]=['storage'=>$p['storage'],'version'=>$p['schema_version'],'prefix'=>$prefix];
        }
        ksort($modules,SORT_STRING);
        foreach($modules as $id=>&$m) {
            $p=$packages[$id];$prefix=$m['prefix'];
            if($m['storage']==='sql') {
                $c=$p['database_candidates']['postgresql']??null;
                if(!is_array($c)||$c['schema_version']!==$m['version'])
                    throw new DomainException('Selected module has no current physical candidate.');
                $logical=cms_module_current_sql($p);
                if(!hash_equals($c['logical_git_blob_sha1'],self::blob($logical)))
                    throw new RuntimeException('Module logical schema source changed.');
                $path='modules/'.$id.'/schema-postgresql.sql';
                $ddl[$path]=self::read($root.'/'.$path);
                $claim($c['tables'],$prefix,$id);
                $m['logical_sha256']=hash('sha256',$logical);
                $m['physical_sha256']=hash('sha256',$ddl[$path]);
            } elseif($m['storage']==='records') {
                if($m['version']!==1) throw new DomainException('Record physical schema version unavailable.');
                $logical=cms_module_current_sql($p);
                $path='records:'.$id;
                $ddl[$path]=cms_module_record_schema_sql($template,$id);
                $claim([$prefix.'records',$prefix.'record_rows'],$prefix,$id);
                $m['logical_sha256']=hash('sha256',$logical);
                $m['physical_sha256']=hash('sha256',$ddl[$path]);
            } elseif($m['storage']==='none') {
                if($m['version']!==1) throw new DomainException('No-table physical schema version unavailable.');
                $m['logical_sha256']=hash('sha256','');$m['physical_sha256']=hash('sha256','');
            } else throw new DomainException('Unsupported module storage candidate.');
        }
        unset($m);
        ksort($tables,SORT_STRING);ksort($sources,SORT_STRING);
        // Array insertion order of DDL parts is significant. Hash an ordered
        // list, including every selected module even if it has no own tables.
        $parts=[];
        foreach($ddl as $path=>$sql) $parts[]=[$path,hash('sha256',$sql)];
        $sha=cms_pg_schema_digest(['format'=>1,'backend'=>'postgresql','version'=>$version,
            'catalogue_sha256'=>hash('sha256',self::read(__DIR__.'/catalogue.json')),
            'sources'=>$sources,'modules'=>$modules,'tables'=>$tables,'parts'=>$parts]);
        return new self($version,$modules,$ddl,$tables,$sources,$sha);
    }
    // Historical read/recovery plan for the offline 69 -> 70 fixture only.
    // The ordinary create() entry still refuses historical schemas.
    public static function historical69Fixture(array $ids): self {
        if(PHP_SAPI!=='cli'||CMS_DB_BASE!==69||CMS_DB_SCHEMA!==70)
            throw new DomainException('Historical PostgreSQL fixture is unavailable.');
        require_once __DIR__.'/history69.php';
        $target=self::create($ids);$root=dirname(__DIR__,3);$dir=__DIR__.'/history/69/';
        $catalogueRaw=self::read($dir.'catalogue.json');
        if(self::blob($catalogueRaw)!=='14d84e12d68329174c04ce643573a9d31c044a59')
            throw new DomainException('Historical catalogue pin differs.');
        $catalogue=json_decode($catalogueRaw,true,32,JSON_THROW_ON_ERROR);
        $pins=cms_pg_history69_pins();
        $logicalPath='system/core/paid-entitlements.sql';
        $paidPath='system/database/postgresql/paid-entitlements.sql';
        $logical=self::read($dir.'logical-paid-entitlements.sql');
        $paid=self::read($dir.'paid-entitlements.sql');
        $sources=$target->sources;$sources[$logicalPath]=hash('sha256',$logical);
        $expected=$catalogue['logical_sources'];ksort($expected,SORT_STRING);
        if(array_keys($expected)!==array_keys($sources))
            throw new DomainException('Historical logical source inventory differs.');
        foreach($expected as $path=>$pin) {
            $raw=$path===$logicalPath?$logical:self::read($root.'/'.$path);
            if(self::blob($raw)!==$pin||hash('sha256',$raw)!==$sources[$path])
                throw new DomainException('Historical logical source differs.');
        }
        $ddl=$target->ddl;$ddl[$paidPath]=$paid;
        $core=array_column($catalogue['core'],'path');
        if(array_slice(array_keys($ddl),0,count($core))!==$core)
            throw new DomainException('Historical physical core ordering differs.');
        foreach($core as $path)
            if(self::blob($ddl[$path])!==($pins[$path]??null))
                throw new DomainException('Historical physical core source differs.');
        foreach($target->modules as $id=>$scope) {
            $prefix='modules/'.$id.'/';
            $manifest=$prefix.'module.json';
            if(!cms_pg_history69_manifest_compatible($manifest,self::blob(self::read($root.'/'.$manifest))))
                throw new DomainException('Changed historical module manifest not admitted.');
            if($scope['storage']==='sql') {
                $path=$prefix.'schema-postgresql.sql';$sql=$prefix.'schema.sql';
                if(self::blob($ddl[$path])!==($pins[$path]??null)||
                    self::blob(self::read($root.'/'.$sql))!==($pins[$sql]??null)||
                    $scope['logical_sha256']!==hash('sha256',self::read($root.'/'.$sql)))
                    throw new DomainException('Historical module SQL differs.');
            }
        }
        // Record modules use the already-pinned core logical/physical
        // templates and the unchanged or explicitly reviewed module manifest.
        $tables=$target->tables;unset($tables['core_service_trials']);
        $coreTables=array_keys(array_filter($tables,static fn(string $id)=>$id==='@core'));
        $declared=array_merge(...array_column($catalogue['core'],'tables'));sort($declared,SORT_STRING);
        if($coreTables!==$declared) throw new DomainException('Historical table ownership differs.');
        $parts=[];foreach($ddl as $path=>$sql) $parts[]=[$path,hash('sha256',$sql)];
        $sha=cms_pg_schema_digest(['format'=>1,'backend'=>'postgresql','version'=>69,
            'catalogue_sha256'=>hash('sha256',$catalogueRaw),'sources'=>$sources,
            'modules'=>$target->modules,'tables'=>$tables,'parts'=>$parts]);
        return new self(69,$target->modules,$ddl,$tables,$sources,$sha);
    }
    private function ownerForName(string $name): string {
        if(str_starts_with($name,'core_')) return '@core';
        foreach($this->modules as $id=>$p) if(str_starts_with($name,$p['prefix'])) return $id;
        throw new RuntimeException('Unclaimed physical object namespace.');
    }
    private function receiptInside(PDO $db,?array &$snapshot=null): array {
        $snapshot=cms_pg_schema_objects_inside($db);
        $actualTables=[];$owned=['@core'=>[]];
        foreach($this->modules as $id=>$_) $owned[$id]=[];
        foreach($snapshot['objects'] as $key=>$obj) {
            $kind=$obj['type'];$name=$obj['name'];$relation=$obj['relation'];
            if($kind==='table') $actualTables[$name]=$this->ownerForName($name);
            if($kind==='schema') $owner='@core';
            elseif($kind==='function') $owner=$this->ownerForName($name);
            elseif($kind==='view') $owner=$this->ownerForName($name);
            elseif(isset($this->tables[$relation])) $owner=$this->tables[$relation];
            elseif(isset($snapshot['objects']['view:'.$relation])) $owner=$this->ownerForName($relation);
            else throw new RuntimeException('Physical object has no owned relation.');
            if(!isset($owned[$owner])) throw new RuntimeException('Unknown physical object owner.');
            // A prefix alone is not ownership: the owning relation must
            // agree with the object name. PostgreSQL trigger names are
            // relation-local; identity sequence names are generated.
            if(in_array($kind,['index','sequence','trigger'],true)) {
                $local=$kind==='trigger'?substr($name,strlen($relation)+1):$name;
                if($this->ownerForName($local)!==$owner)
                    throw new RuntimeException('Physical relation/object owner mismatch.');
            }
            $owned[$owner][$key]=$obj;
        }
        ksort($actualTables,SORT_STRING);
        if($actualTables!==$this->tables) throw new RuntimeException('Physical relation ownership mismatch.');
        foreach($snapshot['foreign_keys'] as [$table,$target]) {
            $owner=$this->tables[$table]??throw new RuntimeException('Foreign key source not owned.');
            $to=$this->tables[$target]??throw new RuntimeException('Foreign key target not owned.');
            if($owner!==$to&&($owner==='@core'||$to!=='@core'||!cms_module_core_fk_allowed($table,$target)))
                throw new RuntimeException('Foreign key crosses module ownership boundary.');
        }
        foreach($snapshot['trigger_functions'] as [$table,$schema,$function]) {
            $owner=$this->tables[$table]??throw new RuntimeException('Trigger target not owned.');
            if($schema!=='cms_site'||$this->ownerForName($function)!==$owner||
                !isset($snapshot['objects']['function:'.$function]))
                throw new RuntimeException('Trigger crosses module ownership boundary.');
        }
        $scopes=[];
        foreach($owned as $id=>$objects) {
            ksort($objects,SORT_STRING);
            $scopes[$id]=['objects'=>count($objects),'sha256'=>cms_pg_schema_digest($objects)];
        }
        return ['format'=>1,'backend'=>'postgresql','logical_schema'=>$this->version,'server_major'=>$snapshot['server_major'],
            'plan_sha256'=>$this->sha256,'schema_sha256'=>cms_pg_schema_digest($snapshot),'scopes'=>$scopes];
    }
    // Fail closed on any mismatch against an independently derived receipt.
    // The receipt is supplied by trusted qualification/release tooling, never
    // read from the database under verification or accepted from an HTTP form.
    public function verifyInside(PDO $db,array $reference): array {
        if(($reference['plan_sha256']??null)!==$this->sha256||$this->receiptInside($db,$snapshot)!==$reference)
            throw new RuntimeException('PostgreSQL physical schema receipt mismatch.');
        return $snapshot;
    }
    public function applyFixtureInside(PDO $db,?CmsPostgresqlRoles $roles=null): array {
        cms_pg_fixture_owner_inside($db);
        return $this->createInside($db,$roles===null?null:static fn()=>$roles->applyFixtureInside($db));
    }
    public function createFreshInside(PDO $db,string $database,CmsPostgresqlRoles $roles): array {
        if($this->version!==CMS_DB_SCHEMA) throw new DomainException('Current schema required.');
        $roles->requireOwnerInside($db,$database);
        // Only a new dedicated database can receive the physical baseline. CREATE SCHEMA
        // is the exclusive namespace claim. Concurrent installers cannot replace it.
        $occupied=$db->query("SELECT EXISTS(SELECT 1 FROM pg_catalog.pg_namespace WHERE nspname NOT IN
              ('public','information_schema') AND nspname !~ '^pg_')
            OR EXISTS(SELECT 1 FROM pg_catalog.pg_depend WHERE refclassid='pg_catalog.pg_namespace'::regclass
                AND refobjid=pg_catalog.to_regnamespace('public'))
            OR EXISTS(SELECT 1 FROM pg_catalog.pg_extension WHERE extname<>'plpgsql')
            OR EXISTS(SELECT 1 FROM pg_catalog.pg_event_trigger)
            OR EXISTS(SELECT 1 FROM pg_catalog.pg_largeobject_metadata)")->fetchColumn();
        if($occupied!==false) throw new DomainException('Empty PostgreSQL database required.');
        return $this->createInside($db,static fn()=>$roles->applyFreshInside($db,$database));
    }
    private function createInside(PDO $db,?callable $grant): array {
        if($db->query("SELECT 1 FROM pg_catalog.pg_namespace WHERE nspname='cms_site'")->fetchColumn()!==false)
            throw new DomainException('Existing physical schema cannot be replaced.');
        // Only the trusted deployment bytes from the closed plan are executed.
        // Never run SQL from metadata, an archive, a receipt or a user request.
        if($db->exec('CREATE SCHEMA cms_site; SET LOCAL search_path TO cms_site,pg_catalog,pg_temp')===false)
            throw new RuntimeException('Physical schema creation failed.');
        foreach($this->ddl as $sql) if($db->exec($sql)===false) throw new RuntimeException('Physical schema part failed.');
        if($grant!==null) $grant();
        return $this->receiptInside($db); // reject ownership/relationship anomalies before commit
    }
    public function reference(PDO $db,?CmsPostgresqlRoles $roles=null): array {
        return cms_rollback_snapshot($db,fn(PDO $db)=>$this->applyFixtureInside($db,$roles));
    }
}
