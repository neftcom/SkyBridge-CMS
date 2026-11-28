<?php
if (PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/system/core/component-format.php';
$n=0;
function component_check(bool $ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function component_reject(callable $fn): void {global $n;try {$fn();}catch(InvalidArgumentException $e){++$n;return;}throw new LogicException('Invalid component accepted.');}
$types=['@title'=>'text','@body'=>'html','label'=>'text','file'=>'file','url'=>'url','image'=>'image','links'=>'references','secret'=>'text'];
$layout=cms_component_layout(['direction'=>'row','elements'=>[
    ['field'=>'@title','role'=>'heading'],
    ['field'=>'file','role'=>'button','label_field'=>'label','action'=>'download','icon'=>'download','color'=>'#FFDD00'],
    ['field'=>'url','role'=>'button','action'=>'new_tab'],
    ['field'=>'image','role'=>'image'],
    ['field'=>'links','role'=>'button'],
    ['field'=>'secret','role'=>'text']
]],$types);
$fields=[
    '@title'=>['field_type'=>'text','value'=>'Shared title','title'=>'Title'],
    'file'=>['field_type'=>'file','value'=>'/files/report.pdf','href'=>'/files/report.pdf','title'=>'File'],
    'label'=>['field_type'=>'text','value'=>'Report','title'=>'Label'],
    'url'=>['field_type'=>'url','value'=>'https://example.test/','href'=>'https://example.test/','title'=>'External'],
    'image'=>['field_type'=>'image','href'=>'/files/image.png','title'=>'Image'],
    'links'=>['field_type'=>'references','links'=>[['href'=>'/a','title'=>'A'],['href'=>'/b','title'=>'B']],'title'=>'Links']
];
$p=cms_component_project($layout,$fields);
component_check(count($p['nodes'])===6,'hidden field omitted, references expanded');
component_check(array_column($p['nodes'],'role')===['heading','button','button','image','button','button'],'ordered composition');
component_check($p['nodes'][1]['text']==='Report'&&$p['nodes'][1]['action']==='download'&&$p['nodes'][1]['contrast']==='#000000','file caption and contrast');
component_check($p['nodes'][4]['text']==='A'&&$p['nodes'][5]['href']==='/b','ordered button group');
$other=cms_component_project($layout,$fields,['component_direction'=>'grid','component_variant'=>'outline','component_color'=>'#000000','component_size'=>'compact']);
component_check($other['direction']==='grid'&&$other['nodes'][1]['variant']==='outline'&&$other['nodes'][1]['contrast']==='#ffffff','placement style override');
component_check($layout['direction']==='row'&&$layout['elements'][1]['color']==='#ffdd00','shared definition unchanged');
$without=$fields;unset($without['label'],$without['links'],$without['image']);
component_check(count(cms_component_project($layout,$without)['nodes'])===2,'revoked caption, image and targets omitted');
$changed=$fields;$changed['label']['value']='Revised report';
component_check(cms_component_project($layout,$changed)['nodes'][1]['text']==='Revised report','shared data live');
component_check(cms_component_contrast('#ffffff')==='#000000'&&cms_component_contrast('#000000')==='#ffffff','accessible fill colors');
component_check(cms_component_layout([])['elements']===[],'empty design');
foreach([
    ['direction'=>'position:absolute'],
    ['align'=>[]],
    ['elements'=>['bad']],
    ['elements'=>[['field'=>'missing','role'=>'text']]],
    ['elements'=>[['field'=>'file','role'=>'rich']]],
    ['elements'=>[['field'=>'url','role'=>'button','action'=>'download']]],
    ['elements'=>[['field'=>'url','role'=>'button','action'=>'javascript']]],
    ['elements'=>[['field'=>'url','role'=>'button','color'=>'red;display:none']]],
    ['elements'=>[['field'=>'url','role'=>'button','icon'=>'<svg>']]],
    ['elements'=>[['field'=>'url','role'=>'button','href'=>'https://example.test/']]],
    ['elements'=>[['field'=>'links','role'=>'button','label_field'=>'label']]],
    ['elements'=>[['field'=>'image','role'=>'image','action'=>'new_tab']]],
    ['elements'=>[['field'=>'@body','role'=>'heading']]]
] as $bad) component_reject(fn()=>cms_component_layout($bad,$types));
component_reject(fn()=>cms_component_overrides(['component_color'=>'#00ff00;background:red']));
component_reject(fn()=>cms_component_overrides(['component_size'=>'huge']));
echo "PASS: $n component format and projection checks.\n";
