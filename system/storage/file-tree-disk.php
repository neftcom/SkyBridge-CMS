<?php
require_once __DIR__.'/file-tree.php';
require_once __DIR__.'/file-disk.php';
require_once __DIR__.'/file-identity.php';

// A physical locator is internal. Do not derive authority or a public ID from
// the inode, path or this projection. No filesystem operation follows links.
function cms_file_disk_tree_node(string $path,?string $parent=null): ?array {
    clearstatcache(true,$path);
    if (is_link($path)||realpath($path)!==$path) return null;
    $stat=@stat($path);
    if (!$stat) return null;
    $kind=match($stat['mode']&0170000) {0040000=>'folder',0100000=>'file',default=>null};
    if ($kind===null||$stat['size']<0) return null;
    return ['node_id'=>$path,'parent_id'=>$parent,'name'=>basename($path),'kind'=>$kind,'deleted_at'=>null,
        'bytes'=>$kind==='folder'?0:$stat['size'],'modified'=>$stat['mtime'],'mode'=>$stat['mode']&0777];
}
function cms_file_disk_children(string $directory,bool $strict=true,?callable $include=null): iterable {
    if (!cms_file_disk_directory($directory)) throw new RuntimeException('File tree directory unavailable.');
    foreach(new FilesystemIterator($directory,FilesystemIterator::SKIP_DOTS) as $entry) {
        $name=$entry->getFilename();
        // Excluded service paths are not traversed. Strict callers reject
        // every unexpected link or special object in the selected tree.
        if ($include!==null&&!$include($name)) continue;
        $node=cms_file_disk_tree_node($entry->getPathname(),$directory);
        if ($node===null) {
            if ($strict) throw new RuntimeException('Invalid object in file tree.');
            continue;
        }
        yield $node;
    }
}
function cms_file_disk_walk(string $root,bool $strict=true,?callable $include=null,bool $childrenFirst=false): iterable {
    $node=cms_file_disk_tree_node($root);
    if ($node===null) throw new RuntimeException('File tree root unavailable.');
    yield from cms_file_tree_walk($node,static fn(array $n)=>cms_file_disk_children($n['node_id'],$strict,$include),$childrenFirst);
}
function cms_file_disk_lineage(string $root,string $path): ?array {
    $relative=cms_file_relative_to_root($root,$path,true);
    $rows=[];$current=$root;$parent=null;
    foreach(['',...($relative===''?[]:explode('/',$relative))] as $part) {
        if ($part!=='') {$parent=$current;$current.='/'.$part;}
        $row=cms_file_disk_tree_node($current,$parent);
        if ($row===null) return null;
        $rows[]=$row;
    }
    return cms_file_tree_lineage($rows,$path);
}
