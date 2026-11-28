<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-catalogs-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);mkdir(DR.'/data/media',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return in_array($id,['documents','file_manager'],true);}
}
require $source.'/system/core/blocks.php';
require $source.'/modules/publication/block-model.php';
require $source.'/system/core/search-blocks.php';
require $source.'/system/content-trash.php';
function catalog_check($ok,$label): void {if (!$ok) throw new LogicException($label);}
function catalog_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){return;}throw new LogicException('Invalid catalog operation accepted');}
$db=cms_db();
$uid=sps_page_read_metadata('index')['uid'];
$closed=cms_catalog_save('documents',['title'=>'Closed','scope_key'=>'','revision'=>0]);
$open=cms_catalog_save('documents',['title'=>'Open','scope_key'=>'','revision'=>0,'public'=>1]);
$dir=sps_module_data('documents');
if(!is_dir($dir)) mkdir($dir,0700,true);
$list=$dir.'/list.dat';$body=$dir.'/txt-first.dat';$row='first^First^/files/secret.pdf^^';
file_put_contents(DR.'/data/media/secret.pdf','fixture');
$form=cms_catalog_form('documents',null);
$change=cms_catalog_change('documents',null,'first',['catalog_revision'=>$form['revision'],'catalog_scopes'=>[$closed]]);
sps_storage_write_batch([$body=>'<p>Body</p>',$list=>$row."\n"],[],$change);
catalog_check(cms_catalog_memberships($db,'documents','first')===[$closed],'explicit membership overrides default');
$main=cms_block_save(['page_uid'=>$uid,'module_id'=>'documents','block_id'=>0,'revision'=>0,'position'=>1,'enabled'=>1,'config'=>['catalog'=>'catalog','size'=>20]]);
$privateBlock=cms_block_save(['page_uid'=>$uid,'module_id'=>'documents','block_id'=>0,'revision'=>0,'position'=>2,'enabled'=>1,'config'=>['catalog'=>$closed,'size'=>20]]);
$publicBlock=cms_block_save(['page_uid'=>$uid,'module_id'=>'documents','block_id'=>0,'revision'=>0,'position'=>3,'enabled'=>1,'config'=>['catalog'=>$open,'size'=>20]]);
catalog_check(cms_material_rows('documents',1,20)['total']===0,'default scope does not include unrelated record');
catalog_check(cms_material_rows('documents',1,20,'newest','first',$closed)['total']===0,'closed detail unavailable');
catalog_check(!cms_media_marks(DR,['secret.pdf'])['/files/secret.pdf'],'file denied despite unrelated public placement');
catalog_check(iterator_to_array(cms_search_block_items('document'),false)===[],'closed search');
$form=cms_catalog_form('documents','first');
$change=cms_catalog_change('documents','first','first',['catalog_revision'=>$form['revision'],'catalog_scopes'=>[$closed,$open]]);
sps_storage_write_batch([$list=>$row."\n"],[$list=>$row."\n"],$change);
catalog_check(cms_material_rows('documents',1,20,'newest','first',$open)['total']===1,'public detail available');
catalog_check(cms_media_marks(DR,['secret.pdf'])['/files/secret.pdf'],'file access through actual membership');
$found=iterator_to_array(cms_search_block_items('document'),false);
catalog_check(count($found)===1&&str_contains($found[0]['url'],'pi_'.$publicBlock.'='),'search link belongs to public scope');
catalog_reject(fn()=>sps_storage_write_batch([$list=>$row."\n"],[$list=>$row."\n"],$change));
catalog_reject(fn()=>cms_catalog_delete('documents',['scope_key'=>$open,'revision'=>1]));
cms_catalog_save('documents',['scope_key'=>$open,'title'=>'Open','revision'=>1]);
catalog_check(!cms_media_marks(DR,['secret.pdf'])['/files/secret.pdf'],'catalog closure revokes file access');
catalog_check(iterator_to_array(cms_search_block_items('document',true),false)===[],'catalog closure revokes sitemap entries');
cms_catalog_save('documents',['scope_key'=>$open,'title'=>'Open','revision'=>2,'public'=>1]);
$new='second^First^/files/secret.pdf^^';
sps_storage_write_batch([$dir.'/txt-second.dat'=>'<p>Body</p>',$list=>$new."\n"],[$list=>$row."\n"],cms_catalog_change('documents','first','second'));
catalog_check(cms_catalog_memberships($db,'documents','first')===[],'old memberships removed');
catalog_check(count(cms_catalog_memberships($db,'documents','second'))===2,'rename preserves membership');
cms_record_unlink($body);
$token=sps_content_trash_capture('documents',$dir,$new,0);
sps_storage_write_batch([$list=>''],[$list=>$new."\n"]);
cms_record_unlink($dir.'/txt-second.dat');
catalog_check(!cms_media_marks(DR,['secret.pdf'])['/files/secret.pdf'],'deletion revokes access');
$trash=sps_content_trash_read('documents',$dir,$token);
sps_content_trash_restore('documents',$dir,$token,$trash['revision']);
catalog_check(count(cms_catalog_memberships($db,'documents','second'))===2,'trash restores both scopes');
catalog_check(cms_media_marks(DR,['secret.pdf'])['/files/secret.pdf'],'restoration restores public access');
catalog_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys valid');
echo "PASS: catalog memberships, placement, search, sitemap, ACL, rename and trash restore.\n";
