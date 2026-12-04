<?php
// A module ZIP is rooted at the CMS directory, but is not a CMS update.
// Each module owns only its code and its declared template namespaces.
function cms_module_template_files(array $package): array {
    $id=$package['id']??null;$files=array_key_exists('template_files',$package)?$package['template_files']:[];
    if (!cms_module_id_valid($id)||!is_array($files)||!array_is_list($files))
        throw new InvalidArgumentException('Invalid module template file list.');
    $seen=[];
    foreach($files as $file) {
        if (!is_string($file)||!preg_match('~^templates/[a-z][a-z0-9_-]*/modules/'.preg_quote($id,'~').'/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-][a-zA-Z0-9._-]*\.(?:php|css|js|svg|png|jpg|jpeg|webp|gif|woff2|json|txt)$~D',$file)||isset($seen[strtolower($file)]))
            throw new InvalidArgumentException('Invalid or duplicate owned template file.');
        $seen[strtolower($file)]=true;
    }
    return $files;
}
function cms_module_owned_root(string $id,string $relative): bool {
    return cms_module_id_valid($id)&&($relative==='modules/'.$id||preg_match('~^templates/[a-z][a-z0-9_-]*/modules/'.preg_quote($id,'~').'$~D',$relative)===1);
}
function cms_module_package_roots(array $package): array {
    $roots=[];
    foreach(cms_module_template_files($package) as $file) $roots[implode('/',array_slice(explode('/',$file),0,4))]=true;
    $out=array_keys($roots);sort($out,SORT_STRING);$out[]='modules/'.$package['id'];return $out;
}
function cms_module_zip_manifest_member(array $files): string {
    $members=array_values(array_filter(array_keys($files),static fn($name)=>is_string($name)&&preg_match('~^modules/[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*/module\.json$~D',$name)));
    if (count($members)!==1) throw new InvalidArgumentException('One root-relative module manifest required.');
    return $members[0];
}
function cms_module_zip_members(array $files,array $package,array $required): array {
    $id=$package['id'];$prefix='modules/'.$id.'/';$templates=array_fill_keys(cms_module_template_files($package),true);
    $expected=[$prefix.'module.json',...array_map(static fn($member)=>$prefix.$member,$required),...array_keys($templates)];
    if (array_diff($expected,array_keys($files))) throw new InvalidArgumentException('Incomplete module package.');
    foreach($files as $path=>$size) if (!str_starts_with($path,$prefix)&&!isset($templates[$path]))
        throw new InvalidArgumentException('Package member outside module ownership.');
    return cms_module_package_roots($package);
}

// Pending packages must never be executable, including default-active packages
// newly visible to a different PHP process during a filesystem switch.
function cms_module_package_pending(string $id): bool {
    if (!cms_module_id_valid($id)) throw new InvalidArgumentException('Invalid package ID.');
    $path=function_exists('sps_data_path')?sps_data_path('private/module-packages/'.$id.'.pending.json'):
        dirname(__DIR__,2).'/data/private/module-packages/'.$id.'.pending.json';
    clearstatcache(true,$path);
    return file_exists($path)||is_link($path);
}
function cms_module_zip_migration_members(array $files,array $package,int $installed): array {
    $id=$package['id'];$root='modules/'.$id.'/';$prefix=$root.'migrations/';$steps=[];
    $base=cms_module_schema_base($package);$target=$package['schema_version'];
    foreach($files as $name=>$size) {
        if (str_starts_with(strtolower($name),$root.'update/')) throw new InvalidArgumentException('Use the module migration directory.');
        if (!str_starts_with(strtolower($name),$prefix)) continue;
        if ($package['storage']!=='sql'||!preg_match('~^'.preg_quote($prefix,'~').'([0-9]{6})\.sql$~D',$name,$m))
            throw new InvalidArgumentException('Invalid module migration member.');
        $v=(int)$m[1];$hash=$package['schema_steps'][$v]??null;
        if ($v<=$base||$v>$target||!cms_update_digest($hash)||!is_int($size)||$size<=0)
            throw new InvalidArgumentException('Unregistered module migration member.');
        $steps[$v]=['member'=>$name,'sha256'=>$hash];
    }
    if ($installed>0) for($v=$installed+1;$v<=$target;++$v)
        if (!isset($steps[$v])) throw new DomainException('Missing module migration step '.$v.'.');
    ksort($steps,SORT_NUMERIC);return $steps;
}
function cms_module_zip_migration_sql(array $package,int $version,string $stage): string {
    $hash=$package['schema_steps'][$version]??null;
    $path=$stage.'/migrations/'.sprintf('%06d',$version).'.sql';
    if (!cms_update_digest($hash)||!is_file($path)||realpath($path)!==$path||!is_readable($path))
        throw new RuntimeException('Missing staged module migration.');
    $sql=file_get_contents($path);
    if (!is_string($sql)||trim($sql)===''||!hash_equals($hash,hash('sha256',$sql)))
        throw new RuntimeException('Module migration digest mismatch.');
    return $sql;
}
