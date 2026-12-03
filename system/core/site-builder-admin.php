<?php
// The install wizard uses the complete plan; administration edits one instance.
require_once __DIR__.'/site-builder.php';
require_once __DIR__.'/admin.php';
require_once __DIR__.'/theme-fields.php';

function cms_structure_url(string $tab,array $extra=[]): string {
    return 'core.php?'.http_build_query(['view'=>'site_builder','structure'=>$tab]+$extra,'','&',PHP_QUERY_RFC3986);
}
// The constructor enumerates forum placements separately from managed page
// routes. Supplementary forums keep their own block, type and catalog IDs.
function cms_structure_forum_catalog_rows(PDO $db,string $primary): array {
    $rows=[];
    $sql="SELECT b.id,b.page_uid,b.enabled,b.revision,b.config_json,p.slug,p.title AS page_title,p.published,p.access,
        s.host_origin,s.route_path,s.preset AS section_preset,s.block_id AS primary_block,t.enabled AS type_enabled,a.visibility
        FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
        JOIN core_content_types t ON t.type_key=json_extract(b.config_json,'$.type')
        JOIN core_content_access a ON a.type_key=t.type_key
        LEFT JOIN core_site_sections s ON s.page_uid=b.page_uid
        WHERE b.module_id='@content' AND json_extract(b.config_json,'$.view')='forum'
            AND (s.block_id IS NULL OR s.block_id<>b.id)
        ORDER BY p.position,b.position,b.id";
    foreach($db->query($sql) as $r) {
        $c=json_decode($r['config_json'],true,32,JSON_THROW_ON_ERROR);
        $id=(int)$r['id'];$page=$r['page_uid'];
        $route=$r['route_path']!==null?($r['host_origin']??$primary).$r['route_path']:$primary.sps_site_page_path($r['slug']);
        $settings=$r['route_path']!==null?cms_admin_structure_route_url('blocks',['id'=>$page]).'&block_id='.$id:
            'core.php?'.http_build_query(['view'=>'blocks','page_uid'=>$page,'block_id'=>$id]);
        $rows['forum-'.$id]=[
            'id'=>$id,'instance_block'=>true,'page_uid'=>$page,'revision'=>(int)$r['revision'],
            'title'=>($c['title']??'')!==''?$c['title']:cms_t('forum'),
            'location'=>html_entity_decode($r['page_title'],ENT_QUOTES|ENT_HTML5,'UTF-8'),
            'address'=>$route.'#block-'.$id,'settings_url'=>$settings,
            'enabled'=>(int)$r['enabled'],'published'=>(int)$r['published'],'access'=>(int)$r['access'],
            'active'=>(int)($r['published']&&$r['enabled']),
            'available'=>(bool)$r['type_enabled']&&cms_module_placement_allowed(cms_section_output_modes($db,$page),'@content'),
            'visibility'=>$r['visibility'],
            'public_route'=>cms_site_section_page_allowed($db,$page,$r['host_origin']??'')&&cms_content_page_scope_allowed($db,$page)
        ];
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
        $functions=cms_structure_function_catalog();
        $columns=array_filter($model['rows'],static fn($row)=>$row['token']!=='');
        if ($edit!==null) {
            if (!is_string($edit)||!isset($columns[$edit])) throw new DomainException(cms_t('mt_stale'));
            $selected=cms_structure_admin_context($db,$columns[$edit],$policy,$functions);
            $columns=[$edit=>$columns[$edit]];
        }
        if ($defaultsFor!==null&&(!is_string($defaultsFor)||!isset($columns[$defaultsFor]))) throw new DomainException(cms_t('mt_stale'));
        foreach ($columns as $uid=>&$column) {
            $column['matrix']=cms_structure_function_projection($column,$functions,$uid===$defaultsFor,$policy);
            $column['states']=$column['matrix']['states'];
        }
        unset($column);
        return compact('tabs','tab','rows','draft','selected','columns','functions','policy')+['defaults_for'=>$defaultsFor,'catalog_token'=>cms_structure_catalog_token($functions,$policy)];
    }
    if ($tab==='@blocks') {
        $types=cms_block_types();
        foreach($db->query("SELECT b.*,p.slug,p.title AS page_title,p.published,p.access,s.host_origin,s.route_path FROM core_page_blocks b
            JOIN core_pages p ON p.uid=b.page_uid LEFT JOIN core_site_sections s ON s.page_uid=p.uid
            WHERE NOT EXISTS(SELECT 1 FROM core_site_sections s WHERE s.block_id=b.id)
            AND NOT (b.module_id='@content' AND json_extract(b.config_json,'$.view')='forum') ORDER BY p.position,b.position,b.id") as $row) {
            $c=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
            $row['title']=($c['title']??'')!==''?$c['title']:($types[$row['module_id']]['label']??$row['module_id']);
            $row['address']=($row['route_path']!==null?($row['host_origin']??$primary).$row['route_path']:$primary.sps_site_page_path($row['slug'])).'#block-'.$row['id'];
            $row['settings_url']=$row['route_path']!==null
                ?cms_admin_structure_route_url('blocks',['id'=>$row['page_uid']]).'&block_id='.(int)$row['id']
                :'core.php?'.http_build_query(['view'=>'blocks','page_uid'=>$row['page_uid'],'block_id'=>$row['id']]);
            $row['location']=html_entity_decode($row['page_title'],ENT_QUOTES|ENT_HTML5,'UTF-8');
            $row['available']=isset($types[$row['module_id']])&&cms_module_placement_allowed($model['rows'][$row['page_uid']]['module_output']??[],$row['module_id']);
            $rows[]=$row;
        }
        $pages=cms_admin_pages();
        $blockTypes=array_map(static fn(array $t)=>$t['label'],$types);
        return compact('tabs','tab','rows','draft','selected','pages','blockTypes');
    }
    foreach($model['rows'] as $id=>$row) if ($row['token']!==''&&$row['preset']===$tab) {
        $rows[$id]=$row;
    }
    if ($tab==='forum'&&$edit===null) $rows+=cms_structure_forum_catalog_rows($db,$primary);
    $draft=$model['rows']['new-'.$tab]??null;
    if ($draft===null&&$requested!==$tab&&isset($model['presets'][$tab]))
        $draft=cms_site_builder_model($db,$primary,$tab)['rows']['new-'.$tab]??null;
    if ($edit!==null) {
        if (!is_string($edit)||!isset($rows[$edit])) throw new DomainException('Section not found in this structure.');
        $selected=cms_structure_admin_context($db,$rows[$edit]);
    }
    $editor=$model;
    $editor['layout_sources']=[];
    if ($selected) foreach($model['rows'] as $peer) {
        if ($peer['id']!==$selected['id']&&$peer['token']!=='')
            $editor['layout_sources'][$peer['id'].':'.$peer['token']]=$peer['title'].' · '.$peer['address'];
    }
    $editor['rows']=$selected===null?[]:[$selected['id']=>$selected];
    $editor['presets']=$tabs;
    if ($selected) {
        require_once __DIR__.'/navigation.php';
        $root=cms_active_theme_root();
        $editor['navigation']=cms_nav_admin_model($selected['id'],$root);
        $variant=cms_theme_choose_form(cms_theme_block_forms($root,'core-content'),$selected['display_variant']);
        $editor['theme_links']=cms_structure_theme_links($root,(int)$selected['block_id'],$selected['view'],$variant);
        if ($tab==='forum') {
            $editor['forum_blocks']=cms_structure_forum_blocks($db,$selected['id']);
            $editor['subforums']=[];
            foreach($editor['forum_blocks'] as &$forum) {
                $forum['theme_links']=cms_structure_theme_links($root,$forum['id'],'forum',$forum['display_variant']);
                $tree=cms_structure_forum_tree(cms_forum_groups($db,$forum['id'],cms_content_locale(),false),$forum['set']);
                foreach($tree as $key=>$node) $editor['subforums'][$key]=$node+['block_id'=>$forum['id'],'root'=>$key===$forum['set']];
            }
            unset($forum);
        }
    }
    return compact('tabs','tab','rows','draft','selected','editor');
}
function cms_structure_forum_tree(array $groups,string $root): array {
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
        if ($b['module_id']==='@content'&&($config['view']??null)==='forum'&&(int)$b['id']!==(int)($section['block_id']??0)) {
            $blocks[(int)$b['id']]=['owner'=>'@content','label'=>($config['title']??cms_t('forum')).' · #'.$b['id']];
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
    $r=cms_query($db,'SELECT s.page_uid,s.block_id,s.preset,s.type_key,s.set_key,s.host_origin,s.route_path,p.title,b.config_json FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid JOIN core_page_blocks b ON b.id=s.block_id WHERE '.$column.'=?',[$key])->fetch();
    if(!$r)return null;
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
    if (!$row||!hash_equals(cms_site_builder_token($row,cms_function_policy($db,true)),$token)) throw new DomainException('Section changed. Reload.');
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
function cms_structure_forum_blocks(PDO $db,string $page): array {
    $rows=[];
    foreach(cms_query($db,"SELECT id,config_json FROM core_page_blocks WHERE page_uid=? AND module_id='@content' AND json_extract(config_json,'$.view')='forum' ORDER BY position,id",[$page]) as $r) {
        $c=json_decode($r['config_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_string($c['set']??null)||$c['set']===''||!is_string($c['type']??null)||$c['type']==='') continue;
        $rows[]=['id'=>(int)$r['id'],'set'=>$c['set'],'type'=>$c['type'],'title'=>($c['title']??'')?:cms_t('forum'),'display_variant'=>$c['display_variant']??null];
    }
    return $rows;
}
// A new block has its own independent type and catalog. It inherits the
// page boundary but not the first forum's data or per-type permissions.
function cms_structure_add_forum_block(PDO $db,array $post): void {
    cms_transaction($db,static function(PDO $db) use($post) {
        $row=cms_structure_row($db,$post['section_uid']??null,$post['token']??null);
        if ($row['preset']!=='forum') throw new DomainException(cms_t('request_rejected'));
        $title=cms_plain_text($post['forum_title']??null,4096);
        cms_content_preset_create($db,$row['page_uid'],['complete'=>'1','preset'=>'forum','view'=>'forum','title'=>$title,
            'independent_type'=>1,'independent_catalog'=>1,'enabled'=>1]);
    });
}
function cms_structure_create_subforum(PDO $db,array $post): void {
    cms_transaction($db,static function(PDO $db) use($post) {
        $row=cms_structure_row($db,$post['section_uid']??null,$post['token']??null);
        $parent=cms_content_key($post['parent_key']??null);
        $title=cms_plain_text($post['title']??null,4096);
        $key=cms_content_key($post['draft_key']??null);
        $kind=$post['node_kind']??'catalog';
        // Resolve the submitted parent within this page's forum blocks.
        // Never allow a parent catalog from another page.
        $groups=[];
        foreach(cms_structure_forum_blocks($db,$row['page_uid']) as $forum) {
            $candidate=cms_forum_groups($db,$forum['id'],cms_content_locale(),false);
            if (isset($candidate[$parent])) {$groups=$candidate;break;}
        }
        if (!in_array($kind,['catalog','category'],true)||($groups[$parent]['kind']??null)!=='catalog'||$title===''
            ||!preg_match('/^sf_[a-f0-9]{32}$/D',$key)||$row['preset']!=='forum')
            throw new DomainException(cms_t('mt_stale'));
        $old=cms_query($db,'SELECT parent_key,title,kind FROM core_content_sets WHERE set_key=?',[$key])->fetch();
        if ($old) {
            if ($old['parent_key']!==$parent||$old['title']!==$title||$old['kind']!==$kind) throw new DomainException(cms_t('mt_stale'));
            return;
        }
        cms_query($db,"INSERT INTO core_content_sets(set_key,parent_key,title,kind) VALUES(?,?,?,?)",[$key,$parent,$title,$kind]);
    });
}
function cms_structure_create(PDO $db,array $post,string $primary): string {
    $preset=cms_content_key($post['preset']??null);
    foreach(['title','address'] as $field)
        if (!is_string($post[$field]??null)) throw new InvalidArgumentException('Incomplete structure form.');
    return cms_transaction($db,static function(PDO $db) use($preset,$post,$primary) {
        $draft=cms_site_builder_model($db,$primary,$preset)['rows']['new-'.$preset]??null;
        if (!$draft) throw new DomainException('Structure definition unavailable.');
        $draft=array_replace($draft,array_intersect_key($post,array_fill_keys(['title','address'],true)));
        $draft['active']=0; // Create a configured draft, not an accidental publication.
        return cms_site_builder_apply_inside($db,['sections_complete'=>'1','sections'=>['new-'.$preset=>$draft]],$primary,true)[0];
    });
}
function cms_structure_save_inside(PDO $db,array $post,string $primary): string {
    $uid=$post['section_uid']??null;$items=$post['sections']??null;
    if (!is_string($uid)||!preg_match('/^[a-f0-9]{32}$/D',$uid)||!is_array($items)||array_keys($items)!==[$uid]||!is_array($items[$uid]))
        throw new InvalidArgumentException('Select exactly one existing section.');
    $item=$items[$uid];
    return cms_site_builder_apply_inside($db,['sections_complete'=>'1','sections'=>[$uid=>$item]],$primary,true)[0];
}
function cms_structure_save(PDO $db,array $post,string $primary): string {
    return cms_transaction($db,static fn(PDO $db)=>cms_structure_save_inside($db,$post,$primary));
}
function cms_structure_review(PDO $db,array $post,string $primary): array {
    $db->beginTransaction();
    try {
        if (($post['review']??null)==='layout') {
            $source=$post['layout_source']??null;$target=$post['section_uid']??null;
            if (!is_string($source)||!preg_match('/^([a-f0-9]{32}):([a-f0-9]{64})$/D',$source,$match)||
                !is_string($target)||$match[1]===$target||!is_array($post['sections'][$target]??null))
                throw new InvalidArgumentException(cms_t('structure_layout_from'));
            $peer=cms_site_builder_model($db,$primary)['rows'][$match[1]]??null;
            if (!$peer||!hash_equals($peer['token'],$match[2])) throw new DomainException(cms_t('mt_stale'));
            $appearance=cms_content_layout_enums()+cms_content_field_flags()+array_flip(['view','size','show_fields']);
            foreach (cms_block_variant_fields('core-content') as $field) {
                $key=$field['key'];
                $appearance[$key]=true;
                if (!isset($field['options'][$peer[$key]])) $peer[$key]='';
            }
            $post['sections'][$target]=array_replace($post['sections'][$target],array_intersect_key($peer,$appearance));
        }
        $uid=cms_structure_save_inside($db,$post,$primary);
        $row=cms_site_builder_model($db,$primary)['rows'][$uid];
        // The form still belongs to the revision against which the review ran.
        $row['token']=$post['sections'][$uid]['token'];
        return $row;
    } finally {
        $db->rollBack();
    }
}
function cms_structure_toggle(PDO $db,array $post): string {
    return cms_transaction($db,static function(PDO $db) use($post) {
        $old=cms_structure_row($db,$post['section_uid']??null,$post['token']??null);
        $active=cms_site_builder_bool($post['active']??null);$uid=$old['page_uid'];
        if ($active&&!(int)$old['type_enabled']) throw new DomainException('Enable the content definition separately before publishing.');
        if ($active&&$old['host_origin']!==null&&$old['route_path']==='/'&&(int)$old['access']!==1)
            throw new DomainException('The homepage of an independent host must be public.');
        if (!$active&&!(int)$old['shared_forum']&&sps_page_protected_address($old['slug'],$GLOBALS['Config']->indexPage??'index'))
            throw new DomainException('Select another main page first.');
        if (cms_query($db,'UPDATE core_pages SET published=?,modified=?,revision=revision+1 WHERE uid=? AND revision=?',
            [(int)$old['shared_forum']?max($active,(int)$old['published']):$active,time(),$uid,(int)$old['page_revision']])->rowCount()!==1||
            cms_query($db,'UPDATE core_page_blocks SET enabled=?,revision=revision+1 WHERE id=? AND revision=?',
            [$active,(int)$old['block_id'],(int)$old['block_revision']])->rowCount()!==1) throw new DomainException('Section changed.');
        return $old['preset'];
    });
}
// Do not leave an invalid source ID in a combined feed when deleting a placement.
function cms_structure_check_block_dependencies(PDO $db,int $id): void {
    require_once __DIR__.'/selection-block.php';
    foreach(cms_query($db,"SELECT module_id,config_json FROM core_page_blocks WHERE module_id IN ('@content','@selection') AND id<>?",[$id]) as $r) {
        $config=json_decode($r['config_json'],true,32,JSON_THROW_ON_ERROR);
        if ($r['module_id']==='@selection'&&($config['source_scope']??'')==='selected'&&in_array($id,cms_selection_source_ids($config['selection_sources']??''),true))
            throw new DomainException('Remove this placement from selected widgets first.');
        if ($r['module_id']==='@content'&&in_array($id,cms_content_feed_source_ids($config['feed_sources']??''),true))
            throw new DomainException('Remove this placement from combined feeds first.');
    }
}
function cms_structure_delete(PDO $db,array $post): string {
    if (($post['confirm']??null)!=='1') throw new DomainException('Confirm section deletion.');
    return cms_transaction($db,static function(PDO $db) use($post) {
        $old=cms_structure_row($db,$post['section_uid']??null,$post['token']??null);$uid=$old['page_uid'];
        // Transfer the routing anchor only. The shared page, its address,
        // other instances, navigation and both material catalogs survive.
        $peer=cms_query($db,"SELECT ib.id,ib.revision,ib.config_json,it.type_key,json_extract(ib.config_json,'$.set') AS set_key
            FROM core_site_sections s CROSS JOIN ".cms_site_section_instances_sql()." WHERE s.page_uid=? AND ".cms_site_section_instance_match_sql()."
            AND ib.id<>s.block_id ORDER BY ib.enabled DESC,it.enabled DESC,ib.position,ib.id LIMIT 1",[$uid])->fetch();
        if ($peer) {
            cms_structure_check_block_dependencies($db,(int)$old['block_id']);
            $before=json_decode($old['config_json'],true,32,JSON_THROW_ON_ERROR);
            $after=json_decode($peer['config_json'],true,32,JSON_THROW_ON_ERROR);
            // Section-wide module output belongs to the address, not the removed forum.
            if (array_key_exists('module_output',$before)) $after['module_output']=$before['module_output'];
            else unset($after['module_output']);
            if (cms_query($db,'UPDATE core_page_blocks SET config_json=?,revision=revision+1 WHERE id=? AND revision=?',
                [json_encode($after,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),(int)$peer['id'],(int)$peer['revision']])->rowCount()!==1)
                throw new DomainException('Forum changed.');
            cms_query($db,'DELETE FROM core_site_sections WHERE page_uid=?',[$uid]);
            cms_query($db,'INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,host_origin,route_path) VALUES(?,?,?,?,?,?,?)',
                [$uid,(int)$peer['id'],'forum',$peer['type_key'],$peer['set_key'],$old['host_origin'],$old['route_path']]);
            if (cms_query($db,'DELETE FROM core_page_blocks WHERE id=? AND revision=?',[(int)$old['block_id'],(int)$old['block_revision']])->rowCount()!==1)
                throw new DomainException('Forum changed.');
            return 'forum';
        }
        if (sps_page_protected_address($old['slug'],$GLOBALS['Config']->indexPage??'index')) throw new DomainException('Select another main page first.');
        $page=cms_query($db,'SELECT body_json,description,keywords FROM core_pages WHERE uid=?',[$uid])->fetch();
        $seed=json_decode(cms_page_seed()['body_json'],true,32,JSON_THROW_ON_ERROR);$seed['source_html']='';
        // Never silently delete independently authored pages, translations or other blocks.
        if (json_decode($page['body_json'],true,32,JSON_THROW_ON_ERROR)!=$seed||$page['description']!==''||$page['keywords']!==''||
            cms_query($db,'SELECT 1 FROM core_page_blocks WHERE page_uid=? AND id<>?',[$uid,(int)$old['block_id']])->fetchColumn()!==false||
            cms_query($db,'SELECT 1 FROM core_page_translations WHERE page_uid=?',[$uid])->fetchColumn()!==false||
            cms_query($db,'SELECT 1 FROM core_site_hosts WHERE home_uid=? AND origin<>?',[$uid,$old['host_origin']??''])->fetchColumn()!==false)
            throw new DomainException('The landing page has independent content or dependencies. Resolve them first.');
        // Delete the instance and its own address. The common type, catalog and
        // records remain recoverable in the data editor, not in this instance list.
        cms_structure_check_block_dependencies($db,(int)$old['block_id']);
        cms_query($db,'DELETE FROM core_site_sections WHERE page_uid=?',[$uid]);
        if ($old['host_origin']!==null) cms_site_section_release_origin($db,$old['host_origin'],$uid);
        cms_query($db,'UPDATE core_navigation_groups SET revision=revision+1 WHERE group_id IN (SELECT group_id FROM core_navigation_links WHERE page_uid=?)',[$uid]);
        require_once __DIR__.'/media-references.php';
        cms_media_owner_replace_inside($db,'@page',$uid,$uid,[]);
        if (cms_query($db,'DELETE FROM core_pages WHERE uid=? AND revision=?',[$uid,(int)$old['page_revision']])->rowCount()!==1)
            throw new DomainException('Section changed.');
        return $old['preset'];
    });
}
function cms_structure_block_action(PDO $db,string $action,array $post,bool $forumOnly=false): void {
    cms_transaction($db,static function(PDO $db) use($action,$post,$forumOnly) {
        if ($action==='create_structure_block') {
            if ($forumOnly) throw new DomainException('Select a forum instance.');
            $uid=$post['page_uid']??null;$module=$post['module_id']??null;
            if (!is_string($uid)||!is_string($module)) throw new InvalidArgumentException('Select a page and a block type.');
            $types=cms_block_types(cms_section_output_modes($db,$uid),cms_function_policy($db,true));
            if (!isset($types[$module])) throw new InvalidArgumentException('Select a page and a block type.');
            $config=['title'=>cms_plain_text($post['title']??null,4096)];
            foreach($types[$module]['fields'] as $field) if (array_key_exists('default',$field)) $config[$field['key']]=$field['default'];
            $position=(int)cms_query($db,'SELECT coalesce(max(position)+1,0) FROM core_page_blocks WHERE page_uid=?',[$uid])->fetchColumn();
            cms_block_save_inside($db,['page_uid'=>$uid,'module_id'=>$module,'position'=>$position,'config'=>$config]);
            return;
        }
        $id=cms_block_int($post['block_id']??null,1);$rev=cms_block_int($post['revision']??null,1);
        $row=cms_query($db,'SELECT b.* FROM core_page_blocks b WHERE b.id=? AND b.revision=? AND NOT EXISTS(SELECT 1 FROM core_site_sections s WHERE s.block_id=b.id)',[$id,$rev])->fetch();
        if (!$row) throw new DomainException('Block changed or is a managed section.');
        if ($forumOnly&&($row['module_id']!=='@content'||(json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR)['view']??null)!=='forum'))
            throw new DomainException('Select a forum instance.');
        if ($action==='toggle_structure_block') {
            $active=cms_site_builder_bool($post['active']??null);
            if ($active&&(!cms_block_available($row['module_id'])||!cms_module_placement_current($db,$row['page_uid'],$row['module_id'])))
                throw new DomainException('Block provider unavailable.');
            $q=cms_query($db,'UPDATE core_page_blocks SET enabled=?,revision=revision+1 WHERE id=? AND revision=?',[$active,$id,$rev]);
        } elseif ($action==='delete_structure_block'&&($post['confirm']??null)==='1') {
            cms_structure_check_block_dependencies($db,$id);
            $q=cms_query($db,'DELETE FROM core_page_blocks WHERE id=? AND revision=?',[$id,$rev]);
        } else throw new InvalidArgumentException('Invalid block action or confirmation.');
        if ($q->rowCount()!==1) throw new DomainException('Block changed.');
        if ($forumOnly&&$action==='toggle_structure_block'&&$active&&cms_site_section_shared_forum($db,$row['page_uid']))
            cms_query($db,'UPDATE core_pages SET published=1,modified=?,revision=revision+1 WHERE uid=? AND published=0',[time(),$row['page_uid']]);
    });
}
