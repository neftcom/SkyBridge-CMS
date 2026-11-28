<?php
require_once dirname(__DIR__,2).'/modules/publication/catalog.php';
require_once dirname(__DIR__,2).'/modules/sps-expert/sections.php';
require_once __DIR__.'/blocks.php';
function cms_page_view(object $page,object $Config,string $MODULE_URI): ?array {
$id=$page->id;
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
$key=array_search($page->module,sps_feed_modules(),true);
if ($page->clear && $MODULE_URI==='/' && in_array($key,['news','jobs','scientific'],true)) {
    $q='id-'.$key;if (System::validPath($_GET[$q] ?? null)) $params[$q]=$_GET[$q];
}
if (!$page->clear && $key!==false) {
    $number=filter_var($_GET['archive-page'] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($number>1) $params['archive-page']=$number;
    if ($key==='jobs' && sps_job_topic_valid($_GET['topic'] ?? null)) $params['topic']=$_GET['topic'];
}
if (!$page->clear) foreach (($active['blocks'] ?? $record['page_blocks'] ?? []) as $block) {
    if (!str_starts_with($block,'pub-')) continue;
    $section=substr($block,4);
    if (!isset(sps_publication_sections()[$section]) || !sps_publication_showcase_enabled($section) || sps_publication_showcase($section)['mode']!=='feature') continue;
    $number=filter_var($_GET['item-'.$section] ?? 1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if ($number>1) $params['item-'.$section]=$number;
}
if (isset($_GET['lang']) && is_string($_GET['lang']) && isset(cms_languages()[$_GET['lang']])) $params['lang']=$_GET['lang'];
if ($params) $url.='?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
$private=($page->show ?? '0')!=='1';

    $translation=!$page->clear && !$tabs?cms_translation($page->uid,cms_content_locale()):null;
    $description=base_minimal_plain($page->description);
    $bodyHtml='';
    if (!$page->clear && !$tabs) {
        if ($translation!==null) {
            $title=$heading=$translation['title'];$description=$translation['description'];
            $bodyHtml='';
        } else $bodyHtml=sps_publication_local_media_html(sps_competence_public_html(sps_article_html($record)));
    }
    $legacyBlocks=!$page->clear&&!$tabs?sps_site_render_blocks($record['page_blocks']??[],$record['source_html']??'',false):'';
    $tabNav=$tabs&&$active?sps_site_tab_nav($id,$tabs,$active['id']):'';
    $tabBody=$tabs&&$active?sps_site_tab_body($id,$active):'';
    $models=!$page->clear&&$MODULE_URI==='/'?cms_block_models($page):[];
    $details=[];$requestedDetails=0;
    foreach($_GET as $key=>$value) if (is_string($key)&&preg_match('/^pi_[1-9]\d*$/D',$key)) ++$requestedDetails;
    foreach($models as $model) if (in_array($model['view'],['materials','profiles','gallery'],true)&&!empty($model['data']['detail'])&&count($model['data']['items'])===1)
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
