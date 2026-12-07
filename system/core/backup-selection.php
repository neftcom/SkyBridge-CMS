<?php
require_once __DIR__.'/backup-selection-scope.php';
require_once __DIR__.'/backup-selection-tables.php';
require_once __DIR__.'/backup-selection-export.php';
require_once __DIR__.'/db.php';
require_once __DIR__.'/backup-selection-format.php';
require_once __DIR__.'/media-identity.php';
require_once __DIR__.'/backup-media.php';
require_once __DIR__.'/backup-scope-batch.php';

// Group declarations are descriptive and restricted to already verified owned
// tables. The root is a TEXT primary key; each child must reference that key.
function cms_backup_module_groups(PDO $db,string $id,array $tables,array $decl): array {
    $prefix=cms_module_prefix($id);$out=[];
    foreach($decl as $group=>$g) {
        $root=$prefix.$g['root'];$key=$g['key'];$label=$g['label'];$names=[];
        foreach($g['tables'] as $suffix) {
            $name=$prefix.$suffix;
            if (!in_array($name,$tables,true)) throw new RuntimeException('Backup group references unowned storage.');
            $info=array_column($db->query('PRAGMA table_xinfo('.cms_backup_sql_name($name).')')->fetchAll(),null,'name');
            if (strtoupper($info[$key]['type']??'')!=='TEXT'||(int)($info[$key]['hidden']??-1)!==0)
                throw new RuntimeException('Invalid backup group key column.');
            if ($name===$root) {
                if ((int)$info[$key]['pk']!==1||count(array_filter($info,static fn($c)=>(int)$c['pk']>0))!==1||
                    !isset($info[$label])||strtoupper($info[$label]['type'])!=='TEXT')
                    throw new RuntimeException('Invalid backup group root.');
            } else {
                $ok=false;foreach($db->query('PRAGMA foreign_key_list('.cms_backup_sql_name($name).')') as $fk)
                    if ($fk['table']===$root&&$fk['from']===$key&&$fk['to']===$key) $ok=true;
                if (!$ok) throw new RuntimeException('Backup group child has no root relationship.');
            }
            $names[]=$name;
        }
        $items=[];
        foreach($db->query('SELECT '.cms_backup_sql_name($key).' AS identity,'.cms_backup_sql_name($label).' AS label FROM '.cms_backup_sql_name($root).' ORDER BY identity') as $row) {
            if (!is_string($row['identity'])||$row['identity']===''||!is_string($row['label'])) throw new RuntimeException('Invalid group identity.');
            $items[hash('sha256',$row['identity'])]=['id'=>$row['identity'],'label'=>$row['label']];
        }
        $out[$group]=['key'=>$key,'tables'=>$names,'items'=>$items];
    }
    return $out;
}
// Use the same module ownership receipts that govern schema installation.
// Disabled or removed packages with retained data are still discoverable.
function cms_backup_module_inventory(PDO $db): array {
    $packages=cms_module_discovery()['packages'];$actual=cms_module_schema_objects($db);$out=[];
    $raw=cms_query($db,"SELECT payload FROM core_records WHERE space='core' AND record_key='module-state.dat'")->fetchColumn();
    $state=$raw===false?[]:json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($state)) throw new RuntimeException('Invalid module state.');
    $claimed=[];
    foreach($db->query('SELECT * FROM core_module_schema ORDER BY module_id') as $row) {
        $id=$row['module_id'];$prefix=cms_module_prefix($id);
        if ($row['table_prefix']!==$prefix) throw new RuntimeException('Invalid module ownership.');
        $owned=cms_module_owned_objects($db,$id);$tables=[];
        foreach($owned as $name=>$spec) {
            if (($actual[$name]??null)!==$spec||!str_starts_with(strtolower($name),$prefix))
                throw new RuntimeException('Module storage ownership mismatch: '.$id);
            $claimed[$name]=true;
            if ($spec['type']==='table') {$tables[]=$name;cms_backup_sql_name($name);}
        }
        // A browser binding is a credential, never a selectable backup row.
        if ($id==='ai-chat') $tables=array_values(array_diff($tables,[$prefix.'guest_sessions']));
        $p=$packages[$id]??null;$records=[];
        if ($row['storage']==='records') {
            if (!in_array($prefix.'records',$tables,true)||!in_array($prefix.'record_rows',$tables,true))
                throw new RuntimeException('Incomplete record module storage: '.$id);
            foreach(cms_query($db,'SELECT record_key FROM '.cms_backup_sql_name($prefix.'records').' WHERE space=? ORDER BY record_key',['module:'.$id]) as $r)
                $records[hash('sha256',$r['record_key'])]=$r['record_key'];
        }
        $out[$id]=['storage'=>$row['storage'],'version'=>(int)$row['version'],'tables'=>$tables,'records'=>$records,
            'deployed'=>$p!==null,'requires'=>$p['requires']??[],'uses'=>$p['uses']??[],
            'shared'=>$p['capabilities']['backup']['shared']??[],
            'groups'=>cms_backup_module_groups($db,$id,$tables,$p['capabilities']['backup']['groups']??[])];
    }
    foreach($actual as $name=>$spec)
        if (str_starts_with(strtolower($name),'mod_')&&!isset($claimed[$name]))
            throw new RuntimeException('Unregistered module object: '.$name);
    // Packages with no private storage may nevertheless contribute placements.
    foreach($packages as $id=>$p) if (!isset($out[$id]))
        $out[$id]=['storage'=>$p['storage'],'version'=>null,'tables'=>[],'records'=>[],
            'deployed'=>true,'requires'=>$p['requires'],'uses'=>$p['uses'],
            'shared'=>$p['capabilities']['backup']['shared']??[],'groups'=>[]];
    // Retained shared receipts are discoverable even after a package is removed.
    foreach(['imports'=>['core_content_import_receipts','source_key'],'delivery'=>['core_content_delivery_receipts','service']] as $group=>[$table,$column]) {
        foreach($db->query('SELECT DISTINCT '.$column.' AS id FROM '.$table) as $r) {
            $id=$r['id'];if (!isset($out[$id])) continue;
            if (!in_array($group,$out[$id]['shared'],true)) $out[$id]['shared'][]=$group;
        }
    }
    foreach($out as $id=>&$module) $module['configured_enabled']=$state[$id]??null;
    unset($module);ksort($out,SORT_STRING);return $out;
}
function cms_backup_catalog(PDO $db): array {
    $types=[];
    foreach($db->query('SELECT type_key,title FROM core_content_types ORDER BY type_key') as $t)
        $types[$t['type_key']]=['title'=>$t['title'],'sets'=>[]];
    // Include empty groups linked by a placement as well as populated groups.
    $sql="WITH RECURSIVE groups(type_key,set_key) AS (
        SELECT e.type_key,m.set_key FROM core_content_members m JOIN core_content_entries e USING(entry_id)
        UNION SELECT json_extract(config_json,'$.type'),json_extract(config_json,'$.set')
            FROM core_page_blocks WHERE module_id='@content'
        UNION SELECT g.type_key,s.parent_key FROM groups g JOIN core_content_sets s ON s.set_key=g.set_key WHERE s.parent_key IS NOT NULL
    ) SELECT g.type_key,s.set_key,s.parent_key,s.title,s.kind FROM groups g JOIN core_content_sets s USING(set_key) ORDER BY s.set_key";
    foreach($db->query($sql) as $s) if (isset($types[$s['type_key']]))
        $types[$s['type_key']]['sets'][$s['set_key']]=['title'=>$s['title'],'parent'=>$s['parent_key'],'kind'=>$s['kind']];
    $sets=[];foreach($db->query('SELECT set_key,title,parent_key,kind FROM core_content_sets ORDER BY set_key') as $s)
        $sets[$s['set_key']]=['title'=>$s['title'],'parent'=>$s['parent_key'],'kind'=>$s['kind']];
    $pages=[];foreach($db->query('SELECT uid,slug,name FROM core_pages ORDER BY slug') as $page) $pages[$page['uid']]=$page;
    return ['types'=>$types,'sets'=>$sets,'pages'=>$pages,'modules'=>cms_backup_module_inventory($db)];
}
function cms_backup_scope_validate(array $scope,array $catalog): array {
    $scope=cms_backup_scope($scope);
    foreach($scope as $item) {
        $p=cms_backup_scope_item($item);
        if ($p[0]==='content') {
            $type=$p[1]==='*'?['sets'=>$catalog['sets']]:($catalog['types'][$p[1]]??null);
            if (!$type||($p[2]!=='*'&&!isset($type['sets'][$p[2]]))) throw new DomainException('Selected structure or group no longer exists.');
        } elseif ($p[0]==='media') {
            continue;
        } elseif ($p[0]==='page') {
            if (!isset($catalog['pages'][$p[1]])) throw new DomainException('Selected page no longer exists.');
        } else {
            $error=cms_backup_module_scope_error($catalog['modules'][$p[1]]??null,$p);
            if ($error!==null) throw new DomainException($error);
        }
    }
    return $scope;
}
