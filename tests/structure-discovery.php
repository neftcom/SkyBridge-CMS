<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
class Module {
    public static bool $active=true;
    public static function registry(): array {static $r=null;return $r??=require DR.'/system/module-registry.php';}
    public static function enabled($id): bool {return self::$active&&isset(self::registry()[$id]);}
}
require DR.'/system/core/search-blocks.php';
require_once DR.'/system/core/theme-fields.php';
require_once DR.'/system/core/content-input.php';
require_once DR.'/system/core/content-layout.php';
require_once DR.'/system/core/structure-functions.php';
$n=0;function discovery_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function discovery_reject(callable $fn): void {try {$fn();} catch(InvalidArgumentException|DomainException $e) {discovery_check(true,'invalid declaration rejected');return;}throw new LogicException('Invalid discovery binding accepted.');}
$id='content-blocks';$provider='provider:'.$id;$title=cms_module_output_key($id,'title');$body=cms_module_output_key($id,'body');
$registry=cms_tool_registry('search');$cap=$registry[$id];$types=$cap['types'];
discovery_check($types['page']['function_fields']===['title'=>['title'],'text'=>['body']],'real manifest declares discovery dependencies');
$catalog=cms_structure_function_catalog();
discovery_check($catalog[$title]['discovery_fields']===['page|title']&&$catalog[$body]['discovery_fields']===['page|text'],'matrix discovers bindings from manifest');
discovery_check(cms_presentation_provider_ready($id)&&cms_theme_module_ready($id)&&!cms_theme_module_ready($id,DR.'/templates/missing'),'actual template readiness');
Module::$active=false;discovery_check(!cms_presentation_provider_ready($id),'inactive provider not ready');Module::$active=true;
class DiscoveryFixtureDb extends PDO {public function __construct() {}}
$block=['id'=>17,'name'=>'<b>Visible page</b>','config'=>['title'=>'Moduleword','body'=>'Bodyword']];
$item=iterator_to_array(cms_block_contract($id)['search'](new DiscoveryFixtureDb(),$block,'page'),false)[0];
$render=['view'=>'text','data'=>$block['config']];
foreach(['auto','0','1'] as $pt) foreach(['auto','0','1','deny'] as $ps)
foreach(['auto','0','1'] as $tt) foreach(['auto','0','1','deny'] as $ts)
foreach(['auto','0','1'] as $bt) foreach(['auto','0','1','deny'] as $bs) {
    $modes=[$provider=>$pt,$title=>$tt,$body=>$bt];$policy=[$provider=>$ps,$title=>$ts,$body=>$bs];
    $available=static fn($l,$s)=>$s!=='deny'&&($l==='1'||($l==='auto'&&$s!=='0'));
    $t=$available($pt,$ps)&&$available($tt,$ts);$b=$available($pt,$ps)&&$available($bt,$bs);
    $projected=cms_search_project_types($id,$types,false,$modes,$policy);
    $fields=[];if($t)$fields[]='title';if($b)$fields[]='text';
    discovery_check(($projected['page']['fields']??[])===$fields,'local and site policy resolved for search');
    if (!$fields) {discovery_check($projected===[],'empty projection is not a result');continue;}
    $record=cms_search_record_projection($item,$projected['page'],$block['name']);
    discovery_check(($record['title']===($t?'Moduleword':'Visible page')&&$record['text']===($b?'Bodyword':'')&&$record['summary']===''),'no concealed title or text in projection');
    $record+=['url'=>'/fixture#block-17','kind'=>'page'];
    discovery_check((sps_search_match($record,['bodyword'])!==null)===$b&&(sps_search_match($record,['moduleword'])!==null)===$t,'concealed values cannot match');
}
foreach(['0','1'] as $t) foreach(['0','1'] as $b) {
    $modes=[$title=>$t,$body=>$b];$p=cms_search_project_types($id,$types,false,$modes,[]);
    discovery_check((cms_theme_module_feature($render+['module_output'=>$modes],'title')!=='')===in_array('title',$p['page']['fields']??[],true),'real renderer and search agree on title');
    discovery_check((cms_theme_module_feature($render+['module_output'=>$modes],'body')!=='')===in_array('text',$p['page']['fields']??[],true),'real renderer and search agree on body');
}
discovery_check($block['config']===['title'=>'Moduleword','body'=>'Bodyword'],'saved provider data unchanged');
$external=['id'=>'notes','api'=>1,'schema_version'=>1,'storage'=>'none','block'=>true,'requires'=>[],'uses'=>['search','public_addresses'],
    'capabilities'=>['presentation'=>['api'=>1,'partials'=>[],'functions'=>['heading'=>['heading','text','title'],'body'=>['body','text','text'],'attachment'=>['attachment','text','files']]],
        'search'=>['api'=>1,'source'=>'block','deduplicate'=>'scope','files'=>true,'types'=>['notes'=>['fields'=>['title','summary','text'],'label'=>'title','function_fields'=>['title'=>['heading'],'text'=>['heading','body'],'files'=>['attachment']]]]],'public_addresses'=>['api'=>1,'types'=>['notes']]]];
