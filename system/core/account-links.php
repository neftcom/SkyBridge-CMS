<?php
// SPDX-License-Identifier: MIT
// Link to existing enabled placements using exactly the ordinary account's
// current visibility and permissions. Never create a public owner session.
function cms_account_chat_links(PDO $db,object $user,object $config): array {
    require_once __DIR__.'/presentation-functions.php';
    require_once __DIR__.'/site-section-routes.php';
    if (!($user->authorized??false)||!is_int($user->id??null)||
        !cms_access_allowed($db,$user->id,'module.ai-chat.interact')||!cms_presentation_provider_ready('ai-chat')) return [];
    $out=[];
    foreach($db->query("SELECT b.id,b.page_uid,b.config_json,p.slug,p.title FROM core_page_blocks b
        JOIN core_pages p ON p.uid=b.page_uid WHERE b.module_id='ai-chat' AND b.enabled=1 AND p.published=1
        ORDER BY p.position,b.position,b.id") as $row) {
        if (!cms_module_output_allowed(cms_section_output_modes($db,$row['page_uid']),'ai-chat','history')||
            !cms_site_section_page_allowed($db,$row['page_uid'])||
            !cms_content_page_scope_allowed($db,$row['page_uid'],$user->id,cms_site_section_host_key())) continue;
        $page=Page::find($row['slug'],$config);
        if (!$page||!$page->visibleTo($user)) continue;
        $c=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        $home=$GLOBALS['cms_host']['home_uid']??'';
        $path=sps_site_page_path($row['slug'],$home!==''?(cms_page_by_uid($home,true)??$config->indexPage):$config->indexPage);
        $out[]=['title'=>($c['title']??'')!==''?$c['title']:html_entity_decode($row['title'],ENT_QUOTES|ENT_HTML5,'UTF-8'),
            'href'=>cms_local_path($path).'#block-'.(int)$row['id']];
    }
    return $out;
}

// Account shortcuts use the live canonical structure and its existing
// submission contract. Personal collections are author-filtered views, not new grants.
function cms_account_creation_links(PDO $db,object $user,object $config): array {
    require_once __DIR__.'/content-submit.php';
    require_once __DIR__.'/site-section-routes.php';
    if (!($user->authorized??false)||!is_int($user->id??null)) return [];
    $labels=['blog'=>'account_create_blog_entry','gallery'=>'account_create_gallery_entry','news'=>'account_create_news'];
    $policy=cms_function_policy($db,$db->inTransaction());
    $out=[];
    foreach(cms_query($db,"WITH masks AS (".cms_content_access_query(null)."), local_masks AS (".cms_placement_access_query(null).") SELECT s.preset,s.type_key,s.set_key,s.page_uid,s.route_path,
            b.id,b.revision,b.scope_key,b.config_json,p.slug,p.title,(m.permissions & coalesce(l.permissions,63)) AS mask
        FROM core_site_sections s JOIN core_pages p ON p.uid=s.page_uid
        JOIN core_page_blocks b ON b.id=s.block_id JOIN masks m ON m.type_key=s.type_key LEFT JOIN local_masks l ON l.block_id=b.id
        WHERE (m.permissions & coalesce(l.permissions,63) & 32)<>0 AND s.preset IN ('blog','gallery','news') AND b.module_id='@content'
        AND b.enabled=1 AND p.published=1 AND coalesce(s.host_origin,'')=?
        ORDER BY p.position,b.position,b.id",[$user->id,time(),$user->id,time(),cms_site_section_host_key()]) as $row) {
        $page=Page::find($row['slug'],$config);
        if (!$page||!$page->visibleTo($user)) continue;
        $c=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
        if (!is_array($c)||($c['type']??null)!==$row['type_key']||($c['set']??null)!==$row['set_key']||
            cms_content_selection_scope($c)!==$row['scope_key']) continue;
        $block=$row+['module_id'=>'@content','config'=>$c];
        $mask=(int)$row['mask'];
        $canCreate=($mask&2)!==0&&cms_content_submission_model($db,$c,$policy)!==null;
        $id=(int)$row['id'];$personal=in_array($row['preset'],['blog','gallery'],true);
        $title=($c['title']??'')!==''?$c['title']:html_entity_decode($row['title'],ENT_QUOTES|ENT_HTML5,'UTF-8');
        if ($personal) {
            if (cms_content_personal_kind($db,$block,$user->id)===null) continue;
            $ownUrl=$row['route_path'].'?own_'.$id.'=1';
            $mine=cms_content_page($db,cms_content_placed_selection($row+['config'=>$c])+['author_only'=>true],1,1,true,null,null,$user->id);
            if ($mine['total']>0) $out[]=['kind'=>$row['preset'],'label'=>$row['preset']==='blog'?'account_my_blog':'account_my_gallery',
                'title'=>$title,'href'=>cms_local_path($ownUrl.'#block-'.$id)];
            if ($canCreate) $out[]=['kind'=>$row['preset'],'label'=>$mine['total']===0?
                ($row['preset']==='blog'?'account_create_blog':'account_create_gallery'):$labels[$row['preset']],
                'title'=>$title,'href'=>cms_local_path($ownUrl.'&new_entry='.$id.'#block-'.$id.'-submit')];
        } elseif ($canCreate) $out[]=['kind'=>$row['preset'],'label'=>$labels[$row['preset']],
            'title'=>$title,'href'=>cms_local_path($row['route_path'].'?new_entry='.$id.'#block-'.$id.'-submit')];
    }
    return $out;
}

// A module's account workspace uses a published placement and the same page and output rights.
function cms_account_module_placement(PDO $db,object $user,object $config,string $module,string $slot,string $permission,array $settings=[]): ?array {
    require_once __DIR__.'/presentation-functions.php';
    require_once __DIR__.'/site-section-routes.php';
    if(!($user->authorized??false)||!is_int($user->id??null)||!cms_presentation_provider_ready($module)) return null;
    $key='module.'.$module.'.'.$permission;
    if(!cms_access_features($db,$user->id,[$key])[$key]) return null;
    $rows=cms_query($db,'SELECT b.id,b.page_uid,b.config_json,p.slug FROM core_page_blocks b JOIN core_pages p ON p.uid=b.page_uid
        WHERE b.module_id=? AND b.enabled=1 AND p.published=1 ORDER BY p.position,b.position,b.id',[$module]);
    foreach($rows as $row) {
        if($settings) {
            $values=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
            foreach($settings as $key=>$expected) if(($values[$key]??null)!==$expected) continue 2;
        }
        if(!cms_module_output_allowed(cms_section_output_modes($db,$row['page_uid']),$module,$slot)||
            !cms_site_section_page_allowed($db,$row['page_uid'])||
            !cms_content_page_scope_allowed($db,$row['page_uid'],$user->id,cms_site_section_host_key())) continue;
        $page=Page::find($row['slug'],$config);
        if($page&&$page->visibleTo($user)) return ['page'=>$page,'id'=>(int)$row['id']];
    }
    return null;
}
require_once __DIR__.'/account-module-tabs.php';
