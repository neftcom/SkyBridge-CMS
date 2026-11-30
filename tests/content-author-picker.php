<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));$_GET=['lang'=>'en'];$_COOKIE=[];
require DR.'/system/core/content-author-picker.php';
require DR.'/templates/base-minimal/components/field-control.php';
$fields=[];
foreach(['attachment'=>'file','photo'=>'image','link'=>'reference','links'=>'references','caption'=>'text'] as $name=>$kind)
    $fields[$name]=['field_type'=>$kind,'title'=>$name,'archived'=>0,'public'=>1,'author_input'=>1,'reply_input'=>1,'required'=>0];
if (($argv[1]??'')==='--fixture') {
    foreach(['content_submit','content_comment'] as $i=>$action) {
        echo '<form id="form-'.$i.'" action="/block-action.php" method="post">'.cms_field_hidden(['act'=>$action,'block_id'=>7+$i,'block_revision'=>3,'csrf'=>'fixture','ui_language'=>'en','type_revision'=>9,'entry_id'=>'c-'.str_repeat('a',32)]);
        echo '<textarea name="body">Private draft text</textarea>'.cms_content_author_controls($fields,'en',true).'<button>Save</button></form>';
    }
    exit;
}
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
function reject(callable $fn): void {try {$fn();} catch(InvalidArgumentException $e){ck(true,'reject');return;}throw new LogicException('Expected rejection');}
$id='c-'.str_repeat('a',32);
ck(cms_content_author_picker_cursor('reference',$id)===$id&&cms_content_author_picker_cursor('references','')==='','canonical relationship cursor');
ck(cms_content_author_picker_cursor('file','/files/%D0%A2%D0%B5%D1%81%D1%82.pdf')==='/files/%D0%A2%D0%B5%D1%81%D1%82.pdf','canonical media cursor');
foreach(['file','image'] as $kind) foreach(['/files/../secret.pdf','/files/%2e%2e/secret.pdf','/files/%61.pdf','https://example.test/a.pdf',[]] as $bad) reject(fn()=>cms_content_author_picker_cursor($kind,$bad));
foreach(['invalid','/files/example.txt',[]] as $bad) reject(fn()=>cms_content_author_picker_cursor('reference',$bad));
$rows=[];for($i=0;$i<55;++$i) $rows[]=['value'=>'c-'.str_pad(dechex($i),32,'0',STR_PAD_LEFT),'label'=>'Материал '.$i];
$first=cms_content_author_picker_page($rows,'МАТЕРИАЛ');
ck(count($first['items'])===24&&$first['next']===$rows[23]['value'],'page cursor points to last visible row');
$second=cms_content_author_picker_page(array_slice($rows,24),'материал');
$third=cms_content_author_picker_page(array_slice($rows,48),'материал');
ck(count($second['items'])===24&&count($third['items'])===7&&$third['next']===null,'entire catalogue accessible');
ck(array_merge($first['items'],$second['items'],$third['items'])===$rows,'no gap or duplicate');
ck(cms_content_author_picker_page($rows,'absent')===['items'=>[],'next'=>null],'no results');
ck(cms_content_author_picker_page($rows,$rows[0]['value'])===['items'=>[$rows[0]],'next'=>null],'exact canonical identity search');
reject(fn()=>cms_content_author_picker_page($rows,'',0));
$html=cms_content_author_controls($fields,'en',true);
ck(substr_count($html,'data-author-picker=')===4&&!str_contains($html,'data-author-picker="caption"'),'only media and relationship controls');
ck(str_contains($html,'data-author-picker="links" data-multiple="1"')&&str_contains($html,'data-author-picker="link" data-multiple="0"'),'multiple relationship mode');
ck(substr_count($html,'<details hidden data-author-picker=')===4&&!str_contains($html,'name="query"'),'no script leaves manual input; no lookup data in save');
ck(!str_contains($html,'/vid/'),'no admin endpoint');
echo "PASS: $n author picker pagination, cursor and shared control checks.\n";
