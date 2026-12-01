<?php
require_once __DIR__.'/navigation.php';
require_once __DIR__.'/theme-contract.php';
require_once dirname(__DIR__).'/site-templates.php';

// Each node in the model is already visible to this visitor. An inaccessible ancestor is never rendered.
function cms_nav_model(object $page,object $config,string $group): array {
    $db=cms_page_db();
    $raw=$db?cms_query($db,'SELECT content FROM core_navigation_groups WHERE group_id=? AND kind=?',[$group,'links'])->fetchColumn():'';
    $options=cms_nav_options((string)$raw);
    $links=$group==='gorizont'?$page->menuModel($config):cms_nav_public_menu($page,$config,$group);
    if ($group==='gorizont'&&!Page::exists('search')) $links[]=['id'=>-1,'label'=>cms_t('search'),'href'=>cms_local_path('/search'),'current'=>$page->id==='search'];
    $items=[];$children=[];$current=null;
    foreach ($links as $i=>$link) {
        $id=$link['id']??(-2-$i);$items[$id]=$link;
        if ($link['current']) $current=$id;
    }
    foreach ($items as $id=>$item) {
        $parent=$options['parents'][$id]??0;
        $children[isset($items[$parent])?$parent:0][]=$id;
    }
    $trail=[];$id=$current;
    while ($id!==null&&isset($items[$id])&&!isset($trail[$id])) {
        $trail[$id]=true;$id=$options['parents'][$id]??null;
    }
    $uid=$page->uid??'';
    $scope=$uid;
    if ($uid!==''&&$db&&$options['sections']&&!isset($options['sections'][$scope])) {
        $scope=cms_query($db,'SELECT s.page_uid FROM core_content_pages p JOIN core_content_entries e ON e.entry_id=p.entry_id
            JOIN core_site_sections s ON s.type_key=e.type_key WHERE p.page_uid=?',[$uid])->fetchColumn()?:'';
    }
    return ['items'=>$items,'children'=>$children,'trail'=>$trail,'view'=>$options['view'],
        'sectionView'=>$options['sections'][$scope]??null];
}

// Only a registered theme and its declared navigation file can supply executable markup.
function cms_nav_block(object $page,object $config,string $group='gorizont',?string $form=null): string {
    static $cache=null;
    $cache??=new WeakMap();
    if (!isset($cache[$page])) $cache[$page]=[];
    $model=$cache[$page][$group]??=cms_nav_model($page,$config,$group);
    $root=sps_site_template_root($config->template??'');
    if ($form!=='breadcrumbs') {
        $variants=cms_theme_block_forms($root,'navigation');
        $form=cms_theme_choose_form($variants,$form,$model['sectionView'],$model['view']);
    } elseif (count($model['trail'])<2) return '';
    $file=cms_theme_file($root,'blocks/navigation.php');
    if ($file===null) throw new RuntimeException('Navigation template unavailable.');
    ob_start();
    try {require $file;return ob_get_clean();}
    catch (Throwable $e) {ob_end_clean();throw $e;}
}
