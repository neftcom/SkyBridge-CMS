<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/blocks.php';
require_once dirname(__DIR__).'/system/core/selection-block.php';
$n=0;function ck($ok): void {global $n;if(!$ok)throw new LogicException('Selection check '.($n+1));++$n;}
function reject(callable $fn): void {try {$fn();}catch(InvalidArgumentException $e){ck(true);return;}throw new LogicException('Invalid selection accepted.');}
$c=cms_selection_config(['title'=>'Example','source_scope'=>'selected','selection_sources'=>['12','7','12'],'record_kind'=>'both','size'=>'9']);
ck($c['selection_sources']==="12\n7"&&$c['size']===9);
ck(cms_selection_source_ids('')===[]);
ck(cms_selection_config(['source_scope'=>'selected'])['selection_sources']==='');
ck(cms_selection_scope($c)===cms_selection_scope(array_replace($c,['selection_order'=>'oldest','selection_text'=>'full','size'=>12])));
ck(cms_selection_scope($c)!==cms_selection_scope(array_replace($c,['record_kind'=>'replies'])));
foreach([['source_scope'=>'private'],['record_kind'=>'sql'],['selection_order'=>'query'],['selection_text'=>'raw'],['selection_sources'=>['0']],['selection_sources'=>['2 OR 1=1']],['selection_sources'=>[['7']]],['size'=>0],['show_author'=>'deny']] as $bad) reject(fn()=>cms_selection_config($bad));
$rows=[['identity'=>'a','stamp'=>3,'changed'=>5,'title'=>'Zebra'],['identity'=>'b','stamp'=>5,'changed'=>1,'title'=>'Alpha'],['identity'=>'c','stamp'=>5,'changed'=>2,'title'=>'beta']];
ck(array_keys(cms_selection_merge([],[$rows[0],$rows[1],$rows[2],$rows[1]],'newest',2))===['b','c']);
ck(array_keys(cms_selection_merge([],$rows,'oldest',3))===['a','b','c']);
ck(array_keys(cms_selection_merge([],$rows,'updated',3))===['a','c','b']);
ck(array_keys(cms_selection_merge([],$rows,'title',3))===['b','c','a']);
ck(array_keys(cms_selection_merge(['a'=>$rows[0]],[$rows[0],$rows[1]],'newest',5))===['b','a']);
ck(cms_selection_config(['selection_order'=>'random'])['selection_order']==='random');
ck(cms_selection_order_sql('random')==='random_rank,identity');
$ranked=[['identity'=>'a','random_rank'=>'f'],['identity'=>'b','random_rank'=>'1'],['identity'=>'c','random_rank'=>'2']];
ck(array_keys(cms_selection_merge([],[$ranked[0],$ranked[1],$ranked[2],$ranked[1]],'random',2))===['b','c']);
ck(array_keys(cms_selection_merge(['a'=>$ranked[0]],[$ranked[1],$ranked[2]],'random',2))===['b','c']);
$configs=array_map('cms_selection_config',[
    ['title'=>'One','source_scope'=>'selected','selection_sources'=>[7,12],'size'=>1],
    ['title'=>'Two','source_scope'=>'selected','selection_sources'=>[7,12,99],'size'=>3,'show_author'=>'1'],
    ['source_scope'=>'selected','selection_sources'=>[12,7],'size'=>2],
    ['source_scope'=>'selected','selection_sources'=>[7,12],'selection_text'=>'full'],
    ['source_scope'=>'selected','selection_sources'=>[7,12],'selection_order'=>'random'],
    ['source_scope'=>'selected','selection_sources'=>[7,12],'selection_order'=>'random'],
    [],['size'=>5],['source_scope'=>'selected']]);
$allCalls=0;$resolved=[];
$sources=cms_selection_source_plan($configs,static function()use(&$allCalls){++$allCalls;return [7,12,42];},
    static function(array $ids)use(&$resolved){$resolved=$ids;return [7=>['id'=>7],12=>['id'=>12],42=>['id'=>42]];});
ck($allCalls===1&&$resolved===[7,12,99,42]);
ck(array_keys($sources[0])===[7,12]&&$sources[0]===$sources[1]&&array_keys($sources[2])===[12,7]);
ck(array_keys($sources[6])===[7,12,42]&&$sources[6]===$sources[7]&&$sources[8]===[]);
$reads=[];$rows=cms_selection_row_plan($configs,$sources,static function(array $sources,array $c) use(&$reads): array {
    $reads[]=[array_keys($sources),$c['size'],$c['selection_text'],$c['selection_order']];
    if (!$sources) return [];
    $rows=[];for($i=0;$i<$c['size'];++$i) $rows['id-'.$i]=['identity'=>'id-'.$i,'type_key'=>'test','stamp'=>count($reads)];
    return $rows;
});
ck(count($reads)===7&&$reads[0]=== [[7,12],3,'summary','newest']);
ck(count($rows[0])===1&&count($rows[1])===3&&$rows[0]===array_slice($rows[1],0,1,true));
ck($rows[2]['id-0']['stamp']!==$rows[0]['id-0']['stamp']&&$rows[3]['id-0']['stamp']!==$rows[0]['id-0']['stamp']);
ck($rows[4]['id-0']['stamp']!==$rows[5]['id-0']['stamp']);
ck(count($rows[6])===10&&count($rows[7])===5&&$rows[8]===[]);
ck(cms_selection_media_entries([$rows[0],$rows[1]])===[['entry_id'=>'id-0','type_key'=>'test'],['entry_id'=>'id-1','type_key'=>'test'],['entry_id'=>'id-2','type_key'=>'test']]);
ck(cms_selection_media_entries([[]])===[]);
$contract=cms_selection_block_contract();ck($contract['view']==='selection'&&!isset($contract['action'],$contract['search']));
$root=dirname(__DIR__).'/templates/base-minimal';
ck(array_keys(cms_theme_block_forms($root,'selection'))===['list','text','images','cards']);
foreach(['list','text','images','cards'] as $shape) ck(is_file(cms_theme_variant_file($root,'selection',$shape,'blocks/selection.php')));
echo "PASS: $n selection configuration, stable merge and theme contract checks.\n";
