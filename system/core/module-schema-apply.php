<?php
// SPDX-License-Identifier: MIT
require_once __DIR__.'/module-schema-receipts.php';
function cms_module_prepare_one(PDO $db,array $p,bool $upgrade,?string $stage=null): void {
    if (!$db->inTransaction()) throw new LogicException('Schema transaction required.');
    // PostgreSQL can only reuse an already registered current schema in
    // an admitted fixture runtime transaction. No lazy DDL or ZIP upgrade.
    $adapter=CmsDatabaseConnections::adapter($db);$pg=$adapter instanceof CmsPostgresqlAdapter;
    if($pg) {
        require_once dirname(__DIR__).'/database/postgresql/runtime-candidate.php';
        try {CmsPostgresqlRuntimeCandidate::current($db);}
        catch(DomainException $e) {throw new DomainException('Module schema backend is not qualified.',0,$e);}
        if($upgrade||$stage!==null) throw new DomainException('PostgreSQL module schema maintenance is not qualified.');
    } elseif(!$adapter instanceof CmsSqliteAdapter)
        throw new DomainException('Module schema backend is not qualified.');
    // Offline schema maintenance uses the verified distribution; fresh/ZIP
    // installation uses the site's chosen subset.
    if(!empty($p['core_blocks'])) {
        $selection=$upgrade&&$stage===null?cms_core_service_block_selection():array_values(array_intersect(cms_core_site_block_selection($db),cms_core_service_block_selection()));
        cms_core_require_module_blocks($p,$selection);
    }
    $id=$p['id'];$prefix=cms_module_prefix($id);$target=$p['schema_version'];$base=cms_module_schema_base($p);
    if ($stage!==null) {
        $area=sps_data_path('private/module-packages');
        if (!$upgrade||!preg_match('~^'.preg_quote($area,'~').'/[a-f0-9]{32}/new/modules/'.preg_quote($id,'~').'$~D',$stage)||realpath($stage)!==$stage)
            throw new DomainException('Invalid private module migration stage.');
    }
    $installed=cms_module_installed($db,$id);$current=$installed?(int)$installed['version']:0;
    if ($installed) {
        if ($installed['table_prefix']!==$prefix||$installed['storage']!==$p['storage']||$current>$target)
            throw new RuntimeException('Incompatible module schema.');
        cms_module_check_receipts($db,$p,$installed,stage:$stage);
        if ($current<$target&&(!$upgrade||($stage===null&&PHP_SAPI!=='cli'&&!sps_folder_offline()))) throw new RuntimeException('Module schema update requires a verified maintenance checkpoint; run system/cli/database-update.php plan.');
    }
    if ($current===$target) return;
    if($pg) throw new DomainException('PostgreSQL module is absent from the prepared baseline.');
    cms_module_migration_boundary($db,$prefix,$installed?cms_module_owned_objects($db,$id):[]);
    if (!$installed) {
        foreach(cms_module_schema_objects($db) as $name=>$object) if (str_starts_with(strtolower($name),$prefix)) throw new DomainException('Unregistered existing module object: '.$name);
        cms_query($db,'INSERT INTO core_module_schema(module_id,table_prefix,storage,version,updated_at) VALUES(?,?,?,?,?)',[$id,$prefix,$p['storage'],$base,time()]);
    }
    // A module enabled after cleanup must not require the temporary update tree.
    // Install the complete current schema, then record its equivalent receipts.
    for($version=$current===0?$target:$current+1;$version<=$target;++$version) {
        $fresh=$current===0;
        $sql=$fresh?cms_module_current_sql($p,$stage):cms_module_migration_sql($p,$version,$stage);
        $plan=cms_module_migration_plan($sql,$prefix,!$fresh&&$version>$base);
        if ($p['storage']==='sql'&&!$plan) throw new RuntimeException('Module schema is empty.');
        if($version!==$base&&in_array('create-trigger',array_column($plan,'op'),true))
            throw new DomainException('Guard-bearing forward migrations are not qualified.');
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
            if (!str_starts_with($name,$prefix)||!in_array($object['type'],['table','index','trigger'],true))
                throw new DomainException('Invalid module schema ownership.');
            $claim=cms_query($db,'INSERT INTO core_module_objects(name,module_id,object_type,sha256) VALUES(?,?,?,?)
                ON CONFLICT(name) DO UPDATE SET sha256=excluded.sha256 WHERE module_id=excluded.module_id',
                [$name,$id,$object['type'],$object['sha256']]);
            if ($claim->rowCount()!==1) throw new DomainException('Module object belongs to another owner.');
        }
        if ($p['storage']==='sql'&&!array_filter(cms_module_owned_objects($db,$id),static fn($o)=>$o['type']==='table'))
            throw new RuntimeException('No module tables were created.');
        for($receipt=$fresh?$base:$version;$receipt<=$version;++$receipt)
            cms_query($db,'INSERT INTO core_module_migrations(module_id,version,sha256,applied_at) VALUES(?,?,?,?)',[$id,$receipt,cms_module_receipt_hash($p,$receipt,$stage),time()]);
        cms_query($db,'UPDATE core_module_schema SET version=?,updated_at=? WHERE module_id=?',[$version,time(),$id]);
    }
    $owned=cms_module_owned_objects($db,$id);
    cms_module_migration_boundary($db,$prefix,$owned);
    foreach($owned as $name=>$object) if ($object['type']==='table') {
        if (!preg_match('/^[a-z][a-z0-9_]*$/D',$name)) throw new RuntimeException('Invalid owned table.');
        foreach($db->query('PRAGMA foreign_key_list('.$name.')') as $fk)
            if (!isset($owned[$fk['table']])&&!cms_module_core_fk_allowed($name,$fk['table'])) throw new DomainException('Foreign key target is not an owned or public core table.');
    }
    if ($db->query('PRAGMA foreign_key_check')->fetch()!==false) throw new RuntimeException('Module schema foreign-key check failed.');
    cms_module_check_receipts($db,$p,cms_module_installed($db,$id),stage:$stage);
}
