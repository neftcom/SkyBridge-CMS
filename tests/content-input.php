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
$extra=['x'=>['public'=>1,'archived'=>0,'required'=>1],'secret'=>['public'=>0,'archived'=>0],'old'=>['public'=>1,'archived'=>1]];
ck(array_keys(cms_content_input_editable_fields($extra))===['x']);
$mode=['author_input'=>'1','reply_input'=>'2'];
ck(cms_content_input_field_profile($extra,['x'=>$mode])===['x'=>['author_input'=>1,'reply_input'=>2]]);
ck(cms_content_input_field_profile([],[])===[]);
ck(cms_content_input_default_field_modes()===['author_input'=>0,'reply_input'=>0]);
foreach([[],['x'=>$mode,'secret'=>$mode],['x'=>$mode,'old'=>$mode],['x'=>['author_input'=>true,'reply_input'=>2]],['x'=>['author_input'=>1,'reply_input'=>3]],['x'=>$mode+['required'=>1]]] as $bad)
    rejected(fn()=>cms_content_input_field_profile($extra,$bad));
$ruleKeys=array_keys(cms_content_rule_labels());
ck($ruleKeys===['comments','moderated','allow_create','submit_moderated']);
foreach(range(0,15) as $mask) {
    $rules=[];foreach($ruleKeys as $i=>$key) $rules[$key]=($mask>>$i)&1;
    ck(cms_content_rule_values(array_map('strval',$rules))===$rules);
    ck(cms_content_rule_values(array_filter($rules),true)===$rules);
}
foreach([[],['comments'=>0],array_replace(cms_structure_rule_defaults('forum'),['allow_create'=>true]),
    array_replace(cms_structure_rule_defaults('forum'),['comments'=>null]),array_replace(cms_structure_rule_defaults('forum'),['moderated'=>'auto']),
    array_replace(cms_structure_rule_defaults('forum'),['submit_moderated'=>[]])] as $bad) rejected(fn()=>cms_content_rule_values($bad));
require_once dirname(__DIR__).'/system/core/content-management.php';
$placement=['id'=>17,'revision'=>4,'accept_entries'=>1];
ck(cms_content_managed_submission_choice(null,[])===null);
foreach(['0','1'] as $value) ck(cms_content_managed_submission_choice($placement,['block_id'=>'17','block_revision'=>'4','accept_entries'=>$value])===(int)$value);
$good=['block_id'=>'17','block_revision'=>'4','accept_entries'=>'1'];
foreach([array_replace($good,['block_id'=>'18']),array_replace($good,['block_revision'=>'3']),array_diff_key($good,['accept_entries'=>true]),
    array_diff_key($good,['block_id'=>true]),array_diff_key($good,['block_revision'=>true]),array_replace($good,['accept_entries'=>['1']]),
    array_replace($good,['block_id'=>['17']]),array_replace($good,['accept_entries'=>'auto'])] as $bad) {
    try {cms_content_managed_submission_choice($placement,$bad);throw new LogicException('Invalid placement form accepted');}
    catch(DomainException|InvalidArgumentException $expected) {ck(true);}
}
foreach(['block_id','block_revision','accept_entries'] as $key) {
    try {cms_content_managed_submission_choice(null,[$key=>'1']);throw new LogicException('Nonexistent placement accepted');}
    catch(DomainException $expected) {ck(true);}
}
echo "PASS: $n common system, type rules, delegated placement and additional input profile checks.\n";
