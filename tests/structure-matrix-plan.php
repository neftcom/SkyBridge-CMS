<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/content-input.php';
require_once dirname(__DIR__)."/system/core/locale.php";
require_once dirname(__DIR__).'/system/core/theme-fields.php';
require_once dirname(__DIR__).'/system/core/structure-functions.php';
$n=0;function matrix_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function matrix_reject(callable $fn): void {try {$fn();} catch(InvalidArgumentException|DomainException $expected) {matrix_check(true,'invalid change rejected');return;}throw new LogicException('Invalid matrix plan accepted.');}
// Real core catalog; only the availability of the declared test provider is simulated.
$catalog=cms_structure_function_catalog();$provider='provider:ai-chat';$child=cms_module_output_key('ai-chat','compose');$other=cms_module_output_key('ai-chat','history');
foreach($catalog as &$spec) if (($spec['owner']??'')==='ai-chat') $spec['ready']=true;unset($spec);
matrix_check($catalog['feed_attachments']['site_modes']===['auto','deny'],'attachments support a global prohibition');
$config=['view'=>'table','type'=>'forum-a','set'=>'set-a','accept_entries'=>1,'feed_format'=>'both','feed_inherit'=>['rss'],'display_discussion'=>'0','display_neighbors'=>'1',
    'module_output'=>[$provider=>'0',$child=>'0',$other=>'1'],'feed_title'=>'Keep','size'=>37,'show_fields'=>0];
