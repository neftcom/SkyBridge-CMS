<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));
require DR.'/system/core/site-editor/page-tab-form.php';
require DR.'/system/admin-actions.php';
require DR.'/system/editor-drafts.php';
$n=0;
function composition_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function composition_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException|RuntimeException|JsonException $e){composition_check(true,'invalid composition rejected');return;}throw new LogicException('Invalid composition accepted');}
$record=['composition_version'=>1,'page_view'=>'tabs','page_blocks'=>[],'source_html'=>'<p>Original</p>','page_tabs'=>[
    ['uid'=>str_repeat('a',32),'id'=>'first','title'=>'First','html'=>'<p>First</p>','blocks'=>[],'appearance'=>'standard'],
    ['uid'=>str_repeat('b',32),'id'=>'second','title'=>'Second','html'=>'<p>Second</p>','blocks'=>[],'appearance'=>'standard']
]];
$tabs=cms_page_authored_tabs($record);
composition_check($tabs===$record['page_tabs'],'explicit authored tabs');
composition_check(cms_page_authored_tabs(array_replace($record,['page_view'=>'simple']))===[],'simple page hides tabs');
$next=sps_page_tabs_assign('any-page',[
    ['id'=>'second-new','title'=>'Second','html'=>'<p>Second</p>'],
    ['id'=>'first','title'=>'First','html'=>'<p>First</p>'],
    ['id'=>'new','title'=>'New','html'=>'']
],$tabs,[str_repeat('b',32),str_repeat('a',32),'']);
composition_check($next[0]['uid']===$tabs[1]['uid']&&$next[1]['uid']===$tabs[0]['uid'],'move and rename keep identity');
composition_check(sps_page_tab_uid_valid($next[2]['uid']),'fresh UID');
composition_check(sps_page_tab_renames($tabs,$next)===['second'=>'second-new'],'exact rename mapping');
$next=sps_page_blocks_from_form(['tab_blocks'=>['[]','[]','[]'],'tab_appearance'=>['standard','standard','standard']],$next);
$updated=array_replace($record,['page_tabs'=>$next]);
composition_check(cms_page_authored_tabs($updated)===$next,'current composition');
foreach(['people','unknown-document-layout','pub-news','../../config'] as $name)composition_reject(fn()=>sps_page_blocks_validate([$name]));
composition_reject(fn()=>sps_page_tabs_assign('x',$tabs,$tabs,[str_repeat('b',32),str_repeat('b',32)]));
composition_reject(fn()=>sps_page_tabs_assign('x',$tabs,$tabs,[str_repeat('c',32),'']));
composition_reject(fn()=>sps_page_composition_check(array_replace($record,['page_tabs'=>[$tabs[0],$tabs[0]]])));
composition_reject(fn()=>sps_page_composition_check(array_replace($record,['page_tabs'=>[]])));
composition_reject(fn()=>sps_page_composition_check(array_replace($record,['composition_version'=>99])));
composition_check($record['source_html']==='<p>Original</p>','source independent of tabs');
// Verify the actual HTML and the same request boundary used by draft and preview.
ob_start();sps_page_tab_fields('sample',$record);$html=ob_get_clean();
composition_check(!str_contains($html,'data-page-blocks')&&!str_contains($html,'page-blocks.js')&&!str_contains($html,'<select name="tab_appearance[]"'),'no empty picker or fictitious appearance selector');
composition_check(str_contains($html,'name="tab_uid[]" value="'.str_repeat('a',32).'"')&&str_contains($html,'name="tab_uid[]" value="'.str_repeat('b',32).'"'),'existing identities in form');
composition_check(str_contains($html,'name="page_blocks" value="[]"'),'fixed metadata invariant');
$empty=sps_article_empty('<p>Original</p>');
$simple=sps_site_page_form_record($empty,['page_view'=>'simple','page_blocks'=>'[]'],'sample');
composition_check($simple['source_html']===$empty['source_html']&&cms_page_authored_tabs($simple)===[],'simple page save uses canonical shape');
foreach([[],['page_view'=>'simple'],['page_view'=>'simple','page_blocks'=>'{}'],['page_view'=>'simple','page_blocks'=>'["fake"]'],['page_view'=>'tabs','page_blocks'=>'[]']] as $bad)
    composition_reject(fn()=>sps_site_page_form_record($empty,$bad,'sample'));
$form=['page_view'=>'tabs','page_blocks'=>'[]','tab_title'=>['Renamed'],'tab_id'=>['second-new'],'tab_html'=>['<p>Second</p>'],
    'tab_uid'=>[str_repeat('b',32)],'tab_blocks'=>['[]'],'tab_appearance'=>['standard']];
$context=['kind'=>'page','mode'=>'edit','id'=>'sample','base'=>str_repeat('a',64)];
$payload=[];foreach($form as $name=>$value) $payload[is_array($value)?$name.'[]':$name]=is_array($value)?$value:[$value];
composition_check(sps_editor_draft_data($context,$payload)===$payload,'current draft shape');
foreach(['tab_title[]','tab_id[]','tab_html[]','tab_uid[]','tab_blocks[]','tab_appearance[]'] as $field) {
    $bad=$payload;unset($bad[$field]);composition_reject(fn()=>sps_editor_draft_data($context,$bad));
    $bad=$form;unset($bad[substr($field,0,-2)]);composition_reject(fn()=>sps_site_page_form_record($record,$bad,'sample'));
}
foreach([['tab_uid[]'=>['invalid']],['tab_blocks[]'=>['{}']],['tab_appearance[]'=>['old']],['page_blocks'=>['["fake"]']]] as $bad)
    composition_reject(fn()=>sps_editor_draft_data($context,array_replace($payload,$bad)));
foreach([null,'{}','false','["fake"]',['fake']] as $bad) composition_reject(fn()=>sps_page_blocks_validate($bad));
composition_check(sps_page_tab_vectors([])===array_fill_keys(['tab_title','tab_id','tab_html','tab_uid','tab_blocks','tab_appearance'],[]),'empty vectors canonical');
if (class_exists('DOMDocument')) {
    $saved=sps_site_page_form_record($record,$form,'sample');
    composition_check($saved['page_tabs'][0]['uid']===str_repeat('b',32)&&sps_page_tab_renames($tabs,$saved['page_tabs'])===['second'=>'second-new'],'actual form preserves identity on rename');
} else echo "SKIP: nonempty editorial save requires PHP DOM.\n";
echo "PASS: $n neutral page composition and identity checks.\n";
