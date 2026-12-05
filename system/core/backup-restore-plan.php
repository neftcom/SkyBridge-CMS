<?php
require_once __DIR__.'/backup-selection-format.php';
require_once __DIR__.'/db.php';
require_once __DIR__.'/backup-restore-batch.php';

// Preview only. No SQL from the archive is evaluated, no row is modified,
// no credential is copied from the target into the report.
function cms_backup_restore_table(PDO $db,string $table,array $spec): ?array {
    $q=cms_query($db,"SELECT sql FROM sqlite_schema WHERE type='table' AND name=?",[$table]);
    $sql=$q->fetchColumn();
    if (!is_string($sql)||!hash_equals($spec['schema_sha256'],hash('sha256',$sql))) return null;
    if (!in_array($table,cms_backup_core_tables(),true)) {
        $owner=$spec['owner'];
        if (!isset(cms_module_owned_objects($db,$owner)[$table])) return null;
    }
    $name=cms_backup_sql_name($table);$columns=[];$primary=[];
    foreach($db->query('PRAGMA table_xinfo('.$name.')') as $c) if ((int)$c['hidden']===0) {
        $columns[]=$c['name'];
        if ((int)$c['pk']) $primary[(int)$c['pk']]=$c['name'];
    }
    if ($columns!==$spec['columns']||!$primary) return null;
    ksort($primary,SORT_NUMERIC);
    return ['columns'=>$columns,'primary'=>array_values($primary)];
}
function cms_backup_restore_bind(PDOStatement $stmt,int $position,$value): void {
    if (is_array($value)) {
        if (array_keys($value)!==['base64']||!is_string($value['base64'])||($bytes=base64_decode($value['base64'],true))===false||
            base64_encode($bytes)!==$value['base64']) throw new RuntimeException('Invalid binary value.');
        $stmt->bindValue($position,$bytes,PDO::PARAM_LOB);
    } elseif (is_int($value)) $stmt->bindValue($position,$value,PDO::PARAM_INT);
    elseif ($value===null) $stmt->bindValue($position,null,PDO::PARAM_NULL);
    elseif (is_string($value)||is_float($value)) $stmt->bindValue($position,(string)$value,PDO::PARAM_STR);
    else throw new RuntimeException('Unsupported backup value.');
}
function cms_backup_restore_validate_row(string $table,array $info,array $row): void {
    if (array_keys($row)!==$info['columns']) throw new RuntimeException('Unexpected backup columns.');
    if (in_array($table,['core_group_records','core_group_memberships'],true)&&($row['kind']??null)!=='chat')
        throw new DomainException('Only chat scopes can be restored by a module selection.');
    foreach($info['primary'] as $key) if ($row[$key]===null) throw new RuntimeException('Missing primary key.');
}
function cms_backup_restore_row(PDO $db,string $table,array $info,array $row,?PDOStatement $lookup=null): string {
    cms_backup_restore_validate_row($table,$info,$row);
    $q=$lookup??cms_backup_restore_lookup($db,$table,$info);
    foreach($info['primary'] as $i=>$key) cms_backup_restore_bind($q,$i+1,$row[$key]);
    $q->execute();$actual=$q->fetch(PDO::FETCH_NUM);$q->closeCursor();
    return cms_backup_restore_compare($db,$table,$info,$row,$actual);
}
function cms_backup_restore_compare(PDO $db,string $table,array $info,array $row,array|false $actual): string {
    if ($actual===false) {
        // An older translation cannot resurrect a deleted or superseded
        // destination revision. The history high-water mark is backup data.
        if ($table==='core_content_translations'&&strlen($row['subject'])===32) {
            $subject=cms_history_translation_subject($row['subject'],$row['locale']);
            $head=cms_history_revision_head($db,'translation',$subject);
            if ($head>(int)$row['revision']) return 'conflict';
            if ($head===(int)$row['revision']&&$head>0) {
                $saved=cms_history_decode('translation',$subject,$head,cms_history_read_raw($db,'translation',$subject,$head));
                if ($saved['fields']===null||array_diff_assoc($saved['fields'],array_intersect_key($row,array_fill_keys(['title','summary','body'],true)))) return 'conflict';
            }
        }
        // A publication also has a unique entry identity independent of seq.
        if ($table==='core_content_publications'&&cms_query($db,
            'SELECT 1 FROM core_content_publications WHERE entry_id=?',[$row['entry_id']])->fetchColumn()!==false) return 'conflict';
        if ($table==='core_content_entries'&&isset($row['reply_no'])&&cms_query($db,
            'SELECT 1 FROM core_content_entries WHERE reply_no=?',[$row['reply_no']])->fetchColumn()!==false) return 'conflict';
        return 'absent';
    }
    $n=count($info['columns']);
    foreach($info['columns'] as $i=>$key) {
        // Receipt timestamps describe preparation of the destination schema.
        // Ownership, versions and migration hashes must still match exactly.
        if (($table==='core_module_schema'&&$key==='updated_at')||
            ($table==='core_module_migrations'&&$key==='applied_at')) continue;
        $v=match($actual[$n+$i]) {
            'blob'=>['base64'=>base64_encode($actual[$i])],
            'integer'=>(int)$actual[$i],'real'=>(float)$actual[$i],'null'=>null,default=>$actual[$i]
        };
        if ($v!==$row[$key]) return 'conflict';
    }
    return 'identical';
}
function cms_backup_restore_dependency(PDO $db,array $r,string $site): bool {
    $key=$r['key'];$target=$r['target'];
    if ($target==='media') {
        $relative=cms_file_url_relative($key['path']??null,'/files/','media-public');
        return cms_media_record_by_address($db,$relative)!==null;
    }
    if ($target==='module') {
        $id=$key['module_id']??null;
        if (!is_string($id)||!isset(cms_module_discovery()['packages'][$id])) return false;
        if (!isset($key['record_key'])) return true;
        $row=cms_module_installed($db,$id);
        $table=cms_module_prefix($id).'records';
        return $row&&$row['storage']==='records'&&isset(cms_module_owned_objects($db,$id)[$table])&&
            cms_query($db,'SELECT 1 FROM '.cms_backup_sql_name($table).' WHERE space=? AND record_key=?',['module:'.$id,$key['record_key']])->fetchColumn()!==false;
    }
    if (cms_backup_identity_table($target)) {
        $digest=cms_backup_external_identity($db,$target,$key);
        return $digest!==null&&is_string($r['identity']??null)&&hash_equals($digest,$r['identity']);
    }
    // Resolve only actual target tables and their declared columns.
    // External dependency keys are existence checks, not permission grants.
    if (!is_string($target)||!$key) return false;
    $actual=cms_query($db,"SELECT 1 FROM sqlite_schema WHERE type='table' AND name=?",[$target])->fetchColumn();
    if ($actual===false) return false;
    $name=cms_backup_sql_name($target);
    $columns=array_column($db->query('PRAGMA table_xinfo('.$name.')')->fetchAll(),'name');
    if ($r['source']==='core_page_blocks') unset($key['block_id'],$key['field']);
    if ($target==='core_content_entries'&&isset($key['record_key'])&&preg_match('/^mod_[a-z0-9_]+__records$/D',$r['source'])) {
        if (!is_string($key['entry_id']??null)||!preg_match('/^c-[a-f0-9]{32}$/D',$key['entry_id'])||
            $key['record_key']!==substr($key['entry_id'],2).'.dat') return false;
        unset($key['record_key']);
    }
    if (array_keys($key)===['id']&&$target==='core_content_entries') $key=['entry_id'=>$key['id']];
    if (!$key||array_diff(array_keys($key),$columns)) return false;
    $where=implode(' AND ',array_map(static fn($v)=>cms_backup_sql_name($v).' IS ?',array_keys($key)));
    $q=$db->prepare('SELECT 1 FROM '.$name.' WHERE '.$where.' LIMIT 1');
    foreach(array_values($key) as $i=>$value) cms_backup_restore_bind($q,$i+1,$value);
    $q->execute();return $q->fetchColumn()!==false;
}
function cms_backup_restore_preview(PDO $db,$stream,array $manifest,string $site): array {
    // The same extracted stream is reused after insertion; verify from byte zero.
    if (!rewind($stream)) throw new RuntimeException('Selection preview requires a seekable verified stream.');
    $verified=cms_backup_stream_verify($stream,$manifest);
    if (!rewind($stream)) throw new RuntimeException('Selection preview requires a seekable verified stream.');
    $report=['schema_matches'=>(int)$db->query('PRAGMA user_version')->fetchColumn()===$manifest['schema'],
        'tables'=>[],'incompatible_tables'=>0,'absent'=>0,'identical'=>0,'conflict'=>0,'incompatible'=>0,'dependencies_present'=>0,'dependencies_missing'=>0,
        'missing_attachments'=>$manifest['missing_media_count'],'archive_attachments'=>$verified['archive_attachments'],'attachment_conflicts'=>0,'issues'=>[]];
    if (!$report['schema_matches']) $report['issues'][]=['kind'=>'schema-version','action'=>'prepare-compatible-schema'];
    $infos=[];
    foreach($manifest['tables'] as $table=>$spec) {
        $infos[$table]=cms_backup_restore_table($db,$table,$spec);
        if ($infos[$table]===null) {
            ++$report['incompatible_tables'];$report['issues'][]=['table'=>$table,'kind'=>'schema','action'=>'prepare-compatible-schema'];
        }
        $report['tables'][$table]=['absent'=>0,'identical'=>0,'conflict'=>0,'incompatible'=>0];
    }
    foreach(cms_backup_restore_batches($stream) as $records) {
        $r=$records[0];$states=[];
        if ($r['kind']==='row') {
            $table=$r['table'];$info=$infos[$table];
            $states=$info===null?array_fill(0,count($records),'incompatible'):
                cms_backup_restore_states($db,$table,$info,array_column($records,'row'));
        } elseif ($r['kind']==='external'&&cms_backup_identity_table($r['target'])) {
            $digests=cms_backup_external_identities($db,$r['target'],array_column($records,'key'));
            foreach($records as $slot=>$record)
                $states[$slot]=$digests[$slot]!==null&&hash_equals($digests[$slot],$record['identity']);
        }
        foreach($records as $slot=>$r) {
        if ($r['kind']==='row') {
            $table=$r['table'];$info=$infos[$table];$state=$states[$slot];
            ++$report[$state];++$report['tables'][$table][$state];
            if ($state==='conflict'||($state==='absent'&&str_starts_with($table,'core_module_'))||
                ($state==='absent'&&$table==='mod_ai_chat__guest_sessions')) {
                $key=array_intersect_key($r['row'],array_fill_keys($info['primary'],true));
                $report['issues'][]=['table'=>$table,'kind'=>$state==='conflict'?'row-conflict':'protected-row',
                    'key_sha256'=>hash('sha256',json_encode($key,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRESERVE_ZERO_FRACTION)),
                    'action'=>'review-identity-and-preserve-target'];
            }
        } elseif ($r['kind']==='external') {
            $state=($states[$slot]??cms_backup_restore_dependency($db,$r,$site))?'dependencies_present':'dependencies_missing';
            ++$report[$state];
            if ($state==='dependencies_missing') $report['issues'][]=['table'=>$r['source'],'target'=>$r['target'],'kind'=>'dependency',
                'key_sha256'=>hash('sha256',json_encode($r['key'],JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION)),'action'=>cms_backup_identity_table($r['target'])?'review-account-or-group-identity':'restore-dependency-first'];
        } elseif ($r['kind']==='missing_media') {
            $report['issues'][]=['kind'=>'missing-media','path'=>$r['path'],'action'=>'recover-original-file'];
        }
        }
    }
    $report['ready_for_merge_review']=$report['schema_matches']&&!$report['conflict']&&!$report['incompatible_tables']&&!$report['incompatible']&&
        !$report['dependencies_missing']&&!$report['missing_attachments']&&!$report['attachment_conflicts']&&!$report['issues'];
    return $report;
}

