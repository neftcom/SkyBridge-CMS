<?php
require_once __DIR__.'/navigation.php';
require_once __DIR__.'/theme-contract.php';
require_once dirname(__DIR__).'/site-templates.php';

// Navigation and widgets share the same structure override and read group settings once per request.
function cms_nav_context(object $page,string $group='gorizont'): array {
    static $cache=null;
    $cache??=new WeakMap();
    if (!isset($cache[$page])) $cache[$page]=[];
    if (isset($cache[$page][$group])) return $cache[$page][$group];
    $db=cms_page_db();
    $raw=$db?cms_query($db,'SELECT content FROM core_navigation_groups WHERE group_id=? AND kind=?',[$group,'links'])->fetchColumn():'';
    $options=cms_nav_options((string)$raw);
    $scope=$page->uid??'';
    $overrides=$options['sections']+$options['section_widgets'];
    if ($scope!==''&&$db&&$overrides&&!isset($overrides[$scope])) {
        $scope=cms_query($db,'SELECT s.page_uid FROM core_content_pages p JOIN core_content_entries e ON e.entry_id=p.entry_id
            JOIN core_site_sections s ON s.type_key=e.type_key WHERE p.page_uid=?',[$scope])->fetchColumn()?:'';
    }
    return $cache[$page][$group]=['options'=>$options,'scope'=>$scope];
}
function cms_site_widget_form(array $context,string $root,string $widget,?string $override=null): ?string {
    $options=$context['options'];
    return cms_theme_choose_form(cms_theme_block_forms($root,$widget),$override,
        $options['section_widgets'][$context['scope']][$widget]??null,$options['widgets'][$widget]??null);
}
function cms_site_widget_render(string $root,string $widget,?string $form,array $model): string {
    if ($form===null||!isset(sps_site_widget_labels()[$widget])) return '';
    $file=cms_theme_variant_file($root,$widget,$form,'blocks/'.$widget.'.php');
    if ($file===null) return '';
    ob_start();try {require $file;return ob_get_contents();} finally {ob_end_clean();}
}
function cms_header_search(object $page,object $config,?string $override=null): string {
    $root=sps_site_template_root($config->template??'');
    $form=cms_site_widget_form(cms_nav_context($page),$root,'header-search',$override);
    if ($form===null||$form==='menu'||($page->id??'')==='search') return '';
    return cms_site_widget_render($root,'header-search',$form,['action'=>'/search','language'=>cms_locale()]);
}
// Every link and parent used below was already checked for this visitor.
function cms_nav_model(object $page,object $config,string $group,?string $root=null): array {
    static $cache=null;
    $cache??=new WeakMap();
    if (!isset($cache[$page])) $cache[$page]=[];
    $root??=sps_site_template_root($config->template??'');
    $cacheKey=$group.'|'.$root;
    if (isset($cache[$page][$cacheKey])) return $cache[$page][$cacheKey];
    $context=cms_nav_context($page,$group);$options=$context['options'];
    $links=$group==='gorizont'?$page->menuModel($config):cms_nav_public_menu($page,$config,$group);
    if ($group==='gorizont'&&!Page::exists('search')&&
        (in_array(cms_site_widget_form($context,$root,'header-search'),[null,'menu'],true)||$page->id==='search')) $links[]=['id'=>-1,'label'=>cms_t('search'),'href'=>cms_local_path('/search'),'current'=>$page->id==='search'];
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
    $roots=$children[0]??[];$path=array_reverse(array_keys($trail));
    $levels=$roots?[$roots]:[];
    foreach ($path as $ancestor) if (!empty($children[$ancestor])) $levels[]=$children[$ancestor];
    $branch=count($path)>1?[array_slice($path,-2)]:($roots?[$roots]:[]);
    if ($current!==null&&!empty($children[$current])) $branch[]=$children[$current];
    return $cache[$page][$cacheKey]=['items'=>$items,'children'=>$children,'current'=>$current,
        'breadcrumb_form'=>cms_site_widget_form($context,$root,'breadcrumbs'),'trail'=>$trail,'view'=>$options['view'],
        'levels'=>$levels,'branch'=>$branch,'sectionView'=>$options['sections'][$context['scope']]??null];
}

// Only a registered theme and its declared navigation file can supply executable markup.
function cms_nav_block(object $page,object $config,string $group='gorizont',?string $form=null,?string &$currentLabel=null): string {
    $root=sps_site_template_root($config->template??'');
    $model=cms_nav_model($page,$config,$group,$root);
    $currentLabel=$model['items'][$model['current']]['label']??$currentLabel;
    return cms_nav_render_model($root,$model,$form==='breadcrumbs'?'breadcrumbs':'navigation',$form==='breadcrumbs'?null:$form);
}
function cms_nav_render_model(string $root,array $model,string $block,?string $variant=null): string {
    if (!$model['items']) return '';
    if ($block==='breadcrumbs') {
        if (count($model['trail'])<2) return '';
        $form=cms_theme_choose_form(cms_theme_block_forms($root,'breadcrumbs'),$variant,$model['breadcrumb_form']);
        if ($form!==null) return cms_site_widget_render($root,'breadcrumbs',$form,$model);
        $form='breadcrumbs'; // Earlier registered themes draw the trail in navigation.php.
    } else {
        $form=cms_theme_choose_form(cms_theme_block_forms($root,'navigation'),$variant,$model['sectionView'],$model['view']);
    }
    $file=cms_theme_variant_file($root,'navigation',$form,'blocks/navigation.php');
    if ($file===null) throw new RuntimeException('Navigation template unavailable.');
    ob_start();
    try {require $file;return ob_get_clean();}
    catch (Throwable $e) {ob_end_clean();throw $e;}
}
// A page placement and the header use the same permission-filtered model and theme.
function cms_nav_placement_contract(string $view): array {
    $options=static function(): array {
        $groups=[];
        foreach (cms_nav_groups() as $g) if ($g['kind']==='links')
            $groups[$g['group_id']]=$g['group_id']==='gorizont'?cms_t('menu'):($g['title']?:$g['group_id']);
        return $groups;
    };
    return ['view'=>$view,'options'=>$options,
        'fields'=>static fn($groups)=>[['key'=>'group','type'=>'select','label'=>cms_t('menu'),'default'=>'gorizont','options'=>$groups,'empty'=>false]],
        'validate'=>static function(array $input) {
            $group=cms_nav_id($input['group']??'gorizont');
            if ((cms_nav_group($group)['kind']??null)!=='links') throw new DomainException(cms_t('structure_not_available'));
            return ['title'=>cms_plain_text($input['title']??'',4096,true),'group'=>$group];
        },
        'model'=>static function(array $block,object $page) {
            $group=$block['config']['group'];
            return cms_nav_model($page,$GLOBALS['Config'],$group)+['title'=>$block['config']['title'],'placement'=>(int)$block['id']];
        }];
}
