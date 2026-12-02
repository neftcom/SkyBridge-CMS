<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/content-layout.php';
$n=0;
function layout_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function layout_reject(callable $fn): void {try {$fn();} catch(InvalidArgumentException $e) {layout_check(true,'invalid input');return;}throw new LogicException('Invalid layout accepted');}
$public=['name'=>['title'=>'Name','field_type'=>'text'],'photo'=>['title'=>'Photo','field_type'=>'image','href'=>'/files/photo.png'],'role'=>['title'=>'Role','field_type'=>'text']];
$known=$public+['secret'=>['title'=>'Private','field_type'=>'text'],'other'=>['title'=>'Other','field_type'=>'image']];
layout_check(cms_content_layout_order('role, photo  name',$known)==="role\nphoto\nname",'ordered keys');
layout_check(array_keys(cms_content_layout_select($public,"role\nsecret\nphoto"))===['role','photo'],'never adds hidden fields');
layout_check(cms_content_layout_select($public,'*')===$public,'all fields');
layout_check(cms_content_layout_select($public,'-')===[],'no fields');
layout_check(cms_content_layout_order('')==='-','empty explicit selection');
layout_check(cms_content_layout_select($public,'removed')===[],'stale fields fail closed');
foreach (['role role','name<script>','unknown','* role',[],"role\x00photo"] as $bad) layout_reject(fn()=>cms_content_layout_order($bad,$known));
$d=cms_content_layout_config([],$known);
layout_check($d['navigation']==='pages'&&$d['preview_fields']==='*'&&$d['detail_fields']==='*'&&$d['card_width']==='normal','defaults');
foreach (cms_content_layout_enums() as $key=>[$default,$label,$choices]) foreach(array_keys($choices) as $v) {
    $v=(string)$v;layout_check(cms_content_layout_config([$key=>$v])[$key]===$v,'enum '.$key);
}
foreach ([['navigation'=>'javascript:bad'],['card_width'=>'100vw'],['show_summary'=>'yes'],['show_type'=>[]],['detail_fields'=>'missing'],['image_position'=>'absolute'],['grid_columns'=>'9'],['scroll_height'=>'1px'],['image_field'=>'role'],['image_field'=>'photo other']] as $bad) layout_reject(fn()=>cms_content_layout_config($bad,$known));
layout_check(cms_content_layout_flag($d,'show_summary',true)&&!cms_content_layout_flag($d,'show_summary',false),'automatic flags');
$custom=cms_content_layout_config(['show_summary'=>0,'show_author'=>1,'preview_fields'=>'photo','detail_fields'=>'role name','preview_groups'=>"Contact | role, name\nPrivate | secret",'detail_groups'=>'Portrait | photo','image_field'=>'photo','grid_columns'=>'3'],$known);
layout_check(!cms_content_layout_flag($custom,'show_summary',true)&&cms_content_layout_flag($custom,'show_author',false),'explicit flags');
layout_check($custom['preview_fields']==='photo'&&$custom['detail_fields']==="role\nname",'independent views');
layout_check($custom['preview_groups']==="Contact | role name\nPrivate | secret"&&$custom['detail_groups']==='Portrait | photo','canonical groups');
$s=cms_content_layout_sections($public,$custom['preview_groups']);
layout_check(count($s)===2&&$s[0]['title']===''&&array_keys($s[0]['fields'])===['photo']&&$s[1]['title']==='Contact'&&array_keys($s[1]['fields'])===['role','name'],'group order, hidden section excluded');
layout_check(cms_content_layout_sections([], 'Private | secret')===[],'no private group labels');
layout_check(cms_content_layout_sections($public,'')[0]['fields']===$public,'ungrouped default');
foreach(['Bad',' | name','A | *','A | -','A | unknown',"A | name\nB | name","A\x00 | role",'A | name | role'] as $bad) layout_reject(fn()=>cms_content_layout_groups($bad,$known));
$fields=$public;layout_check(cms_content_layout_thumbnail($fields,'other')===''&&$fields===$public,'missing explicit image never falls back');
layout_check(cms_content_layout_thumbnail($fields,'role')===''&&$fields===$public,'not an image');
layout_check(cms_content_layout_thumbnail($fields,'-')===''&&$fields===$public,'no thumbnail');
layout_check(cms_content_layout_thumbnail($fields,'photo')==='/files/photo.png'&&!isset($fields['photo']),'explicit authorized image removed once');
$fields=$public;layout_check(cms_content_layout_thumbnail($fields,'*')==='/files/photo.png'&&!isset($fields['photo']),'automatic authorized image');
layout_check(cms_content_layout_thumbnail($fields,'*')==='','no image available');
$dateFields=['when'=>['field_type'=>'date','value'=>'2026-12-03'],'invalid'=>['field_type'=>'date','value'=>'2026-02-31'],'text_date'=>['field_type'=>'text','value'=>'2026-11-29']];
layout_check(cms_content_layout_date($dateFields,'when')==='2026-12-03','explicit event date');
layout_check(cms_content_layout_date($dateFields,'*')==='2026-12-03','authorized automatic date');
foreach(['-','missing','text_date','invalid'] as $key) layout_check(cms_content_layout_date($dateFields,$key)==='','no invented event date '.$key);
layout_check(cms_content_layout_date([], '*')==='','hidden date excluded');
layout_check(cms_content_layout_config(['date_field'=>'when'],$dateFields)['date_field']==='when','validated date field');
foreach(['text_date','when invalid','../when'] as $key) layout_reject(fn()=>cms_content_layout_config(['date_field'=>$key],$dateFields));
$place='p-'.str_repeat('a',32);$photo='p-'.str_repeat('b',32);$date='p-'.str_repeat('c',32);
$map=['location'=>['field_key'=>'location','parameter_key'=>$place,'field_type'=>'text','value'=>'Amsterdam'],
    'picture'=>['field_key'=>'picture','parameter_key'=>$photo,'field_type'=>'image','href'=>'/files/photo.png'],
    'starts'=>['field_key'=>'starts','parameter_key'=>$date,'field_type'=>'date','value'=>'2026-12-03']];
