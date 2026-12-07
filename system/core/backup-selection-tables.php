<?php
// Internal companion of backup-selection.php; loaded by its existing entry.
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
        $rows=[];foreach(array_keys($m['records']) as $key) $rows[]=[$id,$key];
        cms_insert_batches($db,'INSERT INTO backup_record_keys VALUES',$rows);
        $rows=[];foreach($m['groups'] as $group=>$values) foreach(array_keys($values) as $value) $rows[]=[$id,$group,$value];
        cms_insert_batches($db,'INSERT INTO backup_module_groups VALUES',$rows);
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
