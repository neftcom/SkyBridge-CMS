<?php
// Metadata-only discovery. Local executable packages become usable only
// through a reviewed adapter; discovery never loads arbitrary PHP/JS.
function cms_vendor_apps(array $editors,?string $root=null): array {
    $root??=dirname(__DIR__,2).'/vendor';
    $rows=['native'=>['id'=>'native','name'=>'WYSIWYG','directory'=>'templates/admin/assets/wysiwyg','version'=>'','category'=>'editors','state'=>'schema_ready','adapter'=>'native']];
    foreach($editors['rows'] as $row) $rows[$row['id']]=$row+['category'=>'editors','adapter'=>'editor',
        'state'=>!$row['ready']?'editor_missing':(!empty($row['approved'])?'editor_ready':'editor_review')];
    if (is_dir($root)&&realpath($root)===$root) foreach(new FilesystemIterator($root,FilesystemIterator::SKIP_DOTS) as $entry) {
        $id=$entry->getFilename();$path=$entry->getPathname();
        if (isset($rows[$id])||!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/D',$id)||$entry->isLink()||!$entry->isDir()||realpath($path)!==$path) continue;
        $version='';$manifest=$path.'/package.json';
        if (is_file($manifest)&&realpath($manifest)===$manifest&&filesize($manifest)<=131072) {
            try {$m=json_decode(file_get_contents($manifest),true,32,JSON_THROW_ON_ERROR);
                if (is_string($m['version']??null)&&strlen($m['version'])<=128&&!preg_match('/[\x00-\x1f\x7f]/',$m['version'])) $version=$m['version'];
            } catch(Throwable) {}
        }
        $rows[$id]=['id'=>$id,'name'=>$id,'directory'=>'vendor/'.$id,'version'=>$version,'category'=>'module_purpose_library',
            'state'=>'admin_vendor_no_adapter','adapter'=>null];
    }
    uasort($rows,static fn($a,$b)=>strcasecmp($a['name'],$b['name'])?:strcmp($a['id'],$b['id']));
    return array_values($rows);
}
