<?php
require_once dirname(__DIR__,2).'/modules/publication/catalog.php';
require_once dirname(__DIR__,2).'/modules/sps-expert/sections.php';
require_once __DIR__.'/blocks.php';
require_once __DIR__.'/content-pages.php';
require_once __DIR__.'/content-media.php';
function cms_page_view(object $page,object $Config,string $MODULE_URI): ?array {
$id=$page->id;
$actor=cms_content_access_actor($GLOBALS['User']??null);
$scopedPrivate=cms_db_exists()&&!cms_content_page_scope_allowed(cms_db(),$page->uid);
if ($scopedPrivate&&!cms_content_page_scope_allowed(cms_db(),$page->uid,$actor)) return null;
if (cms_db_exists()&&cms_content_page_bound(cms_db(),$page->uid)) {
    if ($MODULE_URI!=='/'||isset($_GET['tab'])) return null;
    $locale=cms_content_locale();$entry=cms_content_page_entry(cms_db(),$page->uid,$locale,$actor);
    if (!$entry) return null;
    $private=$scopedPrivate||($page->show??'0')!=='1';
    $path=cms_local_path(sps_site_page_path($id),$locale);
    return ['title'=>$entry['title'],'heading'=>$entry['title'],'description'=>$entry['summary'],
        'url'=>$private?null:sps_origin().$path,'private'=>$private,
        'bodyHtml'=>sps_publication_local_media_html($entry['body']),'translatedBody'=>null,'legacyBlocks'=>'','tabNav'=>'','tabBody'=>'',
        'activeTitle'=>'','tabContent'=>'','moduleContent'=>'','clear'=>false,'blocks'=>cms_block_models($page),'contact'=>false,
        'typed'=>['presentation'=>$entry['presentation'],'locale'=>$entry['body_locale'],'summary'=>$entry['summary'],
            'attributes'=>cms_content_display_fields(cms_db(),$entry,$locale,$actor)]];
}
$record=sps_article_read(sps_data_path('pages/page_'.$id.'.dat'));
$tabs=!$page->clear && $MODULE_URI==='/'?sps_site_public_tabs($id,$record):[];
$active=sps_site_selected_tab($tabs);
if (isset($_GET['tab']) && !$page->clear && $MODULE_URI==='/' && !$active) {
    return null;
}
$title=base_minimal_plain($page->title ?: $page->name);
$heading=base_minimal_plain($page->name);
$url=sps_origin().($MODULE_URI==='/'?sps_site_page_path($id):'/'.rawurlencode($id).$MODULE_URI);
$params=[];
if ($active && $active['id']!==$tabs[0]['id']) {$params['tab']=$active['id'];$title=$active['title'].' · '.$title;}
if (isset($_GET['lang']) && is_string($_GET['lang']) && isset(cms_languages()[$_GET['lang']])) $params['lang']=$_GET['lang'];
if ($params) $url.='?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
$private=$scopedPrivate||($page->show ?? '0')!=='1';

    $translation=!$page->clear && !$tabs?cms_translation($page->uid,cms_content_locale()):null;
    $description=base_minimal_plain($page->description);
    $bodyHtml='';
    if (!$page->clear && !$tabs) {
        if ($translation!==null) {
            $title=$heading=$translation['title'];$description=$translation['description'];
            $bodyHtml='';
        } else $bodyHtml=sps_publication_local_media_html(sps_competence_public_html(sps_article_html($record)));
    }
    $legacyBlocks='';
    $tabNav=$tabs&&$active?sps_site_tab_nav($id,$tabs,$active['id']):'';
    $tabBody=$tabs&&$active?sps_site_tab_body($id,$active):'';
    $models=!$page->clear&&$MODULE_URI==='/'?cms_block_models($page):[];
    $details=[];$requestedDetails=0;
    foreach($_GET as $key=>$value) if (is_string($key)&&preg_match('/^pi_[1-9]\d*$/D',$key)) ++$requestedDetails;
    foreach($models as $model) if (in_array($model['view'],['materials','profiles','gallery','core-content'],true)&&!empty($model['data']['detail'])&&count($model['data']['items'])===1)
        $details[]=['block'=>$model['id'],'item'=>$model['data']['items'][0]];
    if ($requestedDetails===1&&count($details)===1) {
        $detail=$details[0];$item=$detail['item'];$title=$item['title'].' · '.$title;
        if ($item['summary']!=='') $description=$item['summary'];
        $params=['pi_'.$detail['block']=>$item['id']]+$params;
        $url=sps_origin().sps_site_page_path($id).'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
    } elseif ($requestedDetails>0) $private=true;
    return ['title'=>$title,'heading'=>$heading,'description'=>$description,'url'=>$private?null:$url,'private'=>$private,
        'bodyHtml'=>$bodyHtml,'translatedBody'=>$translation['body']??null,'legacyBlocks'=>$legacyBlocks,'tabNav'=>$tabNav,'tabBody'=>$tabBody,
        'activeTitle'=>$active['title']??'','tabContent'=>$active&&$active['id']===$tabs[0]['id']?$page->content:'',
        'moduleContent'=>$page->content,'clear'=>$page->clear,'blocks'=>$models,
        'contact'=>!$page->clear&&$MODULE_URI==='/'&&sps_site_layout_handler($Config->template,$page->template)==='base-minimal.contacts'];
}
