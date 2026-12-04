<?php
// Internal snapshot store. The owning service authorizes the operation and
// validates the document; these primitives never grant access to old versions.
// Typed materials keep their FK and numeric revision index. Page and template
// snapshots keep their existing logical record keys and backup boundaries.
function cms_history_scope(string $kind,string $subject): array {
    if ($kind==='material') {
        if (!preg_match('/^c-[a-f0-9]{32}$/D',$subject)) throw new InvalidArgumentException('Invalid history subject.');
        return ['table'=>'core_content_history','where'=>'entry_id=?','args'=>[$subject],
            'key'=>'revision','raw'=>'snapshot','clock'=>'created_at','prefix'=>null];
    }
    $length=match($kind) {'page'=>32,'template'=>64,default=>throw new InvalidArgumentException('Invalid history kind.')};
    if (strlen($subject)!==$length||!ctype_xdigit($subject)||strtolower($subject)!==$subject)
        throw new InvalidArgumentException('Invalid history subject.');
    $prefix=$kind.'/'.$subject.'/';
    return ['table'=>'core_records','where'=>"space='history' AND record_key>=? AND record_key<?",'args'=>[$prefix,substr($prefix,0,-1).'0'],
        'key'=>'record_key','raw'=>'payload','clock'=>'updated_at','prefix'=>$prefix];
}
function cms_history_key(string $kind,string $subject,int|string $revision): int|string {
    $scope=cms_history_scope($kind,$subject);
    if ($kind==='material') {
        if (!is_int($revision)||$revision<1) throw new InvalidArgumentException('Invalid history revision.');
        return $revision;
    }
    $pattern=$kind==='page'?'/^\d{8}-\d{6}-\d{6}-[a-f0-9]{8}$/D':'/^[a-f0-9]{64}$/D';
    if (!is_string($revision)||!preg_match($pattern,$revision)) throw new InvalidArgumentException('Invalid history revision.');
    return $scope['prefix'].$revision.'.dat';
}
function cms_history_logical_identity(string $key): array {
    if (!preg_match('~^(page|template)/([a-f0-9]+)/([a-f0-9-]+)\.dat$~D',$key,$m)||cms_history_key($m[1],$m[2],$m[3])!==$key)
        throw new InvalidArgumentException('Invalid history key.');
    return [$m[1],$m[2],$m[3]];
}
function cms_history_token(?string $raw): string {return $raw===null?'':hash('sha256',$raw);}
function cms_history_token_matches(string $expected,$provided): bool {return is_string($provided)&&hash_equals($expected,$provided);}
function cms_history_draft_identity(array $context): string {
    foreach(['kind','mode','id'] as $field) if (!is_string($context[$field]??null)) throw new InvalidArgumentException('Invalid draft context.');
    return hash('sha256',json_encode([$context['kind'],$context['mode'],$context['id']],JSON_THROW_ON_ERROR));
}
function cms_history_decode(string $kind,string $subject,int|string $revision,string $raw): array {
    cms_history_key($kind,$subject,$revision);
    $v=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    if (!is_array($v)) throw new InvalidArgumentException('Invalid history snapshot.');
    if ($kind==='material') {
        if (!is_array($v['entry']??null)||($v['entry']['entry_id']??null)!==$subject||(string)($v['entry']['revision']??'')!==(string)$revision)
            throw new InvalidArgumentException('Invalid material snapshot identity.');
        foreach(['sets','values','translations'] as $field) if (!is_array($v[$field]??null)) throw new InvalidArgumentException('Invalid material snapshot.');
        foreach($v['translations'] as $translation) if (!is_array($translation)||!is_array($translation['values']??[])) throw new InvalidArgumentException('Invalid translation snapshot.');
    } elseif ($kind==='page') {
        if (!is_int($v['saved']??null)||$v['saved']<0||!is_string($v['row']??null)||!is_array($v['article']??null)||($v['article']['schema']??null)!=='sps.article')
            throw new InvalidArgumentException('Invalid page snapshot.');
        // The serialized page row carries the stable UID in the current format.
        if ((explode('<||>',$v['row'])[10]??null)!==$subject) throw new InvalidArgumentException('Invalid page snapshot identity.');
    } else {
        $c=$v['context']??null;
        if (($v['schema']??null)!=='sps.editor.draft'||($v['version']??null)!==1||!is_int($v['updated']??null)||$v['updated']<0||
            !is_array($v['data']??null)||!is_array($c)||($c['kind']??null)!=='template'||($c['mode']??null)!=='edit'||!is_string($c['id']??null)||!is_string($c['base']??null)||
            !preg_match('/^[a-f0-9]{64}$/D',$c['base'])||cms_history_draft_identity($c)!==$subject||!cms_history_token_matches((string)$revision,cms_history_token($raw)))
            throw new InvalidArgumentException('Invalid template snapshot identity.');
    }
    return $v;
}
// All snapshot writes are insert-only. Identical template snapshots may be
// reused by a retry; material revision and page version collisions fail.
function cms_history_append_inside(PDO $db,string $kind,string $subject,int|string $revision,string $raw,int $saved): void {
    if (!$db->inTransaction()) throw new LogicException('History transaction required.');
    if ($saved<0) throw new InvalidArgumentException('Invalid history clock.');
    $key=cms_history_key($kind,$subject,$revision);
    cms_history_decode($kind,$subject,$revision,$raw);
    if ($kind==='material') {
        cms_query($db,'INSERT INTO core_content_history(entry_id,revision,snapshot,created_at) VALUES(?,?,?,?)',[$subject,$key,$raw,$saved]);return;
    }
    $sql="INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('history',?,'json',?,?)";
    if ($kind==='template') {
        $q=cms_query($db,$sql.' ON CONFLICT(space,record_key) DO NOTHING',[$key,$raw,$saved]);
        if ($q->rowCount()!==1&&cms_history_read_raw($db,$kind,$subject,$revision)!==$raw) throw new RuntimeException('History snapshot collision.');
    } else cms_query($db,$sql,[$key,$raw,$saved]);
}
function cms_history_read_raw(PDO $db,string $kind,string $subject,int|string $revision): ?string {
    $d=cms_history_scope($kind,$subject);$key=cms_history_key($kind,$subject,$revision);
    $guard=$kind==='material'?'':" AND format='json'";
    $raw=cms_query($db,"SELECT {$d['raw']} FROM {$d['table']} WHERE {$d['where']} AND {$d['key']}=?$guard",[...$d['args'],$key])->fetchColumn();
    if ($raw===false) return null;
    cms_history_decode($kind,$subject,$revision,$raw);
    return $raw;
}
// Same scoped catalogue, different ordering contract (numeric revision,
// page snapshot stamp or template's captured timestamp). No body transfer.
function cms_history_list(PDO $db,string $kind,string $subject,?int $limit=null,int $offset=0): array {
    $d=cms_history_scope($kind,$subject);
    if (($limit!==null&&$limit<1)||$offset<0||($limit===null&&$offset!==0)) throw new InvalidArgumentException('Invalid history page.');
    $args=$d['args'];$extra=$kind==='template'?",json_extract(payload,'$.context.base') AS base":'';
    $clock=$kind==='template'?"json_extract(payload,'$.updated')":$d['clock'];
    $order=$kind==='template'?'saved DESC,record_key DESC':$d['key'].' DESC';
    $sql="SELECT {$d['key']} AS version,$clock AS saved$extra FROM {$d['table']} WHERE {$d['where']} ORDER BY $order";
    if ($limit!==null) {$sql.=' LIMIT ? OFFSET ?';array_push($args,$limit,$offset);}
    $out=[];
    foreach(cms_query($db,$sql,$args) as $row) {
        $rev=$kind==='material'?(int)$row['version']:substr($row['version'],strlen($d['prefix']),-4);
        if (cms_history_key($kind,$subject,$rev)!==$row['version']||!is_int($row['saved'])||$row['saved']<0||
            ($kind==='template'&&(!is_string($row['base'])||!preg_match('/^[a-f0-9]{64}$/D',$row['base']))))
            throw new RuntimeException('Invalid history catalogue row.');
        $row['version']=$rev;$out[]=$row;
    }
    return $out;
}
function cms_history_count(PDO $db,string $kind,string $subject): int {
    $d=cms_history_scope($kind,$subject);
    return (int)cms_query($db,"SELECT count(*) FROM {$d['table']} WHERE {$d['where']}",$d['args'])->fetchColumn();
}
function cms_history_material_pair(PDO $db,string $id,int $revision,int|false|string $target): array {
    cms_history_scope('material',$id);
    if ($revision<1) return ['snapshot'=>false,'target'=>$target==='previous'?false:$target,'other'=>false];
    if ($target==='previous') {
        $sql='SELECT revision,snapshot FROM core_content_history WHERE entry_id=? AND revision IN (?,(SELECT max(revision) FROM core_content_history WHERE entry_id=? AND revision<?))';
        $args=[$id,$revision,$id,$revision];
    } else {
        if ($target!==false&&(!is_int($target)||$target<1)) throw new InvalidArgumentException('Invalid comparison revision.');
        $sql='SELECT revision,snapshot FROM core_content_history WHERE entry_id=? AND revision IN (?,?)';
        $args=[$id,$revision,$target===false?$revision:$target];
    }
    $snapshots=[];
    foreach(cms_query($db,$sql,$args) as $row) $snapshots[(int)$row['revision']]=$row['snapshot'];
    if ($target==='previous') {$others=array_diff(array_keys($snapshots),[$revision]);$target=$others?max($others):false;}
    return ['snapshot'=>$snapshots[$revision]??false,'target'=>$target,'other'=>$target===false?false:($snapshots[$target]??false)];
}
// One optimistic draft mutation primitive. The editor holds its section lock
// and the surrounding DB transaction, validates the live form and quotas,
// and archives template drafts in that same transaction before replacing them.
function cms_history_draft_reserve_inside(PDO $db): void {
    if (!$db->inTransaction()) throw new LogicException('Draft transaction required.');
    $db->exec("UPDATE core_records SET revision=revision WHERE 0");
}
function cms_history_draft_change_inside(PDO $db,string $key,?string $before,?string $after): void {
    if (!$db->inTransaction()) throw new LogicException('Draft transaction required.');
    if (!preg_match('/^[a-f0-9]{64}\.json$/D',$key)) throw new InvalidArgumentException('Invalid draft key.');
    if ($after!==null) {
        $draft=json_decode($after,true,32,JSON_THROW_ON_ERROR);$c=$draft['context']??null;
        if (!is_array($draft)||($draft['schema']??null)!=='sps.editor.draft'||($draft['version']??null)!==1||!is_array($c)||
            !isset($c['kind'],$c['mode'],$c['id'])||cms_history_draft_identity($c).'.json'!==$key)
            throw new InvalidArgumentException('Invalid draft identity.');
    }
    if ($before===null) {
        if ($after===null) throw new LogicException('Empty draft mutation.');
        $q=cms_query($db,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES('drafts',?,'json',?,?) ON CONFLICT(space,record_key) DO NOTHING",[$key,$after,time()]);
    } elseif ($after===null) {
        $q=cms_query($db,"DELETE FROM core_records WHERE space='drafts' AND record_key=? AND format='json' AND payload=?",[$key,$before]);
    } else {
        $q=cms_query($db,"UPDATE core_records SET payload=?,updated_at=?,revision=revision+1 WHERE space='drafts' AND record_key=? AND format='json' AND payload=?",[$after,time(),$key,$before]);
    }
    if ($q->rowCount()!==1) throw new DomainException('Draft changed.');
}

// Selected backup is not a second history writer. Both stream emission and
// verification use the same snapshot identity contract. Private template
// drafts and their history never enter a public-content selection.
function cms_history_backup_validate_row(string $table,array $row): void {
    if ($table==='core_content_history') {
        if (!is_string($row['entry_id']??null)||!is_int($row['revision']??null)||!is_string($row['snapshot']??null)||
            !is_int($row['created_at']??null)||$row['created_at']<0) throw new InvalidArgumentException('Invalid material history row.');
        cms_history_decode('material',$row['entry_id'],$row['revision'],$row['snapshot']);
    } elseif ($table==='core_records') {
        if (($row['space']??null)!=='history'||($row['format']??null)!=='json'||($row['revision']??null)!==1||
            !is_string($row['record_key']??null)||!is_string($row['payload']??null)||!is_int($row['updated_at']??null)||$row['updated_at']<0)
            throw new InvalidArgumentException('Unexpected private or invalid core record.');
        [$kind,$subject,$version]=cms_history_logical_identity($row['record_key']);
        if ($kind!=='page') throw new InvalidArgumentException('Unexpected private history.');
        cms_history_decode($kind,$subject,$version,$row['payload']);
    } elseif ($table==='core_record_rows') throw new InvalidArgumentException('JSON history must not contain record rows.');
}
