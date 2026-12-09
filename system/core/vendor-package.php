<?php
require_once __DIR__.'/package-archive.php';
require_once __DIR__.'/package-values.php';

// This is the review contract, not a loader, sandbox or activation grant.
const CMS_VENDOR_API=1;
const CMS_VENDOR_CAPABILITIES=['mail.transport','media.photo','media.player','media.lightbox','editor.html','code.highlight','ui.sortable',
    'visualizer.spatial','visualizer.chart','astronomy.ephemeris'];
const CMS_VENDOR_ARCHIVE_LIMIT=268435456;
const CMS_VENDOR_EXPANDED_LIMIT=536870912;
const CMS_VENDOR_MEMBER_LIMIT=134217728;
const CMS_VENDOR_MEMBER_COUNT=8192;

function cms_vendor_archive_budget(array $files): void {
    if(!$files||count($files)>CMS_VENDOR_MEMBER_COUNT)throw new InvalidArgumentException('Vendor archive member budget.');
    $total=0;
    foreach($files as $name=>$size)
        if(!cms_package_member_path($name)||strlen($name)>512||!is_int($size)||$size<0||
            $size>CMS_VENDOR_MEMBER_LIMIT||($total+=$size)>CMS_VENDOR_EXPANDED_LIMIT)
            throw new InvalidArgumentException('Vendor archive expanded size budget.');
}
function cms_vendor_archive_size(string $path): int {
    clearstatcache(true,$path);
    if(realpath($path)!==$path||!is_file($path)||!is_readable($path))
        throw new InvalidArgumentException('Vendor archive unavailable.');
    $bytes=filesize($path);
    if(!is_int($bytes)||$bytes<1||$bytes>CMS_VENDOR_ARCHIVE_LIMIT)
        throw new InvalidArgumentException('Vendor archive size budget.');
    return $bytes;
}
function cms_vendor_package_paths($value,array $files,string $prefix='',bool $required=false): array {
    if (!is_array($value)||!array_is_list($value)||($required&&!$value)) throw new InvalidArgumentException('Invalid package file list.');
    $seen=[];
    foreach($value as $path) {
        if (!cms_package_member_path($path)||!str_starts_with($path,$prefix)||!isset($files[$path])||$files[$path]['bytes']<1||isset($seen[$path]))
            throw new InvalidArgumentException('Missing or duplicate required package file.');
        $seen[$path]=true;
    }
    return $value;
}
function cms_vendor_package_manifest(array $m,string $id): array {
    $keys=['format','id','version','upstream_version','upstream_url','upstream_sha256','core_api','license','license_files',
        'adapter_license','adapter_license_files','requires','php_extensions','capabilities','adapter','resources','sbom','files'];
    if (array_diff($keys,array_keys($m))||array_diff(array_keys($m),$keys)||!cms_package_id($id)||
        $m['id']!==$id||$m['format']!==1||$m['core_api']!==CMS_VENDOR_API||
        !cms_package_version($m['version'])||
        !cms_package_text($m['upstream_version'])||!cms_package_text($m['license'])||
        !cms_package_text($m['adapter_license'])||!cms_package_digest($m['upstream_sha256'])||
        !cms_package_text($m['upstream_url'])||!filter_var($m['upstream_url'],FILTER_VALIDATE_URL)||
        parse_url($m['upstream_url'],PHP_URL_SCHEME)!=='https'||parse_url($m['upstream_url'],PHP_URL_USER)!==null||
        parse_url($m['upstream_url'],PHP_URL_PASS)!==null||$m['requires']!==[])
        throw new InvalidArgumentException('Invalid or non-autonomous vendor manifest.');
    foreach(['php_extensions','capabilities'] as $name) {
        if (!is_array($m[$name])||!array_is_list($m[$name])) throw new InvalidArgumentException('Invalid vendor capability list.');
        $seen=[];
        foreach($m[$name] as $value) {
            if (!is_string($value)||isset($seen[$value])||($name==='capabilities'?!in_array($value,CMS_VENDOR_CAPABILITIES,true):!preg_match('/^[a-z][a-z0-9_]*$/D',$value)))
                throw new InvalidArgumentException('Invalid vendor capability or extension.');
            $seen[$value]=true;
        }
    }
    if (!$m['capabilities']||!is_array($m['files'])||!array_is_list($m['files'])||!$m['files']||count($m['files'])>CMS_VENDOR_MEMBER_COUNT)
        throw new InvalidArgumentException('Missing vendor inventory.');
    $files=[];$records=[];
    foreach($m['files'] as $row) {
        if (!is_array($row)||count($row)!==3||array_diff(['path','bytes','sha256'],array_keys($row))||
            !cms_package_member_path($row['path'])||!is_int($row['bytes'])||$row['bytes']<0||!cms_package_digest($row['sha256']))
            throw new InvalidArgumentException('Invalid vendor file record.');
        $path=$row['path'];
        if (!str_starts_with($path,'library/')&&!str_starts_with($path,'adapter/')&&$path!=='sbom.json')
            throw new InvalidArgumentException('Vendor file outside package layout.');
        $records[]=['name'=>$path,'size'=>$row['bytes'],'mode'=>0,'encryption'=>0];
        $files[$path]=['bytes'=>$row['bytes'],'sha256'=>$row['sha256']];
    }
    cms_vendor_archive_budget(cms_package_archive_inventory($records));
    $licenses=cms_vendor_package_paths($m['license_files'],$files,'library/',true);
    cms_vendor_package_paths($m['adapter_license_files'],$files,'adapter/',true);
    if (!is_string($m['adapter'])||!preg_match('~^adapter/.+\.(?:php|js|mjs)$~D',$m['adapter']))
        throw new InvalidArgumentException('Invalid vendor adapter entry.');
    cms_vendor_package_paths([$m['adapter']],$files,'adapter/',true);
    if ($m['sbom']!=='sbom.json') throw new InvalidArgumentException('Missing vendor SBOM.');
    cms_vendor_package_paths([$m['sbom']],$files,'',true);
    foreach(cms_vendor_package_paths($m['resources'],$files) as $resource)
        if (!preg_match('~^(?:library|adapter)/.+\.(?:js|mjs|css)$~D',$resource)) throw new InvalidArgumentException('Invalid vendor browser resource.');
    if (!array_filter(array_diff(array_keys($files),$licenses),static fn($p)=>str_starts_with($p,'library/')&&$files[$p]['bytes']>0))
        throw new InvalidArgumentException('Missing original vendor library.');
    ksort($files,SORT_STRING);
    return $m+['inventory'=>$files];
}
function cms_vendor_package_members(array $files,array $manifest): array {
    $root='vendor/'.$manifest['id'].'/';
    $member=$root.'vendor.json';$size=$files[$member]??null;
    if (!is_int($size)||$size<1||$size>1048576) throw new InvalidArgumentException('Missing vendor manifest.');
    $expected=[$member=>$size];
    foreach($manifest['inventory'] as $path=>$record) $expected[$root.$path]=$record['bytes'];
    ksort($expected,SORT_STRING);ksort($files,SORT_STRING);
    if ($files!==$expected) throw new InvalidArgumentException('Vendor archive differs from declared inventory.');
    return [$root.'vendor.json',$root];
}
// Declared build/dev dependencies do not enter the runtime. Check upstream
// package manifests when shipped; absence is not evidence of no imports.
function cms_vendor_package_dependencies(string $name,array $metadata,array $extensions): void {
    if ($name==='package.json') {
        foreach(['dependencies','peerDependencies','optionalDependencies','bundledDependencies','bundleDependencies'] as $key)
            if (array_key_exists($key,$metadata)&&$metadata[$key]!==[]) throw new InvalidArgumentException('Additional JavaScript runtime dependency.');
    } elseif ($name==='composer.json') {
        $requires=$metadata['require']??[];
        if (!is_array($requires)) throw new InvalidArgumentException('Invalid Composer dependency declaration.');
        foreach($requires as $key=>$constraint)
            if (!is_string($key)||!is_string($constraint)||($key!=='php'&&(!str_starts_with($key,'ext-')||!in_array(substr($key,4),$extensions,true))))
                throw new InvalidArgumentException('Additional PHP runtime dependency or undeclared extension.');
    } else throw new LogicException('Unknown upstream dependency manifest.');
}
function cms_vendor_zip_review(string $path): array {
    $bytes=cms_vendor_archive_size($path);
    $zip=cms_package_zip_open($path);
    try {
        if($zip->numFiles>CMS_VENDOR_MEMBER_COUNT)throw new InvalidArgumentException('Vendor archive member budget.');
        $files=cms_package_zip_inventory($zip);
        cms_vendor_archive_budget($files);
        $members=array_values(array_filter(array_keys($files),static fn($p)=>preg_match('~^vendor/[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*/vendor\.json$~D',$p)));
        if (count($members)!==1) throw new InvalidArgumentException('One root-relative vendor manifest required.');
        $m=cms_vendor_package_manifest(cms_package_zip_json($zip,$files,$members[0]),explode('/',$members[0])[1]);
        [, $root]=cms_vendor_package_members($files,$m);
        foreach($m['inventory'] as $name=>$record) {
            cms_package_zip_digest($zip,$root.$name,$record['bytes'],$record['sha256']);
            if (str_starts_with($name,'library/')&&in_array(basename($name),['package.json','composer.json'],true))
                cms_vendor_package_dependencies(basename($name),cms_package_zip_json($zip,$files,$root.$name),$m['php_extensions']);
        }
        // SBOM is part of the verified inventory. Its accuracy, licensing and
        // actual upstream imports still require independent qualification.
        cms_package_zip_json($zip,$files,$root.$m['sbom']);
        $digest=hash_file('sha256',$path);
        if (!is_string($digest)) throw new RuntimeException('Cannot hash vendor archive.');
        return ['id'=>$m['id'],'version'=>$m['version'],'upstream_version'=>$m['upstream_version'],
            'core_api'=>$m['core_api'],'license'=>$m['license'],'adapter_license'=>$m['adapter_license'],
            'capabilities'=>$m['capabilities'],'php_extensions'=>$m['php_extensions'],'roots'=>[rtrim($root,'/')],
            'files'=>$files,'bytes'=>$bytes,'sha256'=>$digest,'status'=>'REVIEWED_NOT_QUALIFIED'];
    } finally { $zip->close(); }
}
