<?php
// Internal common tree contract. Backend locators are opaque here; a tree
// result is not proof of the caller's authority to read or change a resource.
function cms_file_tree_key(?string $id): string {return $id===null?'root':'id:'.$id;}
function cms_file_tree_node_check(array $node,bool $virtual=false): void {
    if (!is_string($node['node_id']??null)||!array_key_exists('parent_id',$node)||
        ($node['parent_id']!==null&&!is_string($node['parent_id']))||
        !in_array($node['kind']??null,['folder','file'],true)||!is_string($node['name']??null)||
        !array_key_exists('deleted_at',$node)||($node['deleted_at']!==null&&(!is_int($node['deleted_at'])||$node['deleted_at']<0)))
        throw new RuntimeException('Invalid file tree node.');
    if ($virtual) {
        if ($node['node_id']!==''||$node['parent_id']!==null||$node['name']!==''||$node['kind']!=='folder'||$node['deleted_at']!==null)
            throw new RuntimeException('Invalid virtual file root.');
    } elseif ($node['node_id']===''||$node['name']===''||in_array($node['name'],['.','..'],true)||str_contains($node['name'],'/')||str_contains($node['name'],"\0"))
        throw new RuntimeException('Invalid file tree identity or name.');
}
// Check the complete, unordered ancestor projection, including the selected
// node. Missing links, extra rows and cycles are corruption, not ACL roots.
function cms_file_tree_lineage(iterable $rows,string $leaf,bool $allowDeleted=false): array {
    $index=[];
    foreach($rows as $node) {
        cms_file_tree_node_check($node);
        $key=cms_file_tree_key($node['node_id']);
        if (isset($index[$key])) throw new RuntimeException('Duplicate file tree identity.');
        $index[$key]=$node;
    }
    $key=cms_file_tree_key($leaf);
    if (!isset($index[$key])) throw new DomainException('File resource unavailable.');
    $trail=[];$seen=[];$id=$leaf;
    while ($id!==null) {
        $key=cms_file_tree_key($id);
        if (isset($seen[$key])||!isset($index[$key])) throw new RuntimeException('Invalid file ancestry.');
        $seen[$key]=true;$node=$index[$key];
        if (($id!==$leaf&&($node['kind']!=='folder'||$node['deleted_at']!==null))||
            ($id===$leaf&&!$allowDeleted&&$node['deleted_at']!==null)) throw new DomainException('File resource unavailable.');
        $trail[]=$node;$id=$node['parent_id'];
    }
    if (count($seen)!==count($index)) throw new RuntimeException('Unrelated file ancestry rows.');
    return array_reverse($trail);
}
// The same traversal consumes disk children or a set-wise relational query.
// A stack of iterators avoids recursive PHP calls and N+1 SQL queries. The
// root is included; a synthetic root is permitted only for a forest.
function cms_file_tree_walk(array $root,callable $children,bool $childrenFirst=false,bool $paths=false): iterable {
    cms_file_tree_node_check($root,($root['node_id']??null)==='');
    $frame=static fn(array $node,int $depth,string $label,string $scope)=>['node'=>$node,'depth'=>$depth,'label'=>$label,'scope'=>$scope,'iterator'=>null,'entered'=>false];
    $stack=[$frame($root,0,'',$root['node_id'])];$seen=[];
    while ($stack) {
        $i=array_key_last($stack);$current=&$stack[$i];$node=$current['node'];
        if (!$current['entered']) {
            $key=cms_file_tree_key($node['node_id']);
            if (isset($seen[$key])) throw new RuntimeException('Repeated or cyclic file tree identity.');
            $seen[$key]=true;$current['entered']=true;
            if (!$childrenFirst) yield array_replace($node,['tree_depth'=>$current['depth'],'tree_path'=>$current['label'],'tree_scope'=>$current['scope']]);
            if ($node['kind']==='folder') $current['iterator']=(static function()use($children,$node){yield from $children($node);})();
        }
        $it=$current['iterator'];
        if ($it!==null&&$it->valid()) {
            $child=$it->current();cms_file_tree_node_check($child);
            $expected=$node['node_id']===''?null:$node['node_id'];
            if ($child['parent_id']!==$expected) throw new RuntimeException('Invalid file tree parent.');
            $depth=$current['depth']+1;$label=$paths?($current['label']===''?'':$current['label'].'/').$child['name']:'';
            $scope=$node['node_id']===''?$child['node_id']:$current['scope'];
            $it->next();unset($current);$stack[]=$frame($child,$depth,$label,$scope);continue;
        }
        if ($childrenFirst) yield array_replace($node,['tree_depth'=>$current['depth'],'tree_path'=>$current['label'],'tree_scope'=>$current['scope']]);
        unset($current);array_pop($stack);
    }
}
// Materialize a complete relational subtree or forest before mutation. The
// supplied SQL selects the authorized snapshot's structural rows, not bytes.
function cms_file_tree_from_rows(iterable $rows,?string $root=null,bool $childrenFirst=false,bool $paths=false): array {
    $index=[];$byParent=[];
    foreach($rows as $node) {
        cms_file_tree_node_check($node);$key=cms_file_tree_key($node['node_id']);
        if (isset($index[$key])) throw new RuntimeException('Duplicate file tree identity.');
        $index[$key]=$node;$byParent[cms_file_tree_key($node['parent_id'])][]=$node;
    }
    $start=$root===null?['node_id'=>'','parent_id'=>null,'name'=>'','kind'=>'folder','deleted_at'=>null]:($index[cms_file_tree_key($root)]??throw new RuntimeException('Missing file subtree root.'));
    $out=[];
    foreach(cms_file_tree_walk($start,static fn(array $node)=>$byParent[cms_file_tree_key($node['node_id']===''?null:$node['node_id'])]??[],$childrenFirst,$paths) as $node)
        if ($node['node_id']!=='') $out[]=$node;
    if (count($out)!==count($index)) throw new RuntimeException('Unreachable file tree rows.');
    return $out;
}
// A batch must not contain the same resource twice or an ancestor and its
// descendant. This works for either opaque SQL IDs or physical locators.
function cms_file_tree_assert_selection(array $trails): void {
    $selected=[];
    foreach($trails as $trail) {
        if (!$trail) throw new RuntimeException('Empty file selection lineage.');
        $key=cms_file_tree_key($trail[array_key_last($trail)]['node_id']);
        if (isset($selected[$key])) throw new DomainException('Duplicate selected resource.');
        $selected[$key]=true;
    }
    foreach($trails as $trail) {
        array_pop($trail);
        foreach($trail as $node) if (isset($selected[cms_file_tree_key($node['node_id'])])) throw new DomainException('Overlapping selected resources.');
    }
}
