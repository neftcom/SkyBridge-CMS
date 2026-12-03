<?php
// The deployment owns this inventory. Candidate discovery is metadata-only,
// never an implicit installation, license approval or runtime qualification.
function cms_vendor_candidates(): array {
    return [
        'phpmailer'=>['name'=>'PHPMailer','category'=>'admin_vendor_mail','target'=>'','adapter'=>null],
        'video.js'=>['name'=>'Video.js','category'=>'admin_vendor_player','target'=>'10.x','adapter'=>null],
        'photoswipe'=>['name'=>'PhotoSwipe','category'=>'admin_vendor_photo','target'=>'','adapter'=>null],
        'highlight.js'=>['name'=>'Highlight.js','category'=>'admin_vendor_highlight','target'=>'','adapter'=>null],
        'sortablejs'=>['name'=>'SortableJS','category'=>'admin_vendor_sortable','target'=>'','adapter'=>null],
    ];
}
function cms_vendor_local_metadata(string $path): array {
    $out=['present'=>false,'version'=>''];
    if (!is_dir($path)||is_link($path)||realpath($path)!==$path) return $out;
    $out['present']=true;
    foreach(['package.json','composer.json'] as $name) {
        $manifest=$path.'/'.$name;
        if (!is_file($manifest)||is_link($manifest)||realpath($manifest)!==$manifest||filesize($manifest)>131072) continue;
        try {
            $m=json_decode(file_get_contents($manifest),true,32,JSON_THROW_ON_ERROR);
            $v=$m['version']??null;
            if (is_string($v)&&strlen($v)<=128&&!preg_match('/[\x00-\x1f\x7f]/',$v)) {$out['version']=$v;break;}
        } catch(Throwable) {}
    }
    return $out;
}
function cms_vendor_apps(array $editors,?string $root=null): array {
    $root??=dirname(__DIR__,2).'/vendor';
    $rows=[];
    // Exact real-package acceptance is distinct from an API-family adapter
    // and from the owner's authorization of a local file fingerprint.
    // No real vendor binary has a completed qualification receipt yet.
    foreach($editors['rows'] as $row) {
        $local=cms_vendor_local_metadata($root.'/'.$row['id']);
        $rows[$row['id']]=array_replace($row,[
            'category'=>'editors','adapter'=>'editor','target'=>(string)$row['major'].'.x',
            'qualified_version'=>'','version'=>$row['version']!==''?$row['version']:$local['version'],
            'state'=>!$row['ready']?'editor_missing':(!empty($row['approved'])?'editor_ready':'editor_review')
        ]);
    }
    foreach(cms_vendor_candidates() as $id=>$spec) {
        $local=cms_vendor_local_metadata($root.'/'.$id);
        $rows[$id]=$spec+['id'=>$id,'directory'=>'vendor/'.$id,'version'=>$local['version'],
            'qualified_version'=>'','state'=>$local['present']?'admin_vendor_no_adapter':'admin_vendor_candidate'];
    }
    if (is_dir($root)&&realpath($root)===$root) foreach(new FilesystemIterator($root,FilesystemIterator::SKIP_DOTS) as $entry) {
        $id=$entry->getFilename();$path=$entry->getPathname();
        if ($id==='native'||isset($rows[$id])||!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/D',$id)) continue;
        $local=cms_vendor_local_metadata($path);
        if (!$local['present']) continue;
        $rows[$id]=['id'=>$id,'name'=>$id,'directory'=>'vendor/'.$id,'version'=>$local['version'],
            'target'=>'','qualified_version'=>'','category'=>'module_purpose_library',
            'state'=>'admin_vendor_no_adapter','adapter'=>null];
    }
    uasort($rows,static fn($a,$b)=>strcasecmp($a['name'],$b['name'])?:strcmp($a['id'],$b['id']));
    return array_values($rows);
}
