<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-extension-catalog-'.bin2hex(random_bytes(12)));
mkdir(DR,0700);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
function fixture_copy(string $from,string $to): void {
    mkdir($to,0700,true);
    foreach(new FilesystemIterator($from,FilesystemIterator::SKIP_DOTS) as $e) {
        if ($e->isLink()) throw new LogicException('Unexpected fixture symlink.');
        $dest=$to.'/'.$e->getFilename();
        if ($e->isDir()) fixture_copy($e->getPathname(),$dest);
        elseif(!copy($e->getPathname(),$dest)) throw new RuntimeException('Fixture copy failed.');
    }
}
foreach(['system','modules','templates','data'] as $name) fixture_copy($source.'/'.$name,DR.'/'.$name);
// A deployed independent extension uses the core services instead of defining
// a second material schema. Its content is site-owned, not module activation state.
$module='fixture-catalog';$package=DR.'/modules/'.$module;mkdir($package,0700);
file_put_contents($package.'/module.json',json_encode([
    'id'=>$module,'api'=>1,'schema_version'=>1,'storage'=>'none','requires'=>[],
    'title'=>'Catalog fixture','description'=>'Independent common content consumer','group'=>'materials','admin'=>true,
    'uses'=>['content','content_types','content_queries','content_views','files','search','public_addresses']
],JSON_THROW_ON_ERROR));
file_put_contents($package.'/admin.php','<?php /* owner-managed type and placement */');
require DR.'/system/core/db.php';
require DR.'/system/classes/System.dat';
require DR.'/system/classes/Module.dat';
require DR.'/system/core/content-query.php';
require DR.'/system/core/blocks.php';
require DR.'/system/core/search-blocks.php';
require DR.'/system/core/media-references.php';
$n=0;
function fixture_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function fixture_reject(callable $run): void {try {$run();}catch(InvalidArgumentException|DomainException|RuntimeException $e){fixture_check(true,'rejected');return;}throw new LogicException('Invalid operation accepted.');}
$db=cms_db();
Module::setEnabled($module,true,false);
fixture_check(Module::enabled($module),'extension activation');
fixture_check(!cms_query($db,"SELECT 1 FROM sqlite_schema WHERE name LIKE 'mod_fixture_catalog__%' LIMIT 1")->fetchColumn(),'no private material schema');
$type=cms_content_type_save($db,['type_key'=>'fixture-notes','title'=>'Notes','revision'=>0,'enabled'=>1,'catalog_required'=>1]);
foreach([['open','','catalog',1],['closed','','catalog',0],['parent','','category',1],['child','parent','category',1],['unused','','category',1]] as [$key,$parent,$kind,$public])
    cms_content_set_save($db,['set_key'=>$key,'parent_key'=>$parent,'kind'=>$kind,'title'=>$key,'revision'=>0,'public'=>$public]);
fixture_reject(fn()=>cms_content_set_save($db,['set_key'=>'parent','parent_key'=>'child','kind'=>'category','title'=>'Cycle','revision'=>1]));
foreach([['number','number',1],['secret','text',0],['file','file',1],['status','choice',1]] as [$field,$kind,$public]) {
    $def=['type_key'=>$type,'type_revision'=>cms_content_type($db,$type)['revision'],'field_key'=>$field,'title'=>$field,'field_type'=>$kind];
    if ($public) $def['public']=1;
    if (in_array($kind,['number','choice'],true)) $def['searchable']=1;
    if ($kind==='choice') $def['options_text']='ready | Ready | Готово'."\n".'waiting | Waiting | Ожидание';
    cms_content_field_save($db,$def);
}
require_once __DIR__.'/pdf-fixture.php';
$pdf=cms_test_pdf_fixture();
fixture_check((new finfo(FILEINFO_MIME_TYPE))->buffer($pdf)==='application/pdf','valid PDF fixture MIME');
mkdir(DR.'/tests',0700);copy(__DIR__.'/media-record-fixture.php',DR.'/tests/media-record-fixture.php');
require_once DR.'/tests/media-record-fixture.php';
$fixtureAddress=fixture_media($db,'fixture.pdf',$pdf)['address'];
$fixtureUrl=cms_media_url($fixtureAddress);
$post=['type_key'=>$type,'type_revision'=>cms_content_type($db,$type)['revision'],'entry_id'=>'','revision'=>0,
    'title'=>'First','body'=>'<p>Text</p>','locale'=>'en','state'=>'published','values'=>['number'=>'9007199254740993.00','secret'=>'Private','file'=>$fixtureUrl,'status'=>'ready'],'sets'=>['closed','child']];
