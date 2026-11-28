<?php
require_once __DIR__.'/module-catalog.php';

function cms_module_installed(PDO $db,string $id): ?array {
    return cms_query($db,'SELECT * FROM core_module_schema WHERE module_id=?',[$id])->fetch()?:null;
}
function cms_module_schema_file(string $id,int $version): string {
    $root=cms_module_code_root().'/'.$id;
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
        $raw=file_get_contents(__DIR__.'/module-store.sql');
        if ($raw===false) throw new RuntimeException('Missing record table definition.');
        $prefix=cms_module_prefix($id);
        return str_replace(['core_record_rows','core_records','space TEXT NOT NULL,'],
            [$prefix.'record_rows',$prefix.'records',"space TEXT NOT NULL CHECK(space='module:".$id."'),"],$raw);
    }
    return '';
}
// Parse only declarative DDL. SQL is shipped with reviewed code, never sent by
// the browser. Preserve string literals while splitting statement boundaries.
function cms_module_ddl(string $sql,string $prefix): array {
    $pattern="~'(?:''|[^'])*'|--[^\r\n]*|/\\*[\\s\\S]*?\\*/|;~";
    if (preg_match_all($pattern,$sql,$matches,PREG_OFFSET_CAPTURE)===false) throw new InvalidArgumentException('Invalid SQL.');
    $parts=[];$start=0;
    foreach($matches[0] as [$token,$offset]) if ($token===';') {
        $parts[]=substr($sql,$start,$offset-$start);$start=$offset+1;
    }
    $parts[]=substr($sql,$start);
    $out=[];
    foreach($parts as $part) {
        $mask=trim(preg_replace($pattern,' ',$part));
        if ($mask==='') continue;
        if (preg_match('/["\x60\[\]\'\x00]/',$mask)||
            preg_match('/\b(?:SELECT|PRAGMA|ATTACH|DETACH|VACUUM|REINDEX|DROP|TRIGGER|VIEW|VIRTUAL|INSERT|REPLACE|RETURNING|LOAD_EXTENSION|READFILE|WRITEFILE)\b/i',$mask))
            throw new InvalidArgumentException('Only approved module schema DDL is allowed.');
        $safe=preg_replace('/\bON\s+(?:UPDATE|DELETE)\b/i','',$mask);
        if (preg_match('/\b(?:UPDATE|DELETE)\b/i',$safe)) throw new InvalidArgumentException('DML is not a schema declaration.');
        $identifier='([a-z][a-z0-9_]*)';
        $names=[];
        if (preg_match('/^CREATE\s+TABLE\s+'.$identifier.'\s*\(/iD',$mask,$m)) $names=[$m[1]];
        elseif (preg_match('/^CREATE\s+(?:UNIQUE\s+)?INDEX\s+'.$identifier.'\s+ON\s+'.$identifier.'\s*\(/iD',$mask,$m)) $names=[$m[1],$m[2]];
        elseif (preg_match('/^ALTER\s+TABLE\s+'.$identifier.'\s+ADD\s+(?:COLUMN\s+)?'.$identifier.'\b/iD',$mask,$m)) $names=[$m[1]];
        else throw new InvalidArgumentException('Unsupported module schema statement.');
        foreach($names as $name) if ($name!==strtolower($name)||!str_starts_with($name,$prefix)||strlen($name)<=strlen($prefix))
            throw new DomainException('Module schema may only create or alter its own tables and indexes.');
        preg_match_all('/\bREFERENCES\s+'.$identifier.'\b/i',$mask,$refs);
        // No direct schema dependency on another module or on core secrets.
        foreach($refs[1] as $target)
            if (!str_starts_with($target,$prefix)&&!in_array($target,['core_accounts','core_page_blocks','core_media_claims'],true))
                throw new DomainException('Reference outside module/core public contract.');
        $out[]=$part;
    }
    return $out;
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
function cms_module_check_receipts(PDO $db,array $p,array $installed): void {
    $id=$p['id'];$version=(int)$installed['version'];
    if ($installed['table_prefix']!==cms_module_prefix($id)||$installed['storage']!==$p['storage']||$version>$p['schema_version'])
        throw new RuntimeException('Incompatible module storage or schema downgrade.');
    $receipts=cms_query($db,'SELECT version,sha256 FROM core_module_migrations WHERE module_id=? ORDER BY version',[$id])->fetchAll();
    if (count($receipts)!==$version) throw new RuntimeException('Incomplete schema receipts.');
    foreach($receipts as $i=>$receipt)
        if ((int)$receipt['version']!==$i+1||!hash_equals($receipt['sha256'],hash('sha256',cms_module_migration_sql($p,$i+1))))
            throw new RuntimeException('Installed migration changed. Supply a new schema version.');
    $actual=cms_module_schema_objects($db);$owned=cms_module_owned_objects($db,$id);
    foreach($owned as $name=>$object) if (($actual[$name]??null)!==$object) throw new RuntimeException('Module schema object missing or changed: '.$name);
    foreach($actual as $name=>$object)
        if (str_starts_with($name,$installed['table_prefix'])&&!isset($owned[$name])) {
            $owner=cms_query($db,'SELECT module_id FROM core_module_objects WHERE name=?',[$name])->fetchColumn();
            if ($owner===false||$owner===$id) throw new RuntimeException('Unregistered schema object: '.$name);
        }
}
function cms_module_prepare_one(PDO $db,array $p,bool $upgrade): void {
    if (!$db->inTransaction()) throw new LogicException('Schema transaction required.');
    $id=$p['id'];$prefix=cms_module_prefix($id);$target=$p['schema_version'];
    $installed=cms_module_installed($db,$id);$current=$installed?(int)$installed['version']:0;
    if ($installed) {
        if ($installed['table_prefix']!==$prefix||$installed['storage']!==$p['storage']||$current>$target)
            throw new RuntimeException('Incompatible module schema.');
        cms_module_check_receipts($db,$p,$installed);
        if (!$upgrade&&$current<$target) throw new RuntimeException('Module schema update required in administration.');
    }
    if ($current===$target) return;
    if (!$installed) {
        foreach(cms_module_schema_objects($db) as $name=>$object) if (str_starts_with($name,$prefix)) throw new DomainException('Unregistered existing module object: '.$name);
        cms_query($db,'INSERT INTO core_module_schema(module_id,table_prefix,storage,version,updated_at) VALUES(?,?,?,?,?)',[$id,$prefix,$p['storage'],1,time()]);
    }
    for($version=$current+1;$version<=$target;++$version) {
        $sql=cms_module_migration_sql($p,$version);
        $statements=cms_module_ddl($sql,$prefix);
        if ($p['storage']==='sql'&&!$statements) throw new RuntimeException('Module schema is empty.');
        $before=cms_module_schema_objects($db);$owned=cms_module_owned_objects($db,$id);
        foreach($statements as $statement) $db->exec($statement);
        $after=cms_module_schema_objects($db);
        foreach($before as $name=>$object)
            if (($after[$name]??null)!==$object&&!isset($owned[$name])) throw new DomainException('Module schema modified an object it does not own.');
        foreach($owned as $name=>$object)
            if (!isset($after[$name])) throw new DomainException('Automatic schema changes cannot delete tables or indexes.');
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
    static $checked=[];
    if ((int)$r['version']!==$p['schema_version']) throw new RuntimeException('Module schema update required.');
    $key=spl_object_id($db).':'.$p['id'].':'.$db->query('PRAGMA schema_version')->fetchColumn().':'.$r['version'];
    if (isset($checked[$key])) return;
    cms_module_check_receipts($db,$p,$r);$checked[$key]=true;
}
function cms_module_prepare_inside(PDO $db,string $id,bool $upgrade=false): void {
    foreach(cms_module_dependency_order($id) as $dep) cms_module_prepare_one($db,cms_module_package($dep),$upgrade);
}
function cms_module_prepare(string $id,bool $upgrade=false): PDO {
    $db=cms_db();
    if ($db->inTransaction()) {cms_module_prepare_inside($db,$id,$upgrade);return $db;}
    $dir=sps_private_area('core');$lock=sps_storage_lock($dir.'/schema.lock',true);
    try {cms_transaction($db,static fn(PDO $db)=>cms_module_prepare_inside($db,$id,$upgrade));return $db;}
    finally {fclose($lock);}
}
function cms_module_schema_status(string $id,?PDO $db=null): array {
    $p=cms_module_package($id);
    $db??=cms_db_exists()?cms_db():null;
    $r=$db?cms_module_installed($db,$id):null;
    $out=['target'=>$p['schema_version'],'installed'=>$r?(int)$r['version']:0,'storage'=>$p['storage'],'tables'=>[],'status'=>'not-created'];
    if (!$r) return $out;
    foreach(cms_module_owned_objects($db,$id) as $name=>$object) if ($object['type']==='table') $out['tables'][]=$name;
    try {
        cms_module_check_receipts($db,$p,$r);
        $out['status']=$out['installed']===$out['target']?'ready':'update';
    } catch(Throwable $e) {$out['status']='error';}
    return $out;
}
