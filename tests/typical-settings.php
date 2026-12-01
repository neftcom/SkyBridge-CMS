<?php
if (PHP_SAPI!=='cli') exit;
define('DR',dirname(__DIR__));$_GET=['lang'=>'en'];
require DR.'/system/core/content-block.php';
require_once DR.'/system/core/site-builder.php';
require DR.'/templates/base-minimal/components/field-control.php';
$output=cms_content_typical_forms(true);
$inputFields=['photo'=>['title'=>'Photo','title_i18n'=>'{}','public'=>1,'archived'=>0,'author_input'=>1,'reply_input'=>2],
    'secret'=>['title'=>'Secret','public'=>0,'archived'=>0,'author_input'=>0,'reply_input'=>0],
    'archived'=>['title'=>'Archived','public'=>1,'archived'=>1,'author_input'=>1,'reply_input'=>1]];
$input=cms_content_typical_forms(false,'config',$inputFields);
$contract=cms_content_block_contract();$fields=$contract['fields'](['types'=>['custom'=>'Custom'],'sets'=>['group'=>'Group'],'fieldOptions'=>['custom'=>['photo'=>'Photo']],'formFieldOptions'=>[]]);
$original=['type'=>'custom','set'=>'group','view'=>'blog','size'=>7,'comment_size'=>9,'order'=>'title','pin'=>'c-'.str_repeat('a',32),'filter_text'=>'custom filter',
    'title'=>'Custom title','show_fields'=>1,'image_field'=>'photo','preview_fields'=>'photo','detail_fields'=>'-','show_author'=>'0','feed_format'=>'rss','accept_entries'=>1];
if (($argv[1]??'')==='--fixture') {
    $h='cms_h';
    foreach(['target','other'] as $name) {
        echo '<form id="'.$name.'">'.cms_field_hidden(['block_id'=>41,'revision'=>7,'csrf'=>'fixture']);
        echo cms_typical_settings_controls($output,'blog','typical_output_help');
        foreach(cms_block_field_models(['fields'=>$fields],$original) as $field) require DR.'/templates/admin/components/block-field.php';
        echo '<button>Save</button></form>';
    }
    echo '<form id="input">'.cms_field_hidden(['revision'=>5,'type_key'=>'custom','csrf'=>'fixture']);
    echo cms_content_system_profile_controls(0).cms_content_additional_profile_controls($inputFields).cms_typical_settings_controls($input,'system','typical_input_help');
    echo cms_field_flags(['allow_create'=>'content_allow_create'],['allow_create'=>1]).'<input name="title" value="Custom"><button>Save</button></form>';
    $builder=cms_site_builder_model(null,'https://example.test');
    $builder['rows']=array_intersect_key($builder['rows'],array_fill_keys(['new-blog','new-forum'],true));
    foreach($builder['rows'] as &$row) {$row['token']='fixture';$row['active']=1;$row['view']='cards';$row['size']=7;}
    unset($row);$vm=['builder'=>$builder,'builder_single'=>true];
    echo '<form id="structure">';require DR.'/templates/admin/components/site-builder.php';echo '<button>Save</button></form>';
    exit;
}
if (($argv[1]??'')==='--profiles') {echo json_encode(['output'=>$output,'input'=>$input],JSON_THROW_ON_ERROR);exit;}
$n=0;function ck($ok,string $label): void {global $n;if (!$ok) throw new LogicException($label);++$n;}
ck(array_keys($output)===array_values(cms_content_presets()),'four actual profiles');
ck(cms_content_input_profile(cms_content_input_modes(CMS_CONTENT_AUTHOR_PROFILE))===CMS_CONTENT_AUTHOR_PROFILE,'canonical initial input');
ck(array_keys(cms_content_typical_forms(false)['system']['values'])===['author_profile[title]','author_profile[summary]','author_profile[body]'],'new type system fields');
ck($input['system']['values']===['author_profile[title]'=>2,'author_profile[summary]'=>1,'author_profile[body]'=>2,
    'input_fields[photo][author_input]'=>0,'input_fields[photo][reply_input]'=>0],'only editable field modes included in full profile');
foreach(cms_content_preset_keys() as $key) {
    $expected=[];foreach(cms_content_input_modes(cms_content_typical_input($key)) as $name=>$mode) $expected['author_profile['.$name.']']=$mode;
    ck($input[$key]['values']===$expected+['input_fields[photo][author_input]'=>0,'input_fields[photo][reply_input]'=>0],'complete input preset '.$key);
}
$models=array_column($fields,null,'key');
foreach($output as $mode=>$profile) {
    $values=cms_content_typical_output($mode);
    ck(array_keys($profile['values'])===array_map(static fn($k)=>'config['.$k.']',array_keys($values)),'exact control map');
    ck(cms_content_layout_config($values)===cms_content_layout_config([]),'canonical initial layout');
    ck(cms_content_order_config($values)['order']===match($mode){'gallery'=>'position','forum'=>'activity',default=>'newest'},'canonical order');
    foreach($values as $key=>$value) {
        ck(isset($models[$key]),'actual field '.$key);
        if($models[$key]['type']==='select') ck(isset($models[$key]['options'][$value]),'valid select '.$key);
    }
    $reset=array_replace($original,$values);
    foreach(['type','set','pin','filter_text','title','feed_format','accept_entries'] as $k) ck($reset[$k]===$original[$k],'preserve '.$k);
    ck(array_replace($reset,$values)===$reset,'repeatable');
    $seed=cms_site_builder_model(null,'https://example.test')['rows']['new-'.array_search($mode,cms_content_presets(),true)];
    ck(array_intersect_key($seed,$values)===$values,'creation and reset share defaults');
}
foreach(['form','component','unknown'] as $bad) {
    try {cms_content_typical_output($bad);throw new LogicException('invalid collection accepted');}
    catch(InvalidArgumentException $e){ck(true,'reject '.$bad);}
}
$html=cms_typical_settings_controls($output,'gallery','typical_output_help');
ck(str_contains($html,'value="gallery" data-values=')&&str_contains($html,' selected>'),'selected profile');
ck(str_contains($html,'type="button" data-typical-apply disabled')&&!str_contains($html,' name='),'non-submitting controls');
echo "PASS: $n canonical typical settings, actual field compatibility and preservation checks.\n";
