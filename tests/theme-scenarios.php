<?php
require_once __DIR__.'/document-fixture.php';
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-theme-scenarios-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);mkdir(DR.'/data/media',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return in_array($id,['file_manager','site-editor','content-blocks','sitemap'],true);}
}
require $source.'/system/core/blocks.php';
require $source.'/system/core/theme-contract.php';
require $source.'/system/core/search-blocks.php';
putenv('SPS_SITE_URL=https://example.test');
$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true,'locale'=>null,'home_uid'=>''];
$n=0;function scenario(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function render_models(array $models,string $root): string {
    ob_start();try {foreach($models as $model) cms_theme_render_block($root,$model);return ob_get_contents();}
    finally {ob_end_clean();}
}
$db=cms_db();
sps_storage_json_write(DR.'/data/config/languages.json',['default'=>'en','digest'=>'en']);
$uid=sps_page_read_metadata('index')['uid'];$page=(object)['id'=>'index','uid'=>$uid];
$type=cms_content_type_save($db,['type_key'=>'theme-fixture','title'=>'Fixture type','revision'=>0,'enabled'=>1,'comments'=>1]);
foreach([['picture','image',true],['number','number',true],['starts_on','date',true],['private_note','text',false]] as [$key,$kind,$public]) {
    $f=['type_key'=>$type,'type_revision'=>cms_content_type($db,$type)['revision'],'field_key'=>$key,'title'=>$key,'field_type'=>$kind];
    if ($public) $f['public']=1;
    cms_content_field_save($db,$f);
}
$revision=cms_content_type($db,$type)['revision'];
$set=cms_content_set_save($db,['set_key'=>'theme-catalog','title'=>'Fixture catalog','revision'=>0,'kind'=>'catalog']);
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4////fwAJ+wP9KobjigAAAABJRU5ErkJggg==',true);
require_once __DIR__.'/media-record-fixture.php';
$fixtureAddress=fixture_media($db,'fixture.png',$png)['address'];
$fixtureUrl=cms_media_url($fixtureAddress);
$post=['type_key'=>$type,'type_revision'=>$revision,'entry_id'=>'','revision'=>0,'title'=>'Visible & item','summary'=>'Public summary',
    'body'=>'<p>Published fixture body</p>','locale'=>'en','state'=>'published','values'=>['picture'=>$fixtureUrl,'number'=>'42','starts_on'=>'2026-12-03','private_note'=>'SECRET-FIXTURE'],'sets'=>[$set]];
$id=cms_content_save($db,$post);
cms_content_save($db,array_replace($post,['title'=>'Draft fixture','state'=>'draft']));
cms_content_save($db,array_replace($post,['title'=>'Outside fixture','sets'=>[]]));
$ids=[];
foreach(array_keys(cms_theme_collection_contracts()) as $position=>$mode) {
    $config=['type'=>$type,'set'=>$set,'view'=>$mode,'show_fields'=>1,'image_field'=>'picture'];
    if ($mode==='feed') $config['feed_format']='both';
    if ($mode==='agenda') $config['date_field']='starts_on';
    $ids[$mode]=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>$position+1,'enabled'=>1,'config'=>$config]);
}
$theme=$source.'/templates/base-minimal';
$models=cms_block_models($page);
scenario(count($models)===count(cms_theme_collection_contracts()),'same type across all collection views');
foreach($models as $m) {
    scenario($m['view']==='core-content'&&count($m['data']['items'])===1&&$m['data']['items'][0]['id']===$id,'same identity and filtered collection');
    $html=render_models([$m],$theme);
    scenario(str_contains($html,'data-content-view="'.$m['data']['mode'].'"'),'actual view rendered');
    if ($m['data']['mode']==='agenda') scenario(str_contains($html,'datetime="2026-12-03"'),'event date from authorized field');
    scenario(str_contains($html,'Visible &amp; item')&&!str_contains($html,'SECRET-FIXTURE')&&!str_contains($html,'Draft fixture')&&!str_contains($html,'Outside fixture'),'publication and field access');
}
scenario(cms_media_marks(DR,[$fixtureAddress])===[$fixtureUrl=>true],'public image through actual placement');
scenario(count(iterator_to_array(cms_search_block_items('core-content'),false))===1,'search deduplicates common identity');
foreach(cms_theme_collection_contracts() as $mode=>[$label,$detailView]) {
    $_GET=['pi_'.$ids[$mode]=>$id];
    $models=cms_block_models($page);$detail=array_values(array_filter($models,static fn($b)=>(int)$b['id']===$ids[$mode]))[0];
    $html=render_models([$detail],$theme);
    scenario(str_contains($html,'data-content-view="'.$detailView.'"')&&str_contains($html,'Published fixture body')&&!str_contains($html,'SECRET-FIXTURE'),'detail and public fields '.$mode);
    scenario(!str_contains($html,'value="content_comment"'),'guest cannot submit a reply '.$mode);
}
// Follow the discussion links from two collection views of the same material.
$forum=$ids['forum'];$blog=$ids['blog'];
cms_query($db,"UPDATE core_page_blocks SET config_json=json_set(config_json,'$.comment_size',1,'$.pin',?) WHERE id=?",[$id,$forum]);
foreach ([1=>null,2=>1] as $no=>$parent) {
    cms_fixture_document_insert($db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at,thread_id,reply_no,parent_reply)
        VALUES(?,?, '', 'Visible reply','en','published',0,?,?, ?,?,?)",['c-'.bin2hex(random_bytes(16)),$type,$no,$no,$id,$no,$parent]);
}
$_GET=[];$indices=array_column(cms_block_models($page),null,'id');$lists=array_column($indices,'data','id');
scenario($lists[$forum]['items'][0]['pinned']&&str_contains(render_models([$indices[$forum]],$theme),cms_t('forum_pinned')),'pinned forum topic marked in the collection');
$link=parse_url($lists[$forum]['items'][0]['last_reply_href']);
parse_str($link['query'],$_GET);
scenario((string)$_GET['ft_'.$forum]==='2','latest reply opens the second page');
$opened=array_column(cms_block_models($page),null,'id');
scenario(str_contains(render_models([$opened[$forum]],$theme),'id="'.$link['fragment'].'"'),'latest reply anchor exists on this page');
$pager=$opened[$forum]['data']['comment_pager'];
scenario($pager['number']===2&&count($pager['page_links'])===2&&str_contains($pager['page_links'][1],'pi_'.$forum.'='.$id),'numbered discussion links preserve topic identity');
$long=cms_block_page_links(50,1000000,static fn($n)=>'/p/'.$n);
scenario(array_keys($long)===[1,48,49,50,51,52,1000000],'direct pagination covers first, last and nearby pages only');
$reply=$opened[$forum]['data']['comments'][0];
scenario($reply['permalink']===$lists[$forum]['items'][0]['last_reply_href'],'reply permalink agrees with forum index');
$parent=parse_url($reply['parent_href']);parse_str($parent['query'],$_GET);
$parentBlock=array_column(cms_block_models($page),null,'id')[$forum];
scenario((string)$_GET['ft_'.$forum]==='1'&&str_contains(render_models([$parentBlock],$theme),'id="'.$parent['fragment'].'"'),'quoted reply opens the visible parent on its own page');
$link=parse_url($lists[$blog]['items'][0]['comments_href']);parse_str($link['query'],$_GET);
$opened=array_column(cms_block_models($page),null,'id');
scenario($lists[$blog]['items'][0]['comment_count']===2&&str_contains(render_models([$opened[$blog]],$theme),'id="'.$link['fragment'].'"'),'blog count opens the visible discussion');
cms_query($db,"UPDATE core_content_entries SET state='archived' WHERE thread_id=? AND reply_no=1",[$id]);
$_GET=[];$lists=array_column(cms_block_models($page),'data','id');
scenario(!isset($lists[$forum]['items'][0]['last_reply_href'])&&$lists[$blog]['items'][0]['comment_count']===0,'hidden ancestor removes both activity and count');
// A detail and its neighbor links remember the collection page, including other block parameters.
$gallery=$ids['gallery'];
cms_query($db,"UPDATE core_page_blocks SET config_json=json_set(config_json,'$.size',1) WHERE id=?",[$gallery]);
$other=cms_content_save($db,array_replace($post,['title'=>'Second gallery item','position'=>2]));
$_GET=['bp_'.$gallery=>'2','bp_999'=>'3'];
$galleryModel=static fn()=>array_column(cms_block_models($page),'data','id')[$gallery];
$m=$galleryModel();
scenario($m['number']===2&&str_contains($m['items'][0]['href'],'bp_'.$gallery.'=2'),'second gallery page links to detail with context');
$_GET['pi_'.$gallery]=$m['items'][0]['id'];$m=$galleryModel();
scenario(str_contains($m['back'],'bp_'.$gallery.'=2')&&str_contains($m['back'],'bp_999=3')&&!str_contains($m['back'],'pi_'.$gallery.'='),'return to filtered page without selection');
scenario(count($m['neighbors'])===1&&str_contains(reset($m['neighbors']),'bp_'.$gallery.'=2'),'adjacent photograph preserves return page');
scenario(count($m['neighbor_titles'])===1&&trim(reset($m['neighbor_titles']))!=='','navigation names the visible neighboring photo');
scenario($m['photo_position']===[2,2],'gallery ordinal across collection pages excludes drafts and outside items');
$galleryBlock=array_column(cms_block_models($page),null,'id')[$gallery];
scenario(str_contains(render_models([$galleryBlock],$theme),sprintf(cms_t('gallery_position'),2,2)),'photo position rendered in the gallery navigation');
cms_content_save($db,array_replace($post,['entry_id'=>$other,'revision'=>1,'state'=>'archived']));
$_GET=[];
cms_query($db,"UPDATE core_content_access SET visibility='registered' WHERE type_key=?",[$type]);
scenario(cms_block_models($page)===[],'guest cannot render restricted structure');
scenario(cms_media_marks(DR,[$fixtureAddress])===[$fixtureUrl=>false],'restriction revokes file access');
scenario(iterator_to_array(cms_search_block_items('core-content'),false)===[],'restriction revokes discovery');
cms_query($db,"UPDATE core_content_access SET visibility='public' WHERE type_key=?",[$type]);
cms_content_save($db,array_replace($post,['entry_id'=>$id,'revision'=>1,'state'=>'archived']));
foreach(cms_block_models($page) as $m) scenario($m['data']['items']===[],'archived record disappears in all modes');
scenario($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n SQL-to-template, placement, visibility, file and search scenarios.\n";
