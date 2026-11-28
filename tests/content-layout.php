<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/content-layout.php';
$n=0;
function layout_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function layout_reject(callable $fn): void {try {$fn();} catch(InvalidArgumentException $e) {layout_check(true,'invalid input');return;}throw new LogicException('Invalid layout accepted');}
$public=['name'=>['title'=>'Name'],'photo'=>['title'=>'Photo'],'role'=>['title'=>'Role']];
$known=$public+['secret'=>['title'=>'Private']];
layout_check(cms_content_layout_order('role, photo  name',$known)==="role\nphoto\nname",'ordered keys');
layout_check(array_keys(cms_content_layout_select($public,"role\nsecret\nphoto"))===['role','photo'],'never adds hidden fields');
layout_check(cms_content_layout_select($public,'*')===$public,'all fields');
layout_check(cms_content_layout_select($public,'-')===[],'no fields');
layout_check(cms_content_layout_order('')==='-','empty explicit selection');
layout_check(cms_content_layout_select($public,'removed')===[],'stale fields fail closed');
foreach (['role role','name<script>','unknown','* role',[],"role\x00photo"] as $bad) layout_reject(fn()=>cms_content_layout_order($bad,$known));
$d=cms_content_layout_config([],$known);
layout_check($d['navigation']==='pages'&&$d['preview_fields']==='*'&&$d['detail_fields']==='*'&&$d['card_width']==='normal','defaults');
foreach (['pages','horizontal','vertical'] as $mode) layout_check(cms_content_layout_config(['navigation'=>$mode])['navigation']===$mode,'navigation');
foreach (['compact','normal','wide'] as $width) layout_check(cms_content_layout_config(['card_width'=>$width])['card_width']===$width,'card width');
foreach ([['navigation'=>'javascript:bad'],['card_width'=>'100vw'],['show_summary'=>'yes'],['show_type'=>[]],['detail_fields'=>'missing']] as $bad) layout_reject(fn()=>cms_content_layout_config($bad,$known));
layout_check(cms_content_layout_flag($d,'show_summary',true)&&!cms_content_layout_flag($d,'show_summary',false),'automatic flags');
$custom=cms_content_layout_config(['show_summary'=>0,'show_author'=>1,'preview_fields'=>'photo','detail_fields'=>'role name'],$known);
layout_check(!cms_content_layout_flag($custom,'show_summary',true)&&cms_content_layout_flag($custom,'show_author',false),'explicit flags');
layout_check($custom['preview_fields']==='photo'&&$custom['detail_fields']==="role\nname",'independent views');
echo "PASS: $n content layout checks.\n";
