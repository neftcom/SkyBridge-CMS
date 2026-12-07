<?php
require_once __DIR__.'/module-store.php';
require_once __DIR__.'/navigation.php';

// Internal read-only audit projection. No new physical or logical storage.
// A source is emitted once, from the same DB snapshot as the media index.
function cms_inventory_logical_path(string $site,string $space,string $key): string {
    $path=$site.'/data/'.cms_store_relative($space,$key);
    $a=cms_store_address($path);
    if ($a===null||$a['site']!==$site||$a['space']!==$space||$a['key']!==$key)
        throw new RuntimeException('Invalid logical inventory identity.');
    cms_store_assert_clean($a);
    return $path;
}
// Two ordered cursors per record table, never two SQL reads per source.
// Merge the heads and their ordered children; each head payload is read once.
// Both SQL identifiers and the filter are derived exclusively from trusted
// core/module identities. Never load a private or assistant-state payload.
function cms_inventory_record_items(PDOStatement $children,array|false &$item,array $head): iterable {
    while($item!==false&&$item['space']===$head['space']&&$item['record_key']===$head['record_key']) {
        $current=$item;$item=$children->fetch();yield $current;
    }
}
function cms_inventory_record_table(PDO $db,string $site,?string $module=null): iterable {
    if (!$db->inTransaction()) throw new LogicException('Record inventory snapshot required.');
    $prefix=$module===null?'core_':cms_module_prefix($module);
    $filter=$module===null?"r.space<>'private'":"r.space=?";
    $args=$module===null?[]:['module:'.$module];
    if ($module==='telegram') $filter.=" AND r.record_key<>'assistant-state.json'";
    $heads=cms_query($db,'SELECT r.space,r.record_key,r.format,r.payload FROM '.$prefix.'records r WHERE '.$filter.' ORDER BY r.space,r.record_key',$args);
    $children=cms_query($db,'SELECT i.space,i.record_key,i.item_id,i.fields_json FROM '.$prefix.'record_rows i JOIN '.$prefix.'records r USING(space,record_key) WHERE '.$filter." AND r.format IN ('rows','digest') ORDER BY i.space,i.record_key,i.position",$args);
    try {
        $item=$children->fetch();
        foreach($heads as $head) {
            if ($module===null&&!in_array($head['space'],['core','drafts'],true)) throw new RuntimeException('Unexpected core record namespace.');
            $path=cms_inventory_logical_path($site,$head['space'],$head['record_key']);
            // Drain exactly this logical record, never another owner's rows.
            // The common renderer preserves rows/digest bytes and validation.
            yield $path=>cms_store_render_record($head,cms_inventory_record_items($children,$item,$head));
        }
        if ($item!==false) throw new RuntimeException('Inconsistent record inventory.');
    } finally {$heads->closeCursor();$children->closeCursor();}
}
function cms_inventory_navigation(string $site,?PDO $db): iterable {
    $groups=$db?$db->query('SELECT * FROM core_navigation_groups ORDER BY side,position,group_id')->fetchAll():[['group_id'=>'gorizont','kind'=>'links','side'=>'top','title'=>'','position'=>0,'content'=>'','revision'=>1]];
    foreach(['left','right'] as $side) yield cms_inventory_logical_path($site,'navigation',$side.'_bloks.dat')=>cms_nav_record_side($groups,$side);
    foreach(array_chunk($groups,400) as $batch) {
        $ids=[];foreach($batch as $g) if ($g['kind']==='links') $ids[]=$g['group_id'];
        $links=cms_nav_links_many($db,$ids);
        foreach($batch as $g) if ($g['kind']!=='module') {
            $key=($g['kind']==='links'?'links_':'html_').$g['group_id'].'.dat';
            yield cms_inventory_logical_path($site,'navigation',$key)=>cms_nav_record_group($g,$links[$g['group_id']]??[]);
        }
    }
}
function cms_inventory_records(string $site,?PDO $db): iterable {
    if ($db!==null&&!$db->inTransaction()) throw new LogicException('Record inventory snapshot required.');
    cms_page_assert_clean($site);
    // Bound pages have no document of their own. Retain the scalar editor
    // projection (empty document); scan actual material documents below.
    $pages=$db?$db->query('SELECT slug,document_subject,body_json FROM core_page_document_rows ORDER BY position,uid'):[['slug'=>cms_page_seed()['slug'],'document_subject'=>cms_page_seed()['uid'],'body_json'=>cms_page_seed()['body_json']]];
    foreach($pages as $page) {
        $raw=$page['document_subject']===null?cms_content_page_empty_body():$page['body_json'];
        if (!is_string($raw)) throw new RuntimeException('Page document missing.');
        yield cms_inventory_logical_path($site,'pages','page_'.$page['slug'].'.dat')=>$raw;
    }
    yield from cms_inventory_navigation($site,$db);
    if (!$db) return;
    yield from cms_inventory_record_table($db,$site);
    foreach($db->query('SELECT kind,subject,version,snapshot FROM core_history_snapshots ORDER BY '.cms_history_order_sql($db)) as $row) {
        $row['version']=cms_history_row_version($row['kind'],$row['version']);
        $key=cms_history_key($row['kind'],$row['subject'],$row['version']);
        cms_history_decode($row['kind'],$row['subject'],$row['version'],$row['snapshot']);
        yield cms_inventory_logical_path($site,'history',$key)=>$row['snapshot'];
    }
    // Include retained records of disabled or removed modules. A damaged
    // installed package is an audit error, never a reason to discard records.
    foreach($db->query("SELECT * FROM core_module_schema WHERE storage='records' ORDER BY module_id")->fetchAll() as $m) {
        $id=$m['module_id'];
        if (cms_module_prefix($id)!==$m['table_prefix']) throw new RuntimeException('Invalid module ownership.');
        if (isset(cms_module_discovery()['packages'][$id])) cms_module_runtime_check($db,cms_module_package($id),$m);
        yield from cms_inventory_record_table($db,$site,$id);
    }
    // The durable claims/reference index is not sufficient for a destructive
    // audit if a writer was interrupted or data is stale. Read live material
    // bodies, translations and stored values directly, without granting access.
    // Labels are diagnostic identities only, not physical files or public URLs.
    foreach($db->query('SELECT entry_id,title,summary,body,component_json FROM core_material_document_rows ORDER BY entry_id') as $row) {
        $base=$site.'/data/@material/'.$row['entry_id'];
        yield $base.'/body'=>$row['body'];
        yield $base.'/metadata'=>json_encode([$row['title'],$row['summary'],$row['component_json']],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }
    foreach($db->query('SELECT subject,locale,body,title,summary FROM core_content_translations ORDER BY subject,locale') as $row)
        yield $site.'/data/@translation/'.$row['subject'].'/'.$row['locale']=>json_encode([$row['title'],$row['summary'],$row['body']],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    foreach($db->query('SELECT entry_id,field_key,value FROM core_content_values ORDER BY entry_id,field_key') as $row)
        yield $site.'/data/@material/'.$row['entry_id'].'/value/'.$row['field_key']=>$row['value'];
    foreach($db->query('SELECT entry_id,field_key,locale,value FROM core_content_value_translations ORDER BY entry_id,field_key,locale') as $row)
        yield $site.'/data/@material/'.$row['entry_id'].'/value/'.$row['field_key'].'/'.$row['locale']=>$row['value'];
}
