<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-meta-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);mkdir(DR.'/data/media',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return in_array($id,['jobs','file_manager'],true);}
}
require $source.'/modules/publication/block-model.php';
require $source.'/system/content-trash.php';
function metadata_check(bool $ok,string $label): void {if (!$ok) throw new LogicException($label);}
function metadata_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){return;}throw new LogicException('Invalid or stale metadata accepted.');}
$db=cms_db();
$module='jobs';
$parent=cms_meta_save_category($module,['title'=>'Parent','revision'=>0,'translations'=>['de'=>'Eltern']]);
$child=cms_meta_save_category($module,['title'=>'Child','parent_key'=>$parent,'revision'=>0]);
$other=cms_meta_save_category($module,['title'=>'Private assignment','revision'=>0]);
metadata_reject(fn()=>cms_meta_save_category($module,['category_key'=>$parent,'title'=>'Cycle','parent_key'=>$child,'revision'=>1]));
cms_meta_save_field($module,['field_key'=>'cost','title'=>'Cost','field_type'=>'number','revision'=>0,'public'=>1,'filterable'=>1]);
cms_meta_save_field($module,['field_key'=>'secret','title'=>'Secret','field_type'=>'text','revision'=>0]);
metadata_reject(fn()=>cms_meta_save_field($module,['field_key'=>'bad','title'=>'Bad','field_type'=>'text','revision'=>0,'filterable'=>1]));
$dir=sps_module_data($module);if (!is_dir($dir)) mkdir($dir,0700,true);
$list=$dir.'/list.dat';$row='first^First^^^';$hidden='second^Second^^^';
sps_storage_write_batch([$dir.'/txt-first.dat'=>sps_article_bytes(sps_article_empty('<p>First</p>')),$dir.'/txt-second.dat'=>sps_article_bytes(sps_article_empty('<p>Second</p>')),$list=>$row."\n".$hidden."\n"]);
$save=static function(string $id,array $cats,array $values) use($db,$module): array {
    $post=['id'=>$id,'metadata_revision'=>cms_meta_editor($db,$module,$id)['revision'],'metadata_complete'=>'1','categories'=>$cats,'values'=>$values];
    cms_meta_save_record($module,$post);return $post;
};
$stale=$save('first',[$child],['cost'=>'9007199254740993.00','secret'=>'Private text']);
$save('second',[$other],['cost'=>'5','secret'=>'Hidden']);
$closed=cms_catalog_save($module,['title'=>'Closed fixture','scope_key'=>'','revision'=>0]);
$form=cms_catalog_form($module,'second');
sps_storage_write_batch([$list=>$row."\n".$hidden."\n"],[$list=>$row."\n".$hidden."\n"],cms_catalog_change($module,'second','second',['catalog_revision'=>$form['revision'],'catalog_scopes'=>[$closed]]));
metadata_reject(fn()=>cms_meta_save_record($module,$stale));
metadata_check(cms_meta_snapshot($db,$module,'first')['values']['cost']==='9007199254740993','canonical exact value');
metadata_check(cms_meta_categories($db,$module,'de')[$child]['label']==='Eltern / Child','localized hierarchy');
$uid=sps_page_read_metadata('index')['uid'];
$block=cms_block_save(['page_uid'=>$uid,'module_id'=>$module,'position'=>1,'enabled'=>1,'config'=>['catalog'=>'catalog','show_fields'=>1]]);
$filter=cms_meta_browse_model($db,$module,'catalog',$block,['mc_'.$block=>$parent,'mf_'.$block=>'cost','mv_'.$block=>'9007199254740993']);
metadata_check(!$filter['invalid']&&!isset($filter['categories'][$other]),'private-only category excluded');
metadata_check(cms_material_rows($module,1,20,'newest',null,'catalog',$filter)['total']===1,'combined filter');
$filter=cms_meta_browse_model($db,$module,'catalog',$block,['mf_'.$block=>'secret','mv_'.$block=>'Private']);
metadata_check($filter['invalid']&&cms_material_rows($module,1,20,'newest',null,'catalog',$filter)['total']===0,'private filter rejected');
$public=cms_meta_public_values($db,$module,['first'])['first'];
metadata_check(count($public)===1&&$public[0]['label']==='Cost','only public field');
cms_meta_save_field($module,['field_key'=>'cost','title'=>'Cost','revision'=>1,'public'=>1,'archived'=>1]);
metadata_check(cms_meta_public_values($db,$module,['first'])===[],'archived field not published');
$old=cms_meta_snapshot($db,$module,'first');
$new='renamed^First^^^';
sps_storage_write_batch([$dir.'/txt-renamed.dat'=>sps_article_bytes(sps_article_empty('<p>First</p>')),$list=>$new."\n".$hidden."\n"],[$list=>$row."\n".$hidden."\n"],cms_catalog_change($module,'first','renamed'));
metadata_check(cms_meta_snapshot($db,$module,'renamed')===$old,'rename preserves metadata');
cms_record_unlink($dir.'/txt-first.dat');
$token=sps_content_trash_capture($module,$dir,$new,0);
sps_storage_write_batch([$list=>$hidden."\n"]);cms_record_unlink($dir.'/txt-renamed.dat');
metadata_reject(fn()=>cms_meta_delete_definition($module,'category',['category_key'=>$child,'revision'=>1]));
metadata_check(cms_meta_snapshot($db,$module,'renamed')===['categories'=>[],'values'=>[]],'deleted metadata cascades');
$trash=sps_content_trash_read($module,$dir,$token);
sps_content_trash_restore($module,$dir,$token,$trash['revision']);
metadata_check(cms_meta_snapshot($db,$module,'renamed')===$old,'trash restores metadata, including archived values');
metadata_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: metadata administration, public filtering, private fields, rename and restore.\n";