$rules=cms_structure_rule_defaults('forum');$profile=cms_content_typical_input('forum');
$plan=static fn(array $changes,array $policy=[],?array $base=null)=>cms_structure_function_plan($base??$config,$rules,$profile,0,$catalog,$changes,$policy);
$row=$config+$rules+['author_profile'=>$profile,'sitemap'=>0,'preset'=>'forum','address'=>'/a','visibility'=>'assigned'];
$local=cms_structure_function_modes($row,$catalog);
$attachmentRow=$row+['feed_attachments'=>1];
$attachmentProjection=cms_structure_function_projection($attachmentRow,$catalog,false,['feed_attachments'=>'deny']);
matrix_check(!$attachmentProjection['states']['feed_attachments']&&$attachmentProjection['modes']['feed_attachments']==='1','global prohibition retains stored preference but suppresses effective attachments');
matrix_check($local['rss']==='auto'&&$local['json']==='1'&&$local[$child]==='0'&&$local[$provider]==='0','local choices distinct from effective state');
$open=$plan([$child=>'1',$provider=>'1']);
matrix_check($open===$plan([$provider=>'1',$child=>'1']),'dependency result independent of request order');
matrix_check($open['config']['module_output'][$child]==='1'&&$open['config']['module_output'][$provider]==='1','enable provider and child in one plan');
foreach([[$child=>'1'],[$provider=>'0',$child=>'1'],[$child=>'0']] as $bad) matrix_reject(fn()=>$plan($bad));
$base=$open['config'];$closed=$plan([$provider=>'0',$child=>'1',$other=>'1'],[],$base);
matrix_check($closed['config']['module_output']===[$provider=>'0',$child=>'1',$other=>'1'],'disabling parent preserves unchanged visible child values');
matrix_reject(fn()=>$plan([$provider=>'0',$child=>'0'],[],$base));
matrix_reject(fn()=>$plan([$provider=>'1',$child=>'1'],[$provider=>'deny']));
matrix_reject(fn()=>$plan([$child=>'0'],[$child=>'deny'],$base));
foreach([['pagination'=>'0'],['unknown'=>'1'],['rss'=>[]],['input_title'=>'auto'],['accept_entries'=>'2'],['rss'=>1]] as $bad) matrix_reject(fn()=>$plan($bad));
$no=$plan([]);matrix_check($no['config']===$config&&$no['rules']===$rules&&$no['profile']===$profile&&$no['sitemap']===0,'no-op leaves all persisted values unchanged');
$edited=$plan(['rss'=>'0','json'=>'auto','input_title'=>'2','allow_create'=>'0','sitemap'=>'1']);
matrix_check(cms_content_feed_local_modes($edited['config'])===['rss'=>'0','json'=>'auto'],'feeds use same independent modes');
matrix_check($edited['rules']['allow_create']===0&&$edited['config']['accept_entries']===1,'type and placement remain independent');
matrix_check($edited['config']['type']==='forum-a'&&$edited['config']['set']==='set-a'&&$edited['config']['size']===37&&$edited['config']['feed_title']==='Keep','matrix does not change unrelated placement settings');
$policy=['rss'=>'deny','display_discussion'=>'deny',$child=>'deny'];
$typical=cms_structure_function_typical_changes($row,$catalog,$policy);
matrix_check(!isset($typical['rss'])&&!isset($typical['display_discussion'])&&!isset($typical[$child]),'typical restore does not submit blocked values');
matrix_check($typical[$provider]==='auto'&&$typical[$other]==='auto','typical restore can re-enable provider and restore its eligible child');
$preview=cms_structure_function_projection($row,$catalog,true,$policy);$planned=$plan($typical,$policy);
$projected=array_replace($planned['config'],$planned['rules'],['author_profile'=>$planned['profile'],'sitemap'=>$planned['sitemap']]);
matrix_check($preview===cms_structure_function_projection($projected,$catalog,false,$policy),'preview is exactly the write projection');
matrix_check($planned['config']['view']==='table'&&$planned['config']['feed_title']==='Keep'&&$planned['config']['size']===37,'typical restore does not reset presentation mode or feed metadata');
matrix_check($preview['blocked']['rss']==='blocked'&&$preview['modes']['rss']==='auto'&&!$preview['states']['rss'],'deny preserves inherited preference');
matrix_check($preview['blocked'][$child]==='blocked'&&$preview['modes'][$child]==='0','deny preserves child preference');
$siteOff=cms_structure_function_projection($row,$catalog,true,[$provider=>'0']);
matrix_check($siteOff['blocked'][$child]==='module_off'&&$siteOff['modes'][$child]==='0','typical restore preserves children when inherited provider remains off');
// Exhaustive RSS/JSON mode and policy combinations, including inheritance.
foreach(['auto','0','1'] as $r) foreach(['auto','0','1'] as $j) {
    $c=cms_content_feed_apply_modes(['feed_format'=>'off','feed_title'=>'Keep'],['rss'=>$r,'json'=>$j],[]);
    matrix_check(cms_content_feed_local_modes($c)===['rss'=>$r,'json'=>$j],'round trip independent modes');
    foreach(['auto','0','1','deny'] as $sr) foreach(['auto','0','1','deny'] as $sj) {
        $p=['rss'=>$sr,'json'=>$sj];$expected=[];
        foreach(['rss'=>$r,'json'=>$j] as $k=>$v) if ($p[$k]!=='deny'&&($v==='1'||($v==='auto'&&$p[$k]==='1'))) $expected[]=$k;
        matrix_check(cms_content_feed_formats($c,$p)===$expected,'effective formats for every policy combination');
        $controls=cms_content_feed_controls($c,$p);
        matrix_check($controls['rss']['mode']===$r&&$controls['json']['mode']===$j&&$controls['rss']['blocked']===($sr==='deny')&&$controls['json']['blocked']===($sj==='deny'),'same native controls and stored modes');
        matrix_check($controls['rss']['effective']===in_array('rss',$expected,true)&&$controls['json']['effective']===in_array('json',$expected,true),'same effective state');
        $changes=[];if($sr!=='deny')$changes['rss']='auto';if($sj!=='deny')$changes['json']='0';
        $new=cms_content_feed_update($c,['feed_modes'=>$changes],$p);
        matrix_check(cms_content_feed_local_modes($new)===['rss'=>$sr==='deny'?$r:'auto','json'=>$sj==='deny'?$j:'0']&&$new['feed_title']==='Keep','native edit preserves denied format and unrelated values');
    }
}
foreach([['feed_modes'=>[],'feed_format'=>'both'],['feed_modes'=>'auto'],['feed_modes'=>['atom'=>'1']],['feed_modes'=>['rss'=>true]],['feed_modes'=>['rss'=>'0']]] as $bad)
    matrix_reject(fn()=>cms_content_feed_update($config,$bad,['rss'=>'deny']));
