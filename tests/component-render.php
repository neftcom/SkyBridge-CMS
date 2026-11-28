<?php
if (PHP_SAPI!=='cli') exit;
$root=dirname(__DIR__);
require $root.'/system/core/component-format.php';
// Isolate projection and the actual template from database/session services.
function cms_h($x): string {return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function cms_t($x): string {return $x;}
$layout=['elements'=>[
    ['role'=>'group','depth'=>0,'direction'=>'grid'],
    ['role'=>'group','depth'=>1,'direction'=>'row'],
    ['field'=>'@title','role'=>'heading','depth'=>2],
    ['field'=>'private','role'=>'text','depth'=>2],
    ['field'=>'label','role'=>'text','depth'=>0]
]];
$fields=['@title'=>['field_type'=>'text','value'=>'<Nested>','title'=>'Title'],
    'label'=>['field_type'=>'text','value'=>'Root sibling','title'=>'Label']];
$block=['id'=>7];$m=['title'=>'Component','component'=>cms_component_project($layout,$fields)];
ob_start();require $root.'/templates/base-minimal/blocks/component.php';$html=ob_get_clean();
$checks=[
    substr_count($html,'cms-component-group')===2,
    substr_count($html,'<div')===substr_count($html,'</div>'),
    preg_match('~&lt;Nested&gt;</h3>\s*</div></div>\s*<p~',$html)===1,
    !str_contains($html,'<Nested>'),
    !str_contains($html,'private'),
    str_contains($html,'Root sibling')
];
if (in_array(false,$checks,true)) throw new LogicException('Nested component rendering failed.');
echo 'PASS: '.count($checks)." projected nested template checks\n";