$shared='@'.$place;
layout_check(cms_content_layout_order($shared)===$shared,'shared selector grammar');
layout_reject(fn()=>cms_content_layout_order('@missing'));
layout_check(cms_content_layout_select($map,$shared)===[$shared=>$map['location']],'common identity selects local value');
layout_check(array_keys(cms_content_layout_select($map,"location\n".$shared))===['location'],'same value displayed once');
layout_check(cms_content_layout_select($map,'@p-'.str_repeat('d',32))===[],'unknown common selector does not expose a field');
layout_check(cms_content_layout_sections(cms_content_layout_select($map,$shared),'Place | location')[0]['title']==='Place','grouping resolves selected alias');
layout_check(count(cms_content_layout_sections($map,"First | ".$shared."\nSecond | location"))===2,'same parameter cannot populate two groups');
$fields=$map;
layout_check(cms_content_layout_thumbnail($fields,'@'.$photo)==='/files/photo.png'&&!isset($fields['picture']),'shared image consumed once');
layout_check(cms_content_layout_date($map,'@'.$date)==='2026-12-03','shared event date');
layout_check(cms_content_layout_date(array_diff_key($map,['starts'=>true]),'@'.$date)==='','missing authorized date is not invented');
// Every declared collection consumes the same author operation gate.
foreach(array_keys(cms_presentation_catalog()['collections']) as $mode) {
    $c=['view'=>$mode,'accept_entries'=>1];
    foreach(['content_submit'=>'display_submission','content_comment'=>'display_discussion'] as $action=>$flag) {
        layout_check(cms_content_author_action_available($c,$action,[]),'default author action '.$mode);
        layout_check(!cms_content_author_action_available($c+[$flag=>'0'],$action,[]),'local prohibition '.$mode);
        layout_check(!cms_content_author_action_available($c,$action,[$flag=>'0']),'site default off '.$mode);
        layout_check(cms_content_author_action_available($c+[$flag=>'1'],$action,[$flag=>'0']),'permitted override '.$mode);
        layout_check(!cms_content_author_action_available($c+[$flag=>'1'],$action,[$flag=>'deny']),'site prohibition cannot be overridden '.$mode);
    }
}
foreach(['component','form','unknown',[],42] as $mode) foreach(['content_submit','content_comment'] as $action)
    layout_check(!cms_content_author_action_available(['view'=>$mode,'accept_entries'=>1],$action,[]),'non-collection cannot accept ordinary author action');
foreach([[],['accept_entries'=>0],['accept_entries'=>'1'],['accept_entries'=>1,'entry'=>'fixed']] as $c)
    layout_check(!cms_content_author_action_available($c,'content_submit',[]),'no eligible submission definition');
layout_check(cms_content_author_action_available(['type'=>'fixture'],'content_comment',[]),'selection-only comment retains ordinary defaults');
layout_check(!cms_content_author_action_available(['accept_entries'=>1],'unknown',[]),'unknown author operation rejected');
echo "PASS: $n content layout checks.\n";
