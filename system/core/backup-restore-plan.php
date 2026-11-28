<?php
require_once __DIR__.'/backup-selection-format.php';
require_once __DIR__.'/db.php';

// Preview only. No SQL from the archive is evaluated, no row is modified,
// no credential is copied from the target into the report.
function cms_backup_restore_table(PDO $db,string $table,array $spec): ?array {
    $q=cms_query($db,"SELECT sql FROM sqlite_schema WHERE type='table' AND name=?",[$table]);
    $sql=$q->fetchColumn();
    if (!is_string($sql)||!hash_equals($spec['schema_sha256'],hash('sha256',$sql))) return null;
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
function cms_backup_restore_row(PDO $db,string $table,array $info,array $row): string {
    if (array_keys($row)!==$info['columns']) throw new RuntimeException('Unexpected backup columns.');
    $cols=array_map('cms_backup_sql_name',$info['columns']);
    $where=implode(' AND ',array_map(static fn($v)=>cms_backup_sql_name($v).' IS ?',$info['primary']));
    $q=$db->prepare('SELECT '.implode(',',$cols).','.implode(',',array_map(static fn($v)=>'typeof('.$v.')',$cols)).
        ' FROM '.cms_backup_sql_name($table).' WHERE '.$where);
    foreach($info['primary'] as $i=>$key) {
        if ($row[$key]===null) throw new RuntimeException('Missing primary key.');
        cms_backup_restore_bind($q,$i+1,$row[$key]);
    }
    $q->execute();$actual=$q->fetch(PDO::FETCH_NUM);
    if ($actual===false) return 'absent';
    $n=count($cols);
    foreach($info['columns'] as $i=>$key) {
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
        require_once __DIR__.'/media-identity.php';
        $url=cms_media_reference_key($key['path']??null);
        $path=sps_data_path('media/'.rawurldecode(substr($url,7)),$site);
        return is_file($path)&&realpath($path)===$path;
    }
    if ($target==='module') return isset(cms_module_discovery()['packages'][$key['module_id']??'']);
    // Resolve only actual target tables and their declared columns.
    // External dependency keys are existence checks, not permission grants.
    if (!is_string($target)||!$key) return false;
    $actual=cms_query($db,"SELECT 1 FROM sqlite_schema WHERE type='table' AND name=?",[$target])->fetchColumn();
    if ($actual===false) return false;
    $name=cms_backup_sql_name($target);
    $columns=array_column($db->query('PRAGMA table_xinfo('.$name.')')->fetchAll(),'name');
    if ($r['source']==='core_page_blocks') unset($key['block_id'],$key['field']);
    if (array_keys($key)===['id']&&$target==='core_content_entries') $key=['entry_id'=>$key['id']];
    if (!$key||array_diff(array_keys($key),$columns)) return false;
    $where=implode(' AND ',array_map(static fn($v)=>cms_backup_sql_name($v).' IS ?',array_keys($key)));
    $q=$db->prepare('SELECT 1 FROM '.$name.' WHERE '.$where.' LIMIT 1');
    foreach(array_values($key) as $i=>$value) cms_backup_restore_bind($q,$i+1,$value);
    $q->execute();return $q->fetchColumn()!==false;
}
function cms_backup_restore_preview(PDO $db,$stream,array $manifest,string $site): array {
    cms_backup_stream_verify($stream,$manifest);
    if (!rewind($stream)) throw new RuntimeException('Selection preview requires a seekable verified stream.');
    $report=['schema_matches'=>(int)$db->query('PRAGMA user_version')->fetchColumn()===$manifest['schema'],
        'tables'=>[],'incompatible_tables'=>0,'absent'=>0,'identical'=>0,'conflict'=>0,'incompatible'=>0,'dependencies_present'=>0,'dependencies_missing'=>0,
        'missing_attachments'=>$manifest['missing_media_count'],'archive_attachments'=>0,'attachment_conflicts'=>0];
    $infos=[];
    foreach($manifest['tables'] as $table=>$spec) {
        $infos[$table]=cms_backup_restore_table($db,$table,$spec);
        if ($infos[$table]===null) ++$report['incompatible_tables'];
        $report['tables'][$table]=['absent'=>0,'identical'=>0,'conflict'=>0,'incompatible'=>0];
    }
    while (($line=fgets($stream))!==false) {
        $r=json_decode($line,true,32,JSON_THROW_ON_ERROR);
        if ($r['kind']==='row') {
            $table=$r['table'];$info=$infos[$table];
            $state=$info===null?'incompatible':cms_backup_restore_row($db,$table,$info,$r['row']);
            ++$report[$state];++$report['tables'][$table][$state];
        } elseif ($r['kind']==='external') {
            $state=cms_backup_restore_dependency($db,$r,$site)?'dependencies_present':'dependencies_missing';
            ++$report[$state];
        }
    }
    foreach($manifest['files'] as $name=>$digest) if (str_starts_with($name,'data/media/')) {
        ++$report['archive_attachments'];
        $path=sps_data_path(substr($name,5),$site);
        if (file_exists($path)&&(!is_file($path)||hash_file('sha256',$path)!==$digest)) ++$report['attachment_conflicts'];
    }
    $report['ready_for_merge_review']=$report['schema_matches']&&!$report['conflict']&&!$report['incompatible_tables']&&!$report['incompatible']&&
        !$report['dependencies_missing']&&!$report['missing_attachments']&&!$report['attachment_conflicts'];
    return $report;
}
