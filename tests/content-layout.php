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
echo "PASS: $n content layout checks.\n";
