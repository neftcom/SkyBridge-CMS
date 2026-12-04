<?php
require_once __DIR__.'/history-store.php';
// Read-only projection. Authorization and restoration stay in the owning writer.
function cms_content_history_decode(string $raw,string $id,int $revision): ?array {
    try {return cms_history_decode('material',$id,$revision,$raw);}
    catch(JsonException|InvalidArgumentException $e) {return null;}
}
function cms_content_history_pair(PDO $db,string $id,int $revision,int|false|string $target): array {
    return cms_history_material_pair($db,$id,$revision,$target);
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