$valid=cms_module_manifest_validate($external,'notes');$types=$valid['capabilities']['search']['types'];
foreach([[],['text'=>[]],['text'=>['foreign']],['text'=>['body','body']],['text'=>['x'=>'body']],['text'=>['output:notes:body']],['secret'=>['body']],['text'=>'body'],['text'=>[false]]] as $bad) {
    $m=$external;$m['capabilities']['search']['types']['notes']['function_fields']=$bad;discovery_reject(fn()=>cms_module_manifest_validate($m,'notes'));
}
$m=$external;$m['capabilities']['search']['files']=false;discovery_reject(fn()=>cms_module_manifest_validate($m,'notes'));
$m=$external;unset($m['capabilities']['presentation']);discovery_reject(fn()=>cms_module_manifest_validate($m,'notes'));
$m=$external;$m['capabilities']['search']['types']['notes']['fields']=['title'];discovery_reject(fn()=>cms_module_manifest_validate($m,'notes'));
$h='output:notes:heading';$b='output:notes:body';$f='output:notes:attachment';
$p=cms_search_project_types('notes',$types,true,[$h=>'0'],[]);
discovery_check($p['notes']['fields']===['summary','text']&&$p['notes']['files'],'unbound summary and alternative body slot remain');
$q=cms_search_project_types('notes',$types,true,[$h=>'0',$b=>'0',$f=>'0'],[]);
discovery_check($q['notes']['fields']===['summary']&&!$q['notes']['files'],'attachment and text denied independently');
discovery_check(cms_search_project_types('notes',$types,true,['provider:notes'=>'1'],['provider:notes'=>'deny'])===[],'site provider prohibition');
discovery_check(cms_search_scope_key('notes','scope',$p,false)!==cms_search_scope_key('notes','scope',$q,false),'same scope with different projections stays discoverable');
discovery_check(cms_search_scope_key('notes','scope',$p,false)===cms_search_scope_key('notes','scope',$p,false),'identical projection deduplicates');
discovery_check(cms_search_scope_key('notes','scope',$p,true)===cms_search_scope_key('notes','scope',$q,true),'sitemap preserves scope identity');
$reg=['notes'=>$valid['capabilities']['search']];$narrow=cms_search_policy_effective($reg,['disabled'=>[],'files_off'=>['notes'],'omit'=>['notes|notes|text']]);
$p=cms_search_project_types('notes',$narrow['notes']['types'],$narrow['notes']['files'],[$h=>'1'],[]);
discovery_check($p['notes']['fields']===['title','summary']&&!$p['notes']['files'],'matrix cannot broaden search policy');
discovery_check(cms_search_project_types('notes',$types,false,[],[])['notes']['fields']===['title','summary','text'],'independent sitemap projection ignores search-specific omissions');
discovery_check(cms_search_section_allowed(['section_search'=>null],['search_index'=>'deny'])&&!cms_search_section_allowed(['section_search'=>'1'],['search_index'=>'deny']),'ordinary page search independent of structure-only prohibition');
echo "PASS: $n matrix discovery, provider, projection and search checks.\n";
