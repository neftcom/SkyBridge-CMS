<?php
// Internal companion of backup-selection.php; loaded by its existing entry.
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
            $identity=cms_backup_identity_table($target);$keys=[];
            $emit=static function(array $keys) use($db,$out,$source,$target,$identity,&$count): void {
                $proofs=$identity?cms_backup_external_identities($db,$target,$keys):[];
                foreach($keys as $slot=>$key) {
                    $external=['kind'=>'external','source'=>$source,'target'=>$target,'key'=>$key];
                    if ($identity) $external['identity']=$proofs[$slot]??throw new RuntimeException('Missing external account or group identity.');
                    cms_backup_stream_write($out,$external);++$count;
                }
            };
            foreach(cms_query($db,$sql,$params) as $key) {
                foreach($key as &$value) if (is_string($value)&&!preg_match('//u',$value)) $value=['base64'=>base64_encode($value)];
                unset($value);
                // Only identity keys need batching; generic external keys
                // keep the existing streaming path (they may contain blobs).
                if (!$identity) {$emit([$key]);continue;}
                $keys[]=$key;
                if (count($keys)===128) {$emit($keys);$keys=[];}
            }
            if ($keys) $emit($keys);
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
    foreach($modules as $id=>$module) {
        if ($module['storage']!=='records') continue;
        $table=cms_module_prefix($id).'records';
        if (!isset($queries[$table])) continue;
        [$where,$args]=$queries[$table];
        // A selected linked record without its original explicitly names
        // that canonical material. Preserve detached receiver ownership too.
        $sql='SELECT e.entry_id,t.record_key FROM '.cms_backup_sql_name($table)." t
            JOIN core_content_entries e ON t.record_key=substr(e.entry_id,3)||'.dat'
            WHERE ($where) AND t.space=?
            AND e.entry_id NOT IN (SELECT entry_id FROM backup_entries)";
        foreach(cms_query($db,$sql,[...$args,'module:'.$id]) as $row) {
            cms_backup_stream_write($out,['kind'=>'external','source'=>$table,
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
    $db->exec('CREATE TEMP TABLE backup_block_refs(block_id INTEGER NOT NULL,field TEXT NOT NULL,target TEXT NOT NULL,PRIMARY KEY(block_id,field,target)) WITHOUT ROWID');
    $references=[];
    foreach($db->query("SELECT b.id,b.module_id,b.config_json FROM core_page_blocks b JOIN backup_blocks s USING(id)") as $row) {
        if ($row['module_id']!=='@content') {
            if (!isset($modules[$row['module_id']])) {
                cms_backup_stream_write($out,['kind'=>'external','source'=>'core_page_blocks','target'=>'module','key'=>['module_id'=>$row['module_id'],'block_id'=>(int)$row['id']]]);++$external;
            }
            continue;
        }
        $c=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        if (($c['view']??'')==='form'&&($c['form_action']??'')==='deliver') {
            // The form config names a channel, never a module. Report the
            // separately owned settings of registered receivers, if omitted.
            foreach($plan['intake_providers'] as $receiver) {
                $delivery=$modules[$receiver]??null;$table=cms_module_prefix($receiver).'records';
                $settings=$delivery&&(in_array($table,$delivery['selected_tables'],true)||
                    in_array('settings.dat',$delivery['selected_records'],true));
                if (!$settings) {
                    cms_backup_stream_write($out,['kind'=>'external','source'=>'core_page_blocks',
                        'target'=>'module','key'=>['module_id'=>$receiver,'record_key'=>'settings.dat','block_id'=>(int)$row['id']]]);++$external;
                }
            }
        }
        foreach(['entry','pin'] as $key) if (!empty($c[$key])) {
            if (!is_string($c[$key])) throw new RuntimeException('Invalid placement entry identity.');
            $references[]=[(int)$row['id'],$key,$c[$key]];
        }
        foreach(cms_content_feed_source_ids($c['feed_sources']??'') as $id) $references[]=[(int)$row['id'],'feed',(string)$id];
        if (count($references)>=200) {cms_backup_block_reference_batch($db,$references);$references=[];}
    }
    cms_backup_block_reference_batch($db,$references);
    $external+=cms_backup_emit_block_references($db,$out);
    $db->exec('DROP TABLE backup_block_refs');
    return ['scope'=>$plan['scope'],'schema'=>(int)$db->query('PRAGMA user_version')->fetchColumn(),
        'tables'=>$tables,'modules'=>$modules,'external_count'=>$external];
}
