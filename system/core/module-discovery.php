<?php
// Internal companion of module-catalog.php; loaded by its existing entry.
// Runtime dispatch retains one request snapshot. Offline schema maintenance
// uses the very same manifest scanner against the current deployed tree;
// it must not confuse a newly attached package with an invalid/detached one.
function cms_module_discovery(): array {
    static $result=null;
    return $result??=cms_module_scan_packages();
}
function cms_module_scan_packages(): array {
    clearstatcache(true);
    $root=cms_module_code_root();$packages=[];$errors=[];$prefixes=[];
    require_once __DIR__.'/services.php';
    $paths=array_map(static fn(string $id)=>cms_package_directory($id).'/module.json',cms_core_packages());
    foreach(glob($root.'/*/module.json')?:[] as $path) {
        $id=basename(dirname($path));
        if (cms_core_package($id)) {$errors[$id]='Reserved core package in extension directory';continue;}
        $paths[]=$path;
    }
    foreach($paths as $path) {
        $id=basename(dirname($path));
        try {
            if (!cms_module_id_valid($id)||$path!==cms_package_directory($id).'/module.json'||realpath($path)!==$path||!is_file($path)||!is_readable($path))
                throw new RuntimeException('Invalid manifest location.');
            $raw=file_get_contents($path);
            if ($raw===false) throw new RuntimeException('Cannot read manifest.');
            $m=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if (!is_array($m)) throw new InvalidArgumentException('Invalid manifest.');
            $m=cms_module_manifest_validate($m,$id);
            foreach(cms_module_required_members($m) as $member) {
                $file=cms_package_directory($id).'/'.$member;
                if (!is_file($file)||realpath($file)!==$file||!is_readable($file)) throw new RuntimeException('Module provider unavailable.');
            }
            foreach(cms_module_template_files($m) as $member) {
                $file=dirname(__DIR__,2).'/'.$member;
                if (!is_file($file)||realpath($file)!==$file||!is_readable($file)) throw new RuntimeException('Module template unavailable.');
            }
            $prefix=cms_module_prefix($id);
            if (isset($prefixes[$prefix])) {
                $other=$prefixes[$prefix];unset($packages[$other]);
                $errors[$other]='Table prefix conflicts with '.$id;
                throw new RuntimeException('Table prefix conflicts with '.$other);
            }
            $prefixes[$prefix]=$id;
            $packages[$id]=$m;
        } catch(Throwable $e) {$errors[$id]=$e->getMessage();}
    }
    foreach(cms_module_public_route_owners($packages)['conflicts'] as $id) {
        unset($packages[$id]);$errors[$id]='Conflicting public module route.';
    }
    return ['packages'=>$packages,'errors'=>$errors];
}
// The normal scanner is tolerant for administration/discovery; installation
// and full deployment must not silently omit an invalid candidate manifest.
function cms_module_installation_packages(): array {
    $scan=cms_module_scan_packages();
    if($scan['errors']) {
        $id=array_key_first($scan['errors']);
        throw new DomainException('Installation manifest invalid: '.$id.'; '.$scan['errors'][$id]);
    }
    return $scan['packages'];
}
function cms_module_schema_base(array $package): int {return $package['schema_base']??1;}
function cms_module_schema_member(array $package,int $version): string {
    $base=cms_module_schema_base($package);
    if ($version<$base||$version>$package['schema_version']) throw new InvalidArgumentException('Unsupported module schema.');
    return $version===$base?'schema.sql':'update/modules/'.$package['id'].'/'.sprintf('%06d',$version).'.sql';
}
function cms_module_package(string $id): array {
    return cms_module_discovery()['packages'][$id]??throw new InvalidArgumentException('Module package unavailable: '.$id);
}
// Extension registration is limited to the public block contract and a
// protected administration controller. No arbitrary HTTP path or hook mapping.
function cms_module_required_members(array $m): array {
    $files=$m['package_files']??[];
    if (($m['admin']??false)===true) $files[]='admin.php';
    if (($m['block']??false)===true) $files[]='block.php';
    if (isset($m['provides_operations'])) $files[]='api.php';
    if (isset($m['settings'])) $files[]='settings.php';
    if (isset($m['public_routes'])) $files[]='routes.php';
    if (isset($m['delivery_provider'])) $files[]='delivery.php';
    if (isset($m['intake_provider'])) $files[]='intake.php';
    if (isset($m['admin_download'])) $files[]='download.php';
    return array_values(array_unique($files));
}
function cms_module_php_extensions(array $def,?PDO $db=null): array {
    $extensions=$def['extensions']??[];
    if(in_array('pdo',$extensions,true)) {
        require_once dirname(__DIR__).'/database/adapter.php';
        $adapter=CmsDatabaseConnections::adapter($db);
        $extensions[]=$adapter instanceof CmsPostgresqlAdapter?'pdo_pgsql':'pdo_sqlite';
    }
    return array_values(array_unique($extensions));
}
function cms_module_extension_definition(array $m): array {
    $id=$m['id'];
    foreach(['title','description'] as $field)
        if (!is_string($m[$field]??null)||trim($m[$field])===''||!preg_match('//u',$m[$field]))
            throw new InvalidArgumentException('Missing extension '.$field.'.');
    $group=cms_module_group_key($m['group']??null);
    $admin=$m['admin']??false;$block=$m['block']??false;
    $purpose=$m['purpose']??($block?'output':'standalone');
    if (!is_bool($admin)||!is_bool($block)||(!$admin&&!$block&&!isset($m['account_tab'])&&!isset($m['feed_formats'])&&!isset($m['delivery_provider'])&&!in_array($purpose,['library','component'],true))) throw new InvalidArgumentException('Missing module entrypoint.');
    if ((isset($m['capabilities']['search'])||isset($m['capabilities']['media']))&&!$block)
        throw new InvalidArgumentException('Public provider requires a block.');
    $def=['title'=>$m['title'],'description'=>$m['description'],'group'=>$group,'purpose'=>$purpose,'hooks'=>$admin?['admin']:[],
        'views'=>cms_module_action_names($m['views']??[]),'writes'=>cms_module_action_names($m['writes']??[]),
        'optional'=>true,'relations'=>[],'health_files'=>[],'extensions'=>['pdo'],
        'technical'=>[],'requires'=>$m['requires'],'schema_version'=>$m['schema_version'],'storage'=>$m['storage'],
        'uses'=>$m['uses']??[],'core_blocks'=>$m['core_blocks']??[],'api_operations'=>$m['api_operations']??[]];
    foreach(cms_module_required_members($m) as $member) $def['health_files'][]='modules/'.$id.'/'.$member;
    array_push($def['health_files'],...cms_module_template_files($m),...cms_core_service_block_members($m['uses']??[]));
    if (isset($m['feed_formats'])) $def['work_url']='core.php?view=feed_catalog';
    if ($admin) {
        $def['work_url']='module.php?module='.rawurlencode($id);
        // Declared work views use the same administration tabs as built-ins.
        // Do not infer extra views or add a second navigation system.
        if ($def['views']) {
            $views=array_values(array_unique(['index',...$def['views']]));
            $def['technical']=array_combine($views,$views);
        }
    }
    if ($block) {
        $view='ext-'.str_replace(['.','_'],'-',$id);
        $def['block']=['provider'=>'modules/'.$id.'/block.php','view'=>$view];
        if (isset($m['capabilities']['presentation'])) $def['block']['presentation']=$m['capabilities']['presentation'];
        if (!$admin) $def['work_url']='core.php?view=blocks';
    }
    return $def;
}
function cms_module_dependency_order(string $id,?array $packages=null): array {
    $packages??=cms_module_discovery()['packages'];
    $p=$packages[$id]??throw new DomainException('Module unavailable: '.$id);
    if (($p['requires']??[])!==[]) throw new DomainException('Cross-module dependencies are forbidden: '.$id);
    return [$id];
}
