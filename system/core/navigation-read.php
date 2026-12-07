<?php
function cms_nav_public_menu(object $page,object $config,string $group='gorizont'): array {
    $db=cms_page_db();
    $read=static function() use($db,$page,$config,$group): array {
        require_once __DIR__.'/content-access.php';
        $actor=$db?cms_account_session_actor($db):null;
        return cms_nav_public_menus($db,$page,$config,[$group],$actor)[$group];
    };
    return $db&&!$db->inTransaction()?cms_transaction($db,static fn(PDO $db)=>$read()):$read();
}
function cms_nav_public_menus(?PDO $db,object $page,object $config,array $groups,?int $actor): array {
    if ($db!==null&&($db!==cms_db()||!$db->inTransaction())) throw new LogicException('Navigation snapshot required.');
    require_once __DIR__.'/site-section-routes.php';
    require_once __DIR__.'/content-pages.php';
    $user=(object)['authorized'=>$actor!==null,'id'=>$actor];
    $targets=[];$routes=[];$titles=[];$routeList=null;
    $target=static function(string $slug) use(&$targets,$config,$user): ?object {
        if (!array_key_exists($slug,$targets)) {
            $p=Page::find($slug,$config);
            $targets[$slug]=$p&&$p->visibleTo($user)?$p:null;
        }
        return $targets[$slug];
    };
    $out=[];$allLinks=cms_nav_links_many($db,$groups);$localized=[];
    // Use one bounded query per identity batch in the existing read snapshot.
    if ($db) {
        $uids=[];
        foreach($allLinks as $links) foreach($links as $link)
            if ($link['page_uid']!==null) $uids[$link['page_uid']]=true;
        foreach(array_chunk(array_keys($uids),400) as $batch) {
            $bind=implode(',',array_fill(0,count($batch),'?'));
            foreach(cms_query($db,'SELECT subject,title FROM core_content_translations WHERE locale=? AND subject IN ('.$bind.') AND title<>\'\'',
                [cms_content_locale(),...$batch]) as $row) $localized[$row['subject']]=$row['title'];
        }
    }
    foreach($allLinks as $group=>$links) {
        $out[$group]=[];
        foreach($links as $link) {
            $label=$link['label'];$current=false;
            if ($link['page_uid']!==null) {
                if (!is_string($link['slug'])||!($p=$target($link['slug']))) continue;
                $sourceName=html_entity_decode(strip_tags($p->name),ENT_QUOTES|ENT_HTML5,'UTF-8');
                if ($p->id==='index'&&$label===cms_page_seed()['name']) $label=$sourceName;
                if (($label===''||$label===$sourceName)&&isset($localized[$p->uid]))
                    $label=$localized[$p->uid];
                if (!array_key_exists($p->uid,$routes)) $routes[$p->uid]=$db?cms_site_section_route($db,$p->uid):null;
                $route=$routes[$p->uid];
                if ($route&&($route['host_origin']??'')!==cms_site_section_host_key()) {
                    $href=cms_site_section_public_link($route,cms_primary_origin());
                    if ($href===null) continue;
                    $out[$group][]=['id'=>(int)$link['id'],'href'=>$href,'label'=>$label,'current'=>false];continue;
                }
                if ($route===null&&cms_site_section_host_key()!==''&&$p->uid!==($GLOBALS['cms_host']['home_uid']??'')) {
                    $href=cms_content_location_href(['slug'=>$p->id,'block'=>null],'',cms_content_locale());
                } else $href=cms_local_path($route['route_path']??sps_site_page_path($p->id,$config->indexPage??'index'));
                $current=($page->id??null)===$p->id;
                if ($label===''&&$db) {
                    if (!array_key_exists($p->uid,$titles)) {
                        $entry=cms_content_page_entry($db,$p->uid,cms_content_locale(),$actor);
                        $titles[$p->uid]=$entry['title']??'';
                    }
                    $label=$titles[$p->uid];
                }
            } else {
                $href=Page::menuHttpUrl($link['url']);
                if ($href==='') continue;
                $routeList??=sps_page_route_list();
                $id=Page::menuTargetId('http',$href,$routeList);
                if ($id!==null&&!$target($id)) continue;
            }
            $out[$group][]=['id'=>(int)$link['id'],'href'=>$href,'label'=>$label,'current'=>$current];
        }
    }
    return $out;
}
function cms_nav_admin_model(string $scope='',?string $root=null): array {
    $root??=cms_active_theme_root();
    $groups=cms_nav_groups();$db=cms_page_db();$pages=[];$links=[];
    if ($scope==='') {
        $rows=$db?$db->query('SELECT p.uid,p.slug,p.name,e.title AS object_title FROM core_pages p
            LEFT JOIN core_content_pages cp ON cp.page_uid=p.uid LEFT JOIN core_content_entries e ON e.entry_id=cp.entry_id
            ORDER BY p.position,p.uid'):[cms_page_seed()];
        foreach ($rows as $r) {
            $name=$r['object_title']??html_entity_decode(strip_tags($r['name']),ENT_QUOTES|ENT_HTML5,'UTF-8');
            $pages[$r['uid']]=$name.' · /'.$r['slug'];
        }
        $rows=$db?$db->query('SELECT n.*,p.slug FROM core_navigation_links n LEFT JOIN core_pages p ON p.uid=n.page_uid ORDER BY n.group_id,n.position,n.id'):cms_nav_links('gorizont');
        foreach($rows as $r) $links[$r['group_id']][]=$r;
    } else $groups=array_values(array_filter($groups,static fn($g)=>$g['kind']==='links'));
    $views=cms_theme_block_forms($root,'navigation');
    $widgets=sps_site_widget_forms($root,$scope!=='');
    foreach ($groups as &$g) {
        $g['links']=$links[$g['group_id']]??[];
        if ($g['kind']!=='links') continue;
        $o=$g['options']=cms_nav_options($g['content']);
        $choices=['navigation'=>cms_theme_choose_form($views,$o['sections'][$scope]??null,$o['view'])];
        if ($g['group_id']==='gorizont') foreach ($widgets as $widget=>$spec)
            $choices[$widget]=cms_theme_choose_form($spec['forms'],$o['section_widgets'][$scope][$widget]??null,$o['widgets'][$widget]??null);
        foreach ($choices as $block=>$form) {
            $path=cms_theme_variant_file($root,$block,$form,'blocks/'.$block.'.php');
            if ($path!==null) $g['editor_urls'][$block]=cms_theme_editor_url($root,substr($path,strlen($root)+1));
        }
    }
    unset($g);
    return ['groups'=>$groups,'pages'=>$pages,'views'=>$views,'widget_forms'=>$widgets];
}