matrix_check(cms_content_feed_update($config,[],['rss'=>'deny','json'=>'deny'])===$config,'absent controls preserve both formats');
matrix_check(cms_content_feed_update($config,['feed_format'=>'both'],['rss'=>'deny'])===$config,'combined unchanged internal format preserves inheritance');
matrix_reject(fn()=>cms_content_feed_update($config,['feed_format'=>'json'],['rss'=>'deny']));
// Independent mode lookup must not parse unrelated metadata; the full
// provider validator still checks metadata when the placement is written.
matrix_check(cms_content_feed_selection(['feed_format'=>'both','feed_size'=>'invalid'])===['rss','json'],'selection only reads format');
matrix_reject(fn()=>cms_content_feed_config(['feed_format'=>'both','feed_size'=>'invalid']));
require_once dirname(__DIR__).'/system/core/admin.php';
require_once dirname(__DIR__).'/templates/base-minimal/components/field-control.php';
$fields=[['key'=>'feed_format','type'=>'select','label'=>'Feeds','value'=>'both','options'=>cms_content_feed_modes()],['key'=>'display_neighbors','type'=>'select','label'=>'Neighbors','value'=>'1','options'=>['auto'=>'Auto',0=>'No',1=>'Yes']]];
$projected=cms_admin_content_block_fields($fields,$config,['json'=>'deny','display_neighbors'=>'deny']);
matrix_check($projected[0]['feed_controls']===cms_content_feed_controls($config,['json'=>'deny','display_neighbors'=>'deny']),'block form and matrix use identical feed projection');
matrix_check(array_keys($projected[1]['options'])===[1],'block form preserves denied layout choice');
$field=['key'=>'feed_sources','type'=>'textarea','label'=>'Feed sources','value'=>"2\n1",'feed_source_choices'=>[1=>'First',2=>'Second']];
$h='cms_h';ob_start();require dirname(__DIR__).'/templates/admin/components/block-field.php';$sourceHtml=ob_get_clean();
matrix_check(str_contains($sourceHtml,'data-feed-sources')&&str_contains($sourceHtml,'name="config[feed_sources]"')&&str_contains($sourceHtml,'data-feed-source-action="up"')&&str_contains($sourceHtml,"2\n1"),'native feed source editor retains ordered no-JS value');
$h='cms_h';$field=$projected[0];ob_start();require dirname(__DIR__).'/templates/admin/components/block-field.php';$html=ob_get_clean();
matrix_check(str_contains($html,'name="config[feed_modes][rss]"')&&!str_contains($html,'name="config[feed_modes][json]"')&&!str_contains($html,'name="config[feed_format]"'),'actual block template omits prohibited input');
// Four independent creation combinations and shared type edit guards.
require_once dirname(__DIR__).'/system/core/site-builder.php';
foreach([
    [[],['preset'=>'forum','independent_type'=>1,'independent_catalog'=>1]],
    [['source_type'=>'shared'],['preset'=>'shared','independent_catalog'=>1]],
    [['source_catalog'=>'common'],['preset'=>'forum','independent_type'=>1,'source_catalog'=>'common']],
    [['source_type'=>'shared','source_catalog'=>'common'],['preset'=>'shared','source_catalog'=>'common']]
] as [$selection,$expected]) matrix_check(cms_site_builder_source_plan('forum',$selection)===$expected,'independent source selection');
foreach([['source_type'=>null],['source_type'=>[]],['source_type'=>'../bad'],['source_catalog'=>null],['source_catalog'=>'../bad']] as $bad)
    matrix_reject(fn()=>cms_site_builder_source_plan('forum',$bad));
$shared=$row+['shared_type'=>true,'visibility'=>'assigned','default_role'=>'reader'];
$rules=cms_content_rule_values($shared);
matrix_check(cms_site_builder_type_changes($shared,$rules,(int)$shared['author_profile'],'assigned','reader')===['rules'=>false,'access'=>false],'unchanged shared rules do not bump revision');
matrix_reject(fn()=>cms_site_builder_type_changes($shared,array_replace($rules,['comments'=>1-$rules['comments']])));
matrix_reject(fn()=>cms_site_builder_type_changes($shared,$rules,null,'public'));
matrix_reject(fn()=>cms_site_builder_type_changes($shared,$rules,((int)$shared['author_profile']+1)%27));
$typical=cms_structure_function_typical_changes($shared,$catalog,[]);
matrix_check(!isset($typical['comments'])&&!isset($typical['input_title'])&&isset($typical['accept_entries']),'typical mode only changes local controls of shared type');
$sharedProjection=cms_structure_function_projection($shared,$catalog,true,[]);
matrix_check($sharedProjection['blocked']['comments']==='structure_shared_type'&&$sharedProjection['blocked']['input_title']==='structure_shared_type','matrix identifies common rule ownership');
echo "PASS: $n matrix plan, dependency, preview, feed mode and shared-source checks.\n";
