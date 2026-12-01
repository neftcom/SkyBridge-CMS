<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/content-order.php';
$n=0;
function order_check(bool $ok): void {global $n;if (!$ok) throw new LogicException('Content order check '.($n+1));++$n;}
function order_reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException $e){order_check(true);return;}throw new LogicException('Invalid order accepted');}
$id='c-'.str_repeat('a',32);
order_check(cms_content_order_config([])===['order'=>'newest','sort_field'=>'','pin'=>'']);
foreach(['newest','oldest','title','position'] as $mode) {
    [$sql,$args]=cms_content_order_clause(['order'=>$mode],true);
    order_check(str_contains($sql,'e.entry_id')&&$args===[]);
}
[$enabled]=cms_content_order_clause(['order'=>'activity','view'=>'forum'],false);
[$hidden]=cms_content_order_clause(['order'=>'activity','view'=>'forum','display_discussion'=>'0'],false);
order_check(str_contains($enabled,'WITH RECURSIVE')&&!str_contains($hidden,'WITH RECURSIVE'));
foreach([['order'=>'bad'],['order'=>[]],['order'=>'field_asc'],['sort_field'=>'x;DROP'],['pin'=>'legacy-id'],['pin'=>[]]] as $bad)order_reject(fn()=>cms_content_order_config($bad));
$field=['public'=>1,'archived'=>0,'field_type'=>'date'];
$c=['order'=>'field_asc','sort_field'=>'date','pin'=>$id];
[$sql,$args]=cms_content_order_clause($c,false,$field);
order_check(str_starts_with($sql,'CASE WHEN e.entry_id=?')&&str_contains($sql,' ASC NULLS LAST')&&$args===[$id,'date','date']);
order_check(str_contains($sql,'f.public=1 AND f.archived=0')&&!str_contains($sql,$id)&&!str_contains($sql,"field_key='date'"));
[$sql,$args]=cms_content_order_clause(array_replace($c,['order'=>'field_desc']),true,array_replace($field,['field_type'=>'number']));
order_check(str_contains($sql,' DESC NULLS LAST')&&$args===[$id,'date','number']);
$shared='p-'.str_repeat('b',32);
[$sql,$args]=cms_content_order_clause(['order'=>'field_asc','sort_field'=>'@'.$shared],false,$field);
order_check(str_contains($sql,'f.parameter_key=?')&&$args===[$shared,'date']);
foreach([null,[],['public'=>1,'field_type'=>'date'],['archived'=>0,'field_type'=>'date'],array_replace($field,['public'=>'1invalid']),array_replace($field,['archived'=>'invalid']),array_replace($field,['public'=>0]),array_replace($field,['archived'=>1]),array_replace($field,['field_type'=>'text'])] as $unavailable) {
    [$sql,$args]=cms_content_order_clause($c,false,$unavailable);
    order_check(!str_contains($sql,'order_key')&&$args===[$id]);
}
echo "PASS: $n content order format, pin and private-field checks.\n";
