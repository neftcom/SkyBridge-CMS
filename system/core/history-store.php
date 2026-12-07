<?php
// Internal snapshot store. The owning service authorizes the operation and
// validates the document; these primitives never grant access to old versions.
// A single typed table retains distinct identity, ordering and lifetime rules.
function cms_history_scope(string $kind,string $subject): array {
    $pattern=match($kind) {'material'=>'/^c-[a-f0-9]{32}$/D','page'=>'/^[a-f0-9]{32}$/D','template','translation'=>'/^[a-f0-9]{64}$/D',default=>throw new InvalidArgumentException('Invalid history kind.')};
    if (!preg_match($pattern,$subject)) throw new InvalidArgumentException('Invalid history subject.');
    return [$kind,$subject];
}
function cms_history_key(string $kind,string $subject,int|string $revision): string {
    cms_history_scope($kind,$subject);
    if (in_array($kind,['material','translation'],true)) {
        if (!is_int($revision)||$revision<1) throw new InvalidArgumentException('Invalid history revision.');
    } else {
        $pattern=$kind==='page'?'/^\d{8}-\d{6}-\d{6}-[a-f0-9]{8}$/D':'/^[a-f0-9]{64}$/D';
        if (!is_string($revision)||!preg_match($pattern,$revision)) throw new InvalidArgumentException('Invalid history revision.');
    }
    return $kind.'/'.$subject.'/'.$revision.'.dat';
}
function cms_history_logical_identity(string $key): array {
    if (!preg_match('~^(material|page|template|translation)/([a-f0-9-]+)/([a-f0-9-]+)\.dat$~D',$key,$m))
        throw new InvalidArgumentException('Invalid history key.');
    $version=in_array($m[1],['material','translation'],true)?(int)$m[3]:$m[3];
    if (cms_history_key($m[1],$m[2],$version)!==$key) throw new InvalidArgumentException('Invalid history key.');
    return [$m[1],$m[2],$version];
}
// The same subject is used by current translation, retained history and
// private operation receipts. No dependence on an unexported event log.
function cms_history_translation_subject(string $uid,string $locale): string {
    cms_history_scope('page',$uid);
    if (!preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/D',$locale))
        throw new InvalidArgumentException('Invalid translation locale.');
    return hash('sha256',$uid.'/'.$locale);
}
// PostgreSQL stores the canonical mixed identity as text with an indexed
// numeric projection. The logical API still returns int for revisions and
// string for opaque page/template tokens. SQLite's native ANY stays intact.
function cms_history_postgresql(PDO $db): bool {
    return class_exists('CmsDatabaseConnections',false)&&CmsDatabaseConnections::adapter($db) instanceof CmsPostgresqlAdapter;
}
function cms_history_numeric_column(PDO $db): string {
    return cms_history_postgresql($db)?'version_number':'version';
}
function cms_history_row_version(string $kind,int|string $version): int|string {
    if (in_array($kind,['material','translation'],true)&&is_string($version)) {
        if (!preg_match('/^[1-9][0-9]*$/D',$version)||(string)(int)$version!==$version)
            throw new RuntimeException('Invalid numeric history identity.');
        return (int)$version;
    }
    return $version;
}
function cms_history_order_sql(PDO $db): string {
    return cms_history_postgresql($db)?'kind,subject,version_number,version':'kind,subject,version';
}
function cms_history_revision_head(PDO $db,string $kind,string $subject): int {
    if (!in_array($kind,['material','translation'],true)) throw new InvalidArgumentException('Numeric history required.');
    $column=cms_history_numeric_column($db);
    return (int)cms_query($db,"SELECT coalesce(max($column),0) FROM core_history_snapshots WHERE kind=? AND subject=?",cms_history_scope($kind,$subject))->fetchColumn();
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
    } elseif ($kind==='translation') {
        if (count($v)!==5||!array_key_exists('fields',$v)||!is_string($v['uid']??null)||!is_string($v['locale']??null)||
            !is_int($v['saved']??null)||$v['saved']<0||($v['revision']??null)!==$revision||
            cms_history_translation_subject($v['uid'],$v['locale'])!==$subject)
            throw new InvalidArgumentException('Invalid translation snapshot identity.');
        if ($v['fields']!==null) {
            $fields=$v['fields'];
            if (!is_array($fields)||count($fields)!==3||array_diff_key($fields,array_fill_keys(['title','summary','body'],true)))
                throw new InvalidArgumentException('Invalid translation snapshot fields.');
            foreach($fields as $value) if (!is_string($value)||!preg_match('//u',$value)||str_contains($value,"\0"))
                throw new InvalidArgumentException('Invalid translation snapshot text.');
        }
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
    cms_history_decode($kind,$subject,$revision,$raw);
    $sql='INSERT INTO core_history_snapshots(kind,subject,version,snapshot,created_at) VALUES(?,?,?,?,?)';
    $args=[$kind,$subject,$revision,$raw,$saved];
    if ($kind==='template') {
        $q=cms_query($db,$sql.' ON CONFLICT(kind,subject,version) DO NOTHING',$args);
        if ($q->rowCount()!==1&&cms_history_read_raw($db,$kind,$subject,$revision)!==$raw) throw new RuntimeException('History snapshot collision.');
    } else cms_query($db,$sql,$args);
}
function cms_history_read_raw(PDO $db,string $kind,string $subject,int|string $revision): ?string {
    cms_history_key($kind,$subject,$revision);
    $raw=cms_query($db,'SELECT snapshot FROM core_history_snapshots WHERE kind=? AND subject=? AND version=?',[$kind,$subject,$revision])->fetchColumn();
    if ($raw===false) return null;
    cms_history_decode($kind,$subject,$revision,$raw);
    return $raw;
}
function cms_history_time(PDO $db,string $kind,string $subject,int|string $revision): int|false {
    cms_history_key($kind,$subject,$revision);
    $value=cms_query($db,'SELECT created_at FROM core_history_snapshots WHERE kind=? AND subject=? AND version=?',[$kind,$subject,$revision])->fetchColumn();
    return $value===false?false:(int)$value;
}
// All catalogues use the same primary key. Template order uses an indexed
// capture clock and base token, without decoding each archived document.
function cms_history_list(PDO $db,string $kind,string $subject,?int $limit=null,int $offset=0): array {
    $args=cms_history_scope($kind,$subject);
    if (($limit!==null&&$limit<1)||$offset<0||($limit===null&&$offset!==0)) throw new InvalidArgumentException('Invalid history page.');
    if ($kind==='template') {
        $sql="SELECT version,captured_at AS saved,base_token AS base FROM core_history_snapshots WHERE kind='template' AND subject=? ORDER BY captured_at DESC,version DESC";
        $args=[$subject];
    } else {
        $numeric=in_array($kind,['material','translation'],true);
        $order=$numeric?cms_history_numeric_column($db):'version';
        $deleted=cms_history_postgresql($db)?"CASE WHEN cms_site.core_json_type(snapshot,'fields')='null' THEN 1 ELSE 0 END":"json_type(snapshot,'$.fields')='null'";
        $sql='SELECT version,created_at AS saved'.($kind==='translation'?','.$deleted.' AS deleted':'').' FROM core_history_snapshots WHERE kind=? AND subject=? ORDER BY '.$order.' DESC';
    }
    if ($limit!==null) {$sql.=' LIMIT ? OFFSET ?';array_push($args,$limit,$offset);}
    $out=[];
    foreach(cms_query($db,$sql,$args) as $row) {
        $row['version']=cms_history_row_version($kind,$row['version']);
        cms_history_key($kind,$subject,$row['version']);
        if (!is_int($row['saved'])||$row['saved']<0||($kind==='template'&&(!is_string($row['base'])||!preg_match('/^[a-f0-9]{64}$/D',$row['base']))))
            throw new RuntimeException('Invalid history catalogue row.');
        $out[]=$row;
    }
    return $out;
}
function cms_history_count(PDO $db,string $kind,string $subject): int {
    return (int)cms_query($db,'SELECT count(*) FROM core_history_snapshots WHERE kind=? AND subject=?',cms_history_scope($kind,$subject))->fetchColumn();
}
// Metadata enumeration also supplies the logical paths for reference audits.
function cms_history_paths(PDO $db): iterable {
    foreach($db->query('SELECT kind,subject,version FROM core_history_snapshots ORDER BY '.cms_history_order_sql($db)) as $row)
        yield cms_history_key($row['kind'],$row['subject'],cms_history_row_version($row['kind'],$row['version']));
}
function cms_history_material_pair(PDO $db,string $id,int $revision,int|false|string $target): array {
    cms_history_scope('material',$id);
    if ($revision<1) return ['snapshot'=>false,'target'=>$target==='previous'?false:$target,'other'=>false];
    $column=cms_history_numeric_column($db);
    if ($target==='previous') {
        $sql="SELECT version,snapshot FROM core_history_snapshots WHERE kind='material' AND subject=? AND $column IN (?,(SELECT max($column) FROM core_history_snapshots WHERE kind='material' AND subject=? AND $column<?))";
        $args=[$id,$revision,$id,$revision];
    } else {
        if ($target!==false&&(!is_int($target)||$target<1)) throw new InvalidArgumentException('Invalid comparison revision.');
        $sql="SELECT version,snapshot FROM core_history_snapshots WHERE kind='material' AND subject=? AND $column IN (?,?)";
        $args=[$id,$revision,$target===false?$revision:$target];
    }
    $snapshots=[];
    foreach(cms_query($db,$sql,$args) as $row) $snapshots[(int)$row['version']]=$row['snapshot'];
    if ($target==='previous') {$others=array_diff(array_keys($snapshots),[$revision]);$target=$others?max($others):false;}
    return ['snapshot'=>$snapshots[$revision]??false,'target'=>$target,'other'=>$target===false?false:($snapshots[$target]??false)];
}
// One optimistic draft mutation primitive. The editor holds its section lock
// and the surrounding DB transaction, validates the live form and quotas,
// and archives template drafts in that same transaction before replacing them.
require_once __DIR__.'/history-draft-backup.php';
