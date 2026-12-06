<?php
if (PHP_SAPI!=='cli') exit;
// Use a private deployment fixture; do not install test extensions in the source tree.
$root=dirname(__DIR__);define('DR',sys_get_temp_dir().'/cms-presentation-'.bin2hex(random_bytes(12)));mkdir(DR,0700);
register_shutdown_function(static function() {
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DR,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $entry)
        $entry->isDir()&&!$entry->isLink()?rmdir($entry->getPathname()):unlink($entry->getPathname());
    rmdir(DR);
});
foreach(['system','modules','templates','data'] as $name) {
    mkdir(DR.'/'.$name,0700);
    foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$name,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST) as $entry) {
        $to=DR.substr($entry->getPathname(),strlen($root));
        if ($entry->isDir()) mkdir($to,0700);else copy($entry->getPathname(),$to);
    }
}
require DR.'/system/core/module-catalog.php';
$spec=['api'=>1,'partials'=>['card'],'functions'=>['headline'=>['heading','text','heading'],'links'=>['resources','links','items'],'card'=>['card_label','partial','card']]];
$manifest=['id'=>'fixture-display','api'=>1,'schema_version'=>1,'storage'=>'none','title'=>'Fixture','description'=>'Presentation fixture','group'=>'materials','block'=>true,'capabilities'=>['presentation'=>$spec]];
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $run): void {try {$run();} catch(InvalidArgumentException|DomainException $e) {ck(true,'invalid declaration rejected');return;}throw new LogicException('Invalid extension declaration accepted.');}
ck(cms_module_manifest_validate($manifest,'fixture-display')['capabilities']['presentation']===$spec,'manifest owns declaration');
foreach([['api'=>2],['partials'=>['../card']],['partials'=>['card','card']],['functions'=>['bad'=>['heading','chat','card']]],['functions'=>['bad'=>['heading','php','card']]],['functions'=>['bad'=>['heading','partial','other']]],['functions'=>['bad'=>['heading','text','../value']]],['functions'=>['bad'=>['heading','text','title'],'dup'=>['heading','text','body']]],['functions'=>[['heading','text','title']]],['functions'=>['bad'=>['heading','text','title','extra']]],['other'=>'callback']] as $bad) {
    $m=$manifest;$m['capabilities']['presentation']=array_replace($spec,$bad);reject(fn()=>cms_module_manifest_validate($m,'fixture-display'));
}
reject(fn()=>cms_module_manifest_validate(array_replace($manifest,['block'=>false]),'fixture-display'));
$manifest['function_actions']=['save_card'=>'card'];
$manifest['function_settings']=['card_text'=>['card'],'caption'=>['headline','card']];
reject(fn()=>cms_module_manifest_validate(array_replace($manifest,['function_actions'=>['save_card'=>'unregistered']]),'fixture-display'));
$package=DR.'/modules/fixture-display';mkdir($package,0700);mkdir($package.'/locales',0700);
file_put_contents($package.'/module.json',json_encode($manifest,JSON_THROW_ON_ERROR));
file_put_contents($package.'/locales/ids.json','{"heading":1,"resources":2,"card_label":3}');
file_put_contents($package.'/locales/en.txt',"Local heading\nLocal resources\nLocal card\n");
file_put_contents($package.'/block.php',<<<'BLOCK'
<?php return ['options'=>static fn()=>[],'fields'=>static fn($o)=>[['key'=>'card_text','label'=>'Card text','type'=>'text'],['key'=>'caption','label'=>'Caption','type'=>'text']],'validate'=>static fn($c)=>$c,'model'=>static fn()=>[]];
BLOCK);
$theme=DR.'/templates/base-minimal';$relative='modules/fixture-display/block.php';$partial='modules/fixture-display/card.php';mkdir(dirname($theme.'/'.$partial),0700);
file_put_contents($theme.'/'.$relative,<<<'THEME'
<?php foreach(['headline','links','card'] as $key) echo cms_theme_module_feature($block,$key);
THEME);
file_put_contents($theme.'/'.$partial, '<?= cms_h($m["heading"]) ?>');
// Actual discovery/registry and provider, with only the activation state supplied
// by the fixture. The SQLite-backed activation transaction is a separate gate.
class Module {
    public static bool $active=true;
    public static function registry(): array {static $r=null;return $r??=require DR.'/system/module-registry.php';}
    public static function enabled($id): bool {return self::$active&&$id==='fixture-display';}
}
$_GET=['lang'=>'en'];require DR.'/system/core/blocks.php';require DR.'/system/core/theme-fields.php';
ck(Module::registry()['fixture-display']['function_actions']===['save_card'=>'card'],'deployed package owns action-to-function bindings');
$types=cms_block_types();ck(($types['fixture-display']['functions']??null)===['headline'=>'Local heading','links'=>'Local resources','card'=>'Local card'],'constructor exposes localized declaration');
ck(cms_presentation_module_view('fixture-display')==='ext-fixture-display','canonical root');
ck(cms_presentation_module_files()[$partial]==='fixture-display','namespaced partial');
ck(!in_array('templates/base-minimal/'.$partial,cms_theme_required_files(),true),'optional extension not mandatory theme file');
ck(cms_theme_editor_source(DR.'/templates',$relative)===$theme.'/'.$relative&&cms_theme_editor_source(DR.'/templates',$partial)===$theme.'/'.$partial,'editor resolves declared files');
ck(cms_theme_editor_source(DR.'/templates','modules/fixture-display/secret.php')===null,'editor rejects undeclared file');
$snippets=cms_theme_general_snippets($relative);ck(array_keys($snippets)===['heading','resources','card_label'],'editor uses same functions');
ck(cms_theme_snippet_label($relative,'heading')==='Local heading','editor uses module dictionary');
ck(cms_theme_general_snippets($partial)===[],'root functions not offered in partial');
ck(cms_theme_block_file($theme,'ext-fixture-display')===$theme.'/'.$relative,'enabled registered root');
ck(cms_theme_block_file($theme,'ext-fixture-display/card')===null,'partial not a block');
$block=['view'=>'ext-fixture-display','id'=>1,'data'=>['heading'=>'<unsafe>','items'=>[['url'=>'/safe','title'=>'A & B'],['url'=>'https://example.org','title'=>'External'],['url'=>'javascript:alert(1)','title'=>'Bad'],['url'=>'//example.org','title'=>'Bad'],['url'=>'/\\example.org','title'=>'Bad'],['url'=>'data:text/html,x','title'=>'Bad'],['url'=>[],'title'=>'Bad']],'secret'=>'private']];
ck(cms_theme_module_feature($block,'headline')==='&lt;unsafe&gt;','escaped data');
ck(cms_theme_module_feature($block,'secret')==='','undeclared field not exposed');
ck(cms_theme_module_feature($block,'card')==='&lt;unsafe&gt;','declared partial executes on authorized model');
$html=cms_theme_module_feature($block,'links');ck(substr_count($html,'<li>')===2&&str_contains($html,'A &amp; B')&&str_contains($html,'https://example.org'),'safe local and HTTP links only');
ck(cms_theme_context_notices($snippets['heading'],[],[],cms_theme_module_slots($relative))===[],'same editor diagnostic');
$cardKey=cms_module_output_key('fixture-display','card');$headingKey=cms_module_output_key('fixture-display','headline');
ck(Module::registry()['fixture-display']['function_settings']===$manifest['function_settings'],'external field dependencies registered without core changes');
$fields=array_column(cms_block_types([$cardKey=>'0'],[])['fixture-display']['fields'],'key');
ck(!in_array('card_text',$fields,true)&&in_array('caption',$fields,true),'independent extension controls and shared dependencies');
$fields=array_column(cms_block_types([$cardKey=>'0'],[$headingKey=>'deny'])['fixture-display']['fields'],'key');
ck(!in_array('caption',$fields,true),'shared field removed when all dependencies are denied');
$locked=cms_module_locked_settings('fixture-display',[$cardKey=>'0'],[]);
ck(cms_block_input_with_locked(['caption'=>'new'],['card_text'=>'retained','caption'=>'old'],$locked)===['caption'=>'new','card_text'=>'retained'],'extension values preserved by core, not hidden form input');
reject(fn()=>cms_block_input_with_locked(['card_text'=>'forged'],['card_text'=>'retained'],$locked));
// Use the full current installation schema, including managed-instance and
// private revision-event relations. Do not retain hand-written old tables.
require_once __DIR__.'/document-fixture.php';
// Optional existing test-only bridge is useful for source development;
// the acceptance gate invokes the native path without --bridge.
$bridge=($argv[1]??'')==='--bridge';
if ($bridge) {require_once __DIR__.'/sqlite-bridge.php';$scopeDb=new CmsFixturePDO();}
else {$scopeDb=cms_db_connect(':memory:');cms_db_require_version($scopeDb);cms_transaction($scopeDb,'cms_core_install_inside');}
$leftUid=str_repeat('a',32);$rightUid=str_repeat('b',32);
cms_transaction($scopeDb,static function(PDO $db) use($leftUid,$rightUid): void {
    $db->exec("INSERT INTO core_content_types(type_key,title) VALUES('fixture','Fixture');
        INSERT INTO core_content_sets(set_key,title,kind) VALUES('fixture','Fixture','catalog')");
    foreach([[$leftUid,'left',1,3],[$rightUid,'right',2,4]] as [$uid,$slug,$primary,$extension]) {
        cms_fixture_document_insert($db,"INSERT INTO core_pages(uid,slug,name,title,access,published,sitemap,position,modified,body_json) VALUES(?,?,?,?,1,1,1,?,1,'{}')",[$uid,$slug,ucfirst($slug),ucfirst($slug),$primary]);
        cms_query($db,"INSERT INTO core_page_blocks(id,page_uid,module_id,position,config_json) VALUES(?,?,'@content',0,?)",[$primary,$uid,json_encode(['type'=>'fixture','set'=>'fixture','view'=>'list'],JSON_THROW_ON_ERROR)]);
        cms_query($db,"INSERT INTO core_site_sections(page_uid,block_id,preset,type_key,set_key,route_path) VALUES(?,?,'fixture','fixture','fixture',?)",[$uid,$primary,'/'.$slug]);
        cms_query($db,"INSERT INTO core_page_blocks(id,page_uid,module_id,position,enabled) VALUES(?,?,'fixture-display',1,0)",[$extension,$uid]);
    }
});
$primaryConfig=['type'=>'fixture','set'=>'fixture','view'=>'list'];
$cardKey=cms_module_output_key('fixture-display','card');
cms_query($scopeDb,'UPDATE core_page_blocks SET config_json=? WHERE id=1',[json_encode($primaryConfig+['module_output'=>[$cardKey=>'0']])]);
ck(!cms_module_placement_current($scopeDb,$leftUid,'fixture-display','save_card')&&cms_module_placement_current($scopeDb,$rightUid,'fixture-display','save_card'),'same registered action follows its owner and selected structure');
ck(cms_module_placement_current($scopeDb,$leftUid,'fixture-display','read_card'),'unbound provider action retains its normal permission checks');
$scopeDb->beginTransaction();
cms_query($scopeDb,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES(?,?,'json',?,1)",['core','structure-functions.json',json_encode([$cardKey=>'deny'])]);
ck(!cms_module_placement_current($scopeDb,$rightUid,'fixture-display','save_card'),'transaction refreshes site prohibition for bound actions');
$scopeDb->rollBack();
$disabled=[cms_module_output_key('fixture-display','headline')=>'0'];
ck(!cms_module_output_allowed($disabled,'fixture-display','headline')&&cms_module_output_allowed($disabled,'other','headline'),'owner-qualified selection');
$providerOff=['provider:fixture-display'=>'0'];
ck(!isset(cms_block_types($providerOff)['fixture-display'])&&cms_theme_general_snippets($relative,null,$providerOff)===[],'provider disabled in constructor and placement editor');
ck(!cms_module_output_allowed($providerOff+[cms_module_output_key('fixture-display','headline')=>'1'],'fixture-display','headline')&&cms_module_placement_allowed($providerOff,'@content'),'disabled provider takes precedence over individual slots without hiding core content');
ck(!isset(cms_block_types($disabled)['fixture-display']['functions']['headline'])&&isset(cms_block_types($disabled)['fixture-display']['functions']['links']),'constructor respects independent enabled slots');
ck(!isset(cms_theme_module_slots('modules/fixture-display/block.php',static fn()=>true,$disabled)['headline']),'disabled output excluded from placement suggestions');
require_once DR.'/system/core/site-builder-admin.php';
// The constructor's global block list must not allow a forged toggle to
// re-enable a placement whose provider the matrix denies. Disabling remains
// possible so existing data can be retained during policy/module changes.
cms_query($scopeDb,'UPDATE core_page_blocks SET config_json=? WHERE id=1',[json_encode($primaryConfig+['module_output'=>$providerOff])]);
$toggle=static fn(int $id,int $revision,int $on)=>cms_structure_block_action($scopeDb,'toggle_structure_block',['block_id'=>$id,'revision'=>$revision,'active'=>(string)$on]);
$blockState=static fn(int $id)=>array_map('intval',cms_query($scopeDb,'SELECT enabled,revision FROM core_page_blocks WHERE id=?',[$id])->fetch(PDO::FETCH_ASSOC));
reject(fn()=>$toggle(3,1,1));
ck($blockState(3)===['enabled'=>0,'revision'=>1],'denied placement is unchanged by a direct enable request');
$toggle(4,1,1);
ck($blockState(4)===['enabled'=>1,'revision'=>2],'peer placement can be enabled independently');
cms_query($scopeDb,"INSERT INTO core_records(space,record_key,format,payload,updated_at) VALUES(?,?,'json',?,1)",['core','structure-functions.json',json_encode(['provider:fixture-display'=>'deny'])]);
ck(!isset(cms_block_types([],cms_function_policy($scopeDb,true))['fixture-display']),'constructor uses explicitly supplied site policy');
$toggle(4,2,0);
reject(fn()=>$toggle(4,3,1));
ck($blockState(4)===['enabled'=>0,'revision'=>3],'site prohibition permits disabling but not re-enabling');
cms_query($scopeDb,"DELETE FROM core_records WHERE space='core' AND record_key='structure-functions.json'");
$toggle(4,3,1);
ck($blockState(4)===['enabled'=>1,'revision'=>4],'lifting policy restores original placement without replacement');
$catalog=cms_structure_function_catalog();
ck($catalog['output:fixture-display:headline']['ready']===true,'newly registered provider available in matrix');
$left=cms_structure_admin_context($scopeDb,['id'=>$leftUid,'block_id'=>1],$policy=[],$catalog);
$right=cms_structure_admin_context($scopeDb,['id'=>$rightUid,'block_id'=>2],$policy,$catalog);
ck($left['settings_blocks']===[]&&array_keys($right['settings_blocks'])===[4],'matrix determines independent contextual module settings');
ck(cms_structure_admin_context($scopeDb,['id'=>$rightUid,'block_id'=>2],['provider:fixture-display'=>'deny'],$catalog)['settings_blocks']===[],'site prohibition removes provider settings');
ck(cms_structure_provider_choices([],[],$catalog)['fixture-display']===$catalog['provider:fixture-display']['name'],'registered provider contributes its label without a new route');
ck(cms_theme_module_feature($block+['module_output'=>$disabled],'headline')===''&&cms_theme_module_feature($block,'headline')!=='','same template respects the selected structure');
ck(!isset(cms_theme_general_snippets($relative,null,$disabled)['heading'])&&isset(cms_theme_general_snippets($relative)['heading']),'scoped editor and shared editor');
// Exercise the real SQLite read model, not just its individual predicates.
require_once DR.'/system/core/site-editor/theme-draft-tools.php';
$editor=cms_theme_editor_placement_model($scopeDb,$relative,$theme,[]);
ck(array_keys($editor['placements'])===['4:ext-fixture-display'],'denied peer excluded from actual placement selector');
ck(cms_theme_editor_placement_model($scopeDb,$relative,$theme,['provider:fixture-display'=>'deny'])['placements']===[],'site prohibition excludes every placement');
$selection=cms_theme_editor_select_placement($editor['placements'],'4:ext-fixture-display');
ck((int)$selection['row']['structure_block']===2&&$selection['row']['page_uid']===$rightUid,'placement belongs to actual structure');
cms_query($scopeDb,'UPDATE core_page_blocks SET config_json=?,revision=revision+1 WHERE id=2',[json_encode($primaryConfig+['module_output'=>[$cardKey=>'0']])]);
$selection=cms_theme_editor_placement_model($scopeDb,$relative,$theme,[])['placements']['4:ext-fixture-display'];
ck(!isset(cms_theme_editor_projection($relative,$theme,$selection,[],null,[])['moduleSlots']['card']),'editor reads current owning structure, not auxiliary block config');
Module::$active=false;
ck(!cms_module_placement_current($scopeDb,$rightUid,'fixture-display','save_card'),'direct action cannot use deactivated provider');
$toggle(4,4,0);reject(fn()=>$toggle(4,5,1));
ck($blockState(4)===['enabled'=>0,'revision'=>5],'deactivated provider cannot be re-enabled by direct placement toggle');
ck(cms_theme_general_snippets($relative)===[]&&cms_theme_module_slots($relative)===[],'disabled insertion rejected');
ck(cms_theme_module_feature($block,'headline')===''&&cms_theme_module_feature($block,'card')==='','disabled direct output rejected');
ck(cms_theme_source_file($theme,$partial)===null&&cms_theme_block_file($theme,'ext-fixture-display')===null,'disabled runtime path rejected');
ck(!isset(cms_block_types()['fixture-display']),'disabled constructor block absent');
Module::$active=true;unlink($theme.'/'.$partial);symlink($theme.'/'.$relative,$theme.'/'.$partial);
ck(!cms_module_placement_current($scopeDb,$rightUid,'fixture-display','save_card'),'incomplete provider cannot execute a direct action');
reject(fn()=>$toggle(4,5,1));
ck($blockState(4)===['enabled'=>0,'revision'=>5],'incomplete provider cannot re-enable a placement');
ck(cms_theme_editor_source(DR.'/templates',$partial)===null&&cms_theme_module_feature($block,'card')==='','symlink partial rejected');
ck(!isset(cms_block_types()['fixture-display'])&&cms_theme_general_snippets($relative)===[]&&cms_theme_block_file($theme,'ext-fixture-display')===null,'incomplete extension unavailable in all three consumers');
ck(cms_query($scopeDb,"SELECT count(*) FROM core_operation_events WHERE kind='document.placement.finalized' AND subject='4'")->fetchColumn()===4,'exact committed placement receipts, denied toggles create none');
ck(cms_db_checks($scopeDb,true)===['integrity'=>true,'foreign_keys'=>true],'current installation schema remains intact');
echo "PASS: $n extension presentation, declaration, rendering, editor and constructor checks".($bridge?" (SQLite bridge).\n":".\n");
