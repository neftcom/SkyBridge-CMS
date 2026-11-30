<?php
// The registry remains the only source of module membership. Internal layouts
// are not listed. Existing groups have stable, readable public navigation IDs.
function sps_admin_module_groups(array $registry): array {
    $known=['Ядро'=>'core','Материалы'=>'materials','Каналы и сервисы'=>'services','Устройство сайта'=>'structure'];
    $groups=[];
    foreach ($registry as $def) {
        if (!empty($def['internal'])||!empty($def['core'])) continue;
        $label=!empty($def['core'])?'Ядро':$def['group'];
        $key=$known[$label] ?? 'group-'.substr(hash('sha256',$label),0,16);
        $groups[$key]=$label;
    }
    return $groups;
}
function sps_admin_module_list_group($input,array $groups): string {
    return is_string($input)&&(isset($groups[$input])||$input==='connections')?$input:'overview';
}
function sps_admin_module_group_url(string $group): string {
    return 'modules.php'.($group==='overview'?'':'?group='.rawurlencode($group));
}
function sps_admin_module_group_for(string $id,array $registry): string {
    $group=!empty($registry[$id]['core'])?'Ядро':($registry[$id]['group'] ?? null);
    $key=array_search($group,sps_admin_module_groups($registry),true);
    return $key===false?'overview':$key;
}
function sps_admin_module_list_context(array $registry,$input=null): array {
    $groups=sps_admin_module_groups($registry);
    $tabs=['overview'=>[cms_t('all'),'modules.php']];
    foreach ($groups as $key=>$label) $tabs[$key]=[sps_admin_module_group_label($key,$label),sps_admin_module_group_url($key)];
    $tabs['connections']=[cms_t('module_connections'),'modules.php?group=connections'];
    return ['title'=>cms_t('modules'),'tabs'=>$tabs,'active'=>sps_admin_module_list_group($input,$groups),
        'subtabs'=>[],'subactive'=>null,'quick'=>[]];
}
function sps_admin_module_list_rows(array $rows,string $group,string $filter='all',string $query=''): array {
    $fold=static fn(string $text)=>function_exists('mb_strtolower')?mb_strtolower($text,'UTF-8'):strtolower($text);
    $needle=$fold(trim($query));
    return array_filter($rows,static function($row) use($group,$filter,$needle,$fold) {
        if ($row['internal'] || $row['group']!==$group) return false;
        $match=$filter==='all' || ($filter==='problem'?!in_array($row['state'],['ready','off'],true):$row['state']===$filter);
        return $match && ($needle==='' || str_contains($fold($row['title'].' '.$row['id']),$needle));
    });
}
function sps_admin_module_group_label(string $key,string $label): string {
    $id=['materials'=>'groups_materials','services'=>'groups_services','structure'=>'groups_structure'][$key]??null;
    return $id===null?$label:cms_t($id);
}
