<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/backup-selection-format.php';
require_once __DIR__.'/media-identity.php';

// Use the same module ownership receipts that govern schema installation.
// Disabled or removed packages with retained data are still discoverable.
function cms_backup_module_inventory(PDO $db): array {
    $packages=cms_module_discovery()['packages'];$actual=cms_module_schema_objects($db);$out=[];
    foreach($db->query('SELECT * FROM core_module_schema ORDER BY module_id') as $row) {
        $id=$row['module_id'];$prefix=cms_module_prefix($id);
        if ($row['table_prefix']!==$prefix) throw new RuntimeException('Invalid module ownership.');
        $owned=cms_module_owned_objects($db,$id);$tables=[];
        foreach($owned as $name=>$spec) {
            if (($actual[$name]??null)!==$spec||!str_starts_with(strtolower($name),$prefix))
                throw new RuntimeException('Module storage ownership mismatch: '.$id);
            if ($spec['type']==='table') {$tables[]=$name;cms_backup_sql_name($name);}
        }
        foreach($actual as $name=>$spec) if (str_starts_with(strtolower($name),$prefix)&&!isset($owned[$name]))
            throw new RuntimeException('Unregistered module object: '.$name);
        $p=$packages[$id]??null;$records=[];
        if ($row['storage']==='records') {
            if (!in_array($prefix.'records',$tables,true)||!in_array($prefix.'record_rows',$tables,true))
                throw new RuntimeException('Incomplete record module storage.');
            foreach(cms_query($db,'SELECT record_key FROM '.cms_backup_sql_name($prefix.'records').' WHERE space=? ORDER BY record_key',['module:'.$id]) as $r)
                $records[hash('sha256',$r['record_key'])]=$r['record_key'];
        }
        $out[$id]=['storage'=>$row['storage'],'version'=>(int)$row['version'],'tables'=>$tables,'records'=>$records,
            'deployed'=>$p!==null,'requires'=>$p['requires']??[],'uses'=>$p['uses']??[],
            'shared'=>$p['capabilities']['backup']['shared']??[]];
    }
    // Packages with no private storage may nevertheless contribute placements.
    foreach($packages as $id=>$p) if (!isset($out[$id]))
        $out[$id]=['storage'=>$p['storage'],'version'=>null,'tables'=>[],'records'=>[],
            'deployed'=>true,'requires'=>$p['requires'],'uses'=>$p['uses'],
            'shared'=>$p['capabilities']['backup']['shared']??[]];
    // Retained shared receipts are discoverable even after a package is removed.
    foreach(['imports'=>['core_content_import_receipts','source_key'],'delivery'=>['core_content_delivery_receipts','service']] as $group=>[$table,$column]) {
        foreach($db->query('SELECT DISTINCT '.$column.' AS id FROM '.$table) as $r) {
            $id=$r['id'];if (!isset($out[$id])) continue;
            if (!in_array($group,$out[$id]['shared'],true)) $out[$id]['shared'][]=$group;
        }
    }
    ksort($out,SORT_STRING);return $out;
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
    return ['types'=>$types,'sets'=>$sets,'modules'=>cms_backup_module_inventory($db)];
}
function cms_backup_scope_validate(array $scope,array $catalog): array {
    $scope=cms_backup_scope($scope);
    foreach($scope as $item) {
        $p=cms_backup_scope_item($item);
        if ($p[0]==='content') {
            $type=$p[1]==='*'?['sets'=>$catalog['sets']]:($catalog['types'][$p[1]]??null);
            if (!$type||($p[2]!=='*'&&!isset($type['sets'][$p[2]]))) throw new DomainException('Selected structure or group no longer exists.');
        } else {
            $m=$catalog['modules'][$p[1]]??null;
            if (!$m||($p[2]==='record'&&!isset($m['records'][$p[3]]))||
                ($p[2]==='table'&&!in_array($p[3],$m['tables'],true))||
                (in_array($p[2],['imports','delivery'],true)&&!in_array($p[2],$m['shared'],true)))
                throw new DomainException('Selected module group no longer exists.');
        }
    }
    return $scope;
}
// All selection work happens on the private, verified database snapshot.
// Temp tables avoid a per-object placeholder limit and union overlapping scopes.
function cms_backup_prepare_scope(PDO $db,array $scope): array {
    $catalog=cms_backup_catalog($db);$scope=cms_backup_scope_validate($scope,$catalog);
    $db->exec('CREATE TEMP TABLE backup_types(type_key TEXT PRIMARY KEY,mask INTEGER NOT NULL);
        CREATE TEMP TABLE backup_entries(entry_id TEXT PRIMARY KEY,mask INTEGER NOT NULL);
        CREATE TEMP TABLE backup_sets(set_key TEXT PRIMARY KEY);
        CREATE TEMP TABLE backup_blocks(id INTEGER PRIMARY KEY);
        CREATE TEMP TABLE backup_pages(uid TEXT PRIMARY KEY);
        CREATE TEMP TABLE backup_media(path TEXT PRIMARY KEY,copy INTEGER NOT NULL);
        CREATE TEMP TABLE backup_media_modules(module_id TEXT PRIMARY KEY);
        CREATE TEMP TABLE backup_import_modules(module_id TEXT PRIMARY KEY);
        CREATE TEMP TABLE backup_delivery_modules(module_id TEXT PRIMARY KEY);
        CREATE TEMP TABLE backup_module_refs(module_id TEXT PRIMARY KEY);
        CREATE TEMP TABLE backup_group_sets(set_key TEXT PRIMARY KEY)');
    $modules=[];
    foreach($scope as $item) {
        $p=cms_backup_scope_item($item);
        if ($p[0]==='module') {
            $id=$p[1];$m=$catalog['modules'][$id];
            $choice=$modules[$id]??['tables'=>[],'records'=>[],'placements'=>false,'media'=>false,'imports'=>false,'delivery'=>false];
            if ($p[2]==='all') {
                $choice['tables']=array_fill_keys($m['tables'],true);
                $choice['placements']=$choice['media']=true;
                foreach($m['shared'] as $shared) $choice[$shared]=true;
            } elseif ($p[2]==='table') $choice['tables'][$p[3]]=true;
            elseif ($p[2]==='record') $choice['records'][$m['records'][$p[3]]]=true;
            elseif (in_array($p[2],['placements','media','imports','delivery'],true)) $choice[$p[2]]=true;
            $modules[$id]=$choice;continue;
        }
        [, $type,$set,$part]=$p;$mask=cms_backup_content_parts()[$part];
        // Access assignments are type-wide, not a side effect of selecting a catalog.
        if ($set!=='*') $mask&=~32;
        if ($type!=='*') cms_query($db,'INSERT INTO backup_types VALUES(?,?) ON CONFLICT(type_key) DO UPDATE SET mask=mask|excluded.mask',[$type,$mask]);
        $db->exec('DELETE FROM backup_group_sets');
        if ($set!=='*') {
            cms_query($db,'INSERT INTO backup_group_sets WITH RECURSIVE tree(key) AS (
                SELECT set_key FROM core_content_sets WHERE set_key=?
                UNION SELECT s.set_key FROM core_content_sets s JOIN tree t ON s.parent_key=t.key
            ) SELECT key FROM tree',[$set]);
            $db->exec('INSERT OR IGNORE INTO backup_sets SELECT set_key FROM backup_group_sets');
        }
        if ($mask&1) {
            $filter=$set==='*'?'':' AND EXISTS(SELECT 1 FROM core_content_members m JOIN backup_group_sets g USING(set_key) WHERE m.entry_id=e.entry_id)';
            cms_query($db,'INSERT INTO backup_entries SELECT e.entry_id,? FROM core_content_entries e WHERE (?=\'*\' OR e.type_key=?)'.$filter.
                ' ON CONFLICT(entry_id) DO UPDATE SET mask=mask|excluded.mask',[$mask,$type,$type]);
        }
        if ($mask&16) {
            $filter=$set==='*'?'':" AND json_extract(b.config_json,'$.set') IN (SELECT set_key FROM backup_group_sets)";
            cms_query($db,"INSERT OR IGNORE INTO backup_blocks SELECT b.id FROM core_page_blocks b
                WHERE b.module_id='@content' AND (?='*' OR json_extract(b.config_json,'$.type')=?)".$filter,[$type,$type]);
        }
    }
    foreach($modules as $id=>&$m) {
        $inv=$catalog['modules'][$id];
        cms_query($db,'INSERT OR IGNORE INTO backup_module_refs VALUES(?)',[$id]);
        if ($m['placements']) {
            cms_query($db,'INSERT OR IGNORE INTO backup_blocks SELECT id FROM core_page_blocks WHERE module_id=?',[$id]);
            cms_query($db,'INSERT OR IGNORE INTO backup_pages SELECT page_uid FROM core_page_blocks WHERE module_id=?',[$id]);
        }
        if ($m['media']) {
            cms_query($db,'INSERT OR IGNORE INTO backup_media_modules VALUES(?)',[$id]);
            cms_query($db,'INSERT INTO backup_media SELECT path,1 FROM core_media_references WHERE module_id=?
                ON CONFLICT(path) DO UPDATE SET copy=1',[$id]);
        }
        if ($m['imports']) {
            cms_query($db,'INSERT OR IGNORE INTO backup_import_modules VALUES(?)',[$id]);
            cms_query($db,'INSERT INTO backup_entries SELECT entry_id,65 FROM core_content_import_receipts WHERE source_key=? AND entry_id IS NOT NULL
                ON CONFLICT(entry_id) DO UPDATE SET mask=mask|excluded.mask',[$id]);
        }
        if ($m['delivery']) cms_query($db,'INSERT OR IGNORE INTO backup_delivery_modules VALUES(?)',[$id]);
        // A selected SQL table can reference another owned table. Export the
        // selected table only; FK descriptors and external references remain explicit.
        $m['inventory']=$inv;
    }
    unset($m);
    // Expand only metadata dependencies. Imported objects are explicit
    // contributions; targets of ordinary object links remain external.
    $db->exec("INSERT OR IGNORE INTO backup_types SELECT e.type_key,0 FROM core_content_entries e JOIN backup_entries s USING(entry_id);
        INSERT OR IGNORE INTO backup_types SELECT DISTINCT t.type_key,0 FROM core_content_types t
            JOIN core_page_blocks b ON json_extract(b.config_json,'$.type')=t.type_key JOIN backup_blocks s USING(id);
        INSERT OR IGNORE INTO backup_types WITH RECURSIVE deps(type_key) AS (
            SELECT type_key FROM backup_types
            UNION SELECT f.target_type FROM core_content_fields f JOIN deps d USING(type_key) WHERE f.target_type IS NOT NULL
        ) SELECT type_key,0 FROM deps;
        INSERT OR IGNORE INTO backup_sets SELECT m.set_key FROM core_content_members m JOIN backup_entries e USING(entry_id);
        INSERT OR IGNORE INTO backup_sets SELECT s.set_key FROM core_content_sets s
            JOIN core_page_blocks b ON json_extract(b.config_json,'$.set')=s.set_key JOIN backup_blocks x USING(id);
        INSERT OR IGNORE INTO backup_sets WITH RECURSIVE ancestors(set_key) AS (
            SELECT set_key FROM backup_sets UNION SELECT s.parent_key FROM core_content_sets s JOIN ancestors a USING(set_key) WHERE s.parent_key IS NOT NULL
        ) SELECT set_key FROM ancestors;
        INSERT OR IGNORE INTO backup_pages SELECT b.page_uid FROM core_page_blocks b JOIN backup_blocks s USING(id);
        INSERT OR IGNORE INTO backup_pages SELECT p.page_uid FROM core_content_pages p JOIN backup_entries e USING(entry_id) WHERE e.mask&16;
        INSERT INTO backup_media SELECT r.path,max(CASE WHEN e.mask&8 THEN 1 ELSE 0 END)
            FROM core_media_references r JOIN backup_entries e ON e.entry_id=r.record_key
            WHERE r.module_id='@content' AND r.scope_key='catalog' GROUP BY r.path
            ON CONFLICT(path) DO UPDATE SET copy=max(copy,excluded.copy)");
    return ['scope'=>$scope,'modules'=>$modules];
}
function cms_backup_table_specs(): array {
    $types='type_key IN (SELECT type_key FROM backup_types)';
    $entries='entry_id IN (SELECT entry_id FROM backup_entries)';
    $mask=static fn(int $mask)=>'entry_id IN (SELECT entry_id FROM backup_entries WHERE mask&'.$mask.')';
    $sets='set_key IN (SELECT set_key FROM backup_sets)';
    $pages='page_uid IN (SELECT uid FROM backup_pages)';
    $blocks='id IN (SELECT id FROM backup_blocks)';
    $mod='module_id IN (SELECT module_id FROM backup_module_refs)';
    return [
        'core_content_types'=>$types,'core_content_fields'=>$types,'core_content_choice_options'=>$types,
        'core_content_access'=>$types,'core_content_roles'=>$types,
        'core_content_account_roles'=>'type_key IN (SELECT type_key FROM backup_types WHERE mask&32)',
        'core_content_group_roles'=>'type_key IN (SELECT type_key FROM backup_types WHERE mask&32)',
        'core_content_sets'=>$sets,'core_content_entries'=>$entries,'core_content_values'=>$entries,
        'core_content_choice_values'=>$entries,'core_content_links'=>$entries,'core_content_translations'=>$entries,
        'core_content_value_translations'=>$entries,'core_content_members'=>$entries,
        'core_content_comments'=>$mask(2),'core_content_history'=>$mask(4),'core_content_publications'=>$entries,
        'core_content_delivery_receipts'=>$mask(64).' OR service IN (SELECT module_id FROM backup_delivery_modules)',
        'core_content_import_receipts'=>$mask(64).' OR source_key IN (SELECT module_id FROM backup_import_modules)',
        'core_content_import_aliases'=>'EXISTS(SELECT 1 FROM core_content_import_receipts r
            WHERE (r.entry_id IN (SELECT entry_id FROM backup_entries WHERE mask&64) OR r.source_key IN (SELECT module_id FROM backup_import_modules))
                AND r.source_key=t.source_key AND r.source_identity=t.source_identity)',
        'core_pages'=>'uid IN (SELECT uid FROM backup_pages)','core_page_translations'=>$pages,'core_page_blocks'=>$blocks,
        'core_content_pages'=>$entries.' OR '.$pages,
        'core_site_sections'=>'block_id IN (SELECT id FROM backup_blocks)',
        'core_site_hosts'=>'home_uid IN (SELECT uid FROM backup_pages)',
        'core_media_claims'=>'path IN (SELECT path FROM backup_media)',
        'core_media_references'=>"path IN (SELECT path FROM backup_media) AND ((module_id='@content' AND scope_key='catalog' AND record_key IN (SELECT entry_id FROM backup_entries)) OR module_id IN (SELECT module_id FROM backup_media_modules))",
        'core_module_schema'=>$mod,'core_module_migrations'=>$mod,'core_module_objects'=>$mod
    ];
}
// Export an owned table with a fixed, bound predicate. Preserve BLOB types
// even when the bytes happen to be valid UTF-8. Never emit executable DDL.
function cms_backup_emit_table(PDO $db,$out,string $table,string $where,array $args,string $owner): array {
    $name=cms_backup_sql_name($table);
    $schema=cms_query($db,"SELECT sql FROM sqlite_schema WHERE type='table' AND name=?",[$table])->fetchColumn();
    if (!is_string($schema)) throw new RuntimeException('Missing backup table.');
    $cols=[];$quoted=[];
    foreach($db->query('PRAGMA table_xinfo('.$name.')') as $c) if ((int)$c['hidden']===0) {
        $cols[]=$c['name'];$quoted[]=cms_backup_sql_name($c['name']);
    }
    if (!$cols) throw new RuntimeException('No exportable table columns.');
    $values=implode(',',array_map(static fn($v)=>'t.'.$v,$quoted));
    $types=implode(',',array_map(static fn($v)=>'typeof(t.'.$v.')',$quoted));
    $q=cms_query($db,'SELECT '.$values.','.$types.' FROM '.$name.' t WHERE '.$where,$args);$count=0;$width=count($cols);
    while (($r=$q->fetch(PDO::FETCH_NUM))!==false) {
        $row=[];
        foreach($cols as $i=>$col) $row[$col]=match($r[$width+$i]) {
            'blob'=>['base64'=>base64_encode($r[$i])],'integer'=>(int)$r[$i],
            'real'=>(float)$r[$i],'null'=>null,default=>$r[$i]
        };
        cms_backup_stream_write($out,['kind'=>'row','table'=>$table,'row'=>$row]);++$count;
    }
    return ['count'=>$count,'owner'=>$owner,'schema_sha256'=>hash('sha256',$schema),'columns'=>$cols,
        'foreign_keys'=>$db->query('PRAGMA foreign_key_list('.$name.')')->fetchAll()];
}
// Registered record storage groups include both the record header and its rows;
// metadata tables with record_key are filtered in the same way. Definitions
// without a record_key are dependencies of those logical groups.
function cms_backup_emit_modules(PDO $db,$out,array $modules,array &$tables): array {
    $metadata=[];
    foreach($modules as $id=>$m) {
        $inv=$m['inventory'];$metadata[$id]=array_diff_key($inv,['records'=>true])+['selected_records'=>array_keys($m['records']),
            'selected_tables'=>array_keys($m['tables']),'placements'=>$m['placements'],'media'=>$m['media'],
            'imports'=>$m['imports'],'delivery'=>$m['delivery']];
        $db->exec('CREATE TEMP TABLE IF NOT EXISTS backup_record_keys(record_key TEXT PRIMARY KEY); DELETE FROM backup_record_keys');
        foreach(array_keys($m['records']) as $key) cms_query($db,'INSERT INTO backup_record_keys VALUES(?)',[$key]);
        foreach($inv['tables'] as $table) {
            $whole=isset($m['tables'][$table]);
            if (!$whole&&!$m['records']) continue;
            $cols=$db->query('PRAGMA table_xinfo('.cms_backup_sql_name($table).')')->fetchAll();
            $names=array_column($cols,'name');$where='1';$args=[];
            if (!$whole&&in_array('record_key',$names,true)) {
                $where='record_key IN (SELECT record_key FROM backup_record_keys)';
                if (in_array('space',$names,true)) {$where.=' AND space=?';$args[]='module:'.$id;}
            }
            $tables[$table]=cms_backup_emit_table($db,$out,$table,$where,$args,$id);
        }
    }
    return $metadata;
}
function cms_backup_export_selection(PDO $db,$out,array $scope): array {
    $plan=cms_backup_prepare_scope($db,$scope);$tables=[];
    foreach(cms_backup_table_specs() as $table=>$where)
        $tables[$table]=cms_backup_emit_table($db,$out,$table,$where,[],str_starts_with($table,'core_module_')?'@modules':'@content');
    $modules=cms_backup_emit_modules($db,$out,$plan['modules'],$tables);
    // Exact cross-record and identity dependencies, without exporting accounts.
    $external=0;
    foreach([
        ['core_content_links','core_content_entries','SELECT DISTINCT target_id AS id FROM core_content_links WHERE entry_id IN (SELECT entry_id FROM backup_entries) AND target_id NOT IN (SELECT entry_id FROM backup_entries)'],
        ['core_content_entries','core_accounts','SELECT DISTINCT author_id AS id FROM core_content_entries WHERE entry_id IN (SELECT entry_id FROM backup_entries) AND author_id IS NOT NULL'],
        ['core_content_comments','core_accounts','SELECT DISTINCT author_id AS id FROM core_content_comments WHERE entry_id IN (SELECT entry_id FROM backup_entries WHERE mask&2) AND author_id IS NOT NULL'],
        ['core_content_account_roles','core_accounts','SELECT DISTINCT account_id AS id FROM core_content_account_roles WHERE type_key IN (SELECT type_key FROM backup_types WHERE mask&32)'],
        ['core_content_group_roles','core_groups','SELECT DISTINCT group_id AS id FROM core_content_group_roles WHERE type_key IN (SELECT type_key FROM backup_types WHERE mask&32)'],
        ['core_content_pages','core_pages','SELECT page_uid AS id FROM core_content_pages WHERE entry_id IN (SELECT entry_id FROM backup_entries) AND page_uid NOT IN (SELECT uid FROM backup_pages)'],
        ['core_content_pages','core_content_entries','SELECT entry_id AS id FROM core_content_pages WHERE page_uid IN (SELECT uid FROM backup_pages) AND entry_id NOT IN (SELECT entry_id FROM backup_entries)'],
        ['core_content_delivery_receipts','core_content_entries','SELECT DISTINCT entry_id AS id FROM core_content_delivery_receipts WHERE service IN (SELECT module_id FROM backup_delivery_modules) AND entry_id NOT IN (SELECT entry_id FROM backup_entries)'],
        ['core_media_references','media','SELECT path FROM backup_media WHERE copy=0']
    ] as [$source,$target,$sql]) foreach($db->query($sql) as $row) {
        cms_backup_stream_write($out,['kind'=>'external','source'=>$source,'target'=>$target,'key'=>$row]);++$external;
    }
    return ['scope'=>$plan['scope'],'schema'=>(int)$db->query('PRAGMA user_version')->fetchColumn(),
        'tables'=>$tables,'modules'=>$modules,'external_count'=>$external];
}
