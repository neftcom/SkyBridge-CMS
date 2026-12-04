<?php
// The reader returns one authorized model for each requested group; preserve
// request order and do not keep results beyond this plan.
function cms_nav_group_plan(array $groups,callable $read): array {
    if (!$groups) return [];
    $models=$read(array_values(array_unique($groups,SORT_STRING)));
    $out=[];
    foreach($groups as $group) {
        if (!isset($models[$group])) throw new LogicException('Missing navigation projection.');
        $out[]=$models[$group];
    }
    return $out;
}
// Only links already authorized by the reader are used to form the tree.
function cms_nav_tree(array $links,array $options): array {
    $items=[];$children=[];$current=null;
    foreach ($links as $i=>$link) {
        $id=$link['id']??(-2-$i);$items[$id]=$link;
        if ($link['current']) $current=$id;
    }
    foreach ($items as $id=>$item) {
        $parent=$options['parents'][$id]??0;
        $children[isset($items[$parent])?$parent:0][]=$id;
    }
    $trail=[];$id=$current;
    while ($id!==null&&isset($items[$id])&&!isset($trail[$id])) {
        $trail[$id]=true;$id=$options['parents'][$id]??null;
    }
    $roots=$children[0]??[];$path=array_reverse(array_keys($trail));
    $levels=$roots?[$roots]:[];
    foreach ($path as $ancestor) if (!empty($children[$ancestor])) $levels[]=$children[$ancestor];
    $branch=count($path)>1?[array_slice($path,-2)]:($roots?[$roots]:[]);
    if ($current!==null&&!empty($children[$current])) $branch[]=$children[$current];
    return compact('items','children','current','trail','levels','branch');
}
