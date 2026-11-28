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
$module='fixture-catalog';$package=DR.'/modules/'.$module;mkdir($package,0700);
file_put_contents($package.'/module.json',json_encode([
    'id'=>$module,'api'=>1,'schema_version'=>3,'storage'=>'records','requires'=>[],
    'title'=>'Catalog fixture','description'=>'Independent test extension','group'=>'materials','block'=>true,
    'uses'=>['files','search'],'capabilities'=>[
        'catalogs'=>['api'=>1],
        'media'=>['api'=>1,'source'=>'catalog','records'=>['txt-{id}.dat']],
        'search'=>['api'=>1,'source'=>'block','deduplicate'=>'scope','types'=>[$module=>['fields'=>['title','text'],'label'=>'title']]],
        'sitemap'=>['api'=>1,'types'=>[$module]]
    ]
],JSON_THROW_ON_ERROR));
file_put_contents($package.'/block.php',<<<'PHP'
<?php
return [
    'validate'=>static fn(array $c): array=>['catalog'=>cms_catalog_scope($c['catalog']??'catalog')],
    'scope'=>static fn(array $c): string=>$c['catalog'],
    'options'=>static fn(): array=>[],
    'model'=>static fn()=>[],
    'search'=>static function(PDO $db,array $block,string $kind): iterable {
        foreach(cms_catalog_public_rows($db,'fixture-catalog',$block['scope_key']) as $row)
            yield ['kind'=>'fixture-catalog','title'=>$row[1],'text'=>'','params'=>['pi'=>$row[0]]];
    }
];
PHP);
file_put_contents($package.'/media.php',<<<'PHP'
<?php
return static function(array $snapshot,bool $rendered): array {
    $row=$snapshot['row'];
    if (!$row||empty($row[2])||!isset($snapshot['records']['txt-'.$snapshot['id'].'.dat'])) return [];
    return [$row[2]=>['path'=>$row[2],'public'=>true]];
};
PHP);
file_put_contents(DR.'/templates/base-minimal/blocks/ext-fixture-catalog.php','<?php /* test-only view */');
require DR.'/system/core/db.php';
require DR.'/system/classes/System.dat';
require DR.'/system/classes/Module.dat';
require DR.'/system/core/catalogs.php';
require DR.'/system/core/material-browse.php';
require DR.'/system/core/blocks.php';
require DR.'/system/core/search-blocks.php';
require DR.'/system/core/media-references.php';
function fixture_check(bool $ok,string $label): void {if (!$ok) throw new LogicException($label);}
function fixture_reject(callable $run): void {try {$run();}catch(InvalidArgumentException|DomainException|RuntimeException $e){return;}throw new LogicException('Invalid operation accepted.');}
$db=cms_db();
Module::setEnabled($module,true,false);
fixture_check(Module::enabled($module),'extension activation');
$closed=cms_catalog_save($module,['title'=>'Closed','scope_key'=>'','revision'=>0]);
$open=cms_catalog_save($module,['title'=>'Open','scope_key'=>'','revision'=>0,'public'=>1]);
$dir=sps_module_data($module);$index=$dir.'/list.dat';$body=$dir.'/txt-first.dat';$row='first^First^/files/fixture.pdf';
file_put_contents(DR.'/data/media/fixture.pdf','fixture');
$form=cms_catalog_form($module,null);
sps_storage_write_batch([$body=>'Fixture',$index=>$row."\n"],[],cms_catalog_change($module,null,'first',['catalog_revision'=>$form['revision'],'catalog_scopes'=>[$closed]]));
fixture_check(cms_catalog_memberships($db,$module,'first')===[$closed],'explicit scope');
$uid=sps_page_read_metadata('index')['uid'];
$block=cms_block_save(['page_uid'=>$uid,'module_id'=>$module,'position'=>1,'enabled'=>1,'config'=>['catalog'=>$open]]);
fixture_check(cms_catalog_public_rows($db,$module,$closed)===[],'closed scope');
fixture_check(!cms_media_marks(DR,['fixture.pdf'])['/files/fixture.pdf'],'unrelated placement cannot expose files');
fixture_check(iterator_to_array(cms_search_block_items($module),false)===[],'closed search');
$form=cms_catalog_form($module,'first');
$change=cms_catalog_change($module,'first','first',['catalog_revision'=>$form['revision'],'catalog_scopes'=>[$open]]);
sps_storage_write_batch([$index=>$row."\n"],[$index=>$row."\n"],$change);
fixture_check(cms_catalog_record_public($db,$module,$open,'first'),'open scope');
fixture_check(cms_media_marks(DR,['fixture.pdf'])['/files/fixture.pdf'],'authorized file');
$found=iterator_to_array(cms_search_block_items($module),false);
fixture_check(count($found)===1&&str_contains($found[0]['url'],'pi_'.$block.'=first'),'search points to current placement');
fixture_reject(fn()=>sps_storage_write_batch([$index=>$row."\n"],[$index=>$row."\n"],$change));
$parent=cms_meta_save_category($module,['title'=>'Parent','revision'=>0]);
$child=cms_meta_save_category($module,['title'=>'Child','parent_key'=>$parent,'revision'=>0]);
fixture_reject(fn()=>cms_meta_save_category($module,['category_key'=>$parent,'title'=>'Cycle','parent_key'=>$child,'revision'=>1]));
cms_meta_save_field($module,['field_key'=>'number','title'=>'Number','field_type'=>'number','revision'=>0,'public'=>1,'filterable'=>1]);
cms_meta_save_field($module,['field_key'=>'secret','title'=>'Secret','field_type'=>'text','revision'=>0]);
$post=['id'=>'first','metadata_revision'=>cms_meta_editor($db,$module,'first')['revision'],'metadata_complete'=>'1','categories'=>[$child],'values'=>['number'=>'9007199254740993.00','secret'=>'Private']];
cms_meta_save_record($module,$post);fixture_reject(fn()=>cms_meta_save_record($module,$post));
fixture_check(cms_meta_snapshot($db,$module,'first')['values']['number']==='9007199254740993','exact numeric value');
fixture_check(count(cms_meta_public_values($db,$module,['first'])['first'])===1,'private field excluded');
$visibleCategories=cms_meta_browse_categories($db,$module,$open);
fixture_check(count($visibleCategories)===2&&isset($visibleCategories[$parent],$visibleCategories[$child]),'public category and ancestor');
fixture_check(cms_meta_browse_categories($db,$module,$closed)===[],'closed catalog category privacy');
$validFilter=cms_meta_browse_model($db,$module,$open,$block,['mc_'.$block=>$parent,'mf_'.$block=>'number','mv_'.$block=>'9007199254740993.00']);
fixture_check(!$validFilter['invalid']&&$validFilter['value']==='9007199254740993','public typed filter');
$filter=cms_meta_browse_model($db,$module,$open,$block,['mf_'.$block=>'secret','mv_'.$block=>'Private']);
fixture_check($filter['invalid'],'private filter rejected');
cms_catalog_save($module,['scope_key'=>$open,'title'=>'Open','revision'=>1]);
fixture_check(cms_meta_browse_categories($db,$module,$open)===[],'closure revokes category labels');
fixture_check(!cms_media_marks(DR,['fixture.pdf'])['/files/fixture.pdf'],'closure revokes files');
fixture_check(iterator_to_array(cms_search_block_items($module,true),false)===[],'closure revokes sitemap');
sps_storage_write_batch([$index=>''],[$index=>$row."\n"]);
fixture_check(cms_catalog_memberships($db,$module,'first')===[]&&cms_meta_snapshot($db,$module,'first')===['categories'=>[],'values'=>[]],'deletion cascades');
fixture_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: independent extension catalog, metadata, ACL, search, revisions and cascade.\n";
