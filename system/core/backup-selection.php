<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/backup-selection-format.php';
require_once __DIR__.'/media-identity.php';
require_once __DIR__.'/backup-media.php';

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
// All selection work happens on the private, verified database snapshot.
// Temp tables avoid a per-object placeholder limit and union overlapping scopes.
function cms_backup_prepare_scope(PDO $db,array $scope): array {
    $catalog=cms_backup_catalog($db);$scope=cms_backup_scope_validate($scope,$catalog);
    $db->exec('CREATE TEMP TABLE backup_types(type_key TEXT PRIMARY KEY,mask INTEGER NOT NULL);
        CREATE TEMP TABLE backup_entries(entry_id TEXT PRIMARY KEY,mask INTEGER NOT NULL);
        CREATE TEMP TABLE backup_sets(set_key TEXT PRIMARY KEY);
        CREATE TEMP TABLE backup_blocks(id INTEGER PRIMARY KEY);
        CREATE TEMP TABLE backup_pages(uid TEXT PRIMARY KEY);
        CREATE TEMP TABLE backup_page_media(uid TEXT PRIMARY KEY);
        CREATE TEMP TABLE backup_page_history(uid TEXT PRIMARY KEY);
        CREATE TEMP TABLE backup_record_keys(module_id TEXT NOT NULL,record_key TEXT NOT NULL,PRIMARY KEY(module_id,record_key));
        CREATE TEMP TABLE backup_module_groups(module_id TEXT NOT NULL,group_key TEXT NOT NULL,value TEXT NOT NULL,PRIMARY KEY(module_id,group_key,value));
        CREATE TEMP TABLE backup_media(path TEXT PRIMARY KEY,copy INTEGER NOT NULL);
        CREATE TEMP TABLE backup_media_modules(module_id TEXT PRIMARY KEY);
        CREATE TEMP TABLE backup_import_modules(module_id TEXT PRIMARY KEY);
        CREATE TEMP TABLE backup_delivery_modules(module_id TEXT PRIMARY KEY);
        CREATE TEMP TABLE backup_module_refs(module_id TEXT PRIMARY KEY);
        CREATE TEMP TABLE backup_group_sets(set_key TEXT PRIMARY KEY)');
    $modules=[];$mediaCategories=[];
    foreach($scope as $item) {
        $p=cms_backup_scope_item($item);
        if ($p[0]==='media') {$mediaCategories[]=$p[1];continue;}
        if ($p[0]==='page') {
            [, $uid,$part]=$p;
            cms_query($db,'INSERT OR IGNORE INTO backup_pages VALUES(?)',[$uid]);
            if (in_array($part,['all','placements'],true)) cms_query($db,'INSERT OR IGNORE INTO backup_blocks SELECT id FROM core_page_blocks WHERE page_uid=?',[$uid]);
            if (in_array($part,['all','media'],true)) cms_query($db,'INSERT OR IGNORE INTO backup_page_media VALUES(?)',[$uid]);
            if (in_array($part,['all','history'],true)) cms_query($db,'INSERT OR IGNORE INTO backup_page_history VALUES(?)',[$uid]);
            continue;
        }
        if ($p[0]==='module') {
            $id=$p[1];$m=$catalog['modules'][$id];
            $choice=$modules[$id]??['tables'=>[],'records'=>[],'groups'=>[],'placements'=>false,'media'=>false,'imports'=>false,'delivery'=>false];
            if ($p[2]==='all') {
                $choice['tables']=array_fill_keys($m['tables'],true);
                $choice['placements']=$choice['media']=true;
                foreach($m['shared'] as $shared) $choice[$shared]=true;
            } elseif ($p[2]==='table') $choice['tables'][$p[3]]=true;
            elseif ($p[2]==='record') $choice['records'][$m['records'][$p[3]]]=true;
            elseif ($p[2]==='group') $choice['groups'][$p[3]][$m['groups'][$p[3]]['items'][$p[4]]['id']]=true;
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
            cms_query($db,'INSERT INTO backup_entries SELECT e.entry_id,? FROM core_content_entries e WHERE e.thread_id IS NULL AND (?=\'*\' OR e.type_key=?)'.$filter.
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
            cms_query($db,'INSERT INTO backup_entries SELECT entry_id,95 FROM core_content_import_receipts WHERE source_key=? AND entry_id IS NOT NULL
                ON CONFLICT(entry_id) DO UPDATE SET mask=mask|excluded.mask',[$id]);
        }
        if ($m['delivery']) cms_query($db,'INSERT OR IGNORE INTO backup_delivery_modules VALUES(?)',[$id]);
        // A selected SQL table can reference another owned table. Export the
        // selected table only; FK descriptors and external references remain explicit.
        $m['inventory']=$inv;
    }
    unset($m);
    // Form entries and their pending contact-inbox delivery records share
    // an identity. Include the queue record without exporting the module's
    // unrelated messages, credentials, or settings.
    $contact=$catalog['modules']['contact-inbox']??null;
    if ($contact&&$contact['version']!==null&&$contact['storage']==='records') {
        $table=cms_module_prefix('contact-inbox').'records';
        if (!in_array($table,$contact['tables'],true)) throw new RuntimeException('contact-inbox: initialized delivery records storage is missing.');
        $linked=cms_query($db,'SELECT r.record_key FROM '.cms_backup_sql_name($table)." r
            JOIN backup_entries e ON r.record_key=substr(e.entry_id,3)||'.dat'
            WHERE r.space=?",['module:contact-inbox'])->fetchAll(PDO::FETCH_COLUMN);
        if ($linked) {
            $m=$modules['contact-inbox']??['tables'=>[],'records'=>[],'groups'=>[],
                'placements'=>false,'media'=>false,'imports'=>false,'delivery'=>false,'inventory'=>$contact];
            foreach($linked as $key) $m['records'][$key]=true;
            $modules['contact-inbox']=$m;
            cms_query($db,'INSERT OR IGNORE INTO backup_module_refs VALUES(?)',['contact-inbox']);
        }
    }
    // Expand only metadata dependencies. Imported objects are explicit
    // contributions; targets of ordinary object links remain external.
    $db->exec("INSERT OR IGNORE INTO backup_blocks SELECT s.block_id FROM core_site_instances i JOIN backup_blocks b ON b.id=i.block_id JOIN core_site_sections s ON s.page_uid=i.page_uid;
        INSERT OR IGNORE INTO backup_types SELECT e.type_key,0 FROM core_content_entries e JOIN backup_entries s USING(entry_id);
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
            FROM core_media_references r JOIN core_content_entries o ON o.entry_id=r.record_key
            JOIN backup_entries e ON e.entry_id=coalesce(o.thread_id,o.entry_id) AND (o.thread_id IS NULL OR e.mask&2)
            WHERE r.module_id='@content' AND r.scope_key='catalog' GROUP BY r.path
            ON CONFLICT(path) DO UPDATE SET copy=max(copy,excluded.copy);
        INSERT INTO backup_media SELECT r.path,max(CASE WHEN pm.uid IS NOT NULL THEN 1 ELSE 0 END)
            FROM core_media_references r JOIN backup_pages p ON p.uid=r.record_key AND p.uid=r.scope_key
            LEFT JOIN backup_page_media pm USING(uid) WHERE r.module_id='@page' GROUP BY r.path
            ON CONFLICT(path) DO UPDATE SET copy=max(copy,excluded.copy)");
    cms_backup_page_history_media($db);
    cms_backup_media_prepare($db,$mediaCategories);
    return ['scope'=>$scope,'modules'=>$modules];
}
function cms_backup_table_specs(): array {
    $types='type_key IN (SELECT type_key FROM backup_types)';
    $entries='entry_id IN (SELECT entry_id FROM backup_entries)';
    $mask=static fn(int $mask)=>'entry_id IN (SELECT entry_id FROM backup_entries WHERE mask&'.$mask.')';
    $replies='entry_id IN (SELECT e.entry_id FROM core_content_entries e JOIN backup_entries b ON b.entry_id=e.thread_id WHERE b.mask&2)';
    $objects=$entries.' OR '.$replies;
    $sets='set_key IN (SELECT set_key FROM backup_sets)';
    $pages='page_uid IN (SELECT uid FROM backup_pages)';
    $blocks='id IN (SELECT id FROM backup_blocks)';
    $mod='module_id IN (SELECT module_id FROM backup_module_refs)';
    return [
        'core_content_types'=>$types,'core_content_parameters'=>'parameter_key IN (SELECT parameter_key FROM core_content_fields WHERE '.$types.')','core_content_fields'=>$types,'core_content_choice_options'=>$types,
        'core_content_access'=>$types,
        'core_content_sets'=>$sets,'core_content_entries'=>$objects,'core_content_values'=>$objects,
        'core_content_choice_values'=>$objects,'core_content_links'=>$objects,'core_content_translations'=>'subject IN (SELECT entry_id FROM backup_entries UNION ALL SELECT uid FROM backup_pages)',
        'core_content_value_translations'=>$entries,'core_content_members'=>$entries,
        'core_history_snapshots'=>"(kind='material' AND subject IN (SELECT entry_id FROM backup_entries WHERE mask&4 UNION SELECT e.entry_id FROM backup_entries b CROSS JOIN core_content_entries e ON e.thread_id=b.entry_id WHERE (b.mask&6)=6)) OR (kind='page' AND subject IN (SELECT uid FROM backup_page_history)) OR (kind='translation' AND translation_page_uid IN (SELECT uid FROM backup_pages) AND
            (translation_page_uid IN (SELECT uid FROM backup_page_history) OR version=(SELECT max(h.version) FROM core_history_snapshots h WHERE h.kind='translation' AND h.subject=t.subject)))",'core_content_publications'=>$entries,
        'core_content_delivery_receipts'=>$mask(64).' OR service IN (SELECT module_id FROM backup_delivery_modules)',
        'core_content_import_receipts'=>$mask(64).' OR source_key IN (SELECT module_id FROM backup_import_modules)',
        'core_content_import_aliases'=>'EXISTS(SELECT 1 FROM core_content_import_receipts r
            WHERE (r.entry_id IN (SELECT entry_id FROM backup_entries WHERE mask&64) OR r.source_key IN (SELECT module_id FROM backup_import_modules))
                AND r.source_key=t.source_key AND r.source_identity=t.source_identity)',
        'core_pages'=>'uid IN (SELECT uid FROM backup_pages)','core_page_blocks'=>$blocks,
        'core_content_pages'=>$entries.' OR '.$pages,
        'core_content_documents'=>'subject IN (SELECT uid FROM backup_pages UNION ALL SELECT entry_id FROM core_content_entries WHERE ('.$objects.'))',
        'core_site_hosts'=>'home_uid IN (SELECT uid FROM backup_pages) OR (home_uid IS NULL AND origin IN (SELECT host_origin FROM core_site_sections WHERE block_id IN (SELECT id FROM backup_blocks)))',
        'core_site_sections'=>'block_id IN (SELECT id FROM backup_blocks)',
        'core_site_instances'=>'block_id IN (SELECT id FROM backup_blocks)',
        'core_placement_access'=>'block_id IN (SELECT id FROM backup_blocks)',
        'core_scoped_roles'=>"(scope_kind='type' AND scope_key IN (SELECT type_key FROM backup_types)) OR (scope_kind='placement' AND scope_key IN (SELECT CAST(id AS TEXT) FROM backup_blocks))",
        // Local policy and its grants are one dependency of a selected block.
        'core_scoped_role_assignments'=>"(scope_kind='type' AND scope_key IN (SELECT type_key FROM backup_types WHERE mask&32)) OR (scope_kind='placement' AND scope_key IN (SELECT CAST(id AS TEXT) FROM backup_blocks))",
        ...cms_backup_media_specs(),
        'core_media_claims'=>'path IN (SELECT path FROM backup_media)',
        'core_media_references'=>"path IN (SELECT path FROM backup_media) AND ((module_id='@content' AND scope_key='catalog' AND record_key IN (SELECT entry_id FROM core_content_entries WHERE ($objects))) OR (module_id='@page' AND scope_key=record_key AND record_key IN (SELECT uid FROM backup_pages)) OR module_id IN (SELECT module_id FROM backup_media_modules))",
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
    $order=match($table) {
        'core_content_entries'=>' ORDER BY t.thread_id IS NOT NULL,t.reply_no,t.entry_id',
        'core_workspace_nodes'=>' ORDER BY (SELECT position FROM backup_media_nodes n WHERE n.node_id=t.node_id)',
        'core_file_payload_chunks'=>' ORDER BY t.sha256,t.ordinal',
        'core_workspace_versions'=>' ORDER BY t.node_id,t.version',default=>''
    };
    $q=cms_query($db,'SELECT '.$values.','.$types.' FROM '.$name.' t WHERE '.$where.$order,$args);$count=0;$width=count($cols);
    while (($r=$q->fetch(PDO::FETCH_NUM))!==false) {
        $row=[];
        foreach($cols as $i=>$col) $row[$col]=match($r[$width+$i]) {
            'blob'=>['base64'=>base64_encode($r[$i])],'integer'=>(int)$r[$i],
            'real'=>(float)$r[$i],'null'=>null,default=>$r[$i]
        };
        cms_history_backup_validate_row($table,$row);
        cms_backup_stream_write($out,['kind'=>'row','table'=>$table,'row'=>$row]);++$count;
    }
    return ['count'=>$count,'owner'=>$owner,'schema_sha256'=>hash('sha256',$schema),'columns'=>$cols,
        'foreign_keys'=>$db->query('PRAGMA foreign_key_list('.$name.')')->fetchAll()];
}
// Registered record storage groups include both the record header and its rows;
// metadata tables with record_key are filtered in the same way. Definitions
// without a record_key are dependencies of those logical groups.
function cms_backup_module_queries(PDO $db,array $modules,array &$queries): array {
    $metadata=[];
    foreach($modules as $id=>$m) {
        $inv=$m['inventory'];$metadata[$id]=array_diff_key($inv,['records'=>true,'groups'=>true])+['selected_records'=>array_keys($m['records']),
            'selected_groups'=>array_map('array_keys',$m['groups']),
            'selected_tables'=>array_keys($m['tables']),'placements'=>$m['placements'],'media'=>$m['media'],
            'imports'=>$m['imports'],'delivery'=>$m['delivery']];
        foreach(array_keys($m['records']) as $key) cms_query($db,'INSERT INTO backup_record_keys VALUES(?,?)',[$id,$key]);
        foreach($m['groups'] as $group=>$values) foreach(array_keys($values) as $value)
            cms_query($db,'INSERT INTO backup_module_groups VALUES(?,?,?)',[$id,$group,$value]);
        foreach($inv['tables'] as $table) {
            $whole=isset($m['tables'][$table]);$parts=[];$args=[];
            if (!$whole&&$m['records']) {
                $cols=$db->query('PRAGMA table_xinfo('.cms_backup_sql_name($table).')')->fetchAll();
                $names=array_column($cols,'name');
                if (in_array('record_key',$names,true)) {
                    $part='record_key IN (SELECT record_key FROM backup_record_keys WHERE module_id=?)';$args[]=$id;
                    if (in_array('space',$names,true)) {$part.=' AND space=?';$args[]='module:'.$id;}
                    $parts[]='('.$part.')';
                } elseif (isset($m['records']['list.dat'])) $whole=true;
            }
            if (!$whole) foreach($m['groups'] as $group=>$values) {
                $g=$inv['groups'][$group];
                if (!in_array($table,$g['tables'],true)) continue;
                $parts[]=cms_backup_sql_name($g['key']).' IN (SELECT value FROM backup_module_groups WHERE module_id=? AND group_key=?)';
                $args[]=$id;$args[]=$group;
            }
            if (!$whole&&!$parts) continue;
            $where=$whole?'1':implode(' OR ',$parts);if ($whole) $args=[];
            $queries[$table]=[$where,$args,$id];
        }
    }
    return $metadata;
}
// Every SQL foreign key is checked against the selected parent rows. This
// covers extension schemas as well as future core relationships.
function cms_backup_external_keys(PDO $db,$out,array $queries,array $tables): int {
    $count=0;
    foreach($tables as $source=>$spec) {
        if (!$spec['count']) continue;
        [$where,$args]=$queries[$source];$groups=[];
        foreach($spec['foreign_keys'] as $fk) $groups[(int)$fk['id']][]=$fk;
        foreach($groups as $fks) {
            $target=$fks[0]['table'];$targetName=cms_backup_sql_name($target);
            usort($fks,static fn($a,$b)=>(int)$a['seq']<=>(int)$b['seq']);
            $pk=[];
            if ($fks[0]['to']===null) {
                foreach($db->query('PRAGMA table_xinfo('.$targetName.')') as $column) if ((int)$column['pk']) $pk[(int)$column['pk']-1]=$column['name'];
            }
            $columns=[];$check=[];$join=[];
            foreach($fks as $fk) {
                $from='t.'.cms_backup_sql_name($fk['from']);$to=$fk['to']??($pk[(int)$fk['seq']]??throw new RuntimeException('Missing parent key.'));
                $quoted=cms_backup_sql_name($to);
                $columns[]=$from.' AS '.$quoted;$check[]=$from.' IS NOT NULL';$join[]='parent.'.$quoted.'='.$from;
            }
            $sql='SELECT DISTINCT '.implode(',',$columns).' FROM '.cms_backup_sql_name($source).' t WHERE ('.$where.') AND '.implode(' AND ',$check);
            $params=$args;
            if (isset($queries[$target])) {
                [$parentWhere,$parentArgs]=$queries[$target];
                $sql.=' AND NOT EXISTS(SELECT 1 FROM (SELECT * FROM '.$targetName.' t WHERE '.$parentWhere.') parent WHERE '.implode(' AND ',$join).')';
                $params=[...$params,...$parentArgs];
            }
            foreach(cms_query($db,$sql,$params) as $key) {
                foreach($key as &$value) if (is_string($value)&&!preg_match('//u',$value)) $value=['base64'=>base64_encode($value)];
                unset($value);
                $external=['kind'=>'external','source'=>$source,'target'=>$target,'key'=>$key];
                if (cms_backup_identity_table($target))
                    $external['identity']=cms_backup_external_identity($db,$target,$key)??throw new RuntimeException('Missing external account or group identity.');
                cms_backup_stream_write($out,$external);++$count;
            }
        }
    }
    return $count;
}
function cms_backup_export_selection(PDO $db,$out,array $scope): array {
    $plan=cms_backup_prepare_scope($db,$scope);$tables=[];$queries=[];
    foreach(cms_backup_table_specs() as $table=>$where)
        $queries[$table]=[$where,[],str_starts_with($table,'core_module_')?'@modules':'@content'];
    $modules=cms_backup_module_queries($db,$plan['modules'],$queries);
    // Include only typed chat scopes of selected authenticated conversations.
    // Site/project groups and unrelated chats never enter this archive.
    if (isset($queries['mod_ai_chat__conversations'])) {
        [$where,$args]=$queries['mod_ai_chat__conversations'];
        $scope="kind='chat' AND group_id IN (SELECT chat_id FROM mod_ai_chat__conversations t WHERE domain='member' AND ($where))";
        $queries['core_group_records']=[$scope,$args,'@chat'];
        $queries['core_group_memberships']=[$scope,$args,'@chat'];
    }
    foreach($queries as $table=>[$where,$args,$owner])
        $tables[$table]=cms_backup_emit_table($db,$out,$table,$where,$args,$owner);
    $external=cms_backup_external_keys($db,$out,$queries,$tables);
    $contactTable=cms_module_prefix('contact-inbox').'records';
    if (isset($queries[$contactTable])) {
        [$where,$args]=$queries[$contactTable];
        // Selecting a queue without its original must explicitly name the
        // missing canonical entry; historical unrelated records do not match.
        $sql='SELECT e.entry_id,t.record_key FROM '.cms_backup_sql_name($contactTable)." t
            JOIN core_content_entries e ON t.record_key=substr(e.entry_id,3)||'.dat'
            WHERE ($where) AND t.space='module:contact-inbox'
            AND e.entry_id NOT IN (SELECT entry_id FROM backup_entries)";
        foreach(cms_query($db,$sql,$args) as $row) {
            cms_backup_stream_write($out,['kind'=>'external','source'=>$contactTable,
                'target'=>'core_content_entries','key'=>$row]);++$external;
        }
    }
    // Non-FK relationships include delivery tombstones and references to
    // selected files whose actual bytes were intentionally not requested.
    foreach([
        ['core_content_delivery_receipts','core_content_entries','SELECT DISTINCT entry_id AS id FROM core_content_delivery_receipts WHERE (entry_id IN (SELECT entry_id FROM backup_entries WHERE mask&64) OR service IN (SELECT module_id FROM backup_delivery_modules)) AND entry_id NOT IN (SELECT entry_id FROM backup_entries)'],
        ['core_media_references','media','SELECT path FROM backup_media WHERE copy=0']
    ] as [$source,$target,$sql]) foreach($db->query($sql) as $row) {
        cms_backup_stream_write($out,['kind'=>'external','source'=>$source,'target'=>$target,'key'=>$row]);++$external;
    }
    require_once __DIR__.'/content-feed-format.php';
    foreach($db->query("SELECT b.id,b.module_id,b.config_json FROM core_page_blocks b JOIN backup_blocks s USING(id)") as $row) {
        if ($row['module_id']!=='@content') {
            if (!isset($modules[$row['module_id']])) {
                cms_backup_stream_write($out,['kind'=>'external','source'=>'core_page_blocks','target'=>'module','key'=>['module_id'=>$row['module_id'],'block_id'=>(int)$row['id']]]);++$external;
            }
            continue;
        }
        $c=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        if (($c['view']??'')==='form'&&($c['form_action']??'')==='deliver') {
            $delivery=$modules['contact-inbox']??null;
            $settings=$delivery&&(in_array($contactTable,$delivery['selected_tables'],true)||
                in_array('settings.dat',$delivery['selected_records'],true));
            if (!$settings) {
                cms_backup_stream_write($out,['kind'=>'external','source'=>'core_page_blocks',
                    'target'=>'module','key'=>['module_id'=>'contact-inbox','record_key'=>'settings.dat','block_id'=>(int)$row['id']]]);++$external;
            }
        }
        foreach(['entry','pin'] as $key) if (!empty($c[$key])&&
            cms_query($db,'SELECT 1 FROM backup_entries WHERE entry_id=?',[$c[$key]])->fetchColumn()===false) {
            cms_backup_stream_write($out,['kind'=>'external','source'=>'core_page_blocks','target'=>'core_content_entries','key'=>['entry_id'=>$c[$key],'block_id'=>(int)$row['id'],'field'=>$key]]);++$external;
        }
        foreach(cms_content_feed_source_ids($c['feed_sources']??'') as $id)
            if (cms_query($db,'SELECT 1 FROM backup_blocks WHERE id=?',[$id])->fetchColumn()===false) {
                cms_backup_stream_write($out,['kind'=>'external','source'=>'core_page_blocks','target'=>'core_page_blocks','key'=>['id'=>$id,'block_id'=>(int)$row['id']]]);++$external;
            }
    }
    return ['scope'=>$plan['scope'],'schema'=>(int)$db->query('PRAGMA user_version')->fetchColumn(),
        'tables'=>$tables,'modules'=>$modules,'external_count'=>$external];
}
