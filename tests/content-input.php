<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/content-input.php';
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('Content input check '.($n+1));++$n;}
function rejected(callable $fn): void {try {$fn();}catch(InvalidArgumentException $e){ck(true);return;}throw new LogicException('Invalid input accepted');}
for($mask=0;$mask<8;++$mask) {
    $fields=cms_content_input_fields($mask);
    ck(cms_content_input_mask(array_keys($fields))===$mask);
    $values=array_fill_keys(array_keys($fields),' Value ');
    ck(cms_content_plain_input($fields,$values)===array_fill_keys(array_keys($fields),'Value'));
}
rejected(fn()=>cms_content_input_mask(['author_id']));
rejected(fn()=>cms_content_input_mask(['body'=>1]));
rejected(fn()=>cms_content_plain_input(cms_content_input_fields(4),['body'=>'ok','title'=>'hidden']));
rejected(fn()=>cms_content_plain_input(cms_content_input_fields(4),['body'=>[]]));
rejected(fn()=>cms_content_plain_input(cms_content_input_fields(4),['body'=>'']));
rejected(fn()=>cms_content_plain_input(cms_content_input_fields(1),[]));
ck(cms_content_plain_input(cms_content_input_fields(2),[])===['summary'=>'']);
ck(cms_content_editor_fields(true)['body']['class']==='editor'&&!cms_content_editor_fields(true)['body']['required']);
ck(!isset(cms_content_editor_fields(false)['summary']['rows']));
echo "PASS: $n common system input profile checks.\n";
