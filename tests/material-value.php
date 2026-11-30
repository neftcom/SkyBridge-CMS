<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/material-value.php';
$n=0;
function mat_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Material check '.($n+1));++$n;}
function mat_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException $e){mat_check(true);return;}throw new LogicException('Invalid input accepted');}
foreach([
    ['number','-0.000','0'],['number','123.4500','123.45'],['number','9007199254740993','9007199254740993'],
    ['number','-0.00100','-0.001'],['date','2028-02-29','2028-02-29'],['boolean','0','0'],
    ['boolean','1','1'],['text',' Text ','Text'],['textarea',"one\ntwo","one\ntwo"],
    ['email','user@example.test','user@example.test'],['url','https://example.test/a?b=1','https://example.test/a?b=1'],
    ['number','','']
] as [$type,$input,$expected]) mat_check(cms_material_value($type,$input)===$expected);
foreach([['number','01'],['number','1e9'],['number','NaN'],['number','1,2'],['number',1],
    ['date','2026-02-29'],['date','0000-01-01'],['boolean','true'],['email','not-email'],
    ['url','javascript:alert(1)'],['url','https://user:pass@example.test'],['url','//example.test'],
    ['unknown','x'],['text',"bad\0text"],['text',"\xff"]] as [$type,$value])
    mat_reject(fn()=>cms_material_value($type,$value));
$a='k-'.str_repeat('a',32);$b='k-'.str_repeat('b',32);$c='k-'.str_repeat('c',32);
mat_check(cms_material_category_keys([$b,$a,$b])===[$a,$b]);
mat_reject(fn()=>cms_material_category_keys(['x']));
mat_reject(fn()=>cms_material_field_key('private.field'));
mat_check(cms_material_metadata_normalize(['categories'=>[$b,$a],'values'=>['z'=>'','a'=>' 0 ']])===
    ['categories'=>[$a,$b],'values'=>['a'=>'0']]);
mat_reject(fn()=>cms_material_metadata_normalize(['categories'=>[],'values'=>['x'=>[]]]));
mat_reject(fn()=>cms_material_metadata_normalize(['categories'=>[],'values'=>[],'extra'=>1]));
cms_material_parent_valid([$a=>null,$b=>$a],$c,$b);mat_check(true);
mat_reject(fn()=>cms_material_parent_valid([$a=>null,$b=>$a],$a,$b));
mat_reject(fn()=>cms_material_parent_valid([$a=>null],$c,'missing'));
mat_reject(fn()=>cms_material_parent_valid([$a=>$b,$b=>$a],$c,$a));
$parents=[];$last=null;
for($i=0;$i<5000;$i++) {$key='k-'.str_pad(dechex($i),32,'0',STR_PAD_LEFT);$parents[$key]=$last;$last=$key;}
cms_material_parent_valid($parents,$c,$last);mat_check(true);
$fields=['cost'=>['field_type'=>'number','required'=>1],'where'=>['field_type'=>'text'],'flag'=>['field_type'=>'boolean']];
mat_check(cms_material_value_map($fields,['cost'=>'9007199254740993.00','where'=>' ','flag'=>'0'],true)===['cost'=>'9007199254740993','flag'=>'0']);
mat_check(cms_material_value_map($fields,['where'=>' Place '],false,false)===['where'=>'Place']);
foreach([['cost'=>'','where'=>'','flag'=>'0'],['cost'=>'1','where'=>''],['cost'=>'1','where'=>'','flag'=>'0','private'=>'x'],['cost'=>[],'where'=>'','flag'=>'0']] as $bad)
    mat_reject(fn()=>cms_material_value_map($fields,$bad,true));
mat_reject(fn()=>cms_material_value_map($fields,['unknown'=>'x'],false,false));
mat_reject(fn()=>cms_material_keys(['bad'=>'x'],'cms_material_field_key'));
mat_check(cms_material_keys(['z','a','z'],'cms_material_field_key',false)===['z','a']);
mat_check(cms_material_keys(['z','a','z'],'cms_material_field_key')===['a','z']);
echo "PASS: $n material type, identity and hierarchy checks.\n";
