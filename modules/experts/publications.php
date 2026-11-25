<?php
require_once dirname(__DIR__).'/sps-expert/sections.php';

function sps_expert_catalog($selection=null) {
    $catalog=[];
    foreach (['jobs','scientific','news'] as $section) {
        $module=sps_feed_modules()[$section];
        if (!($page=sps_feed_section($module))) continue;
        foreach (sps_records($page) as $record) {
            $key=$section.':'.$record['id'];
            if ($selection!==null && !isset($selection[$key])) continue;
            $catalog[$key]=['title'=>$record['title'],'path'=>substr($record['url'],strlen(sps_origin()))];
        }
    }
    return $catalog;
}
function sps_expert_publications_field($id=null) {
    $row=$id===null?[]:(sps_site_rows('experts')[$id] ?? []);
    $keys=explode(',',trim($row[6] ?? ''));
    $html='<details><summary>Связанные работы и публикации</summary><input name="has_materials" type="hidden" value="1">';
    foreach (sps_expert_catalog() as $key=>$item)
        $html.='<label style="display:block"><input type="checkbox" name="material_refs[]" value="'.sps_site_h($key).'"'
            .(in_array($key,$keys,true)?' checked':'').'> '.sps_site_h($item['title']).'</label>';
    return $html.'</details>';
}
function sps_expert_publications_value($id) {
    if (!isset($_POST['has_materials'])) return trim(sps_site_rows('experts')[$id][6] ?? '');
    $requested=$_POST['material_refs'] ?? [];
    if (!is_array($requested)) throw new RuntimeException('Проверьте выбранные публикации.');
    foreach ($requested as $key) if (!is_string($key) || !preg_match('/^(news|jobs|scientific):[A-Za-z0-9._-]+$/D',$key))
        throw new RuntimeException('Неизвестная публикация.');
    $catalog=sps_expert_catalog(array_fill_keys($requested,true));
    if (array_diff($requested,array_keys($catalog))) throw new RuntimeException('Публикация больше недоступна.');
    return implode(',',array_keys($catalog));
}
function sps_expert_publications_html($id) {
    $list=trim(sps_site_rows('experts')[$id][6] ?? '');
    if ($list==='') return '';
    $items=sps_expert_catalog(array_fill_keys(explode(',',$list),true));
    if (!$items) return '';
    $html='<h2>Работы и публикации</h2><ul>';
    foreach ($items as $item) $html.='<li><a href="'.sps_site_h($item['path']).'">'.sps_site_h($item['title']).'</a></li>';
    return $html.'</ul>';
}
