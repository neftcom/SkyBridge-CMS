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
