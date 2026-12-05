<?php
// The deployment-owned manifest is the only catalogue of functional groups.
function cms_module_groups_parse(string $raw): array {
    $m=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    if (!is_array($m)||array_diff(array_keys($m),['format','default','groups'])||($m['format']??null)!==1||
        !is_array($m['groups']??null)||array_is_list($m['groups'])||!is_string($m['default']??null))
        throw new InvalidArgumentException('Invalid module group catalogue.');
    $groups=$m['groups'];
    if (!isset($groups[$m['default']],$groups['other'])||isset($groups['diagnostics']))
        throw new InvalidArgumentException('Missing or reserved module group.');
    foreach($groups as $id=>$label)
        if (!is_string($id)||!preg_match('/^[a-z][a-z0-9_]*$/D',$id)||$label!=='module_group_'.$id)
            throw new InvalidArgumentException('Invalid group identifier or locale key.');
    return $m;
}
function cms_module_group_manifest(): array {
    static $manifest=null;
    if ($manifest!==null) return $manifest;
    $raw=file_get_contents(__DIR__.'/module-groups.json');
    if ($raw===false) throw new RuntimeException('Module group catalogue unavailable.');
    return $manifest=cms_module_groups_parse($raw);
}
function cms_module_group_ids(): array {return array_keys(cms_module_group_manifest()['groups']);}
function cms_module_default_group(): string {return cms_module_group_manifest()['default'];}
function cms_module_group_key($value): string {
    if (!is_string($value)||!isset(cms_module_group_manifest()['groups'][$value])) throw new InvalidArgumentException('Unknown module group.');
    return $value;
}
function cms_module_group_label(string $group): string {
    return cms_t(cms_module_group_manifest()['groups'][cms_module_group_key($group)]);
}
