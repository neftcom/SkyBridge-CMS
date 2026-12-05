<?php
if (PHP_SAPI!=='cli') exit;
$source=dirname(__DIR__);
define('DR',sys_get_temp_dir().'/cms-components-'.bin2hex(random_bytes(12)));
mkdir(DR.'/data/pages',0700,true);mkdir(DR.'/data/config',0700,true);mkdir(DR.'/data/media',0700,true);
register_shutdown_function(static function() {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $e) {$e->isDir()&&!$e->isLink()?rmdir($e->getPathname()):unlink($e->getPathname());}
    rmdir(DR);
});
class Module {
    public static function registry(): array {return require dirname(__DIR__).'/system/module-registry.php';}
    public static function enabled($id): bool {return $id==='file_manager';}
}
require $source.'/system/core/blocks.php';
require $source.'/system/core/content-components.php';
function comp_check(bool $ok,string $label): void {if (!$ok) throw new LogicException($label);}
function comp_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|DomainException $e){return;}throw new LogicException('Invalid operation accepted.');}
$db=cms_db();
$key=cms_content_type_save($db,['type_key'=>'component-fixture','title'=>'Fixture','revision'=>0,'enabled'=>1]);
foreach([['link','url',true],['label','text',true],['hidden','text',false]] as [$field,$kind,$public]) {
    $post=['type_key'=>$key,'type_revision'=>cms_content_type($db,$key)['revision'],'field_key'=>$field,'title'=>$field,'field_type'=>$kind];
    if($public)$post['public']=1;
    cms_content_field_save($db,$post);
}
$schema=cms_content_type($db,$key)['revision'];
$post=['type_key'=>$key,'type_revision'=>$schema,'entry_id'=>'','revision'=>0,'title'=>'Component','summary'=>'','body'=>'','locale'=>'en',
    'state'=>'published','publish_at'=>0,'values'=>['link'=>'https://example.test/','label'=>'Open','hidden'=>'Secret'],'sets'=>[]];
$id=cms_content_save($db,$post);$other=cms_content_save($db,array_replace($post,['title'=>'Other']));
$design=['direction'=>'row','elements'=>[['role'=>'group','depth'=>0,'direction'=>'grid'],['field'=>'link','role'=>'button','depth'=>1,'label_field'=>'label','color'=>'#112233']]];
$save=['entry_id'=>$id,'revision'=>1,'type_revision'=>$schema,'component_json'=>json_encode($design,JSON_THROW_ON_ERROR)];
cms_component_save($db,$save);
comp_check((int)cms_content_entry($db,$id)['revision']===2,'design revision');
comp_reject(fn()=>cms_component_save($db,$save));
comp_reject(fn()=>cms_component_save($db,array_replace($save,['revision'=>2,'component_json'=>json_encode(['elements'=>[['field'=>'hidden','role'=>'text']]])])));
comp_check((int)cms_query($db,"SELECT count(*) FROM core_history_snapshots WHERE kind='material' AND subject=?",[$id])->fetchColumn()===2,'history contains composition');
$uid=cms_page_seed()['uid'];
$placement=['complete'=>'1','entry_id'=>$id,'revision'=>2,'page_uid'=>$uid];
$b1=cms_component_place($db,$placement);$b2=cms_component_place($db,$placement+['component_variant'=>'outline']);
comp_check($b1!==$b2,'distinct placements');
$rows=array_column(cms_block_rows($uid),null,'id');
$m1=cms_component_model($db,$rows[$b1]['config'],'en',null);
$m2=cms_component_model($db,$rows[$b2]['config'],'en',null);
comp_check($m1['component']['nodes'][1]['text']==='Open'&&$m2['component']['nodes'][1]['variant']==='outline','same content, independent design override');
comp_check(cms_content_public_entry($db,$rows[$b1]['config'],$other)===null,'fixed selection excludes other objects');
comp_reject(fn()=>cms_content_selection(['view'=>'component']));
comp_check(cms_content_submission_model($db,$rows[$b1]['config'])===null,'component has no submission form');
cms_content_save($db,array_replace($post,['entry_id'=>$id,'revision'=>2,'values'=>['link'=>'https://example.test/','label'=>'Updated','hidden'=>'Secret']]));
foreach([$b1,$b2] as $bid)comp_check(cms_component_model($db,$rows[$bid]['config'],'en',null)['component']['nodes'][1]['text']==='Updated','shared edit visible');
cms_content_save($db,array_replace($post,['entry_id'=>$id,'revision'=>3,'state'=>'archived']));
comp_check(cms_component_model($db,$rows[$b1]['config'],'en',null)===null,'archived record hidden');
comp_check(cms_component_library($db,[])['total']===1,'one library entry');
comp_check($db->query('PRAGMA foreign_key_check')->fetch()===false,'foreign keys');
echo "PASS: shared component revisions, placements, selection, visibility and history.\n";
