<?php
require_once __DIR__.'/navigation.php';
require_once __DIR__.'/theme-contract.php';
require_once dirname(__DIR__).'/site-templates.php';

require_once __DIR__.'/navigation-plan.php';

// Group settings and inherited scope are read once per batch. No WeakMap
// can retain an authorized menu across a later database snapshot.
function cms_nav_contexts(?PDO $db,object $page,array $groups): array {
    $groups=array_values(array_unique(array_map('cms_nav_id',$groups)));
    $raw=array_fill_keys($groups,'');
    if ($db) foreach(array_chunk($groups,400) as $batch) {
        $bind=implode(',',array_fill(0,count($batch),'?'));
        foreach(cms_query($db,"SELECT group_id,content FROM core_navigation_groups WHERE kind='links' AND group_id IN ($bind)",$batch) as $row)
            $raw[$row['group_id']]=$row['content'];
    }
    $out=[];$fallback=null;$fallbackRead=false;
    foreach($groups as $group) {
        $options=cms_nav_options((string)$raw[$group]);$scope=$page->uid??'';
        $overrides=$options['sections']+$options['section_widgets'];
        if ($scope!==''&&$db&&$overrides&&!isset($overrides[$scope])) {
            if (!$fallbackRead) {
                require_once __DIR__.'/site-section-routes.php';
                $fallback=cms_query($db,'SELECT CASE WHEN count(DISTINCT i.page_uid)=1 THEN min(i.page_uid) ELSE NULL END
                    FROM core_content_pages p JOIN core_content_entries e ON e.entry_id=p.entry_id
                    JOIN ('.cms_site_section_instance_relation_sql(false,$db).') i ON i.type_key=e.type_key
                    JOIN core_site_sections s ON s.page_uid=i.page_uid WHERE p.page_uid=? AND coalesce(s.host_origin,\'\')=?',[$scope,cms_site_section_host_key()])->fetchColumn()?:'';
                $fallbackRead=true;
            }
            $scope=$fallback;
        }
        $out[$group]=['options'=>$options,'scope'=>$scope];
    }
    return $out;
}
function cms_nav_context(object $page,string $group='gorizont'): array {
    return cms_nav_contexts(cms_page_db(),$page,[$group])[$group];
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
function cms_header_search(object $page,object $config,?string $override=null,?array $context=null): string {
    $root=sps_site_template_root($config->template??'');
    $form=cms_site_widget_form($context??cms_nav_context($page),$root,'header-search',$override);
    if ($form===null||$form==='menu'||($page->id??'')==='search') return '';
    return cms_site_widget_render($root,'header-search',$form,['action'=>'/search','language'=>cms_locale()]);
}
// The page renderer supplies one verified viewer and one database snapshot.
function cms_nav_read_models(?PDO $db,object $page,object $config,array $groups,?int $actor): array {
    $root=sps_site_template_root($config->template??'');
    $contexts=cms_nav_contexts($db,$page,$groups);
    $links=cms_nav_public_menus($db,$page,$config,$groups,$actor);
    $out=[];
    foreach($groups as $group) {
        $context=$contexts[$group];$items=$links[$group];
        if ($group==='gorizont'&&!Page::exists('search')&&
            (in_array(cms_site_widget_form($context,$root,'header-search'),[null,'menu'],true)||$page->id==='search'))
            $items[]=['id'=>-1,'label'=>cms_t('search'),'href'=>cms_local_path('/search'),'current'=>$page->id==='search'];
        $model=cms_nav_tree($items,$context['options'])+[
            'breadcrumb_form'=>cms_site_widget_form($context,$root,'breadcrumbs'),
            'view'=>$context['options']['view'],'sectionView'=>$context['options']['sections'][$context['scope']]??null];
        $out[$group]=compact('model','context');
    }
    return $out;
}
function cms_nav_empty_projection(): array {
    $context=['options'=>cms_nav_options(''),'scope'=>''];
    return ['model'=>cms_nav_tree([],$context['options'])+['breadcrumb_form'=>null,'view'=>'list','sectionView'=>null],'context'=>$context];
}
function cms_nav_projection(object $page,object $config,string $group='gorizont'): array {
    require_once __DIR__.'/api.php';
    return cms_core_api_call('navigation.group.render',['group'=>$group],CmsCoreApiContext::pageRender(cms_page_db(),$page,$config));
}
function cms_nav_model(object $page,object $config,string $group): array {
    return cms_nav_projection($page,$config,$group)['model'];
}

// Only a registered theme and its declared navigation file can supply executable markup.
function cms_nav_block(object $page,object $config,string $group='gorizont',?string $form=null,?string &$currentLabel=null,?array $model=null): string {
    $root=sps_site_template_root($config->template??'');
    $model??=cms_nav_model($page,$config,$group);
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
        'data_requests'=>['page.render'=>['navigation.group.render']],
        'requests'=>static fn(array $block,object $page): array=>['navigation'=>['operation'=>'navigation.group.render','input'=>['group'=>cms_nav_id($block['config']['group'])]]],
        'model'=>static function(array $block,object $page,array $data): array {
            return $data['navigation']['model']+['title'=>$block['config']['title'],'placement'=>(int)$block['id']];
        }];
}
