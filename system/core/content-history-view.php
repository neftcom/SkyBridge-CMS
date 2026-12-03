<?php
// Read-only projection of existing snapshots. Never executes saved HTML or
// treats history as a second writer, and never compares different objects.
function cms_content_history_decode(string $raw,string $id,int $revision): ?array {
    try {$snapshot=json_decode($raw,true,512,JSON_THROW_ON_ERROR);}
    catch(JsonException $e) {return null;}
    if (!is_array($snapshot)||!is_array($snapshot['entry']??null)||
        ($snapshot['entry']['entry_id']??null)!==$id||
        (string)($snapshot['entry']['revision']??'')!==(string)$revision) return null;
    foreach(['sets','values','translations'] as $key) if (!is_array($snapshot[$key]??null)) return null;
    foreach($snapshot['translations'] as $translation)
        if (!is_array($translation)||!is_array($translation['values']??[])) return null;
    return $snapshot;
}
// Fetch two revisions of the same record in one indexed statement. For the
// previous mode choose the preceding stored revision, not revision minus one.
function cms_content_history_pair(PDO $db,string $id,int $revision,int|false|string $target): array {
    if ($revision<1) return ['snapshot'=>false,'target'=>$target==='previous'?false:$target,'other'=>false];
    if ($target==='previous') {
        $sql='SELECT revision,snapshot FROM core_content_history WHERE entry_id=? AND revision IN (?,(SELECT max(revision) FROM core_content_history WHERE entry_id=? AND revision<?))';
        $args=[$id,$revision,$id,$revision];
    } else {
        $sql='SELECT revision,snapshot FROM core_content_history WHERE entry_id=? AND revision IN (?,?)';
        $args=[$id,$revision,$target===false?$revision:$target];
    }
    $snapshots=[];
    foreach(cms_query($db,$sql,$args) as $row) $snapshots[(int)$row['revision']]=$row['snapshot'];
    if ($target==='previous') {
        $others=array_diff(array_keys($snapshots),[$revision]);
        $target=$others?max($others):false;
    }
    return ['snapshot'=>$snapshots[$revision]??false,'target'=>$target,'other'=>$target===false?false:($snapshots[$target]??false)];
}
function cms_content_history_changes(array $left,array $right): array {
    $out=[];
    $compare=static function(string $section,array $a,array $b,string $prefix='') use (&$out): void {
        $keys=array_unique([...array_keys($a),...array_keys($b)]);sort($keys,SORT_STRING);
        foreach($keys as $key) {
            $hasA=array_key_exists($key,$a);$hasB=array_key_exists($key,$b);
            $before=$a[$key]??null;$after=$b[$key]??null;
            if ($hasA===$hasB&&$before===$after) continue;
            $out[]=['section'=>$section,'key'=>$prefix.$key,'before'=>$before,'after'=>$after,'has_before'=>$hasA,'has_after'=>$hasB];
        }
    };
    $skip=array_fill_keys(['entry_id','revision','updated_at'],true);
    $compare('entry',array_diff_key($left['entry'],$skip),array_diff_key($right['entry'],$skip));
    $a=$left['sets'];$b=$right['sets'];sort($a,SORT_STRING);sort($b,SORT_STRING);
    $compare('groups',['groups'=>$a],['groups'=>$b]);
    $compare('values',$left['values'],$right['values']);
    $locales=array_unique([...array_keys($left['translations']),...array_keys($right['translations'])]);sort($locales,SORT_STRING);
    foreach($locales as $locale) {
        $a=$left['translations'][$locale]??[];$b=$right['translations'][$locale]??[];
        if (!is_array($a)||!is_array($b)) throw new InvalidArgumentException('Invalid translation snapshot.');
        $valuesA=$a['values']??[];$valuesB=$b['values']??[];unset($a['values'],$b['values']);
        $compare('translations',$a,$b,$locale.' / ');
        $compare('translations',$valuesA,$valuesB,$locale.' / values / ');
    }
    return $out;
}
function cms_content_history_display($value,bool $present): string {
    if (!$present) return '—';
    if (is_string($value)) return $value;
    return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);
}

// Stage current-schema parameters and memberships only. The caller still
// validates references/choices and uses the ordinary complete editor writer.
// Inactive parameters are not restored or deleted by this operation.
function cms_content_history_stage_fields(array $snapshot,array $entry,array $fields,array $sets): array {
    $saved=$snapshot['entry'];
    foreach(['entry_id','type_key','locale'] as $key)
        if (!isset($saved[$key],$entry[$key])||$saved[$key]!==$entry[$key]) throw new DomainException('Material identity changed.');
    if (!array_is_list($snapshot['sets'])) throw new InvalidArgumentException('Invalid history membership.');
    $members=[];
    foreach($snapshot['sets'] as $set) {
        if (!is_string($set)||!isset($sets[$set])) throw new DomainException('Historical group unavailable.');
        $members[$set]=true;
    }
    $values=[];
    foreach($fields as $key=>$field) {
        if (!empty($field['archived'])) continue;
        $value=array_key_exists($key,$snapshot['values'])?$snapshot['values'][$key]:'';
        if (!is_string($value)) throw new InvalidArgumentException('Invalid history value.');
        $values[$key]=$value;
    }
    return ['values'=>$values,'members'=>array_keys($members)];
}