$id=cms_content_save($db,$post);
$uid=sps_page_read_metadata('index')['uid'];$selection=['type'=>$type,'set'=>'open','view'=>'list'];
$block=cms_block_save(['page_uid'=>$uid,'module_id'=>'@content','position'=>1,'enabled'=>1,'config'=>$selection]);
fixture_check(cms_content_page($db,$selection,1,20)['total']===0,'closed catalog');
fixture_check(!cms_media_marks(DR,[$fixtureAddress])[$fixtureUrl],'unrelated placement cannot expose files');
fixture_check(iterator_to_array(cms_search_block_items('core-content'),false)===[],'closed search');
$update=array_replace($post,['entry_id'=>$id,'revision'=>1,'sets'=>['open','child']]);
fixture_check(cms_content_save($db,$update)===$id,'same identity in open catalog');
fixture_reject(fn()=>cms_content_save($db,$update));
fixture_check(cms_media_marks(DR,[$fixtureAddress])[$fixtureUrl],'authorized file');
$found=iterator_to_array(cms_search_block_items('core-content'),false);
fixture_check(count($found)===1&&str_contains($found[0]['url'],'pi_'.$block.'='.$id),'canonical search placement');
fixture_check(cms_content_values($db,$type,$id)['number']['value']==='9007199254740993','exact numeric value');
fixture_check(!isset(cms_content_values($db,$type,$id,true)['secret']),'private field excluded');
$groups=cms_content_browse_groups($db,$selection,'en');
fixture_check(isset($groups['parent'],$groups['child'])&&!isset($groups['unused'],$groups['closed']),'only public used categories and ancestors');
$filtered=cms_content_browse_selection($db,$selection,['category'=>'parent','field'=>'number','value'=>'9007199254740993.00'],'en');
fixture_check(cms_content_page($db,$filtered,1,20)['total']===1,'category and exact typed filter intersect');
$filtered=cms_content_browse_selection($db,$selection+['filter_text'=>'number=1'],['field'=>'number','value'=>'9007199254740993'],'en');
fixture_check(cms_content_page($db,$filtered,1,20)['total']===0,'visitor cannot override owner filter');
fixture_reject(fn()=>cms_content_browse_selection($db,$selection,['field'=>'secret','value'=>'Private'],'en'));
fixture_reject(fn()=>cms_content_browse_selection($db,$selection,['category'=>'unused'],'en'));
fixture_reject(fn()=>cms_content_browse_selection($db,$selection,['set'=>'closed'],'en'));
fixture_check(cms_content_browse_fields($db,$selection,'en')===['number'=>'number','status'=>'status'],'only eligible public filter fields');
fixture_check(cms_content_browse_choices($db,$selection,'ru')===['status'=>['ready'=>'Готово','waiting'=>'Ожидание']],'localized choices from authorized base');
$filtered=cms_content_browse_selection($db,$selection,['field'=>'status','value'=>'ready'],'ru');
fixture_check(cms_content_page($db,$filtered,1,20)['total']===1,'choice filter uses stable key');
fixture_reject(fn()=>cms_content_browse_selection($db,$selection,['field'=>'status','value'=>'Готово'],'ru'));
// Use the actual authorized page-render read plan, not the retired two-argument model hook.
$page=(object)['id'=>'index','uid'=>$uid];
$_GET=['mc_'.$block=>'parent','mf_'.$block=>'number','mv_'.$block=>'9007199254740993'];
$model=array_column(cms_block_models($page),null,'id')[$block]['data'];
fixture_check(count($model['items'])===1&&isset($model['browse']['categories']['child']),'public model uses common category and field filter');
fixture_check(str_contains($model['items'][0]['href'],'mc_'.$block.'=parent')&&str_contains($model['items'][0]['href'],'mv_'.$block.'=9007199254740993'),'detail link retains filter');
fixture_check(str_contains($model['browse']['choices']['status']['ready']['href'],'mf_'.$block.'=status')&&str_contains($model['browse']['choices']['status']['ready']['href'],'mv_'.$block.'=ready')&&str_contains($model['browse']['choices']['status']['ready']['href'],'mc_'.$block.'=parent'),'choice link replaces field/value and retains category');
$_GET['mv_'.$block]='1';$model=array_column(cms_block_models($page),null,'id')[$block]['data'];
fixture_check($model['items']===[]&&!$model['browse']['invalid'],'valid nonmatch is empty');
$_GET['mf_'.$block]='secret';$model=array_column(cms_block_models($page),null,'id')[$block]['data'];
fixture_check($model['items']===[]&&$model['browse']['invalid'],'private filter rejected without widening');
$_GET=['mc_'.$block=>[]];$model=array_column(cms_block_models($page),null,'id')[$block]['data'];
fixture_check($model['items']===[]&&$model['browse']['invalid'],'malformed query rejected without widening');
$_GET=[];
cms_content_set_save($db,['set_key'=>'open','kind'=>'catalog','title'=>'Open','revision'=>1,'public'=>0]);
fixture_check(cms_content_browse_groups($db,$selection,'en')===[],'closure revokes category labels');
fixture_check(cms_content_browse_choices($db,$selection,'en')===[],'closure revokes choice labels');
fixture_check(!cms_media_marks(DR,[$fixtureAddress])[$fixtureUrl],'closure revokes files');
fixture_check(iterator_to_array(cms_search_block_items('core-content',true),false)===[],'closure revokes sitemap');
$remove=['entry_id'=>$id,'revision'=>2,'confirm_remove'=>'1'];
fixture_reject(fn()=>cms_content_delete($db,$remove));
cms_content_save($db,array_replace($update,['revision'=>2,'state'=>'archived']));
fixture_reject(fn()=>cms_content_delete($db,$remove));
fixture_reject(fn()=>cms_content_delete($db,['entry_id'=>$id,'revision'=>3]));
fixture_check(cms_content_delete($db,['entry_id'=>$id,'revision'=>3,'confirm_remove'=>'1'])===$type,'explicit archived object deletion');
fixture_check(cms_content_entry($db,$id)===null&&!cms_content_members($db,$id)&&!cms_content_values($db,$type,$id),'deletion cascades canonical data');
fixture_check(fixture_media_read($db,$fixtureAddress)===$pdf&&!cms_media_marks(DR,[$fixtureAddress])[$fixtureUrl],'file bytes retained and protected');
fixture_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: $n independent extension on common content, classification, filters, ACL, media and deletion checks.\n";
