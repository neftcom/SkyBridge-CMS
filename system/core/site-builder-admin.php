<?php
require_once __DIR__.'/site-builder-structures.php';
require_once __DIR__.'/site-builder-review.php';
// The install wizard uses the complete plan; administration edits one instance.
require_once __DIR__.'/site-builder.php';
require_once __DIR__.'/admin.php';
require_once __DIR__.'/theme-fields.php';

function cms_structure_url(string $tab,array $extra=[]): string {
    return 'core.php?'.http_build_query(['view'=>'site_builder','structure'=>$tab]+$extra,'','&',PHP_QUERY_RFC3986);
}
// One projection for ordinary blocks and secondary managed instances.
// A view may reuse a type/catalog; only actual instances own route authority.
function cms_structure_block_catalog(PDO $db,string $primary,?string $profile,array $types=[],array $sections=[],?array $policy=null): array {
    $rows=[];
    foreach(cms_query($db,cms_site_section_block_catalog_sql($profile!==null,$db),$profile===null?[]:[$profile]) as $r) {
        $c=json_decode($r['config_json'],true,32,JSON_THROW_ON_ERROR);
        $id=(int)$r['id'];$page=$r['page_uid'];$module=$r['module_id'];
        $route=$r['route_path']!==null?($r['host_origin']??$primary).$r['route_path']:$primary.sps_site_page_path($r['slug']);
        $settings=$r['route_path']!==null?cms_admin_structure_route_url('blocks',['id'=>$page]).'&block_id='.$id:
            'core.php?'.http_build_query(['view'=>'blocks','page_uid'=>$page,'block_id'=>$id]);
        $viewLabel=$module==='@content'?cms_content_view_labels()[$c['view']??'']??null:null;
        $label=$viewLabel===null?($types[$module]['label']??$module):cms_t($viewLabel);
        $available=$profile!==null||isset($types[$module]);
        if ($module==='@content'&&($c['type']??'')!=='') $available=$available&&(bool)$r['type_enabled'];
        $row=['id'=>$id,'page_uid'=>$page,'revision'=>(int)$r['revision'],
            'title'=>($c['title']??'')!==''?$c['title']:$label,
            'location'=>html_entity_decode($r['page_title'],ENT_QUOTES|ENT_HTML5,'UTF-8'),
            'address'=>$route.'#block-'.$id,'settings_url'=>$settings,
            'enabled'=>(int)$r['enabled'],'published'=>(int)$r['published'],'access'=>(int)$r['access'],
            'active'=>(int)($r['published']&&$r['enabled']),
            'available'=>$available&&cms_module_placement_allowed($sections[$page]['module_output']??[],$module,$policy),
            'visibility'=>$r['visibility']??'public','public_route'=>(bool)$r['public_route']]+$r;
        if ($profile!==null) $rows[$profile.'-'.$id]=['instance_block'=>true]+$row;
        else $rows[]=$row;
    }
    return $rows;
}
function cms_structure_catalog(PDO $db,string $primary,$tab,$edit=null,$defaultsFor=null): array {
    $requested=is_string($tab)?$tab:'forum';
    if ($requested==='@blocks'&&$edit!==null) throw new DomainException(cms_t('request_rejected'));
    if ($requested==='@functions') {
        if ($edit!==null&&(!is_string($edit)||!preg_match('/^[a-f0-9]{32}$/D',$edit))) throw new DomainException(cms_t('mt_stale'));
        $model=cms_site_builder_matrix_model($db,$primary,$edit,cms_function_policy($db,true));
    } else $model=cms_site_builder_model($db,$primary,$requested);
    $tabs=$model['presets'];
    foreach($model['rows'] as $r) if ($r['token']!=='')
        $tabs[$r['preset']]??=cms_t('ctype_'.$r['preset'])==='ctype_'.$r['preset']?$r['preset']:cms_t('ctype_'.$r['preset']);
    $tabs=$requested==='@blocks'?['@blocks'=>cms_t('admin_page_blocks')]:['@functions'=>cms_t('structure_functions')]+$tabs;
    if (!is_string($tab)||!isset($tabs[$tab])) $tab=isset($tabs['forum'])?'forum':array_key_first($tabs);
    $rows=[];$draft=null;$selected=null;
    if ($tab==='@functions') {
        $policy=$model['policy'];
        $feedCatalog=cms_content_feed_provider_catalog(['rss','json']);
        $activity=null;
        if (class_exists('Module',false)) {
            $ids=array_values(array_unique([...array_keys(cms_presentation_module_blocks()),...array_values($feedCatalog)]));
            $activity=is_callable(['Module','enabledMany'])?Module::enabledMany($ids):
                array_combine($ids,array_map(static fn($id)=>Module::enabled($id),$ids));
        }
        $functions=cms_structure_function_catalog($activity);
        $columns=array_filter($model['rows'],static fn($row)=>$row['token']!=='');
        if ($edit!==null) {
            if (!is_string($edit)||!isset($columns[$edit])) throw new DomainException(cms_t('mt_stale'));
            $selected=cms_structure_admin_context($db,$columns[$edit],$policy,$functions);
            $columns=[$edit=>$columns[$edit]];
        }
        if ($defaultsFor!==null&&(!is_string($defaultsFor)||!isset($columns[$defaultsFor]))) throw new DomainException(cms_t('mt_stale'));
        $feedProviders=cms_content_feed_providers(['rss','json'],$activity);
        foreach ($columns as $uid=>&$column) {
            $column['matrix']=cms_structure_function_projection($column,$functions,$uid===$defaultsFor,$policy,$feedProviders);
            $column['states']=$column['matrix']['states'];
        }
        unset($column);
        return compact('tabs','tab','rows','draft','selected','columns','functions','policy')+['defaults_for'=>$defaultsFor,'catalog_token'=>cms_function_policy_token($functions,$policy)];
    }
    if ($tab==='@blocks') {
        $types=cms_block_types();
        $rows=cms_structure_block_catalog($db,$primary,null,$types,$model['rows'],$model['policy']);
        $pages=cms_admin_pages();
        $blockTypes=array_map(static fn(array $t)=>$t['label'],$types);
        return compact('tabs','tab','rows','draft','selected','pages','blockTypes');
    }
    foreach($model['rows'] as $id=>$row) if ($row['token']!==''&&$row['preset']===$tab) {
        $rows[$id]=$row;
    }
    if ($edit===null&&in_array($tab,cms_presentation_capability_keys('section_instances',true),true))
        $rows+=cms_structure_block_catalog($db,$primary,$tab,[],$model['rows'],$model['policy']);
    $draft=$model['rows']['new-'.$tab]??null;
    if ($draft===null&&$requested!==$tab&&isset($model['presets'][$tab]))
        $draft=cms_site_builder_model($db,$primary,$tab)['rows']['new-'.$tab]??null;
    if ($edit!==null) {
        if (!is_string($edit)||!isset($rows[$edit])) throw new DomainException('Section not found in this structure.');
        $selected=cms_structure_admin_context($db,$rows[$edit]);
    }
    $sources=cms_site_builder_sources($db);
    $editor=$model;
    $editor['sources']=$sources;
    $editor['layout_sources']=[];
    if ($selected) foreach($model['rows'] as $peer) {
        if ($peer['token']!==''&&$peer['id']!==$selected['id'])
            $editor['layout_sources'][$peer['id'].':'.$peer['token']]=$peer['title'].' · '.$peer['address'];
    }
    $editor['rows']=$selected===null?[]:[$selected['id']=>$selected];
    $editor['presets']=$tabs;
    if ($selected) {
        require_once __DIR__.'/navigation.php';
        $root=cms_active_theme_root();
        $editor['navigation']=cms_nav_admin_model($selected['id'],$root);
        $editor['source_placements']=cms_structure_source_placements($db,$selected['id']);
        $variant=cms_theme_choose_form(cms_theme_block_forms($root,'core-content'),$selected['display_variant']);
        $editor['theme_links']=cms_structure_theme_links($root,(int)$selected['block_id'],$selected['view'],$variant);
        if (in_array($tab,cms_presentation_capability_keys('section_instances',true),true)) {
            $editor['forum_blocks']=cms_structure_nested_placements($db,$selected['id']);
            $groupTrees=cms_content_placement_groups_many($db,array_column($editor['forum_blocks'],'id'),cms_content_locale(),false);
            $editor['subforums']=[];
            foreach($editor['forum_blocks'] as &$forum) {
                $forum['theme_links']=cms_structure_theme_links($root,$forum['id'],$forum['view'],$forum['display_variant']);
                $tree=cms_structure_group_tree($groupTrees[$forum['id']]??[],$forum['set']);
                $forum['groups']=$tree;
                foreach($tree as $key=>$node) $editor['subforums'][$key]??=$node;
            }
            unset($forum);
        }
    }
    return compact('tabs','tab','rows','draft','selected','editor','sources');
}
function cms_structure_group_tree(array $groups,string $root): array {
    $children=[];
    foreach ($groups as $key=>$node) $children[$node['parent']??''][]=$key;
    $out=[];$stack=[[$root,'']];
    while ($stack) {
        [$key,$prefix]=array_pop($stack);
        if (!isset($groups[$key])||isset($out[$key])) continue;
        $path=$prefix===''?$groups[$key]['title']:$prefix.' / '.$groups[$key]['title'];
        $out[$key]=$groups[$key]+['path'=>$path];
        foreach (array_reverse($children[$key]??[]) as $child) $stack[]=[$child,$path];
    }
    return $out;
}
// Build the sidebar from the effective matrix and the existing placements.
// Unavailable providers keep their rows and data, but do not get a settings link.
function cms_structure_admin_context(PDO $db,array $section,?array $policy=null,?array $catalog=null,?array $modes=null): array {
    $modes??=$section['module_output']??cms_section_output_modes($db,$section['id']);
    $providers=cms_structure_provider_choices($modes,$policy??cms_function_policy($db),$catalog);
    $blocks=[];
    foreach(cms_query($db,'SELECT id,module_id,config_json FROM core_page_blocks WHERE page_uid=? ORDER BY position,id',[$section['id']]) as $b) {
        $config=json_decode($b['config_json'],true,32,JSON_THROW_ON_ERROR);
        if ($b['module_id']==='@content'&&(int)$b['id']!==(int)($section['block_id']??0)) {
            $label=cms_content_view_labels()[$config['view']??'']??'content_view';
            $blocks[(int)$b['id']]=['owner'=>'@content','label'=>(($config['title']??'')!==''?$config['title']:cms_t($label)).' · #'.$b['id']];
            continue;
        }
        if (!isset($providers[$b['module_id']])) continue;
        $title=$config['title']??'';
        $blocks[(int)$b['id']]=['owner'=>$b['module_id'],'label'=>$providers[$b['module_id']].' · '.($title!==''?$title.' · ':'').'#'.$b['id']];
    }
    $section['settings_blocks']=$blocks;
    return $section;
}
function cms_structure_navigation(PDO $db,string $key,bool $byUid=false): ?array {
    $column=$byUid?'s.page_uid':'s.type_key';
    if (!$byUid) {
        $typeSql=cms_database_placement_type_sql($db);
        $q=cms_query($db,"SELECT id FROM core_page_blocks WHERE module_id='@content' AND $typeSql=? LIMIT 2",[$key]);
        try {if(count($q->fetchAll(PDO::FETCH_COLUMN))>1) return null;}
        finally {$q->closeCursor();}
    }
    $rows=cms_query($db,'SELECT s.page_uid,s.block_id,s.preset,s.type_key,s.set_key,s.host_origin,s.route_path,p.title,b.config_json FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid JOIN core_page_blocks b ON b.id=s.block_id WHERE '.$column.'=? LIMIT 2',[$key])->fetchAll();
    if(count($rows)!==1)return null; // Shared type has no unique route context.
    $r=$rows[0];
    $modes=json_decode($r['config_json'],true,32,JSON_THROW_ON_ERROR)['module_output']??[];
    return cms_structure_admin_context($db,['id'=>$r['page_uid'],'block_id'=>(int)$r['block_id'],'preset'=>$r['preset'],'title'=>html_entity_decode($r['title'],ENT_QUOTES|ENT_HTML5,'UTF-8'),
        'type_key'=>$r['type_key'],'address'=>($r['host_origin']??cms_primary_origin()).$r['route_path']]+cms_structure_settings_links($r),null,null,$modes);
}
function cms_structure_settings_scope(PDO $db,$uid,array $query,array $post): array {
    $section=is_string($uid)&&preg_match('/^[a-f0-9]{32}$/D',$uid)?cms_structure_navigation($db,$uid,true):null;
    if (!$section) throw new DomainException(cms_t('request_rejected'));
    foreach ([$query,$post] as $input) {
        foreach (['ctype','type_key'] as $name) {
            if (array_key_exists($name,$input)&&$input[$name]!==$section['type_key']) throw new DomainException(cms_t('request_rejected'));
        }
        if (array_key_exists('section_uid',$input)&&$input['section_uid']!==$uid) throw new DomainException(cms_t('request_rejected'));
    }
    return $section;
}
function cms_structure_row(PDO $db,$uid,$token): array {
    if (!is_string($uid)||!preg_match('/^[a-f0-9]{32}$/D',$uid)||!is_string($token)) throw new InvalidArgumentException('Invalid section.');
    $row=cms_site_builder_rows($db,$uid)[$uid]??null;
    if (!$row||!hash_equals(cms_function_policy_token($row,cms_function_policy($db,true)),$token)) throw new DomainException('Section changed. Reload.');
    return $row;
}
// The wrapper and the actual collection/detail files are different
// presentation layers. Always expose the real collection and detail paths.
function cms_structure_theme_links(string $root,int $id,string $mode,?string $variant=null): array {
    $variant=cms_theme_choose_form(cms_theme_block_forms($root,'core-content'),$variant);
    $links=[];
    foreach([false,true] as $detail) {
        $view=cms_theme_content_view(['mode'=>$mode,'detail'=>$detail]);
        $file=cms_theme_content_path($view,$root,$variant);
        if ($file!==null&&in_array($view,cms_theme_file_views($file,$root),true))
            $links[$file]=cms_theme_editor_url($root,$file,$id.':'.$view);
    }
    return $links;
}
