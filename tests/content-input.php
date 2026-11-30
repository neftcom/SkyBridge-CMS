<?php
if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/system/core/content-input.php';
$n=0;function ck($ok): void {global $n;if (!$ok) throw new LogicException('Content input check '.($n+1));++$n;}
function rejected(callable $fn): void {try {$fn();}catch(InvalidArgumentException $e){ck(true);return;}throw new LogicException('Invalid input accepted');}
for($profile=0;$profile<27;++$profile) {
    $modes=cms_content_input_modes($profile);$fields=cms_content_input_fields($profile);
    ck(cms_content_input_profile($modes)===$profile);
    ck(cms_content_input_profile(array_map('strval',$modes))===$profile);
    ck(array_keys($fields)===array_keys(array_filter($modes)));
    $values=array_fill_keys(array_keys($fields),' Value ');
    ck(cms_content_plain_input($fields,$values)===array_fill_keys(array_keys($fields),'Value'));
    foreach($modes as $name=>$mode) {
        $test=$values;unset($test[$name]);
        if ($mode===2) rejected(fn()=>cms_content_plain_input($fields,$test));
        elseif ($mode===1) {
            ck(!$fields[$name]['required']&&cms_content_plain_input($fields,$test)[$name]==='');
            rejected(fn()=>cms_content_plain_input($fields,array_replace($test,[$name=>null])));
        } else rejected(fn()=>cms_content_plain_input($fields,$test+[$name=>'hidden']));
    }
}
foreach([-1,27] as $bad) rejected(fn()=>cms_content_input_fields($bad));
foreach([[],['title'=>1],['title'=>1,'summary'=>1,'body'=>1,'author_id'=>0],['title'=>true,'summary'=>1,'body'=>1],['title'=>1,'summary'=>null,'body'=>1],['title'=>'01','summary'=>1,'body'=>1],['title'=>1,'summary'=>1,'body'=>3]] as $bad)
    rejected(fn()=>cms_content_input_profile($bad));
ck(cms_content_input_modes(CMS_CONTENT_AUTHOR_PROFILE)===['title'=>2,'summary'=>1,'body'=>2]);
ck(array_keys(cms_content_input_fields(CMS_CONTENT_REPLY_PROFILE))===['body']);
rejected(fn()=>cms_content_plain_input(cms_content_input_fields(CMS_CONTENT_REPLY_PROFILE),['body'=>[]]));
rejected(fn()=>cms_content_plain_input(cms_content_input_fields(CMS_CONTENT_REPLY_PROFILE),['body'=>'']));
ck(cms_content_author_record(cms_content_input_fields(0),[],'Type')===['title'=>'Type','summary'=>'','body'=>'']);
$optional=cms_content_input_fields(13);
ck(cms_content_author_record($optional,['title'=>'  ','body'=>''],'Type')===['title'=>'Type','summary'=>'','body'=>'']);
ck(cms_content_author_record($optional,['title'=>'Title','body'=>"<x>\n&"],'Type')===['title'=>'Title','summary'=>'','body'=>"<p>&lt;x&gt;<br>\n&amp;</p>"]);
ck(cms_content_editor_fields(true)['body']['class']==='editor'&&!cms_content_editor_fields(true)['body']['required']);
ck(!isset(cms_content_editor_fields(false)['summary']['rows']));
ck(!cms_content_editor_fields(true,true)['title']['required']&&cms_content_editor_fields(true,true)['body']['rows']===10);
rejected(fn()=>cms_content_editor_record(['title'=>'']));
rejected(fn()=>cms_content_editor_record(['title'=>'Title','summary'=>str_repeat('x',16385)]));
rejected(fn()=>cms_content_editor_record(['title'=>[]],true));
if (class_exists('DOMDocument')) {
    ck(cms_content_editor_record(['title'=>' Title ','summary'=>' Summary ','body'=>'<p>Text</p>'])===['title'=>'Title','summary'=>'Summary','body'=>'<p>Text</p>']);
    ck(cms_content_editor_record([],true)===['title'=>'','summary'=>'','body'=>'']);
}
echo "PASS: $n common system input profile checks.\n";
