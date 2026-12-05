<?php
require_once __DIR__.'/history-store.php';
require_once __DIR__.'/backup-media-format.php';
// A selection is data, never a table name or an executable export expression.
function cms_backup_content_parts(): array {
    return ['all'=>127,'definition'=>0,'records'=>1,'comments'=>3,'history'=>5,
        'media'=>9,'placements'=>16,'access'=>32,'receipts'=>65];
}
function cms_backup_scope_item($item): array {
    if (!is_string($item)) throw new InvalidArgumentException('Invalid backup selection.');
    $p=explode('/',$item);
    $key='[a-z][a-z0-9_-]{0,62}';
    if (count($p)===2&&$p[0]==='media'&&in_array($p[1],['images','files','trash'],true)) return $p;
    if (count($p)===4&&$p[0]==='content'&&($p[1]==='*'||preg_match('~^'.$key.'$~D',$p[1]))&&
        ($p[2]==='*'||preg_match('~^'.$key.'$~D',$p[2]))&&array_key_exists($p[3],cms_backup_content_parts())) {
        if (($p[1]==='*'&&$p[2]==='*')||($p[2]!=='*'&&$p[3]==='access')||($p[2]!=='*'&&$p[1]!=='*'&&$p[3]==='definition'))
            throw new InvalidArgumentException('Definitions and access policy belong to the type.');
        return $p;
    }
    if (count($p)===3&&$p[0]==='page'&&preg_match('/^[a-f0-9]{32}$/D',$p[1])&&
        in_array($p[2],['all','definition','placements','media','history'],true)) return $p;
    if ($p[0]==='module'&&isset($p[1],$p[2])&&preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D',$p[1])) {
        if (count($p)===3&&in_array($p[2],['all','placements','media','imports','delivery'],true)) return $p;
        if (count($p)===5&&$p[2]==='group'&&preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D',$p[3])&&preg_match('/^[a-f0-9]{64}$/D',$p[4])) return $p;
        if (count($p)===4&&(($p[2]==='record'&&preg_match('/^[a-f0-9]{64}$/D',$p[3]))||
            ($p[2]==='table'&&preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',$p[3])))) return $p;
    }
    throw new InvalidArgumentException('Unknown backup selection.');
}
function cms_backup_scope($items): array {
    if (!is_array($items)||!array_is_list($items)||!$items) throw new InvalidArgumentException('Choose at least one backup group.');
    $out=[];
    foreach($items as $item) {
        cms_backup_scope_item($item);
        if (isset($out[$item])) throw new InvalidArgumentException('Duplicate backup group.');
        $out[$item]=true;
    }
    $scope=array_keys($out);sort($scope,SORT_STRING);return $scope;
}
function cms_backup_scope_hash(array $items): string {
    return hash('sha256',json_encode(cms_backup_scope($items),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
}
// Distinguish an empty installed store from a package with no schema.
function cms_backup_module_scope_error(?array $module,array $parts): ?string {
    $id=implode('/',$parts);
    if ($module===null) return 'Unknown backup resource: '.$id;
    $part=$parts[2];
    if (($module['version']??null)===null&&in_array($module['storage'],['records','sql'],true)&&
        in_array($part,['all','record','group','table'],true))
        return 'Module storage not initialized: '.$id;
    if (($part==='record'&&!isset($module['records'][$parts[3]]))||
        ($part==='group'&&!isset($module['groups'][$parts[3]]['items'][$parts[4]]))||
        ($part==='table'&&!in_array($parts[3],$module['tables'],true))||
        (in_array($part,['imports','delivery'],true)&&!in_array($part,$module['shared'],true)))
        return 'Backup resource unavailable: '.$id;
    return null;
}
function cms_backup_identity_table(string $table): bool {
    return in_array($table,['core_accounts','core_group_records'],true);
}
// Bind external ACL identities without exporting account secrets or profiles.
// A changed identity needs review rather than silently reusing an integer ID.
function cms_backup_identity_columns(string $table): array {
    return match($table) {
        'core_accounts'=>['id','login','email','created_at'],
        'core_group_records'=>['kind','group_id','title','revision'],
        default=>throw new InvalidArgumentException('Unsupported restore identity.')
    };
}
function cms_backup_identity_digest(string $table,array $row): string {
    $values=[];foreach(cms_backup_identity_columns($table) as $key) {
        if (!array_key_exists($key,$row)||!is_scalar($row[$key])) throw new InvalidArgumentException('Incomplete restore identity.');
        $values[]=(string)$row[$key];
    }
    return hash('sha256',json_encode([$table,$values],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
// Normalize the generated site/project FK aliases to the same typed group
// key. No chat identity can be referenced externally by a selection.
function cms_backup_identity_key(string $table,array $key): ?array {
    if ($table==='core_group_records') {
        $columns=array_keys($key);
        $kind=match($columns) {['site_group_id']=>'site',['project_group_id']=>'project',default=>null};
        if ($kind!==null) $id=$key[$columns[0]];
        elseif (count($key)===2&&isset($key['kind'],$key['group_id'])) {$kind=$key['kind'];$id=$key['group_id'];}
        else return null;
        return in_array($kind,['site','project'],true)&&is_string($id)&&$id!==''?[$kind,$id]:null;
    }
    if ($table!=='core_accounts'||array_keys($key)!==['id']||(!is_int($key['id'])&&!is_string($key['id']))) return null;
    return [$key['id']];
}
function cms_backup_external_identities(PDO $db,string $table,array $keys): array {
    if (!cms_backup_identity_table($table)||!array_is_list($keys)) throw new InvalidArgumentException('Unsupported restore identity batch.');
    $result=array_fill(0,count($keys),null);$wanted=[];
    foreach($keys as $slot=>$key) {
        $values=cms_backup_identity_key($table,$key);
        if ($values!==null) $wanted[]=[$slot,...$values];
    }
    $primary=$table==='core_accounts'?['id']:['kind','group_id'];
    $cols=array_map(static fn($v)=>'t.'.cms_backup_sql_name($v),cms_backup_identity_columns($table));
    $join=implode(' AND ',array_map(static fn($v)=>'t.'.cms_backup_sql_name($v).' IS w.'.cms_backup_sql_name($v),$primary));
    $tuple='('.implode(',',array_fill(0,count($primary)+1,'?')).')';
    foreach(array_chunk($wanted,128) as $chunk) {
        $sql='WITH wanted(slot,'.implode(',',array_map('cms_backup_sql_name',$primary)).') AS (VALUES '.implode(',',array_fill(0,count($chunk),$tuple)).')
            SELECT w.slot AS restore_slot,'.implode(',',$cols).' FROM wanted w JOIN '.cms_backup_sql_name($table).' t ON '.$join;
        $params=[];foreach($chunk as $item) foreach($item as $value) $params[]=$value;
        foreach(cms_query($db,$sql,$params) as $row)
            $result[(int)$row['restore_slot']]=cms_backup_identity_digest($table,$row);
    }
    return $result;
}
function cms_backup_external_identity(PDO $db,string $table,array $key): ?string {
    return cms_backup_identity_table($table)?cms_backup_external_identities($db,$table,[$key])[0]:null;
}
function cms_backup_sql_name(string $name): string {
    if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D',$name)) throw new RuntimeException('Invalid registered table or column.');
    return '"'.$name.'"';
}
// The logical stream is not a SQL script. Its table ownership and counts
// are verified against metadata, and it is never evaluated or applied to live data.
function cms_backup_selection_manifest(array $manifest): void {
    if (($manifest['version']??null)!==2||($manifest['kind']??null)!=='selection'||
        ($manifest['scope']??null)!==cms_backup_scope($manifest['scope']??null)||
        !is_int($manifest['schema']??null)||$manifest['schema']<1||
        !is_array($manifest['tables']??null)||!is_array($manifest['modules']??null)||
        array_keys($manifest['files']??[])!==['selection/records.jsonl']||!isset($manifest['files']['selection/records.jsonl'])) throw new RuntimeException('Invalid selection manifest.');
    foreach($manifest['tables'] as $table=>$spec) {
        cms_backup_sql_name($table);
        if (!is_string($table)||!is_array($spec)||!is_int($spec['count']??null)||$spec['count']<0||
            !is_string($spec['schema_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$spec['schema_sha256'])||
            !is_array($spec['columns']??null)||!array_is_list($spec['columns'])||!$spec['columns']||
            array_filter($spec['columns'],static fn($v)=>!is_string($v))||
            count($spec['columns'])!==count(array_unique($spec['columns'])))
            throw new RuntimeException('Invalid exported table descriptor.');
        foreach($spec['columns'] as $column) {
            if (!is_string($column)) throw new RuntimeException('Invalid exported column.');
            cms_backup_sql_name($column);
        }
        if (!in_array($table,cms_backup_core_tables(),true)) {
            $owner=$spec['owner']??null;
            if (!is_string($owner)||!is_array($manifest['modules'][$owner]??null)||
                !is_array($manifest['modules'][$owner]['tables']??null)||
                !in_array($table,$manifest['modules'][$owner]['tables'],true)||
                !preg_match('/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D',$owner)||
                !str_starts_with($table,'mod_'.str_replace(['.','-'],'_',$owner).'__'))
                throw new RuntimeException('Unowned exported table.');
        } elseif (in_array($table,['core_group_records','core_group_memberships'],true)) {
            if (($spec['owner']??null)!=='@chat'||!isset($manifest['modules']['ai-chat'],$manifest['tables']['mod_ai_chat__conversations']))
                throw new RuntimeException('Chat scope archive requires selected conversations.');
        } elseif (($spec['owner']??null)!==(str_starts_with($table,'core_module_')?'@modules':'@content'))
            throw new RuntimeException('Invalid core table owner.');
    }
    if (!is_int($manifest['external_count']??null)||$manifest['external_count']<0||
        !is_int($manifest['missing_media_count']??null)||$manifest['missing_media_count']<0)
        throw new RuntimeException('Invalid dependency counts.');
}
// Explicit allowlist prevents accidental export of accounts, sessions, secrets
// and private-file records through a constructor selection.
function cms_backup_core_tables(): array {
    return ['core_content_types','core_content_parameters','core_content_fields','core_content_choice_options','core_content_access',
        'core_content_entries',
        'core_content_values','core_content_choice_values','core_content_links','core_content_translations',
        'core_content_value_translations','core_content_sets','core_content_members',
        'core_history_snapshots','core_content_publications','core_content_delivery_receipts',
        'core_content_import_receipts','core_content_import_aliases','core_content_pages','core_pages','core_content_documents',
        'core_page_blocks','core_site_hosts','core_site_sections','core_site_instances','core_placement_access','core_scoped_roles','core_scoped_role_assignments',
        ...cms_backup_media_tables(),'core_media_claims','core_media_references','core_module_schema','core_module_migrations','core_module_objects',
        'core_group_records','core_group_memberships'];
}
function cms_backup_stream_write($stream,array $record): void {
    $line=json_encode($record,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION)."\n";
    if (fwrite($stream,$line)!==strlen($line)) throw new RuntimeException('Could not write backup record.');
}
function cms_backup_stream_verify($stream,array $manifest): array {
    cms_backup_selection_manifest($manifest);
    require_once __DIR__.'/media-identity.php';
    $counts=array_fill_keys(array_keys($manifest['tables']),0);$external=0;$missing=0;$claims=[];$coverage=[];$refs=[];
    $media=new CmsBackupMediaVerifier();$chatRoots=[];$chatScopes=[];$chatMembers=[];
    while (($line=fgets($stream))!==false) {
        $r=json_decode($line,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($r)) throw new RuntimeException('Invalid backup stream record.');
        if (($r['kind']??null)==='row') {
            $table=$r['table']??null;$row=$r['row']??null;
            if (!is_string($table)||!isset($counts[$table])||!is_array($row)||
                array_keys($row)!==$manifest['tables'][$table]['columns'])
                throw new RuntimeException('Unexpected backup row.');
            if ($table==='mod_ai_chat__guest_sessions') throw new RuntimeException('Guest credentials cannot be imported.');
            foreach($row as $value) if (!is_scalar($value)&&$value!==null&&
                (!is_array($value)||array_keys($value)!==['base64']||!is_string($value['base64'])||
                    base64_decode($value['base64'],true)===false||base64_encode(base64_decode($value['base64'],true))!==$value['base64']))
                throw new RuntimeException('Invalid backup value.');
            if (in_array($table,['core_group_records','core_group_memberships'],true)) {
                if (($row['kind']??null)!=='chat'||!is_string($row['group_id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$row['group_id']))
                    throw new RuntimeException('Only typed chat groups may be restored from a conversation selection.');
                if ($table==='core_group_records') $chatScopes[$row['group_id']]=true;
                else $chatMembers[$row['group_id']]=true;
            } elseif ($table==='mod_ai_chat__conversations'&&($row['domain']??null)==='member') {
                if (!is_string($row['chat_id']??null)||!preg_match('/^[a-f0-9]{32}$/D',$row['chat_id'])) throw new RuntimeException('Invalid chat identity.');
                $chatRoots[$row['chat_id']]=true;
            }
            cms_history_backup_validate_row($table,$row);
            $media->row($table,$row);
            if ($table==='core_media_claims') {$path=cms_media_reference_key($row['path']??null);if(isset($claims[$path])) throw new RuntimeException('Duplicate media claim.');$claims[$path]=true;}
            if ($table==='core_media_references') $refs[cms_media_reference_key($row['path']??null)]=true;
            if (++$counts[$table]>$manifest['tables'][$table]['count']) throw new RuntimeException('Unexpected extra row.');
        } elseif (($r['kind']??null)==='external') {
            if (!is_string($r['source']??null)||!is_string($r['target']??null)||!is_array($r['key']??null))
                throw new RuntimeException('Invalid external dependency.');
            if (cms_backup_identity_table($r['target'])?
                (!isset($manifest['tables'][$r['source']])||!is_string($r['identity']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['identity'])):
                array_key_exists('identity',$r))
                throw new RuntimeException('Invalid external identity proof.');
            if ($r['target']==='media') {
                $path=cms_media_reference_key($r['key']['path']??null);
                if (isset($coverage[$path])) throw new RuntimeException('Duplicate attachment coverage.');
                $coverage[$path]=true;
            }
            ++$external;
        } elseif (($r['kind']??null)==='missing_media') {
            if (!is_string($r['path']??null)||!str_starts_with($r['path'],'/files/'))
                throw new RuntimeException('Invalid missing media.');
            $path=cms_media_reference_key($r['path']);
            if (isset($coverage[$path])) throw new RuntimeException('Duplicate attachment coverage.');
            $coverage[$path]=true;++$missing;
        } else throw new RuntimeException('Unknown backup stream record.');
    }
    if (!feof($stream)||$external!==$manifest['external_count']||$missing!==$manifest['missing_media_count'])
        throw new RuntimeException('Backup stream dependency counts differ.');
    if (array_diff_key($chatScopes,$chatRoots)||array_diff_key($chatRoots,$chatScopes)||array_diff_key($chatMembers,$chatScopes))
        throw new RuntimeException('Selected chat scope and conversation identities differ.');
    $included=$media->finish($claims);
    if (array_intersect_key($coverage,$included)||array_diff_key($claims,$coverage+$included)||array_diff_key($coverage,$claims)||array_diff_key($refs,$claims))
        throw new RuntimeException('Attachment ownership differs from archive contents.');
    foreach($counts as $table=>$count) if ($count!==$manifest['tables'][$table]['count'])
        throw new RuntimeException('Backup row count differs.');
    return ['archive_attachments'=>count($included)];
}
