<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-localization-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);mkdir(DR.'/data/media',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) $e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return in_array($id,['experts','file_manager'],true);}
}
require $source.'/system/core/blocks.php';
require $source.'/modules/experts/model.php';
require $source.'/system/core/content-query.php';
function loc_material_check(bool $ok,string $label): void {if (!$ok) throw new LogicException($label);}
function loc_material_reject(callable $fn): void {
    try {$fn();}catch(InvalidArgumentException|DomainException $e){return;}
    throw new LogicException('Invalid or stale translation accepted.');
}
$db=cms_db();
sps_storage_json_write(DR.'/data/config/module-state.dat',['experts'=>true]);
sps_storage_json_write(DR.'/data/config/languages.json',['default'=>'en','digest'=>'en']);
$cid=cms_profile_save_collection(['labels'=>['en'=>'People','de'=>'Personen']]);
$public=cms_profile_save_field(['collection'=>$cid,'field_key'=>'bio','field_type'=>'textarea','labels'=>['en'=>'Biography','de'=>'Biografie'],'public'=>1]);
$private=cms_profile_save_field(['collection'=>$cid,'field_key'=>'private_note','field_type'=>'text','labels'=>['en'=>'Private']]);
$num=cms_profile_save_field(['collection'=>$cid,'field_key'=>'number','field_type'=>'number','labels'=>['en'=>'Number'],'public'=>1]);
$schema=(int)cms_profile_collection($db,$cid)['revision'];
$id=cms_profile_save(['collection'=>$cid,'schema_revision'=>$schema,'title'=>'Original','description'=>'Summary','public'=>1,
    'values'=>[$public=>'Biography source',$private=>'Private source',$num=>'42']]);
$input=['collection'=>$cid,'profile'=>$id,'schema_revision'=>$schema,'revision'=>1,'translation_locale'=>'de',
    'title'=>'Titel','description'=>'Zusammenfassung','values'=>[$public=>'Deutscher Text',$private=>'Privater Text']];
cms_profile_save_translation($input);
loc_material_reject(fn()=>cms_profile_save_translation($input));
$invalid=array_replace($input,['revision'=>2,'values'=>[$num=>'99']]);
loc_material_reject(fn()=>cms_profile_save_translation($invalid));
loc_material_check(cms_profile_get($db,$cid,$id)['values'][$num]==='42','numeric value unchanged');
$uid=sps_page_read_metadata('index')['uid'];
$block=cms_block_save(['page_uid'=>$uid,'module_id'=>'experts','position'=>1,'enabled'=>1,'config'=>['collection'=>$cid]]);
$page=(object)['id'=>'index','uid'=>$uid];
$_GET['lang']='de';$_COOKIE['cms_lang']='en';
$model=cms_block_models($page)[0]['data']['items'][0];
loc_material_check($model['title']==='Titel'&&$model['description']==='Zusammenfassung','public metadata uses URL language');
loc_material_check(array_column($model['fields'],'value')===['Deutscher Text','42'],'localized visible text only');
require_once $source.'/system/core/search-blocks.php';
$found=iterator_to_array(cms_search_block_items('experts'),false);
loc_material_check(count($found)===1&&$found[0]['title']==='Titel'&&str_contains($found[0]['text'],'Biografie: Deutscher Text')&&!str_contains($found[0]['text'],'Privater'),'search matches rendered content and excludes private text');
$_GET['lang']='fr';
$found=iterator_to_array(cms_search_block_items('experts'),false);
loc_material_check($found[0]['title']==='Original'&&str_contains($found[0]['text'],'Biography source'),'missing translation falls back');
cms_profile_save_translation(array_replace($input,['revision'=>2,'title'=>'','description'=>'','values'=>[$public=>'']]));
$_GET['lang']='de';
loc_material_check(cms_block_models($page)[0]['data']['items'][0]['title']==='Original','clear selected language only');
cms_block_delete($uid,$block,1);
$album=cms_content_set_save($db,['set_key'=>'album','title'=>'Gallery','kind'=>'catalog','revision'=>0,'translations'=>['de'=>'Galerie']]);
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0uQAAAAASUVORK5CYII=',true);
file_put_contents(DR.'/data/media/fixture.png',$png);
$photo=cms_content_save($db,['type_key'=>'gallery','type_revision'=>cms_content_type($db,'gallery')['revision'],'entry_id'=>'','revision'=>0,'title'=>'Caption','summary'=>'Gallery','body'=>'','locale'=>'en','state'=>'published','values'=>['image'=>'/files/fixture.png'],'sets'=>[$album]]);
cms_content_translation_save($db,['entry_id'=>$photo,'revision'=>1,'type_revision'=>cms_content_type($db,'gallery')['revision'],'translation_locale'=>'de','title'=>'Bildtext','summary'=>'Galerie','body'=>'','complete'=>'1']);
$gallery=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>1,'enabled'=>1,'config'=>['type'=>'gallery','set'=>$album,'view'=>'gallery','order'=>'position']]);
$models=cms_block_models($page);
loc_material_check($models[0]['data']['title']==='Galerie'&&$models[0]['data']['items'][0]['title']==='Bildtext','gallery localization');
$found=iterator_to_array(cms_search_block_items('core-content'),false);
loc_material_check(count($found)===1&&$found[0]['title']==='Bildtext'&&$found[0]['summary']==='Galerie','localized gallery search');
loc_material_check(cms_media_marks(DR,['fixture.png'])===['/files/fixture.png'=>true],'translations do not alter file identity or ACL');
$_GET['lang']='fr';
loc_material_check(cms_block_models($page)[0]['data']['items'][0]['title']==='Caption','gallery source fallback');
cms_block_delete($uid,$gallery,1);
loc_material_check(cms_media_marks(DR,['fixture.png'])===['/files/fixture.png'=>false],'translated gallery removal revokes access');
loc_material_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: translated profiles and gallery, revision checks, search and file access.\n";
