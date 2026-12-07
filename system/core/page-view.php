<?php
require_once __DIR__.'/page-tabs.php';
require_once __DIR__.'/plain-text.php';
require_once __DIR__.'/hosts.php';
require_once __DIR__.'/blocks.php';
require_once __DIR__.'/content-pages.php';
require_once __DIR__.'/content-media.php';
require_once __DIR__.'/navigation-view.php';
function cms_page_directory(object $page,object $config,bool $automatic,?array $context=null): array {
    $context??=cms_nav_context($page);$policy=$context['options']['directory_policy'];
    if ($policy==='hide'||($policy==='auto'&&!$automatic)) return [];
    $root=sps_site_template_root($config->template??'');
    return ['sections'=>cms_site_home_sections(cms_db(),$page->uid),
        'directory_form'=>cms_site_widget_form($context,$root,'section-directory')];
}
function cms_page_view(object $page,object $Config,string $MODULE_URI): ?array {
    if (!cms_db_exists()) return cms_page_view_read($page,$Config,$MODULE_URI);
    $db=cms_db();
    $read=static function(PDO $db) use($page,$Config,$MODULE_URI): ?array {
        $model=cms_page_view_read($page,$Config,$MODULE_URI);
        if ($model===null) return null;
        require_once __DIR__.'/ui-surfaces.php';
        return cms_ui_surface_page_model($db,$page,$model);
    };
    return $db->inTransaction()?$read($db):cms_transaction($db,$read);
}
function cms_page_view_read(object $page,object $Config,string $MODULE_URI): ?array {
$id=$page->id;
$actor=cms_content_access_actor($GLOBALS['User']??null);
$scopedPrivate=cms_db_exists()&&!cms_content_page_scope_allowed(cms_db(),$page->uid);
if ($scopedPrivate&&!cms_content_page_scope_allowed(cms_db(),$page->uid,$actor)) return null;
if (cms_db_exists()&&cms_content_page_bound(cms_db(),$page->uid)) {
    if ($MODULE_URI!=='/'||isset($_GET['tab'])) return null;
    $locale=cms_content_locale();$entry=cms_content_page_entry(cms_db(),$page->uid,$locale,$actor);
    if (!$entry) return null;
    require_once __DIR__.'/content-inline.php';
    $access=cms_inline_access(cms_db(),$entry['type_key'],$actor);$inline=null;
    if ($access['edit']||$access['moderate']) {
        $binding=cms_content_page_binding(cms_db(),$entry['entry_id']);
        if ($binding) $inline=cms_inline_model(cms_db(),['page_uid'=>$page->uid,'page_revision'=>$binding['revision']],$entry,$access,$locale);
    }
    $private=$inline!==null||$scopedPrivate||($page->show??'0')!=='1';
    $path=cms_local_path(sps_site_page_path($id),$locale);
    $navigation=cms_nav_empty_projection();$models=cms_block_models($page,$navigation,$Config);
    require_once __DIR__.'/search-blocks.php';
    $requested=cms_discovery_requested_resources($_GET);
    $canonicalTitle=$entry['title'];
    if($requested) {
        $resources=array_values(array_filter(array_column($models,'public_resource'),'is_array'));
        if(!$private&&count($requested)===1&&count($resources)===1) {
            $canonicalTitle=$resources[0]['title'].' · '.$canonicalTitle;
            $path=explode('#',$resources[0]['url'],2)[0];
        } else $private=true;
    }
    $directory=$id===$Config->indexPage&&!isset($_GET['tab'])&&!$page->clear?cms_page_directory($page,$Config,false,$navigation['context']):[];
    return $directory+['title'=>$canonicalTitle,'heading'=>$entry['title'],'description'=>$entry['summary'],
        'url'=>$private?null:cms_current_origin().$path,'private'=>$private,
        'bodyHtml'=>sps_publication_local_media_html($entry['body']),'translatedBody'=>null,'tabNav'=>'','tabBody'=>'',
        'activeTitle'=>'','tabContent'=>'','moduleContent'=>'','clear'=>false,'blocks'=>$models,'navigation'=>$navigation,
        'typed'=>['inline'=>$inline,'subject'=>['kind'=>'entry','id'=>$entry['entry_id'],'revision'=>$entry['revision'],'state'=>$entry['state'],'discussion_closed'=>$entry['discussion_closed']],'presentation'=>$entry['presentation'],'locale'=>$entry['body_locale'],'summary'=>$entry['summary'],
            'attributes'=>cms_content_display_fields(cms_db(),$entry,$locale,$actor)]];
}
$record=sps_article_read(sps_data_path('pages/page_'.$id.'.dat'));
$tabs=!$page->clear && $MODULE_URI==='/'?cms_page_authored_tabs($record):[];
$active=sps_site_selected_tab($tabs);
if (isset($_GET['tab']) && !$page->clear && $MODULE_URI==='/' && !$active) {
    return null;
}
$title=cms_html_plain_text((string)($page->title ?: $page->name));
$heading=cms_html_plain_text((string)($page->name));
$url=cms_current_origin().($MODULE_URI==='/'?sps_site_page_path($id):'/'.rawurlencode($id).$MODULE_URI);
$params=[];
if ($active && $active['id']!==$tabs[0]['id']) {$params['tab']=$active['id'];$title=$active['title'].' · '.$title;}
if (isset($_GET['lang']) && is_string($_GET['lang']) && isset(cms_languages()[$_GET['lang']])) $params['lang']=$_GET['lang'];
if ($params) $url.='?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
$personalRequest=false;
foreach($_GET as $key=>$value) if (is_string($key)&&preg_match('/^own_[1-9]\\d*$/D',$key)) {$personalRequest=true;break;}
if ($personalRequest) header('Cache-Control: private, no-store');
$private=$personalRequest||$scopedPrivate||($page->show ?? '0')!=='1';

    $translation=!$page->clear && !$tabs?cms_translation($page->uid,cms_content_locale()):null;
    $description=cms_html_plain_text((string)($page->description));
    $bodyHtml='';
    if (!$page->clear && !$tabs) {
        if ($translation!==null) {
            if ($translation['title']!=='') $title=$heading=$translation['title'];
            if ($translation['description']!=='') $description=$translation['description'];
            if ($translation['body']==='') $translation['body']=null;
        }
        if (($translation['body']??null)===null) $bodyHtml=sps_publication_local_media_html(sps_article_html($record));
    }
    $navigation=cms_nav_empty_projection();
    if (!$page->clear&&$MODULE_URI==='/') $models=cms_block_models($page,$navigation,$Config);
    else {$models=[];$navigation=cms_nav_projection($page,$Config);}
    $tabNav=$tabs&&$active?sps_site_tab_nav($id,$tabs,$active['id'],
        cms_site_widget_form($navigation['context'],cms_active_theme_root(),'page-tabs')):'';
    $tabBody=$tabs&&$active?sps_site_tab_body($id,$active):'';
    $details=[];$requestedDetails=0;
    foreach($_GET as $key=>$value) if (is_string($key)&&preg_match('/^pi_[1-9]\d*$/D',$key)) ++$requestedDetails;
    foreach($models as $model) if ($model['view']==='core-content'&&!empty($model['data']['detail'])&&count($model['data']['items'])===1)
        $details[]=['block'=>$model['id'],'item'=>$model['data']['items'][0]];
    if ($requestedDetails===1&&count($details)===1) {
        $detail=$details[0];$item=$detail['item'];$title=$item['title'].' · '.$title;
        if ($item['summary']!=='') $description=$item['summary'];
        $params=['pi_'.$detail['block']=>$item['id']]+$params;
        $url=cms_current_origin().sps_site_page_path($id).'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
    } elseif ($requestedDetails>0) $private=true;
    // Dynamic provider details use exactly the same identity and URL
    // projection as the shared public-address catalogue.
    require_once __DIR__.'/search-blocks.php';
    $moduleRequests=cms_discovery_requested_resources($_GET);
    if($moduleRequests) {
        $resources=array_values(array_filter(array_column($models,'public_resource'),'is_array'));
        if(!$requestedDetails&&!isset($_GET['tab'])&&count($moduleRequests)===1&&count($resources)===1&&!$private) {
            $resource=$resources[0];
            $title=$resource['title'].' · '.$title;
            $url=cms_current_origin().explode('#',$resource['url'],2)[0];
        } else $private=true;
    }

    $directory=$id===$Config->indexPage&&!$page->clear&&$MODULE_URI==='/'&&!$requestedDetails&&!isset($_GET['tab'])&&cms_db_exists()
        ?cms_page_directory($page,$Config,!$tabs&&!$models,$navigation['context']):[];
    return $directory+['title'=>$title,'heading'=>$heading,'description'=>$description,'url'=>$private?null:$url,'private'=>$private,
        'bodyHtml'=>$bodyHtml,'translatedBody'=>$translation['body']??null,'tabNav'=>$tabNav,'tabBody'=>$tabBody,
        'activeTitle'=>$active['title']??'','tabContent'=>$active&&$active['id']===$tabs[0]['id']?$page->content:'',
        'moduleContent'=>$page->content,'clear'=>$page->clear,'blocks'=>$models,'navigation'=>$navigation,
        'sections'=>[]];
}