// Only a verified private staging database is passed here. No replace/upsert
// semantics: a differing row, protected identity or unique collision aborts.
function cms_backup_restore_insert(PDO $db,$stream,array $manifest): int {
    if (!$db->inTransaction()) throw new LogicException('Restore transaction required.');
    if (!rewind($stream)) throw new RuntimeException('Selection stream unavailable.');
    cms_backup_stream_verify($stream,$manifest);rewind($stream);
    $db->exec('PRAGMA defer_foreign_keys=ON');
    $db->exec('CREATE TEMP TABLE restore_seen(table_name TEXT,key_hash TEXT,PRIMARY KEY(table_name,key_hash)) WITHOUT ROWID');
    // Track only markers generated by triggers for entries inserted here.
    // Never change a pre-existing publication, even for the same entry.
    $db->exec('CREATE TEMP TABLE restore_publications(entry_id TEXT PRIMARY KEY) WITHOUT ROWID');
    $publicationSequence=(int)$db->query("SELECT coalesce((SELECT seq FROM sqlite_sequence WHERE name='core_content_publications'),0)")->fetchColumn();
    $generated=false;$infos=[];$inserted=0;$archivedFolders=[];$translationScopes=[];
    foreach($manifest['tables'] as $table=>$spec) {
        $infos[$table]=cms_backup_restore_table($db,$table,$spec)??throw new DomainException('Incompatible restore table: '.$table);
        if ($table==='mod_ai_chat__guest_sessions'&&$spec['count']!==0) throw new DomainException('Guest credentials cannot be imported.');
    }
    $acl=new CmsBackupRestoreAcl($db,$infos,$manifest);
    $lookups=[];$writers=[];
    foreach(cms_backup_restore_batches($stream) as $records) {
        $r=$records[0];
        if ($r['kind']==='external') {$acl->proofs($records);continue;}
        if ($r['kind']!=='row') continue;
        $table=$r['table'];$info=$infos[$table];$rows=array_column($records,'row');$seen=[];
        foreach($rows as $row) {
            cms_backup_restore_validate_row($table,$info,$row);
            $key=array_intersect_key($row,array_fill_keys($info['primary'],true));
            $seen[]=[$table,hash('sha256',json_encode($key,JSON_THROW_ON_ERROR|JSON_PRESERVE_ZERO_FRACTION))];
        }
        cms_insert_batches($db,'INSERT INTO restore_seen VALUES',$seen);
        $acl->rows($table,$info,$rows);
        // Chunk rows have no writer-side triggers or ordering dependencies.
        // Keep the existing sequential policy for all other tables.
        if ($table==='core_file_payload_chunks') {
            $inserted+=cms_backup_restore_chunks($db,$table,$info,$rows);
            continue;
        }
        $lookup=$lookups[$table]??=cms_backup_restore_lookup($db,$table,$info);
        $cols=array_map('cms_backup_sql_name',$info['columns']);
        $q=$writers[$table]??=$db->prepare('INSERT INTO '.cms_backup_sql_name($table).'('.implode(',',$cols).') VALUES('.implode(',',array_fill(0,count($cols),'?')).')');
        foreach($rows as $row) {
        if ($table==='core_history_snapshots'&&$row['kind']==='translation') {
            $snapshot=cms_history_decode('translation',$row['subject'],$row['version'],$row['snapshot']);
            $translationScopes[$row['subject']]=[$snapshot['uid'],$snapshot['locale']];
        }
        $state=cms_backup_restore_row($db,$table,$info,$row,$lookup);
        if ($state==='identical') continue;
        if ($state!=='absent'||str_starts_with($table,'core_module_')||$table==='mod_ai_chat__guest_sessions')
            throw new DomainException('Restore identity conflict: '.$table);
        $writeRow=$row;
        // A trashed folder can contain live child records. Insert only new
        // archived folders with a unique staging name and finalize after all
        // descendants exist. No pre-existing node is ever changed.
        if ($table==='core_workspace_nodes'&&$row['kind']==='folder'&&$row['deleted_at']!==null) {
            $writeRow['deleted_at']=null;$writeRow['name']='restore-'.bin2hex(random_bytes(16));
            $archivedFolders[]=[$row,$writeRow['name']];
        }
        foreach(array_values($writeRow) as $i=>$value) cms_backup_restore_bind($q,$i+1,$value);
        $q->execute();$q->closeCursor();
        if ($table==='core_content_entries'&&($row['thread_id']??null)===null&&$row['state']==='published') {
            // The insert trigger created a transient marker. The archive owns
            // the actual seq and opened_at, not the restoration clock.
            if (cms_query($db,'DELETE FROM core_content_publications WHERE entry_id=?',[$row['entry_id']])->rowCount()!==1)
                throw new RuntimeException('Generated publication marker missing.');
            cms_query($db,'INSERT INTO restore_publications VALUES(?)',[$row['entry_id']]);
            $generated=true;
        } elseif ($table==='core_content_publications') {
            cms_query($db,'DELETE FROM restore_publications WHERE entry_id=?',[$row['entry_id']]);
        }
        if (cms_backup_restore_row($db,$table,$info,$writeRow,$lookup)!=='identical') throw new RuntimeException('Restored row differs: '.$table);
        ++$inserted;
        }
    }
    unset($lookups,$writers,$lookup,$q);
    $acl->verify();
    // Verify only affected translation lineages after all rows are staged.
    foreach($translationScopes as $subject=>[$uid,$locale]) {
        if (cms_query($db,'SELECT document_subject FROM core_pages WHERE uid=?',[$uid])->fetchColumn()!==$uid)
            throw new DomainException('Translation history owner unavailable.');
        $head=cms_history_revision_head($db,'translation',$subject);
        $snapshot=cms_history_decode('translation',$subject,$head,cms_history_read_raw($db,'translation',$subject,$head));
        $live=cms_query($db,'SELECT title,summary,body,revision FROM core_content_translations WHERE subject=? AND locale=?',[$uid,$locale])->fetch();
        if ($snapshot['fields']===null?$live!==false:(!$live||(int)$live['revision']!==$head||array_diff_assoc($snapshot['fields'],array_intersect_key($live,$snapshot['fields']))))
            throw new DomainException('Restored translation history conflicts with the current document.');
    }
    foreach(array_reverse($archivedFolders) as [$row,$stagingName]) {
        cms_file_record_restore_folder_inside($db,$row,$stagingName);
        if (cms_backup_restore_row($db,'core_workspace_nodes',$infos['core_workspace_nodes'],$row)!=='identical') throw new RuntimeException('Archived folder restore failed.');
    }
    if ($db->query('SELECT 1 FROM restore_publications LIMIT 1')->fetchColumn()!==false)
        throw new RuntimeException('Archive publication marker missing.');
    // Discard sequence advances caused solely by transient trigger rows.
    // Preserve the destination high-water mark and all real archived sequences.
    if ($generated) cms_query($db,"UPDATE sqlite_sequence SET seq=max(?,(SELECT coalesce(max(seq),0) FROM core_content_publications)) WHERE name='core_content_publications'",[$publicationSequence]);
    $db->exec('DROP TABLE restore_publications');
    $db->exec('DROP TABLE restore_seen');
    cms_db_integrity($db,true);
    if (!empty($manifest['tables']['core_workspace_versions']['count'])) cms_file_record_verify_all_payloads($db);
    return $inserted;
}

