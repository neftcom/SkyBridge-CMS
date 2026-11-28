<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-feeds-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);mkdir(DR.'/data/media',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return in_array($id,['file_manager','site-editor','content-blocks','mod.sitemap'],true);}
}
require $source.'/system/core/blocks.php';
require $source.'/system/core/content-feeds.php';
putenv('SPS_SITE_URL=https://example.test');
$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true,'locale'=>null,'home_uid'=>''];
function feed_contract_check(bool $ok,string $label): void {if (!$ok) throw new LogicException($label);}
$db=cms_db();$uid=sps_page_read_metadata('index')['uid'];
$set=cms_content_set_save($db,['set_key'=>'feed-fixture','title'=>'Feed','revision'=>0,'kind'=>'catalog']);
$post=['type_key'=>'article','type_revision'=>cms_content_type($db,'article')['revision'],'entry_id'=>'','revision'=>0,'title'=>'Visible','summary'=>'Public summary','body'=>'','locale'=>'en','state'=>'published','values'=>[],'sets'=>[$set]];
$id=cms_content_save($db,$post);
cms_content_save($db,array_replace($post,['title'=>'Draft','state'=>'draft']));
cms_content_save($db,array_replace($post,['title'=>'Outside','sets'=>[]]));
$config=['type'=>'article','set'=>$set,'view'=>'cards','feed_format'=>'both','feed_size'=>10];
$block=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>1,'enabled'=>1,'config'=>$config]);
$m=cms_content_feed_model($db,$block,'rss','en');
feed_contract_check($m!==null&&count($m['items'])===1&&$m['items'][0]['title']==='Visible','only published matching records');
feed_contract_check(str_contains($m['items'][0]['url'],'pi_'.$block.'='.$id),'correct placement URL');
feed_contract_check(count(cms_content_feed_links($db,$block,'en'))===2,'both feed links');
cms_query($db,'UPDATE core_page_blocks SET enabled=0 WHERE id=?',[$block]);
feed_contract_check(cms_content_feed_model($db,$block,'rss','en')===null,'disabled block denied');
cms_query($db,'UPDATE core_page_blocks SET enabled=1 WHERE id=?',[$block]);
cms_query($db,'UPDATE core_pages SET access=2 WHERE uid=?',[$uid]);
feed_contract_check(cms_content_feed_model($db,$block,'json','en')===null,'private page denied');
cms_query($db,'UPDATE core_pages SET access=1 WHERE uid=?',[$uid]);
cms_query($db,"UPDATE core_content_access SET visibility='registered' WHERE type_key='article'");
feed_contract_check(cms_content_feed_model($db,$block,'rss','en')===null,'private content type denied');
cms_query($db,"UPDATE core_content_access SET visibility='public' WHERE type_key='article'");
cms_content_save($db,array_replace($post,['entry_id'=>$id,'revision'=>1,'state'=>'archived']));
feed_contract_check(cms_content_feed_model($db,$block,'rss','en')['items']===[],'revoked publication disappears');
echo "PASS: anonymous feeds, placement and revocation.\n";
