<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-branding-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return in_array($id,['file_manager','site-editor','content-blocks','sitemap','feeds'],true);}
}
require $source.'/system/core/blocks.php';
require $source.'/system/core/branding.php';
putenv('SPS_SITE_URL=https://example.test');
$GLOBALS['cms_host']=['origin'=>'https://example.test','primary'=>true,'locale'=>null,'home_uid'=>''];
function brand_check(bool $ok,string $label): void {if (!$ok) throw new LogicException($label);}
function brand_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){return;}throw new LogicException('Invalid branding accepted');}
$db=cms_db();
$uid=sps_page_read_metadata('index')['uid'];
$block=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>1,'enabled'=>1,'config'=>['type'=>'news','set'=>'','view'=>'cards','feed_format'=>'both','feed_size'=>10]]);
$initial=cms_branding_model($db);
brand_check($initial['logo_path']===''&&$initial['icon_path']===''&&$initial['rss_block_id']===null,'empty defaults');
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4////fwAJ+wP9KobjigAAAABJRU5ErkJggg==',true);
require_once __DIR__.'/media-record-fixture.php';
$logoFile=fixture_media($db,'logo.png',$png)['address'];$logoUrl=cms_media_url($logoFile);
$fakeUrl=cms_media_url(fixture_media($db,'fake.png','not an image')['address']);
$input=['complete'=>'1','logo_path'=>$logoUrl,'icon_path'=>$logoUrl,'rss_block_id'=>(string)$block,'json_block_id'=>(string)$block,'revision'=>'1','confirm_public'=>'1'];
brand_reject(fn()=>cms_branding_save($db,array_replace($input,['confirm_public'=>''])));
brand_reject(fn()=>cms_branding_save($db,array_replace($input,['logo_path'=>$fakeUrl])));
brand_check(cms_branding_model($db)===$initial,'rejection does not write');
cms_branding_save($db,$input);
brand_check(cms_branding_model($db)['revision']==2,'optimistic revision');
brand_check(cms_media_marks(DR,[$logoFile],$db)[$logoUrl]===true,'explicit media claim');
brand_check(count(cms_branding_public()['feeds'])===2,'current public footer feeds');
brand_reject(fn()=>cms_branding_save($db,$input));
cms_query($db,'UPDATE core_page_blocks SET enabled=0 WHERE id=?',[$block]);
brand_check(cms_branding_public()['feeds']===[],'hidden feed not exposed');
brand_check(cms_branding_public()['logo_path']===$logoUrl,'independent image');
brand_check((glob(DR.'/data/temp/media-projection/*')?:[])===[],'branding releases verified projections');
cms_transaction($db,static function(PDO $db) use($logoUrl): void {
    $images=cms_branding_resolve_many($db,['logo_path'=>$logoUrl,'icon_path'=>$logoUrl],true);
    brand_check($images===['logo_path'=>$logoUrl,'icon_path'=>$logoUrl],'same logical image serves both public roles');
});
brand_reject(fn()=>cms_branding_save($db,array_replace($input,['revision'=>'2'])));
cms_query($db,'DELETE FROM core_page_blocks WHERE id=?',[$block]);
brand_check(cms_branding_model($db)['rss_block_id']===null,'deleted feed detached');
cms_branding_save($db,['complete'=>'1','logo_path'=>'','icon_path'=>'','rss_block_id'=>'','json_block_id'=>'','revision'=>'2']);
brand_check(cms_media_marks(DR,[$logoFile],$db)[$logoUrl]===false,'cleared branding revokes claim');
brand_check(cms_branding_public()['logo_path']==='','neutral fallback');
echo "PASS: branding ownership, revocation, source selection, revision and neutral fallback.\n";