// Prepare missing schemas in the disposable recovery clone, never from
// archive SQL or receipts. Existing versions cannot be silently upgraded.
function cms_backup_restore_prepare_modules(PDO $db,array $manifest): array {
    $prepared=[];$wanted=[];
    foreach($manifest['modules'] as $id=>$meta) {
        if (($meta['version']??null)===null) continue;
        if (!is_int($meta['version'])) throw new DomainException('Invalid source module version: '.$id);
        $package=cms_module_package($id);
        if ($package['schema_version']!==$meta['version']||$package['storage']!==($meta['storage']??null))
            throw new DomainException('Incompatible deployed module: '.$id);
        foreach(cms_module_dependency_order($id) as $dep) $wanted[$dep]=true;
    }
    cms_transaction($db,static function(PDO $db) use($wanted,$manifest,&$prepared) {
        foreach(array_keys($wanted) as $id) {
            $p=cms_module_package($id);$installed=cms_module_installed($db,$id);
            if (!$installed) {
                if (($manifest['modules'][$id]['version']??null)!==$p['schema_version'])
                    throw new DomainException('Restore dependency schema first: '.$id);
                cms_module_prepare_one($db,$p,false);$prepared[]=$id;
                $installed=cms_module_installed($db,$id);
            }
            cms_module_runtime_check($db,$p,$installed);
            $meta=$manifest['modules'][$id]??null;
            if ($meta&&$meta['version']!==null) {
                $tables=array_keys(array_filter(cms_module_owned_objects($db,$id),static fn($r)=>$r['type']==='table'));
                // The credential table is deliberately absent from the selectable inventory.
                if ($id==='ai-chat') $tables=array_values(array_diff($tables,[cms_module_prefix($id).'guest_sessions']));
                $source=$meta['tables']??null;
                if (!is_array($source)||!array_is_list($source)) throw new DomainException('Invalid source module inventory: '.$id);
                sort($tables,SORT_STRING);sort($source,SORT_STRING);
                if ($source!==$tables) throw new DomainException('Module inventory mismatch: '.$id);
            }
        }
        cms_db_integrity($db,true);
    });
    return $prepared;
}
