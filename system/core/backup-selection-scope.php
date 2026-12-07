<?php
// Internal companion of backup-selection.php; loaded by its existing entry.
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
        CREATE TEMP TABLE backup_module_refs(module_id TEXT PRIMARY KEY)');
    $modules=[];$mediaCategories=[];$pages=[];$choices=[];
    foreach($scope as $item) {
        $p=cms_backup_scope_item($item);
        if ($p[0]==='media') {$mediaCategories[]=$p[1];continue;}
        if ($p[0]==='page') {
            [, $uid,$part]=$p;
            $pages[$uid]=($pages[$uid]??0)|match($part) {'all'=>7,'placements'=>1,'media'=>2,'history'=>4,'definition'=>0};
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
        $choices[$type][$set]=($choices[$type][$set]??0)|$mask;
    }
    cms_backup_seed_choices($db,$pages,$choices);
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
    // A logical record named by a canonical material ID belongs to that
    // material's linked data. This applies to every owned records namespace,
    // including detached receivers whose manifest is no longer installed.
    foreach($catalog['modules'] as $id=>$inventory) {
        if ($inventory['version']===null||$inventory['storage']!=='records') continue;
        $table=cms_module_prefix($id).'records';
        if (!in_array($table,$inventory['tables'],true)) throw new RuntimeException($id.': initialized record storage is missing.');
        $linked=cms_query($db,'SELECT r.record_key FROM '.cms_backup_sql_name($table)." r
            JOIN backup_entries e ON r.record_key=substr(e.entry_id,3)||'.dat'
            WHERE r.space=?",['module:'.$id])->fetchAll(PDO::FETCH_COLUMN);
        if (!$linked) continue;
        $m=$modules[$id]??['tables'=>[],'records'=>[],'groups'=>[],
            'placements'=>false,'media'=>false,'imports'=>false,'delivery'=>false,'inventory'=>$inventory];
        foreach($linked as $key) $m['records'][$key]=true;
        $modules[$id]=$m;
        cms_query($db,'INSERT OR IGNORE INTO backup_module_refs VALUES(?)',[$id]);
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
    return ['scope'=>$scope,'modules'=>$modules,'intake_providers'=>array_keys(array_filter(cms_module_discovery()['packages'],
        static fn($p)=>($p['intake_provider']??null)===1))];
}
